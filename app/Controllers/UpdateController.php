<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\UploadService;
use App\Services\ClientReleaseException;
use App\Services\ClientReleaseService;
use App\Services\LicenseService;
use App\Services\SigningService;
use App\Services\UpdateService;
use Throwable;

final class UpdateController extends Controller
{
    public function index(): void
    {
        $this->authorize('releases.view');
        UpdateService::reconcileDeployments();
        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $channel = (string) $this->request->query('channel', '');
        $page = max(1, (int) $this->request->query('page', 1));

        $where = ['r.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(r.version LIKE ? OR r.name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like);
        }
        if (in_array($status, ['draft', 'published', 'archived'], true)) {
            $where[] = 'r.status = ?';
            $params[] = $status;
        }
        if (in_array($channel, ['stable', 'beta', 'security'], true)) {
            $where[] = 'r.channel = ?';
            $params[] = $channel;
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM software_releases r WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 20);
        $releases = Database::fetchAll(
            "SELECT r.*, a.name AS creator_name,
                    (SELECT COUNT(*) FROM release_files rf WHERE rf.release_id = r.id) AS file_count,
                    (SELECT COUNT(*) FROM update_deployments ud WHERE ud.release_id = r.id) AS deployment_count,
                    (SELECT COUNT(*) FROM update_deployments ud WHERE ud.release_id = r.id AND ud.status = 'installed') AS installed_count
             FROM software_releases r LEFT JOIN admins a ON a.id = r.created_by
             WHERE {$whereSql} ORDER BY r.created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $counts = [
            'published' => (int) Database::value("SELECT COUNT(*) FROM software_releases WHERE deleted_at IS NULL AND status = 'published'"),
            'draft' => (int) Database::value("SELECT COUNT(*) FROM software_releases WHERE deleted_at IS NULL AND status = 'draft'"),
            'deployments' => (int) Database::value('SELECT COUNT(*) FROM update_deployments'),
            'failed' => (int) Database::value("SELECT COUNT(*) FROM update_deployments WHERE status = 'failed'"),
        ];

        $source = null;
        try {
            $source = ClientReleaseService::check();
        } catch (Throwable $e) {
            $source = [
                'ok' => false,
                'message' => 'Sumber rilis resmi belum dapat diperiksa.',
                'latest' => null,
                'imported' => null,
                'available' => false,
            ];
        }

        $this->view('updates/index', [
            'title' => 'Rilis & Update',
            'releases' => $releases,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'channel' => $channel,
            'counts' => $counts,
            'source' => $source,
            'releaseErrorLog' => ClientReleaseService::releaseErrorLogInfo(25),
            'breadcrumbs' => [['label' => 'Rilis & Update']],
        ]);
    }

    public function refresh(): void
    {
        $this->authorize('releases.manage');
        $json = $this->wantsJson();
        $adminId = Auth::id();
        if ($json) {
            session_write_close();
            $op = trim((string) $this->request->input('progress_op', ''));
            try {
                ClientReleaseService::reportProgress($op, $adminId, 'cache', 'Membersihkan cache sumber...', 12);
                ClientReleaseService::clearCache();
                ClientReleaseService::reportProgress($op, $adminId, 'check', 'Memeriksa rilis terbaru di sumber resmi...', 30);
                $source = ClientReleaseService::check(true);
                ClientReleaseService::reportProgress($op, $adminId, 'finish', 'Menyimpan hasil pemeriksaan...', 88);
                if (!empty($source['ok'])) {
                    if (!empty($source['available'])) {
                        $type = 'info';
                        $title = 'Rilis Baru Ditemukan';
                        $message = 'Sumber resmi memiliki rilis v' . ($source['latest']['version'] ?? '') . ' yang belum diterbitkan.';
                        $extra = [];
                    } else {
                        $type = 'success';
                        $title = 'Sumber Resmi Diperiksa';
                        $message = 'Rilis terbaru pada sumber resmi sudah diterbitkan.';
                        $extra = ['sticky' => true];
                    }
                } else {
                    $type = 'warning';
                    $title = 'Sumber Belum Dapat Diperiksa';
                    $message = (string) ($source['message'] ?? 'Coba lagi beberapa saat.');
                    $extra = [];
                }
                ClientReleaseService::reportProgress($op, $adminId, 'done', $message, 100, 'done');
                $this->reopenSession();
                flash($type, $title, $message, $extra);
                $this->json([
                    'ok' => true,
                    'title' => $title,
                    'message' => $message,
                    'type' => $type,
                    'redirect' => url('/updates'),
                ]);
            } catch (Throwable $e) {
                ClientReleaseService::writeReleaseErrorLog($e, [
                    'event' => 'release_source_refresh',
                    'admin_id' => $adminId,
                    'progress_op' => $op,
                ]);
                $message = 'Sumber rilis resmi belum dapat diperiksa. Coba lagi beberapa saat.';
                ClientReleaseService::reportProgress($op, $adminId, 'error', $message, 100, 'error');
                $this->json(['ok' => false, 'message' => $message], 503);
            }
        }

        ClientReleaseService::clearCache();
        $source = ClientReleaseService::check(true);
        if (!empty($source['ok'])) {
            if (!empty($source['available'])) {
                flash('info', 'Rilis Baru Ditemukan', 'Sumber resmi memiliki rilis v' . ($source['latest']['version'] ?? '') . ' yang belum diterbitkan.');
            } else {
                flash('success', 'Sumber Resmi Diperiksa', 'Rilis terbaru pada sumber resmi sudah diterbitkan.', ['sticky' => true]);
            }
        } else {
            flash('warning', 'Sumber Belum Dapat Diperiksa', (string) ($source['message'] ?? 'Coba lagi beberapa saat.'));
        }
        redirect('/updates');
    }

    public function import(): void
    {
        $this->authorize('releases.manage');
        $json = $this->wantsJson();
        $adminId = Auth::id();
        $sha = strtolower(trim((string) $this->request->input('sha', '')));
        if ($json) {
            $op = trim((string) $this->request->input('progress_op', ''));
            if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
                $this->json(['ok' => false, 'message' => 'Pilih rilis dari sumber resmi terlebih dahulu.'], 422);
            }
            // Lepas kunci sesi agar polling progres tidak tertahan selama unduhan.
            // Sesi dibuka kembali sebelum flash disimpan.
            session_write_close();
            try {
                $result = ClientReleaseService::import($sha, $adminId, $op);
            } catch (ClientReleaseException $e) {
                ClientReleaseService::writeReleaseErrorLog($e, [
                    'event' => 'release_import_rejected',
                    'sha' => $sha,
                    'admin_id' => $adminId,
                    'progress_op' => $op,
                ]);
                ClientReleaseService::reportProgress($op, $adminId, 'error', $e->getMessage(), 100, 'error');
                $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
            } catch (Throwable $e) {
                ClientReleaseService::writeReleaseErrorLog($e, [
                    'event' => 'release_import_json',
                    'sha' => $sha,
                    'admin_id' => $adminId,
                    'progress_op' => $op,
                ]);
                $message = 'Terjadi kesalahan saat menerbitkan rilis. Detail tersimpan di storage/logs/release-error.log.';
                ClientReleaseService::reportProgress($op, $adminId, 'error', $message, 100, 'error');
                $this->json(['ok' => false, 'message' => $message], 500);
            }

            $redirect = url('/updates/' . (int) $result['release_id']);
            $flash = !empty($result['already'])
                ? ['info', 'Rilis Sudah Ada', 'Rilis v' . $result['version'] . ' sudah diterbitkan sebelumnya.', []]
                : ['success', 'Rilis Diterbitkan', 'v' . $result['version'] . ' siap dipasang daring. ' . (int) $result['deployments'] . ' instalasi aktif dibuka untuk pembaruan.', []];
            if (empty($result['already'])) {
                $this->audit('release.imported', 'release', (string) $result['release_id'], 'Rilis ' . $result['version'] . ' diterbitkan dari sumber resmi', [
                    'commit' => $sha,
                    'deployments' => (int) $result['deployments'],
                ]);
            }
            $this->reopenSession();
            flash($flash[0], $flash[1], $flash[2], $flash[3]);
            $this->json([
                'ok' => true,
                'already' => !empty($result['already']),
                'version' => $result['version'],
                'release_id' => (int) $result['release_id'],
                'redirect' => $redirect,
            ]);
        }

        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
            flash('error', 'Rilis Tidak Valid', 'Pilih rilis dari sumber resmi terlebih dahulu.');
            redirect('/updates');
        }
        try {
            $result = ClientReleaseService::import($sha, $adminId);
        } catch (ClientReleaseException $e) {
            ClientReleaseService::writeReleaseErrorLog($e, [
                'event' => 'release_import_form_rejected',
                'sha' => $sha,
                'admin_id' => $adminId,
            ]);
            flash('error', 'Rilis Gagal Diterbitkan', $e->getMessage());
            redirect('/updates');
        } catch (Throwable $e) {
            ClientReleaseService::writeReleaseErrorLog($e, [
                'event' => 'release_import_form',
                'sha' => $sha,
                'admin_id' => $adminId,
            ]);
            flash('error', 'Rilis Gagal Diterbitkan', 'Terjadi kesalahan saat menerbitkan rilis. Detail tersimpan di storage/logs/release-error.log.');
            redirect('/updates');
        }

        if (!empty($result['already'])) {
            flash('info', 'Rilis Sudah Ada', 'Rilis v' . $result['version'] . ' sudah diterbitkan sebelumnya.');
            redirect('/updates/' . (int) $result['release_id']);
        }
        $this->audit('release.imported', 'release', (string) $result['release_id'], 'Rilis ' . $result['version'] . ' diterbitkan dari sumber resmi', [
            'commit' => $sha,
            'deployments' => (int) $result['deployments'],
        ]);
        flash(
            'success',
            'Rilis Diterbitkan',
            'v' . $result['version'] . ' siap dipasang daring. ' . (int) $result['deployments'] . ' instalasi aktif dibuka untuk pembaruan.'
        );
        redirect('/updates/' . (int) $result['release_id']);
    }

    public function progress(string $op): void
    {
        $this->authorize('releases.view');
        $adminId = Auth::id();
        session_write_close();
        if (!ClientReleaseService::isValidProgressId($op)) {
            $this->json(['ok' => false, 'message' => 'Operasi tidak valid.'], 404);
        }
        $progress = ClientReleaseService::readProgress($op);
        if (!$progress || (int) ($progress['admin_id'] ?? 0) !== (int) $adminId || !ClientReleaseService::progressIsFresh($progress)) {
            $this->json(['ok' => false, 'message' => 'Progres tidak ditemukan.'], 404);
        }
        $this->json(['ok' => true, 'progress' => $progress]);
    }

    private function wantsJson(): bool
    {
        if (strtolower((string) $this->request->header('X-Requested-With')) === 'xmlhttprequest') {
            return true;
        }
        return str_contains(strtolower((string) $this->request->header('Accept')), 'application/json');
    }

    private function reopenSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
    }

    public function show(string $id): void
    {
        $this->authorize('releases.view');
        $release = Database::fetch('SELECT r.*, a.name AS creator_name FROM software_releases r LEFT JOIN admins a ON a.id = r.created_by WHERE r.id = ? AND r.deleted_at IS NULL', [(int) $id]);
        if (!$release) $this->abort(404, 'Rilis tidak ditemukan.');
        $files = Database::fetchAll('SELECT * FROM release_files WHERE release_id = ? ORDER BY id', [(int) $id]);
        UpdateService::reconcileDeployments();
        $deployments = Database::fetchAll(
            'SELECT ud.*, i.installation_id AS installation_public_id, i.name AS installation_name, i.domain, c.name AS customer_name
             FROM update_deployments ud JOIN installations i ON i.id = ud.installation_id JOIN customers c ON c.id = i.customer_id
             WHERE ud.release_id = ? ORDER BY ud.created_at DESC',
            [(int) $id]
        );
        $packages = Database::fetchAll(
            "SELECT p.id, p.code, p.name, p.distribution FROM packages p
             WHERE p.deleted_at IS NULL AND p.status = 'active'
               AND COALESCE(p.perpetual_update_entitlement, 'included') <> 'none'
             ORDER BY p.name"
        );
        $targetPackages = array_map('intval', array_column(
            Database::fetchAll('SELECT package_id FROM release_target_packages WHERE release_id = ?', [(int) $id]),
            'package_id'
        ));
        $targetPackageNames = array_values(array_map(
            static fn (array $row): string => (string) $row['name'],
            array_filter($packages, static fn (array $row): bool => in_array((int) $row['id'], $targetPackages, true))
        ));
        $this->view('updates/show', [
            'title' => 'Rilis ' . $release['version'],
            'release' => $release,
            'files' => $files,
            'deployments' => $deployments,
            'packages' => $packages,
            'targetPackages' => $targetPackages,
            'targetPackageNames' => $targetPackageNames,
            'breadcrumbs' => [['label' => 'Rilis & Update', 'url' => url('/updates')], ['label' => $release['version']]],
        ]);
    }

    public function destroy(string $id): void
    {
        $this->authorize('releases.manage');
        $release = Database::fetch('SELECT * FROM software_releases WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$release) {
            $this->abort(404, 'Rilis tidak ditemukan.');
        }
        $result = UpdateService::deleteReleases([(int) $id]);
        if ($result['deleted'] < 1) {
            flash('error', 'Gagal Menghapus', 'Rilis tidak ditemukan.');
            redirect('/updates');
        }
        $this->audit('release.deleted', 'release', $id, 'Rilis ' . $release['version'] . ' dihapus permanen', [
            'version' => (string) $release['version'],
            'files_deleted' => (int) $result['files'],
        ]);
        flash('success', 'Rilis Dihapus', 'Rilis v' . $release['version'] . ' beserta arsip paketnya dihapus permanen.', ['sticky' => true]);
        redirect('/updates');
    }

    public function bulkDestroy(): void
    {
        $this->authorize('releases.manage');
        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array) $this->request->input('ids', [])),
            static fn (int $value): bool => $value > 0
        )));
        if ($ids === []) {
            flash('error', 'Belum Ada Rilis Dipilih', 'Pilih minimal satu rilis untuk dihapus.');
            redirect('/updates');
        }
        $result = UpdateService::deleteReleases($ids);
        if ($result['deleted'] < 1) {
            flash('warning', 'Tidak Ada Perubahan', 'Rilis yang dipilih sudah tidak ada.');
            redirect('/updates');
        }
        $this->audit('release.bulk_deleted', 'release', null, $result['deleted'] . ' rilis dihapus permanen', [
            'ids' => $ids,
            'versions' => $result['versions'],
            'files_deleted' => (int) $result['files'],
        ]);
        flash('success', 'Rilis Dihapus', $result['deleted'] . ' rilis beserta arsip paketnya dihapus permanen.', ['sticky' => true]);
        redirect('/updates');
    }

    public function update(string $id): void
    {
        $this->authorize('releases.manage');
        $release = Database::fetch('SELECT * FROM software_releases WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$release) $this->abort(404, 'Rilis tidak ditemukan.');
        if ($release['status'] === 'published') {
            flash('warning', 'Rilis Terpublikasi', 'Rilis terpublikasi tidak dapat diubah. Buat rilis baru untuk perubahan.');
            redirect('/updates/' . $id);
        }
        $data = $this->validateOrBack([
            'name' => 'required|max:150',
            'channel' => 'required|in:stable,beta,security',
            'release_date' => 'nullable|date',
            'description' => 'nullable',
            'changelog' => 'nullable',
            'bug_fixes' => 'nullable',
            'new_features' => 'nullable',
            'database_changes' => 'nullable',
            'db_schema_version' => 'nullable|max:30',
            'min_version' => 'nullable|max:30',
            'min_php_version' => 'nullable|max:30',
            'dependencies' => 'nullable',
            'is_mandatory' => 'nullable',
        ], '/updates/' . $id);
        Database::update('software_releases', [
            'name' => $data['name'],
            'channel' => $data['channel'],
            'release_date' => $data['release_date'] ?: null,
            'description' => $data['description'] ?: null,
            'changelog' => $data['changelog'] ?: null,
            'bug_fixes' => $data['bug_fixes'] ?: null,
            'new_features' => $data['new_features'] ?: null,
            'database_changes' => $data['database_changes'] ?: null,
            'db_schema_version' => $data['db_schema_version'] ?: null,
            'min_version' => $data['min_version'] ?: null,
            'min_php_version' => $data['min_php_version'] ?: null,
            'dependencies' => $this->normalizeJsonInput($data['dependencies'] ?? null),
            'is_mandatory' => !empty($data['is_mandatory']) ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $id]);
        $this->audit('release.updated', 'release', $id, 'Rilis ' . $release['version'] . ' diperbarui');
        flash('success', 'Rilis Diperbarui', 'Metadata rilis disimpan.', ['sticky' => true]);
        redirect('/updates/' . $id);
    }

    public function publish(string $id): void
    {
        $this->authorize('releases.manage');
        $release = Database::fetch('SELECT * FROM software_releases WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$release) $this->abort(404, 'Rilis tidak ditemukan.');
        $file = Database::fetch('SELECT * FROM release_files WHERE release_id = ? LIMIT 1', [(int) $id]);
        if (!$file || strlen((string) $file['checksum_sha256']) !== 64) {
            ClientReleaseService::recordReleaseError('Rilis belum memiliki checksum SHA-256 yang valid.', [
                'event' => 'release_publish_checksum_invalid',
                'release_id' => (int) $id,
                'version' => (string) $release['version'],
                'file_id' => $file['id'] ?? null,
                'checksum_value' => $file['checksum_sha256'] ?? null,
            ]);
            flash('error', 'Paket Tidak Valid', 'Rilis harus memiliki paket dengan checksum SHA-256 sebelum dipublikasikan.');
            redirect('/updates/' . $id);
        }
        if ((string) setting('update_require_signature', '1') === '1' && empty($release['signature'])) {
            ClientReleaseService::recordReleaseError('Rilis belum ditandatangani sebelum dipublikasikan.', [
                'event' => 'release_publish_signature_missing',
                'release_id' => (int) $id,
                'version' => (string) $release['version'],
            ]);
            flash('error', 'Belum Ditandatangani', 'Rilis wajib memiliki tanda tangan digital sebelum dipublikasikan.');
            redirect('/updates/' . $id);
        }
        Database::update('software_releases', [
            'status' => 'published',
            'release_date' => $release['release_date'] ?: date('Y-m-d'),
            'archive_path' => $file['file_path'],
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $id]);
        $this->audit('release.published', 'release', $id, 'Rilis ' . $release['version'] . ' dipublikasikan');
        flash('success', 'Rilis Dipublikasikan', 'Instalasi dapat memeriksa dan mengunduh rilis ini melalui API.', ['sticky' => true]);
        redirect('/updates/' . $id);
    }

    public function deploy(string $id): void
    {
        $this->authorize('releases.manage');
        $release = Database::fetch("SELECT * FROM software_releases WHERE id = ? AND status = 'published' AND deleted_at IS NULL", [(int) $id]);
        if (!$release) {
            flash('error', 'Rilis Belum Siap', 'Publikasikan rilis sebelum menandai target distribusi.');
            redirect('/updates/' . $id);
        }

        // Target distribusi adalah PAKET, bukan instalasi: semua instalasi aktif
        // yang memakai paket terpilih akan menerima pembaruan ini.
        $allPackages = $this->request->boolean('all_packages');
        $packageIds = array_values(array_unique(array_filter(
            array_map('intval', (array) $this->request->input('package_ids', [])),
            static fn (int $value): bool => $value > 0
        )));
        if (!$allPackages && $packageIds === []) {
            flash('error', 'Target Kosong', 'Pilih paket yang berhak menerima pembaruan ini.');
            redirect('/updates/' . $id);
        }

        $packages = [];
        if (!$allPackages) {
            $placeholders = implode(',', array_fill(0, count($packageIds), '?'));
            $packages = Database::fetchAll(
                "SELECT id, code, name FROM packages
                 WHERE deleted_at IS NULL
                   AND COALESCE(perpetual_update_entitlement, 'included') <> 'none'
                   AND id IN ({$placeholders}) ORDER BY name",
                $packageIds
            );
            if (count($packages) !== count($packageIds)) {
                flash('error', 'Paket Tidak Valid', 'Paket target harus aktif dan memiliki hak pembaruan.');
                redirect('/updates/' . $id);
            }
        }
        $codes = array_map(static fn (array $row): string => (string) $row['code'], $packages);

        $installations = Database::fetchAll(
            "SELECT i.id, i.customer_id,
                (SELECT p.code FROM licenses l JOIN packages p ON p.id = l.package_id
                 WHERE l.installation_id = i.id AND l.deleted_at IS NULL
                 ORDER BY l.id DESC LIMIT 1) AS package_code,
                (SELECT l.update_entitlement FROM licenses l
                 WHERE l.installation_id = i.id AND l.deleted_at IS NULL
                 ORDER BY l.id DESC LIMIT 1) AS license_update_entitlement
             FROM installations i
             WHERE i.deleted_at IS NULL AND i.status = 'active'"
        );
        $targets = array_values(array_filter(
            $installations,
            static function (array $row) use ($allPackages, $codes): bool {
                if ($row['package_code'] === null) {
                    return false;
                }
                // Paket tanpa hak pembaruan tidak boleh masuk target, sekalipun
                // dipilih lewat "Semua paket".
                if (LicenseService::updateEntitlement(['update_entitlement' => $row['license_update_entitlement']]) === 'none') {
                    return false;
                }
                if ($allPackages) {
                    return true;
                }
                return in_array((string) $row['package_code'], $codes, true);
            }
        ));

        $now = date('Y-m-d H:i:s');
        [$created, $removed] = Database::transaction(function () use ($id, $packages, $codes, $targets, $now, $release): array {
            Database::delete('release_target_packages', 'release_id = ?', [(int) $id]);
            foreach ($packages as $package) {
                Database::insert('release_target_packages', [
                    'release_id' => (int) $id,
                    'package_id' => (int) $package['id'],
                    'created_at' => $now,
                ]);
            }
            Database::update('software_releases', [
                'target_package_codes' => $codes ? json_encode($codes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'updated_at' => $now,
            ], 'id = ?', [(int) $id]);

            $targetIds = array_map(static fn (array $row): int => (int) $row['id'], $targets);
            $removed = 0;
            foreach (Database::fetchAll(
                "SELECT id, installation_id FROM update_deployments WHERE release_id = ? AND status IN ('pending','downloading')",
                [(int) $id]
            ) as $pending) {
                if (in_array((int) $pending['installation_id'], $targetIds, true)) {
                    continue;
                }
                Database::delete('update_deployments', 'id = ?', [(int) $pending['id']]);
                $removed++;
            }

            $created = 0;
            foreach ($targets as $target) {
                $exists = Database::fetch(
                    'SELECT id FROM update_deployments WHERE release_id = ? AND installation_id = ?',
                    [(int) $id, (int) $target['id']]
                );
                if ($exists) {
                    continue;
                }
                $license = Database::fetch(
                    'SELECT id FROM licenses WHERE installation_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1',
                    [(int) $target['id']]
                );
                Database::insert('update_deployments', [
                    'release_id' => (int) $id,
                    'installation_id' => (int) $target['id'],
                    'license_id' => $license ? (int) $license['id'] : null,
                    'status' => 'pending',
                    'target_version' => $release['version'],
                    'attempt_count' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $created++;
            }
            return [$created, $removed];
        });

        $this->audit('release.deployed', 'release', $id, 'Target paket distribusi diperbarui', [
            'packages' => $codes,
            'all_packages' => $allPackages,
            'deployments_created' => $created,
            'deployments_removed' => $removed,
        ]);

        if ($created > 0) {
            $label = $allPackages ? 'semua paket' : (string) count($codes) . ' paket';
            flash('success', 'Target Ditandai', $label . ' disimpan. ' . $created . ' instalasi aktif dibuka untuk pembaruan.', ['sticky' => true]);
        } else {
            flash('warning', 'Target Paket Disimpan', 'Belum ada instalasi aktif pada paket terpilih yang perlu dibuka.');
        }
        redirect('/updates/' . $id);
    }

    public function deployments(): void
    {
        $this->authorize('releases.view');
        UpdateService::reconcileDeployments();
        $status = (string) $this->request->query('status', '');
        $page = max(1, (int) $this->request->query('page', 1));
        $where = ['1 = 1'];
        $params = [];
        if (in_array($status, ['pending', 'downloading', 'installed', 'failed', 'rolled_back'], true)) {
            $where[] = 'ud.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);
        $join = 'FROM update_deployments ud JOIN software_releases r ON r.id = ud.release_id JOIN installations i ON i.id = ud.installation_id JOIN customers c ON c.id = i.customer_id';
        $total = (int) Database::value("SELECT COUNT(*) {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 25);
        $rows = Database::fetchAll(
            "SELECT ud.*, r.version, r.name AS release_name, i.installation_id AS installation_public_id, i.name AS installation_name, i.domain, c.name AS customer_name
             {$join} WHERE {$whereSql} ORDER BY ud.updated_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $counts = [
            'pending' => (int) Database::value("SELECT COUNT(*) FROM update_deployments WHERE status IN ('pending','downloading')"),
            'installed' => (int) Database::value("SELECT COUNT(*) FROM update_deployments WHERE status = 'installed'"),
            'failed' => (int) Database::value("SELECT COUNT(*) FROM update_deployments WHERE status = 'failed'"),
            'rolled_back' => (int) Database::value("SELECT COUNT(*) FROM update_deployments WHERE status = 'rolled_back'"),
        ];
        $this->view('updates/deployments', [
            'title' => 'Status Distribusi',
            'rows' => $rows,
            'meta' => $meta,
            'status' => $status,
            'counts' => $counts,
            'breadcrumbs' => [['label' => 'Rilis & Update', 'url' => url('/updates')], ['label' => 'Distribusi']],
        ]);
    }

    public function updateDeployment(string $id): void
    {
        $this->authorize('releases.manage');
        $deployment = Database::fetch('SELECT * FROM update_deployments WHERE id = ?', [(int) $id]);
        if (!$deployment) $this->abort(404, 'Distribusi tidak ditemukan.');
        $data = $this->validateOrBack([
            'status' => 'required|in:pending,downloading,installed,failed,rolled_back',
            'error_message' => 'nullable|max:1000',
        ], '/updates/deployments');
        $now = date('Y-m-d H:i:s');
        Database::update('update_deployments', [
            'status' => $data['status'],
            'error_message' => $data['error_message'] ?: null,
            'installed_at' => $data['status'] === 'installed' ? $now : $deployment['installed_at'],
            'last_attempt_at' => $now,
            'attempt_count' => (int) $deployment['attempt_count'] + 1,
            'updated_at' => $now,
        ], 'id = ?', [(int) $id]);
        if ($data['status'] === 'installed') {
            Database::update('installations', ['app_version' => $deployment['target_version'], 'updated_at' => $now], 'id = ?', [(int) $deployment['installation_id']]);
        }
        $this->audit('deployment.updated', 'update_deployment', $id, 'Status distribusi menjadi ' . $data['status']);
        flash('success', 'Status Distribusi Disimpan', 'Status deployment diperbarui.', ['sticky' => true]);
        back('/updates/deployments');
    }

    public function sign(string $id): void
    {
        $this->authorize('releases.manage');
        $release = Database::fetch('SELECT * FROM software_releases WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$release) $this->abort(404, 'Rilis tidak ditemukan.');
        $file = Database::fetch('SELECT * FROM release_files WHERE release_id = ? ORDER BY id LIMIT 1', [(int) $id]);
        if (!$file) {
            flash('error', 'Paket Tidak Ada', 'Unggah paket rilis sebelum menandatangani.');
            redirect('/updates/' . $id);
        }
        $absolute = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $file['file_path']);
        if (!is_file($absolute)) {
            flash('error', 'File Hilang', 'File paket rilis tidak ditemukan di penyimpanan.');
            redirect('/updates/' . $id);
        }
        try {
            // Pastikan checksum DB mengikuti byte ZIP aktual sebelum tanda tangan ulang.
            $checksum = hash_file('sha256', $absolute);
            if (!is_string($checksum) || strlen($checksum) !== 64) {
                throw new \RuntimeException('Checksum paket tidak dapat dihitung.');
            }
            Database::update('release_files', [
                'checksum_sha256' => strtolower($checksum),
                'file_size' => (int) (filesize($absolute) ?: 0),
            ], 'id = ?', [(int) $file['id']]);
            $signature = SigningService::sign($checksum, SigningService::RELEASE);
            $keyId = SigningService::keyId(SigningService::RELEASE);
            if (!SigningService::verify($checksum, $signature, SigningService::RELEASE, $keyId)) {
                throw new \RuntimeException('Signature hasil tanda tangan tidak dapat diverifikasi dengan public key aktif.');
            }
        } catch (\Throwable $e) {
            ClientReleaseService::writeReleaseErrorLog($e, [
                'event' => 'release_sign_failed',
                'release_id' => (int) $id,
                'version' => (string) $release['version'],
                'file_path' => (string) $file['file_path'],
            ]);
            flash('error', 'Penandatanganan Gagal', $e->getMessage());
            redirect('/updates/' . $id);
        }
        $now = date('Y-m-d H:i:s');
        Database::transaction(function () use ($id, $file, $signature, $keyId, $now): void {
            Database::update('software_releases', [
                'signature' => $signature,
                'signature_algorithm' => 'ed25519',
                'signing_key_id' => $keyId,
                'signed_at' => $now,
                'updated_at' => $now,
            ], 'id = ?', [(int) $id]);
            Database::update('release_files', [
                'signature' => $signature,
                'signature_algorithm' => 'ed25519',
                'signing_key_id' => $keyId,
                'signed_at' => $now,
            ], 'id = ?', [(int) $file['id']]);
        });
        $this->audit('release.signed', 'release', $id, 'Rilis ' . $release['version'] . ' ditandatangani Ed25519', ['key_id' => $keyId]);
        flash('success', 'Rilis Ditandatangani', 'Checksum SHA-256 ditandatangani dengan kunci ' . $keyId . '.', ['sticky' => true]);
        redirect('/updates/' . $id);
    }

    private function normalizeJsonInput(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') return null;
        $decoded = json_decode($value, true);
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('Dependensi harus berupa JSON array/objek yang valid.');
        }
        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function downloadFile(string $id): void
    {
        $this->authorize('releases.view');
        $file = Database::fetch('SELECT * FROM release_files WHERE id = ?', [(int) $id]);
        if (!$file) $this->abort(404, 'File rilis tidak ditemukan.');
        UploadService::serve((string) $file['file_path'], (string) $file['file_name'], 'application/zip');
    }
}
