<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;

final class SimadProfileService
{
    public static function profile(): ?array
    {
        [$host, $port, $database, $username, $password] = self::resolveConnection();

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);
        try {
            $pdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $stmt = $pdo->query('SELECT * FROM tb_profil_madrasah LIMIT 1');
            $row = $stmt->fetch();
            return $row === false ? null : $row;
        } catch (PDOException $e) {
            return null;
        }
    }

    private static function resolveConnection(): array
    {
        $host = (string) (getenv('SIMAD_DB_HOST') ?: ($_SERVER['HTTP_HOST'] ?? '127.0.0.1'));
        $isCli = (php_sapi_name() === 'cli');
        $isLocalHost = in_array($host, ['localhost', '127.0.0.1'], true) || str_contains($host, '.test') || str_contains($host, '.local');

        if ($isCli || $isLocalHost) {
            $host = (string) (getenv('SIMAD_DB_HOST') ?: '127.0.0.1');
            $database = (string) (getenv('SIMAD_DB_DATABASE') ?: 'db_absensi');
            $username = (string) (getenv('SIMAD_DB_USERNAME') ?: 'root');
            $password = (string) (getenv('SIMAD_DB_PASSWORD') ?: '');
        } else {
            $host = (string) (getenv('SIMAD_DB_HOST') ?: (getenv('DB_HOST') ?: 'localhost'));
            $database = (string) (getenv('SIMAD_DB_DATABASE') ?: 'kvzveyrg_simad');
            $username = (string) (getenv('SIMAD_DB_USERNAME') ?: 'kvzveyrg_simad');
            $password = (string) (getenv('SIMAD_DB_PASSWORD') ?: 'sultanfattah26');
        }

        $port = (int) (getenv('SIMAD_DB_PORT') ?: 3306);

        return [$host, $port, $database, $username, $password];
    }
}
