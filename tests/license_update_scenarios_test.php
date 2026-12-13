<?php
/**
 * CLI tests for commercial license models, perpetual tokens, and update policy
 * enforcement. Covers the 17 mandatory license/update scenarios.
 *
 * Run: php tests/license_update_scenarios_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Core\Database;
use App\Services\LicenseService;
use App\Services\SigningService;
use App\Services\UpdateService;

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
    'customer' => 0, 'installation' => 0, 'package' => 0,
    'license_sub' => 0, 'license_none' => 0, 'license_expired' => 0,
    'license_perpetual' => 0, 'license_internal' => 0, 'license_trial' => 0,
    'release_latest' => 0, 'release_pinned' => 0, 'release_old' => 0,
    'release_unsigned' => 0, 'release_target' => 0, 'deployment' => 0,
];
$versionBase = '90.' . random_int(1, 90) . '.' . random_int(1, 90);

try {
    Database::transaction(function () use (&$ids, $suffix, $code, $versionBase): void {
        $now = date('Y-m-d H:i:s');
        $ids['customer'] = Database::insert('customers', [
            'customer_number' => 'TEST-LU-' . $suffix,
            'name' => 'Test License Update ' . $suffix,
            'type' => 'institution',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $ids['installation'] = Database::insert('installations', [
            'installation_id' => 'TEST-LU-INST-' . $suffix,
            'customer_id' => $ids['customer'],
            'name' => 'Test LU Installation ' . $suffix,
            'hosting_type' => 'self_hosted',
            'domain' => 'lu-' . $code . '.example.invalid',
            'app_version' => '1.0.0',
            'php_version' => '8.2.0',
            'status' => 'active',
            'update_policy' => 'APPROVAL_REQUIRED',
            'update_channel' => 'stable',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = (int) Database::value("SELECT id FROM products WHERE slug = 'simad-cloud' LIMIT 1");
        $ids['package'] = Database::insert('packages', [
            'product_id' => $productId,
            'name' => 'Test LU Package ' . $suffix,
            'code' => 'lu-' . $code,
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

        $makeLicense = static function (string $number, string $licenseType, string $entitlement, string $endsAt, string $status = 'active') use ($ids, $now): int {
            return Database::insert('licenses', [
                'license_number' => $number,
                'customer_id' => $ids['customer'],
                'installation_id' => $ids['installation'],
                'package_id' => $ids['package'],
                'type' => 'self_hosted',
                'license_type' => $licenseType,
                'update_entitlement' => $entitlement,
                'update_entitlement_updated_at' => $now,
                'domain' => 'lu-' . strtolower($number) . '.example.invalid',
                'starts_at' => date('Y-m-d', strtotime('-1 day')),
                'ends_at' => $endsAt,
                'offline_grace_days' => 0,
                'status' => $status,
                'activated_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        };
        $ids['license_sub'] = $makeLicense('TEST-LU-SUB-' . $suffix, 'subscription', 'included', date('Y-m-d', strtotime('+180 days')));
        $ids['license_none'] = $makeLicense('TEST-LU-NONE-' . $suffix, 'subscription', 'none', date('Y-m-d', strtotime('+180 days')));
        $ids['license_expired'] = $makeLicense('TEST-LU-EXP-' . $suffix, 'subscription', 'included', date('Y-m-d', strtotime('-10 days')));
        $ids['license_perpetual'] = $makeLicense('TEST-LU-PERP-' . $suffix, 'perpetual', 'paid_upgrade', LicenseService::PERPETUAL_END);
        $ids['license_internal'] = $makeLicense('TEST-LU-INT-' . $suffix, 'internal', 'included', LicenseService::PERPETUAL_END);
        $ids['license_trial'] = $makeLicense('TEST-LU-TRIAL-' . $suffix, 'trial', 'included', date('Y-m-d', strtotime('+7 days')));

        $signature = SigningService::sign(hash('sha256', 'release-' . $suffix), SigningService::RELEASE);
        $keyId = SigningService::keyId(SigningService::RELEASE);
        $makeRelease = static function (string $number, string $version, ?string $minVersion, ?string $signatureValue, ?string $targetCodes = null) use ($ids, $now, $keyId): int {
            return Database::insert('software_releases', [
                'version' => $version,
                'name' => 'Test Release ' . $number,
                'channel' => 'stable',
                'release_date' => date('Y-m-d'),
                'description' => 'Scenario fixture',
                'changelog' => 'Fixture',
                'min_version' => $minVersion,
                'min_php_version' => '8.1',
                'target_package_codes' => $targetCodes,
                'signature' => $signatureValue,
                'signature_algorithm' => 'ed25519',
                'signing_key_id' => $signatureValue !== null ? $keyId : null,
                'signed_at' => $signatureValue !== null ? $now : null,
                'is_mandatory' => 0,
                'status' => 'published',
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        };
        $ids['release_latest'] = $makeRelease('latest', $versionBase, '1.0.0', $signature);
        $ids['release_pinned'] = $makeRelease('pinned', $versionBase . '.1', '1.0.0', $signature);
        $ids['release_old'] = $makeRelease('old', $versionBase . '.2', '2.0.0', $signature);
        $ids['release_unsigned'] = $makeRelease('unsigned', $versionBase . '.3', '1.0.0', null);
        $ids['release_target'] = $makeRelease('target', $versionBase . '.4', '1.0.0', $signature, json_encode(['other-package']));
    });

    $installation = Database::fetch('SELECT * FROM installations WHERE id = ?', [$ids['installation']]);
    $licenseSub = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_sub']]);
    $licenseNone = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_none']]);
    $licenseExpired = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_expired']]);
    $licensePerpetual = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_perpetual']]);
    $licenseInternal = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_internal']]);
    $licenseTrial = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$ids['license_trial']]);

    echo "Scenario 1: subscription license is active and update-entitled\n";
    $assert('subscription entitlement allowed', UpdateService::checkEntitlement($licenseSub) === [true, 'ok']);

    echo "Scenario 2: subscription without update entitlement is blocked\n";
    $assert('none entitlement blocked', UpdateService::checkEntitlement($licenseNone) === [false, 'update_not_entitled']);

    echo "Scenario 3: expired subscription is inactive\n";
    $assert('expired license blocked', UpdateService::checkEntitlement($licenseExpired) === [false, 'license_inactive']);

    echo "Scenario 4: perpetual license never expires by date\n";
    $assert('perpetual ends at 9999-12-31', $licensePerpetual['ends_at'] === LicenseService::PERPETUAL_END);
    $assert('perpetual effective status active', LicenseService::effectiveStatus($licensePerpetual) === 'active');
    $assert('perpetual entitlement allowed', UpdateService::checkEntitlement($licensePerpetual) === [true, 'ok']);

    echo "Scenario 5: internal license uses internal model and included updates\n";
    $assert('internal model detected', LicenseService::modelOf($licenseInternal) === 'internal');
    $assert('internal update entitlement included', LicenseService::updateEntitlement($licenseInternal) === 'included');

    echo "Scenario 5b: internal and perpetual licenses cannot be extended by date\n";
    $extendBlocked = static function (int $licenseId): bool {
        try {
            LicenseService::extend($licenseId, '2030-12-31');
        } catch (\RuntimeException $e) {
            return str_contains($e->getMessage(), 'tidak memiliki masa berakhir');
        }
        return false;
    };
    $assert('internal extend blocked', $extendBlocked((int) $ids['license_internal']));
    $assert('perpetual extend blocked', $extendBlocked((int) $ids['license_perpetual']));

    echo "Scenario 6: trial license is time-bound\n";
    $assert('trial model detected', LicenseService::modelOf($licenseTrial) === 'trial');
    $assert('trial active before expiry', in_array(LicenseService::effectiveStatus($licenseTrial), ['active', 'renewal_due'], true));

    echo "Scenario 7: perpetual token verifies offline\n";
    $token = LicenseService::issuePerpetualToken((int) $ids['license_perpetual']);
    $payload = LicenseService::verifyPerpetualToken($token['token']);
    $assert('token signed and verifiable', is_array($payload));
    $assert('token carries package code', $payload && $payload['package']['code'] === 'lu-' . $code);
    $assert('token marked ed25519', $payload && $payload['algorithm'] === 'ed25519');

    echo "Scenario 8: tampered perpetual token is rejected\n";
    $decoded = json_decode($token['token'], true);
    $decoded['signature'] = base64_encode(str_repeat("\0", SODIUM_CRYPTO_SIGN_BYTES));
    $assert('tampered token rejected', LicenseService::verifyPerpetualToken((string) json_encode($decoded)) === null);

    echo "Scenario 9: LATEST_ALLOWED resolves newest signed release\n";
    $policyLatest = array_merge($installation, ['update_policy' => 'LATEST_ALLOWED', 'pinned_version' => null]);
    $resolved = UpdateService::resolve($policyLatest, $licenseSub);
    $assert('latest release allowed', $resolved['allowed'] === true);
    $assert('newest release selected', $resolved['release'] && $resolved['release']['version'] === $versionBase);

    echo "Scenario 10: APPROVAL_REQUIRED blocks unassigned releases\n";
    $resolved = UpdateService::resolve($installation, $licenseSub);
    $assert('unassigned approval blocked', $resolved['allowed'] === false && $resolved['reason'] === 'approval_required');

    echo "Scenario 11: APPROVAL_REQUIRED allows assigned deployment\n";
    $ids['deployment'] = Database::insert('update_deployments', [
        'release_id' => $ids['release_latest'],
        'installation_id' => $ids['installation'],
        'status' => 'pending',
        'target_version' => $versionBase,
        'from_version' => '1.0.0',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
    $resolved = UpdateService::resolve($installation, $licenseSub);
    $assert('assigned release allowed', $resolved['allowed'] === true && (int) $resolved['release']['id'] === $ids['release_latest']);

    echo "Scenario 12: PINNED_VERSION resolves the pinned release\n";
    $policyPinned = array_merge($installation, ['update_policy' => 'PINNED_VERSION', 'pinned_version' => $versionBase . '.1']);
    $resolved = UpdateService::resolve($policyPinned, $licenseSub);
    $assert('pinned release allowed', $resolved['allowed'] === true && (int) $resolved['release']['id'] === $ids['release_pinned']);

    echo "Scenario 13: PINNED_VERSION rejects a different release download\n";
    [$ok, $why] = UpdateService::checkDownload($policyPinned, $licenseSub, (int) $ids['release_latest']);
    $assert('pinned mismatch blocked', $ok === false && $why === 'pinned_version_mismatch');

    echo "Scenario 14: minimum version compatibility is enforced\n";
    [$ok, $why] = UpdateService::checkDownload(array_merge($installation, ['update_policy' => 'LATEST_ALLOWED']), $licenseSub, (int) $ids['release_old']);
    $assert('min version blocked', $ok === false && $why === 'min_version_not_met');

    echo "Scenario 15: unsigned release is blocked when signatures are required\n";
    if ((string) setting('update_require_signature', '1') === '1') {
        [$ok, $why] = UpdateService::checkDownload(array_merge($installation, ['update_policy' => 'LATEST_ALLOWED']), $licenseSub, (int) $ids['release_unsigned']);
        $assert('missing signature blocked', $ok === false && $why === 'signature_missing');
    } else {
        $assert('signature requirement disabled in settings; scenario skipped', true);
    }

    echo "Scenario 16: release target packages are enforced\n";
    [$ok, $why] = UpdateService::checkDownload($installation, $licenseSub, (int) $ids['release_target']);
    $assert('unsupported package blocked', $ok === false && $why === 'package_not_supported');

    echo "Scenario 17: policy changes and client events are auditable\n";
    UpdateService::setPolicy((int) $ids['installation'], 'PINNED_VERSION', $versionBase . '.1', null, 'Scenario test');
    $history = Database::fetch('SELECT * FROM installation_update_policy_histories WHERE installation_id = ? ORDER BY id DESC LIMIT 1', [$ids['installation']]);
    $assert('policy history recorded', $history && $history['new_policy'] === 'PINNED_VERSION' && $history['new_pinned_version'] === $versionBase . '.1');
    UpdateService::recordClientEvent($installation, $licenseSub, (int) $ids['release_latest'], 'install', 'installed', [
        'to_version' => $versionBase, 'signature_verified' => true, 'checksum_verified' => true, 'health_status' => 'ok', 'ip_address' => '127.0.0.1',
    ]);
    $event = Database::fetch('SELECT * FROM simad_update_clients WHERE installation_id = ? ORDER BY id DESC LIMIT 1', [$ids['installation']]);
    $assert('client event recorded', $event && $event['action'] === 'install' && (int) $event['signature_verified'] === 1 && (int) $event['checksum_verified'] === 1);

    echo "Scenario 18: reported app version reconciles pending deployment\n";
    Database::update('installations', ['app_version' => $versionBase], 'id = ?', [$ids['installation']]);
    $reconciled = UpdateService::reconcileDeployments((int) $ids['installation']);
    $deployment = Database::fetch('SELECT status FROM update_deployments WHERE id = ?', [$ids['deployment']]);
    $installation = Database::fetch('SELECT last_update_status FROM installations WHERE id = ?', [$ids['installation']]);
    $assert('pending deployment marked installed', $reconciled >= 1 && $deployment && $deployment['status'] === 'installed');
    $assert('installation records installed status', $installation && $installation['last_update_status'] === 'installed');
} finally {
    if ($ids['installation'] > 0) {
        Database::delete('simad_update_clients', 'installation_id = ?', [$ids['installation']]);
        Database::delete('installation_update_policy_histories', 'installation_id = ?', [$ids['installation']]);
        Database::delete('update_deployments', 'installation_id = ?', [$ids['installation']]);
    }
    foreach (['license_sub', 'license_none', 'license_expired', 'license_perpetual', 'license_internal', 'license_trial'] as $key) {
        if ($ids[$key] > 0) {
            Database::delete('license_tokens', 'license_id = ?', [$ids[$key]]);
            Database::delete('update_entitlement_histories', 'license_id = ?', [$ids[$key]]);
            Database::delete('perpetual_upgrade_purchases', 'license_id = ?', [$ids[$key]]);
            Database::delete('licenses', 'id = ?', [$ids[$key]]);
        }
    }
    foreach (['release_latest', 'release_pinned', 'release_old', 'release_unsigned', 'release_target'] as $key) {
        if ($ids[$key] > 0) {
            Database::delete('release_target_packages', 'release_id = ?', [$ids[$key]]);
            Database::delete('release_files', 'release_id = ?', [$ids[$key]]);
            Database::delete('software_releases', 'id = ?', [$ids[$key]]);
        }
    }
    if ($ids['installation'] > 0) {
        Database::delete('installations', 'id = ?', [$ids['installation']]);
    }
    if ($ids['customer'] > 0) {
        Database::delete('customers', 'id = ?', [$ids['customer']]);
    }
    if ($ids['package'] > 0) {
        Database::delete('package_features', 'package_id = ?', [$ids['package']]);
        Database::delete('packages', 'id = ?', [$ids['package']]);
    }
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
