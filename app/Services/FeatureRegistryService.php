<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class FeatureRegistryService
{
    public const STATUSES = ['unassigned', 'active', 'inactive'];

    /**
     * Receive a feature manifest from an activated SIMAD installation.
     * Existing feature identities are never deleted when a menu label changes.
     *
     * @return array{manifest_version:?string,received:int,created:int,updated:int}
     */
    public static function sync(array $installation, ?array $license, array $payload, string $ip): array
    {
        $manifestVersion = isset($payload['manifest_version']) ? mb_substr(trim((string) $payload['manifest_version']), 0, 40) : null;
        $features = $payload['features'] ?? [];
        if (!is_array($features)) {
            throw new \InvalidArgumentException('Manifest features harus berupa array.');
        }
        if (count($features) > 1000) {
            throw new \InvalidArgumentException('Manifest terlalu besar (maksimum 1000 fitur).');
        }

        $created = 0;
        $updated = 0;
        $received = 0;
        $now = date('Y-m-d H:i:s');

        Database::transaction(function () use ($features, $now, &$created, &$updated, &$received): void {
            foreach ($features as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $code = strtolower(trim((string) ($entry['code'] ?? '')));
                if (!preg_match('/^[a-z0-9][a-z0-9._-]{1,119}$/', $code)) {
                    continue;
                }
                $received++;
                $name = mb_substr(trim((string) ($entry['name'] ?? $code)), 0, 180);
                $description = trim((string) ($entry['description'] ?? ''));
                $category = mb_substr(trim((string) ($entry['category'] ?? '')), 0, 80);
                $module = mb_substr(trim((string) ($entry['module'] ?? '')), 0, 120);
                $version = mb_substr(trim((string) ($entry['version'] ?? '')), 0, 30);
                $internalOnly = !empty($entry['internal_only']) ? 1 : 0;
                $existing = Database::fetch('SELECT id FROM features WHERE code = ?', [$code]);
                if ($existing) {
                    Database::update('features', [
                        'name' => $name !== '' ? $name : $code,
                        'description' => $description !== '' ? $description : null,
                        'category' => $category !== '' ? $category : null,
                        'module' => $module !== '' ? $module : null,
                        'version' => $version !== '' ? $version : null,
                        'internal_only' => $internalOnly,
                        'last_seen_at' => $now,
                        'updated_at' => $now,
                    ], 'id = ?', [(int) $existing['id']]);
                    $updated++;
                } else {
                    Database::insert('features', [
                        'code' => $code,
                        'name' => $name !== '' ? $name : $code,
                        'description' => $description !== '' ? $description : null,
                        'category' => $category !== '' ? $category : null,
                        'module' => $module !== '' ? $module : null,
                        'version' => $version !== '' ? $version : null,
                        'status' => 'unassigned',
                        'internal_only' => $internalOnly,
                        'source' => 'simad',
                        'first_seen_at' => $now,
                        'last_seen_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $created++;
                }
            }
        });

        Database::insert('feature_sync_logs', [
            'installation_id' => (int) $installation['id'],
            'license_id' => $license ? (int) $license['id'] : null,
            'manifest_version' => $manifestVersion,
            'received_count' => $received,
            'created_count' => $created,
            'updated_count' => $updated,
            'payload_hash' => hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''),
            'ip_address' => $ip,
            'received_at' => $now,
        ]);
        Database::update('installations', [
            'feature_sync_requested_at' => null,
            'last_seen_at' => $now,
            'updated_at' => $now,
        ], 'id = ?', [(int) $installation['id']]);

        return [
            'manifest_version' => $manifestVersion,
            'received' => $received,
            'created' => $created,
            'updated' => $updated,
        ];
    }

    public static function setStatus(int $featureId, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Status fitur tidak valid.');
        }
        Database::update('features', [
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$featureId]);
    }

    public static function requestSync(?int $installationId = null): int
    {
        $now = date('Y-m-d H:i:s');
        $intervalHours = max(1, (int) setting('sync_request_interval_hours', 24));
        $threshold = date('Y-m-d H:i:s', time() - ($intervalHours * 3600));
        $sql = "UPDATE installations SET feature_sync_requested_at = ?, updated_at = ?
                WHERE deleted_at IS NULL AND status = 'active' AND api_secret_encrypted IS NOT NULL
                  AND (feature_sync_requested_at IS NULL OR feature_sync_requested_at < ?)";
        $params = [$now, $now, $threshold];
        if ($installationId !== null) {
            $sql .= ' AND id = ?';
            $params[] = $installationId;
        }
        return Database::query($sql, $params)->rowCount();
    }

    public static function groupedForSelection(bool $activeOnly = true): array
    {
        $sql = 'SELECT * FROM features WHERE deleted_at IS NULL' . ($activeOnly ? " AND status = 'active'" : '') . ' ORDER BY category, name';
        $rows = Database::fetchAll($sql);
        $grouped = [];
        foreach ($rows as $row) {
            $key = trim((string) ($row['category'] ?? ''));
            if ($key === '') {
                $key = 'Lainnya';
            }
            $grouped[$key][] = $row;
        }

        $order = [
            'Dashboard' => 1,
            'Master Data' => 2,
            'Pembelajaran' => 3,
            'Nilai Siswa' => 4,
            'Kehadiran' => 5,
            'Jadwal' => 6,
            'Ekstrakurikuler' => 7,
            'Pramuka' => 8,
            'Pengelolaan Kelas' => 9,
            'Keuangan' => 10,
            'Pembayaran Siswa' => 11,
            'Gaji Guru' => 12,
            'Tabungan' => 13,
            'Honor & Insentif' => 14,
            'Inventaris' => 15,
            'Surat-Surat' => 16,
            'Program Kerja' => 17,
            'Agenda' => 18,
            'Supervisi' => 19,
            'Forum Guru' => 20,
            'Diskusi Kelas' => 21,
            'Integrasi API' => 22,
            'Backup & Restore' => 23,
            'Pengaturan' => 24,
            'Pengguna' => 25,
            'Profil' => 26,
            'Referensi Kurikulum' => 27,
            'Remidial' => 28,
            'Lainnya' => 99,
        ];
        uksort($grouped, static function (string $a, string $b) use ($order): int {
            return ($order[$a] ?? 50) <=> ($order[$b] ?? 50) ?: strcasecmp($a, $b);
        });

        return $grouped;
    }

    public static function activeCodes(): array
    {
        return array_column(
            Database::fetchAll("SELECT code FROM features WHERE deleted_at IS NULL AND status = 'active' ORDER BY code"),
            'code'
        );
    }
}
