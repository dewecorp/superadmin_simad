<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\RateLimiter;
use PDO;
use Throwable;

/**
 * Password recovery for the owner account. Access is proven by knowing the
 * database credentials configured for this installation, so no terminal or
 * file editing is required.
 */
final class RecoveryController extends Controller
{
    public function show(): void
    {
        $this->view('auth/recover', [
            'title' => 'Pemulihan Akun',
            'dbCredentialsRequired' => $this->dbCredentialsRequired(),
        ], 'layouts/auth');
    }

    /**
     * Instalasi lokal tanpa password database tidak perlu memasukkan kredensial
     * database lagi. Di produksi (APP_ENV=production) bukti kepemilikan tetap
     * wajib agar halaman pemulihan tidak menjadi pintu belakang.
     */
    private function dbCredentialsRequired(): bool
    {
        $password = (string) ((array) config('db'))['password'];
        return config('app.env') === 'production' || $password !== '';
    }

    public function reset(): void
    {
        $ip = $this->request->ip();
        if (RateLimiter::tooMany('recover:' . $ip, 5, 900)) {
            flash('error', 'Terlalu Banyak Percobaan', 'Pemulihan akun dikunci sementara. Coba lagi setelah 15 menit.');
            redirect('/recover');
        }

        $identifier = trim((string) $this->request->input('identifier', ''));
        $dbUsername = trim((string) $this->request->input('db_username', ''));
        $dbPassword = (string) $this->request->input('db_password', '');
        $password = (string) $this->request->input('password', '');
        $confirmation = (string) $this->request->input('password_confirmation', '');

        $config = (array) config('db');
        $configuredPassword = (string) ($config['password'] ?? '');
        $isProduction = config('app.env') === 'production';
        $credentialsRequired = $this->dbCredentialsRequired();
        $credentialsProvided = $dbUsername !== '' || $dbPassword !== '';

        $errors = [];
        if ($isProduction && $configuredPassword === '') {
            $errors[] = 'Pemulihan tidak diizinkan karena database produksi tidak memakai password.';
        }
        if ($credentialsRequired && $dbUsername === '') {
            $errors[] = 'Username database wajib diisi.';
        }
        if ($credentialsRequired && $dbPassword === '') {
            $errors[] = 'Password database wajib diisi.';
        }
        if (!$credentialsRequired && $dbUsername === '' && $dbPassword !== '') {
            $errors[] = 'Isi username database bila mengisi password database.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password baru minimal 8 karakter.';
        }
        if ($password !== $confirmation) {
            $errors[] = 'Konfirmasi password baru tidak sama.';
        }
        if ($errors !== []) {
            RateLimiter::hit('recover:' . $ip, $identifier, false);
            $_SESSION['_old'] = ['identifier' => $identifier, 'db_username' => $dbUsername];
            flash('error', 'Periksa Data', $errors[0]);
            redirect('/recover');
        }

        if ($credentialsRequired || $credentialsProvided) {
            try {
                // Verify ownership by reconnecting with the credentials the owner
                // supplied, instead of trusting the credentials in .env.
                new PDO(
                    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $config['host'], $config['port'], $config['database'], $config['charset']),
                    $dbUsername !== '' ? $dbUsername : (string) $config['username'],
                    $dbPassword,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
            } catch (Throwable) {
                RateLimiter::hit('recover:' . $ip, $identifier, false);
                $_SESSION['_old'] = ['identifier' => $identifier, 'db_username' => $dbUsername];
                flash('error', 'Pemulihan Gagal', 'Username atau password database tidak cocok dengan instalasi ini.');
                redirect('/recover');
            }
        }

        $admin = $this->findOwner($identifier);
        if ($admin === null) {
            RateLimiter::hit('recover:' . $ip, $identifier, false);
            $_SESSION['_old'] = ['identifier' => $identifier, 'db_username' => $dbUsername];
            flash('error', 'Pemulihan Gagal', 'Akun super admin tidak ditemukan. Periksa username atau email pemilik.');
            redirect('/recover');
        }

        Database::update('admins', [
            'password_hash' => Auth::hash($password),
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $admin['id']]);

        RateLimiter::clear('recover:' . $ip);
        unset($_SESSION['_old']);
        Audit::log('admin.password_reset', 'admin', (string) $admin['id'], 'Password super admin direset melalui pemulihan akun');
        flash('success', 'Password Direset', 'Silakan masuk dengan password baru Anda.');
        redirect('/login');
    }

    private function findOwner(string $identifier): ?array
    {
        $sql = 'SELECT a.id, a.username, a.email FROM admins a
            JOIN admin_role_assignments ara ON ara.admin_id = a.id
            JOIN roles r ON r.id = ara.role_id
            WHERE r.slug = ?';
        $params = ['super-admin'];

        if ($identifier !== '') {
            $sql .= ' AND (a.username = ? OR a.email = ?)';
            $params[] = $identifier;
            $params[] = $identifier;
        }
        $sql .= ' ORDER BY a.id ASC';

        $rows = Database::fetchAll($sql, $params);
        if (count($rows) === 1) {
            return $rows[0];
        }
        if (count($rows) > 1 && $identifier !== '') {
            return $rows[0];
        }
        return null;
    }
}
