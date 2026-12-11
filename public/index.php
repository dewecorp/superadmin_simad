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

// Redirect to first-run setup while no administrator exists.
try {
    $adminCount = (int) Database::value('SELECT COUNT(*) FROM admins');
    if ($adminCount === 0 && !in_array($request->path(), ['/setup', '/api/v1/health'], true)) {
        redirect('/setup');
    }
} catch (Throwable) {
    http_response_code(503);
    echo '<!doctype html><meta charset="utf-8"><title>Instalasi belum siap</title>'
        . '<div style="font-family:system-ui;max-width:640px;margin:80px auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px">'
        . '<h1 style="margin-top:0">Database belum siap</h1>'
        . '<p>Jalankan migrasi database terlebih dahulu:</p>'
        . '<pre style="background:#0f172a;color:#e2e8f0;padding:16px;border-radius:8px">php scripts/migrate.php</pre>'
        . '<p>Lalu buka halaman ini kembali untuk membuat akun pemilik.</p></div>';
    exit;
}

// Setup is only reachable before any admin exists.
if ($request->path() === '/setup' && (int) Database::value('SELECT COUNT(*) FROM admins') > 0) {
    redirect('/login');
}

$router->dispatch($request);
