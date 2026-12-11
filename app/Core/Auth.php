<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

final class Auth
{
    private static ?array $user = null;
    private static ?array $permissionCache = null;

    public static function attempt(string $identifier, string $password): bool
    {
        $admin = Database::fetch(
            'SELECT * FROM admins WHERE (username = ? OR email = ?) AND status = ? AND deleted_at IS NULL LIMIT 1',
            [$identifier, $identifier, 'active']
        );
        if (!$admin || !password_verify($password, (string) $admin['password_hash'])) {
            return false;
        }
        session_regenerate_id(true);
        Csrf::rotate();
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['login_at'] = time();
        $_SESSION['last_activity'] = time();
        Database::update('admins', [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => self::ip(),
        ], 'id = ?', [(int) $admin['id']]);
        if (password_needs_rehash((string) $admin['password_hash'], self::hashAlgorithm())) {
            Database::update('admins', ['password_hash' => self::hash($password)], 'id = ?', [(int) $admin['id']]);
        }
        self::$user = null;
        self::$permissionCache = null;
        Audit::log('login', 'admin', (string) $admin['id'], 'Login berhasil');
        return true;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, self::hashAlgorithm());
    }

    private static function hashAlgorithm(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    public static function check(): bool
    {
        if (empty($_SESSION['admin_id'])) {
            return false;
        }
        $lifetime = (int) config('session.lifetime', 7200);
        if ($lifetime > 0 && isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > $lifetime) {
            self::logout();
            return false;
        }
        $_SESSION['last_activity'] = time();
        return self::user() !== null;
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        if (empty($_SESSION['admin_id'])) {
            return null;
        }
        $admin = Database::fetch('SELECT * FROM admins WHERE id = ? AND status = ? AND deleted_at IS NULL', [(int) $_SESSION['admin_id'], 'active']);
        self::$user = $admin ?: null;
        return self::$user;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : null;
    }

    public static function logout(): void
    {
        unset($_SESSION['admin_id'], $_SESSION['login_at'], $_SESSION['last_activity'], $_SESSION['_permissions'], $_SESSION['_roles']);
        self::$user = null;
        self::$permissionCache = null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
            }
            session_destroy();
        }
    }

    public static function roles(): array
    {
        $id = self::id();
        if (!$id) return [];
        return Database::fetchAll(
            'SELECT r.* FROM roles r JOIN admin_role_assignments ara ON ara.role_id = r.id WHERE ara.admin_id = ? ORDER BY r.name',
            [$id]
        );
    }

    public static function isSuperAdmin(): bool
    {
        foreach (self::roles() as $role) {
            if (($role['slug'] ?? '') === 'super-admin') {
                return true;
            }
        }
        return false;
    }

    public static function permissions(): array
    {
        if (self::$permissionCache !== null) {
            return self::$permissionCache;
        }
        $id = self::id();
        if (!$id) return [];
        try {
            $rows = Database::fetchAll(
                'SELECT DISTINCT p.slug FROM permissions p
                 JOIN role_permissions rp ON rp.permission_id = p.id
                 JOIN admin_role_assignments ara ON ara.role_id = rp.role_id
                 WHERE ara.admin_id = ?',
                [$id]
            );
            self::$permissionCache = array_column($rows, 'slug');
        } catch (Throwable) {
            self::$permissionCache = [];
        }
        return self::$permissionCache;
    }

    public static function can(string $permission): bool
    {
        if (!self::check()) {
            return false;
        }
        if (self::isSuperAdmin()) {
            return true;
        }
        return in_array($permission, self::permissions(), true);
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }
}
