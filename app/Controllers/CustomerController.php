<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Validator;
use App\Services\SequenceService;
use App\Services\SimadProfileService;

final class CustomerController extends Controller
{
    public function index(): void
    {
        $this->authorize('customers.view');
        $q = trim((string) $this->request->query('q', ''));
        $type = (string) $this->request->query('type', '');
        $status = (string) $this->request->query('status', '');
        $scope = (string) $this->request->query('scope', '');
        $level = (string) $this->request->query('level', '');
        $foundationId = (int) $this->request->query('foundation', 0);
        $page = max(1, (int) $this->request->query('page', 1));
        $perPage = 15;

        $where = ['c.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(c.name LIKE ? OR c.customer_number LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR c.npsn LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if (in_array($type, ['institution', 'foundation'], true)) {
            $where[] = 'c.type = ?';
            $params[] = $type;
        }
        if (in_array($status, ['active', 'inactive'], true)) {
            $where[] = 'c.status = ?';
            $params[] = $status;
        }
        if (in_array($level, ['MI', 'MTs', 'MA', 'other'], true)) {
            $where[] = 'i.level = ?';
            $params[] = $level;
        }
        if ($foundationId > 0) {
            $where[] = 'i.foundation_id = ?';
            $params[] = $foundationId;
        }
        if ($scope === 'independent') {
            $where[] = "c.type = 'institution' AND i.foundation_id IS NULL";
        }
        $whereSql = implode(' AND ', $where);
        $join = 'LEFT JOIN institutions i ON i.customer_id = c.id AND i.deleted_at IS NULL
                 LEFT JOIN foundations f ON f.customer_id = c.id AND f.deleted_at IS NULL';

        $total = (int) Database::value("SELECT COUNT(*) FROM customers c {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, $perPage);
        $rows = Database::fetchAll(
            "SELECT c.*, i.level, COALESCE(c.npsn, i.npsn) AS npsn, i.foundation_id, f.name AS foundation_name
             FROM customers c {$join} WHERE {$whereSql}
             ORDER BY c.created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $foundations = Database::fetchAll('SELECT id, name FROM foundations WHERE deleted_at IS NULL ORDER BY name');

        $this->view('customers/index', [
            'title' => 'Pelanggan',
            'customers' => $rows,
            'meta' => $meta,
            'q' => $q,
            'type' => $type,
            'status' => $status,
            'scope' => $scope,
            'level' => $level,
            'foundationFilter' => $foundationId,
            'foundations' => $foundations,
            'breadcrumbs' => [['label' => 'Pelanggan']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('customers.create');
        $type = (string) $this->request->input('type', 'institution');
        if (!in_array($type, ['institution', 'foundation'], true)) {
            $type = 'institution';
        }
        $rules = [
            'name' => 'required|max:191',
            'type' => 'required|in:institution,foundation',
            'npsn' => 'nullable|max:30',
            'level' => 'nullable|in:MI,MTs,MA,other',
            'head_name' => 'nullable|max:150',
            'phone' => 'nullable|max:30',
            'email' => 'nullable|email|max:191',
            'address' => 'nullable',
            'district' => 'nullable|max:100',
            'regency' => 'nullable|max:100',
            'province' => 'nullable|max:100',
            'joined_at' => 'nullable|date',
            'source' => 'nullable|max:60',
            'status' => 'required|in:active,inactive',
            'internal_notes' => 'nullable',
            'foundation_id' => 'nullable|integer',
        ];
        if ($type === 'institution' && trim((string) $this->request->input('npsn', '')) !== '') {
            $rules['npsn'] = 'nullable|max:30|unique:institutions,npsn';
        }
        $data = $this->validateOrBack($rules, '/customers');

        $customerId = Database::transaction(function () use ($data, $type): int {
            $customerId = Database::insert('customers', [
                'customer_number' => SequenceService::next('CUS', 'customers', 'customer_number'),
                'name' => $data['name'],
                'type' => $type,
                'npsn' => $type === 'institution' ? ($data['npsn'] ?: null) : null,
                'level' => $type === 'institution' ? ($data['level'] ?: null) : null,
                'head_name' => $data['head_name'] ?: null,
                'phone' => $data['phone'] ?: null,
                'email' => $data['email'] ?: null,
                'address' => $data['address'] ?: null,
                'district' => $data['district'] ?: null,
                'regency' => $data['regency'] ?: null,
                'province' => $data['province'] ?: null,
                'joined_at' => $data['joined_at'] ?: date('Y-m-d'),
                'source' => $data['source'] ?: null,
                'status' => $data['status'],
                'internal_notes' => $data['internal_notes'] ?: null,
                'created_by' => \App\Core\Auth::id(),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            if ($type === 'foundation') {
                Database::insert('foundations', [
                    'customer_id' => $customerId,
                    'name' => $data['name'],
                    'leader_name' => $data['head_name'] ?: null,
                    'phone' => $data['phone'] ?: null,
                    'email' => $data['email'] ?: null,
                    'address' => $data['address'] ?: null,
                    'district' => $data['district'] ?: null,
                    'regency' => $data['regency'] ?: null,
                    'status' => $data['status'],
                    'notes' => $data['internal_notes'] ?: null,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            } else {
                $foundationId = (int) ($data['foundation_id'] ?? 0);
                if ($foundationId > 0) {
                    $foundation = Database::fetch('SELECT id FROM foundations WHERE id = ? AND deleted_at IS NULL', [$foundationId]);
                    $foundationId = $foundation ? $foundationId : 0;
                }
                Database::insert('institutions', [
                    'customer_id' => $customerId,
                    'foundation_id' => $foundationId ?: null,
                    'name' => $data['name'],
                    'npsn' => $data['npsn'] ?: null,
                    'level' => $data['level'] ?: null,
                    'head_name' => $data['head_name'] ?: null,
                    'phone' => $data['phone'] ?: null,
                    'email' => $data['email'] ?: null,
                    'address' => $data['address'] ?: null,
                    'district' => $data['district'] ?: null,
                    'regency' => $data['regency'] ?: null,
                    'status' => $data['status'],
                    'joined_at' => $data['joined_at'] ?: date('Y-m-d'),
                    'notes' => $data['internal_notes'] ?: null,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            return $customerId;
        });
        $this->audit('customer.created', 'customer', (string) $customerId, 'Pelanggan baru: ' . $data['name'], ['type' => $type]);
        flash('success', 'Pelanggan Ditambahkan', $data['name'] . ' berhasil disimpan.');
        redirect('/customers/' . $customerId);
    }

    public function show(string $id): void
    {
        $this->authorize('customers.view');
        $customer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$customer) $this->abort(404, 'Pelanggan tidak ditemukan.');
        $customerId = (int) $customer['id'];
        $foundation = Database::fetch('SELECT * FROM foundations WHERE customer_id = ? AND deleted_at IS NULL', [$customerId]);
        $institution = Database::fetch('SELECT * FROM institutions WHERE customer_id = ? AND deleted_at IS NULL', [$customerId]);
        $simadProfile = SimadProfileService::forCustomer($customerId);
        $foundationMembers = [];
        if ($foundation) {
            $foundationMembers = Database::fetchAll(
                'SELECT i.*, c.customer_number, c.status AS customer_status FROM institutions i JOIN customers c ON c.id = i.customer_id
                 WHERE i.foundation_id = ? AND i.deleted_at IS NULL ORDER BY i.name',
                [(int) $foundation['id']]
            );
        }
        $licenses = Database::fetchAll('SELECT l.*, p.name AS package_name FROM licenses l JOIN packages p ON p.id = l.package_id WHERE l.customer_id = ? AND l.deleted_at IS NULL ORDER BY l.id DESC', [$customerId]);
        $subscriptions = Database::fetchAll('SELECT s.*, p.name AS package_name FROM subscriptions s JOIN packages p ON p.id = s.package_id WHERE s.customer_id = ? AND s.deleted_at IS NULL ORDER BY s.id DESC', [$customerId]);
        $invoices = Database::fetchAll('SELECT * FROM invoices WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 20', [$customerId]);
        $payments = Database::fetchAll('SELECT p.*, i.invoice_number FROM payments p JOIN invoices i ON i.id = p.invoice_id WHERE p.customer_id = ? ORDER BY p.id DESC LIMIT 20', [$customerId]);
        $tickets = Database::fetchAll('SELECT * FROM tickets WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 20', [$customerId]);
        $features = Database::fetchAll('SELECT * FROM feature_requests WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 20', [$customerId]);
        $installations = Database::fetchAll('SELECT * FROM installations WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC', [$customerId]);
        $audit = Database::fetchAll("SELECT * FROM audit_logs WHERE entity_type = 'customer' AND entity_id = ? ORDER BY id DESC LIMIT 20", [(string) $customerId]);
        $foundations = Database::fetchAll('SELECT id, name FROM foundations WHERE deleted_at IS NULL ORDER BY name');

        $this->view('customers/show', [
            'title' => $customer['name'],
            'customer' => $customer,
            'foundation' => $foundation,
            'institution' => $institution,
            'foundationMembers' => $foundationMembers,
            'simadProfile' => $simadProfile,
            'licenses' => $licenses,
            'subscriptions' => $subscriptions,
            'invoices' => $invoices,
            'payments' => $payments,
            'tickets' => $tickets,
            'features' => $features,
            'installations' => $installations,
            'audit' => $audit,
            'foundations' => $foundations,
            'autoModal' => ($this->request->query('edit') === '1' && \App\Core\Auth::can('customers.update')) ? 'modal-edit-customer' : '',
            'breadcrumbs' => [['label' => 'Pelanggan', 'url' => url('/customers')], ['label' => $customer['name']]],
        ]);
    }

    public function update(string $id): void
    {
        $this->authorize('customers.update');
        $customer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$customer) $this->abort(404, 'Pelanggan tidak ditemukan.');
        $customerId = (int) $customer['id'];
        $type = $customer['type'];

        $rules = [
            'name' => 'required|max:191',
            'npsn' => 'nullable|max:30',
            'level' => 'nullable|in:MI,MTs,MA,other',
            'head_name' => 'nullable|max:150',
            'phone' => 'nullable|max:30',
            'email' => 'nullable|email|max:191',
            'address' => 'nullable',
            'district' => 'nullable|max:100',
            'regency' => 'nullable|max:100',
            'province' => 'nullable|max:100',
            'joined_at' => 'nullable|date',
            'source' => 'nullable|max:60',
            'status' => 'required|in:active,inactive',
            'internal_notes' => 'nullable',
            'npsn_ignore' => 'nullable',
        ];
        if ($type === 'institution' && trim((string) $this->request->input('npsn', '')) !== '') {
            $rules['npsn'] = 'nullable|max:30|unique:institutions,npsn,' . $customerId;
        }
        $data = $this->validateOrBack($rules, '/customers/' . $customerId);

        Database::transaction(function () use ($data, $customer, $customerId, $type): void {
            Database::update('customers', [
                'name' => $data['name'],
                'npsn' => $type === 'institution' ? ($data['npsn'] ?: null) : null,
                'level' => $type === 'institution' ? ($data['level'] ?: null) : null,
                'head_name' => $data['head_name'] ?: null,
                'phone' => $data['phone'] ?: null,
                'email' => $data['email'] ?: null,
                'address' => $data['address'] ?: null,
                'district' => $data['district'] ?: null,
                'regency' => $data['regency'] ?: null,
                'province' => $data['province'] ?: null,
                'joined_at' => $data['joined_at'] ?: null,
                'source' => $data['source'] ?: null,
                'status' => $data['status'],
                'internal_notes' => $data['internal_notes'] ?: null,
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$customerId]);

            $shared = [
                'name' => $data['name'],
                'phone' => $data['phone'] ?: null,
                'email' => $data['email'] ?: null,
                'address' => $data['address'] ?: null,
                'district' => $data['district'] ?: null,
                'regency' => $data['regency'] ?: null,
                'status' => $data['status'],
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            if ($type === 'foundation') {
                Database::update('foundations', $shared + ['leader_name' => $data['head_name'] ?: null, 'notes' => $data['internal_notes'] ?: null], 'customer_id = ?', [$customerId]);
            } else {
                Database::update('institutions', $shared + [
                    'npsn' => $data['npsn'] ?: null,
                    'level' => $data['level'] ?: null,
                    'head_name' => $data['head_name'] ?: null,
                    'joined_at' => $data['joined_at'] ?: null,
                    'notes' => $data['internal_notes'] ?: null,
                ], 'customer_id = ?', [$customerId]);
            }
        });
        $this->audit('customer.updated', 'customer', (string) $customerId, 'Data pelanggan diperbarui');
        flash('success', 'Perubahan Disimpan', 'Data pelanggan berhasil diperbarui.');
        redirect('/customers/' . $customerId);
    }

    public function toggle(string $id): void
    {
        $this->authorize('customers.update');
        $customer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$customer) $this->abort(404, 'Pelanggan tidak ditemukan.');
        $next = $customer['status'] === 'active' ? 'inactive' : 'active';
        Database::transaction(function () use ($customer, $next): void {
            Database::update('customers', ['status' => $next, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $customer['id']]);
            if ($customer['type'] === 'foundation') {
                Database::update('foundations', ['status' => $next, 'updated_at' => date('Y-m-d H:i:s')], 'customer_id = ?', [(int) $customer['id']]);
            } else {
                Database::update('institutions', ['status' => $next, 'updated_at' => date('Y-m-d H:i:s')], 'customer_id = ?', [(int) $customer['id']]);
            }
        });
        $this->audit('customer.status_changed', 'customer', (string) $customer['id'], 'Status menjadi ' . $next);
        flash('success', 'Status Diubah', 'Pelanggan sekarang ' . status_label($next) . '.');
        back('/customers/' . $customer['id']);
    }

    public function destroy(string $id): void
    {
        $this->authorize('customers.delete');
        $customer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$customer) $this->abort(404, 'Pelanggan tidak ditemukan.');
        $activeLicense = (int) Database::value("SELECT COUNT(*) FROM licenses WHERE customer_id = ? AND deleted_at IS NULL AND status IN ('active','renewal_due','grace')", [(int) $id]);
        if ($activeLicense > 0) {
            flash('error', 'Tidak Dapat Dihapus', 'Nonaktifkan atau batalkan lisensi aktif terlebih dahulu.');
            redirect('/customers/' . $id);
        }
        Database::transaction(function () use ($id): void {
            $now = date('Y-m-d H:i:s');
            Database::update('customers', ['deleted_at' => $now, 'status' => 'inactive'], 'id = ?', [(int) $id]);
            Database::update('foundations', ['deleted_at' => $now], 'customer_id = ?', [(int) $id]);
            Database::update('institutions', ['deleted_at' => $now], 'customer_id = ?', [(int) $id]);
        });
        $this->audit('customer.deleted', 'customer', $id, 'Pelanggan dihapus (soft delete): ' . $customer['name']);
        flash('success', 'Pelanggan Dihapus', 'Data disimpan untuk riwayat dan dapat dipulihkan dari database.');
        redirect('/customers');
    }

    public function contacts(): void
    {
        $this->authorize('customers.view');
        $q = trim((string) $this->request->query('q', ''));
        $where = ['deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(name LIKE ? OR phone LIKE ? OR email LIKE ? OR head_name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $rows = Database::fetchAll('SELECT id, customer_number, name, type, head_name, phone, email, status FROM customers WHERE ' . implode(' AND ', $where) . ' ORDER BY name', $params);
        $this->view('customers/contacts', [
            'title' => 'Kontak Pelanggan',
            'customers' => $rows,
            'q' => $q,
            'breadcrumbs' => [['label' => 'Pelanggan', 'url' => url('/customers')], ['label' => 'Kontak']],
        ]);
    }

    public function activity(): void
    {
        $this->authorize('customers.view');
        $page = max(1, (int) $this->request->query('page', 1));
        $entity = (string) $this->request->query('entity', '');
        $where = ["(entity_type IN ('customer','license','invoice','subscription','ticket','feature_request','installation') OR entity_type IS NULL)"];
        $params = [];
        if ($entity !== '') {
            $where = ['entity_type = ?'];
            $params[] = $entity;
        }
        $total = (int) Database::value('SELECT COUNT(*) FROM audit_logs WHERE ' . implode(' AND ', $where), $params);
        $meta = $this->paginate($total, $page, 25);
        $logs = Database::fetchAll('SELECT * FROM audit_logs WHERE ' . implode(' AND ', $where) . " ORDER BY id DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}", $params);
        $this->view('customers/activity', [
            'title' => 'Riwayat Aktivitas',
            'logs' => $logs,
            'meta' => $meta,
            'entity' => $entity,
            'breadcrumbs' => [['label' => 'Pelanggan', 'url' => url('/customers')], ['label' => 'Riwayat Aktivitas']],
        ]);
    }

    public function export(): void
    {
        $this->authorize('customers.export');
        $rows = Database::fetchAll(
            "SELECT c.customer_number, c.name, c.type, COALESCE(i.npsn, c.npsn) AS npsn, i.level, c.head_name, c.phone, c.email, c.address, c.district, c.regency, c.province, c.joined_at, c.source, c.status, f.name AS foundation
             FROM customers c LEFT JOIN institutions i ON i.customer_id = c.id LEFT JOIN foundations f ON f.customer_id = c.id
             WHERE c.deleted_at IS NULL ORDER BY c.name"
        );
        $filename = 'pelanggan-simad-' . date('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $headers = ['Nomor', 'Nama', 'Jenis', 'NPSN', 'Jenjang', 'Penanggung Jawab', 'WhatsApp', 'Email', 'Alamat', 'Kecamatan', 'Kabupaten', 'Provinsi', 'Bergabung', 'Sumber', 'Status', 'Yayasan'];
        fputcsv($out, $headers, ';');
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['customer_number'], $row['name'], $row['type'] === 'foundation' ? 'Yayasan' : 'Madrasah', $row['npsn'], $row['level'],
                $row['head_name'], $row['phone'], $row['email'], $row['address'], $row['district'], $row['regency'], $row['province'],
                $row['joined_at'], $row['source'], status_label($row['status']), $row['foundation'],
            ], ';');
        }
        fclose($out);
        $this->audit('customers.exported', 'customer', null, 'Ekspor data pelanggan (' . count($rows) . ' baris)');
        exit;
    }
}
