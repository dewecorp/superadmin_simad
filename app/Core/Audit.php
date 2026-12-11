<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

final class Audit
{
    public static function log(string $action, ?string $entityType = null, ?string $entityId = null, ?string $description = null, array $metadata = []): void
    {
        try {
            $user = Auth::user();
            Database::insert('audit_logs', [
                'admin_id' => $user ? (int) $user['id'] : null,
                'actor_name' => $user['name'] ?? 'Sistem',
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'description' => $description,
                'metadata' => $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
                'ip_address' => Auth::ip(),
                'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            error_log('Audit log failed: ' . $e->getMessage());
        }
    }
}
