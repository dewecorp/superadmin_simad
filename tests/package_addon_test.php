<?php
/**
 * Regression test paket add-on/custom feature:
 * - add-on tidak bisa menjadi paket lisensi utama;
 * - add-on hanya menambah fitur pada lisensi yang memasangnya;
 * - config lisensi dan token perpetual memuat fitur add-on;
 * - add-on bisa dilepas kembali.
 *
 * Run: php tests/package_addon_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Core\Database;
use App\Services\LicenseService;
use App\Services\PackageConfigService;

$passed = 0;
$failed = 0;
$assert = static function (string $label, bool $condition) use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "  OK   {$label}\n";
    } else {
        $failed++;
        echo "  FAIL {$label}\n";
    }
};

$suffix = strtoupper(bin2hex(random_bytes(4)));
$code = strtolower($suffix);
$ids = [
    'customer' => 0, 'installation' => 0, 'base_package' => 0, 'addon_package' => 0,
    'license' => 0, 'feature_base' => 0, 'feature_addon' => 0, 'config_version' => 0, 'addon' => 0,
];

try {
    $now = date('Y-m-d H:i:s');
    $ids['customer'] = Database::insert('customers', [
        'customer_number' => 'TEST-ADDON-' . $suffix,
        'name' => 'Test Add-on ' . $suffix,
        'type' => 'institution',
        'status' => 'active',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $ids['installation'] = Database::insert('installations', [
        'installation_id' => 'TEST-ADDON-INST-' . $suffix,
        'customer_id' => $ids['customer'],
        'name' => 'Test Add-on Installation ' . $suffix,
        'hosting_type' => 'cloud',
        'domain' => 'addon-' . $code . '.example.invalid',
        'app_version' => '1.0.0',
        'php_version' => '8.2.0',
        'status' => 'active',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $productId = (int) Database::value("SELECT id FROM products WHERE slug = 'simad-cloud' LIMIT 1");
    $makePackage = static function (string $name, string $packageCode, bool $addon) use ($productId, $now): int {
        return Database::insert('packages', [
            'product_id' => $productId,
            'name' => $name,
            'code' => $packageCode,
            'sale_model' => $addon ? 'subscription' : 'perpetual',
            'distribution' => 'cloud',
            'promo_price' => 0,
            'regular_price' => 0,
            'perpetual_price' => 0,
            'update_upgrade_price' => 0,
            'duration_days' => 30,
            'activation_fee' => 0,
            'is_addon' => $addon ? 1 : 0,
            'status' => 'active',
            'sort_order' => 999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    };
    $ids['base_package'] = $makePackage('Test Add-on Base ' . $suffix, 'addon-base-' . $code, false);
    $ids['addon_package'] = $makePackage('Test Custom Feature ' . $suffix, 'addon-custom-' . $code, true);
    $makeFeature = static function (string $featureCode, string $name) use ($now): int {
        return Database::insert('features', [
            'code' => $featureCode,
            'name' => $name,
            'category' => 'test',
            'module' => 'test',
            'status' => 'active',
            'source' => 'test',
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    };
    $ids['feature_base'] = $makeFeature('test.base.' . $code, 'Fitur Dasar ' . $suffix);
    $ids['feature_addon'] = $makeFeature('test.addon.' . $code, 'Fitur Custom ' . $suffix);
    Database::insert('package_features', [
        'package_id' => $ids['base_package'],
        'feature_id' => $ids['feature_base'],
        'feature' => 'Fitur Dasar ' . $suffix,
        'sort_order' => 0,
    ]);
    Database::insert('package_features', [
        'package_id' => $ids['addon_package'],
        'feature_id' => $ids['feature_addon'],
        'feature' => 'Fitur Custom ' . $suffix,
        'sort_order' => 0,
    ]);
    $ids['license'] = Database::insert('licenses', [
        'license_number' => 'TEST-ADDON-LIC-' . $suffix,
        'customer_id' => $ids['customer'],
        'installation_id' => $ids['installation'],
        'package_id' => $ids['base_package'],
        'type' => 'cloud',
        'license_type' => 'perpetual',
        'update_entitlement' => 'included',
        'domain' => 'addon-' . $code . '.example.invalid',
        'starts_at' => date('Y-m-d', strtotime('-1 day')),
        'ends_at' => LicenseService::PERPETUAL_END,
        'offline_grace_days' => 0,
        'status' => 'active',
        'activated_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    echo "Scenario 1: add-on package cannot be the main license package\n";
    $blocked = false;
    try {
        LicenseService::create([
            'customer_id' => $ids['customer'],
            'package_id' => $ids['addon_package'],
            'domain' => 'addon-direct-' . $code . '.example.invalid',
            'starts_at' => date('Y-m-d'),
            'ends_at' => date('Y-m-d', strtotime('+30 days')),
        ], null);
    } catch (\RuntimeException $e) {
        $blocked = str_contains($e->getMessage(), 'add-on');
    }
    $assert('creating license from add-on is rejected', $blocked);

    echo "Scenario 2: attaching add-on only affects that license\n";
    $license = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license']]);
    $before = LicenseService::licenseFeatureCodes($license);
    $assert('base feature present before add-on', in_array('test.base.' . $code, $before, true));
    $assert('add-on feature absent before attach', !in_array('test.addon.' . $code, $before, true));
    $addon = LicenseService::attachAddon((int) $ids['license'], (int) $ids['addon_package'], null, 'Test custom feature');
    $ids['addon'] = (int) $addon['id'];
    $after = LicenseService::licenseFeatureCodes($license);
    $assert('base feature still present', in_array('test.base.' . $code, $after, true));
    $assert('add-on feature present after attach', in_array('test.addon.' . $code, $after, true));
    $duplicateBlocked = false;
    try {
        LicenseService::attachAddon((int) $ids['license'], (int) $ids['addon_package'], null, null);
    } catch (\RuntimeException $e) {
        $duplicateBlocked = str_contains($e->getMessage(), 'sudah terpasang');
    }
    $assert('duplicate attach rejected', $duplicateBlocked);

    echo "Scenario 3: signed config and perpetual token include add-on feature\n";
    $published = PackageConfigService::publish('Test add-on ' . $suffix, null);
    $ids['config_version'] = (int) $published['id'];
    $config = PackageConfigService::forLicense($license);
    $assert('license config includes add-on package', count($config['addons']) === 1 && (int) $config['addons'][0]['id'] === $ids['addon_package']);
    $assert('license config features include add-on', in_array('test.addon.' . $code, $config['features'], true));
    $issued = LicenseService::issuePerpetualToken((int) $ids['license']);
    $assert('perpetual token includes add-on feature', in_array('test.addon.' . $code, $issued['payload']['features'], true));
    $assert('perpetual token includes base feature', in_array('test.base.' . $code, $issued['payload']['features'], true));

    echo "Scenario 4: detaching add-on revokes only the extra feature\n";
    LicenseService::detachAddon((int) $ids['license'], (int) $ids['addon'], null);
    $license = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license']]);
    $detached = LicenseService::licenseFeatureCodes($license);
    $assert('add-on feature removed after detach', !in_array('test.addon.' . $code, $detached, true));
    $assert('base feature remains after detach', in_array('test.base.' . $code, $detached, true));
    $token = Database::fetch('SELECT perpetual_token FROM licenses WHERE id = ?', [$ids['license']]);
    $assert('token refreshed after detach', !empty($token['perpetual_token']));
    $assert('license no longer lists active add-on', count(LicenseService::addonPackages((int) $ids['license'])) === 0);
} finally {
    if ($ids['license'] > 0) {
        Database::delete('license_tokens', 'license_id = ?', [$ids['license']]);
        Database::delete('license_addons', 'license_id = ?', [$ids['license']]);
        Database::delete('licenses', 'id = ?', [$ids['license']]);
    }
    if ($ids['config_version'] > 0) Database::delete('package_config_versions', 'id = ?', [$ids['config_version']]);
    foreach (['base_package', 'addon_package'] as $key) {
        if ($ids[$key] > 0) {
            Database::delete('package_features', 'package_id = ?', [$ids[$key]]);
            Database::delete('packages', 'id = ?', [$ids[$key]]);
        }
    }
    foreach (['feature_base', 'feature_addon'] as $key) {
        if ($ids[$key] > 0) Database::delete('features', 'id = ?', [$ids[$key]]);
    }
    if ($ids['installation'] > 0) Database::delete('installations', 'id = ?', [$ids['installation']]);
    if ($ids['customer'] > 0) Database::delete('customers', 'id = ?', [$ids['customer']]);
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
