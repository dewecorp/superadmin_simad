<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use ZipArchive;

/**
 * Menghubungkan halaman "Rilis & Update" dengan sumber rilis resmi SIMAD.
 *
 * Alur:
 * - sumber repositori, cabang, dan identitas penulis dikunci di config;
 * - hanya commit terbaru pada cabang resmi oleh penulis tepercaya yang dikenali;
 * - arsip diunduh dari host resmi yang dipatok ke commit tersebut;
 * - arsip divalidasi (path aman, tanpa symlink, isi wajib lengkap) sebelum
 *   disimpan sebagai rilis, dihitung SHA-256, dan ditandatangani Ed25519;
 * - rilis langsung dipublikasikan dan dibuka untuk instalasi aktif agar SIMAD
 *   dapat memperbarui secara daring melalui API lisensi.
 *
 * Tidak ada kode dari arsip yang dijalankan di server ini.
 */
final class ClientReleaseService
{
    private const CACHE_FILE = 'client_release_check.json';
    private const CACHE_SECONDS = 300;

    private static ?array $config = null;

    public static function config(): array
    {
        if (self::$config !== null) {
            return self::$config;
        }
        $path = SBM_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'client_release.php';
        $config = is_file($path) ? require $path : [];
        self::$config = is_array($config) ? $config : [];
        return self::$config;
    }

    /**
     * Periksa rilis terbaru pada sumber resmi.
     *
     * @return array{ok:bool,message:string,latest:?array,imported:?array,available:bool,cached:bool,checked_at:string}
     */
    public static function check(bool $fresh = false): array
    {
        $cache = self::readCache();
        if (!$fresh && $cache !== null && !empty($cache['checked_at_unix'])
            && (int) $cache['checked_at_unix'] > time() - self::CACHE_SECONDS) {
            $cache['cached'] = true;
            return $cache;
        }

        try {
            $latest = self::latestCommit();
            $imported = self::findImported($latest['sha']);
            $result = [
                'ok' => true,
                'message' => $imported ? 'Rilis terbaru pada sumber resmi sudah diterbitkan.' : 'Rilis baru tersedia pada sumber resmi.',
                'latest' => $latest,
                'imported' => $imported,
                'available' => $imported === null,
                'cached' => false,
                'checked_at' => date(DATE_ATOM),
                'checked_at_unix' => time(),
            ];
        } catch (Throwable $e) {
            $result = [
                'ok' => false,
                'message' => $e->getMessage(),
                'latest' => $cache['latest'] ?? null,
                'imported' => $cache['imported'] ?? null,
                'available' => false,
                'cached' => $cache !== null,
                'checked_at' => date(DATE_ATOM),
                'checked_at_unix' => time(),
            ];
        }

        self::writeCache($result);
        return $result;
    }

    public static function clearCache(): void
    {
        $path = self::privatePath(self::CACHE_FILE);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Terbitkan commit sumber menjadi rilis daring.
     *
     * @return array{already:bool,release_id:int,version:string,deployments:int,sha:string}
     */
    public static function import(string $sha, ?int $adminId = null): array
    {
        $sha = strtolower(trim($sha));
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
            throw new ClientReleaseException('Commit rilis tidak valid.');
        }
        if (!class_exists(ZipArchive::class)) {
            throw new ClientReleaseException('Ekstensi ZIP belum aktif di server.');
        }
        if (!function_exists('curl_init')) {
            throw new ClientReleaseException('Ekstensi cURL belum aktif di server.');
        }

        // Jangan pernah memercayai commit dari input pengguna: cocokkan dengan
        // commit resmi terbaru yang baru saja divalidasi.
        $latest = self::latestCommit();
        if (!hash_equals($latest['sha'], $sha)) {
            throw new ClientReleaseException('Rilis sumber berubah. Periksa ulang sebelum menerbitkan.');
        }

        $existing = self::findImported($sha);
        if ($existing !== null) {
            return [
                'already' => true,
                'release_id' => (int) $existing['id'],
                'version' => (string) $existing['version'],
                'deployments' => 0,
                'sha' => $sha,
            ];
        }

        $temp = self::tempPath();
        try {
            self::downloadArchive($sha, $temp);
            self::validateArchive($temp);

            $version = (string) $latest['version'];
            $duplicate = Database::value("SELECT COUNT(*) FROM software_releases WHERE version = ?", [$version]);
            if ((int) $duplicate > 0) {
                throw new ClientReleaseException('Versi ' . $version . ' sudah ada dengan sumber berbeda. Periksa data rilis lama.');
            }

            $directory = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'releases'
                . DIRECTORY_SEPARATOR . $version;
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new ClientReleaseException('Folder penyimpanan rilis tidak dapat dibuat.');
            }
            $fileName = 'simad-' . $version . '-' . $latest['short'] . '.zip';
            $absolute = $directory . DIRECTORY_SEPARATOR . $fileName;
            if (!copy($temp, $absolute)) {
                throw new ClientReleaseException('Arsip rilis gagal disimpan.');
            }
            @chmod($absolute, 0640);

            $checksum = hash_file('sha256', $absolute);
            if (!is_string($checksum) || strlen($checksum) !== 64) {
                @unlink($absolute);
                throw new ClientReleaseException('Checksum rilis tidak dapat dihitung.');
            }
            $signature = SigningService::signFile($absolute, SigningService::RELEASE);
            $keyId = SigningService::keyId(SigningService::RELEASE);
            $absoluteSize = (int) (filesize($absolute) ?: 0);
            $relativePath = 'releases/' . $version . '/' . $fileName;
            $now = date('Y-m-d H:i:s');
            $releaseDate = (string) date('Y-m-d', strtotime($latest['date']));
            $name = mb_substr((string) $latest['subject'], 0, 150);

            try {
                $releaseId = Database::transaction(function () use (
                    $latest, $checksum, $signature, $keyId, $now, $releaseDate, $name,
                    $relativePath, $absoluteSize, $fileName, $adminId
                ): int {
                    $releaseId = Database::insert('software_releases', [
                        'version' => (string) $latest['version'],
                        'name' => $name,
                        'channel' => 'stable',
                        'release_date' => $releaseDate,
                        'description' => mb_substr((string) $latest['message'], 0, 5000),
                        'changelog' => mb_substr((string) $latest['message'], 0, 5000),
                        'bug_fixes' => null,
                        'new_features' => null,
                        'database_changes' => null,
                        'min_version' => null,
                        'min_php_version' => null,
                        'is_mandatory' => 0,
                        'signature' => $signature,
                        'signature_algorithm' => 'ed25519',
                        'signing_key_id' => $keyId,
                        'signed_at' => $now,
                        'archive_path' => $relativePath,
                        'source_repository' => (string) (self::config()['repository'] ?? ''),
                        'source_branch' => (string) (self::config()['branch'] ?? ''),
                        'source_commit' => (string) $latest['sha'],
                        'status' => 'published',
                        'created_by' => $adminId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    Database::insert('release_files', [
                        'release_id' => $releaseId,
                        'file_name' => $fileName,
                        'file_path' => $relativePath,
                        'file_size' => $absoluteSize,
                        'checksum_sha256' => $checksum,
                        'signature' => $signature,
                        'signature_algorithm' => 'ed25519',
                        'signing_key_id' => $keyId,
                        'signed_at' => $now,
                        'mime_type' => 'application/zip',
                        'created_at' => $now,
                    ]);
                    return $releaseId;
                });
            } catch (Throwable $e) {
                @unlink($absolute);
                throw $e;
            }

            $deployments = self::openForInstallations($releaseId, (string) $latest['version']);
            self::clearCache();

            return [
                'already' => false,
                'release_id' => $releaseId,
                'version' => (string) $latest['version'],
                'deployments' => $deployments,
                'sha' => $sha,
            ];
        } catch (ClientReleaseException $e) {
            throw $e;
        } catch (Throwable $e) {
            error_log('Client release import failed: ' . $e->getMessage());
            throw new ClientReleaseException('Rilis gagal diterbitkan. Periksa log server lalu coba lagi.');
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    private static function findImported(string $sha): ?array
    {
        try {
            $row = Database::fetch(
                "SELECT id, version, status, created_at FROM software_releases
                 WHERE source_commit = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1",
                [$sha]
            );
        } catch (Throwable) {
            return null;
        }
        return $row ?: null;
    }

    private static function openForInstallations(int $releaseId, string $version): int
    {
        $installations = Database::fetchAll(
            "SELECT id FROM installations WHERE deleted_at IS NULL AND status = 'active'"
        );
        $created = 0;
        $now = date('Y-m-d H:i:s');
        foreach ($installations as $installation) {
            $exists = Database::value(
                'SELECT COUNT(*) FROM update_deployments WHERE release_id = ? AND installation_id = ?',
                [$releaseId, (int) $installation['id']]
            );
            if ((int) $exists > 0) {
                continue;
            }
            $license = Database::fetch(
                'SELECT id FROM licenses WHERE installation_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1',
                [(int) $installation['id']]
            );
            Database::insert('update_deployments', [
                'release_id' => $releaseId,
                'installation_id' => (int) $installation['id'],
                'license_id' => $license ? (int) $license['id'] : null,
                'status' => 'pending',
                'target_version' => $version,
                'attempt_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $created++;
        }
        return $created;
    }

    /**
     * @return array{sha:string,short:string,version:string,date:string,message:string,subject:string}
     */
    private static function latestCommit(): array
    {
        $config = self::config();
        $repo = (string) ($config['repository'] ?? '');
        if (!preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', $repo)) {
            throw new ClientReleaseException('Sumber rilis belum dikonfigurasi dengan benar.');
        }
        $branch = (string) ($config['branch'] ?? 'main');
        if (!preg_match('/^[A-Za-z0-9._\/-]{1,100}$/', $branch) || str_contains($branch, '..')) {
            throw new ClientReleaseException('Cabang rilis tidak valid.');
        }

        $data = self::apiJson('/repos/' . $repo . '/commits/' . rawurlencode($branch));
        $sha = strtolower((string) ($data['sha'] ?? ''));
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
            throw new ClientReleaseException('Data rilis dari sumber resmi tidak valid.');
        }
        self::assertTrustedAuthor($data);

        $committedAt = (string) ($data['commit']['committer']['date'] ?? $data['commit']['author']['date'] ?? '');
        $when = self::jakarta($committedAt);
        $message = trim((string) ($data['commit']['message'] ?? ''));
        $subject = trim((string) strtok($message, "\r\n"));
        if ($subject === '') {
            $subject = 'Pembaruan SIMAD ' . $when->format('YmdHis');
        }

        return [
            'sha' => $sha,
            'short' => substr($sha, 0, 7),
            'version' => $when->format('YmdHis'),
            'date' => $when->format('Y-m-d H:i:s'),
            'message' => $message,
            'subject' => mb_substr($subject, 0, 150),
        ];
    }

    private static function assertTrustedAuthor(array $data): void
    {
        $config = self::config();
        $allowedAuthors = array_map('strtolower', (array) ($config['allowed_authors'] ?? []));
        $allowedEmails = array_map('strtolower', (array) ($config['allowed_author_emails'] ?? []));
        if ($allowedAuthors === [] && $allowedEmails === []) {
            return;
        }

        $logins = [
            strtolower((string) ($data['author']['login'] ?? '')),
            strtolower((string) ($data['committer']['login'] ?? '')),
        ];
        $names = [
            strtolower((string) ($data['commit']['author']['name'] ?? '')),
            strtolower((string) ($data['commit']['committer']['name'] ?? '')),
        ];
        $emails = [
            strtolower((string) ($data['commit']['author']['email'] ?? '')),
            strtolower((string) ($data['commit']['committer']['email'] ?? '')),
        ];

        $trusted = array_intersect($logins, $allowedAuthors) !== []
            || array_intersect($names, $allowedAuthors) !== []
            || array_intersect($emails, $allowedEmails) !== [];
        if (!$trusted) {
            error_log('Client release rejected untrusted author: ' . implode(', ', array_filter($logins + $names)));
            throw new ClientReleaseException('Rilis ditolak karena identitas penulis tidak dikenali.');
        }
    }

    private static function downloadArchive(string $sha, string $destination): void
    {
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
            throw new ClientReleaseException('Versi rilis tidak valid.');
        }
        $config = self::config();
        $repo = (string) ($config['repository'] ?? '');
        $url = rtrim((string) ($config['archive_base'] ?? 'https://codeload.github.com'), '/')
            . '/' . $repo . '/zip/' . $sha;
        $bytes = self::httpGet($url, (int) ($config['max_archive_bytes'] ?? 100 * 1024 * 1024), ['Accept: application/zip']);
        if ($bytes === '') {
            throw new ClientReleaseException('Arsip rilis kosong.');
        }
        if (file_put_contents($destination, $bytes, LOCK_EX) !== strlen($bytes)) {
            throw new ClientReleaseException('Arsip rilis gagal disimpan sementara.');
        }
    }

    private static function validateArchive(string $path): void
    {
        $config = self::config();
        $maxFiles = max(1, (int) ($config['max_files'] ?? 6000));
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new ClientReleaseException('Arsip rilis tidak dapat dibuka.');
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > $maxFiles) {
                throw new ClientReleaseException('Jumlah berkas dalam arsip rilis tidak wajar.');
            }
            $prefix = null;
            $seen = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->getNameIndex($i);
                if (!is_string($entry) || $entry === '') {
                    continue;
                }
                $entry = str_replace('\\', '/', $entry);
                if (str_ends_with($entry, '/')) {
                    continue;
                }
                if (str_starts_with($entry, '/') || preg_match('~^[A-Za-z]:~', $entry) || str_contains($entry, "\0")) {
                    throw new ClientReleaseException('Arsip rilis mengandung path tidak aman.');
                }
                $slash = strpos($entry, '/');
                if ($slash === false || $slash === 0) {
                    throw new ClientReleaseException('Struktur arsip rilis tidak valid.');
                }
                $entryPrefix = substr($entry, 0, $slash);
                if ($prefix === null) {
                    $prefix = $entryPrefix;
                } elseif ($prefix !== $entryPrefix) {
                    throw new ClientReleaseException('Struktur arsip rilis tidak valid.');
                }
                $relative = substr($entry, $slash + 1);
                if ($relative === '' || !self::isSafeRelativePath($relative)) {
                    throw new ClientReleaseException('Arsip rilis mengandung path tidak aman.');
                }

                $external = 0;
                $attributes = 0;
                if ($zip->getExternalAttributesName($entry, $external, $attributes)) {
                    $type = ($attributes >> 16) & 0170000;
                    if ($type === 0120000) {
                        throw new ClientReleaseException('Arsip rilis mengandung symlink dan ditolak.');
                    }
                }
                $seen[strtolower($relative)] = true;
            }

            foreach ((array) ($config['required_entries'] ?? []) as $required) {
                $required = strtolower(str_replace('\\', '/', trim((string) $required)));
                if ($required !== '' && !isset($seen[$required])) {
                    throw new ClientReleaseException('Arsip rilis bukan paket SIMAD yang lengkap.');
                }
            }
        } finally {
            $zip->close();
        }
    }

    private static function isSafeRelativePath(string $path): bool
    {
        if ($path === '' || strlen($path) > 260 || str_contains($path, "\0") || str_contains($path, '\\')) {
            return false;
        }
        if (str_starts_with($path, '/') || preg_match('~^[A-Za-z]:~', $path)) {
            return false;
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }
        return true;
    }

    private static function jakarta(string $date): DateTimeImmutable
    {
        try {
            $value = new DateTimeImmutable($date);
        } catch (Throwable) {
            $value = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        }
        return $value->setTimezone(new DateTimeZone('Asia/Jakarta'));
    }

    private static function apiJson(string $path): array
    {
        $config = self::config();
        $base = rtrim((string) ($config['api_base'] ?? 'https://api.github.com'), '/');
        $body = self::httpGet($base . $path, 2 * 1024 * 1024, [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
        ]);
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new ClientReleaseException('Respons sumber rilis tidak valid.');
        }
        if (isset($data['message'])) {
            error_log('Client release API error: ' . (string) $data['message']);
            throw new ClientReleaseException('Sumber rilis resmi sedang tidak dapat diakses.');
        }
        return $data;
    }

    private static function httpGet(string $url, int $maxBytes, array $headers = []): string
    {
        $config = self::config();
        $parts = parse_url($url);
        $allowedHosts = array_map('strtolower', (array) ($config['allowed_hosts'] ?? []));
        if (!is_array($parts)) {
            throw new ClientReleaseException('Alamat sumber rilis tidak diizinkan.');
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || !in_array($host, $allowedHosts, true)) {
            throw new ClientReleaseException('Alamat sumber rilis tidak diizinkan.');
        }

        $body = '';
        $sizeExceeded = false;
        $handle = curl_init($url);
        if ($handle === false) {
            throw new ClientReleaseException('Koneksi ke sumber rilis tidak dapat dibuat.');
        }
        $options = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'SIMAD-Release-Sync/1.0',
            CURLOPT_HTTPHEADER => array_merge(['Cache-Control: no-cache'], $headers),
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, &$sizeExceeded, $maxBytes): int {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $sizeExceeded = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        if (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        curl_setopt_array($handle, $options);
        $ok = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($sizeExceeded) {
            throw new ClientReleaseException('Data rilis melebihi batas ukuran.');
        }
        if ($ok === false) {
            error_log('Client release HTTP error: ' . $error);
            throw new ClientReleaseException('Sumber rilis resmi tidak dapat dihubungi.');
        }
        if ($status !== 200) {
            error_log('Client release HTTP status: ' . $status . ' for ' . $url);
            throw new ClientReleaseException('Sumber rilis resmi menolak permintaan.');
        }
        return $body;
    }

    private static function privatePath(string $file): string
    {
        return SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . $file;
    }

    private static function tempPath(): string
    {
        $directory = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new ClientReleaseException('Folder sementara rilis tidak dapat dibuat.');
        }
        return $directory . DIRECTORY_SEPARATOR . 'client-release-' . bin2hex(random_bytes(8)) . '.zip';
    }

    private static function readCache(): ?array
    {
        $path = self::privatePath(self::CACHE_FILE);
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    private static function writeCache(array $data): void
    {
        $path = self::privatePath(self::CACHE_FILE);
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            return;
        }
        @file_put_contents($path, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
