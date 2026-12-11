<?php
/**
 * Application configuration. Secrets live in .env, never in this file.
 */
return [
    'app' => [
        'name' => env('APP_NAME', 'SIMAD Business Management'),
        'env' => env('APP_ENV', 'production'),
        'debug' => filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOL),
        'url' => rtrim((string) env('APP_URL', ''), '/'),
        'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),
        'key' => env('APP_KEY', ''),
    ],
    'db' => [
        'host' => env('DB_HOST', '127.0.0.1'),
        'port' => (int) env('DB_PORT', 3306),
        'database' => env('DB_DATABASE', 'simad_business'),
        'username' => env('DB_USERNAME', 'root'),
        'password' => (string) env('DB_PASSWORD', ''),
        'charset' => 'utf8mb4',
    ],
    'session' => [
        'name' => env('SESSION_NAME', 'SBM_SESSION'),
        'lifetime' => (int) env('SESSION_LIFETIME', 7200),
    ],
    'security' => [
        'login_max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'login_lockout_seconds' => (int) env('LOGIN_LOCKOUT_SECONDS', 900),
        'api_timestamp_tolerance' => (int) env('API_TIMESTAMP_TOLERANCE', 300),
        'api_rate_limit' => (int) env('API_RATE_LIMIT', 120),
    ],
    'uploads' => [
        'max_bytes' => 5 * 1024 * 1024,
        'proof_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
        'attachment_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf', 'text/plain', 'application/zip'],
        'release_mimes' => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
    ],
    'mail' => [
        'from' => env('MAIL_FROM', ''),
        'from_name' => env('MAIL_FROM_NAME', 'SIMAD Business'),
    ],
];
