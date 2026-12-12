<?php
/**
 * Regression test URL SIMAD lengkap:
 * - URL dengan https://, port, subfolder, dan trailing slash disimpan apa adanya;
 * - verifikasi aktivasi hanya mencocokkan host sehingga URL lengkap tidak
 *   menyebabkan domain_mismatch;
 * - data lama yang hanya berisi host tetap dapat ditampilkan sebagai URL.
 *
 * Run: php tests/installation_url_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Core\Database;
use App\Services\LicenseService;

$passed = 0;
$failed = 0;
$assert = static function (string $label, bool $condition, string $extra = '') use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "  OK   {$label}\n";
    } else {
        $failed++;
        echo "  FAIL {$label}" . ($extra !== '' ? ' => ' . $extra : '') . "\n";
    }
};

$assert(
    'URL lengkap dan trailing slash disimpan',
    LicenseService::normalizeInstallationUrl('https://simad.hdmedia.my.id/') === 'https://simad.hdmedia.my.id',
    LicenseService::normalizeInstallationUrl('https://simad.hdmedia.my.id/')
);
$assert(
    'subfolder SIMAD dipertahankan',
    LicenseService::normalizeInstallationUrl('https://simad.hdmedia.my.id/simad/') === 'https://simad.hdmedia.my.id/simad',
    LicenseService::normalizeInstallationUrl('https://simad.hdmedia.my.id/simad/')
);
$assert(
    'host tanpa skema otomatis memakai https',
    LicenseService::normalizeInstallationUrl('simad.hdmedia.my.id') === 'https://simad.hdmedia.my.id'
);
$assert(
    'host huruf besar dinormalkan',
    LicenseService::normalizeInstallationUrl('HTTPS://SIMAD.HDMEDIA.MY.ID') === 'https://simad.hdmedia.my.id'
);
$assert(
    'port dipertahankan',
    LicenseService::normalizeInstallationUrl('http://127.0.0.1:8099/simad') === 'http://127.0.0.1:8099/simad'
);
$assert(
    'host comparison sama untuk URL dan domain',
    LicenseService::normalizeDomain('https://simad.hdmedia.my.id/simad/') === 'simad.hdmedia.my.id'
);
$assert(
    'data lama host hanya ditampilkan dengan https',
    LicenseService::installationUrl('simad.hdmedia.my.id') === 'https://simad.hdmedia.my.id'
);
$assert(
    'URL tersimpan tidak diubah saat ditampilkan',
    LicenseService::installationUrl('https://simad.hdmedia.my.id/simad') === 'https://simad.hdmedia.my.id/simad'
);

$suffix = strtoupper(bin2hex(random_bytes(4)));
$code = strtolower($suffix);
$ids = ['customer' => 0, 'package' => 0, 'license' => 0, 'installation' => 0];

try {
    $now = date('Y-m-d H:i:s');
    $ids['customer'] = Database::insert('customers', [
        'customer_number' => 'TEST-URL-' . $suffix,
        'name' => 'Test URL ' . $suffix,
        'type' => 'institution',
        'status' => 'active',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $productId = (int) Database::value("SELECT id FROM products WHERE slug = 'simad-cloud' LIMIT 1");
    $ids['package'] = Database::insert('packages', [
        'product_id' => $productId,
        'name' => 'Test URL Package ' . $suffix,
        'code' => 'test-url-' . $code,
        'sale_model' => 'subscription',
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

    $created = LicenseService::create([
        'customer_id' => $ids['customer'],
        'package_id' => $ids['package'],
        'domain' => 'https://simad.hdmedia.my.id/simad/',
        'fingerprint' => '',
        'notes' => '',
        'starts_at' => date('Y-m-d'),
        'ends_at' => '',
        'license_type' => 'subscription',
        'update_entitlement' => 'included',
        'offline_grace_days' => 30,
        'validation_interval_hours' => 24,
    ], null);
    $ids['license'] = (int) $created['license']['id'];
    $ids['installation'] = (int) $created['license']['installation_id'];
    $stored = Database::fetch('SELECT l.domain AS license_domain, i.domain AS installation_domain, i.installation_id AS public_id FROM licenses l JOIN installations i ON i.id = l.installation_id WHERE l.id = ?', [$ids['license']]);
    $assert('lisensi menyimpan URL lengkap', ($stored['license_domain'] ?? '') === 'https://simad.hdmedia.my.id/simad', (string) ($stored['license_domain'] ?? ''));
    $assert('instalasi menyimpan URL lengkap', ($stored['installation_domain'] ?? '') === 'https://simad.hdmedia.my.id/simad', (string) ($stored['installation_domain'] ?? ''));

    $activated = LicenseService::activate((string) $stored['public_id'], (string) $created['token'], 'simad.hdmedia.my.id', null, '1.0.0', '127.0.0.1');
    $assert('aktivasi cocok walau klien hanya mengirim host', $activated[0] !== null, (string) ($activated[2] ?? ''));
    $assert('URL lengkap tetap tersimpan setelah aktivasi', (string) (Database::value('SELECT domain FROM licenses WHERE id = ?', [$ids['license']]) ?? '') === 'https://simad.hdmedia.my.id/simad');
} finally {
    if ($ids['license'] > 0) {
        Database::delete('license_validations', 'license_id = ?', [$ids['license']]);
        Database::delete('license_tokens', 'license_id = ?', [$ids['license']]);
        Database::delete('licenses', 'id = ?', [$ids['license']]);
    }
    if ($ids['installation'] > 0) {
        Database::delete('installations', 'id = ?', [$ids['installation']]);
    }
    if ($ids['package'] > 0) {
        Database::delete('package_features', 'package_id = ?', [$ids['package']]);
        Database::delete('packages', 'id = ?', [$ids['package']]);
    }
    if ($ids['customer'] > 0) {
        Database::delete('customers', 'id = ?', [$ids['customer']]);
    }
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
