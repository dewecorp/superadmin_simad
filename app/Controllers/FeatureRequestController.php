<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\LicenseService;
use App\Services\SequenceService;

final class FeatureRequestController extends Controller
{
    private const STATUSES = ['submitted', 'evaluating', 'approved', 'roadmap', 'development', 'testing', 'done', 'rejected', 'archived'];

    public function index(): void
    {
        $this->authorize('features.view');
        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $urgency = (string) $this->request->query('urgency', '');
        $customerId = (int) $this->request->query('customer_id', 0);
        $page = max(1, (int) $this->request->query('page', 1));

        $where = ['f.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(f.request_number LIKE ? OR f.title LIKE ? OR c.name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if (in_array($status, self::STATUSES, true)) {
            $where[] = 'f.status = ?';
            $params[] = $status;
        }
        if (in_array($urgency, ['low', 'normal', 'high', 'urgent'], true)) {
            $where[] = 'f.urgency = ?';
            $params[] = $urgency;
        }
        if ($customerId > 0) {
            $where[] = 'f.customer_id = ?';
            $params[] = $customerId;
        }
        $whereSql = implode(' AND ', $where);
        $join = 'FROM feature_requests f JOIN customers c ON c.id = f.customer_id LEFT JOIN admins a ON a.id = f.assigned_to';
        $total = (int) Database::value("SELECT COUNT(*) {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 20);
        $requests = Database::fetchAll(
            "SELECT f.*, c.name AS customer_name, c.customer_number, a.name AS assignee_name
             {$join} WHERE {$whereSql} ORDER BY FIELD(f.urgency, 'urgent','high','normal','low'), f.created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $customers = Database::fetchAll('SELECT id, name, customer_number FROM customers WHERE deleted_at IS NULL ORDER BY name');
        $admins = Database::fetchAll("SELECT id, name FROM admins WHERE deleted_at IS NULL AND status = 'active' ORDER BY name");
        $counts = [
            'open' => (int) Database::value("SELECT COUNT(*) FROM feature_requests WHERE deleted_at IS NULL AND status NOT IN ('done','rejected','archived')"),
            'submitted' => (int) Database::value("SELECT COUNT(*) FROM feature_requests WHERE deleted_at IS NULL AND status = 'submitted'"),
            'development' => (int) Database::value("SELECT COUNT(*) FROM feature_requests WHERE deleted_at IS NULL AND status IN ('approved','roadmap','development','testing')"),
            'done' => (int) Database::value("SELECT COUNT(*) FROM feature_requests WHERE deleted_at IS NULL AND status = 'done'"),
        ];

        $this->view('features/index', [
            'title' => 'Permintaan Fitur',
            'requests' => $requests,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'urgency' => $urgency,
            'customerFilter' => $customerId,
            'customers' => $customers,
            'admins' => $admins,
            'counts' => $counts,
            'statuses' => self::STATUSES,
            'breadcrumbs' => [['label' => 'Permintaan Fitur']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('features.manage');
        $data = $this->validateOrBack([
            'customer_id' => 'required|integer|exists:customers,id',
            'title' => 'required|max:191',
            'module' => 'nullable|max:100',
            'description' => 'required',
            'reason' => 'nullable',
            'urgency' => 'required|in:low,normal,high,urgent',
            'quoted_amount' => 'nullable|numeric',
        ], '/features');
        $customer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $data['customer_id']]);
        if (!$customer) {
            flash('error', 'Pelanggan Tidak Ditemukan', 'Pilih pelanggan yang valid.');
            redirect('/features');
        }
        try {
            $requestId = Database::transaction(function () use ($data): int {
                $now = date('Y-m-d H:i:s');
                $id = Database::insert('feature_requests', [
                    'request_number' => SequenceService::next('FR', 'feature_requests', 'request_number'),
                    'customer_id' => (int) $data['customer_id'],
                    'module' => $data['module'] ?: null,
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'reason' => $data['reason'] ?: null,
                    'urgency' => $data['urgency'],
                    'status' => 'submitted',
                    'quoted_amount' => $data['quoted_amount'] !== null && $data['quoted_amount'] !== '' ? (float) $data['quoted_amount'] : null,
                    'quote_status' => $data['quoted_amount'] !== null && $data['quoted_amount'] !== '' ? 'pending' : 'none',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                Database::insert('feature_request_histories', [
                    'feature_request_id' => $id,
                    'status' => 'submitted',
                    'note' => 'Permintaan fitur diajukan.',
                    'admin_id' => Auth::id(),
                    'created_at' => $now,
                ]);
                return $id;
            });
        } catch (\Throwable $e) {
            flash('error', 'Permintaan Gagal Dibuat', $e->getMessage());
            redirect('/features');
        }
        $this->audit('feature.created', 'feature_request', (string) $requestId, 'Permintaan fitur untuk ' . $customer['name']);
        flash('success', 'Permintaan Dibuat', 'Permintaan fitur berhasil dicatat.');
        redirect('/features/' . $requestId);
    }

    public function show(string $id): void
    {
        $this->authorize('features.view');
        $request = Database::fetch(
            'SELECT f.*, c.name AS customer_name, c.customer_number, c.phone, c.email, a.name AS assignee_name
             FROM feature_requests f JOIN customers c ON c.id = f.customer_id LEFT JOIN admins a ON a.id = f.assigned_to
             WHERE f.id = ? AND f.deleted_at IS NULL',
            [(int) $id]
        );
        if (!$request) $this->abort(404, 'Permintaan fitur tidak ditemukan.');
        $history = Database::fetchAll('SELECT h.*, a.name AS admin_name FROM feature_request_histories h LEFT JOIN admins a ON a.id = h.admin_id WHERE h.feature_request_id = ? ORDER BY h.id DESC', [(int) $id]);
        $admins = Database::fetchAll("SELECT id, name FROM admins WHERE deleted_at IS NULL AND status = 'active' ORDER BY name");
        $targetLicense = LicenseService::licenseForFeatureRequest($request);
        $grants = $targetLicense ? LicenseService::grantedFeatures((int) $targetLicense['id']) : [];
        $grantedIds = array_map(static fn ($grant) => (int) $grant['feature_id'], $grants);
        $availableFeatures = [];
        $customerPackageCodes = [];
        if ($targetLicense) {
            $package = Database::fetch(
                'SELECT id FROM packages WHERE id = ? AND deleted_at IS NULL',
                [(int) $targetLicense['package_id']]
            );
            if ($package) {
                $customerPackageCodes = LicenseService::packageFeatureCodes($package);
            }
            $sql = "SELECT f.id, f.code, f.name, f.module, f.category, f.first_seen_at,
                           (SELECT COUNT(*) FROM package_features pf WHERE pf.feature_id = f.id) AS package_count
                    FROM features f
                    WHERE f.deleted_at IS NULL AND f.status = 'active'";
            $params = [];
            if ($grantedIds) {
                $sql .= ' AND f.id NOT IN (' . implode(',', array_fill(0, count($grantedIds), '?')) . ')';
                $params = $grantedIds;
            }
            $sql .= ' ORDER BY f.name';
            $availableFeatures = Database::fetchAll($sql, $params);

            // Tandai fitur baru (belum masuk paket mana pun atau muncul setelah
            // permintaan dibuat) dan fitur yang sudah tersedia di paket
            // pelanggan agar tidak salah pilih saat memberi fitur.
            $packageLookup = array_fill_keys($customerPackageCodes, true);
            $requestCreated = (int) strtotime((string) $request['created_at']);
            foreach ($availableFeatures as &$feature) {
                $feature['package_count'] = (int) $feature['package_count'];
                $firstSeen = (int) strtotime((string) $feature['first_seen_at']);
                $feature['is_new'] = $feature['package_count'] === 0
                    || ($requestCreated > 0 && $firstSeen > $requestCreated);
                $feature['in_package'] = isset($packageLookup[(string) $feature['code']]);
            }
            unset($feature);

            usort($availableFeatures, static function (array $a, array $b): int {
                if ($a['is_new'] !== $b['is_new']) {
                    return $a['is_new'] ? -1 : 1;
                }
                if ($a['in_package'] !== $b['in_package']) {
                    return $a['in_package'] ? 1 : -1;
                }
                return strcasecmp((string) $a['name'], (string) $b['name']);
            });
        }
        $this->view('features/show', [
            'title' => $request['request_number'],
            'request' => $request,
            'history' => $history,
            'admins' => $admins,
            'statuses' => self::STATUSES,
            'targetLicense' => $targetLicense,
            'grants' => $grants,
            'availableFeatures' => $availableFeatures,
            'breadcrumbs' => [['label' => 'Permintaan Fitur', 'url' => url('/features')], ['label' => $request['request_number']]],
        ]);
    }

    /**
     * Berikan fitur hasil pengembangan hanya kepada pelanggan yang mengajukan.
     * Fitur tidak dimasukkan ke paket mana pun agar pelanggan lain tidak
     * mendapatkannya. Pemberian melekat pada lisensi dan tetap berlaku saat
     * pelanggan berganti paket.
     */
    public function grantFeature(string $id): void
    {
        $this->authorize('features.manage');
        $request = Database::fetch('SELECT * FROM feature_requests WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$request) $this->abort(404, 'Permintaan fitur tidak ditemukan.');
        $data = $this->validateOrBack([
            'feature_id' => 'required|integer|exists:features,id',
            'notes' => 'nullable|max:255',
        ], '/features/' . $id);

        $license = LicenseService::licenseForFeatureRequest($request);
        if (!$license) {
            flash('error', 'Lisensi Tidak Ditemukan', 'Pelanggan ini belum memiliki lisensi aktif. Terbitkan lisensi terlebih dahulu sebelum memberikan fitur khusus.');
            redirect('/features/' . $id);
        }

        try {
            LicenseService::grantFeature(
                (int) $license['id'],
                (int) $data['feature_id'],
                (int) $request['id'],
                Auth::id(),
                $data['notes'] ?? null,
                'feature_request'
            );
        } catch (\RuntimeException $e) {
            flash('error', 'Fitur Gagal Diberikan', $e->getMessage());
            redirect('/features/' . $id);
        }

        $feature = Database::fetch('SELECT code, name FROM features WHERE id = ?', [(int) $data['feature_id']]);
        $now = date('Y-m-d H:i:s');
        if (!empty($request['installation_id'])) {
            Database::update('installations', [
                'feature_sync_requested_at' => $now,
                'updated_at' => $now,
            ], 'id = ?', [(int) $request['installation_id']]);
        }
        Database::insert('feature_request_histories', [
            'feature_request_id' => (int) $request['id'],
            'status' => (string) $request['status'],
            'note' => 'Fitur ' . ($feature['code'] ?? '-') . ' diberikan khusus kepada lisensi ' . $license['license_number'] . '.',
            'admin_id' => Auth::id(),
            'created_at' => $now,
        ]);
        $this->audit('feature.granted', 'feature_request', $id, 'Fitur khusus diberikan: ' . ($feature['code'] ?? '-') . ' untuk ' . $license['license_number'], [
            'license_id' => (int) $license['id'],
            'feature_id' => (int) $data['feature_id'],
        ]);
        flash('success', 'Fitur Khusus Diberikan', ($feature['name'] ?? 'Fitur') . ' kini hanya aktif pada SIMAD pelanggan ini. Pelanggan lain tidak mendapatkannya.');
        redirect('/features/' . $id);
    }

    public function update(string $id): void
    {
        $this->authorize('features.manage');
        $request = Database::fetch('SELECT * FROM feature_requests WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$request) $this->abort(404, 'Permintaan fitur tidak ditemukan.');
        $data = $this->validateOrBack([
            'status' => 'required|in:' . implode(',', self::STATUSES),
            'urgency' => 'required|in:low,normal,high,urgent',
            'assigned_to' => 'nullable|integer',
            'estimate_date' => 'nullable|date',
            'quoted_amount' => 'nullable|numeric',
            'quote_status' => 'required|in:none,pending,approved,rejected',
            'developer_notes' => 'nullable',
            'note' => 'nullable|max:255',
        ], '/features/' . $id);

        $assignee = null;
        if ((int) ($data['assigned_to'] ?? 0) > 0) {
            $admin = Database::fetch("SELECT id FROM admins WHERE id = ? AND status = 'active' AND deleted_at IS NULL", [(int) $data['assigned_to']]);
            if (!$admin) {
                flash('error', 'Admin Tidak Valid', 'Pilih administrator aktif.');
                redirect('/features/' . $id);
            }
            $assignee = (int) $admin['id'];
        }
        Database::transaction(function () use ($request, $data, $assignee): void {
            $now = date('Y-m-d H:i:s');
            Database::update('feature_requests', [
                'status' => $data['status'],
                'urgency' => $data['urgency'],
                'assigned_to' => $assignee,
                'estimate_date' => $data['estimate_date'] ?: null,
                'quoted_amount' => $data['quoted_amount'] !== null && $data['quoted_amount'] !== '' ? (float) $data['quoted_amount'] : null,
                'quote_status' => $data['quote_status'],
                'developer_notes' => $data['developer_notes'] ?: null,
                'updated_at' => $now,
            ], 'id = ?', [(int) $request['id']]);
            if ($data['status'] !== $request['status'] || $data['note']) {
                Database::insert('feature_request_histories', [
                    'feature_request_id' => (int) $request['id'],
                    'status' => $data['status'],
                    'note' => $data['note'] ?: 'Status menjadi ' . status_label($data['status']) . '.',
                    'admin_id' => Auth::id(),
                    'created_at' => $now,
                ]);
            }
        });
        $this->audit('feature.updated', 'feature_request', $id, 'Permintaan fitur diperbarui: ' . $data['status']);
        flash('success', 'Perubahan Disimpan', 'Permintaan fitur diperbarui.');
        redirect('/features/' . $id);
    }

    public function destroy(string $id): void
    {
        $this->authorize('features.manage');
        $request = Database::fetch('SELECT * FROM feature_requests WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$request) $this->abort(404, 'Permintaan fitur tidak ditemukan.');
        Database::update('feature_requests', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $request['id']]);
        $this->audit('feature.deleted', 'feature_request', (string) $request['id'], 'Permintaan fitur dihapus: ' . $request['request_number']);
        flash('success', 'Permintaan Dihapus', 'Permintaan fitur ' . $request['request_number'] . ' dihapus.');
        redirect('/features');
    }
}
