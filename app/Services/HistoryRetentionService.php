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
 *
 * installation_heartbeats, simad_update_clients, dan update_deployments memakai retensi 2x24 jam.
 * Temuan keamanan berstatus resolved/false_positive dihapus setelah 3x24 jam.
 */
final class HistoryRetentionService
{
    /** Batas retensi default dalam jam. */
    public const DEFAULT_HOURS = 24;

    /** Retensi khusus tabel heartbeat metadata dan peristiwa update (2x24 jam). */
    public const LONG_RETENTION_HOURS = 48;

    /** Temuan keamanan yang sudah selesai/false positive disimpan 3x24 jam. */
    public const CLOSED_FINDING_RETENTION_HOURS = 72;

    /** Jeda minimal antar-pembersihan oportunistik (menit). */
    public const MIN_INTERVAL_MINUTES = 60;

    /** Tabel dengan retensi ganda (2x24 jam). */
    private const LONG_RETENTION_TABLES = [
        'installation_heartbeats',
        'simad_update_clients',
        'update_deployments',
    ];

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
            'simad_update_clients' => 'created_at',
            'update_deployments' => 'updated_at',
        ];
    }

    /** Durasi retensi khusus tabel (jam). */
    private static function hoursFor(string $table): int
    {
        if (in_array($table, self::LONG_RETENTION_TABLES, true)) {
            return self::LONG_RETENTION_HOURS;
        }

        return self::retentionHours();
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
            $tableCutoff = date('Y-m-d H:i:s', time() - (self::hoursFor($table) * 3600));
            $deleted[$table] = Database::delete(
                $table,
                '`' . str_replace('`', '', $column) . '` < ?',
                [$tableCutoff]
            );
        }

        if (Database::value(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['security_findings']
        )) {
            $findingCutoff = date('Y-m-d H:i:s', time() - (self::CLOSED_FINDING_RETENTION_HOURS * 3600));
            $deleted['security_findings'] = Database::delete(
                'security_findings',
                "status IN ('resolved', 'false_positive')
                 AND COALESCE(resolved_at, updated_at, last_seen_at) < ?",
                [$findingCutoff]
            );
        } else {
            $deleted['security_findings'] = 0;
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
