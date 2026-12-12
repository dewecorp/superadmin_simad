<?php
declare(strict_types=1);

/**
 * Reset password administrator Superadmin lewat CLI.
 *
 * Usage:
 *   php scripts/reset_password.php --list
 *   php scripts/reset_password.php <username|email> [password-baru]
 *   php scripts/reset_password.php <username|email> --generate
 *
 * Jika password tidak diberikan, script meminta input manual.
 * `--generate` membuat password sementara acak 16 karakter dan menampilkannya sekali.
 */

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\Auth;
use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$args = array_slice($argv, 1);

if (in_array('--list', $args, true)) {
    $admins = Database::fetchAll('SELECT id, name, username, email, status, last_login_at FROM admins ORDER BY id');
    if (!$admins) {
        echo "Belum ada akun administrator. Buat lewat /setup atau scripts/create_admin.php.\n";
        exit(0);
    }
    printf("%-5s %-22s %-28s %-10s %s\n", 'ID', 'USERNAME', 'EMAIL', 'STATUS', 'LOGIN TERAKHIR');
    foreach ($admins as $admin) {
        printf(
            "%-5d %-22s %-28s %-10s %s\n",
            (int) $admin['id'],
            (string) $admin['username'],
            (string) $admin['email'],
            (string) $admin['status'],
            (string) ($admin['last_login_at'] ?: '-')
        );
    }
    exit(0);
}

$identifier = $args[0] ?? null;
if ($identifier === null || str_starts_with((string) $identifier, '--')) {
    fwrite(STDERR, "Usage: php scripts/reset_password.php <username|email> [password-baru|--generate]\n");
    fwrite(STDERR, "       php scripts/reset_password.php --list\n");
    exit(1);
}

$admin = Database::fetch('SELECT * FROM admins WHERE username = ? OR email = ? LIMIT 1', [$identifier, $identifier]);
if (!$admin) {
    fwrite(STDERR, "Akun tidak ditemukan: {$identifier}\n");
    fwrite(STDERR, "Lihat daftar akun: php scripts/reset_password.php --list\n");
    exit(1);
}

$generate = in_array('--generate', $args, true);
$password = $args[1] ?? null;
if ($generate) {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%';
    $password = '';
    for ($i = 0; $i < 16; $i++) {
        $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
} elseif ($password === null || $password === '') {
    fwrite(STDOUT, 'Password baru untuk ' . $admin['username'] . ': ');
    $password = fgets(STDIN);
    $password = $password === false ? '' : rtrim($password, "\r\n");
}

if (strlen((string) $password) < 8) {
    fwrite(STDERR, "Password minimal 8 karakter.\n");
    exit(1);
}

Database::update('admins', [
    'password_hash' => Auth::hash((string) $password),
    'status' => 'active',
    'updated_at' => date('Y-m-d H:i:s'),
], 'id = ?', [(int) $admin['id']]);

echo "Password berhasil direset untuk {$admin['username']} ({$admin['email']}).\n";
if ($generate) {
    echo "Password sementara: {$password}\n";
    echo "Segera ganti password setelah login.\n";
}
