<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$db = config('db');
try {
    $root = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=%s', $db['host'], $db['port'], $db['charset']),
        $db['username'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $root->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $db['database']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    echo "Database siap: {$db['database']}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Gagal membuat database: " . $e->getMessage() . "\n");
    exit(1);
}

$pdo = Database::pdo();
$pdo->exec('CREATE TABLE IF NOT EXISTS migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(191) NOT NULL UNIQUE, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$applied = array_column($pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_ASSOC), 'migration');
$files = glob(SBM_ROOT . '/database/migrations/*.sql') ?: [];
sort($files);

foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) {
        echo "Lewati (sudah diterapkan): {$name}\n";
        continue;
    }
    $sql = (string) file_get_contents($file);
    // Remove whole-line SQL comments so a comment block before the first
    // statement is not mistaken for that statement.
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
    try {
        // MySQL DDL causes implicit commits, so migrations are not wrapped in a transaction.
        foreach ($statements as $statement) {
            $statement = trim($statement);
            if ($statement === '' || str_starts_with($statement, '--')) {
                continue;
            }
            $pdo->exec($statement);
        }
        $stmt = $pdo->prepare('INSERT INTO migrations (migration) VALUES (?)');
        $stmt->execute([$name]);
        echo "Diterapkan: {$name}\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "Gagal menerapkan {$name}: " . $e->getMessage() . "\n");
        exit(1);
    }
}

echo "Migrasi selesai.\n";
