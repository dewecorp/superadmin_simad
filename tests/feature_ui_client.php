<?php
/**
 * UI authorization test for catalog + package feature selection.
 * Requires the server to be running: php -S 127.0.0.1:8099 -t public public/index.php
 * Run: php tests/feature_ui_client.php http://127.0.0.1:8099
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Services\FeatureRegistryService;
use App\Services\PackageConfigService;

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$suffix = strtoupper(bin2hex(random_bytes(4)));
$username = 'uitest' . strtolower($suffix);
$password = 'TestPass!' . $suffix;
$cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sbm_ui_' . $suffix . '.cookie';
$featureCode = 'test.ui.' . strtolower($suffix);
$bulkFeatureCode = 'test.bulk.' . strtolower($suffix);

$adminId = Database::insert('admins', [
    'name' => 'UI Test Admin',
    'username' => $username,
    'email' => strtolower($username) . '@example.invalid',
    'password_hash' => Auth::hash($password),
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$roleId = (int) Database::value("SELECT id FROM roles WHERE slug = 'super-admin' LIMIT 1");
Database::insert('admin_role_assignments', ['admin_id' => $adminId, 'role_id' => $roleId]);
$featureId = Database::insert('features', [
    'code' => $featureCode,
    'name' => 'UI Test Feature',
    'description' => 'Feature used by UI test',
    'category' => 'Test',
    'module' => 'UI',
    'version' => '1.0.0',
    'status' => 'active',
    'source' => 'test',
    'first_seen_at' => date('Y-m-d H:i:s'),
    'last_seen_at' => date('Y-m-d H:i:s'),
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);

$bulkFeatureId = Database::insert('features', [
    'code' => $bulkFeatureCode,
    'name' => 'UI Bulk Test Feature',
    'description' => 'Feature used by bulk activation UI test',
    'category' => 'Test',
    'module' => 'UI',
    'version' => '1.0.0',
    'status' => 'unassigned',
    'source' => 'test',
    'first_seen_at' => date('Y-m-d H:i:s'),
    'last_seen_at' => date('Y-m-d H:i:s'),
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);

$productId = (int) Database::value("SELECT id FROM products WHERE slug = 'simad-cloud' LIMIT 1");
$customerId = Database::insert('customers', [
    'customer_number' => 'UI-TEST-' . $suffix,
    'name' => 'UI Test Customer ' . $suffix,
    'type' => 'institution',
    'email' => 'ui-test-' . strtolower($suffix) . '@example.invalid',
    'status' => 'active',
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
$internalPackageId = Database::insert('packages', [
    'product_id' => $productId,
    'name' => 'UI Internal ' . $suffix,
    'code' => 'ui-internal-' . strtolower($suffix),
    'distribution' => 'cloud',
    'promo_price' => 0,
    'regular_price' => 0,
    'duration_days' => 3650,
    'activation_fee' => 0,
    'is_internal' => 1,
    'is_trial' => 0,
    'status' => 'active',
    'sort_order' => 1001,
    'created_at' => date('Y-m-d H:i:s'),
    'updated_at' => date('Y-m-d H:i:s'),
]);

$startVersion = (int) Database::value('SELECT COALESCE(MAX(version), 0) FROM package_config_versions');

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

$request = static function (string $method, string $path, ?array $post = null) use ($baseUrl, $cookieFile): array {
    $ch = curl_init($baseUrl . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_TIMEOUT => 20,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post ?? []));
    }
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    return ['status' => $status, 'body' => is_string($body) ? $body : '', 'location' => $location];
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

    $catalog = $request('GET', '/feature-registry');
    $assert('catalog page 200', $catalog['status'] === 200, 'status=' . $catalog['status']);
    $catalogFiltered = $request('GET', '/feature-registry?q=' . urlencode($featureCode));
    $assert('catalog lists feature code', str_contains($catalogFiltered['body'], $featureCode), 'status=' . $catalogFiltered['status']);
    $assert('catalog shows unassigned/active labels', str_contains($catalog['body'], 'Dijual (aktif)'));
    $assert('catalog marks active sidebar menu', str_contains($catalog['body'], 'data-sidebar-active'));
    $assert('catalog has no create button', !str_contains($catalog['body'], 'modal-create-feature'));

    $ticketPage = $request('GET', '/support/tickets');
    $assert('ticket page 200', $ticketPage['status'] === 200, 'status=' . $ticketPage['status']);
    $assert('ticket page has no create button', !str_contains($ticketPage['body'], 'modal-create-ticket'));

    $versions = $request('GET', '/feature-registry/versions');
    $assert('config history page 200', $versions['status'] === 200, 'status=' . $versions['status']);

    $packages = $request('GET', '/packages');
    $assert('package page 200', $packages['status'] === 200, 'status=' . $packages['status']);
    $assert('package form exposes catalog checkboxes', str_contains($packages['body'], 'name="feature_codes[]"'));
    $assert('package form shows test feature code', str_contains($packages['body'], $featureCode));
    $assert('package form has select-all control', str_contains($packages['body'], 'data-feature-select-all'));
    $assert('package form shows selected feature counter', str_contains($packages['body'], 'data-feature-selected-count'));

    $pageToken = $tokenFrom($catalog['body']);
    echo "Subscriptions: internal package without billing\n";
    $internalSubscription = $request('POST', '/subscriptions', [
        '_token' => $pageToken,
        'customer_id' => $customerId,
        'package_id' => $internalPackageId,
        'starts_at' => date('Y-m-d'),
        'ends_at' => date('Y-m-d', strtotime('+3650 days')),
        'auto_renew' => '1',
        'notes' => 'UI test internal subscription',
    ]);
    $assert('internal subscription accepted', in_array($internalSubscription['status'], [302, 303], true), 'status=' . $internalSubscription['status']);
    $sub = Database::fetch('SELECT * FROM subscriptions WHERE customer_id = ? ORDER BY id DESC LIMIT 1', [$customerId]);
    $assert('internal subscription is active without payment', $sub && $sub['status'] === 'active');
    $assert('internal subscription has zero billing', $sub && (float) $sub['total_amount'] === 0.0);
    $invoiceCount = (int) Database::value('SELECT COUNT(*) FROM invoices WHERE subscription_id = ?', [$sub ? (int) $sub['id'] : 0]);
    $assert('internal subscription creates no invoice', $invoiceCount === 0);

    $toggle = $request('POST', '/feature-registry/' . $featureId . '/status', [
        '_token' => $pageToken,
        'status' => 'inactive',
    ]);
    $assert('owner can disable sellable feature', in_array($toggle['status'], [302, 303], true), 'status=' . $toggle['status']);
    $status = Database::value('SELECT status FROM features WHERE id = ?', [$featureId]);
    $assert('feature status persisted', $status === 'inactive');

    $sync = $request('POST', '/feature-registry/request-sync', ['_token' => $pageToken]);
    $assert('sync requested action works', in_array($sync['status'], [302, 303], true), 'status=' . $sync['status']);

    $bulk = $request('POST', '/feature-registry/activate-all', [
        '_token' => $pageToken,
        'q' => $bulkFeatureCode,
    ]);
    $assert('bulk activate accepted', in_array($bulk['status'], [302, 303], true), 'status=' . $bulk['status']);
    $bulkStatus = Database::value('SELECT status FROM features WHERE id = ?', [$bulkFeatureId]);
    $assert('bulk activate sets unassigned feature active', $bulkStatus === 'active', 'status=' . (string) $bulkStatus);
    $inactiveStatus = Database::value('SELECT status FROM features WHERE id = ?', [$featureId]);
    $assert('bulk activate leaves inactive feature untouched', $inactiveStatus === 'inactive', 'status=' . (string) $inactiveStatus);

    $forbidden = $request('GET', '/feature-registry/999999');
    $assert('unknown catalog route returns 404', $forbidden['status'] === 404, 'status=' . $forbidden['status']);
} finally {
    Database::delete('audit_logs', 'admin_id = ?', [$adminId]);
    Database::delete('feature_sync_logs', 'license_id IS NULL AND manifest_version = ?', ['none']);
    Database::delete('admin_role_assignments', 'admin_id = ?', [$adminId]);
    Database::delete('admins', 'id = ?', [$adminId]);
    Database::delete('features', 'id = ?', [$featureId]);
    Database::delete('features', 'id = ?', [$bulkFeatureId]);
    $subIds = Database::fetchAll('SELECT id FROM subscriptions WHERE customer_id = ?', [$customerId]);
    foreach ($subIds as $row) {
        Database::delete('subscription_histories', 'subscription_id = ?', [(int) $row['id']]);
    }
    Database::delete('subscriptions', 'customer_id = ?', [$customerId]);
    Database::delete('customers', 'id = ?', [$customerId]);
    Database::delete('packages', 'id = ?', [$internalPackageId]);
    Database::delete('package_config_versions', 'version > ?', [$startVersion]);
    PackageConfigService::publish('Pembersihan data uji UI', null);
    @unlink($cookieFile);
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
