<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use PDOException;

final class SimadProfileService
{
    /**
     * Profil madrasah hasil sinkronisasi heartbeat untuk satu pelanggan.
     * Data tersimpan di Superadmin, jadi tetap tampil walau DB SIMAD hosting
     * tidak bisa diakses langsung dari server ini.
     */
    public static function forCustomer(int $customerId): ?array
    {
        $row = Database::fetch(
            'SELECT i.*, c.name AS customer_name, c.npsn AS customer_npsn, c.head_name AS customer_head_name,
                    c.email AS customer_email, c.address AS customer_address
             FROM institutions i
             JOIN customers c ON c.id = i.customer_id
             WHERE i.customer_id = ? AND i.deleted_at IS NULL
             LIMIT 1',
            [$customerId]
        );

        if ($row) {
            $profile = [
                'nama_madrasah' => self::firstFilled($row['name'] ?? null, $row['customer_name'] ?? null),
                'npsn' => self::firstFilled($row['npsn'] ?? null, $row['customer_npsn'] ?? null),
                'kepala_madrasah' => self::firstFilled($row['head_name'] ?? null, $row['customer_head_name'] ?? null),
                'alamat' => self::firstFilled($row['address'] ?? null, $row['customer_address'] ?? null),
                'email_madrasah' => self::firstFilled($row['email'] ?? null, $row['customer_email'] ?? null),
            ];
            if (array_filter($profile, static fn ($value) => $value !== null && $value !== '') !== []) {
                return $profile;
            }
        }

        // Cadangan untuk data lama yang belum pernah sinkron profil.
        return self::profile();
    }

    private static function firstFilled(?string $primary, ?string $fallback): ?string
    {
        $primary = trim((string) $primary);
        if ($primary !== '') {
            return $primary;
        }
        $fallback = trim((string) $fallback);

        return $fallback !== '' ? $fallback : null;
    }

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
