<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use Throwable;

/**
 * Retensi data riwayat/log Superadmin.
 *
 * Tabel operasional (audit, sinkronisasi manifest, heartbeat, percobaan login)
 * hanya berguna dalam jendela singkat. Baris lebih lama dari batas retensi
 * dihapus permanen agar database tidak menumpuk.
 *
 * Rilis, lisensi, invoice, dan data pelanggan TIDAK ikut dihapus di sini.
 */
final class HistoryRetentionService
{
    /** Batas retensi default dalam jam. */
    public const DEFAULT_HOURS = 24;

    /** Jeda minimal antar-pembersihan oportunistik (menit). */
    public const MIN_INTERVAL_MINUTES = 60;

    private const STAMP_FILE = 'history_prune.json';

    /**
     * Tabel riwayat beserta kolom waktu acuannya.
     *
     * @return array<string,string>
     */
    public static function targets(): array
    {
        return [
            'audit_logs' => 'created_at',
            'feature_sync_logs' => 'received_at',
            'installation_heartbeats' => 'received_at',
            'login_attempts' => 'attempted_at',
        ];
    }

    public static function retentionHours(): int
    {
        $value = (int) setting('history_retention_hours', self::DEFAULT_HOURS);
        if ($value < 1) {
            $value = self::DEFAULT_HOURS;
        }
        // Batas atas wajar: satu tahun.
        return min($value, 24 * 365);
    }

    /**
     * Hapus baris riwayat yang lebih lama dari batas retensi.
     *
     * @return array{hours:int,cutoff:string,deleted:array<string,int>,total:int}
     */
    public static function prune(?int $hours = null): array
    {
        $hours = $hours ?? self::retentionHours();
        if ($hours < 1) {
            $hours = self::DEFAULT_HOURS;
        }
        $cutoff = date('Y-m-d H:i:s', time() - ($hours * 3600));
        $deleted = [];
        foreach (self::targets() as $table => $column) {
            if (!Database::value(
                'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            )) {
                $deleted[$table] = 0;
                continue;
            }
            $deleted[$table] = Database::delete(
                $table,
                '`' . str_replace('`', '', $column) . '` < ?',
                [$cutoff]
            );
        }
        return [
            'hours' => $hours,
            'cutoff' => $cutoff,
            'deleted' => $deleted,
            'total' => array_sum($deleted),
        ];
    }

    /**
     * Pembersihan oportunistik: jalan paling sering sekali per interval.
     * Dipanggil dari request web agar retensi tetap berjalan tanpa cron.
     */
    public static function pruneIfDue(?int $intervalMinutes = null): ?array
    {
        $intervalMinutes = max(1, $intervalMinutes ?? self::MIN_INTERVAL_MINUTES);
        $path = self::stampPath();
        $last = self::lastRunAt($path);
        if ($last !== null && (time() - $last) < ($intervalMinutes * 60)) {
            return null;
        }
        try {
            $result = self::prune();
        } catch (Throwable $e) {
            error_log('History retention prune failed: ' . $e->getMessage());
            return null;
        }
        self::writeStamp($path, $result);
        return $result;
    }

    public static function lastRun(): ?array
    {
        $path = self::stampPath();
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($data) ? $data : null;
    }

    private static function stampPath(): string
    {
        return SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . self::STAMP_FILE;
    }

    private static function lastRunAt(string $path): ?int
    {
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        $stamp = is_array($data) ? (int) ($data['ran_at_unix'] ?? 0) : 0;
        if ($stamp > 0) {
            return $stamp;
        }
        $mtime = @filemtime($path);
        return is_int($mtime) ? $mtime : null;
    }

    private static function writeStamp(string $path, array $result): void
    {
        $directory = dirname($path);
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }
        $payload = json_encode([
            'ran_at' => date(DATE_ATOM),
            'ran_at_unix' => time(),
            'hours' => (int) ($result['hours'] ?? self::DEFAULT_HOURS),
            'cutoff' => (string) ($result['cutoff'] ?? ''),
            'deleted' => $result['deleted'] ?? [],
            'total' => (int) ($result['total'] ?? 0),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (is_string($payload)) {
            @file_put_contents($path, $payload, LOCK_EX);
        }
    }
}
