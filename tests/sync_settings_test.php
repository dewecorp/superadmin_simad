<?php
/**
 * UI/API authorization test for SIMAD hosting sync settings.
 * Requires the server to be running: php -S 127.0.0.1:8099 -t public public/index.php
 * Run: php tests/sync_settings_test.php http://127.0.0.1:8099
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
$username = 'synctest' . strtolower($suffix);
$password = 'TestPass!' . $suffix;
$cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sbm_sync_' . $suffix . '.cookie';
$installationPublic = 'SYNC-TEST-' . $suffix;

$original = [];
foreach (['sync_auto_request', 'sync_request_interval_hours', 'sync_offline_tolerance_days'] as $key) {
    $original[$key] = (string) Database::value('SELECT setting_value FROM system_settings WHERE setting_key = ?', [$key]);
}

$adminId = Database::insert('admins', [
    'name' => 'Sync Test Admin',
    'username' => $username,
    'email' => strtolower($username) . '@example.invalid',
    'password_hash' => Auth::hash($password),
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$roleId = (int) Database::value("SELECT id FROM roles WHERE slug = 'super-admin' LIMIT 1");
Database::insert('admin_role_assignments', ['admin_id' => $adminId, 'role_id' => $roleId]);

$productId = (int) Database::value("SELECT id FROM products WHERE slug = 'simad-cloud' LIMIT 1");
$customerId = Database::insert('customers', [
    'customer_number' => 'SYNC-TEST-' . $suffix,
    'name' => 'Sync Test Customer ' . $suffix,
    'type' => 'institution',
    'email' => 'sync-test-' . strtolower($suffix) . '@example.invalid',
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$packageId = Database::insert('packages', [
    'product_id' => $productId,
    'name' => 'Sync Test Package ' . $suffix,
    'code' => 'sync-test-' . strtolower($suffix),
    'distribution' => 'cloud',
    'promo_price' => 0,
    'regular_price' => 100000,
    'duration_days' => 365,
    'activation_fee' => 0,
    'status' => 'active',
    'sort_order' => 1002,
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$installationId = Database::insert('installations', [
    'installation_id' => $installationPublic,
    'customer_id' => $customerId,
    'name' => 'Sync Test Hosting ' . $suffix,
    'hosting_type' => 'self_hosted',
    'domain' => 'sync-test-' . strtolower($suffix) . '.example.invalid',
    'status' => 'active',
    'api_secret_encrypted' => Crypto::encrypt('sync-test-secret-' . $suffix),
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$licenseId = Database::insert('licenses', [
    'license_number' => 'SYNC-TEST-LIC-' . $suffix,
    'customer_id' => $customerId,
    'installation_id' => $installationId,
    'package_id' => $packageId,
    'type' => 'cloud',
    'domain' => 'sync-test-' . strtolower($suffix) . '.example.invalid',
    'starts_at' => date('Y-m-d'),
    'ends_at' => date('Y-m-d', time() + 30 * 86400),
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);

$passed = 0;
$failed = 0;
$viewerId = 0;
$viewerJar = '';
$assert = static function (string $label, bool $condition, string $extra = '') use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "  OK   {$label}\n";
    } else {
        $failed++;
        echo "  FAIL {$label}" . ($extra !== '' ? " ({$extra})" : '') . "\n";
    }
};

$request = static function (string $method, string $path, ?array $post = null, ?string $jar = null) use ($baseUrl, $cookieFile): array {
    $jar = $jar ?? $cookieFile;
    $ch = curl_init($baseUrl . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_TIMEOUT => 20,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post ?? []));
    }
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => is_string($body) ? $body : ''];
};

$tokenFrom = static function (string $html): string {
    return preg_match('/name="_token" value="([^"]+)"/', $html, $m) ? $m[1] : '';
};

try {
    $loginPage = $request('GET', '/login');
    $token = $tokenFrom($loginPage['body']);
    $assert('login page reachable', $loginPage['status'] === 200 && $token !== '');
    $login = $request('POST', '/login', [
        'identifier' => $username,
        'password' => $password,
        '_token' => $token,
    ]);
    $assert('temporary admin can log in', in_array($login['status'], [302, 303], true), 'status=' . $login['status']);

    echo "Sync settings: page\n";
    $page = $request('GET', '/settings/sync');
    $assert('sync settings page 200', $page['status'] === 200, 'status=' . $page['status']);
    $assert('page lists hosting installation', str_contains($page['body'], $installationPublic));
    $assert('page shows configuration endpoint', str_contains($page['body'], '/api/v1/package/config'));
    $assert('page shows manifest endpoint', str_contains($page['body'], '/api/v1/features/sync'));
    $settingsPage = $request('GET', '/settings');
    $assert('settings link to sync available', $settingsPage['status'] === 200 && str_contains($settingsPage['body'], '/settings/sync'));

    echo "Sync settings: save policy\n";
    $pageToken = $tokenFrom($page['body']);
    $save = $request('POST', '/settings/sync', [
        '_token' => $pageToken,
        'sync_request_interval_hours' => '48',
        'sync_offline_tolerance_days' => '21',
    ]);
    $assert('save redirects', in_array($save['status'], [302, 303], true), 'status=' . $save['status']);
    $assert('auto request disabled when unchecked', Database::value('SELECT setting_value FROM system_settings WHERE setting_key = ?', ['sync_auto_request']) === '0');
    $assert('interval persisted', (int) Database::value('SELECT setting_value FROM system_settings WHERE setting_key = ?', ['sync_request_interval_hours']) === 48);
    $assert('offline tolerance persisted', (int) Database::value('SELECT setting_value FROM system_settings WHERE setting_key = ?', ['sync_offline_tolerance_days']) === 21);

    echo "Sync settings: validation clamps\n";
    $page = $request('GET', '/settings/sync');
    $pageToken = $tokenFrom($page['body']);
    $request('POST', '/settings/sync', [
        '_token' => $pageToken,
        'sync_auto_request' => '1',
        'sync_request_interval_hours' => '0',
        'sync_offline_tolerance_days' => '9999',
    ]);
    $assert('interval clamped to minimum 1', (int) Database::value('SELECT setting_value FROM system_settings WHERE setting_key = ?', ['sync_request_interval_hours']) === 1);
    $assert('offline tolerance clamped to maximum 365', (int) Database::value('SELECT setting_value FROM system_settings WHERE setting_key = ?', ['sync_offline_tolerance_days']) === 365);
    $assert('auto request enabled when checked', Database::value('SELECT setting_value FROM system_settings WHERE setting_key = ?', ['sync_auto_request']) === '1');

    echo "Sync settings: manual request per hosting\n";
    $page = $request('GET', '/settings/sync');
    $pageToken = $tokenFrom($page['body']);
    $requestSync = $request('POST', '/settings/sync/request/' . $installationId, ['_token' => $pageToken]);
    $assert('request action redirects', in_array($requestSync['status'], [302, 303], true), 'status=' . $requestSync['status']);
    $requestedAt = Database::value('SELECT feature_sync_requested_at FROM installations WHERE id = ?', [$installationId]);
    $assert('installation marked for manifest sync', !empty($requestedAt));

    $beforeReplay = (string) $requestedAt;
    $request('POST', '/settings/sync/request/' . $installationId, ['_token' => $pageToken]);
    $afterReplay = (string) Database::value('SELECT feature_sync_requested_at FROM installations WHERE id = ?', [$installationId]);
    $assert('repeat request respects minimum interval', $beforeReplay === $afterReplay);

    Database::update('installations', ['feature_sync_requested_at' => null, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$installationId]);
    $requestAll = $request('POST', '/settings/sync/request', ['_token' => $pageToken]);
    $assert('request-all action redirects', in_array($requestAll['status'], [302, 303], true), 'status=' . $requestAll['status']);
    $assert('request-all marks hosting installation', !empty(Database::value('SELECT feature_sync_requested_at FROM installations WHERE id = ?', [$installationId])));

    echo "Sync settings: authorization\n";
    $viewerJar = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sbm_sync_viewer_' . $suffix . '.cookie';
    $viewerName = 'syncview' . strtolower($suffix);
    $viewerId = Database::insert('admins', [
        'name' => 'Sync Viewer',
        'username' => $viewerName,
        'email' => $viewerName . '@example.invalid',
        'password_hash' => Auth::hash($password),
        'status' => 'active',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
    $viewerRole = (int) Database::value("SELECT id FROM roles WHERE slug = 'developer' LIMIT 1");
    Database::insert('admin_role_assignments', ['admin_id' => $viewerId, 'role_id' => $viewerRole]);
    $viewerLoginPage = $request('GET', '/login', null, $viewerJar);
    $viewerToken = $tokenFrom($viewerLoginPage['body']);
    $request('POST', '/login', [
        'identifier' => $viewerName,
        'password' => $password,
        '_token' => $viewerToken,
    ], $viewerJar);
    $viewerDashboard = $request('GET', '/', null, $viewerJar);
    $viewerPageToken = $tokenFrom($viewerDashboard['body']);
    $assert('viewer without settings permission cannot open sync settings', $request('GET', '/settings/sync', null, $viewerJar)['status'] === 403);
    $assert('viewer cannot update sync policy', $request('POST', '/settings/sync', [
        '_token' => $viewerPageToken,
        'sync_request_interval_hours' => '12',
    ], $viewerJar)['status'] === 403);
    $assert('viewer cannot request manifest sync', $request('POST', '/settings/sync/request/' . $installationId, [
        '_token' => $viewerPageToken,
    ], $viewerJar)['status'] === 403);
    Database::delete('admin_role_assignments', 'admin_id = ?', [$viewerId]);
    Database::delete('admins', 'id = ?', [$viewerId]);
    @unlink($viewerJar);
} finally {
    Database::delete('audit_logs', 'admin_id = ?', [$adminId]);
    if ($viewerId > 0) {
        Database::delete('audit_logs', 'admin_id = ?', [$viewerId]);
        Database::delete('admin_role_assignments', 'admin_id = ?', [$viewerId]);
        Database::delete('admins', 'id = ?', [$viewerId]);
    }
    Database::delete('licenses', 'id = ?', [$licenseId]);
    Database::delete('installations', 'id = ?', [$installationId]);
    Database::delete('customers', 'id = ?', [$customerId]);
    Database::delete('packages', 'id = ?', [$packageId]);
    Database::delete('admin_role_assignments', 'admin_id = ?', [$adminId]);
    Database::delete('admins', 'id = ?', [$adminId]);
    foreach ($original as $key => $value) {
        Database::update('system_settings', ['setting_value' => $value, 'updated_by' => null], 'setting_key = ?', [$key]);
    }
    @unlink($cookieFile);
    if ($viewerJar !== '') {
        @unlink($viewerJar);
    }
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
