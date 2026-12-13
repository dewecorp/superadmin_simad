<?php
/**
 * Regression test keamanan pembaruan sistem:
 * - path traversal, symlink, .env, kunci tanda tangan, dan storage ditolak;
 * - hanya folder/ekstensi yang diizinkan yang disalin;
 * - arsip resmi dengan prefiks folder tetap dapat diekstrak;
 * - versi lokal dibaca dari version.json.
 *
 * Run: php tests/system_update_security_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Services\SystemUpdateService;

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

$assert('path aplikasi biasa diizinkan', SystemUpdateService::isAllowedPath('app/Services/PackageConfigService.php'));
$assert('aset publik diizinkan', SystemUpdateService::isAllowedPath('public/assets/js/app.js'));
$assert('migrasi SQL diizinkan', SystemUpdateService::isAllowedPath('database/migrations/011_contoh.sql'));
$assert('version.json diizinkan', SystemUpdateService::isAllowedPath('version.json'));
$assert('traversal ditolak', !SystemUpdateService::isAllowedPath('app/../../evil.php'));
$assert('path absolut ditolak', !SystemUpdateService::isAllowedPath('/etc/passwd'));
$assert('drive letter ditolak', !SystemUpdateService::isSafeRelativePath('C:/windows/evil.php'));
$assert('backslash ditolak', !SystemUpdateService::isSafeRelativePath('app\\evil.php'));
$assert('null byte ditolak', !SystemUpdateService::isSafeRelativePath("app/evil\0.php"));
$assert('.env ditolak', !SystemUpdateService::isAllowedPath('.env'));
$assert('.env.local ditolak', !SystemUpdateService::isAllowedPath('.env.local'));
$assert('kunci tanda tangan ditolak', !SystemUpdateService::isAllowedPath('config/signing_public_keys.php'));
$assert('storage ditolak', !SystemUpdateService::isAllowedPath('storage/private/system_update.json'));
$assert('script shell ditolak', !SystemUpdateService::isAllowedPath('scripts/evil.sh'));
$assert('binary exe ditolak', !SystemUpdateService::isAllowedPath('public/evil.exe'));
$assert('folder tak dikenal ditolak', !SystemUpdateService::isAllowedPath('uploads/evil.php'));
$assert('prefiks arsip dipisahkan', SystemUpdateService::stripArchivePrefix('superadmin_simad-main/app/Core/Auth.php') === 'app/Core/Auth.php');
$assert('prefiks traversal ditolak', SystemUpdateService::stripArchivePrefix('x/../../evil.php') === null);

$version = json_decode((string) file_get_contents(SBM_ROOT . '/version.json'), true);
$assert('version.json valid', is_array($version) && isset($version['version']), (string) json_last_error_msg());
$assert('label versi memuat build', str_contains(SystemUpdateService::currentLabel(), (string) ($version['version'] ?? '')), SystemUpdateService::currentLabel());

$reflection = new ReflectionClass(SystemUpdateService::class);
$bump = $reflection->getMethod('bumpPatch');
$bump->setAccessible(true);
$assert('versi patch naik otomatis', $bump->invoke(null, '1.1.0') === '1.1.1', (string) $bump->invoke(null, '1.1.0'));
$assert('sufiks versi dipertahankan', $bump->invoke(null, '1.2.9-beta') === '1.2.10-beta', (string) $bump->invoke(null, '1.2.9-beta'));

$extract = $reflection->getMethod('extractArchive');
$extract->setAccessible(true);

$tmpZip = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'test-update-' . bin2hex(random_bytes(4)) . '.zip';
$extracted = null;
$zip = new ZipArchive();
$zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$prefix = 'superadmin_simad-main/';
$zip->addFromString($prefix . 'public/index.php', "<?php // index\n");
$zip->addFromString($prefix . 'config/bootstrap.php', "<?php // bootstrap\n");
$zip->addFromString($prefix . 'app/Services/Contoh.php', "<?php // service\n");
$zip->addFromString($prefix . 'resources/views/contoh.php', "<div>ok</div>\n");
$zip->addFromString($prefix . 'database/migrations/011_contoh.sql', "CREATE TABLE contoh (id INT);\n");
$zip->addFromString($prefix . 'version.json', json_encode(['version' => '9.9.9']));
$zip->addFromString($prefix . '.env', "APP_KEY=evil\n");
$zip->addFromString($prefix . 'config/signing_public_keys.php', "<?php // evil\n");
$zip->addFromString($prefix . 'storage/private/evil.php', "<?php // evil\n");
$zip->addFromString($prefix . 'public/assets/vendor/app.js', "console.log('ok');\n");
$zip->close();

try {
    $extracted = $extract->invoke(null, $tmpZip);
    $assert('arsip resmi diekstrak', is_dir($extracted));
    $assert('file aplikasi tersalin', is_file($extracted . '/app/Services/Contoh.php'));
    $assert('migrasi SQL tersalin', is_file($extracted . '/database/migrations/011_contoh.sql'));
    $assert('.env tidak diekstrak', !is_file($extracted . '/.env'));
    $assert('kunci tanda tangan tidak diekstrak', !is_file($extracted . '/config/signing_public_keys.php'));
    $assert('storage tidak diekstrak', !is_file($extracted . '/storage/private/evil.php'));
} catch (Throwable $e) {
    $assert('arsip resmi diekstrak', false, $e->getMessage());
} finally {
    if (is_string($extracted) && is_dir($extracted)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($extracted, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }
        @rmdir($extracted);
    }
    @unlink($tmpZip);
}

// Arsip dengan path traversal harus ditolak total.
$tmpZip = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'test-bad-' . bin2hex(random_bytes(4)) . '.zip';
$zip = new ZipArchive();
$zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString($prefix . 'public/index.php', "<?php // index\n");
$zip->addFromString($prefix . 'config/bootstrap.php', "<?php // bootstrap\n");
$zip->addFromString($prefix . 'app/A.php', "<?php // a\n");
$zip->addFromString($prefix . 'app/B.php', "<?php // b\n");
$zip->addFromString($prefix . 'app/../../evil.php', "<?php // evil\n");
$zip->close();
try {
    $extract->invoke(null, $tmpZip);
    $assert('arsip traversal ditolak', false);
} catch (Throwable $e) {
    $assert('arsip traversal ditolak', true);
} finally {
    @unlink($tmpZip);
}

// Symlink di dalam arsip harus ditolak.
$tmpZip = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'test-link-' . bin2hex(random_bytes(4)) . '.zip';
$zip = new ZipArchive();
$zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString($prefix . 'public/index.php', "<?php // index\n");
$zip->addFromString($prefix . 'config/bootstrap.php', "<?php // bootstrap\n");
$zip->addFromString($prefix . 'app/A.php', "<?php // a\n");
$zip->addFromString($prefix . 'app/B.php', "<?php // b\n");
$zip->addFromString($prefix . 'app/link.php', "app/Core/Auth.php");
$zip->setExternalAttributesName($prefix . 'app/link.php', ZipArchive::OPSYS_UNIX, 0120000 << 16);
$zip->close();
try {
    $extract->invoke(null, $tmpZip);
    $assert('arsip symlink ditolak', false);
} catch (Throwable $e) {
    $assert('arsip symlink ditolak', true);
} finally {
    @unlink($tmpZip);
}

$httpGet = $reflection->getMethod('httpGet');
$httpGet->setAccessible(true);
$rejected = [];
foreach ([
    'http://api.github.com/repos/x',
    'https://evil.example/archive.zip',
    'https://api.github.com.evil.example/x',
] as $url) {
    try {
        $httpGet->invoke(null, $url, 1024, []);
        $rejected[] = false;
    } catch (Throwable $e) {
        $rejected[] = true;
    }
}
$assert('host/skema pembaruan dikunci', !in_array(false, $rejected, true));

$httpError = $reflection->getMethod('httpErrorMessage');
$httpError->setAccessible(true);
$now = 1700000000;
$rateMessage = (string) $httpError->invoke(null, 'api.github.com', 403, [
    'x-ratelimit-remaining' => '0',
    'x-ratelimit-reset' => (string) ($now + 600),
], '{"message":"API rate limit exceeded"}', $now);
$assert('rate limit menampilkan menit tunggu', str_contains($rateMessage, '10 menit'), $rateMessage);
$assert('rate limit menyarankan token', str_contains($rateMessage, 'SIMAD_GITHUB_TOKEN'), $rateMessage);
$retryMessage = (string) $httpError->invoke(null, 'api.github.com', 429, [
    'retry-after' => '90',
], '', $now);
$assert('retry-after menampilkan menit tunggu', str_contains($retryMessage, '2 menit'), $retryMessage);
$assert('token ditolak dijelaskan', str_contains((string) $httpError->invoke(null, 'api.github.com', 401, [], '', $now), 'Token GitHub ditolak'));
$assert('repo tidak ditemukan dijelaskan', str_contains((string) $httpError->invoke(null, 'api.github.com', 404, [], '', $now), 'tidak ditemukan'));
$assert('codeload tetap generik', str_contains((string) $httpError->invoke(null, 'codeload.github.com', 403, [], '', $now), 'HTTP 403'));

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
