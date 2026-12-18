<?php
/**
 * Sinkronisasi otomatis rilis SIMAD dari sumber resmi ke Superadmin.
 *
 * Memeriksa commit resmi terbaru, mengunduh arsip, memvalidasi SHA-256 dan
 * menandatangani Ed25519, menerbitkan rilis, lalu membuka deployment untuk
 * seluruh instalasi aktif. Aman dijalankan berulang oleh cron.
 *
 * Contoh cron tiap 5 menit:
 *   *\/5 * * * * /usr/bin/php /path/superadmin/scripts/sync_release.php >> /path/superadmin/storage/logs/release-sync.log 2>&1
 */

declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Services\ClientReleaseService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

try {
    $result = ClientReleaseService::syncLatest();
} catch (Throwable $e) {
    fwrite(STDERR, 'Sinkronisasi rilis gagal: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit(!empty($result['ok']) ? 0 : 1);
