<?php
declare(strict_types=1);

// Built-in dev server: let it serve real static files (assets, uploads) directly.
if (PHP_SAPI === 'cli-server') {
    $requestedPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $publicRoot = realpath(__DIR__);
    $target = realpath(__DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $requestedPath));
    if ($publicRoot !== false && $target !== false && $target !== __FILE__ && is_file($target) && str_starts_with($target, $publicRoot)) {
        return false;
    }
}

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Router;
use App\Core\Url;

// Baseline security headers. CSP allows the approved CDN frontend libraries.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://unpkg.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; img-src 'self' data:; font-src 'self' https://cdn.jsdelivr.net; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

$request = new Request();

// Verify CSRF for all state-changing web requests. API uses HMAC signatures instead.
if (!str_starts_with($request->path(), '/api/') && $request->method() === 'POST') {
    if (!Csrf::verify($request->input('_token'))) {
        flash('error', 'Sesi Kedaluwarsa', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        back('/dashboard');
    }
}

$router = new Router();
require SBM_ROOT . DIRECTORY_SEPARATOR . 'routes' . DIRECTORY_SEPARATOR . 'web.php';
require SBM_ROOT . DIRECTORY_SEPARATOR . 'routes' . DIRECTORY_SEPARATOR . 'api.php';

// Web installer: no database or .env editing required. Until the application
// is marked installed, every page is redirected to /install.
$installerLock = \App\Services\InstallerService::lockPath();
$needsInstall = !is_file($installerLock);
if ($needsInstall && is_file(SBM_ROOT . DIRECTORY_SEPARATOR . '.env')) {
    try {
        \App\Services\InstallerService::ensureDirectories();
        if ((int) Database::value('SELECT COUNT(*) FROM admins') > 0) {
            @file_put_contents($installerLock, json_encode([
                'installed_at' => date(DATE_ATOM),
                'detected' => true,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $needsInstall = false;
        }
    } catch (Throwable) {
        // Database is not ready yet. The installer will create the schema.
    }
}
if ($needsInstall) {
    if (!in_array($request->path(), ['/install', '/api/v1/health'], true)) {
        redirect('/install');
    }
} elseif ($request->path() === '/install') {
    redirect('/login');
}

// Retensi riwayat: bersihkan log/heartbeat lama paling sering sekali per jam.
// API tidak ikut dipangkas agar latensi validasi lisensi tetap stabil.
if (!$needsInstall && !str_starts_with($request->path(), '/api/')) {
    \App\Services\HistoryRetentionService::pruneIfDue();
}

$router->dispatch($request);
