<?php
/**
 * Hapus data riwayat/log Superadmin yang melewati batas retensi.
 *
 * Default: 24 jam. Ubah lewat setting `history_retention_hours` bila perlu.
 * Tabel: audit_logs, feature_sync_logs, installation_heartbeats, login_attempts, simad_update_clients, update_deployments.
 * installation_heartbeats, simad_update_clients, dan update_deployments memakai 48 jam (2x24).
 * Temuan keamanan resolved/false_positive dihapus setelah 72 jam (3x24).
 *
 * Contoh cron harian (03:10):
 *   10 3 * * * /usr/bin/php /path/superadmin/scripts/prune_history.php >> /path/superadmin/storage/logs/history-prune.log 2>&1
 */

declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Services\HistoryRetentionService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$hours = null;
foreach (array_slice($argv ?? [], 1) as $arg) {
    if (preg_match('/^--hours=(\d+)$/', (string) $arg, $m)) {
        $hours = max(1, (int) $m[1]);
    }
}

try {
    $result = HistoryRetentionService::prune($hours);
} catch (Throwable $e) {
    fwrite(STDERR, 'Pembersihan riwayat gagal: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit(0);
