<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\BrandingLogo;
use App\Core\Controller;
use App\Core\Database;
use App\Core\UploadService;
use App\Services\FeatureRegistryService;
use App\Services\PackageConfigService;

final class SettingController extends Controller
{
    public function index(): void
    {
        $this->authorize('settings.view');
        $settings = Database::fetchAll('SELECT * FROM system_settings ORDER BY setting_group, label');
        $groups = [];
        foreach ($settings as $setting) {
            $groups[(string) $setting['setting_group']][] = $setting;
        }
        // Sinkronisasi SIMAD punya halaman khusus dengan validasi dan status instalasi.
        unset($groups['sync']);
        $groupLabels = [
            'business' => 'Bisnis', 'payment' => 'Pembayaran', 'invoice' => 'Invoice',
            'license' => 'Lisensi', 'notifications' => 'Notifikasi', 'email' => 'Email', 'whatsapp' => 'WhatsApp',
        ];
        $this->view('settings/index', [
            'title' => 'Pengaturan',
            'groups' => $groups,
            'groupLabels' => $groupLabels,
            'businessLogo' => BrandingLogo::url(),
            'breadcrumbs' => [['label' => 'Pengaturan']],
        ]);
    }

    public function update(): void
    {
        $this->authorize('settings.manage');
        $logoFile = $this->request->file('business_logo');
        $removeLogo = $this->request->boolean('remove_business_logo');
        if (($logoFile && !empty($logoFile['name'])) || $removeLogo) {
            $this->validateOrBack([]);
            try {
                if ($logoFile && !empty($logoFile['name'])) {
                    BrandingLogo::replace($logoFile, Auth::id());
                    $this->audit('settings.logo_updated', 'setting', 'business_logo', 'Logo bisnis diperbarui');
                } else {
                    BrandingLogo::remove(Auth::id());
                    $this->audit('settings.logo_removed', 'setting', 'business_logo', 'Logo bisnis dihapus');
                }
            } catch (\Throwable $e) {
                flash('error', 'Logo Gagal Diperbarui', $e->getMessage());
                redirect('/settings');
            }
        }
        $payload = (array) $this->request->input('settings', []);
        $known = Database::fetchAll("SELECT setting_key, setting_type FROM system_settings WHERE setting_group <> 'sync'");
        $types = array_column($known, 'setting_type', 'setting_key');
        $updated = 0;
        foreach ($types as $key => $type) {
            if (!array_key_exists($key, $payload)) {
                if ($type === 'boolean') {
                    Database::update('system_settings', ['setting_value' => '0', 'updated_by' => Auth::id()], 'setting_key = ?', [$key]);
                }
                continue;
            }
            $value = $payload[$key];
            if (is_array($value)) $value = implode(',', $value);
            $value = trim((string) $value);
            if ($type === 'number' && $value !== '' && !is_numeric($value)) {
                continue;
            }
            if ($type === 'boolean') {
                $value = in_array($value, ['1', 'on', 'true'], true) ? '1' : '0';
            }
            if ($key === 'tax_percent') {
                $value = (string) max(0, min(100, (float) $value));
            }
            Database::update('system_settings', ['setting_value' => $value, 'updated_by' => Auth::id()], 'setting_key = ?', [$key]);
            $updated++;
        }
        $this->audit('settings.updated', 'setting', null, $updated . ' pengaturan diperbarui');
        flash('success', 'Pengaturan Disimpan', 'Perubahan konfigurasi bisnis diterapkan.');
        redirect('/settings');
    }

    public function sync(): void
    {
        $this->authorize('settings.view');
        $settings = Database::fetchAll("SELECT * FROM system_settings WHERE setting_group = 'sync' ORDER BY label");
        $installations = Database::fetchAll(
            "SELECT i.*, c.name AS customer_name, c.customer_number,
                    l.id AS license_id, l.license_number, l.status AS license_status, l.ends_at AS license_ends_at,
                    p.name AS package_name, p.code AS package_code,
                    (SELECT fsl.received_at FROM feature_sync_logs fsl WHERE fsl.installation_id = i.id ORDER BY fsl.id DESC LIMIT 1) AS last_manifest_at,
                    (SELECT fsl.manifest_version FROM feature_sync_logs fsl WHERE fsl.installation_id = i.id ORDER BY fsl.id DESC LIMIT 1) AS last_manifest_version,
                    (SELECT fsl.created_count FROM feature_sync_logs fsl WHERE fsl.installation_id = i.id ORDER BY fsl.id DESC LIMIT 1) AS last_created_count,
                    (SELECT fsl.updated_count FROM feature_sync_logs fsl WHERE fsl.installation_id = i.id ORDER BY fsl.id DESC LIMIT 1) AS last_updated_count
             FROM installations i
             JOIN customers c ON c.id = i.customer_id
             LEFT JOIN licenses l ON l.id = (SELECT id FROM licenses WHERE installation_id = i.id AND deleted_at IS NULL ORDER BY id DESC LIMIT 1)
             LEFT JOIN packages p ON p.id = l.package_id
             WHERE i.deleted_at IS NULL
             ORDER BY (i.last_seen_at IS NULL), i.last_seen_at DESC, i.name"
        );
        $stats = [
            'total' => count($installations),
            'active' => 0,
            'pending' => 0,
            'synced_24h' => (int) Database::value('SELECT COUNT(DISTINCT installation_id) FROM feature_sync_logs WHERE received_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'),
            'connected' => 0,
        ];
        foreach ($installations as $installation) {
            if (($installation['status'] ?? '') === 'active') {
                $stats['active']++;
            }
            if (!empty($installation['feature_sync_requested_at'])) {
                $stats['pending']++;
            }
            if (!empty($installation['api_secret_encrypted'])) {
                $stats['connected']++;
            }
        }
        $this->view('settings/sync', [
            'title' => 'Sinkronisasi SIMAD',
            'settings' => $settings,
            'installations' => $installations,
            'stats' => $stats,
            'config' => PackageConfigService::current(),
            'superadminUrl' => SBM_BASE_URL,
            'configEndpoint' => url('/api/v1/package/config'),
            'manifestEndpoint' => url('/api/v1/features/sync'),
            'breadcrumbs' => [['label' => 'Pengaturan', 'url' => url('/settings')], ['label' => 'Sinkronisasi SIMAD']],
        ]);
    }

    public function updateSync(): void
    {
        $this->authorize('settings.manage');
        $allowed = ['sync_auto_request', 'sync_request_interval_hours', 'sync_offline_tolerance_days'];
        $keys = array_column(
            Database::fetchAll("SELECT setting_key FROM system_settings WHERE setting_group = 'sync'"),
            'setting_key'
        );
        $updated = 0;
        foreach ($keys as $key) {
            if (!in_array($key, $allowed, true)) {
                continue;
            }
            if ($key === 'sync_auto_request') {
                $value = $this->request->boolean($key) ? '1' : '0';
            } else {
                $value = (string) max(1, min(365, (int) $this->request->input($key, 0)));
            }
            Database::update('system_settings', ['setting_value' => $value, 'updated_by' => Auth::id()], 'setting_key = ?', [$key]);
            $updated++;
        }
        \App\Core\Settings::forget();
        $this->audit('settings.sync_updated', 'setting', null, $updated . ' pengaturan sinkronisasi diperbarui');
        flash('success', 'Pengaturan Sinkronisasi Disimpan', 'Kebijakan sinkronisasi manifest dan toleransi offline diperbarui.');
        redirect('/settings/sync');
    }

    public function requestSync(string $id = ''): void
    {
        $this->authorize('catalog.sync');
        $installationId = $id !== '' ? (int) $id : null;
        if ($installationId !== null) {
            $installation = Database::fetch('SELECT * FROM installations WHERE id = ? AND deleted_at IS NULL', [$installationId]);
            if (!$installation) {
                $this->abort(404, 'Instalasi tidak ditemukan.');
            }
        }
        $count = FeatureRegistryService::requestSync($installationId);
        $this->audit('feature.sync.requested', 'installation', $installationId !== null ? (string) $installationId : null, 'Permintaan sinkronisasi manifest fitur dikirim ke ' . $count . ' instalasi.');
        if ($count === 0) {
            flash('warning', 'Tidak Ada Sinkronisasi Baru', 'Instalasi belum teraktivasi, nonaktif, atau baru saja diminta sinkronisasi. Tunggu jeda minimal sesuai pengaturan.');
        } else {
            flash('success', 'Sinkronisasi Diminta', $count . ' instalasi akan mengirim manifest pada permintaan konfigurasi berikutnya.');
        }
        redirect('/settings/sync');
    }

    public function auditLog(): void
    {
        $this->authorize('audit.view');
        $q = trim((string) $this->request->query('q', ''));
        $action = (string) $this->request->query('action', '');
        $page = max(1, (int) $this->request->query('page', 1));
        $where = ['1 = 1'];
        $params = [];
        if ($q !== '') {
            $where[] = '(a.action LIKE ? OR a.description LIKE ? OR a.actor_name LIKE ? OR a.entity_type LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($action !== '') {
            $where[] = 'a.action LIKE ?';
            $params[] = $action . '%';
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM audit_logs a WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 30);
        $logs = Database::fetchAll(
            "SELECT a.*, ad.name AS admin_name FROM audit_logs a LEFT JOIN admins ad ON ad.id = a.admin_id
             WHERE {$whereSql} ORDER BY a.id DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $actions = Database::fetchAll('SELECT DISTINCT SUBSTRING_INDEX(action, ".", 1) AS prefix FROM audit_logs ORDER BY prefix');
        $this->view('settings/audit', [
            'title' => 'Audit Log',
            'logs' => $logs,
            'meta' => $meta,
            'q' => $q,
            'action' => $action,
            'actions' => $actions,
            'breadcrumbs' => [['label' => 'Pengaturan', 'url' => url('/settings')], ['label' => 'Audit Log']],
        ]);
    }

    public function backup(): void
    {
        $this->authorize('backup.manage');
        $files = $this->backupFiles();
        $this->view('settings/backup', [
            'title' => 'Backup Database',
            'files' => $files,
            'breadcrumbs' => [['label' => 'Pengaturan', 'url' => url('/settings')], ['label' => 'Backup']],
        ]);
    }

    public function createBackup(): void
    {
        $this->authorize('backup.manage');
        $directory = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'backups';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            flash('error', 'Backup Gagal', 'Folder backup tidak dapat dibuat.');
            redirect('/settings/backup');
        }
        $name = 'backup-' . date('Ymd-His') . '.sql';
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        try {
            $sql = $this->dumpDatabase();
            if (file_put_contents($path, $sql, LOCK_EX) === false) {
                throw new \RuntimeException('File backup tidak dapat ditulis.');
            }
            @chmod($path, 0640);
        } catch (\Throwable $e) {
            flash('error', 'Backup Gagal', $e->getMessage());
            redirect('/settings/backup');
        }
        $this->audit('backup.created', 'backup', $name, 'Backup database dibuat', ['size' => filesize($path)]);
        flash('success', 'Backup Dibuat', $name . ' tersimpan di penyimpanan privat.');
        redirect('/settings/backup');
    }

    public function downloadBackup(string $file): void
    {
        $this->authorize('backup.manage');
        $safe = basename($file);
        if (!preg_match('/^[A-Za-z0-9._-]+\.sql$/', $safe)) {
            $this->abort(400, 'Nama file backup tidak valid.');
        }
        $path = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . $safe;
        if (!is_file($path)) {
            $this->abort(404, 'File backup tidak ditemukan.');
        }
        $this->audit('backup.downloaded', 'backup', $safe, 'Backup database diunduh');
        UploadService::serve('backups/' . $safe, $safe, 'application/sql');
    }

    private function backupFiles(): array
    {
        $directory = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'backups';
        if (!is_dir($directory)) return [];
        $files = [];
        foreach (glob($directory . DIRECTORY_SEPARATOR . '*.sql') ?: [] as $path) {
            $files[] = [
                'name' => basename($path),
                'size' => filesize($path) ?: 0,
                'modified' => date('Y-m-d H:i:s', filemtime($path) ?: time()),
            ];
        }
        usort($files, static fn ($a, $b) => strcmp($b['name'], $a['name']));
        return $files;
    }

    private function dumpDatabase(): string
    {
        $pdo = Database::pdo();
        $database = (string) config('db.database');
        $out = "-- SIMAD Business backup\n-- Database: {$database}\n-- Generated: " . date('Y-m-d H:i:s') . "\n\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $table = (string) $table;
            $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $table) . '`')->fetch(\PDO::FETCH_ASSOC);
            $out .= '-- Table `' . $table . "`\nDROP TABLE IF EXISTS `" . $table . "`;\n" . (($create['Create Table'] ?? '') . ";\n\n");
            $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '', $table) . '`')->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $columns = array_map(static fn ($column) => '`' . str_replace('`', '', (string) $column) . '`', array_keys($row));
                $values = array_map(static fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), array_values($row));
                $out .= 'INSERT INTO `' . $table . '` (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ");\n";
            }
            $out .= "\n";
        }
        $out .= "SET FOREIGN_KEY_CHECKS = 1;\n";
        return $out;
    }
}
