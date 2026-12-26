<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiGuard;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\ClientBackupService;
use App\Services\LicenseService;
use App\Services\SecurityDiagnosticsService;
use App\Services\SimadProfileService;
use App\Services\UpdateService;

final class MonitoringController extends Controller
{
    public function index(): void
    {
        $this->authorize('monitoring.view');
        LicenseService::syncStatuses();
        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $consent = (string) $this->request->query('consent', '');
        $page = max(1, (int) $this->request->query('page', 1));

        $where = ['i.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(i.installation_id LIKE ? OR i.name LIKE ? OR i.domain LIKE ? OR c.name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if (in_array($status, ['active', 'inactive', 'suspended'], true)) {
            $where[] = 'i.status = ?';
            $params[] = $status;
        }
        if ($consent === 'yes' || $consent === 'no') {
            $where[] = 'i.monitoring_consent = ?';
            $params[] = $consent === 'yes' ? 1 : 0;
        }
        $whereSql = implode(' AND ', $where);
        $join = 'FROM installations i JOIN customers c ON c.id = i.customer_id';
        $total = (int) Database::value("SELECT COUNT(*) {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 20);
        $installations = Database::fetchAll(
            "SELECT i.*, c.name AS customer_name, c.customer_number,
                    l.license_number, l.status AS license_status, l.ends_at,
                    (SELECT COUNT(*) FROM installation_heartbeats h WHERE h.installation_id = i.id AND h.received_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS heartbeats_7d,
                    (SELECT received_at FROM installation_heartbeats h WHERE h.installation_id = i.id ORDER BY h.received_at DESC LIMIT 1) AS last_heartbeat_at
             {$join} LEFT JOIN licenses l ON l.id = (SELECT id FROM licenses WHERE installation_id = i.id AND deleted_at IS NULL ORDER BY id DESC LIMIT 1)
             WHERE {$whereSql} ORDER BY COALESCE(i.last_seen_at, i.created_at) DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $counts = [
            'total' => (int) Database::value('SELECT COUNT(*) FROM installations WHERE deleted_at IS NULL'),
            'online' => (int) Database::value("SELECT COUNT(*) FROM installations WHERE deleted_at IS NULL AND last_seen_at >= DATE_SUB(NOW(), INTERVAL 48 HOUR)"),
            'consent' => (int) Database::value('SELECT COUNT(*) FROM installations WHERE deleted_at IS NULL AND monitoring_consent = 1'),
            'no_consent' => (int) Database::value('SELECT COUNT(*) FROM installations WHERE deleted_at IS NULL AND monitoring_consent = 0'),
            'security_high' => (int) Database::value("SELECT COUNT(*) FROM installations WHERE deleted_at IS NULL AND security_risk_level IN ('critical','high')"),
            'security_open' => (int) Database::value('SELECT COALESCE(SUM(security_open_findings), 0) FROM installations WHERE deleted_at IS NULL'),
        ];
        $this->view('monitoring/index', [
            'title' => 'Monitoring Instalasi',
            'installations' => $installations,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'consent' => $consent,
            'counts' => $counts,
            'breadcrumbs' => [['label' => 'Monitoring']],
        ]);
    }

    public function show(string $id): void
    {
        $this->authorize('monitoring.view');
        $installation = Database::fetch(
            'SELECT i.*, c.name AS customer_name, c.customer_number, c.phone, c.email FROM installations i JOIN customers c ON c.id = i.customer_id WHERE i.id = ? AND i.deleted_at IS NULL',
            [(int) $id]
        );
        if (!$installation) $this->abort(404, 'Instalasi tidak ditemukan.');
        $simadProfile = SimadProfileService::forCustomer((int) $installation['customer_id']);
        $licenses = Database::fetchAll('SELECT l.*, p.name AS package_name FROM licenses l JOIN packages p ON p.id = l.package_id WHERE l.installation_id = ? AND l.deleted_at IS NULL ORDER BY l.id DESC', [(int) $id]);
        $heartbeats = Database::fetchAll('SELECT * FROM installation_heartbeats WHERE installation_id = ? ORDER BY received_at DESC LIMIT 100', [(int) $id]);
        $lastHeartbeat = $heartbeats[0] ?? null;
        $activeLicense = null;
        foreach ($licenses as $license) {
            if (UpdateService::activeLicense($license)) {
                $activeLicense = $license;
                break;
            }
        }
        $updateResolution = UpdateService::resolve($installation, $activeLicense);
        $deployments = Database::fetchAll(
            'SELECT ud.*, r.version FROM update_deployments ud JOIN software_releases r ON r.id = ud.release_id WHERE ud.installation_id = ? AND ud.status = \'installed\' ORDER BY ud.updated_at DESC LIMIT 20',
            [(int) $id]
        );
        $policyHistories = Database::fetchAll(
            'SELECT h.*, a.name AS admin_name FROM installation_update_policy_histories h
             LEFT JOIN admins a ON a.id = h.admin_id
             WHERE h.installation_id = ? ORDER BY h.id DESC LIMIT 20',
            [(int) $id]
        );
        $publishedReleases = Database::fetchAll(
            "SELECT version, name FROM software_releases WHERE status = 'published' AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 50"
        );
        $clientEvents = Database::fetchAll(
            'SELECT * FROM simad_update_clients WHERE installation_id = ? ORDER BY id DESC LIMIT 30',
            [(int) $id]
        );
        $securityScans = Database::fetchAll(
            'SELECT * FROM security_scans WHERE installation_id = ? ORDER BY id DESC LIMIT 10',
            [(int) $id]
        );
        $latestSecurityScan = $securityScans[0] ?? null;
        $securityFindings = Database::fetchAll(
            "SELECT * FROM security_findings WHERE installation_id = ?
             ORDER BY FIELD(status, 'open', 'acknowledged', 'resolved', 'false_positive'),
                      FIELD(severity, 'critical', 'high', 'medium', 'low', 'info'),
                      last_seen_at DESC
             LIMIT 200",
            [(int) $id]
        );
        $securityFindingsTotal = (int) Database::value('SELECT COUNT(*) FROM security_findings WHERE installation_id = ?', [(int) $id]);
        try {
            $backupRequests = ClientBackupService::history((int) $id, 20);
        } catch (\Throwable $e) {
            error_log('Backup request history failed: ' . $e->getMessage());
            $backupRequests = [];
        }
        $secret = $_SESSION['installation_secret'][(int) $id] ?? null;
        unset($_SESSION['installation_secret'][(int) $id]);

        $this->view('monitoring/show', [
            'title' => $installation['name'],
            'installation' => $installation,
            'simadProfile' => $simadProfile,
            'licenses' => $licenses,
            'heartbeats' => $heartbeats,
            'lastHeartbeat' => $lastHeartbeat,
            'updateResolution' => $updateResolution,
            'deployments' => $deployments,
            'policyHistories' => $policyHistories,
            'publishedReleases' => $publishedReleases,
            'clientEvents' => $clientEvents,
            'securityScans' => $securityScans,
            'latestSecurityScan' => $latestSecurityScan,
            'securityFindings' => $securityFindings,
            'securityFindingsTotal' => $securityFindingsTotal,
            'securityCategories' => SecurityDiagnosticsService::CATEGORIES,
            'securitySeverities' => SecurityDiagnosticsService::SEVERITIES,
            'securityStatuses' => SecurityDiagnosticsService::STATUSES,
            'securityRiskLevels' => SecurityDiagnosticsService::RISK_LEVELS,
            'backupRequests' => $backupRequests,
            'backupStatuses' => ClientBackupService::STATUSES,
            'rotatedSecret' => $secret,
            'breadcrumbs' => [['label' => 'Monitoring', 'url' => url('/monitoring')], ['label' => $installation['installation_id']]],
        ]);
    }

    public function updatePolicy(string $id): void
    {
        $this->authorize('monitoring.manage');
        $data = $this->validateOrBack([
            'update_policy' => 'required|in:LATEST_ALLOWED,APPROVAL_REQUIRED,PINNED_VERSION',
            'pinned_version' => 'nullable|max:30',
            'update_channel' => 'required|in:stable,beta,security',
            'notes' => 'nullable|max:255',
        ], '/monitoring/' . $id);
        try {
            UpdateService::setPolicy(
                (int) $id,
                (string) $data['update_policy'],
                $data['pinned_version'] ?: null,
                Auth::id(),
                $data['notes'] ?: null
            );
            Database::update('installations', [
                'update_channel' => $data['update_channel'],
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $id]);
        } catch (\RuntimeException $e) {
            flash('error', 'Kebijakan Gagal Disimpan', $e->getMessage());
            redirect('/monitoring/' . $id);
        }
        $this->audit('installation.update_policy_changed', 'installation', $id, 'Kebijakan update menjadi ' . $data['update_policy']);
        flash('success', 'Kebijakan Update Disimpan', 'Kebijakan per instalasi diperbarui dan dicatat pada riwayat.');
        redirect('/monitoring/' . $id);
    }

    public function rotateSecret(string $id): void
    {
        $this->authorize('monitoring.manage');
        $installation = Database::fetch('SELECT * FROM installations WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$installation) $this->abort(404, 'Instalasi tidak ditemukan.');
        if ($installation['status'] !== 'active') {
            flash('error', 'Instalasi Tidak Aktif', 'Aktifkan instalasi sebelum merotasi API secret.');
            redirect('/monitoring/' . $id);
        }
        $secret = ApiGuard::rotateSecret((int) $installation['id']);
        $_SESSION['installation_secret'][(int) $installation['id']] = $secret;
        $this->audit('installation.secret_rotated', 'installation', $id, 'API secret instalasi dirotasi');
        flash('success', 'API Secret Dirotasi', 'Secret lama langsung tidak berlaku. Salin secret baru dari halaman ini.');
        redirect('/monitoring/' . $id);
    }

    public function updateSecurityFinding(string $id, string $findingId): void
    {
        $this->authorize('monitoring.manage');
        $installation = Database::fetch('SELECT id FROM installations WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$installation) $this->abort(404, 'Instalasi tidak ditemukan.');
        $data = $this->validateOrBack([
            'status' => 'required|in:open,acknowledged,resolved,false_positive',
            'note' => 'nullable|max:500',
        ], '/monitoring/' . $id . '#keamanan');
        try {
            SecurityDiagnosticsService::updateFindingStatus(
                (int) $id,
                (int) $findingId,
                (string) $data['status'],
                isset($data['note']) ? (string) $data['note'] : null,
                Auth::id()
            );
        } catch (\InvalidArgumentException $e) {
            flash('error', 'Status Temuan Gagal Diubah', $e->getMessage());
            redirect('/monitoring/' . $id . '#keamanan');
        }
        $this->audit(
            'security.finding_status_changed',
            'security_finding',
            (string) $findingId,
            'Status temuan keamanan menjadi ' . $data['status']
        );
        flash('success', 'Status Temuan Diperbarui', 'Status temuan keamanan berhasil disimpan.');
        redirect('/monitoring/' . $id . '#keamanan');
    }

    public function requestBackup(string $id): void
    {
        $this->authorize('monitoring.manage');
        $data = $this->validateOrBack([
            'reason' => 'nullable|max:255',
        ], '/monitoring/' . $id . '#backup');
        try {
            $result = ClientBackupService::request(
                (int) $id,
                Auth::id(),
                (string) ($data['reason'] ?? '')
            );
        } catch (\InvalidArgumentException $e) {
            flash('error', 'Permintaan Backup Gagal', $e->getMessage());
            redirect('/monitoring/' . $id . '#backup');
        } catch (\Throwable $e) {
            error_log('Backup request failed: ' . $e->getMessage());
            flash('error', 'Permintaan Backup Gagal', 'Permintaan backup tidak dapat disimpan.');
            redirect('/monitoring/' . $id . '#backup');
        }
        if (!empty($result['queued'])) {
            $reason = trim((string) ($data['reason'] ?? ''));
            $this->audit(
                'installation.backup_requested',
                'installation',
                $id,
                'Permintaan backup database client diantrikan' . ($reason !== '' ? ': ' . $reason : '.'),
                ['request_id' => (int) ($result['request']['id'] ?? 0)]
            );
            flash('success', 'Permintaan Backup Diantrikan', (string) ($result['message'] ?? 'Client akan memprosesnya saat heartbeat berikutnya.'));
        } else {
            flash('info', 'Permintaan Backup Masih Aktif', (string) ($result['message'] ?? 'Tunggu client memproses permintaan yang ada.'));
        }
        redirect('/monitoring/' . $id . '#backup');
    }

    public function cancelBackup(string $id, string $requestId): void
    {
        $this->authorize('monitoring.manage');
        try {
            ClientBackupService::cancel((int) $id, (int) $requestId);
        } catch (\InvalidArgumentException $e) {
            flash('error', 'Pembatalan Backup Gagal', $e->getMessage());
            redirect('/monitoring/' . $id . '#backup');
        } catch (\Throwable $e) {
            error_log('Backup cancel failed: ' . $e->getMessage());
            flash('error', 'Pembatalan Backup Gagal', 'Permintaan backup tidak dapat dibatalkan.');
            redirect('/monitoring/' . $id . '#backup');
        }
        $this->audit(
            'installation.backup_cancelled',
            'installation',
            $id,
            'Permintaan backup #' . (int) $requestId . ' dibatalkan.',
            ['request_id' => (int) $requestId]
        );
        flash('success', 'Permintaan Backup Dibatalkan', 'Permintaan backup tidak akan dijalankan client.');
        redirect('/monitoring/' . $id . '#backup');
    }
}
