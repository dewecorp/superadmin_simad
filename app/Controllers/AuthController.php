<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Validator;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        $adminCount = (int) Database::value('SELECT COUNT(*) FROM admins');
        $this->view('auth/login', [
            'title' => 'Masuk',
            'showSetupLink' => $adminCount === 0,
        ], 'layouts/auth');
    }

    public function login(): void
    {
        $identifier = trim((string) $this->request->input('identifier', ''));
        $password = (string) $this->request->input('password', '');
        $ip = $this->request->ip();
        $max = (int) config('security.login_max_attempts', 5);
        $window = (int) config('security.login_lockout_seconds', 900);

        if (RateLimiter::tooMany($ip, $max, $window)) {
            flash('error', 'Terlalu Banyak Percobaan', 'Akses login dikunci sementara. Coba lagi setelah 15 menit.');
            redirect('/login');
        }

        $validator = Validator::make(['identifier' => $identifier, 'password' => $password])
            ->validate(['identifier' => 'required|max:191', 'password' => 'required|min:1']);

        if ($validator->fails()) {
            RateLimiter::hit($ip, $identifier, false);
            flash('error', 'Login Gagal', $validator->firstError() ?? 'Periksa data login.');
            $_SESSION['_old'] = ['identifier' => $identifier];
            redirect('/login');
        }

        if (!Auth::attempt($identifier, $password)) {
            RateLimiter::hit($ip, $identifier, false);
            $_SESSION['_old'] = ['identifier' => $identifier];
            flash('error', 'Login Gagal', 'Username/email atau password tidak sesuai.');
            redirect('/login');
        }

        RateLimiter::hit($ip, $identifier, true);
        RateLimiter::clear($ip);
        unset($_SESSION['_old']);
        $intended = $_SESSION['_intended'] ?? '/dashboard';
        unset($_SESSION['_intended']);
        // Only allow local paths.
        if (!is_string($intended) || !str_starts_with($intended, '/') || str_starts_with($intended, '//')) {
            $intended = '/dashboard';
        }
        // Strip base path if present.
        if (SBM_BASE_PATH !== '' && str_starts_with($intended, SBM_BASE_PATH)) {
            $intended = substr($intended, strlen(SBM_BASE_PATH)) ?: '/dashboard';
        }
        flash('success', 'Selamat Datang', 'Login berhasil.');
        redirect($intended);
    }

    public function logout(): void
    {
        \App\Core\Audit::log('logout', 'admin', (string) Auth::id(), 'Logout');
        Auth::logout();
        flash('success', 'Berhasil Keluar', 'Sesi Anda telah diakhiri.');
        redirect('/login');
    }

    public function showSetup(): void
    {
        if ((int) Database::value('SELECT COUNT(*) FROM admins') > 0) {
            redirect('/login');
        }
        $superRole = Database::fetch('SELECT id FROM roles WHERE slug = ?', ['super-admin']);
        $roleCount = (int) Database::value('SELECT COUNT(*) FROM roles');
        $this->view('auth/setup', [
            'title' => 'Setup Awal',
            'ready' => (bool) $superRole && $roleCount > 0,
        ], 'layouts/auth');
    }

    public function setup(): void
    {
        if ((int) Database::value('SELECT COUNT(*) FROM admins') > 0) {
            redirect('/login');
        }
        $superRole = Database::fetch('SELECT id FROM roles WHERE slug = ?', ['super-admin']);
        if (!$superRole) {
            flash('error', 'Seed Belum Dijalankan', 'Jalankan php scripts/seed.php melalui terminal terlebih dahulu.');
            redirect('/setup');
        }

        $rules = [
            'name' => 'required|max:150',
            'email' => 'required|email|max:191|unique:admins,email',
            'username' => 'required|min:3|max:100|unique:admins,username',
            'password' => 'required|min:8|max:100|confirmed',
        ];
        $data = $this->validateOrBack($rules, '/setup');

        $adminId = Database::insert('admins', [
            'name' => $data['name'],
            'email' => $data['email'],
            'username' => $data['username'],
            'password_hash' => Auth::hash((string) $data['password']),
            'status' => 'active',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        Database::insert('admin_role_assignments', [
            'admin_id' => $adminId,
            'role_id' => (int) $superRole['id'],
            'assigned_at' => date('Y-m-d H:i:s'),
        ]);
        \App\Core\Audit::log('setup.owner_created', 'admin', (string) $adminId, 'Akun Super Admin pertama dibuat');
        Auth::attempt($data['username'], (string) $data['password']);
        flash('success', 'Setup Selesai', 'Akun Super Admin berhasil dibuat. Lengkapi pengaturan bisnis Anda.');
        redirect('/settings');
    }
}
