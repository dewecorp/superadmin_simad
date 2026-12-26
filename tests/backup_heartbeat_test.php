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

    // Backup hanya lokal di client; heartbeat tidak mengantrekan permintaan backup.
    $noQueueBody = json_encode(['app_version' => '1.8.0', 'update_status' => 'idle'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $noQueue = $request($noQueueBody, $signedHeaders($noQueueBody));
    $noQueueDecoded = json_decode($noQueue['body'], true);
    $assert('heartbeat no longer returns backup_request', $noQueue['status'] === 200 && !array_key_exists('backup_request', $noQueueDecoded['data'] ?? []));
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
