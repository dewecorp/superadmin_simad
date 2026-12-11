<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\Auth;
use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$name = $argv[1] ?? null;
$email = $argv[2] ?? null;
$username = $argv[3] ?? null;
$password = $argv[4] ?? null;
if (!$name || !$email || !$username || !$password) {
    fwrite(STDERR, "Usage: php scripts/create_admin.php \"Nama\" email@domain.com username \"password\"\n");
    exit(1);
}
if (strlen($password) < 8) {
    fwrite(STDERR, "Password minimal 8 karakter.\n");
    exit(1);
}
if (Database::fetch('SELECT id FROM admins WHERE email = ? OR username = ?', [$email, $username])) {
    fwrite(STDERR, "Email atau username sudah digunakan.\n");
    exit(1);
}
$adminId = Database::insert('admins', [
    'name' => $name,
    'email' => $email,
    'username' => $username,
    'password_hash' => Auth::hash($password),
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$role = Database::fetch('SELECT id FROM roles WHERE slug = ?', ['super-admin']);
if (!$role) {
    fwrite(STDERR, "Role super-admin tidak ada. Jalankan php scripts/seed.php terlebih dahulu.\n");
    exit(1);
}
Database::insert('admin_role_assignments', ['admin_id' => $adminId, 'role_id' => (int) $role['id']]);
echo "Akun Super Admin dibuat: {$username}\n";
