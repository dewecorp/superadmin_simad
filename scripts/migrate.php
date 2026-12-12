<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Services\MigrationService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$db = config('db');
$dsn = sprintf('mysql:host=%s;port=%d;charset=%s', $db['host'], $db['port'], $db['charset']);
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];

try {
    // Cara normal (termasuk cPanel): database sudah dibuat lewat MySQL Databases.
    $pdo = new PDO($dsn . ';dbname=' . $db['database'], $db['username'], $db['password'], $options);
    echo "Database siap: {$db['database']}\n";
} catch (Throwable $connectError) {
    // Fallback untuk instalasi lokal: user punya izin membuat database.
    try {
        $root = new PDO($dsn, $db['username'], $db['password'], $options);
        $root->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $db['database']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = new PDO($dsn . ';dbname=' . $db['database'], $db['username'], $db['password'], $options);
        echo "Database dibuat: {$db['database']}\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "Database belum dapat diakses: {$db['database']}\n");
        fwrite(STDERR, "Di cPanel, buat database dan user lewat MySQL Databases, tambahkan user ke database, lalu cocokkan DB_HOST/DB_DATABASE/DB_USERNAME/DB_PASSWORD di .env.\n");
        fwrite(STDERR, "Detail: " . $e->getMessage() . "\n");
        exit(1);
    }
}

try {
    foreach (MigrationService::run($pdo) as $result) {
        echo $result['status'] === 'skipped'
            ? "Lewati (sudah diterapkan): {$result['name']}\n"
            : "Diterapkan: {$result['name']}\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

echo "Migrasi selesai.\n";
