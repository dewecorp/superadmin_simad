<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/**
 * Applies SQL schema migrations. Shared by the CLI script and the web installer
 * so a fresh installation can prepare its database without a terminal.
 */
final class MigrationService
{
    /**
     * @return list<array{name:string,status:string,message:string}>
     */
    public static function run(PDO $pdo): array
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(191) NOT NULL UNIQUE, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        $applied = array_column($pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_ASSOC), 'migration');
        $files = glob(SBM_ROOT . '/database/migrations/*.sql') ?: [];
        sort($files);

        $results = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $applied, true)) {
                $results[] = ['name' => $name, 'status' => 'skipped', 'message' => 'Sudah diterapkan'];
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
                $results[] = ['name' => $name, 'status' => 'applied', 'message' => 'Diterapkan'];
            } catch (Throwable $e) {
                $results[] = ['name' => $name, 'status' => 'failed', 'message' => $e->getMessage()];
                throw new InstallerException('Migrasi ' . $name . ' gagal: ' . $e->getMessage(), 0, $e);
            }
        }

        return $results;
    }
}
