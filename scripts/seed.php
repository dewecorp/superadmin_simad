<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\Database;
use App\Services\SeederService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

try {
    SeederService::run(Database::pdo());
} catch (Throwable $e) {
    fwrite(STDERR, 'Seed gagal: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "Seed selesai. Buat akun pemilik melalui halaman /install atau scripts/create_admin.php.\n";
