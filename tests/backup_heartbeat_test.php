<?php
/**
 * API integration test: signed heartbeat backup metadata.
 * Requires the Superadmin server to be running and migration 016 applied.
 * Run: php tests/backup_heartbeat_test.php http://127.0.0.1:8099
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Core\Crypto;
use App\Core\Database;
use App\Services\ClientBackupService;

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$suffix = strtoupper(bin2hex(random_bytes(4)));
$secret = 'test-backup-secret-' . strtolower($suffix);
$installationPublic = 'BKP-TEST-' . $suffix;
$customerId = 0;
$installationId = 0;
$passed = 0;
$failed = 0;
$assert = static function (string $label, bool $condition, string $extra = '') use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "  OK   {$label}\n";
    } else {
        $failed++;
        echo "  FAIL {$label}" . ($extra !== '' ? " ({$extra})" : '') . "\n";
    }
};

$request = static function (string $body, array $headers, string $path = '/api/v1/installation/heartbeat') use ($baseUrl): array {
    $headerLines = [];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headerLines),
            'content' => $body,
            'timeout' => 20,
            'ignore_errors' => true,
            'follow_location' => 0,
        ],
    ]);
    $responseBody = @file_get_contents($baseUrl . $path, false, $context);
    $responseHeaders = [];
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
            $responseHeaders = [];
            continue;
        }
        $pos = strpos($line, ':');
        if ($pos !== false) {
            $responseHeaders[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
        }
    }
    return ['status' => $status, 'body' => is_string($responseBody) ? $responseBody : '', 'headers' => $responseHeaders];
};
$signedHeaders = static function (string $body) use ($installationPublic, $secret): array {
    $timestamp = (string) time();
    $nonce = bin2hex(random_bytes(16));
    return [
        'X-Installation-Id' => $installationPublic,
        'X-Timestamp' => $timestamp,
        'X-Nonce' => $nonce,
        'X-Signature' => hash_hmac('sha256', $installationPublic . '|' . $timestamp . '|' . $nonce . '|' . hash('sha256', $body), $secret),
        'Accept' => 'application/json',
        'Content-Type' => 'application/json',
    ];
};
$verify = static function (array $response) use ($secret): bool {
    $signature = $response['headers']['x-signature-response'] ?? '';
    return $signature !== '' && hash_equals(hash_hmac('sha256', $response['body'], $secret), $signature);
};

try {
    $customerId = Database::insert('customers', [
        'customer_number' => 'BKP-TEST-' . $suffix,
        'name' => 'Backup Test Customer ' . $suffix,
        'type' => 'institution',
        'email' => 'backup-test-' . strtolower($suffix) . '@example.invalid',
        'status' => 'active',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
    $installationId = Database::insert('installations', [
        'installation_id' => $installationPublic,
        'customer_id' => $customerId,
        'name' => 'Backup Test Installation ' . $suffix,
        'hosting_type' => 'self_hosted',
        'domain' => 'backup-test-' . strtolower($suffix) . '.example.invalid',
        'status' => 'active',
        'monitoring_consent' => 1,
        'api_secret_encrypted' => Crypto::encrypt($secret),
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    $first = [
        'app_version' => '1.8.0',
        'php_version' => PHP_VERSION,
        'backup_status' => 'ok',
        'backup_last_at' => '2026-12-26 02:00:00',
        'backup_last_size_mb' => 4.81,
        'backup_count' => 7,
        'backup_auto_enabled' => true,
        'update_status' => 'idle',
        'domain' => 'backup-test-' . strtolower($suffix) . '.example.invalid',
        'monitoring_consent' => true,
    ];
    $body = json_encode($first, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $res = $request($body, $signedHeaders($body));
    $decoded = json_decode($res['body'], true);
    $assert('heartbeat with backup metadata returns 200', $res['status'] === 200, 'status=' . $res['status']);
    $assert('heartbeat response is signed', $verify($res));
    $assert('heartbeat response success', !empty($decoded['success']));
    $installation = Database::fetch('SELECT * FROM installations WHERE id = ?', [$installationId]);
    $assert('installation backup status stored', ($installation['backup_status'] ?? '') === 'ok');
    $assert('installation backup last_at stored', (string) ($installation['backup_last_at'] ?? '') === '2026-12-26 02:00:00');
    $assert('installation backup size stored', abs((float) ($installation['backup_last_size_mb'] ?? 0) - 4.81) < 0.001);
    $assert('installation backup count stored', (int) ($installation['backup_count'] ?? -1) === 7);
    $assert('installation backup auto enabled stored', (int) ($installation['backup_auto_enabled'] ?? -1) === 1);
    $heartbeat = Database::fetch('SELECT * FROM installation_heartbeats WHERE installation_id = ? ORDER BY id DESC LIMIT 1', [$installationId]);
    $assert('heartbeat history stores backup metadata', $heartbeat && ($heartbeat['backup_status'] ?? '') === 'ok' && (int) ($heartbeat['backup_count'] ?? -1) === 7 && (int) ($heartbeat['backup_auto_enabled'] ?? -1) === 1);

    // Heartbeat kedua hanya mengirim status gagal; metadata sukses sebelumnya tidak boleh terhapus.
    $second = ['backup_status' => 'failed', 'update_status' => 'idle'];
    $body2 = json_encode($second, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $res2 = $request($body2, $signedHeaders($body2));
    $assert('partial heartbeat returns 200', $res2['status'] === 200, 'status=' . $res2['status']);
    $assert('partial heartbeat response is signed', $verify($res2));
    $installation2 = Database::fetch('SELECT * FROM installations WHERE id = ?', [$installationId]);
    $assert('backup status updated to failed', ($installation2['backup_status'] ?? '') === 'failed');
    $assert('previous backup last_at preserved', (string) ($installation2['backup_last_at'] ?? '') === '2026-12-26 02:00:00');
    $assert('previous backup size preserved', abs((float) ($installation2['backup_last_size_mb'] ?? 0) - 4.81) < 0.001);
    $assert('previous backup count preserved', (int) ($installation2['backup_count'] ?? -1) === 7);
    $assert('previous backup auto flag preserved', (int) ($installation2['backup_auto_enabled'] ?? -1) === 1);

    // Alur dua arah: Superadmin meminta backup -> heartbeat client mengambil permintaan.
    $created = ClientBackupService::request($installationId, null, 'Integration test backup');
    $requestRow = $created['request'] ?? [];
    $backupRequestId = (int) ($requestRow['id'] ?? 0);
    $assert('superadmin backup request queued', !empty($created['queued']) && $backupRequestId > 0);
    $assert('queued request status pending', ($requestRow['status'] ?? '') === 'pending');

    $claimBody = json_encode(['app_version' => '1.8.0', 'update_status' => 'idle'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $claim = $request($claimBody, $signedHeaders($claimBody));
    $claimDecoded = json_decode($claim['body'], true);
    $assert('heartbeat with pending backup request returns 200', $claim['status'] === 200, 'status=' . $claim['status']);
    $assert('heartbeat claim response signed', $verify($claim));
    $claimed = $claimDecoded['data']['backup_request'] ?? null;
    $assert('heartbeat delivers pending backup request', is_array($claimed) && (int) ($claimed['id'] ?? 0) === $backupRequestId);
    $requestAfterClaim = ClientBackupService::find($backupRequestId);
    $assert('claimed request marked delivered', ($requestAfterClaim['status'] ?? '') === 'delivered' && !empty($requestAfterClaim['delivered_at']));

    $claimAgain = $request($claimBody, $signedHeaders($claimBody));
    $claimAgainDecoded = json_decode($claimAgain['body'], true);
    $assert('next heartbeat does not duplicate delivered request', $claimAgain['status'] === 200 && array_key_exists('backup_request', $claimAgainDecoded['data'] ?? []) && $claimAgainDecoded['data']['backup_request'] === null);

    $reportPayload = [
        'request_id' => $backupRequestId,
        'status' => 'completed',
        'file' => 'simad-db-20261226-101500-a1b2c3.sql',
        'size_mb' => 12.5,
        'duration_ms' => 1320,
        'method' => 'mysqldump',
        'backup_count' => 8,
        'auto_enabled' => true,
        'backup_at' => '2026-12-26 10:15:00',
        'message' => 'Backup selesai.',
    ];
    $reportBody = json_encode($reportPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $reported = $request($reportBody, $signedHeaders($reportBody), '/api/v1/installation/backup-report');
    $reportedDecoded = json_decode($reported['body'], true);
    $assert('backup report endpoint returns 200', $reported['status'] === 200, 'status=' . $reported['status'] . ' body=' . $reported['body']);
    $assert('backup report response signed', $verify($reported));
    $assert('backup report success', !empty($reportedDecoded['success']) && ($reportedDecoded['data']['status'] ?? '') === 'completed');
    $completedRequest = ClientBackupService::find($backupRequestId);
    $assert('backup request stored completed metadata', ($completedRequest['status'] ?? '') === 'completed'
        && ($completedRequest['backup_file'] ?? '') === 'simad-db-20261226-101500-a1b2c3.sql'
        && abs((float) ($completedRequest['backup_size_mb'] ?? 0) - 12.5) < 0.001
        && (int) ($completedRequest['backup_duration_ms'] ?? 0) === 1320
        && ($completedRequest['backup_method'] ?? '') === 'mysqldump');
    $installationAfterReport = Database::fetch('SELECT * FROM installations WHERE id = ?', [$installationId]);
    $assert('installation metadata updated from backup report', ($installationAfterReport['backup_status'] ?? '') === 'ok'
        && (string) ($installationAfterReport['backup_last_at'] ?? '') === '2026-12-26 10:15:00'
        && abs((float) ($installationAfterReport['backup_last_size_mb'] ?? 0) - 12.5) < 0.001
        && (int) ($installationAfterReport['backup_count'] ?? 0) === 8
        && (int) ($installationAfterReport['backup_auto_enabled'] ?? 0) === 1);
    $assert('backup report never stores raw database contents', !array_key_exists('sql', $completedRequest ?? []) && !array_key_exists('dump', $completedRequest ?? []));

    $duplicate = $request($reportBody, $signedHeaders($reportBody), '/api/v1/installation/backup-report');
    $duplicateDecoded = json_decode($duplicate['body'], true);
    $assert('duplicate backup report is idempotent', $duplicate['status'] === 200 && !empty($duplicateDecoded['data']['duplicate']), 'status=' . $duplicate['status']);

    // Permintaan kedua: gagal lapor setelah dibatalkan harus ditolak.
    $secondRequest = ClientBackupService::request($installationId, null, 'Cancelled test');
    $secondId = (int) ($secondRequest['request']['id'] ?? 0);
    $assert('second request queued after first completed', !empty($secondRequest['queued']) && $secondId > $backupRequestId);
    ClientBackupService::cancel($installationId, $secondId);
    $cancelledReport = [
        'request_id' => $secondId,
        'status' => 'failed',
        'message' => 'late report',
    ];
    $cancelledBody = json_encode($cancelledReport, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $late = $request($cancelledBody, $signedHeaders($cancelledBody), '/api/v1/installation/backup-report');
    $lateDecoded = json_decode($late['body'], true);
    $assert('report for cancelled request rejected 422', $late['status'] === 422 && ($lateDecoded['code'] ?? '') === 'invalid_backup_report', 'status=' . $late['status']);
    $assert('cancelled request remains cancelled', (ClientBackupService::find($secondId)['status'] ?? '') === 'cancelled');
    $installationAfterCancel = Database::fetch('SELECT backup_count, backup_status FROM installations WHERE id = ?', [$installationId]);
    $assert('cancelled report does not alter backup metadata', (int) ($installationAfterCancel['backup_count'] ?? 0) === 8 && ($installationAfterCancel['backup_status'] ?? '') === 'ok');
} catch (Throwable $e) {
    $assert('test runs without exception', false, $e->getMessage());
} finally {
    try {
        if ($installationId > 0) {
            Database::query('DELETE FROM installation_backup_requests WHERE installation_id = ?', [$installationId]);
            Database::query('DELETE FROM installation_heartbeats WHERE installation_id = ?', [$installationId]);
            Database::query('DELETE FROM installations WHERE id = ?', [$installationId]);
        }
        if ($installationPublic !== '') {
            Database::query('DELETE FROM api_nonces WHERE installation_id = ?', [$installationPublic]);
        }
        if ($customerId > 0) {
            Database::query('DELETE FROM customers WHERE id = ?', [$customerId]);
        }
    } catch (Throwable $e) {
        echo 'Cleanup warning: ' . $e->getMessage() . "\n";
    }
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
