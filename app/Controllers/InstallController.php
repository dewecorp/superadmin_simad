<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\InstallerException;
use App\Services\InstallerService;
use Throwable;

final class InstallController extends Controller
{
    public function show(): void
    {
        $this->guardExistingInstallation();

        $checks = InstallerService::requirements();
        $requiredOk = true;
        foreach ($checks as $check) {
            if ($check['required'] && !$check['ok']) {
                $requiredOk = false;
                break;
            }
        }

        $this->view('install/index', [
            'title' => 'Instalasi',
            'checks' => $checks,
            'requiredOk' => $requiredOk,
            'appUrl' => InstallerService::detectAppUrl(),
        ], 'layouts/install');
    }

    public function store(): void
    {
        $this->guardExistingInstallation();

        $data = [
            'app_url' => trim((string) $this->request->input('app_url', '')),
            'db_host' => trim((string) $this->request->input('db_host', 'localhost')),
            'db_port' => (int) $this->request->input('db_port', 3306),
            'db_database' => trim((string) $this->request->input('db_database', '')),
            'db_username' => trim((string) $this->request->input('db_username', '')),
            'db_password' => (string) $this->request->input('db_password', ''),
            'owner_name' => trim((string) $this->request->input('owner_name', '')),
            'owner_email' => trim((string) $this->request->input('owner_email', '')),
            'owner_username' => trim((string) $this->request->input('owner_username', '')),
            'owner_password' => (string) $this->request->input('owner_password', ''),
            'owner_password_confirmation' => (string) $this->request->input('owner_password_confirmation', ''),
        ];

        $errors = [];
        if ($data['db_host'] === '') {
            $errors[] = 'Host database wajib diisi.';
        }
        if ($data['db_port'] < 1 || $data['db_port'] > 65535) {
            $errors[] = 'Port database tidak valid.';
        }
        if ($data['db_database'] === '' || preg_match('/[^A-Za-z0-9_\-]/', $data['db_database'])) {
            $errors[] = 'Nama database hanya boleh berisi huruf, angka, garis bawah, atau tanda hubung.';
        }
        if ($data['db_username'] === '') {
            $errors[] = 'Username database wajib diisi.';
        }
        if ($data['owner_name'] === '') {
            $errors[] = 'Nama pemilik wajib diisi.';
        }
        if (!filter_var($data['owner_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email pemilik tidak valid.';
        }
        if (strlen($data['owner_username']) < 3 || strlen($data['owner_username']) > 100) {
            $errors[] = 'Username harus 3–100 karakter.';
        }
        if (strlen($data['owner_password']) < 8) {
            $errors[] = 'Password minimal 8 karakter.';
        }
        if ($data['owner_password'] !== $data['owner_password_confirmation']) {
            $errors[] = 'Konfirmasi password tidak sama.';
        }

        if ($data['app_url'] === '') {
            $data['app_url'] = InstallerService::detectAppUrl();
        } elseif (!filter_var($data['app_url'], FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $data['app_url'])) {
            $errors[] = 'Alamat aplikasi harus berupa URL http atau https yang valid.';
        }

        if ($errors !== []) {
            $_SESSION['_old'] = $data;
            flash('error', 'Periksa Data', $errors[0]);
            redirect('/install');
        }

        try {
            InstallerService::install($data);
        } catch (InstallerException $e) {
            $_SESSION['_old'] = $data;
            flash('error', 'Instalasi Gagal', $e->getMessage());
            redirect('/install');
        } catch (Throwable $e) {
            $_SESSION['_old'] = $data;
            flash('error', 'Instalasi Gagal', 'Terjadi kesalahan saat instalasi. Periksa izin folder dan konfigurasi database.');
            error_log('Installer error: ' . $e->getMessage());
            redirect('/install');
        }

        unset($_SESSION['_old']);
        flash('success', 'Instalasi Berhasil', 'Aplikasi siap dipakai. Silakan masuk dengan akun super admin Anda.');
        redirect('/login');
    }

    /**
     * Prevent re-installation when an existing database already has an
     * administrator, even if the installation marker file was removed.
     */
    private function guardExistingInstallation(): void
    {
        if (InstallerService::installed()) {
            redirect('/login');
        }
        if (!is_file(SBM_ROOT . DIRECTORY_SEPARATOR . '.env')) {
            return;
        }
        try {
            if ((int) Database::value('SELECT COUNT(*) FROM admins') > 0) {
                @file_put_contents(InstallerService::lockPath(), json_encode([
                    'installed_at' => date(DATE_ATOM),
                    'detected' => true,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                redirect('/login');
            }
        } catch (Throwable) {
            // Database is not reachable. The installer may continue so the
            // administrator can correct the credentials.
        }
    }
}
