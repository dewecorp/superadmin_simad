<?php
/**
 * Segarkan status lisensi (active/renewal_due/grace/expired) dan kirim
 * notifikasi admin untuk lisensi yang masuk masa tenggang/kedaluwarsa.
 *
 * Aman dijalankan berkala (mis. tiap jam). Notifikasi di-dedupe 24 jam.
 *
 * Contoh cron:
 *   0 * * * * /usr/bin/php /path/superadmin/scripts/sync_license_statuses.php >> /path/superadmin/storage/logs/license-sync.log 2>&1
 */

declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\Database;
use App\Services\LicenseService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

try {
    LicenseService::syncStatuses();
    $rows = Database::fetchAll(
        "SELECT l.*, i.id AS installation_row_id, i.name AS installation_name, i.domain AS installation_domain
         FROM licenses l
         LEFT JOIN installations i ON i.id = l.installation_id AND i.deleted_at IS NULL
         WHERE l.deleted_at IS NULL AND l.status IN ('grace','expired')
         ORDER BY l.ends_at ASC"
    );
    $notified = 0;
    foreach ($rows as $row) {
        $installation = [
            'id' => (int) ($row['installation_row_id'] ?? 0),
            'name' => (string) ($row['installation_name'] ?? $row['domain'] ?? ''),
            'domain' => (string) ($row['installation_domain'] ?? $row['domain'] ?? ''),
        ];
        if ($installation['id'] > 0) {
            LicenseService::notifyRenewal($row, $installation);
            $notified++;
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Sinkronisasi status lisensi gagal: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo json_encode([
    'ok' => true,
    'grace_or_expired' => count($rows),
    'processed' => $notified,
    'time' => date(DATE_ATOM),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit(0);
