<?php
/**
 * Application bootstrap: env, autoload, helpers, error handling, session, database.
 */
declare(strict_types=1);

define('SBM_ROOT', dirname(__DIR__));
define('SBM_APP', SBM_ROOT . DIRECTORY_SEPARATOR . 'app');
define('SBM_STORAGE', SBM_ROOT . DIRECTORY_SEPARATOR . 'storage');

/**
 * Minimal .env parser (no external dependency). Existing environment variables win.
 */
function sbm_load_env(string $path): void
{
    if (!is_file($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 1));
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
            $value = substr($value, 1, -1);
        }
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

sbm_load_env(SBM_ROOT . DIRECTORY_SEPARATOR . '.env');

function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);
    if ($value === false || $value === null) {
        return $default;
    }
    return match (strtolower((string) $value)) {
        'true', '(true)' => true,
        'false', '(false)' => false,
        'null', '(null)' => null,
        'empty', '(empty)' => '',
        default => $value,
    };
}

$GLOBALS['sbm_config'] = require SBM_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';

function config(string $key, mixed $default = null): mixed
{
    $segments = explode('.', $key);
    $value = $GLOBALS['sbm_config'] ?? [];
    foreach ($segments as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

date_default_timezone_set((string) config('app.timezone', 'Asia/Jakarta'));

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $sessionLifetime = (int) config('session.lifetime', 7200);
    // Simpan berkas sesi lebih lama dari batas idle aplikasi. Tanpa ini PHP
    // memakai session.gc_maxlifetime hosting (sering 1440 detik), sehingga
    // admin logout sendiri sebelum 2 jam.
    $sessionStorageLifetime = max($sessionLifetime + 3600, 86400);

    $sessionDir = null;
    $candidates = [
        SBM_STORAGE . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'sessions',
        SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'sessions',
        rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
            . 'sbm-sessions-' . substr(sha1(SBM_ROOT), 0, 12),
    ];
    foreach ($candidates as $candidate) {
        if (!is_dir($candidate)) {
            @mkdir($candidate, 0775, true);
        }
        @chmod($candidate, 0775);
        $probe = $candidate . DIRECTORY_SEPARATOR . 'write-test-' . bin2hex(random_bytes(4));
        $ok = @file_put_contents($probe, '1', LOCK_EX) === 1;
        @unlink($probe);
        if ($ok) {
            $sessionDir = $candidate;
            break;
        }
    }

    if ($sessionDir !== null) {
        session_save_path($sessionDir);
    }
    ini_set('session.gc_probability', '0');
    ini_set('session.gc_maxlifetime', (string) $sessionStorageLifetime);

    session_name((string) config('session.name', 'SBM_SESSION'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();

    // GC PHP dimatikan agar tidak memakai batas hosting yang pendek. Bersihkan
    // berkas sesi sendiri berdasarkan masa simpan, bukan masa idle.
    if ($sessionDir !== null && random_int(1, 100) <= 5) {
        $cutoff = time() - ($sessionStorageLifetime + 3600);
        foreach ((array) @glob($sessionDir . DIRECTORY_SEPARATOR . 'sess_*') as $file) {
            if (is_file($file) && @filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }
}

$debug = (bool) config('app.debug', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', SBM_STORAGE . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'php-error.log');

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = SBM_APP . DIRECTORY_SEPARATOR . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require SBM_APP . DIRECTORY_SEPARATOR . 'Helpers' . DIRECTORY_SEPARATOR . 'functions.php';

// Base path supports both vhost (public as document root) and subdirectory installs.
$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
$scriptDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
$isPublicRoot = str_ends_with($scriptDir, '/public');
$basePath = $isPublicRoot ? substr($scriptDir, 0, -7) : $scriptDir;
$basePath = rtrim($basePath, '/');
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$configuredUrl = (string) config('app.url', '');
$baseUrl = $configuredUrl !== '' ? $configuredUrl : $scheme . '://' . $host . $basePath;
// Assets live in public/. Detect whether the web server document root already points at public/.
$normalizePath = static function (string $path): string {
    $resolved = realpath($path);
    return rtrim(str_replace('\\', '/', $resolved !== false ? $resolved : $path), '/');
};
$documentRoot = $normalizePath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
$publicRoot = $normalizePath(SBM_ROOT . DIRECTORY_SEPARATOR . 'public');
$documentRootIsPublic = $documentRoot !== '' && $documentRoot === $publicRoot;
$assetBase = $baseUrl . ($documentRootIsPublic ? '/assets' : '/public/assets');

define('SBM_BASE_PATH', $basePath);
define('SBM_BASE_URL', rtrim($baseUrl, '/'));
define('SBM_ASSET_BASE', rtrim($assetBase, '/'));

App\Core\Database::configure((array) config('db'));

set_exception_handler(static function (Throwable $e): void {
    App\Core\ErrorHandler::handle($e);
});
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
