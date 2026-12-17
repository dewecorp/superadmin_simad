<?php
/**
 * CLI tests for Superadmin feature registry + package configuration.
 * Run: php tests/feature_registry_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Core\Crypto;
use App\Core\Database;
use App\Services\FeatureRegistryService;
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
$featureCode = 'test.feature.' . strtolower($suffix);
$internalFeatureCode = 'test.internal.' . strtolower($suffix);
$packageCode = 'test-package-' . strtolower($suffix);
$customerNumber = 'TEST-' . $suffix;
$installationPublic = 'TEST-INST-' . $suffix;
$licenseNumber = 'TEST-LIC-' . $suffix;

$customerId = 0;
$installationId = 0;
$licenseId = 0;
$packageId = 0;
$internalPackageId = 0;
$featureId = 0;
$internalFeatureId = 0;
$startVersion = (int) Database::value('SELECT COALESCE(MAX(version), 0) FROM package_config_versions');

Database::transaction(function () use (&$customerId, &$installationId, &$licenseId, &$packageId, &$internalPackageId, $customerNumber, $installationPublic, $licenseNumber, $packageCode, $suffix): void {
    $customerId = Database::insert('customers', [
        'customer_number' => $customerNumber,
        'name' => 'Test Feature Customer ' . $suffix,
        'type' => 'institution',
        'email' => 'test-' . strtolower($suffix) . '@example.invalid',
        'status' => 'active',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
    $installationId = Database::insert('installations', [
        'installation_id' => $installationPublic,
        'customer_id' => $customerId,
        'name' => 'Test Installation ' . $suffix,
        'hosting_type' => 'self_hosted',
        'domain' => 'test-' . strtolower($suffix) . '.example.invalid',
        'status' => 'active',
        'api_secret_encrypted' => Crypto::encrypt('test-secret-' . $suffix),
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
    $productId = (int) Database::value("SELECT id FROM products WHERE slug = 'simad-cloud' LIMIT 1");
    $packageId = Database::insert('packages', [
        'product_id' => $productId,
        'name' => 'Test Package ' . $suffix,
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
    $internalPackageId = Database::insert('packages', [
        'product_id' => $productId,
        'name' => 'Test Internal Package ' . $suffix,
        'code' => 'test-internal-' . strtolower($suffix),
        'distribution' => 'cloud',
        'promo_price' => 0,
        'regular_price' => 0,
        'duration_days' => 3650,
        'activation_fee' => 0,
        'is_internal' => 1,
        'is_trial' => 0,
        'status' => 'active',
        'sort_order' => 1000,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
    $licenseId = Database::insert('licenses', [
        'license_number' => $licenseNumber,
        'customer_id' => $customerId,
        'installation_id' => $installationId,
        'package_id' => $packageId,
        'type' => 'cloud',
        'domain' => 'test-' . strtolower($suffix) . '.example.invalid',
        'starts_at' => date('Y-m-d'),
        'ends_at' => date('Y-m-d', time() + 30 * 86400),
        'status' => 'active',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
});

try {
    $installation = Database::fetch('SELECT * FROM installations WHERE id = ?', [$installationId]);
    $license = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$licenseId]);

    echo "Registry: manifest ingestion\n";
    $manifest = [
        'manifest_version' => 'test-' . $suffix,
        'features' => [[
            'code' => $featureCode,
            'name' => 'Test Feature',
            'description' => 'Initial label',
            'category' => 'Test',
            'module' => 'Testing',
            'version' => '1.0.0',
        ]],
    ];
    $first = FeatureRegistryService::sync($installation, $license, $manifest, '127.0.0.1');
    $assert('new feature created', $first['created'] === 1 && $first['received'] === 1);
    $row = Database::fetch('SELECT * FROM features WHERE code = ?', [$featureCode]);
    $featureId = $row ? (int) $row['id'] : 0;
    $assert('new feature starts unassigned', $row && $row['status'] === 'unassigned');
    $assert('feature identity uses stable code', $row && $row['code'] === $featureCode);

    echo "Registry: label changes keep identity\n";
    $manifest['features'][0]['name'] = 'Test Feature Renamed';
    $second = FeatureRegistryService::sync($installation, $license, $manifest, '127.0.0.1');
    $row = Database::fetch('SELECT * FROM features WHERE code = ?', [$featureCode]);
    $assert('existing feature updated, not duplicated', $second['updated'] === 1 && $second['created'] === 0);
    $assert('label changed safely', $row && $row['name'] === 'Test Feature Renamed');
    $assert('code unchanged after rename', $row && $row['code'] === $featureCode);
    $assert('status not auto-enabled by manifest', $row && $row['status'] === 'unassigned');

    echo "Registry: owner activation gate\n";
    FeatureRegistryService::setStatus($featureId, 'active');
    $row = Database::fetch('SELECT status FROM features WHERE id = ?', [$featureId]);
    $assert('owner can activate feature', $row && $row['status'] === 'active');
    $blocked = false;
    try {
        FeatureRegistryService::setStatus($featureId, 'bogus');
    } catch (InvalidArgumentException $e) {
        $blocked = true;
    }
    $assert('invalid status rejected', $blocked);

    echo "Package config: snapshot and checksum\n";
    Database::insert('package_features', [
        'package_id' => $packageId,
        'feature_id' => $featureId,
        'feature' => 'Test Feature Renamed',
        'sort_order' => 0,
    ]);
    $snapshot = PackageConfigService::buildSnapshot();
    $match = null;
    foreach ($snapshot['packages'] as $candidate) {
        if ((int) $candidate['id'] === $packageId) {
            $match = $candidate;
            break;
        }
    }
    $assert('active package appears in snapshot', $match !== null);
    $assert('active feature exported by code', $match && in_array($featureCode, $match['features'], true));
    $assert('checksum is deterministic', PackageConfigService::checksum($snapshot) === PackageConfigService::checksum($snapshot));
    $changed = $snapshot;
    $changed['packages'][0]['features'][] = 'test.changed';
    $assert('checksum changes when config changes', PackageConfigService::checksum($snapshot) !== PackageConfigService::checksum($changed));

    echo "Package config: version publishing\n";
    $v1 = PackageConfigService::publish('Test initial', null);
    $v2 = PackageConfigService::publish('Test duplicate', null);
    $assert('publish is idempotent for same snapshot', (int) $v1['version'] === (int) $v2['version']);
    $assert('config version stored with checksum', isset($v1['checksum']) && strlen((string) $v1['checksum']) === 64);

    echo "Package config: license lookup\n";
    $current = PackageConfigService::current();
    $currentSnapshot = json_decode((string) $current['snapshot'], true);
    $found = null;
    foreach ($currentSnapshot['packages'] ?? [] as $candidate) {
        if ((int) $candidate['id'] === $packageId) {
            $found = $candidate;
            break;
        }
    }
    // The snapshot used by forLicense must be published after the package exists.
    if ($found === null) {
        PackageConfigService::publish('Test package activation', null);
    }
    $forLicense = PackageConfigService::forLicense($license);
    $assert('license receives published config version', (int) $forLicense['config_version'] >= 1);
    $assert('license receives its package entitlements', in_array($featureCode, $forLicense['features'], true));

    echo "Package config: internal package\n";
    $internalSnapshot = PackageConfigService::buildSnapshot();
    $internal = null;
    foreach ($internalSnapshot['packages'] as $candidate) {
        if ((int) $candidate['id'] === $internalPackageId) {
            $internal = $candidate;
            break;
        }
    }
    $assert('internal package is flagged', $internal !== null && $internal['is_internal'] === true);
    $assert('internal package does not auto-grant unassigned features', $internal && !in_array($featureCode, $internal['features'], true));
    Database::insert('package_features', [
        'package_id' => $internalPackageId,
        'feature_id' => $featureId,
        'feature' => 'Test Feature Renamed',
        'sort_order' => 0,
    ]);
    PackageConfigService::publish('Test internal package', null);
    $internalSnapshot = PackageConfigService::buildSnapshot();
    $internal = null;
    foreach ($internalSnapshot['packages'] as $candidate) {
        if ((int) $candidate['id'] === $internalPackageId) {
            $internal = $candidate;
            break;
        }
    }
    $assert('internal package receives assigned features', $internal && in_array($featureCode, $internal['features'], true));
    $assert('internal package features are not empty after assignment', $internal && ($internal['features'] ?? []) !== []);

    echo "Registry: internal-only feature restriction\n";
    $internalManifest = [
        'manifest_version' => 'test-internal-' . $suffix,
        'features' => [[
            'code' => $internalFeatureCode,
            'name' => 'Internal Only Feature',
            'description' => 'Internal feature',
            'category' => 'Test',
            'module' => 'Testing',
            'version' => '1.0.0',
            'internal_only' => true,
        ]],
    ];
    $syncInternal = FeatureRegistryService::sync($installation, $license, $internalManifest, '127.0.0.1');
    $internalRow = Database::fetch('SELECT * FROM features WHERE code = ?', [$internalFeatureCode]);
    $internalFeatureId = $internalRow ? (int) $internalRow['id'] : 0;
    $assert('manifest internal_only flag stored', $internalRow && (int) $internalRow['internal_only'] === 1 && $syncInternal['created'] === 1);
    FeatureRegistryService::setStatus($internalFeatureId, 'active');
    Database::insert('package_features', [
        'package_id' => $packageId,
        'feature_id' => $internalFeatureId,
        'feature' => 'Internal Only Feature',
        'sort_order' => 1,
    ]);
    Database::insert('package_features', [
        'package_id' => $internalPackageId,
        'feature_id' => $internalFeatureId,
        'feature' => 'Internal Only Feature',
        'sort_order' => 1,
    ]);
    $restrictedSnapshot = PackageConfigService::buildSnapshot();
    $customerPackage = null;
    $internalPackage = null;
    foreach ($restrictedSnapshot['packages'] as $candidate) {
        if ((int) $candidate['id'] === $packageId) {
            $customerPackage = $candidate;
        }
        if ((int) $candidate['id'] === $internalPackageId) {
            $internalPackage = $candidate;
        }
    }
    $assert('non-internal package snapshot excludes internal-only feature', $customerPackage && !in_array($internalFeatureCode, $customerPackage['features'], true));
    $assert('internal package snapshot includes internal-only feature', $internalPackage && in_array($internalFeatureCode, $internalPackage['features'], true));
    PackageConfigService::publish('Test internal-only restriction', null);
    $restrictedLicenseConfig = PackageConfigService::forLicense($license);
    $assert('non-internal license config excludes internal-only feature', !in_array($internalFeatureCode, $restrictedLicenseConfig['features'], true));

    echo "Registry: sync request flag\n";
    Database::update('installations', ['feature_sync_requested_at' => null, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$installationId]);
    $count = FeatureRegistryService::requestSync();
    $requestedAt = Database::value('SELECT feature_sync_requested_at FROM installations WHERE id = ?', [$installationId]);
    $assert('sync request marks active installations', $count >= 1 && !empty($requestedAt));
} finally {
    if ($installationId > 0) {
        Database::delete('feature_sync_logs', 'installation_id = ?', [$installationId]);
    }
    if ($licenseId > 0) {
        Database::delete('licenses', 'id = ?', [$licenseId]);
    }
    if ($installationId > 0) {
        Database::delete('installations', 'id = ?', [$installationId]);
    }
    if ($customerId > 0) {
        Database::delete('customers', 'id = ?', [$customerId]);
    }
    if ($packageId > 0) {
        Database::delete('package_features', 'package_id = ?', [$packageId]);
        Database::delete('packages', 'id = ?', [$packageId]);
    }
    if ($internalPackageId > 0) {
        Database::delete('package_features', 'package_id = ?', [$internalPackageId]);
        Database::delete('packages', 'id = ?', [$internalPackageId]);
    }
    if ($featureId > 0) {
        Database::delete('features', 'id = ?', [$featureId]);
    }
    if ($internalFeatureId > 0) {
        Database::delete('features', 'id = ?', [$internalFeatureId]);
    }
    // Remove configuration versions produced by the test fixture only.
    Database::delete('package_config_versions', 'version > ?', [$startVersion]);
    PackageConfigService::publish('Pembersihan data uji', null);
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
