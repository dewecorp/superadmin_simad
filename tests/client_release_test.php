<?php
declare(strict_types=1);

/**
 * Uji sumber rilis resmi (ClientReleaseService).
 *
 * Memastikan halaman "Rilis & Update" hanya memercayai sumber yang dikunci,
 * menolak commit dari input pengguna yang tidak cocok, dan tidak lagi memakai
 * unggahan ZIP manual.
 *
 * Run: php tests/client_release_test.php
 */

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Services\ClientReleaseException;
use App\Services\ClientReleaseService;

$passed = 0;
$failed = 0;

function check(string $label, bool $ok, string $extra = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  OK   {$label}\n";
        return;
    }
    $failed++;
    echo "  FAIL {$label}" . ($extra !== '' ? " ({$extra})" : '') . "\n";
}

function expectReleaseError(string $label, callable $fn, string $needle = ''): void
{
    try {
        $fn();
        check($label, false, 'tidak melempar ClientReleaseException');
    } catch (ClientReleaseException $e) {
        check($label, $needle === '' || str_contains($e->getMessage(), $needle), $e->getMessage());
    } catch (Throwable $e) {
        check($label, false, get_class($e) . ': ' . $e->getMessage());
    }
}

echo "Client release: konfigurasi terkunci\n";
$config = ClientReleaseService::config();
check('repositori resmi terkunci', ($config['repository'] ?? '') === 'dewecorp/absensi_siswa', (string) ($config['repository'] ?? ''));
check('cabang rilis terkunci', ($config['branch'] ?? '') === 'main', (string) ($config['branch'] ?? ''));
check('penulis resmi dibatasi', in_array('dewecorp', (array) ($config['allowed_authors'] ?? []), true));
check('host sumber dibatasi', !in_array('evil.example.com', (array) ($config['allowed_hosts'] ?? []), true));
check('tidak ada jalur unggah manual di route', !str_contains((string) file_get_contents(dirname(__DIR__) . '/routes/web.php'), "['UpdateController::class, 'store']"));

echo "Client release: input pengguna tidak dipercaya\n";
expectReleaseError('commit pendek ditolak', static fn () => ClientReleaseService::import('abc123'));
expectReleaseError('commit non-hex ditolak', static fn () => ClientReleaseService::import(str_repeat('z', 40)));
$staleSha = str_repeat('a', 40);
expectReleaseError('commit lama tidak diterbitkan', static fn () => ClientReleaseService::import($staleSha), 'Rilis sumber berubah');

echo "Client release: pemeriksaan sumber resmi\n";
try {
    $result = ClientReleaseService::check(true);
    if (!empty($result['ok'])) {
        $latest = $result['latest'] ?? [];
        check('commit sumber 40 hex', (bool) preg_match('/^[0-9a-f]{40}$/', (string) ($latest['sha'] ?? '')));
        check('versi sumber berformat tanggal', (bool) preg_match('/^\d{14}$/', (string) ($latest['version'] ?? '')), (string) ($latest['version'] ?? ''));
        check('versi sumber diawali tahun berjalan', str_starts_with((string) ($latest['version'] ?? ''), '2026'), (string) ($latest['version'] ?? ''));
        check('status rilis terdeteksi', array_key_exists('available', $result));
        $metaPath = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'client_release_meta.json';
        $meta = json_decode((string) @file_get_contents($metaPath), true);
        check('data commit terakhir tersimpan', is_array($meta) && !empty($meta['latest']['sha']));
        if (($latest['source'] ?? 'api') === 'api') {
            check('ETag sumber tersimpan', is_array($meta) && !empty($meta['etag']));
        } else {
            echo "  SKIP ETag tidak tersedia pada jalur Atom\n";
        }
    } else {
        echo "  SKIP sumber resmi tidak dapat dihubungi: " . ($result['message'] ?? '') . "\n";
    }
} catch (Throwable $e) {
    echo "  SKIP sumber resmi tidak dapat dihubungi: " . $e->getMessage() . "\n";
}

echo "Client release: ketahanan rate limit\n";
$rateLimited = new ReflectionMethod(ClientReleaseService::class, 'isRateLimited');
$rateLimited->setAccessible(true);
check('403 dengan sisa kuota 0 dianggap rate limit', $rateLimited->invoke(null, ['status' => 403, 'body' => '{}', 'headers' => ['x-ratelimit-remaining' => '0']]));
check('403 dengan pesan rate limit dianggap rate limit', $rateLimited->invoke(null, ['status' => 403, 'body' => '{"message":"API rate limit exceeded"}', 'headers' => []]));
check('429 dianggap rate limit', $rateLimited->invoke(null, ['status' => 429, 'body' => '{}', 'headers' => []]));
check('403 biasa bukan rate limit', !$rateLimited->invoke(null, ['status' => 403, 'body' => 'forbidden', 'headers' => []]));
check('401 bukan rate limit', !$rateLimited->invoke(null, ['status' => 401, 'body' => 'bad credentials', 'headers' => []]));
$rateMessage = new ReflectionMethod(ClientReleaseService::class, 'rateLimitMessage');
$rateMessage->setAccessible(true);
$message = (string) $rateMessage->invoke(null, time() + 600);
check('pesan rate limit memuat jam coba lagi', str_contains($message, 'WIB'), $message);
check('pesan rate limit memuat menit tunggu', str_contains($message, '10 menit'), $message);
check('pesan rate limit menyarankan token', str_contains($message, 'SIMAD_GITHUB_TOKEN'), $message);

$atomAuthor = new ReflectionMethod(ClientReleaseService::class, 'assertTrustedAtomAuthor');
$atomAuthor->setAccessible(true);
$officialAtom = simplexml_load_string('<feed xmlns="http://www.w3.org/2005/Atom"><entry><author><name></name><email>ibnuhasan3@gmail.com</email></author></entry></feed>');
$foreignAtom = simplexml_load_string('<feed xmlns="http://www.w3.org/2005/Atom"><entry><author><name>orang lain</name><email>evil@example.com</email></author></entry></feed>');
$atomOk = true;
try {
    $atomAuthor->invoke(null, $officialAtom->entry[0]);
} catch (Throwable $e) {
    $atomOk = false;
}
check('penulis Atom resmi diterima', $atomOk);
$atomRejected = false;
try {
    $atomAuthor->invoke(null, $foreignAtom->entry[0]);
} catch (ClientReleaseException $e) {
    $atomRejected = str_contains($e->getMessage(), 'identitas penulis');
}
check('penulis Atom asing ditolak', $atomRejected);

echo "Client release: rilis tersimpan konsisten\n";
try {
    $row = App\Core\Database::fetch(
        "SELECT r.id, r.version, r.status, r.source_commit, f.checksum_sha256, f.file_path
         FROM software_releases r JOIN release_files f ON f.release_id = r.id
         WHERE r.source_commit IS NOT NULL AND r.deleted_at IS NULL
         ORDER BY r.id DESC LIMIT 1"
    );
    if ($row) {
        $absolute = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, (string) $row['file_path']);
        check('arsip rilis tersimpan', is_file($absolute));
        check('checksum arsip cocok', is_file($absolute) && hash_file('sha256', $absolute) === (string) $row['checksum_sha256']);
        check('commit sumber tersimpan', (bool) preg_match('/^[0-9a-f]{40}$/', (string) $row['source_commit']));
        check('rilis sumber langsung terpublikasi', $row['status'] === 'published', (string) $row['status']);
    } else {
        echo "  SKIP belum ada rilis dari sumber resmi\n";
    }
} catch (Throwable $e) {
    check('rilis tersimpan konsisten', false, $e->getMessage());
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
