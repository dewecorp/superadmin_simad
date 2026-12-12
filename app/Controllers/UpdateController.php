<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\UploadService;
use App\Services\SigningService;

final class UpdateController extends Controller
{
    public function index(): void
    {
        $this->authorize('releases.view');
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

        $this->view('updates/index', [
            'title' => 'Rilis & Update',
            'releases' => $releases,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'channel' => $channel,
            'counts' => $counts,
            'breadcrumbs' => [['label' => 'Rilis & Update']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('releases.manage');
        $data = $this->validateOrBack([
            'version' => 'required|max:30|unique:software_releases,version',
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
            'target_package_codes' => 'nullable',
            'is_mandatory' => 'nullable',
        ], '/updates');
        $file = $this->request->file('package');
        if (!$file || empty($file['name'])) {
            flash('error', 'Paket Wajib', 'Unggah paket rilis (ZIP) agar checksum dapat dihitung.');
            redirect('/updates');
        }
        try {
            $stored = UploadService::store($file, 'releases/' . preg_replace('/[^0-9A-Za-z._-]/', '_', $data['version']), (array) config('uploads.release_mimes'), 200 * 1024 * 1024);
            $absolute = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $stored['file_path']);
            $checksum = hash_file('sha256', $absolute);
            $signature = SigningService::signFile($absolute, SigningService::RELEASE);
            $keyId = SigningService::keyId(SigningService::RELEASE);
            $releaseId = Database::transaction(function () use ($data, $stored, $checksum, $signature, $keyId): int {
                $now = date('Y-m-d H:i:s');
                $id = Database::insert('software_releases', [
                    'version' => $data['version'],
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
                    'target_package_codes' => $this->normalizePackageCodes($data['target_package_codes'] ?? null),
                    'signature' => $signature,
                    'signature_algorithm' => 'ed25519',
                    'signing_key_id' => $keyId,
                    'signed_at' => $now,
                    'is_mandatory' => !empty($data['is_mandatory']) ? 1 : 0,
                    'status' => 'draft',
                    'created_by' => Auth::id(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                Database::insert('release_files', [
                    'release_id' => $id,
                    'file_name' => $stored['original_name'],
                    'file_path' => $stored['file_path'],
                    'file_size' => (int) $stored['size_bytes'],
                    'checksum_sha256' => $checksum,
                    'signature' => $signature,
                    'signature_algorithm' => 'ed25519',
                    'signing_key_id' => $keyId,
                    'signed_at' => $now,
                    'mime_type' => $stored['mime_type'],
                    'created_at' => $now,
                ]);
                $this->syncTargetPackages($id, (array) $this->request->input('package_ids', []));
                return $id;
            });
        } catch (\Throwable $e) {
            flash('error', 'Rilis Gagal Dibuat', $e->getMessage());
            redirect('/updates');
        }
        $this->audit('release.created', 'release', (string) $releaseId, 'Rilis ' . $data['version'] . ' dibuat', ['checksum' => $checksum]);
        flash('success', 'Rilis Dibuat', 'Paket tersimpan dengan checksum SHA-256. Publikasikan setelah verifikasi.');
        redirect('/updates/' . $releaseId);
    }

    public function show(string $id): void
    {
        $this->authorize('releases.view');
        $release = Database::fetch('SELECT r.*, a.name AS creator_name FROM software_releases r LEFT JOIN admins a ON a.id = r.created_by WHERE r.id = ? AND r.deleted_at IS NULL', [(int) $id]);
        if (!$release) $this->abort(404, 'Rilis tidak ditemukan.');
        $files = Database::fetchAll('SELECT * FROM release_files WHERE release_id = ? ORDER BY id', [(int) $id]);
        $deployments = Database::fetchAll(
            'SELECT ud.*, i.installation_id AS installation_public_id, i.name AS installation_name, i.domain, c.name AS customer_name
             FROM update_deployments ud JOIN installations i ON i.id = ud.installation_id JOIN customers c ON c.id = i.customer_id
             WHERE ud.release_id = ? ORDER BY ud.created_at DESC',
            [(int) $id]
        );
        $installations = Database::fetchAll(
            "SELECT i.id, i.installation_id, i.name, i.domain, i.app_version, c.name AS customer_name
             FROM installations i JOIN customers c ON c.id = i.customer_id
             WHERE i.deleted_at IS NULL AND i.status = 'active' ORDER BY c.name"
        );
        $packages = Database::fetchAll(
            "SELECT p.id, p.code, p.name, p.distribution FROM packages p
             WHERE p.deleted_at IS NULL AND p.status = 'active' AND p.is_addon = 0 ORDER BY p.name"
        );
        $targetPackages = array_map('intval', array_column(
            Database::fetchAll('SELECT package_id FROM release_target_packages WHERE release_id = ?', [(int) $id]),
            'package_id'
        ));
        $targetCodes = UpdateService::targetPackageCodes((int) $id);
        $this->view('updates/show', [
            'title' => 'Rilis ' . $release['version'],
            'release' => $release,
            'files' => $files,
            'deployments' => $deployments,
            'installations' => $installations,
            'packages' => $packages,
            'targetPackages' => $targetPackages,
            'targetCodes' => $targetCodes,
            'breadcrumbs' => [['label' => 'Rilis & Update', 'url' => url('/updates')], ['label' => $release['version']]],
        ]);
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
            'target_package_codes' => 'nullable',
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
            'target_package_codes' => $this->normalizePackageCodes($data['target_package_codes'] ?? null),
            'is_mandatory' => !empty($data['is_mandatory']) ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $id]);
        $this->syncTargetPackages((int) $id, (array) $this->request->input('package_ids', []));
        $this->audit('release.updated', 'release', $id, 'Rilis ' . $release['version'] . ' diperbarui');
        flash('success', 'Rilis Diperbarui', 'Metadata rilis disimpan.');
        redirect('/updates/' . $id);
    }

    public function publish(string $id): void
    {
        $this->authorize('releases.manage');
        $release = Database::fetch('SELECT * FROM software_releases WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$release) $this->abort(404, 'Rilis tidak ditemukan.');
        $file = Database::fetch('SELECT * FROM release_files WHERE release_id = ? LIMIT 1', [(int) $id]);
        if (!$file || strlen((string) $file['checksum_sha256']) !== 64) {
            flash('error', 'Paket Tidak Valid', 'Rilis harus memiliki paket dengan checksum SHA-256 sebelum dipublikasikan.');
            redirect('/updates/' . $id);
        }
        if ((string) setting('update_require_signature', '1') === '1' && empty($release['signature'])) {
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
        flash('success', 'Rilis Dipublikasikan', 'Instalasi dapat memeriksa dan mengunduh rilis ini melalui API.');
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
        $all = $this->request->boolean('all');
        $installationIds = array_map('intval', (array) $this->request->input('installation_ids', []));
        if (!$all && !$installationIds) {
            flash('error', 'Target Kosong', 'Pilih instalasi target atau tandai semua instalasi aktif.');
            redirect('/updates/' . $id);
        }
        $targets = $all
            ? Database::fetchAll("SELECT i.id, i.customer_id FROM installations i WHERE i.deleted_at IS NULL AND i.status = 'active'")
            : Database::fetchAll('SELECT i.id, i.customer_id FROM installations i WHERE i.deleted_at IS NULL AND i.id IN (' . implode(',', array_fill(0, count($installationIds), '?')) . ')', $installationIds);
        if (!$targets) {
            flash('warning', 'Tidak Ada Target', 'Tidak ada instalasi aktif yang cocok.');
            redirect('/updates/' . $id);
        }
        $created = 0;
        foreach ($targets as $target) {
            $exists = Database::fetch('SELECT id FROM update_deployments WHERE release_id = ? AND installation_id = ?', [(int) $id, (int) $target['id']]);
            if ($exists) continue;
            $license = Database::fetch('SELECT id FROM licenses WHERE installation_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1', [(int) $target['id']]);
            Database::insert('update_deployments', [
                'release_id' => (int) $id,
                'installation_id' => (int) $target['id'],
                'license_id' => $license ? (int) $license['id'] : null,
                'status' => 'pending',
                'target_version' => $release['version'],
                'attempt_count' => 0,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $created++;
        }
        $this->audit('release.deployed', 'release', $id, $created . ' target distribusi ditambahkan');
        flash('success', 'Target Ditandai', $created . ' instalasi ditambahkan ke daftar distribusi rilis.');
        redirect('/updates/' . $id);
    }

    public function deployments(): void
    {
        $this->authorize('releases.view');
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
        flash('success', 'Status Distribusi Disimpan', 'Status deployment diperbarui.');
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
            $signature = SigningService::signFile($absolute, SigningService::RELEASE);
            $keyId = SigningService::keyId(SigningService::RELEASE);
        } catch (\Throwable $e) {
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
        flash('success', 'Rilis Ditandatangani', 'Checksum SHA-256 ditandatangani dengan kunci ' . $keyId . '.');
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

    private function normalizePackageCodes(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') return null;
        $codes = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $value) ?: [])));
        return $codes ? json_encode($codes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    }

    private function syncTargetPackages(int $releaseId, array $packageIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $packageIds), static fn (int $id) => $id > 0)));
        Database::delete('release_target_packages', 'release_id = ?', [$releaseId]);
        foreach ($ids as $packageId) {
            $exists = Database::value('SELECT COUNT(*) FROM packages WHERE id = ? AND deleted_at IS NULL AND is_addon = 0', [$packageId]);
            if ((int) $exists === 0) continue;
            Database::insert('release_target_packages', [
                'release_id' => $releaseId,
                'package_id' => $packageId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public function downloadFile(string $id): void
    {
        $this->authorize('releases.view');
        $file = Database::fetch('SELECT * FROM release_files WHERE id = ?', [(int) $id]);
        if (!$file) $this->abort(404, 'File rilis tidak ditemukan.');
        UploadService::serve((string) $file['file_path'], (string) $file['file_name'], 'application/zip');
    }
}
