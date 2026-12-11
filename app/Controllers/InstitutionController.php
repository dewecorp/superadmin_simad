<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\SequenceService;

final class InstitutionController extends Controller
{
    public function index(): void
    {
        $this->authorize('foundations.view');
        $q = trim((string) $this->request->query('q', ''));
        $foundationId = (int) $this->request->query('foundation', 0);
        $page = max(1, (int) $this->request->query('page', 1));
        $where = ['i.deleted_at IS NULL', 'c.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(i.name LIKE ? OR i.npsn LIKE ? OR c.customer_number LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if ($foundationId > 0) {
            $where[] = 'i.foundation_id = ?';
            $params[] = $foundationId;
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM institutions i JOIN customers c ON c.id = i.customer_id WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 15);
        $rows = Database::fetchAll(
            "SELECT i.*, c.customer_number, c.status AS customer_status, f.name AS foundation_name
             FROM institutions i JOIN customers c ON c.id = i.customer_id LEFT JOIN foundations f ON f.id = i.foundation_id
             WHERE {$whereSql} ORDER BY i.name LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $foundations = Database::fetchAll('SELECT id, name FROM foundations WHERE deleted_at IS NULL ORDER BY name');
        $this->view('institutions/index', [
            'title' => 'Data Madrasah',
            'institutions' => $rows,
            'foundations' => $foundations,
            'meta' => $meta,
            'q' => $q,
            'foundationFilter' => $foundationId,
            'breadcrumbs' => [['label' => 'Madrasah']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('foundations.manage');
        $rules = [
            'name' => 'required|max:191',
            'npsn' => 'nullable|max:30|unique:institutions,npsn',
            'level' => 'nullable|in:MI,MTs,MA,other',
            'head_name' => 'nullable|max:150',
            'phone' => 'nullable|max:30',
            'email' => 'nullable|email|max:191',
            'address' => 'nullable',
            'district' => 'nullable|max:100',
            'regency' => 'nullable|max:100',
            'foundation_id' => 'nullable|integer',
            'status' => 'required|in:active,inactive',
            'joined_at' => 'nullable|date',
        ];
        if (trim((string) $this->request->input('npsn', '')) === '') {
            $rules['npsn'] = 'nullable|max:30';
        }
        $data = $this->validateOrBack($rules, '/institutions');
        $foundationId = (int) ($data['foundation_id'] ?? 0);
        $foundation = $foundationId > 0 ? Database::fetch('SELECT * FROM foundations WHERE id = ? AND deleted_at IS NULL', [$foundationId]) : null;
        if ($foundationId > 0 && !$foundation) {
            flash('error', 'Yayasan Tidak Valid', 'Yayasan yang dipilih tidak ditemukan.');
            redirect('/institutions');
        }

        $customerId = Database::transaction(function () use ($data, $foundation): int {
            $now = date('Y-m-d H:i:s');
            $customerId = Database::insert('customers', [
                'customer_number' => SequenceService::next('CUS', 'customers', 'customer_number'),
                'name' => $data['name'],
                'type' => 'institution',
                'npsn' => $data['npsn'] ?: null,
                'level' => $data['level'] ?: null,
                'head_name' => $data['head_name'] ?: null,
                'phone' => $data['phone'] ?: null,
                'email' => $data['email'] ?: null,
                'address' => $data['address'] ?: null,
                'district' => $data['district'] ?: null,
                'regency' => $data['regency'] ?: null,
                'joined_at' => $data['joined_at'] ?: date('Y-m-d'),
                'source' => 'Madrasah',
                'status' => $data['status'],
                'created_by' => Auth::id(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $institutionId = Database::insert('institutions', [
                'customer_id' => $customerId,
                'foundation_id' => $foundation ? (int) $foundation['id'] : null,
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
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($foundation) {
                Database::insert('foundation_institution_histories', [
                    'foundation_id' => (int) $foundation['id'],
                    'institution_id' => $institutionId,
                    'action' => 'attached',
                    'from_foundation_id' => null,
                    'to_foundation_id' => (int) $foundation['id'],
                    'notes' => 'Madrasah dibuat dan langsung ditambahkan ke yayasan.',
                    'admin_id' => Auth::id(),
                    'created_at' => $now,
                ]);
            }
            return $customerId;
        });
        $this->audit('institution.created', 'customer', (string) $customerId, 'Madrasah baru: ' . $data['name']);
        flash('success', 'Madrasah Ditambahkan', $data['name'] . ' berhasil disimpan.');
        redirect('/customers/' . $customerId);
    }

    public function update(string $id): void
    {
        $this->authorize('foundations.manage');
        $institution = Database::fetch('SELECT * FROM institutions WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$institution) $this->abort(404, 'Madrasah tidak ditemukan.');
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
            'status' => 'required|in:active,inactive',
            'joined_at' => 'nullable|date',
        ];
        if (trim((string) $this->request->input('npsn', '')) !== '') {
            $rules['npsn'] = 'nullable|max:30|unique:institutions,npsn,' . (int) $institution['id'];
        }
        $data = $this->validateOrBack($rules, '/institutions');
        Database::transaction(function () use ($data, $institution): void {
            $shared = [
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
                'joined_at' => $data['joined_at'] ?: null,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            Database::update('institutions', $shared, 'id = ?', [(int) $institution['id']]);
            Database::update('customers', $shared, 'id = ?', [(int) $institution['customer_id']]);
        });
        $this->audit('institution.updated', 'customer', (string) $institution['customer_id'], 'Data madrasah diperbarui: ' . $data['name']);
        flash('success', 'Perubahan Disimpan', 'Data madrasah berhasil diperbarui.');
        redirect('/institutions');
    }
}
