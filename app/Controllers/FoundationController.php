<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\SequenceService;

final class FoundationController extends Controller
{
    public function index(): void
    {
        $this->authorize('foundations.view');
        $q = trim((string) $this->request->query('q', ''));
        $where = ['f.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(f.name LIKE ? OR c.customer_number LIKE ? OR f.leader_name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        $rows = Database::fetchAll(
            'SELECT f.*, c.customer_number, c.status AS customer_status, c.phone AS customer_phone,
                    (SELECT COUNT(*) FROM institutions i WHERE i.foundation_id = f.id AND i.deleted_at IS NULL) AS institution_count,
                    (SELECT COUNT(*) FROM licenses l WHERE l.customer_id = f.customer_id AND l.deleted_at IS NULL AND l.status IN ("active","renewal_due","grace")) AS active_licenses
             FROM foundations f JOIN customers c ON c.id = f.customer_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY f.name',
            $params
        );
        $available = Database::fetchAll(
            "SELECT i.id, i.name, i.npsn, i.level, f.name AS foundation_name FROM institutions i
             LEFT JOIN foundations f ON f.id = i.foundation_id
             JOIN customers c ON c.id = i.customer_id
             WHERE i.deleted_at IS NULL AND c.deleted_at IS NULL ORDER BY i.name"
        );
        $this->view('foundations/index', [
            'title' => 'Yayasan',
            'foundations' => $rows,
            'availableInstitutions' => $available,
            'q' => $q,
            'breadcrumbs' => [['label' => 'Yayasan']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('foundations.manage');
        $data = $this->validateOrBack([
            'name' => 'required|max:191',
            'legal_number' => 'nullable|max:100',
            'leader_name' => 'nullable|max:150',
            'phone' => 'nullable|max:30',
            'email' => 'nullable|email|max:191',
            'address' => 'nullable',
            'district' => 'nullable|max:100',
            'regency' => 'nullable|max:100',
            'notes' => 'nullable',
            'status' => 'required|in:active,inactive',
        ], '/foundations');

        $foundationId = Database::transaction(function () use ($data): int {
            $customerId = Database::insert('customers', [
                'customer_number' => SequenceService::next('CUS', 'customers', 'customer_number'),
                'name' => $data['name'],
                'type' => 'foundation',
                'head_name' => $data['leader_name'] ?: null,
                'phone' => $data['phone'] ?: null,
                'email' => $data['email'] ?: null,
                'address' => $data['address'] ?: null,
                'district' => $data['district'] ?: null,
                'regency' => $data['regency'] ?: null,
                'joined_at' => date('Y-m-d'),
                'source' => 'Yayasan',
                'status' => $data['status'],
                'internal_notes' => $data['notes'] ?: null,
                'created_by' => Auth::id(),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            return Database::insert('foundations', [
                'customer_id' => $customerId,
                'name' => $data['name'],
                'legal_number' => $data['legal_number'] ?: null,
                'leader_name' => $data['leader_name'] ?: null,
                'phone' => $data['phone'] ?: null,
                'email' => $data['email'] ?: null,
                'address' => $data['address'] ?: null,
                'district' => $data['district'] ?: null,
                'regency' => $data['regency'] ?: null,
                'status' => $data['status'],
                'notes' => $data['notes'] ?: null,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        });
        $this->audit('foundation.created', 'foundation', (string) $foundationId, 'Yayasan dibuat: ' . $data['name']);
        flash('success', 'Yayasan Ditambahkan', $data['name'] . ' berhasil disimpan.');
        redirect('/foundations/' . $foundationId);
    }

    public function show(string $id): void
    {
        $this->authorize('foundations.view');
        $foundation = Database::fetch('SELECT f.*, c.customer_number, c.status AS customer_status, c.internal_notes FROM foundations f JOIN customers c ON c.id = f.customer_id WHERE f.id = ? AND f.deleted_at IS NULL', [(int) $id]);
        if (!$foundation) $this->abort(404, 'Yayasan tidak ditemukan.');
        $members = Database::fetchAll(
            'SELECT i.*, c.customer_number, c.status AS customer_status FROM institutions i JOIN customers c ON c.id = i.customer_id
             WHERE i.foundation_id = ? AND i.deleted_at IS NULL ORDER BY i.name',
            [(int) $id]
        );
        $available = Database::fetchAll(
            "SELECT i.id, i.name, i.npsn, i.level, f.name AS current_foundation, f.id AS current_foundation_id
             FROM institutions i JOIN customers c ON c.id = i.customer_id
             LEFT JOIN foundations f ON f.id = i.foundation_id
             WHERE i.deleted_at IS NULL AND c.deleted_at IS NULL AND (i.foundation_id IS NULL OR i.foundation_id <> ?)
             ORDER BY i.name",
            [(int) $id]
        );
        $licenses = Database::fetchAll('SELECT l.*, p.name AS package_name FROM licenses l JOIN packages p ON p.id = l.package_id WHERE l.customer_id = ? AND l.deleted_at IS NULL ORDER BY l.id DESC', [(int) $foundation['customer_id']]);
        $subscriptions = Database::fetchAll('SELECT s.*, p.name AS package_name FROM subscriptions s JOIN packages p ON p.id = s.package_id WHERE s.customer_id = ? AND s.deleted_at IS NULL ORDER BY s.id DESC', [(int) $foundation['customer_id']]);
        $invoices = Database::fetchAll('SELECT * FROM invoices WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 20', [(int) $foundation['customer_id']]);
        $history = Database::fetchAll(
            'SELECT h.*, i.name AS institution_name, a.name AS admin_name, ff.name AS from_name, tf.name AS to_name
             FROM foundation_institution_histories h JOIN institutions i ON i.id = h.institution_id
             LEFT JOIN admins a ON a.id = h.admin_id LEFT JOIN foundations ff ON ff.id = h.from_foundation_id LEFT JOIN foundations tf ON tf.id = h.to_foundation_id
             WHERE h.foundation_id = ? ORDER BY h.id DESC LIMIT 50',
            [(int) $id]
        );
        $revenue = (float) Database::value('SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.customer_id = ? AND p.status = ?', [(int) $foundation['customer_id'], 'verified']);
        $receivables = (float) Database::value("SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE customer_id = ? AND deleted_at IS NULL AND status IN ('unpaid','waiting_verification')", [(int) $foundation['customer_id']]);

        $this->view('foundations/show', [
            'title' => $foundation['name'],
            'foundation' => $foundation,
            'members' => $members,
            'availableInstitutions' => $available,
            'licenses' => $licenses,
            'subscriptions' => $subscriptions,
            'invoices' => $invoices,
            'history' => $history,
            'revenue' => $revenue,
            'receivables' => $receivables,
            'breadcrumbs' => [['label' => 'Yayasan', 'url' => url('/foundations')], ['label' => $foundation['name']]],
        ]);
    }

    public function update(string $id): void
    {
        $this->authorize('foundations.manage');
        $foundation = Database::fetch('SELECT * FROM foundations WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$foundation) $this->abort(404, 'Yayasan tidak ditemukan.');
        $data = $this->validateOrBack([
            'name' => 'required|max:191',
            'legal_number' => 'nullable|max:100',
            'leader_name' => 'nullable|max:150',
            'phone' => 'nullable|max:30',
            'email' => 'nullable|email|max:191',
            'address' => 'nullable',
            'district' => 'nullable|max:100',
            'regency' => 'nullable|max:100',
            'notes' => 'nullable',
            'status' => 'required|in:active,inactive',
        ], '/foundations/' . $id);

        Database::transaction(function () use ($data, $foundation): void {
            Database::update('foundations', [
                'name' => $data['name'],
                'legal_number' => $data['legal_number'] ?: null,
                'leader_name' => $data['leader_name'] ?: null,
                'phone' => $data['phone'] ?: null,
                'email' => $data['email'] ?: null,
                'address' => $data['address'] ?: null,
                'district' => $data['district'] ?: null,
                'regency' => $data['regency'] ?: null,
                'notes' => $data['notes'] ?: null,
                'status' => $data['status'],
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $foundation['id']]);
            Database::update('customers', [
                'name' => $data['name'],
                'head_name' => $data['leader_name'] ?: null,
                'phone' => $data['phone'] ?: null,
                'email' => $data['email'] ?: null,
                'address' => $data['address'] ?: null,
                'district' => $data['district'] ?: null,
                'regency' => $data['regency'] ?: null,
                'status' => $data['status'],
                'internal_notes' => $data['notes'] ?: null,
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $foundation['customer_id']]);
        });
        $this->audit('foundation.updated', 'foundation', $id, 'Data yayasan diperbarui');
        flash('success', 'Perubahan Disimpan', 'Data yayasan berhasil diperbarui.');
        redirect('/foundations/' . $id);
    }

    public function attachInstitution(string $id): void
    {
        $this->authorize('foundations.manage');
        $foundation = Database::fetch('SELECT * FROM foundations WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$foundation) $this->abort(404, 'Yayasan tidak ditemukan.');
        $institutionId = (int) $this->request->input('institution_id', 0);
        $institution = Database::fetch('SELECT * FROM institutions WHERE id = ? AND deleted_at IS NULL', [$institutionId]);
        if (!$institution) {
            flash('error', 'Madrasah Tidak Ditemukan', 'Pilih madrasah yang valid.');
            redirect('/foundations/' . $id);
        }
        if ((int) ($institution['foundation_id'] ?? 0) === (int) $foundation['id']) {
            flash('warning', 'Sudah Terhubung', 'Madrasah tersebut sudah berada pada yayasan ini.');
            redirect('/foundations/' . $id);
        }
        $fromFoundationId = $institution['foundation_id'] ? (int) $institution['foundation_id'] : null;
        Database::transaction(function () use ($institution, $foundation, $fromFoundationId, $institutionId): void {
            $now = date('Y-m-d H:i:s');
            Database::update('institutions', ['foundation_id' => (int) $foundation['id'], 'updated_at' => $now], 'id = ?', [$institutionId]);
            Database::insert('foundation_institution_histories', [
                'foundation_id' => (int) $foundation['id'],
                'institution_id' => $institutionId,
                'action' => $fromFoundationId ? 'moved' : 'attached',
                'from_foundation_id' => $fromFoundationId,
                'to_foundation_id' => (int) $foundation['id'],
                'notes' => $fromFoundationId ? 'Dipindahkan ke yayasan ini melalui prosedur terdaftar.' : 'Madrasah ditambahkan ke yayasan.',
                'admin_id' => Auth::id(),
                'created_at' => $now,
            ]);
        });
        $this->audit('foundation.institution_attached', 'foundation', $id, $institution['name'] . ' ditambahkan/dipindahkan ke yayasan', ['institution_id' => $institutionId, 'from_foundation_id' => $fromFoundationId]);
        flash('success', 'Madrasah Terhubung', $institution['name'] . ' sekarang berada di bawah ' . $foundation['name'] . '.');
        redirect('/foundations/' . $id);
    }

    public function detachInstitution(string $id, string $institutionId): void
    {
        $this->authorize('foundations.manage');
        $foundation = Database::fetch('SELECT * FROM foundations WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$foundation) $this->abort(404, 'Yayasan tidak ditemukan.');
        $institution = Database::fetch('SELECT * FROM institutions WHERE id = ? AND foundation_id = ? AND deleted_at IS NULL', [(int) $institutionId, (int) $id]);
        if (!$institution) {
            flash('error', 'Tidak Valid', 'Madrasah tidak terhubung dengan yayasan ini.');
            redirect('/foundations/' . $id);
        }
        Database::transaction(function () use ($institution, $foundation): void {
            $now = date('Y-m-d H:i:s');
            Database::update('institutions', ['foundation_id' => null, 'updated_at' => $now], 'id = ?', [(int) $institution['id']]);
            Database::insert('foundation_institution_histories', [
                'foundation_id' => (int) $foundation['id'],
                'institution_id' => (int) $institution['id'],
                'action' => 'detached',
                'from_foundation_id' => (int) $foundation['id'],
                'to_foundation_id' => null,
                'notes' => 'Madrasah dilepas menjadi mandiri.',
                'admin_id' => Auth::id(),
                'created_at' => $now,
            ]);
        });
        $this->audit('foundation.institution_detached', 'foundation', $id, $institution['name'] . ' dilepas dari yayasan');
        flash('success', 'Madrasah Dilepas', $institution['name'] . ' sekarang menjadi madrasah mandiri.');
        redirect('/foundations/' . $id);
    }
}
