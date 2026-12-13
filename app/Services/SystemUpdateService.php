<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use ZipArchive;

/**
 * Pembaruan aplikasi dari sumber resmi.
 *
 * Rancangan keamanan:
 * - repositori, cabang, dan host pengunduh dikunci di config/system_update.php;
 * - hanya commit yang berada pada cabang resmi dan ditulis oleh identitas yang
 *   diizinkan yang dapat dipasang;
 * - pembaruan hanya maju (fast-forward), tidak boleh menurunkan versi;
 * - arsip divalidasi ketat: tanpa symlink, tanpa path traversal, hanya folder
 *   dan ekstensi yang diizinkan, serta tidak menyentuh .env/keys/storage;
 * - setiap file yang ditimpa dicadangkan dan dikembalikan bila proses gagal;
 * - proses dikunci agar dua pembaruan tidak berjalan bersamaan.
 *
 * Tidak ada kode dari arsip yang dieksekusi. Migrasi SQL lokal dijalankan
 * setelah penyalinan file berhasil.
 */
final class SystemUpdateService
{
    private const STATE_FILE = 'system_update.json';
    private const CHECK_CACHE_FILE = 'system_update_check.json';
    private const LOCK_FILE = 'system_update.lock';
    private const CHECK_CACHE_SECONDS = 300;

    private static ?array $config = null;

    public static function config(): array
    {
        if (self::$config !== null) {
            return self::$config;
        }
        $path = SBM_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'system_update.php';
        $file = is_file($path) ? require $path : [];
        if (!is_array($file)) {
            $file = [];
        }
        self::$config = $file;
        return self::$config;
    }

    public static function currentVersion(): string
    {
        $data = self::localVersionData();
        $version = trim((string) ($data['version'] ?? '1.0.0'));
        $version = preg_replace('/[^0-9A-Za-z._+\-]/', '', $version) ?? '1.0.0';
        return $version !== '' ? $version : '1.0.0';
    }

    private static function bumpPatch(string $version): string
    {
        if (preg_match('/^(\d+)\.(\d+)\.(\d+)(.*)$/', $version, $match)) {
            return $match[1] . '.' . $match[2] . '.' . ((int) $match[3] + 1) . $match[4];
        }
        return $version . '.1';
    }

    public static function currentCommit(): string
    {
        $state = self::state();
        $commit = strtolower(trim((string) ($state['commit'] ?? '')));
        if (!preg_match('/^[0-9a-f]{7,40}$/', $commit)) {
            $version = self::localVersionData();
            $commit = strtolower(trim((string) ($version['commit'] ?? '')));
        }
        return preg_match('/^[0-9a-f]{7,40}$/', $commit) ? $commit : '';
    }

    /**
     * Label versi yang aman ditampilkan pada UI.
     */
    public static function currentLabel(): string
    {
        $version = self::currentVersion();
        $commit = self::currentCommit();
        return $commit !== '' ? $version . ' · ' . substr($commit, 0, 7) : $version;
    }

    /**
     * Periksa ketersediaan pembaruan (hasil cache 5 menit).
     *
     * @return array{available: bool, current: string, latest: string, label: string, latest_label: string}
     */
    public static function check(bool $fresh = false): array
    {
        $cache = self::readJson(self::privatePath(self::CHECK_CACHE_FILE));
        if (!$fresh && $cache !== null && (int) ($cache['checked_at_unix'] ?? 0) > time() - self::CHECK_CACHE_SECONDS) {
            return [
                'available' => (bool) ($cache['available'] ?? false),
                'current' => (string) ($cache['current'] ?? self::currentCommit()),
                'latest' => (string) ($cache['latest'] ?? ''),
                'label' => (string) ($cache['label'] ?? self::currentLabel()),
                'latest_label' => (string) ($cache['latest_label'] ?? ''),
            ];
        }

        $latest = self::latestCommit();
        $current = self::currentCommit();
        $available = $current === '' || !hash_equals($current, $latest['sha']);
        $result = [
            'available' => $available,
            'current' => $current,
            'latest' => $latest['sha'],
            'label' => self::currentLabel(),
            'latest_label' => self::currentVersion() . ' · ' . substr($latest['sha'], 0, 7),
        ];
        self::writeJson(self::privatePath(self::CHECK_CACHE_FILE), $result + ['checked_at_unix' => time()] + ['checked_at' => date('Y-m-d H:i:s')]);
        return $result;
    }

    /**
     * Unduh dan pasang pembaruan terbaru.
     *
     * @return array{updated: bool, from: string, to: string, version: string, label: string, backup: string, migrations: list<string>}
     */
    public static function apply(?int $adminId = null): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new SystemUpdateException('Ekstensi ZIP belum aktif di server.');
        }
        if (!function_exists('curl_init')) {
            throw new SystemUpdateException('Ekstensi cURL belum aktif di server.');
        }
        @set_time_limit(360);
        @ignore_user_abort(true);

        $lock = self::acquireLock();
        $tempZip = null;
        $extractDir = null;
        $backupRoot = null;
        $changed = [];
        $migrations = [];

        try {
            $latest = self::latestCommit();
            $sha = $latest['sha'];
            $current = self::currentCommit();
            if ($current !== '' && hash_equals($current, $sha)) {
                self::deleteIfExists(self::privatePath(self::CHECK_CACHE_FILE));
                throw new NoUpdateException('Sistem sudah menggunakan versi terbaru (' . self::currentLabel() . ').');
            }
            if ($current !== '') {
                self::assertFastForward($current, $sha);
            }

            $tempZip = self::tempPath('zip');
            self::downloadArchive($sha, $tempZip);
            $extractDir = self::extractArchive($tempZip);

            $backupRoot = SBM_STORAGE . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'system-update-' . date('Ymd-His');
            if (!is_dir($backupRoot) && !mkdir($backupRoot, 0755, true) && !is_dir($backupRoot)) {
                throw new SystemUpdateException('Folder cadangan tidak dapat dibuat.');
            }
            self::writeJson($backupRoot . DIRECTORY_SEPARATOR . 'manifest.json', [
                'from' => $current,
                'to' => $sha,
                'version' => self::currentVersion(),
                'branch' => (string) (self::config()['branch'] ?? 'main'),
                'started_at' => date('Y-m-d H:i:s'),
            ]);

            $changed = [];
            self::copyTree($extractDir, $backupRoot, $sha, $changed);
            $migrations = self::runMigrations();
            self::clearCaches();

            $state = [
                'commit' => $sha,
                'version' => self::currentVersion(),
                'previous_commit' => $current,
                'applied_at' => date('Y-m-d H:i:s'),
                'applied_by' => $adminId,
                'backup' => basename($backupRoot),
            ];
            self::writeJson(self::privatePath(self::STATE_FILE), $state);
            self::deleteIfExists(self::privatePath(self::CHECK_CACHE_FILE));

            return [
                'updated' => true,
                'from' => $current,
                'to' => $sha,
                'version' => self::currentVersion(),
                'label' => self::currentLabel(),
                'backup' => basename($backupRoot),
                'migrations' => $migrations,
            ];
        } catch (NoUpdateException $e) {
            throw $e;
        } catch (SystemUpdateException $e) {
            if ($backupRoot !== null && $changed !== []) {
                self::rollback($changed);
            }
            throw $e;
        } catch (Throwable $e) {
            if ($backupRoot !== null && $changed !== []) {
                self::rollback($changed);
            }
            error_log('System update failed: ' . $e->getMessage());
            throw new SystemUpdateException('Pembaruan gagal dipasang. Perubahan kode telah dikembalikan bila memungkinkan.');
        } finally {
            if (is_string($tempZip)) {
                self::deleteIfExists($tempZip);
            }
            if (is_string($extractDir)) {
                self::removeTree($extractDir);
            }
            if (is_resource($lock)) {
                @flock($lock, LOCK_UN);
                @fclose($lock);
            }
        }
    }

    /**
     * Validasi path relatif agar tidak dapat keluar dari folder aplikasi.
     */
    public static function isSafeRelativePath(string $path): bool
    {
        if ($path === '' || strlen($path) > 240 || str_contains($path, "\0") || str_contains($path, '\\')) {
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

    /**
     * Apakah path relatif boleh ditulis oleh pembaruan.
     */
    public static function isAllowedPath(string $path): bool
    {
        if (!self::isSafeRelativePath($path)) {
            return false;
        }
        $config = self::config();
        $lower = strtolower($path);
        $segments = explode('/', $lower);
        $rootFiles = array_map('strtolower', (array) ($config['allowed_root_files'] ?? []));
        if (in_array($lower, $rootFiles, true)) {
            return true;
        }
        foreach ((array) ($config['denied_paths'] ?? []) as $denied) {
            $denied = strtolower(trim((string) $denied, '/'));
            if ($denied !== '' && ($lower === $denied || str_starts_with($lower, $denied . '/'))) {
                return false;
            }
        }
        foreach ($segments as $segment) {
            if (str_starts_with($segment, '.')) {
                return false;
            }
        }
        $top = $segments[0] ?? '';
        if (!in_array($top, (array) ($config['allowed_top_level'] ?? []), true)) {
            return false;
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return $extension !== '' && in_array($extension, (array) ($config['allowed_extensions'] ?? []), true);
    }

    /**
     * Pisahkan prefiks folder bawaan arsip (mis. repo-sha/) dari nama entri.
     */
    public static function stripArchivePrefix(string $entry): ?string
    {
        $entry = str_replace('\\', '/', $entry);
        $slash = strpos($entry, '/');
        if ($slash === false || $slash === 0) {
            return null;
        }
        $relative = substr($entry, $slash + 1);
        return $relative !== '' && self::isSafeRelativePath($relative) ? $relative : null;
    }

    private static function latestCommit(): array
    {
        $config = self::config();
        $repo = (string) ($config['repository'] ?? '');
        if (!preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', $repo)) {
            throw new SystemUpdateException('Sumber pembaruan belum dikonfigurasi dengan benar.');
        }
        $branch = (string) ($config['branch'] ?? 'main');
        if (!preg_match('/^[A-Za-z0-9._\/-]{1,100}$/', $branch) || str_contains($branch, '..')) {
            throw new SystemUpdateException('Cabang pembaruan tidak valid.');
        }
        $data = self::apiJson('/repos/' . $repo . '/commits/' . rawurlencode($branch));
        $sha = strtolower((string) ($data['sha'] ?? ''));
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
            throw new SystemUpdateException('Data pembaruan tidak valid.');
        }

        $allowedAuthors = array_map('strtolower', (array) ($config['allowed_authors'] ?? []));
        $allowedEmails = array_map('strtolower', (array) ($config['allowed_author_emails'] ?? []));
        if ($allowedAuthors !== [] || $allowedEmails !== []) {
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
                error_log('System update rejected untrusted author: ' . implode(', ', array_filter($logins + $names)));
                throw new SystemUpdateException('Pembaruan ditolak karena identitas penulis tidak dikenali.');
            }
        }

        return [
            'sha' => $sha,
            'date' => (string) ($data['commit']['committer']['date'] ?? $data['commit']['author']['date'] ?? ''),
            'message' => (string) ($data['commit']['message'] ?? ''),
        ];
    }

    private static function assertFastForward(string $from, string $to): void
    {
        $config = self::config();
        $repo = (string) ($config['repository'] ?? '');
        $data = self::apiJson('/repos/' . $repo . '/compare/' . rawurlencode($from) . '...' . rawurlencode($to));
        $status = (string) ($data['status'] ?? '');
        if (!in_array($status, ['ahead', 'identical'], true)) {
            throw new SystemUpdateException('Riwayat versi tidak cocok. Hubungi pengembang sebelum memperbarui.');
        }
    }

    private static function downloadArchive(string $sha, string $destination): void
    {
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
            throw new SystemUpdateException('Versi pembaruan tidak valid.');
        }
        $config = self::config();
        $repo = (string) ($config['repository'] ?? '');
        $url = rtrim((string) ($config['archive_base'] ?? 'https://codeload.github.com'), '/') . '/' . $repo . '/zip/' . $sha;
        $bytes = self::httpGet($url, (int) ($config['max_archive_bytes'] ?? 50 * 1024 * 1024), ['Accept: application/zip']);
        if ($bytes === '') {
            throw new SystemUpdateException('Arsip pembaruan kosong.');
        }
        if (file_put_contents($destination, $bytes, LOCK_EX) !== strlen($bytes)) {
            throw new SystemUpdateException('Arsip pembaruan gagal disimpan.');
        }
    }

    private static function extractArchive(string $zipPath): string
    {
        $config = self::config();
        $maxFiles = max(1, (int) ($config['max_files'] ?? 4000));
        $maxFileBytes = max(1, (int) ($config['max_file_bytes'] ?? 4 * 1024 * 1024));
        $directory = self::tempPath('extract');
        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new SystemUpdateException('Folder sementara tidak dapat dibuat.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new SystemUpdateException('Arsip pembaruan tidak dapat dibuka.');
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > $maxFiles) {
                throw new SystemUpdateException('Jumlah berkas dalam arsip tidak wajar.');
            }
            $prefix = null;
            $written = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->getNameIndex($i);
                if (!is_string($entry) || $entry === '') {
                    continue;
                }
                $entry = str_replace('\\', '/', $entry);
                if (str_ends_with($entry, '/')) {
                    continue;
                }
                $slash = strpos($entry, '/');
                if ($slash === false || $slash === 0) {
                    throw new SystemUpdateException('Struktur arsip pembaruan tidak valid.');
                }
                $entryPrefix = substr($entry, 0, $slash);
                if ($prefix === null) {
                    $prefix = $entryPrefix;
                } elseif ($prefix !== $entryPrefix) {
                    throw new SystemUpdateException('Struktur arsip pembaruan tidak valid.');
                }
                $relative = substr($entry, $slash + 1);
                if ($relative === '' || !self::isSafeRelativePath($relative)) {
                    throw new SystemUpdateException('Arsip pembaruan mengandung path tidak aman.');
                }

                $external = 0;
                $attributes = 0;
                $type = 0;
                if ($zip->getExternalAttributesName($entry, $external, $attributes)) {
                    $type = ($attributes >> 16) & 0170000;
                    if ($type === 0120000) {
                        throw new SystemUpdateException('Arsip pembaruan mengandung symlink dan ditolak.');
                    }
                }

                $lower = strtolower($relative);
                $protected = false;
                foreach ((array) ($config['denied_paths'] ?? []) as $denied) {
                    $denied = strtolower(trim((string) $denied, '/'));
                    if ($denied !== '' && ($lower === $denied || str_starts_with($lower, $denied . '/'))) {
                        $protected = true;
                        break;
                    }
                }
                // Berkas yang dilindungi tidak pernah ditimpa. Repositori resmi
                // memang memuat .htaccess, jadi lewati tanpa menggagalkan update;
                // .env, kunci tanda tangan, dan storage tetap aman di server.
                if ($protected || !self::isAllowedPath($relative)) {
                    continue;
                }

                $stream = $zip->getStream($entry);
                if (!is_resource($stream)) {
                    throw new SystemUpdateException('Salah satu berkas arsip tidak dapat dibaca.');
                }
                $target = $directory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
                $targetDir = dirname($target);
                if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                    fclose($stream);
                    throw new SystemUpdateException('Folder arsip tidak dapat dibuat.');
                }
                $out = fopen($target, 'wb');
                if ($out === false) {
                    fclose($stream);
                    throw new SystemUpdateException('Berkas arsip tidak dapat ditulis.');
                }
                $size = 0;
                while (!feof($stream)) {
                    $chunk = fread($stream, 65536);
                    if ($chunk === false) {
                        break;
                    }
                    $size += strlen($chunk);
                    if ($size > $maxFileBytes) {
                        fclose($stream);
                        fclose($out);
                        throw new SystemUpdateException('Ukuran berkas pembaruan melebihi batas.');
                    }
                    fwrite($out, $chunk);
                }
                fclose($stream);
                fclose($out);
                if ($size === 0 && !in_array($lower, ['storage/logs/.gitkeep'], true)) {
                    // File kosong legitimate seperti .gitkeep tidak termasuk allowlist;
                    // file kosong lain tetap diperbolehkan selama bukan inti aplikasi.
                }
                $written++;
            }

            if ($written < 5
                || !is_file($directory . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php')
                || !is_file($directory . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php')) {
                throw new SystemUpdateException('Isi arsip pembaruan tidak lengkap.');
            }
            return $directory;
        } finally {
            $zip->close();
        }
    }

    /**
     * Salin hasil ekstraksi ke aplikasi dengan cadangan per file.
     *
     * @param array<string, string|null> $changed path relatif => path cadangan (null bila berkas baru)
     */
    private static function copyTree(string $sourceDir, string $backupRoot, string $sha, array &$changed): void
    {
        $previousVersion = self::currentVersion();
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->isLink()) {
                continue;
            }
            $source = $file->getPathname();
            $relative = str_replace('\\', '/', substr($source, strlen($sourceDir) + 1));
            if (!self::isAllowedPath($relative)) {
                throw new SystemUpdateException('Berkas pembaruan tidak diizinkan: ' . basename($relative));
            }
            $target = SBM_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (is_link($target)) {
                throw new SystemUpdateException('Target pembaruan berupa symlink dan ditolak.');
            }
            $sourceHash = hash_file('sha256', $source);
            $targetHash = is_file($target) ? hash_file('sha256', $target) : false;
            if (is_string($sourceHash) && is_string($targetHash) && hash_equals($targetHash, $sourceHash)) {
                continue;
            }

            $backup = null;
            if (is_file($target)) {
                $backup = $backupRoot . DIRECTORY_SEPARATOR . 'code' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
                $backupDir = dirname($backup);
                if (!is_dir($backupDir) && !mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
                    throw new SystemUpdateException('Cadangan berkas tidak dapat dibuat.');
                }
                if (!copy($target, $backup)) {
                    throw new SystemUpdateException('Cadangan berkas gagal dibuat.');
                }
            } else {
                $parent = dirname($target);
                if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
                    throw new SystemUpdateException('Folder tujuan pembaruan tidak dapat dibuat.');
                }
            }

            $temporary = $target . '.sbm-update-' . bin2hex(random_bytes(4));
            if (!copy($source, $temporary)) {
                throw new SystemUpdateException('Berkas pembaruan gagal disalin.');
            }
            @chmod($temporary, 0644);
            if (is_file($target) && !@unlink($target)) {
                self::deleteIfExists($temporary);
                throw new SystemUpdateException('Berkas lama tidak dapat diganti.');
            }
            if (!@rename($temporary, $target)) {
                self::deleteIfExists($temporary);
                throw new SystemUpdateException('Berkas pembaruan gagal dipasang.');
            }
            $changed[$relative] = $backup;
        }

        // Tulis penanda versi/build setelah salinan berhasil. Berkas ini juga
        // dicadangkan karena mungkin sudah ada pada versi sebelumnya.
        $remoteVersion = self::readJson($sourceDir . DIRECTORY_SEPARATOR . 'version.json');
        $versionData = self::localVersionData();
        $remote = is_array($remoteVersion) && isset($remoteVersion['version']) && is_string($remoteVersion['version'])
            ? preg_replace('/[^0-9A-Za-z._+\-]/', '', trim($remoteVersion['version'])) ?? ''
            : '';
        // Naikkan versi setiap kali commit berubah. Jika pengembang sudah
        // menaikkan versi di repositori, versi yang lebih tinggi dipakai.
        $versionData['version'] = ($remote !== '' && version_compare($remote, $previousVersion, '>'))
            ? $remote
            : self::bumpPatch($previousVersion);
        $versionData['commit'] = $sha;
        $versionData['updated_at'] = date('Y-m-d H:i:s');
        $versionData['installed_at'] = date('Y-m-d H:i:s');
        $versionPath = SBM_ROOT . DIRECTORY_SEPARATOR . 'version.json';
        if (array_key_exists('version.json', $changed)) {
            // Sudah dicadangkan saat penyalinan; jangan timpa cadangan asli
            // dengan isi versi baru.
            $backup = $changed['version.json'];
        } else {
            $backup = null;
            if (is_file($versionPath)) {
                $backup = $backupRoot . DIRECTORY_SEPARATOR . 'code' . DIRECTORY_SEPARATOR . 'version.json';
                $backupDir = dirname($backup);
                if (!is_dir($backupDir) && !mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
                    throw new SystemUpdateException('Cadangan versi tidak dapat dibuat.');
                }
                if (!copy($versionPath, $backup)) {
                    throw new SystemUpdateException('Cadangan versi gagal dibuat.');
                }
            }
        }
        self::writeJson($versionPath, $versionData);
        $changed['version.json'] = $backup;
    }

    /**
     * Terapkan migrasi SQL lokal. DDL tidak transaksional, jadi kegagalan di
     * tengah migrasi dicatat tetapi file kode tetap dikembalikan.
     *
     * @return list<string>
     */
    private static function runMigrations(): array
    {
        $directory = SBM_ROOT . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
        $files = glob($directory . DIRECTORY_SEPARATOR . '*.sql') ?: [];
        sort($files);
        if ($files === []) {
            return [];
        }
        $pdo = Database::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(191) NOT NULL UNIQUE, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $applied = array_column($pdo->query('SELECT migration FROM migrations')->fetchAll(\PDO::FETCH_ASSOC), 'migration');
        $ran = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $applied, true)) {
                continue;
            }
            $sql = (string) file_get_contents($file);
            $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
            $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
            foreach ($statements as $statement) {
                $statement = trim($statement);
                if ($statement === '' || str_starts_with($statement, '--')) {
                    continue;
                }
                try {
                    $pdo->exec($statement);
                } catch (Throwable $e) {
                    error_log('System update migration failed in ' . $name . ': ' . $e->getMessage());
                    throw new SystemUpdateException('Migrasi database gagal: ' . $name . '. Periksa log server.');
                }
            }
            $stmt = $pdo->prepare('INSERT INTO migrations (migration) VALUES (?)');
            $stmt->execute([$name]);
            $ran[] = $name;
        }
        return $ran;
    }

    private static function rollback(array $changed): void
    {
        foreach ($changed as $relative => $backup) {
            $target = SBM_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $relative);
            try {
                if (is_string($backup) && is_file($backup)) {
                    $parent = dirname($target);
                    if (!is_dir($parent)) {
                        @mkdir($parent, 0755, true);
                    }
                    @copy($backup, $target);
                } else {
                    self::deleteIfExists($target);
                }
            } catch (Throwable $e) {
                error_log('System update rollback failed for ' . $relative . ': ' . $e->getMessage());
            }
        }
    }

    private static function clearCaches(): void
    {
        foreach (glob(SBM_STORAGE . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            if (is_file($file)) {
                self::deleteIfExists($file);
            }
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        try {
            \App\Core\Settings::forget();
        } catch (Throwable) {
        }
    }

    private static function acquireLock()
    {
        $path = self::privatePath(self::LOCK_FILE);
        $handle = @fopen($path, 'c');
        if ($handle === false) {
            throw new SystemUpdateException('Kunci pembaruan tidak dapat dibuat.');
        }
        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);
            throw new SystemUpdateException('Pembaruan lain sedang berjalan. Coba lagi beberapa saat.');
        }
        return $handle;
    }

    private static function apiJson(string $path): array
    {
        $config = self::config();
        $base = rtrim((string) ($config['api_base'] ?? 'https://api.github.com'), '/');
        $headers = [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
        ];
        foreach (['SIMAD_GITHUB_TOKEN', 'GITHUB_TOKEN'] as $key) {
            $token = getenv($key);
            if (is_string($token) && trim($token) !== '') {
                $headers[] = 'Authorization: Bearer ' . trim($token);
                break;
            }
        }
        $body = self::httpGet($base . $path, 2 * 1024 * 1024, $headers);
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new SystemUpdateException('Respons sumber pembaruan tidak valid.');
        }
        if (isset($data['message'])) {
            error_log('System update API error: ' . (string) $data['message']);
            throw new SystemUpdateException('Sumber pembaruan sedang tidak dapat diakses.');
        }
        return $data;
    }

    private static function httpGet(string $url, int $maxBytes, array $headers = []): string
    {
        $config = self::config();
        $parts = parse_url($url);
        $allowedHosts = array_map('strtolower', (array) ($config['allowed_hosts'] ?? []));
        if (!is_array($parts)) {
            throw new SystemUpdateException('Alamat sumber pembaruan tidak diizinkan.');
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || !in_array($host, $allowedHosts, true)) {
            throw new SystemUpdateException('Alamat sumber pembaruan tidak diizinkan.');
        }

        $body = '';
        $sizeExceeded = false;
        $responseHeaders = [];
        $handle = curl_init($url);
        if ($handle === false) {
            throw new SystemUpdateException('Koneksi pembaruan tidak dapat dibuat.');
        }
        $options = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'SIMAD-System-Update/1.0',
            CURLOPT_HTTPHEADER => array_merge(['Cache-Control: no-cache'], $headers),
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                $length = strlen($line);
                $colon = strpos($line, ':');
                if ($colon !== false) {
                    $name = strtolower(trim(substr($line, 0, $colon)));
                    if ($name !== '') {
                        $responseHeaders[$name] = trim(substr($line, $colon + 1));
                    }
                }
                return $length;
            },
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
            throw new SystemUpdateException('Data pembaruan melebihi batas ukuran.');
        }
        if ($ok === false) {
            error_log('System update HTTP error: ' . $error);
            throw new SystemUpdateException('Sumber pembaruan tidak dapat dihubungi.');
        }
        if ($status !== 200) {
            error_log('System update HTTP status: ' . $status . ' for ' . $url);
            throw new SystemUpdateException(self::httpErrorMessage($host, $status, $responseHeaders, $body));
        }
        return $body;
    }

    /**
     * Pesan kegagalan HTTP yang bisa ditindaklanjuti. Khusus GitHub API,
     * tampilkan sisa waktu tunggu saat kuota permintaan habis.
     */
    private static function httpErrorMessage(string $host, int $status, array $headers, string $body, ?int $now = null): string
    {
        if ($host !== 'api.github.com') {
            return 'Sumber pembaruan menolak permintaan (HTTP ' . $status . ').';
        }

        $remaining = isset($headers['x-ratelimit-remaining']) && is_numeric($headers['x-ratelimit-remaining'])
            ? (int) $headers['x-ratelimit-remaining']
            : null;
        $reset = isset($headers['x-ratelimit-reset']) && is_numeric($headers['x-ratelimit-reset'])
            ? (int) $headers['x-ratelimit-reset']
            : 0;
        $retryAfter = isset($headers['retry-after']) && is_numeric($headers['retry-after'])
            ? max(0, (int) $headers['retry-after'])
            : 0;
        $rateLimited = $status === 429
            || $retryAfter > 0
            || ($remaining !== null && $remaining <= 0)
            || ($status === 403 && stripos($body, 'rate limit') !== false);

        if ($rateLimited) {
            $now = $now ?? time();
            $seconds = max(0, $reset > 0 ? $reset - $now : 0, $retryAfter);
            if ($seconds <= 0) {
                return 'Kuota permintaan GitHub habis. Coba lagi beberapa saat lagi.';
            }
            $minutes = max(1, (int) ceil($seconds / 60));
            $clock = $reset > 0 ? date('H:i', $reset) . ' WIB' : '';
            return 'Kuota permintaan GitHub habis. Coba lagi dalam ' . $minutes . ' menit'
                . ($clock !== '' ? ' (sekitar ' . $clock . ')' : '')
                . '. Pasang SIMAD_GITHUB_TOKEN agar kuota menjadi 5.000/jam.';
        }

        if ($status === 401) {
            return 'Token GitHub ditolak. Periksa SIMAD_GITHUB_TOKEN pada server.';
        }
        if ($status === 404) {
            return 'Repositori atau cabang pembaruan tidak ditemukan.';
        }

        return 'Sumber pembaruan menolak permintaan (HTTP ' . $status . ').';
    }

    private static function localVersionData(): array
    {
        $path = SBM_ROOT . DIRECTORY_SEPARATOR . 'version.json';
        $data = self::readJson($path);
        return is_array($data) ? $data : [];
    }

    private static function state(): array
    {
        $data = self::readJson(self::privatePath(self::STATE_FILE));
        return is_array($data) ? $data : [];
    }

    private static function readJson(string $path): ?array
    {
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

    private static function writeJson(string $path, array $data): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new SystemUpdateException('Folder penyimpanan pembaruan tidak dapat dibuat.');
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false || file_put_contents($path, $json . PHP_EOL, LOCK_EX) === false) {
            throw new SystemUpdateException('Data pembaruan tidak dapat disimpan.');
        }
    }

    private static function privatePath(string $file): string
    {
        return SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . $file;
    }

    private static function tempPath(string $extension): string
    {
        $directory = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new SystemUpdateException('Folder sementara tidak dapat dibuat.');
        }
        return $directory . DIRECTORY_SEPARATOR . 'update-' . bin2hex(random_bytes(8)) . '.' . $extension;
    }

    private static function deleteIfExists(string $path): void
    {
        if (is_file($path) || is_link($path)) {
            @unlink($path);
        }
    }

    private static function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                @rmdir($entry->getPathname());
            } else {
                @unlink($entry->getPathname());
            }
        }
        @rmdir($path);
    }
}
