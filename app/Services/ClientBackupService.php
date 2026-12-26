<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use InvalidArgumentException;
use Throwable;

/**
 * Antrean backup database client yang dipicu dari Superadmin.
 *
 * Alur: Superadmin membuat permintaan -> heartbeat client mengambil permintaan
 * (status delivered) -> client membuat backup lokal -> client melapor balik
 * status/metadata ke endpoint bertanda tangan. Isi database tidak diunggah.
 */
final class ClientBackupService
{
    public const PENDING_TTL_HOURS = 24;
    public const DELIVERED_TTL_HOURS = 6;

    public const STATUSES = [
        'pending' => 'Menunggu heartbeat',
        'delivered' => 'Diterima client',
        'completed' => 'Berhasil',
        'failed' => 'Gagal',
        'cancelled' => 'Dibatalkan',
        'expired' => 'Kedaluwarsa',
    ];

    public static function find(int $requestId): ?array
    {
        return Database::fetch('SELECT * FROM installation_backup_requests WHERE id = ?', [$requestId]);
    }

    public static function expireStale(?int $installationId = null): int
    {
        $sql = "UPDATE installation_backup_requests
                SET status = 'expired', updated_at = NOW()
                WHERE (
                    (status = 'pending' AND requested_at < DATE_SUB(NOW(), INTERVAL " . self::PENDING_TTL_HOURS . " HOUR))
                    OR (status = 'delivered' AND delivered_at < DATE_SUB(NOW(), INTERVAL " . self::DELIVERED_TTL_HOURS . ' HOUR))
                )';
        $params = [];
        if ($installationId !== null) {
            $sql .= ' AND installation_id = ?';
            $params[] = $installationId;
        }
        return Database::query($sql, $params)->rowCount();
    }

    /**
     * @return array{ok:bool,queued:bool,request:array<string,mixed>,message:string}
     */
    public static function request(int $installationId, ?int $adminId, string $reason = ''): array
    {
        $installation = Database::fetch(
            'SELECT id, installation_id, name, status FROM installations WHERE id = ? AND deleted_at IS NULL',
            [$installationId]
        );
        if (!$installation) {
            throw new InvalidArgumentException('Instalasi tidak ditemukan.');
        }
        if ((string) ($installation['status'] ?? '') !== 'active') {
            throw new InvalidArgumentException('Permintaan backup hanya dapat dikirim ke instalasi berstatus aktif.');
        }
        self::expireStale($installationId);
        $active = Database::fetch(
            "SELECT * FROM installation_backup_requests
             WHERE installation_id = ? AND status IN ('pending', 'delivered')
             ORDER BY id DESC LIMIT 1",
            [$installationId]
        );
        if ($active) {
            return [
                'ok' => true,
                'queued' => false,
                'request' => $active,
                'message' => 'Masih ada permintaan backup aktif (#' . (int) $active['id'] . '). Tunggu heartbeat client atau batalkan permintaan tersebut.',
            ];
        }

        $reason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');
        $reason = $reason !== '' ? mb_substr($reason, 0, 255) : null;
        $now = date('Y-m-d H:i:s');
        $id = Database::insert('installation_backup_requests', [
            'installation_id' => $installationId,
            'requested_by' => $adminId,
            'reason' => $reason,
            'status' => 'pending',
            'requested_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $row = self::find($id);
        if (!$row) {
            throw new \RuntimeException('Permintaan backup gagal disimpan.');
        }
        return [
            'ok' => true,
            'queued' => true,
            'request' => $row,
            'message' => 'Permintaan backup diantrikan. Client akan memprosesnya saat heartbeat berikutnya.',
        ];
    }

    public static function cancel(int $installationId, int $requestId): array
    {
        $row = Database::fetch(
            'SELECT * FROM installation_backup_requests WHERE id = ? AND installation_id = ?',
            [$requestId, $installationId]
        );
        if (!$row) {
            throw new InvalidArgumentException('Permintaan backup tidak ditemukan.');
        }
        if (!in_array((string) $row['status'], ['pending', 'delivered'], true)) {
            throw new InvalidArgumentException('Hanya permintaan yang masih aktif yang dapat dibatalkan.');
        }
        $now = date('Y-m-d H:i:s');
        Database::update('installation_backup_requests', [
            'status' => 'cancelled',
            'finished_at' => $now,
            'updated_at' => $now,
        ], 'id = ?', [$requestId]);
        return self::find($requestId) ?: $row;
    }

    /**
     * Ambil satu permintaan pending untuk dikirim lewat heartbeat client.
     * Status langsung menjadi delivered agar heartbeat berikutnya tidak dobel.
     */
    public static function claimNext(int $installationId): ?array
    {
        try {
            self::expireStale($installationId);
        } catch (Throwable $e) {
            error_log('Client backup expire failed: ' . $e->getMessage());
        }
        return Database::transaction(static function () use ($installationId): ?array {
            $row = Database::fetch(
                "SELECT * FROM installation_backup_requests
                 WHERE installation_id = ? AND status = 'pending'
                 ORDER BY id ASC LIMIT 1 FOR UPDATE",
                [$installationId]
            );
            if (!$row) {
                return null;
            }
            $now = date('Y-m-d H:i:s');
            Database::update('installation_backup_requests', [
                'status' => 'delivered',
                'delivered_at' => $now,
                'updated_at' => $now,
            ], 'id = ? AND status = ?', [(int) $row['id'], 'pending']);
            return [
                'id' => (int) $row['id'],
                'reason' => (string) ($row['reason'] ?? ''),
                'requested_at' => (string) $row['requested_at'],
            ];
        });
    }

    /**
     * Simpan hasil backup yang dilaporkan client dan sinkronkan metadata instalasi.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function recordReport(int $installationId, array $input): array
    {
        $requestId = (int) ($input['request_id'] ?? 0);
        $status = strtolower(trim((string) ($input['status'] ?? '')));
        if ($requestId <= 0) {
            throw new InvalidArgumentException('request_id tidak valid.');
        }
        if (!in_array($status, ['completed', 'failed'], true)) {
            throw new InvalidArgumentException('Status laporan backup harus completed atau failed.');
        }

        $now = date('Y-m-d H:i:s');
        $file = self::sanitizeFile((string) ($input['file'] ?? ''));
        $sizeMb = self::nullableNumber($input['size_mb'] ?? null);
        $durationMs = self::nullableInt($input['duration_ms'] ?? null);
        $method = self::sanitizeToken((string) ($input['method'] ?? ''), 30);
        $count = self::nullableInt($input['backup_count'] ?? null);
        $autoEnabled = self::nullableBool($input['auto_enabled'] ?? null);
        $message = self::sanitizeError((string) ($input['message'] ?? ''));
        $backupAt = self::nullableDateTime($input['backup_at'] ?? null);

        return Database::transaction(static function () use (
            $installationId,
            $requestId,
            $status,
            $now,
            $file,
            $sizeMb,
            $durationMs,
            $method,
            $count,
            $autoEnabled,
            $message,
            $backupAt
        ): array {
            $request = Database::fetch(
                'SELECT * FROM installation_backup_requests WHERE id = ? AND installation_id = ? FOR UPDATE',
                [$requestId, $installationId]
            );
            if (!$request) {
                throw new InvalidArgumentException('Permintaan backup tidak ditemukan untuk instalasi ini.');
            }
            if (in_array((string) $request['status'], ['completed', 'failed'], true)) {
                return [
                    'request_id' => $requestId,
                    'status' => (string) $request['status'],
                    'duplicate' => true,
                ];
            }
            if (!in_array((string) $request['status'], ['pending', 'delivered'], true)) {
                throw new InvalidArgumentException('Permintaan backup sudah tidak aktif (status: ' . (string) $request['status'] . ').');
            }

            $completed = $status === 'completed';
            $fields = [
                'status' => $status,
                'backup_file' => $completed ? $file : null,
                'backup_size_mb' => $completed ? $sizeMb : null,
                'backup_duration_ms' => $completed ? $durationMs : null,
                'backup_method' => $completed ? $method : null,
                'backup_count' => $count,
                'error_message' => $completed ? null : ($message !== '' ? $message : 'Backup gagal tanpa pesan kesalahan.'),
                'started_at' => $now,
                'finished_at' => $now,
                'updated_at' => $now,
            ];
            if (empty($request['delivered_at'])) {
                $fields['delivered_at'] = $now;
            }
            Database::update('installation_backup_requests', $fields, 'id = ?', [$requestId]);

            $installationFields = [
                'backup_status' => $completed ? 'ok' : 'failed',
                'updated_at' => $now,
            ];
            if ($completed) {
                $installationFields['backup_last_at'] = $backupAt ?? $now;
                if ($sizeMb !== null) {
                    $installationFields['backup_last_size_mb'] = $sizeMb;
                }
                if ($count !== null) {
                    $installationFields['backup_count'] = $count;
                }
                if ($autoEnabled !== null) {
                    $installationFields['backup_auto_enabled'] = $autoEnabled ? 1 : 0;
                }
            }
            Database::update('installations', $installationFields, 'id = ? AND deleted_at IS NULL', [$installationId]);

            return [
                'request_id' => $requestId,
                'status' => $status,
                'duplicate' => false,
            ];
        });
    }

    public static function history(int $installationId, int $limit = 20): array
    {
        try {
            self::expireStale($installationId);
        } catch (Throwable $e) {
            error_log('Client backup expire failed: ' . $e->getMessage());
        }
        $limit = max(1, min(100, $limit));
        return Database::fetchAll(
            'SELECT r.*, a.name AS admin_name
             FROM installation_backup_requests r
             LEFT JOIN admins a ON a.id = r.requested_by
             WHERE r.installation_id = ?
             ORDER BY r.id DESC LIMIT ' . $limit,
            [$installationId]
        );
    }

    private static function sanitizeFile(string $file): ?string
    {
        $file = basename(trim($file));
        if ($file === '' || strlen($file) > 191) {
            return null;
        }
        return preg_match('/^[A-Za-z0-9._-]+$/', $file) === 1 ? $file : null;
    }

    private static function sanitizeToken(string $value, int $max): ?string
    {
        $value = preg_replace('/[^A-Za-z0-9._-]/', '', trim($value)) ?? '';
        return $value !== '' ? substr($value, 0, $max) : null;
    }

    private static function sanitizeError(string $message): string
    {
        $message = strip_tags($message);
        $message = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]+/', ' ', $message) ?? $message;
        $message = trim(preg_replace('/\s+/', ' ', $message) ?? $message);
        return mb_substr($message, 0, 1000);
    }

    private static function nullableDateTime(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);
        if ($ts === false || $ts <= 0 || $ts > time() + 86400) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
    }

    private static function nullableNumber(mixed $value): ?float
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        return round(max(0.0, min(9999999999.99, (float) $value)), 2);
    }

    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        return max(0, min(4294967295, (int) $value));
    }

    private static function nullableBool(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }
        $normalized = strtolower(trim((string) $value));
        if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }
        return null;
    }
}
