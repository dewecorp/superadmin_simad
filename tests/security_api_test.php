<?php
/**
 * API integration test: signed security diagnostics report.
 * Requires the Superadmin server to be running and migration 015 applied.
 * Run: php tests/security_api_test.php http://127.0.0.1:8099
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Database;

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$suffix = strtoupper(bin2hex(random_bytes(4)));
$secret = 'test-security-secret-' . strtolower($suffix);
$installationPublic = 'SEC-TEST-' . $suffix;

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

$customerId = Database::insert('customers', [
    'customer_number' => 'SEC-TEST-' . $suffix,
    'name' => 'Security Test Customer ' . $suffix,
    'type' => 'institution',
    'email' => 'security-test-' . strtolower($suffix) . '@example.invalid',
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$installationId = Database::insert('installations', [
    'installation_id' => $installationPublic,
    'customer_id' => $customerId,
    'name' => 'Security Test Installation ' . $suffix,
    'hosting_type' => 'self_hosted',
    'domain' => 'security-test-' . strtolower($suffix) . '.example.invalid',
    'status' => 'active',
    'monitoring_consent' => 0,
    'api_secret_encrypted' => Crypto::encrypt($secret),
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$adminId = Database::insert('admins', [
    'name' => 'Security Test Admin',
    'username' => 'securitytest' . strtolower($suffix),
    'email' => 'securitytest-' . strtolower($suffix) . '@example.invalid',
    'password_hash' => Auth::hash('TestPass!' . $suffix),
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$roleId = (int) Database::value("SELECT id FROM roles WHERE slug = 'super-admin' LIMIT 1");
if ($roleId > 0) {
    Database::insert('admin_role_assignments', ['admin_id' => $adminId, 'role_id' => $roleId]);
}

$request = static function (string $method, string $path, string $body, array $headers) use ($baseUrl): array {
    $headerLines = [];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'content' => $method === 'GET' ? '' : $body,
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
    $fpCritical = hash('sha256', 'security-test-critical-' . $suffix);
    $fpMedium = hash('sha256', 'security-test-medium-' . $suffix);
    $basePayload = [
        'agent_version' => '1.0.0',
        'app_version' => '1.8.0',
        'php_version' => PHP_VERSION,
        'scan_started_at' => date('Y-m-d H:i:s', time() - 5),
        'scan_finished_at' => date('Y-m-d H:i:s'),
        'checked_categories' => ['backdoor', 'malware', 'config'],
        'meta' => ['scanned_files' => 100, 'log_lines' => 2],
        'findings' => [
            [
                'fingerprint' => $fpCritical,
                'category' => 'backdoor',
                'severity' => 'critical',
                'title' => 'File executable di uploads',
                'location' => 'uploads/test-shell.php',
                'evidence' => 'PHP di folder uploads',
                'ip_address' => '203.0.113.10',
            ],
            [
                'fingerprint' => $fpMedium,
                'category' => 'config',
                'severity' => 'medium',
                'title' => 'display_errors aktif',
                'location' => 'php.ini',
            ],
        ],
    ];

    $body = json_encode($basePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $rejected = $request('POST', '/api/v1/security/report', $body, $signedHeaders($body));
    $rejectedDecoded = json_decode($rejected['body'], true);
    $assert('report without consent returns 403', $rejected['status'] === 403, 'status=' . $rejected['status']);
    $assert('report without consent is signed', $verify($rejected));
    $assert('report without consent returns code', ($rejectedDecoded['code'] ?? '') === 'monitoring_consent_required');
    $assert('no scan stored without consent', (int) Database::value('SELECT COUNT(*) FROM security_scans WHERE installation_id = ?', [$installationId]) === 0);

    Database::update('installations', ['monitoring_consent' => 1, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$installationId]);
    $accepted = $request('POST', '/api/v1/security/report', $body, $signedHeaders($body));
    $acceptedDecoded = json_decode($accepted['body'], true);
    $assert('report with consent returns 200', $accepted['status'] === 200, 'status=' . $accepted['status']);
    $assert('report response is signed', $verify($accepted));
    $assert('report returns critical risk', ($acceptedDecoded['data']['risk_level'] ?? '') === 'critical');
    $assert('report returns expected score', (int) ($acceptedDecoded['data']['score'] ?? -1) === 50, 'score=' . (int) ($acceptedDecoded['data']['score'] ?? -1));
    $assert('report stores two findings', (int) Database::value('SELECT COUNT(*) FROM security_findings WHERE installation_id = ?', [$installationId]) === 2);
    $installation = Database::fetch('SELECT * FROM installations WHERE id = ?', [$installationId]);
    $assert('installation risk updated', ($installation['security_risk_level'] ?? '') === 'critical');
    $assert('installation exit score updated', (int) ($installation['security_score'] ?? -1) === 50);
    $assert('installation open count updated', (int) ($installation['security_open_findings'] ?? -1) === 2);
    $assert('critical finding notifies admin', (int) Database::value('SELECT COUNT(*) FROM notifications WHERE admin_id = ? AND type = ? AND link = ?', [$adminId, 'security_alert', '/monitoring/' . $installationId . '#keamanan']) === 1);

    // Laporan kedua: temuan critical sama muncul lagi, temuan config sudah hilang.
    $secondPayload = $basePayload;
    $secondPayload['findings'] = [$basePayload['findings'][0]];
    $body2 = json_encode($secondPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $second = $request('POST', '/api/v1/security/report', $body2, $signedHeaders($body2));
    $secondDecoded = json_decode($second['body'], true);
    $assert('second report returns 200', $second['status'] === 200, 'status=' . $second['status']);
    $assert('second report dedupes finding', (int) ($secondDecoded['data']['findings_new'] ?? -1) === 0);
    $assert('second report auto-resolves absent finding', (int) ($secondDecoded['data']['findings_resolved'] ?? -1) === 1);
    $assert('repeated finding occurrences increment', (int) Database::value('SELECT occurrences FROM security_findings WHERE installation_id = ? AND fingerprint = ?', [$installationId, $fpCritical]) === 2);
    $assert('absent finding marked resolved', (string) Database::value('SELECT status FROM security_findings WHERE installation_id = ? AND fingerprint = ?', [$installationId, $fpMedium]) === 'resolved');
    $assert('open count back to one', (int) Database::value("SELECT COUNT(*) FROM security_findings WHERE installation_id = ? AND status = 'open'", [$installationId]) === 1);
} catch (Throwable $e) {
    $assert('test runs without exception', false, $e->getMessage());
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
