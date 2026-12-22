<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use PDO;
use Throwable;

/**
 * Web-based first-run installer. Removes the need to create .env manually or
 * run migration/seed scripts from a terminal: an administrator only uploads the
 * application, opens it in a browser, and fills one form.
 */
final class InstallerService
{
    public static function lockPath(): string
    {
        return SBM_STORAGE . DIRECTORY_SEPARATOR . 'installed.lock';
    }

    public static function installed(): bool
    {
        return is_file(self::lockPath());
    }

    public static function ensureDirectories(): void
    {
        $dirs = [
            SBM_STORAGE,
            SBM_STORAGE . DIRECTORY_SEPARATOR . 'logs',
            SBM_STORAGE . DIRECTORY_SEPARATOR . 'backups',
            SBM_STORAGE . DIRECTORY_SEPARATOR . 'private',
            SBM_STORAGE . DIRECTORY_SEPARATOR . 'cache',
            SBM_STORAGE . DIRECTORY_SEPARATOR . 'keys',
            SBM_ROOT . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads',
            SBM_ROOT . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'cache',
        ];
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }
    }

    /**
     * @return list<array{label:string,ok:bool,required:bool,detail:string}>
     */
    public static function requirements(): array
    {
        self::ensureDirectories();

        $checks = [];
        $checks[] = [
            'label' => 'PHP 8.1 atau lebih baru',
            'ok' => version_compare(PHP_VERSION, '8.1.0', '>='),
            'required' => true,
            'detail' => 'Versi saat ini: ' . PHP_VERSION,
        ];

        $extensions = [
            'pdo_mysql' => 'Koneksi database MySQL',
            'openssl' => 'Enkripsi',
            'mbstring' => 'Pengolahan teks',
            'json' => 'Format data',
            'sodium' => 'Tanda tangan lisensi Ed25519',
            'zip' => 'Pembaruan sistem',
            'curl' => 'Pembaruan sistem',
        ];
        foreach ($extensions as $extension => $purpose) {
            $checks[] = [
                'label' => 'Ekstensi PHP: ' . $extension,
                'ok' => extension_loaded($extension),
                'required' => !in_array($extension, ['zip', 'curl'], true),
                'detail' => $purpose,
            ];
        }

        $paths = [
            '.env (folder aplikasi)' => SBM_ROOT,
            'storage' => SBM_STORAGE,
            'storage/logs' => SBM_STORAGE . DIRECTORY_SEPARATOR . 'logs',
            'storage/keys' => SBM_STORAGE . DIRECTORY_SEPARATOR . 'keys',
            'public/uploads' => SBM_ROOT . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads',
            'public/cache' => SBM_ROOT . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'cache',
            'config/signing_public_keys.php' => SBM_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'signing_public_keys.php',
        ];
        foreach ($paths as $label => $path) {
            $checks[] = [
                'label' => 'Dapat ditulis: ' . $label,
                'ok' => is_writable($path),
                'required' => true,
                'detail' => $path,
            ];
        }

        return $checks;
    }

    /**
     * @return array{ok:bool,message:string,pdo:?PDO,created:bool}
     */
    public static function connect(string $host, int $port, string $database, string $username, string $password): array
    {
        $database = trim($database);
        if ($database === '' || preg_match('/[^A-Za-z0-9_\-]/', $database)) {
            return ['ok' => false, 'message' => 'Nama database hanya boleh berisi huruf, angka, garis bawah, atau tanda hubung.', 'pdo' => null, 'created' => false];
        }

        $baseDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port);
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            $pdo = new PDO($baseDsn . ';dbname=' . $database, $username, $password, $options);
            return ['ok' => true, 'message' => 'Database terhubung.', 'pdo' => $pdo, 'created' => false];
        } catch (Throwable $connectError) {
            try {
                $root = new PDO($baseDsn, $username, $password, $options);
                $root->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $database) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $pdo = new PDO($baseDsn . ';dbname=' . $database, $username, $password, $options);
                return ['ok' => true, 'message' => 'Database dibuat dan terhubung.', 'pdo' => $pdo, 'created' => true];
            } catch (Throwable) {
                return [
                    'ok' => false,
                    'message' => 'Database tidak dapat diakses. Pastikan database sudah dibuat di cPanel (MySQL Databases), user sudah ditambahkan ke database, dan data di bawah benar.',
                    'pdo' => null,
                    'created' => false,
                ];
            }
        }
    }

    public static function detectAppUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $base = defined('SBM_BASE_PATH') ? SBM_BASE_PATH : '';
        return $scheme . '://' . $host . $base;
    }

    /**
     * Write .env so the application works on the next request without any
     * manual configuration. Values already present are preserved unless the
     * installer explicitly overrides them.
     */
    public static function writeEnv(array $values): void
    {
        $path = SBM_ROOT . DIRECTORY_SEPARATOR . '.env';
        $existing = [];
        if (is_file($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = explode('=', $line, 2);
                $existing[trim($key)] = trim($value);
            }
        }

        $appKey = (string) ($existing['APP_KEY'] ?? '');
        if ($appKey === '') {
            $appKey = bin2hex(random_bytes(32));
        }

        $defaults = [
            'APP_NAME' => $values['app_name'] ?? 'SIMAD Business Management',
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => $values['app_url'] ?? self::detectAppUrl(),
            'APP_TIMEZONE' => $existing['APP_TIMEZONE'] ?? 'Asia/Jakarta',
            'APP_KEY' => $appKey,
            'DB_HOST' => $values['db_host'] ?? 'localhost',
            'DB_PORT' => (string) ($values['db_port'] ?? 3306),
            'DB_DATABASE' => $values['db_database'] ?? '',
            'DB_USERNAME' => $values['db_username'] ?? '',
            'DB_PASSWORD' => $values['db_password'] ?? '',
            'SESSION_NAME' => $existing['SESSION_NAME'] ?? 'SBM_SESSION',
            'SESSION_LIFETIME' => $existing['SESSION_LIFETIME'] ?? '7200',
            'LOGIN_MAX_ATTEMPTS' => $existing['LOGIN_MAX_ATTEMPTS'] ?? '5',
            'LOGIN_LOCKOUT_SECONDS' => $existing['LOGIN_LOCKOUT_SECONDS'] ?? '900',
            'API_TIMESTAMP_TOLERANCE' => $existing['API_TIMESTAMP_TOLERANCE'] ?? '300',
            'API_RATE_LIMIT' => $existing['API_RATE_LIMIT'] ?? '120',
            'MAIL_FROM' => $existing['MAIL_FROM'] ?? '',
            'MAIL_FROM_NAME' => $existing['MAIL_FROM_NAME'] ?? 'SIMAD Business',
        ];

        $merged = array_merge($existing, $defaults);
        $lines = ['# Generated by the SIMAD web installer. Do not share this file.'];
        foreach ($merged as $key => $value) {
            if (!preg_match('/^[A-Z0-9_]+$/', (string) $key)) {
                continue;
            }
            $lines[] = $key . '=' . self::envValue((string) $value);
        }

        $temporary = $path . '.tmp';
        if (file_put_contents($temporary, implode(PHP_EOL, $lines) . PHP_EOL, LOCK_EX) === false) {
            throw new InstallerException('Tidak dapat menulis file .env. Periksa izin tulis folder aplikasi.');
        }
        if (!@rename($temporary, $path)) {
            @unlink($temporary);
            throw new InstallerException('Tidak dapat menyimpan file .env.');
        }
        @chmod($path, 0600);
    }

    private static function envValue(string $value): string
    {
        if ($value === '') {
            return '';
        }
        if (preg_match('/^[A-Za-z0-9_.:\/@+\-]*$/', $value)) {
            return $value;
        }
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    public static function createOwner(PDO $pdo, string $name, string $email, string $username, string $password): int
    {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
        if ($count > 0) {
            throw new InstallerException('Akun administrator sudah ada. Buka halaman login.');
        }

        $role = $pdo->prepare('SELECT id FROM roles WHERE slug = ?');
        $role->execute(['super-admin']);
        $roleId = $role->fetchColumn();
        if ($roleId === false) {
            throw new InstallerException('Role super-admin tidak ditemukan setelah seeding.');
        }

        $now = date('Y-m-d H:i:s');
        $statement = $pdo->prepare('INSERT INTO admins (name, username, email, password_hash, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([$name, $username, $email, Auth::hash($password), 'active', $now, $now]);
        $adminId = (int) $pdo->lastInsertId();

        $assignment = $pdo->prepare('INSERT INTO admin_role_assignments (admin_id, role_id, assigned_at) VALUES (?, ?, ?)');
        try {
            $assignment->execute([$adminId, (int) $roleId, $now]);
        } catch (Throwable) {
            $assignment = $pdo->prepare('INSERT INTO admin_role_assignments (admin_id, role_id) VALUES (?, ?)');
            $assignment->execute([$adminId, (int) $roleId]);
        }

        return $adminId;
    }

    public static function generateSigningKeys(): void
    {
        // All Superadmin installations must use the same canonical keys pinned
        // in config/signing_keys.php. Never generate a different pair here:
        // that would make releases fail signature verification on SIMAD
        // installations that pin the official public key.
        foreach ([SigningService::RELEASE, SigningService::LICENSE] as $purpose) {
            SigningService::keyPair($purpose, false);
        }
    }

    /**
     * Run the complete installation. Returns a short log for the UI.
     *
     * @return list<string>
     */
    public static function install(array $input): array
    {
        self::ensureDirectories();

        foreach (self::requirements() as $check) {
            if ($check['required'] && !$check['ok']) {
                throw new InstallerException('Persyaratan belum terpenuhi: ' . $check['label'] . ' (' . $check['detail'] . ')');
            }
        }

        $log = [];

        self::writeEnv($input);
        $log[] = 'Konfigurasi aplikasi disimpan.';

        $connection = self::connect(
            (string) $input['db_host'],
            (int) $input['db_port'],
            (string) $input['db_database'],
            (string) $input['db_username'],
            (string) $input['db_password']
        );
        if (!$connection['ok'] || !$connection['pdo'] instanceof PDO) {
            throw new InstallerException($connection['message']);
        }
        $log[] = $connection['created'] ? 'Database dibuat.' : 'Database terhubung.';

        MigrationService::run($connection['pdo']);
        $log[] = 'Tabel database disiapkan.';

        SeederService::run($connection['pdo']);
        $log[] = 'Data awal (peran, izin, paket, pengaturan) dimuat.';

        self::createOwner(
            $connection['pdo'],
            (string) $input['owner_name'],
            (string) $input['owner_email'],
            (string) $input['owner_username'],
            (string) $input['owner_password']
        );
        $log[] = 'Akun super admin dibuat.';

        try {
            self::generateSigningKeys();
            $log[] = 'Kunci tanda tangan kanonik terverifikasi.';
        } catch (Throwable $e) {
            throw new InstallerException('Kunci tanda tangan kanonik belum siap: ' . $e->getMessage());
        }

        file_put_contents(self::lockPath(), json_encode([
            'installed_at' => date(DATE_ATOM),
            'version' => self::currentVersion(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $log[] = 'Instalasi selesai.';

        return $log;
    }

    private static function currentVersion(): string
    {
        $file = SBM_ROOT . DIRECTORY_SEPARATOR . 'version.json';
        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && !empty($data['version'])) {
                return (string) $data['version'];
            }
        }
        return '1.0.0';
    }
}
