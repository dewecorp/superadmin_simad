<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\AdminAvatar;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;

final class AdminController extends Controller
{
    public function index(): void
    {
        $this->authorize('admins.view');
        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $page = max(1, (int) $this->request->query('page', 1));
        $where = ['a.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(a.name LIKE ? OR a.username LIKE ? OR a.email LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if (in_array($status, ['active', 'inactive'], true)) {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM admins a WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 20);
        $admins = Database::fetchAll(
            "SELECT a.*,
                    (SELECT GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ') FROM admin_role_assignments ara JOIN roles r ON r.id = ara.role_id WHERE ara.admin_id = a.id) AS role_names,
                    (SELECT GROUP_CONCAT(r.id) FROM admin_role_assignments ara JOIN roles r ON r.id = ara.role_id WHERE ara.admin_id = a.id) AS role_ids
             FROM admins a WHERE {$whereSql} ORDER BY a.created_at ASC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $roles = Database::fetchAll('SELECT * FROM roles ORDER BY name');
        $counts = [
            'total' => (int) Database::value('SELECT COUNT(*) FROM admins WHERE deleted_at IS NULL'),
            'active' => (int) Database::value("SELECT COUNT(*) FROM admins WHERE deleted_at IS NULL AND status = 'active'"),
            'inactive' => (int) Database::value("SELECT COUNT(*) FROM admins WHERE deleted_at IS NULL AND status = 'inactive'"),
            'roles' => (int) Database::value('SELECT COUNT(*) FROM roles'),
        ];
        $this->view('admins/index', [
            'title' => 'Administrator',
            'admins' => $admins,
            'roles' => $roles,
            'avatarUrls' => array_reduce($admins, static function (array $urls, array $admin): array {
                $urls[(int) $admin['id']] = AdminAvatar::url($admin);
                return $urls;
            }, []),
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'counts' => $counts,
            'self' => Auth::user(),
            'selfAvatarUrl' => AdminAvatar::url(Auth::user()),
            'breadcrumbs' => [['label' => 'Administrator']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('admins.manage');
        $data = $this->validateOrBack([
            'name' => 'required|max:150',
            'username' => 'required|max:100|regex:/^[A-Za-z0-9._-]+$/|unique:admins,username',
            'email' => 'required|email|max:191|unique:admins,email',
            'phone' => 'nullable|max:30',
            'password' => 'required|min:8|confirmed',
            'role_ids' => 'required',
        ], '/admins');
        $roleIds = array_values(array_unique(array_map('intval', (array) ($this->request->input('role_ids', [])))));
        $roleIds = array_values(array_filter($roleIds, static fn (int $id): bool => $id > 0 && (bool) Database::fetch('SELECT 1 FROM roles WHERE id = ?', [$id])));
        if (!$roleIds) {
            flash('error', 'Peran Wajib', 'Pilih minimal satu peran untuk administrator.');
            redirect('/admins');
        }
        $avatarPath = null;
        $avatarFile = $this->request->file('avatar');
        if ($avatarFile && !empty($avatarFile['name'])) {
            try {
                $avatarPath = AdminAvatar::store($avatarFile);
            } catch (\Throwable $e) {
                flash('error', 'Administrator Gagal Dibuat', $e->getMessage());
                redirect('/admins');
            }
        }
        try {
            $id = Database::transaction(function () use ($data, $roleIds, $avatarPath): int {
                $now = date('Y-m-d H:i:s');
                $id = Database::insert('admins', [
                    'name' => $data['name'],
                    'username' => $data['username'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?: null,
                    'avatar_path' => $avatarPath,
                    'password_hash' => Auth::hash((string) $data['password']),
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                foreach ($roleIds as $roleId) {
                    Database::insert('admin_role_assignments', ['admin_id' => $id, 'role_id' => $roleId, 'assigned_at' => $now]);
                }
                return $id;
            });
        } catch (\Throwable $e) {
            if ($avatarPath !== null) {
                AdminAvatar::delete($avatarPath);
            }
            flash('error', 'Administrator Gagal Dibuat', $e->getMessage());
            redirect('/admins');
        }
        $this->audit('admin.created', 'admin', (string) $id, 'Administrator ' . $data['name'] . ' dibuat');
        flash('success', 'Administrator Dibuat', 'Akun aktif dan dapat masuk dengan kata sandi yang ditetapkan.');
        redirect('/admins');
    }

    public function update(string $id): void
    {
        $this->authorize('admins.manage');
        $admin = Database::fetch('SELECT * FROM admins WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$admin) $this->abort(404, 'Administrator tidak ditemukan.');
        $data = $this->validateOrBack([
            'name' => 'required|max:150',
            'username' => 'required|max:100|regex:/^[A-Za-z0-9._-]+$/|unique:admins,username,' . (int) $admin['id'],
            'email' => 'required|email|max:191|unique:admins,email,' . (int) $admin['id'],
            'phone' => 'nullable|max:30',
            'password' => 'nullable|min:8|confirmed',
        ], '/admins');
        $oldAvatarPath = (string) ($admin['avatar_path'] ?? '');
        $avatarPath = $oldAvatarPath !== '' ? $oldAvatarPath : null;
        $avatarFile = $this->request->file('avatar');
        if ($avatarFile && !empty($avatarFile['name'])) {
            try {
                $avatarPath = AdminAvatar::store($avatarFile);
            } catch (\Throwable $e) {
                flash('error', 'Foto Gagal Diperbarui', $e->getMessage());
                redirect('/admins');
            }
        } elseif ($this->request->boolean('remove_avatar')) {
            $avatarPath = null;
        }

        Database::update('admins', [
            'name' => $data['name'],
            'username' => $data['username'],
            'avatar_path' => $avatarPath,
            'email' => $data['email'],
            'phone' => $data['phone'] ?: null,
            'password_hash' => $data['password'] ? Auth::hash((string) $data['password']) : $admin['password_hash'],
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $admin['id']]);
        if (($avatarFile && !empty($avatarFile['name'])) || ($oldAvatarPath !== '' && $avatarPath === null)) {
            AdminAvatar::delete($oldAvatarPath);
        }
        $this->audit('admin.updated', 'admin', $id, 'Administrator ' . $data['name'] . ' diperbarui');
        flash('success', 'Administrator Diperbarui', 'Perubahan akun disimpan.');
        redirect('/admins');
    }

    public function updateRoles(string $id): void
    {
        $this->authorize('admins.manage');
        $admin = Database::fetch('SELECT * FROM admins WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$admin) $this->abort(404, 'Administrator tidak ditemukan.');
        $roleIds = array_values(array_unique(array_map('intval', (array) $this->request->input('role_ids', []))));
        $roleIds = array_values(array_filter($roleIds, static fn (int $roleId): bool => $roleId > 0 && (bool) Database::fetch('SELECT 1 FROM roles WHERE id = ?', [$roleId])));
        if (!$roleIds) {
            flash('error', 'Peran Wajib', 'Administrator harus memiliki minimal satu peran.');
            redirect('/admins');
        }
        $superRole = Database::fetch("SELECT id FROM roles WHERE slug = 'super-admin' LIMIT 1");
        $hadSuper = (bool) Database::fetch('SELECT 1 FROM admin_role_assignments WHERE admin_id = ? AND role_id = ?', [(int) $admin['id'], (int) ($superRole['id'] ?? 0)]);
        $hasSuper = $superRole && in_array((int) $superRole['id'], $roleIds, true);
        if ((int) $admin['id'] === (int) Auth::id() && $hadSuper && !$hasSuper) {
            flash('error', 'Peran Dikunci', 'Anda tidak dapat menghapus peran super admin dari akun sendiri.');
            redirect('/admins');
        }
        if ($hadSuper && !$hasSuper) {
            $remaining = (int) Database::value(
                'SELECT COUNT(DISTINCT ara.admin_id) FROM admin_role_assignments ara JOIN admins a ON a.id = ara.admin_id WHERE ara.role_id = ? AND a.status = ? AND a.deleted_at IS NULL',
                [(int) $superRole['id'], 'active']
            );
            if ($remaining <= 1) {
                flash('error', 'Super Admin Terakhir', 'Sistem harus memiliki minimal satu super admin aktif.');
                redirect('/admins');
            }
        }
        Database::transaction(function () use ($admin, $roleIds): void {
            Database::query('DELETE FROM admin_role_assignments WHERE admin_id = ?', [(int) $admin['id']]);
            $now = date('Y-m-d H:i:s');
            foreach ($roleIds as $roleId) {
                Database::insert('admin_role_assignments', ['admin_id' => (int) $admin['id'], 'role_id' => $roleId, 'assigned_at' => $now]);
            }
        });
        $this->audit('admin.roles_updated', 'admin', $id, 'Peran administrator diperbarui');
        flash('success', 'Peran Diperbarui', 'Hak akses administrator langsung berlaku.');
        redirect('/admins');
    }

    public function toggleStatus(string $id): void
    {
        $this->authorize('admins.manage');
        $admin = Database::fetch('SELECT * FROM admins WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$admin) $this->abort(404, 'Administrator tidak ditemukan.');
        if ((int) $admin['id'] === (int) Auth::id()) {
            flash('error', 'Tidak Diizinkan', 'Anda tidak dapat menonaktifkan akun sendiri.');
            redirect('/admins');
        }
        $newStatus = $admin['status'] === 'active' ? 'inactive' : 'active';
        if ($newStatus === 'inactive') {
            $superRole = Database::fetch("SELECT id FROM roles WHERE slug = 'super-admin' LIMIT 1");
            $isSuper = $superRole && Database::fetch('SELECT 1 FROM admin_role_assignments WHERE admin_id = ? AND role_id = ?', [(int) $admin['id'], (int) $superRole['id']]);
            if ($isSuper) {
                $activeSupers = (int) Database::value(
                    "SELECT COUNT(DISTINCT ara.admin_id) FROM admin_role_assignments ara JOIN admins a ON a.id = ara.admin_id WHERE ara.role_id = ? AND a.status = 'active' AND a.deleted_at IS NULL",
                    [(int) $superRole['id']]
                );
                if ($activeSupers <= 1) {
                    flash('error', 'Super Admin Terakhir', 'Tidak dapat menonaktifkan satu-satunya super admin aktif.');
                    redirect('/admins');
                }
            }
        }
        Database::update('admins', ['status' => $newStatus, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $admin['id']]);
        $this->audit('admin.status_changed', 'admin', $id, 'Status administrator menjadi ' . $newStatus);
        flash('success', 'Status Diperbarui', 'Akun administrator kini ' . status_label($newStatus) . '.');
        redirect('/admins');
    }

    public function updateProfile(): void
    {
        $admin = $this->admin();
        $data = $this->validateOrBack([
            'name' => 'required|max:150',
            'email' => 'required|email|max:191|unique:admins,email,' . (int) $admin['id'],
            'phone' => 'nullable|max:30',
            'current_password' => 'nullable',
            'password' => 'nullable|min:8|confirmed',
        ], '/admins');
        $oldAvatarPath = (string) ($admin['avatar_path'] ?? '');
        $avatarPath = $oldAvatarPath !== '' ? $oldAvatarPath : null;
        $avatarFile = $this->request->file('avatar');
        if ($avatarFile && !empty($avatarFile['name'])) {
            try {
                $avatarPath = AdminAvatar::store($avatarFile);
            } catch (\Throwable $e) {
                flash('error', 'Foto Gagal Diperbarui', $e->getMessage());
                redirect('/admins');
            }
        } elseif ($this->request->boolean('remove_avatar')) {
            $avatarPath = null;
        }
        $hash = (string) $admin['password_hash'];
        if (!empty($data['password'])) {
            if (empty($data['current_password']) || !password_verify((string) $data['current_password'], $hash)) {
                flash('error', 'Kata Sandi Salah', 'Masukkan kata sandi saat ini untuk mengganti kata sandi.');
                redirect('/admins');
            }
            $hash = Auth::hash((string) $data['password']);
        }
        Database::update('admins', [
            'name' => $data['name'],
            'avatar_path' => $avatarPath,
            'email' => $data['email'],
            'phone' => $data['phone'] ?: null,
            'password_hash' => $hash,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $admin['id']]);
        if (($avatarFile && !empty($avatarFile['name'])) || ($oldAvatarPath !== '' && $avatarPath === null)) {
            AdminAvatar::delete($oldAvatarPath);
        }
        $this->audit('profile.updated', 'admin', (string) $admin['id'], 'Profil pribadi diperbarui');
        flash('success', 'Profil Diperbarui', 'Data profil Anda disimpan.');
        redirect('/admins');
    }
}
