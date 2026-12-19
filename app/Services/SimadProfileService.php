<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;

final class SimadProfileService
{
    public static function profile(): ?array
    {
        $host = (string) env('SIMAD_DB_HOST', '127.0.0.1');
        $port = (int) env('SIMAD_DB_PORT', 3306);
        $database = (string) env('SIMAD_DB_DATABASE', 'db_absensi');
        $username = (string) env('SIMAD_DB_USERNAME', 'root');
        $password = (string) env('SIMAD_DB_PASSWORD', '');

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
}
