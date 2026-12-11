<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\ApiGuard;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\LicenseService;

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
        $licenses = Database::fetchAll('SELECT l.*, p.name AS package_name FROM licenses l JOIN packages p ON p.id = l.package_id WHERE l.installation_id = ? AND l.deleted_at IS NULL ORDER BY l.id DESC', [(int) $id]);
        $heartbeats = Database::fetchAll('SELECT * FROM installation_heartbeats WHERE installation_id = ? ORDER BY received_at DESC LIMIT 100', [(int) $id]);
        $deployments = Database::fetchAll('SELECT ud.*, r.version FROM update_deployments ud JOIN software_releases r ON r.id = ud.release_id WHERE ud.installation_id = ? ORDER BY ud.created_at DESC LIMIT 20', [(int) $id]);
        $secret = $_SESSION['installation_secret'][(int) $id] ?? null;
        unset($_SESSION['installation_secret'][(int) $id]);

        $this->view('monitoring/show', [
            'title' => $installation['name'],
            'installation' => $installation,
            'licenses' => $licenses,
            'heartbeats' => $heartbeats,
            'deployments' => $deployments,
            'rotatedSecret' => $secret,
            'breadcrumbs' => [['label' => 'Monitoring', 'url' => url('/monitoring')], ['label' => $installation['installation_id']]],
        ]);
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
}
