<?php
/**
 * Regression test fitur khusus pelanggan:
 * - fitur hanya diberikan kepada lisensi pelanggan yang mengajukan;
 * - pelanggan lain pada paket yang sama tidak mendapatkannya;
 * - pemberian tetap berlaku saat pelanggan berganti paket;
 * - config bertanda tangan dan token perpetual memuat fitur khusus;
 * - fitur belum aktif, pemberian ganda, dan pencabutan ditangani.
 *
 * Run: php tests/license_feature_grant_test.php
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
    'customer' => 0, 'installation' => 0, 'package_a' => 0, 'package_b' => 0,
    'license_a' => 0, 'license_b' => 0, 'feature_base' => 0, 'feature_custom' => 0,
    'feature_unassigned' => 0, 'config_version' => 0, 'grant' => 0,
];

try {
    $now = date('Y-m-d H:i:s');
    $ids['customer'] = Database::insert('customers', [
        'customer_number' => 'TEST-GRANT-' . $suffix,
        'name' => 'Test Grant ' . $suffix,
        'type' => 'institution',
        'status' => 'active',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $ids['installation'] = Database::insert('installations', [
        'installation_id' => 'TEST-GRANT-INST-' . $suffix,
        'customer_id' => $ids['customer'],
        'name' => 'Test Grant Installation ' . $suffix,
        'hosting_type' => 'cloud',
        'domain' => 'grant-' . $code . '.example.invalid',
        'app_version' => '1.0.0',
        'php_version' => '8.2.0',
        'status' => 'active',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $productId = (int) Database::value("SELECT id FROM products WHERE slug = 'simad-cloud' LIMIT 1");
    $makePackage = static function (string $name, string $packageCode) use ($productId, $now): int {
        return Database::insert('packages', [
            'product_id' => $productId,
            'name' => $name,
            'code' => $packageCode,
            'sale_model' => 'perpetual',
            'distribution' => 'cloud',
            'promo_price' => 0,
            'regular_price' => 0,
            'perpetual_price' => 0,
            'update_upgrade_price' => 0,
            'duration_days' => 30,
            'activation_fee' => 0,
            'status' => 'active',
            'sort_order' => 999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    };
    $ids['package_a'] = $makePackage('Test Grant Package A ' . $suffix, 'grant-a-' . $code);
    $ids['package_b'] = $makePackage('Test Grant Package B ' . $suffix, 'grant-b-' . $code);
    $makeFeature = static function (string $featureCode, string $name, string $status) use ($now): int {
        return Database::insert('features', [
            'code' => $featureCode,
            'name' => $name,
            'category' => 'test',
            'module' => 'test',
            'status' => $status,
            'source' => 'test',
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    };
    $ids['feature_base'] = $makeFeature('test.grant.base.' . $code, 'Fitur Dasar ' . $suffix, 'active');
    $ids['feature_custom'] = $makeFeature('test.grant.custom.' . $code, 'Fitur Khusus ' . $suffix, 'active');
    $ids['feature_unassigned'] = $makeFeature('test.grant.unassigned.' . $code, 'Fitur Belum Aktif ' . $suffix, 'unassigned');
    foreach (['package_a', 'package_b'] as $packageKey) {
        Database::insert('package_features', [
            'package_id' => $ids[$packageKey],
            'feature_id' => $ids['feature_base'],
            'feature' => 'Fitur Dasar ' . $suffix,
            'sort_order' => 0,
        ]);
    }
    $makeLicense = static function (int $packageId, string $number) use ($ids, $now): int {
        return Database::insert('licenses', [
            'license_number' => $number,
            'customer_id' => $ids['customer'],
            'installation_id' => $ids['installation'],
            'package_id' => $packageId,
            'type' => 'cloud',
            'license_type' => 'perpetual',
            'update_entitlement' => 'included',
            'domain' => 'grant-' . strtolower($number) . '.example.invalid',
            'starts_at' => date('Y-m-d', strtotime('-1 day')),
            'ends_at' => LicenseService::PERPETUAL_END,
            'offline_grace_days' => 0,
            'status' => 'active',
            'activated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    };
    $ids['license_a'] = $makeLicense((int) $ids['package_a'], 'TEST-GRANT-A-' . $suffix);
    $ids['license_b'] = $makeLicense((int) $ids['package_a'], 'TEST-GRANT-B-' . $suffix);

    $published = PackageConfigService::publish('Test fitur khusus ' . $suffix, null);
    $ids['config_version'] = (int) $published['id'];

    echo "Scenario 1: fitur khusus hanya berlaku untuk lisensi tujuan\n";
    $grant = LicenseService::grantFeature((int) $ids['license_a'], (int) $ids['feature_custom'], null, null, 'Permintaan pelanggan', 'test');
    $ids['grant'] = (int) $grant['id'];
    $licenseA = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_a']]);
    $licenseB = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_b']]);
    $codesA = LicenseService::licenseFeatureCodes($licenseA);
    $codesB = LicenseService::licenseFeatureCodes($licenseB);
    $assert('feature dasar ada pada lisensi tujuan', in_array('test.grant.base.' . $code, $codesA, true));
    $assert('fitur khusus ada pada lisensi tujuan', in_array('test.grant.custom.' . $code, $codesA, true));
    $assert('fitur khusus tidak ada pada lisensi lain', !in_array('test.grant.custom.' . $code, $codesB, true));
    $configA = PackageConfigService::forLicense($licenseA);
    $configB = PackageConfigService::forLicense($licenseB);
    $assert('config lisensi tujuan memuat fitur khusus', in_array('test.grant.custom.' . $code, $configA['features'], true));
    $assert('config lisensi lain tidak memuat fitur khusus', !in_array('test.grant.custom.' . $code, $configB['features'], true));
    $assert('config melaporkan granted_features lisensi tujuan', in_array('test.grant.custom.' . $code, $configA['granted_features'] ?? [], true));
    $token = LicenseService::issuePerpetualToken((int) $ids['license_a']);
    $assert('token perpetual memuat fitur khusus', in_array('test.grant.custom.' . $code, $token['payload']['features'], true));

    echo "Scenario 2: pengamanan pemberian fitur\n";
    $duplicateBlocked = false;
    try {
        LicenseService::grantFeature((int) $ids['license_a'], (int) $ids['feature_custom'], null, null, null, 'test');
    } catch (\RuntimeException $e) {
        $duplicateBlocked = str_contains($e->getMessage(), 'sudah diberikan');
    }
    $assert('pemberian ganda ditolak', $duplicateBlocked);
    $inactiveBlocked = false;
    try {
        LicenseService::grantFeature((int) $ids['license_a'], (int) $ids['feature_unassigned'], null, null, null, 'test');
    } catch (\RuntimeException $e) {
        $inactiveBlocked = str_contains($e->getMessage(), 'belum aktif');
    }
    $assert('fitur belum aktif ditolak', $inactiveBlocked);

    echo "Scenario 3: pelanggan berganti paket, fitur khusus tetap berlaku\n";
    Database::update('licenses', ['package_id' => (int) $ids['package_b'], 'updated_at' => $now], 'id = ?', [$ids['license_a']]);
    $licenseA = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_a']]);
    $switched = LicenseService::licenseFeatureCodes($licenseA);
    $assert('fitur dasar paket baru ada setelah ganti paket', in_array('test.grant.base.' . $code, $switched, true));
    $assert('fitur khusus tetap ada setelah ganti paket', in_array('test.grant.custom.' . $code, $switched, true));
    $configSwitched = PackageConfigService::forLicense($licenseA);
    $assert('config setelah ganti paket tetap memuat fitur khusus', in_array('test.grant.custom.' . $code, $configSwitched['features'], true));

    echo "Scenario 4: pencabutan dan pemberian ulang\n";
    LicenseService::revokeFeature((int) $ids['license_a'], (int) $ids['grant'], null);
    $licenseA = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_a']]);
    $revoked = LicenseService::licenseFeatureCodes($licenseA);
    $assert('fitur khusus hilang setelah dicabut', !in_array('test.grant.custom.' . $code, $revoked, true));
    $assert('fitur dasar tetap ada setelah pencabutan', in_array('test.grant.base.' . $code, $revoked, true));
    $configRevoked = PackageConfigService::forLicense($licenseA);
    $assert('config tidak lagi memuat fitur khusus', !in_array('test.grant.custom.' . $code, $configRevoked['features'], true));
    $regranted = LicenseService::grantFeature((int) $ids['license_a'], (int) $ids['feature_custom'], null, null, 'Diberikan ulang', 'test');
    $assert('pemberian ulang mengaktifkan baris yang sama', (int) $regranted['id'] === (int) $ids['grant']);
    $licenseA = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_a']]);
    $assert('fitur khusus aktif kembali', in_array('test.grant.custom.' . $code, LicenseService::licenseFeatureCodes($licenseA), true));

    echo "Scenario 5: lisensi tujuan permintaan fitur\n";
    $target = LicenseService::licenseForFeatureRequest(['installation_id' => $ids['installation'], 'customer_id' => $ids['customer']]);
    $assert('lisensi terbaru pada instalasi asal dipilih', $target !== null && (int) $target['id'] === (int) $ids['license_b']);
    $targetByCustomer = LicenseService::licenseForFeatureRequest(['installation_id' => 0, 'customer_id' => $ids['customer']]);
    $assert('cadangan lisensi pelanggan dipilih', $targetByCustomer !== null && (int) $targetByCustomer['customer_id'] === (int) $ids['customer']);
} finally {
    if ($ids['license_a'] > 0) {
        Database::delete('license_tokens', 'license_id = ?', [$ids['license_a']]);
        Database::delete('license_features', 'license_id = ?', [$ids['license_a']]);
        Database::delete('licenses', 'id = ?', [$ids['license_a']]);
    }
    if ($ids['license_b'] > 0) {
        Database::delete('license_tokens', 'license_id = ?', [$ids['license_b']]);
        Database::delete('license_features', 'license_id = ?', [$ids['license_b']]);
        Database::delete('licenses', 'id = ?', [$ids['license_b']]);
    }
    if ($ids['config_version'] > 0) Database::delete('package_config_versions', 'id = ?', [$ids['config_version']]);
    foreach (['package_a', 'package_b'] as $key) {
        if ($ids[$key] > 0) {
            Database::delete('package_features', 'package_id = ?', [$ids[$key]]);
            Database::delete('packages', 'id = ?', [$ids[$key]]);
        }
    }
    foreach (['feature_base', 'feature_custom', 'feature_unassigned'] as $key) {
        if ($ids[$key] > 0) Database::delete('features', 'id = ?', [$ids[$key]]);
    }
    if ($ids['installation'] > 0) Database::delete('installations', 'id = ?', [$ids['installation']]);
    if ($ids['customer'] > 0) Database::delete('customers', 'id = ?', [$ids['customer']]);
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
