<?php
/**
 * Konfigurasi pembaruan sistem.
 *
 * Sumber pembaruan dikunci ke satu repositori resmi. Jangan pernah mengisi
 * nilai ini dari input pengguna agar penyerang tidak dapat mengarahkan
 * aplikasi ke arsip berbahaya.
 */
return [
    'repository' => 'dewecorp/superadmin_simad',
    'branch' => 'main',
    'allowed_authors' => ['dewecorp'],
    'allowed_author_emails' => ['ibnuhasan3@gmail.com'],
    'api_base' => 'https://api.github.com',
    'archive_base' => 'https://codeload.github.com',
    'allowed_hosts' => ['api.github.com', 'codeload.github.com'],
    'max_archive_bytes' => 50 * 1024 * 1024,
    'max_files' => 4000,
    'max_file_bytes' => 4 * 1024 * 1024,
    'allowed_top_level' => [
        'app', 'config', 'database', 'docs', 'public', 'resources', 'routes', 'scripts', 'tests',
    ],
    'allowed_root_files' => ['version.json', 'readme.md', '.env.example', '.gitignore'],
    'allowed_extensions' => [
        'php', 'js', 'css', 'json', 'md', 'txt', 'sql', 'html', 'xml', 'yml', 'yaml', 'csv', 'map',
        'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico', 'woff', 'woff2', 'ttf', 'eot',
    ],
    'denied_paths' => [
        '.env', '.env.local', '.env.production', '.git', 'storage', 'vendor', 'node_modules',
        'auth.json', 'config/signing_public_keys.php', 'public/uploads', 'public/cache',
        '.htaccess', 'public/.htaccess',
    ],
];
