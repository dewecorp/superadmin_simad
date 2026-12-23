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
    private const META_FILE = 'client_release_meta.json';
    private const SYNC_LOCK_FILE = 'client_release_sync.lock';
    private const SYNC_LOG_FILE = 'release-sync.log';
    private const PROGRESS_PREFIX = 'client_release_progress_';
    private const PROGRESS_TTL = 1800;
    private const CACHE_SECONDS = 300;
    private const RATE_LIMIT_FALLBACK_SECONDS = 3600;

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
     * @return array{ok:bool,message:string,latest:?array,imported:?array,available:bool,cached:bool,stale:bool,checked_at:string}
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
                'stale' => false,
                'checked_at' => date(DATE_ATOM),
                'checked_at_unix' => time(),
            ];
        } catch (Throwable $e) {
            // Gangguan sesaat (rate limit / outage) tidak boleh mengosongkan
            // halaman. Tampilkan data terakhir yang sudah tervalidasi.
            if (is_array($cache['latest'] ?? null) && $cache['latest'] !== []) {
                $result = self::staleResult($cache, $e->getMessage());
            } else {
                $result = [
                    'ok' => false,
                    'message' => $e->getMessage(),
                    'latest' => null,
                    'imported' => null,
                    'available' => false,
                    'cached' => false,
                    'stale' => false,
                    'checked_at' => date(DATE_ATOM),
                    'checked_at_unix' => time(),
                ];
            }
        }

        self::writeCache($result);
        return $result;
    }

    /**
     * Data terakhir yang valid, dipakai saat sumber sedang tidak bisa dihubungi.
     */
    private static function staleResult(array $cache, string $reason): array
    {
        try {
            $latest = self::normalizeLatest((array) ($cache['latest'] ?? []));
        } catch (Throwable) {
            return [
                'ok' => false,
                'message' => $reason,
                'latest' => null,
                'imported' => null,
                'available' => false,
                'cached' => false,
                'stale' => false,
                'checked_at' => date(DATE_ATOM),
                'checked_at_unix' => time(),
            ];
        }
        $imported = self::findImported($latest['sha']);
        return [
            'ok' => true,
            'message' => 'Menampilkan data terakhir. ' . $reason,
            'latest' => $latest,
            'imported' => $imported,
            'available' => $imported === null,
            'cached' => true,
            'stale' => true,
            'checked_at' => date(DATE_ATOM),
            'checked_at_unix' => time(),
        ];
    }

    public static function clearCache(): void
    {
        $path = self::privatePath(self::CACHE_FILE);
        if (is_file($path)) {
            @unlink($path);
        }
        // Pemeriksaan manual boleh mencoba sekali lagi, tetapi ETag dan data
        // commit terakhir dipertahankan agar kuota tetap hemat.
        $meta = self::readMeta();
        if (array_key_exists('rate_limited_until', $meta)) {
            $meta['rate_limited_until'] = null;
            $metaPath = self::privatePath(self::META_FILE);
            $json = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (is_string($json)) {
                @file_put_contents($metaPath, $json, LOCK_EX);
            }
        }
    }

    /**
     * Sinkronisasi otomatis: periksa sumber resmi, terbitkan commit baru,
     * lalu pastikan semua instalasi aktif memiliki deployment untuk rilis
     * terbaru. Aman dipanggil berulang oleh cron.
     *
     * @return array{ok:bool,action:string,message:string,latest:?array,imported:?array,deployments:int,skipped:bool}
     */
    public static function syncLatest(?int $adminId = null): array
    {
        $lock = self::acquireSyncLock();
        if ($lock === null) {
            return [
                'ok' => true,
                'action' => 'skipped',
                'message' => 'Sinkronisasi rilis lain sedang berjalan.',
                'latest' => null,
                'imported' => null,
                'deployments' => 0,
                'skipped' => true,
            ];
        }

        try {
            $source = self::check(true);
            if (empty($source['ok'])) {
                $message = (string) ($source['message'] ?? 'Sumber rilis resmi belum dapat diperiksa.');
                self::writeSyncLog(['event' => 'check_failed', 'message' => $message]);
                return [
                    'ok' => false,
                    'action' => 'check_failed',
                    'message' => $message,
                    'latest' => $source['latest'] ?? null,
                    'imported' => null,
                    'deployments' => 0,
                    'skipped' => false,
                ];
            }

            $latest = is_array($source['latest'] ?? null) ? $source['latest'] : null;
            $imported = is_array($source['imported'] ?? null) ? $source['imported'] : null;
            $action = 'up_to_date';
            $deployments = 0;
            $message = 'Rilis terbaru pada sumber resmi sudah diterbitkan.';

            if ($latest !== null && !empty($source['available'])) {
                $sha = strtolower((string) ($latest['sha'] ?? ''));
                if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
                    $message = 'Commit rilis dari sumber resmi tidak valid.';
                    self::writeSyncLog(['event' => 'invalid_sha', 'sha' => $sha]);
                    return [
                        'ok' => false,
                        'action' => 'invalid_sha',
                        'message' => $message,
                        'latest' => $latest,
                        'imported' => null,
                        'deployments' => 0,
                        'skipped' => false,
                    ];
                }
                try {
                    $result = self::import($sha, $adminId);
                    $imported = [
                        'id' => (int) $result['release_id'],
                        'version' => (string) $result['version'],
                    ];
                    $deployments = (int) ($result['deployments'] ?? 0);
                    $action = !empty($result['already']) ? 'already' : 'imported';
                    $message = $action === 'imported'
                        ? 'Rilis v' . $result['version'] . ' diterbitkan otomatis.'
                        : 'Rilis v' . $result['version'] . ' sudah diterbitkan.';
                } catch (ClientReleaseException $e) {
                    $message = $e->getMessage();
                    self::writeReleaseErrorLog($e, [
                        'event' => 'auto_sync_import_failed',
                        'sha' => $sha,
                    ]);
                    self::writeSyncLog([
                        'event' => 'import_failed',
                        'sha' => $sha,
                        'message' => $message,
                    ]);
                    return [
                        'ok' => false,
                        'action' => 'import_failed',
                        'message' => $message,
                        'latest' => $latest,
                        'imported' => null,
                        'deployments' => 0,
                        'skipped' => false,
                    ];
                } catch (Throwable $e) {
                    self::writeReleaseErrorLog($e, ['event' => 'auto_sync_import', 'sha' => $sha]);
                    $message = 'Rilis gagal diterbitkan otomatis. Detail tersimpan di storage/logs/release-error.log.';
                    self::writeSyncLog([
                        'event' => 'import_error',
                        'sha' => $sha,
                        'message' => $e->getMessage(),
                    ]);
                    return [
                        'ok' => false,
                        'action' => 'import_error',
                        'message' => $message,
                        'latest' => $latest,
                        'imported' => null,
                        'deployments' => 0,
                        'skipped' => false,
                    ];
                }
            }

            if (is_array($imported) && !empty($imported['id']) && !empty($imported['version'])) {
                // Instalasi aktif yang baru dibuat setelah rilis diterbitkan
                // tetap harus mendapat deployment walaupun tidak ada commit baru.
                $deployments += self::ensureDeploymentsForRelease(
                    (int) $imported['id'],
                    (string) $imported['version']
                );
            }

            self::writeSyncLog([
                'event' => $action,
                'version' => $imported['version'] ?? ($latest['version'] ?? null),
                'sha' => $latest['sha'] ?? null,
                'deployments' => $deployments,
            ]);

            return [
                'ok' => true,
                'action' => $action,
                'message' => $message,
                'latest' => $latest,
                'imported' => $imported,
                'deployments' => $deployments,
                'skipped' => false,
            ];
        } finally {
            self::releaseSyncLock($lock);
        }
    }

    /**
     * Pastikan seluruh instalasi aktif memiliki baris deployment untuk rilis.
     * Baris yang sudah ada tidak diduplikasi.
     */
    public static function ensureDeploymentsForRelease(int $releaseId, string $version): int
    {
        if ($releaseId <= 0 || $version === '') {
            return 0;
        }
        return self::openForInstallations($releaseId, $version);
    }

    /**
     * @return resource|null
     */
    private static function acquireSyncLock()
    {
        $path = self::privatePath(self::SYNC_LOCK_FILE);
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return null;
        }
        $handle = @fopen($path, 'c+');
        if ($handle === false) {
            return null;
        }
        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return null;
        }
        ftruncate($handle, 0);
        fwrite($handle, (string) getmypid());
        fflush($handle);
        return $handle;
    }

    /**
     * @param resource $handle
     */
    private static function releaseSyncLock($handle): void
    {
        @flock($handle, LOCK_UN);
        fclose($handle);
    }

    /**
     * Log detail rilis ke storage/logs agar error hosting tidak hilang di UI.
     * File ini sengaja terpisah dari error_log PHP karena shared hosting sering
     * menyembunyikan atau mengarahkan error_log ke lokasi yang tidak diketahui.
     */
    public static function writeReleaseErrorLog(Throwable $e, array $context = []): void
    {
        $directory = SBM_STORAGE . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }
        $entry = array_merge([
            'time' => date(DATE_ATOM),
            'type' => get_class($e),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
            'php_version' => PHP_VERSION,
            'sapi' => PHP_SAPI,
        ], $context);
        $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($line)) {
            @file_put_contents($directory . DIRECTORY_SEPARATOR . 'release-error.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
        error_log('[SIMAD RELEASE] ' . $e->getMessage());
    }

    public static function recordReleaseError(string $message, array $context = []): void
    {
        self::writeReleaseErrorLog(new \RuntimeException($message), $context);
    }

    public static function releaseErrorLogPath(): string
    {
        return SBM_STORAGE . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'release-error.log';
    }

    /**
     * @return array{path:string,relative:string,exists:bool,writable:bool,size:int,entries:array<int,array<string,mixed>>}
     */
    public static function releaseErrorLogInfo(int $limit = 30): array
    {
        $path = self::releaseErrorLogPath();
        $exists = is_file($path);
        $entries = [];
        if ($exists) {
            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines)) {
                foreach (array_slice($lines, -$limit) as $line) {
                    $decoded = json_decode($line, true);
                    $entries[] = is_array($decoded)
                        ? $decoded
                        : ['time' => '', 'event' => 'raw', 'type' => 'Log', 'message' => (string) $line];
                }
                $entries = array_reverse($entries);
            }
        }
        return [
            'path' => $path,
            'relative' => 'storage/logs/release-error.log',
            'exists' => $exists,
            'writable' => $exists ? is_writable($path) : is_writable(dirname($path)),
            'size' => $exists ? (int) (@filesize($path) ?: 0) : 0,
            'entries' => $entries,
        ];
    }

    private static function writeSyncLog(array $entry): void
    {
        $directory = SBM_STORAGE . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return;
        }
        $line = json_encode(array_merge(['time' => date(DATE_ATOM)], $entry), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($line)) {
            @file_put_contents(
                $directory . DIRECTORY_SEPARATOR . self::SYNC_LOG_FILE,
                $line . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        }
    }

    /**
     * Terbitkan commit sumber menjadi rilis daring.
     *
     * @return array{already:bool,release_id:int,version:string,deployments:int,sha:string}
     */
    public static function import(string $sha, ?int $adminId = null, ?string $progressId = null): array
    {
        $sha = strtolower(trim($sha));
        self::reportProgress($progressId, $adminId, 'validate', 'Memvalidasi permintaan rilis...', 5);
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
        self::reportProgress($progressId, $adminId, 'validate', 'Memeriksa commit resmi terbaru...', 10);
        $latest = self::latestCommitForImport();
        if (!hash_equals($latest['sha'], $sha)) {
            throw new ClientReleaseException('Rilis sumber berubah. Periksa ulang sebelum menerbitkan.');
        }

        $existing = self::findImported($sha);
        if ($existing !== null) {
            self::reportProgress($progressId, $adminId, 'done', 'Rilis v' . $existing['version'] . ' sudah tersedia.', 100, 'done', [
                'result' => [
                    'already' => true,
                    'release_id' => (int) $existing['id'],
                    'version' => (string) $existing['version'],
                    'deployments' => 0,
                ],
            ]);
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
            self::reportProgress($progressId, $adminId, 'download', 'Mengunduh arsip rilis v' . $latest['version'] . '...', 12);
            self::downloadArchive($sha, $temp, $progressId, $adminId);
            self::reportProgress($progressId, $adminId, 'verify', 'Memvalidasi isi arsip rilis...', 55);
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

            self::reportProgress($progressId, $adminId, 'integrity', 'Menghitung checksum SHA-256 & tanda tangan Ed25519...', 68);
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

            self::reportProgress($progressId, $adminId, 'save', 'Menyimpan rilis & paket ke database...', 82);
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

            self::reportProgress($progressId, $adminId, 'open', 'Membuka pembaruan untuk instalasi aktif...', 92);
            $deployments = self::openForInstallations($releaseId, (string) $latest['version']);
            self::clearCache();
            self::reportProgress($progressId, $adminId, 'done', 'Rilis v' . $latest['version'] . ' berhasil diterbitkan.', 100, 'done', [
                'result' => [
                    'already' => false,
                    'release_id' => $releaseId,
                    'version' => (string) $latest['version'],
                    'deployments' => $deployments,
                ],
            ]);

            return [
                'already' => false,
                'release_id' => $releaseId,
                'version' => (string) $latest['version'],
                'deployments' => $deployments,
                'sha' => $sha,
            ];
        } catch (ClientReleaseException $e) {
            $progress = $progressId !== null ? self::readProgress($progressId) : null;
            self::writeReleaseErrorLog($e, [
                'event' => 'release_import_failed',
                'sha' => $sha,
                'admin_id' => $adminId,
                'stage' => $progress['stage'] ?? null,
                'percent' => $progress['percent'] ?? null,
            ]);
            throw $e;
        } catch (Throwable $e) {
            self::writeReleaseErrorLog($e, [
                'event' => 'release_import_exception',
                'sha' => $sha,
                'admin_id' => $adminId,
            ]);
            throw new ClientReleaseException('Rilis gagal diterbitkan. Detail tersimpan di storage/logs/release-error.log.');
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
     * Ambil commit terbaru dari feed Atom publik (tanpa kuota API). API
     * GitHub hanya dipakai sebagai fallback bila feed tidak terbaca.
     *
     * @return array{sha:string,short:string,version:string,date:string,message:string,subject:string,source:string}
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

        try {
            return self::latestCommitFromAtom($repo, $branch, 'Sumber rilis resmi sedang tidak dapat diakses.');
        } catch (ClientReleaseException $e) {
            error_log('Client release atom primary unavailable: ' . $e->getMessage());
        }

        $meta = self::readMeta();
        $blockedUntil = (int) ($meta['rate_limited_until'] ?? 0);
        if ($blockedUntil > time()) {
            if (is_array($meta['latest'] ?? null) && $meta['latest'] !== []) {
                return self::normalizeLatest($meta['latest']);
            }
            throw new ClientReleaseException(self::rateLimitMessage($blockedUntil));
        }

        $headers = [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
        ];
        $token = self::githubToken();
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        // Conditional request: balasan 304 tidak dihitung sebagai pemakaian
        // rate limit, jadi polling rutin nyaris tidak memakan kuota.
        $hasEtag = !empty($meta['etag']) && is_array($meta['latest'] ?? null) && $meta['latest'] !== [];
        if ($hasEtag) {
            $headers[] = 'If-None-Match: ' . (string) $meta['etag'];
        }

        $base = rtrim((string) ($config['api_base'] ?? 'https://api.github.com'), '/');
        $url = $base . '/repos/' . $repo . '/commits/' . rawurlencode($branch);
        $response = self::httpRequest($url, 2 * 1024 * 1024, $headers, 20);

        if ((int) $response['status'] === 304 && $hasEtag) {
            return self::normalizeLatest((array) $meta['latest']);
        }

        if ((int) $response['status'] === 200) {
            $data = json_decode($response['body'], true);
            if (!is_array($data)) {
                throw new ClientReleaseException('Respons sumber rilis tidak valid.');
            }
            if (isset($data['message'])) {
                error_log('Client release API error: ' . (string) $data['message']);
                throw new ClientReleaseException('Sumber rilis resmi sedang tidak dapat diakses.');
            }
            $latest = self::latestFromCommitData($data);
            self::updateMeta([
                'etag' => $response['headers']['etag'] ?? null,
                'latest' => $latest,
                'rate_limited_until' => null,
            ]);
            return $latest;
        }

        if ((int) $response['status'] === 401) {
            throw new ClientReleaseException('Token GitHub ditolak. Periksa environment SIMAD_GITHUB_TOKEN.');
        }
        if ((int) $response['status'] === 404) {
            throw new ClientReleaseException('Repositori atau cabang rilis tidak ditemukan pada sumber resmi.');
        }

        if (self::isRateLimited($response)) {
            $reset = (int) ($response['headers']['x-ratelimit-reset'] ?? 0);
            if ($reset <= time()) {
                $reset = time() + self::RATE_LIMIT_FALLBACK_SECONDS;
            }
            self::updateMeta(['rate_limited_until' => $reset]);
            error_log('Client release GitHub rate limit reached; reset ' . $reset);
            if (is_array($meta['latest'] ?? null) && $meta['latest'] !== []) {
                return self::normalizeLatest($meta['latest']);
            }
            throw new ClientReleaseException(self::rateLimitMessage($reset));
        }

        error_log('Client release HTTP status: ' . $response['status'] . ' for ' . $url);
        throw new ClientReleaseException('Sumber rilis resmi menolak permintaan (HTTP ' . (int) $response['status'] . ').');
    }

    private static function latestFromCommitData(array $data): array
    {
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
            'source' => 'api',
        ];
    }

    /**
     * Fallback bebas rate limit API: feed Atom publik.
     * Repositori tetap dikunci di config dan arsip dipatok ke SHA feed ini.
     */
    private static function latestCommitFromAtom(string $repo, string $branch, string $reason): array
    {
        if (!function_exists('simplexml_load_string')) {
            throw new ClientReleaseException($reason);
        }
        $config = self::config();
        $base = rtrim((string) ($config['web_base'] ?? 'https://github.com'), '/');
        $url = $base . '/' . $repo . '/commits/' . rawurlencode($branch) . '.atom';
        $response = self::httpRequest($url, 2 * 1024 * 1024, ['Accept: application/atom+xml'], 20);
        if ((int) $response['status'] !== 200) {
            error_log('Client release atom fallback HTTP status: ' . (int) $response['status']);
            throw new ClientReleaseException($reason);
        }
        $xml = @simplexml_load_string($response['body']);
        if ($xml === false || !isset($xml->entry[0])) {
            throw new ClientReleaseException($reason);
        }
        $entry = $xml->entry[0];
        $id = (string) ($entry->id ?? '');
        if (!preg_match('/[0-9a-f]{40}/i', $id, $match)) {
            $href = (string) ($entry->link['href'] ?? '');
            if (!preg_match('/[0-9a-f]{40}/i', $href, $match)) {
                throw new ClientReleaseException($reason);
            }
        }
        self::assertTrustedAtomAuthor($entry);
        $sha = strtolower($match[0]);
        $when = self::jakarta((string) ($entry->updated ?? ''));
        $subject = trim(html_entity_decode((string) ($entry->title ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $content = trim(html_entity_decode(strip_tags((string) ($entry->content ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $message = $content !== '' ? $content : $subject;
        if ($subject === '') {
            $subject = 'Pembaruan SIMAD ' . $when->format('YmdHis');
        }
        error_log('Client release using Atom feed for ' . $repo . '@' . $sha);
        self::updateMeta(['rate_limited_until' => null, 'latest' => [
            'sha' => $sha,
            'short' => substr($sha, 0, 7),
            'version' => $when->format('YmdHis'),
            'date' => $when->format('Y-m-d H:i:s'),
            'message' => $message,
            'subject' => mb_substr($subject, 0, 150),
            'source' => 'atom',
        ]]);

        return [
            'sha' => $sha,
            'short' => substr($sha, 0, 7),
            'version' => $when->format('YmdHis'),
            'date' => $when->format('Y-m-d H:i:s'),
            'message' => $message,
            'subject' => mb_substr($subject, 0, 150),
            'source' => 'atom',
        ];
    }

    /**
     * Saat sumber sedang gangguan, penerbitan masih boleh memakai commit
     * terakhir yang sudah divalidasi (arsip diunduh dari host terpisah).
     */
    private static function latestCommitForImport(): array
    {
        try {
            return self::latestCommit();
        } catch (ClientReleaseException $e) {
            $meta = self::readMeta();
            if (is_array($meta['latest'] ?? null) && $meta['latest'] !== []) {
                return self::normalizeLatest($meta['latest']);
            }
            throw $e;
        }
    }

    /**
     * Feed Atom tidak membawa login GitHub, tetapi memuat email penulis.
     * Tetap fail-closed terhadap penulis yang tidak dikenali.
     */
    private static function assertTrustedAtomAuthor(\SimpleXMLElement $entry): void
    {
        $config = self::config();
        $allowedAuthors = array_map('strtolower', (array) ($config['allowed_authors'] ?? []));
        $allowedEmails = array_map('strtolower', (array) ($config['allowed_author_emails'] ?? []));
        if ($allowedAuthors === [] && $allowedEmails === []) {
            return;
        }
        $name = strtolower(trim((string) ($entry->author->name ?? '')));
        $email = strtolower(trim((string) ($entry->author->email ?? '')));
        if ($email !== '' && in_array($email, $allowedEmails, true)) {
            return;
        }
        if ($name !== '' && in_array($name, $allowedAuthors, true)) {
            return;
        }
        error_log('Client release atom rejected untrusted author: ' . ($email !== '' ? $email : $name));
        throw new ClientReleaseException('Rilis ditolak karena identitas penulis tidak dikenali.');
    }

    private static function normalizeLatest(array $latest): array
    {
        $sha = strtolower((string) ($latest['sha'] ?? ''));
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
            throw new ClientReleaseException('Data rilis terakhir tidak valid.');
        }
        $latest['sha'] = $sha;
        $latest['short'] = substr($sha, 0, 7);
        $latest['version'] = (string) ($latest['version'] ?? '');
        $latest['date'] = (string) ($latest['date'] ?? '');
        $latest['message'] = (string) ($latest['message'] ?? '');
        $latest['subject'] = (string) ($latest['subject'] ?? '');
        $latest['source'] = (string) ($latest['source'] ?? 'api');
        return $latest;
    }

    private static function githubToken(): string
    {
        $config = self::config();
        foreach ((array) ($config['token_env'] ?? []) as $key) {
            $value = getenv((string) $key);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }
        return '';
    }

    private static function rateLimitMessage(int $reset): string
    {
        $left = $reset - time();
        $wait = '';
        $when = '';
        if ($left > 0) {
            $minutes = max(1, (int) ceil($left / 60));
            $wait = ' Coba lagi dalam ' . $minutes . ' menit.';
            $at = (new DateTimeImmutable('@' . $reset))->setTimezone(new DateTimeZone('Asia/Jakarta'));
            $when = ' Perkiraan pulih ' . $at->format('H:i') . ' WIB.';
        }
        return 'Batas akses GitHub tercapai.' . $wait . $when;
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

    private static function downloadArchive(string $sha, string $destination, ?string $progressId = null, ?int $adminId = null): void
    {
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
            throw new ClientReleaseException('Versi rilis tidak valid.');
        }
        $config = self::config();
        $repo = (string) ($config['repository'] ?? '');
        $url = rtrim((string) ($config['archive_base'] ?? 'https://codeload.github.com'), '/')
            . '/' . $repo . '/zip/' . $sha;
        $onProgress = static function (int $received, ?int $total) use ($progressId, $adminId): void {
            if ($progressId === null || $adminId === null) {
                return;
            }
            $fraction = $total !== null && $total > 0
                ? min(1.0, $received / $total)
                : min(1.0, $received / (24 * 1024 * 1024));
            $percent = 12 + (int) floor($fraction * 40);
            $mb = number_format($received / 1048576, 2, ',', '.');
            $label = 'Mengunduh arsip rilis... ' . $mb . ' MB';
            if ($total !== null && $total > 0) {
                $label .= ' / ' . number_format($total / 1048576, 2, ',', '.') . ' MB';
            }
            self::reportProgress($progressId, $adminId, 'download', $label, $percent, 'running', [
                'bytes' => $received,
                'total_bytes' => $total,
            ]);
        };
        $bytes = self::httpGet($url, (int) ($config['max_archive_bytes'] ?? 100 * 1024 * 1024), ['Accept: application/zip'], $onProgress);
        if ($bytes === '') {
            throw new ClientReleaseException('Arsip rilis kosong.');
        }
        if (file_put_contents($destination, $bytes, LOCK_EX) !== strlen($bytes)) {
            throw new ClientReleaseException('Arsip rilis gagal disimpan sementara.');
        }
    }

    /**
     * Tulis status proses rilis untuk modal progres di halaman Rilis & Update.
     * Status disimpan per operasi di penyimpanan privat agar dapat di-polling
     * tanpa mengunci sesi PHP.
     */
    public static function reportProgress(
        ?string $operationId,
        ?int $adminId,
        string $stage,
        string $label,
        int $percent,
        string $status = 'running',
        array $extra = []
    ): void {
        $operationId = strtolower(trim((string) $operationId));
        if ($adminId === null || $adminId <= 0 || !self::isValidProgressId($operationId)) {
            return;
        }
        $path = self::progressPath($operationId);
        $data = [
            'op' => $operationId,
            'admin_id' => $adminId,
            'status' => in_array($status, ['running', 'done', 'error'], true) ? $status : 'running',
            'stage' => $stage,
            'label' => mb_substr($label, 0, 300),
            'percent' => max(0, min(100, $percent)),
            'updated_at' => time(),
        ];
        $existing = self::readProgress($operationId);
        $data['started_at'] = (int) ($existing['started_at'] ?? time());
        foreach ($extra as $key => $value) {
            if ($key !== 'op' && $key !== 'admin_id' && $key !== 'updated_at' && $key !== 'started_at') {
                $data[$key] = $value;
            }
        }
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return;
        }
        $handle = @fopen($path, 'c+');
        if ($handle === false) {
            return;
        }
        if (@flock($handle, LOCK_EX)) {
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            fflush($handle);
            @flock($handle, LOCK_UN);
        }
        fclose($handle);

        if (random_int(1, 40) === 1) {
            self::pruneProgressFiles();
        }
    }

    public static function readProgress(string $operationId): ?array
    {
        $operationId = strtolower(trim($operationId));
        if (!self::isValidProgressId($operationId)) {
            return null;
        }
        $path = self::progressPath($operationId);
        if (!is_file($path)) {
            return null;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        $raw = '';
        if (@flock($handle, LOCK_SH)) {
            $raw = (string) stream_get_contents($handle);
            @flock($handle, LOCK_UN);
        }
        fclose($handle);
        if ($raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    public static function isValidProgressId(string $operationId): bool
    {
        return (bool) preg_match('/^[a-f0-9]{16,32}$/', $operationId);
    }

    public static function progressIsFresh(array $progress): bool
    {
        return (time() - (int) ($progress['updated_at'] ?? 0)) <= self::PROGRESS_TTL;
    }

    private static function progressPath(string $operationId): string
    {
        return self::privatePath(self::PROGRESS_PREFIX . $operationId . '.json');
    }

    private static function pruneProgressFiles(): void
    {
        $cutoff = time() - self::PROGRESS_TTL;
        foreach ((array) @glob(self::privatePath(self::PROGRESS_PREFIX . '*.json')) as $file) {
            if (is_string($file) && is_file($file) && (int) @filemtime($file) < $cutoff) {
                @unlink($file);
            }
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

    private static function isRateLimited(array $response): bool
    {
        $status = (int) ($response['status'] ?? 0);
        if ($status === 429) {
            return true;
        }
        if ($status !== 403) {
            return false;
        }
        $remaining = $response['headers']['x-ratelimit-remaining'] ?? null;
        if ($remaining !== null && (int) $remaining === 0) {
            return true;
        }
        return stripos((string) ($response['body'] ?? ''), 'rate limit') !== false;
    }

    /**
     * @return array{status:int,body:string,headers:array<string,string>,error:?string}
     */
    private static function httpRequest(string $url, int $maxBytes, array $headers = [], int $timeout = 120, ?callable $onProgress = null): array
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
        $responseHeaders = [];
        $lastProgressAt = 0.0;
        $handle = curl_init($url);
        if ($handle === false) {
            throw new ClientReleaseException('Koneksi ke sumber rilis tidak dapat dibuat.');
        }
        $options = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'SIMAD-Release-Sync/1.0',
            CURLOPT_HTTPHEADER => array_merge(['Cache-Control: no-cache'], $headers),
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                $trimmed = trim($line);
                $colon = strpos($trimmed, ':');
                if ($colon !== false && $colon > 0) {
                    $responseHeaders[strtolower(trim(substr($trimmed, 0, $colon)))] = trim(substr($trimmed, $colon + 1));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, &$sizeExceeded, $maxBytes, $onProgress, &$responseHeaders, &$lastProgressAt): int {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $sizeExceeded = true;
                    return 0;
                }
                $body .= $chunk;
                if ($onProgress !== null) {
                    $now = microtime(true);
                    if ($lastProgressAt === 0.0 || ($now - $lastProgressAt) >= 0.2) {
                        $lastProgressAt = $now;
                        $total = isset($responseHeaders['content-length']) ? (int) $responseHeaders['content-length'] : null;
                        $onProgress(strlen($body), $total !== null && $total > 0 ? $total : null);
                    }
                }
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
        return [
            'status' => $status,
            'body' => $body,
            'headers' => $responseHeaders,
            'error' => $error !== '' ? $error : null,
        ];
    }

    private static function httpGet(string $url, int $maxBytes, array $headers = [], ?callable $onProgress = null): string
    {
        $response = self::httpRequest($url, $maxBytes, $headers, 120, $onProgress);
        if ((int) $response['status'] !== 200) {
            error_log('Client release HTTP status: ' . (int) $response['status'] . ' for ' . $url);
            throw new ClientReleaseException('Sumber rilis resmi menolak permintaan.');
        }
        return $response['body'];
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

    private static function readMeta(): array
    {
        $path = self::privatePath(self::META_FILE);
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    private static function updateMeta(array $patch): void
    {
        $meta = array_merge(self::readMeta(), $patch);
        $path = self::privatePath(self::META_FILE);
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            return;
        }
        $json = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($json)) {
            @file_put_contents($path, $json, LOCK_EX);
        }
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
