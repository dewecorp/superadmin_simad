<?php
/**
 * API integration test for feature manifest sync + signed entitlement config.
 * Requires the Superadmin server to be running (see tests/run_feature_api_test.ps1).
 * Run: php tests/feature_api_client.php http://127.0.0.1:8099
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Core\Crypto;
use App\Core\Database;
use App\Services\PackageConfigService;

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$suffix = strtoupper(bin2hex(random_bytes(4)));
$secret = 'test-api-secret-' . strtolower($suffix);
$installationPublic = 'API-TEST-' . $suffix;
$featureCode = 'test.api.' . strtolower($suffix);
$packageCode = 'api-test-package-' . strtolower($suffix);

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
    'customer_number' => 'API-TEST-' . $suffix,
    'name' => 'API Test Customer ' . $suffix,
    'type' => 'institution',
    'email' => 'api-test-' . strtolower($suffix) . '@example.invalid',
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$installationId = Database::insert('installations', [
    'installation_id' => $installationPublic,
    'customer_id' => $customerId,
    'name' => 'API Test Installation ' . $suffix,
    'hosting_type' => 'self_hosted',
    'domain' => 'api-test-' . strtolower($suffix) . '.example.invalid',
    'status' => 'active',
    'api_secret_encrypted' => Crypto::encrypt($secret),
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$productId = (int) Database::value("SELECT id FROM products WHERE slug = 'simad-cloud' LIMIT 1");
$packageId = Database::insert('packages', [
    'product_id' => $productId,
    'name' => 'API Test Package ' . $suffix,
    'code' => $packageCode,
    'distribution' => 'cloud',
    'promo_price' => 0,
    'regular_price' => 0,
    'duration_days' => 30,
    'activation_fee' => 0,
    'status' => 'active',
    'sort_order' => 999,
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$licenseId = Database::insert('licenses', [
    'license_number' => 'API-TEST-LIC-' . $suffix,
    'customer_id' => $customerId,
    'installation_id' => $installationId,
    'package_id' => $packageId,
    'type' => 'cloud',
    'domain' => 'api-test-' . strtolower($suffix) . '.example.invalid',
    'starts_at' => date('Y-m-d'),
    'ends_at' => date('Y-m-d', time() + 30 * 86400),
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$startVersion = (int) Database::value('SELECT COALESCE(MAX(version), 0) FROM package_config_versions');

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

$signedHeaders = static function (string $body, ?string $nonce = null) use ($installationPublic, $secret): array {
    $timestamp = (string) time();
    $nonce = $nonce ?? bin2hex(random_bytes(16));
    $signature = hash_hmac('sha256', $installationPublic . '|' . $timestamp . '|' . $nonce . '|' . hash('sha256', $body), $secret);
    return [
        'X-Installation-Id' => $installationPublic,
        'X-Timestamp' => $timestamp,
        'X-Nonce' => $nonce,
        'X-Signature' => $signature,
        'Accept' => 'application/json',
    ];
};

$verify = static function (array $response) use ($secret): bool {
    $signature = $response['headers']['x-signature-response'] ?? '';
    return $signature !== '' && hash_equals(hash_hmac('sha256', $response['body'], $secret), $signature);
};

try {
    echo "API: manifest sync\n";
    $manifest = json_encode([
        'manifest_version' => 'api-test-' . strtolower($suffix),
        'features' => [[
            'code' => $featureCode,
            'name' => 'API Test Feature',
            'description' => 'Created through signed API',
            'category' => 'Test',
            'module' => 'API',
            'version' => '1.0.0',
        ]],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $headers = $signedHeaders($manifest);
    $headers['Content-Type'] = 'application/json';
    $response = $request('POST', '/api/v1/features/sync', $manifest, $headers);
    $assert('sync endpoint returns 200', $response['status'] === 200, 'status=' . $response['status'] . ' body=' . substr($response['body'], 0, 160));
    $assert('sync response is signed', $verify($response));
    $decoded = json_decode($response['body'], true);
    $assert('sync created one feature', (int) ($decoded['data']['created'] ?? -1) === 1);
    $feature = Database::fetch('SELECT * FROM features WHERE code = ?', [$featureCode]);
    $assert('feature stored as unassigned', $feature && $feature['status'] === 'unassigned');

    echo "API: replay protection\n";
    $replayNonce = 'replay' . bin2hex(random_bytes(8));
    $first = $request('POST', '/api/v1/features/sync', $manifest, array_merge($signedHeaders($manifest, $replayNonce), ['Content-Type' => 'application/json']));
    $second = $request('POST', '/api/v1/features/sync', $manifest, array_merge($signedHeaders($manifest, $replayNonce), ['Content-Type' => 'application/json']));
    $assert('first nonce accepted', $first['status'] === 200, 'status=' . $first['status']);
    $assert('replayed nonce rejected', $second['status'] === 409, 'status=' . $second['status']);

    echo "API: owner publishes package with feature\n";
    if ($feature) {
        Database::update('features', ['status' => 'active', 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $feature['id']]);
        Database::insert('package_features', [
            'package_id' => $packageId,
            'feature_id' => (int) $feature['id'],
            'feature' => 'API Test Feature',
            'sort_order' => 0,
        ]);
        PackageConfigService::publish('API test publish', null);
    }

    echo "API: signed entitlement config\n";
    $configResponse = $request('GET', '/api/v1/package/config', '', $signedHeaders(''));
    $assert('config endpoint returns 200', $configResponse['status'] === 200, 'status=' . $configResponse['status'] . ' body=' . substr($configResponse['body'], 0, 160));
    $assert('config response is signed', $verify($configResponse));
    $config = json_decode($configResponse['body'], true);
    $assert('config carries version', (int) ($config['data']['config_version'] ?? 0) >= 1);
    $assert('config includes package feature code', in_array($featureCode, $config['data']['features'] ?? [], true));
    $assert('config policy forbids auto-enable', ($config['data']['policy']['auto_enable_new_features'] ?? null) === false);

    echo "API: entitlement requires verified/active license\n";
    Database::update('licenses', ['status' => 'pending', 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$licenseId]);
    $inactiveResponse = $request('GET', '/api/v1/package/config', '', $signedHeaders(''));
    $inactive = json_decode($inactiveResponse['body'], true);
    $assert('inactive license receives no entitlements', ($inactive['data']['features'] ?? ['x']) === []);
    Database::update('licenses', ['status' => 'active', 'ends_at' => date('Y-m-d', time() - 86400), 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$licenseId]);
    $expiredResponse = $request('GET', '/api/v1/package/config', '', $signedHeaders(''));
    $expired = json_decode($expiredResponse['body'], true);
    $assert('expired license receives no entitlements', ($expired['data']['features'] ?? ['x']) === []);
    Database::update('licenses', ['status' => 'active', 'ends_at' => date('Y-m-d', time() + 30 * 86400), 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$licenseId]);

    echo "API: unsigned request rejected\n";
    $unsigned = $request('GET', '/api/v1/package/config', '', ['Accept' => 'application/json']);
    $assert('missing signature rejected', $unsigned['status'] === 401, 'status=' . $unsigned['status']);
} finally {
    Database::delete('feature_sync_logs', 'installation_id = ?', [$installationId]);
    Database::delete('api_nonces', 'installation_id = ?', [$installationPublic]);
    Database::delete('licenses', 'id = ?', [$licenseId]);
    Database::delete('installations', 'id = ?', [$installationId]);
    Database::delete('customers', 'id = ?', [$customerId]);
    Database::delete('package_features', 'package_id = ?', [$packageId]);
    Database::delete('packages', 'id = ?', [$packageId]);
    Database::delete('features', 'code = ?', [$featureCode]);
    Database::delete('package_config_versions', 'version > ?', [$startVersion]);
    PackageConfigService::publish('Pembersihan data uji API', null);
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
