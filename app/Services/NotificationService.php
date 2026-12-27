<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class NotificationService
{
    public static function customer(?int $customerId, string $type, string $title, string $message = '', ?string $link = null): void
    {
        if (!$customerId) return;
        Database::insert('notifications', [
            'customer_id' => $customerId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function permission(string $permission, string $type, string $title, string $message = '', ?string $link = null): void
    {
        $admins = Database::fetchAll(
            'SELECT DISTINCT a.id FROM admins a
             JOIN admin_role_assignments ara ON ara.admin_id = a.id
             JOIN role_permissions rp ON rp.role_id = ara.role_id
             JOIN permissions p ON p.id = rp.permission_id
             WHERE p.slug = ? AND a.status = "active" AND a.deleted_at IS NULL',
            [$permission]
        );
        foreach ($admins as $admin) {
            Database::insert('notifications', [
                'admin_id' => (int) $admin['id'],
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'link' => $link,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public static function permissionOnce(string $permission, string $type, string $title, string $message = '', ?string $link = null, int $withinHours = 24): void
    {
        $admins = Database::fetchAll(
            'SELECT DISTINCT a.id FROM admins a
             JOIN admin_role_assignments ara ON ara.admin_id = a.id
             JOIN role_permissions rp ON rp.role_id = ara.role_id
             JOIN permissions p ON p.id = rp.permission_id
             WHERE p.slug = ? AND a.status = "active" AND a.deleted_at IS NULL',
            [$permission]
        );
        $since = $withinHours > 0 ? date('Y-m-d H:i:s', time() - ($withinHours * 3600)) : null;
        foreach ($admins as $admin) {
            if ($since !== null) {
                $recent = (int) Database::value(
                    'SELECT COUNT(*) FROM notifications WHERE admin_id = ? AND type = ? AND link = ? AND created_at >= ?',
                    [(int) $admin['id'], $type, $link, $since]
                );
                if ($recent > 0) continue;
            }
            Database::insert('notifications', [
                'admin_id' => (int) $admin['id'],
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'link' => $link,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public static function admins(string $type, string $title, string $message = '', ?string $link = null): void
    {
        foreach (Database::fetchAll('SELECT id FROM admins WHERE status = "active" AND deleted_at IS NULL') as $admin) {
            Database::insert('notifications', [
                'admin_id' => (int) $admin['id'],
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'link' => $link,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
