<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class PackageConfigService
{
    public const SCHEMA_VERSION = 1;

    /**
     * Build the canonical package entitlement snapshot from the database.
     * Only Owner-approved (active) features are ever exported.
     */
    public static function buildSnapshot(): array
    {
        $packages = Database::fetchAll(
            "SELECT p.id, p.code, p.name, p.distribution, p.sale_model, p.is_internal, p.is_trial,
                    p.institution_limit, p.user_limit, p.storage_limit_gb, p.duration_days
             FROM packages p JOIN products pr ON pr.id = p.product_id
             WHERE p.deleted_at IS NULL AND p.status = 'active' AND pr.status = 'active'
             ORDER BY p.sort_order, p.code"
        );
        $assignments = Database::fetchAll(
            "SELECT pf.package_id, f.code, f.internal_only
             FROM package_features pf JOIN features f ON f.id = pf.feature_id
             WHERE f.deleted_at IS NULL AND f.status = 'active'
             ORDER BY pf.sort_order, f.code"
        );
        $byPackage = [];
        foreach ($assignments as $row) {
            $byPackage[(int) $row['package_id']][(int) $row['internal_only'] ? 1 : 0][] = $row['code'];
        }

        $snapshotPackages = [];
        foreach ($packages as $package) {
            // Internal packages follow the same explicit assignment list as any
            // other package. Owner decisions to reduce internal features must be
            // honored instead of silently granting every active feature.
            $isInternal = (int) $package['is_internal'] === 1;
            $codes = $byPackage[(int) $package['id']][0] ?? [];
            if ($isInternal) {
                $codes = array_merge($codes, $byPackage[(int) $package['id']][1] ?? []);
            }
            $codes = array_values(array_unique($codes));
            sort($codes);
            $snapshotPackages[] = [
                'id' => (int) $package['id'],
                'code' => $package['code'],
                'name' => $package['name'],
                'distribution' => $package['distribution'],
                'sale_model' => ($package['sale_model'] ?? 'subscription') === 'perpetual' ? 'perpetual' : 'subscription',
                'is_internal' => (int) $package['is_internal'] === 1,
                'is_trial' => (int) $package['is_trial'] === 1,
                'features' => $codes,
                'limits' => [
                    'duration_days' => (int) $package['duration_days'],
                    'institution_limit' => $package['institution_limit'] !== null ? (int) $package['institution_limit'] : null,
                    'user_limit' => $package['user_limit'] !== null ? (int) $package['user_limit'] : null,
                    'storage_limit_gb' => $package['storage_limit_gb'] !== null ? (int) $package['storage_limit_gb'] : null,
                ],
            ];
        }

        return [
            'schema' => self::SCHEMA_VERSION,
            'packages' => $snapshotPackages,
        ];
    }

    public static function canonical(array $snapshot): string
    {
        return json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    public static function checksum(array $snapshot): string
    {
        return hash('sha256', self::canonical($snapshot));
    }

    public static function latest(): ?array
    {
        return Database::fetch('SELECT * FROM package_config_versions ORDER BY version DESC LIMIT 1');
    }

    /**
     * Persist a new configuration version when the canonical snapshot changes.
     * Feature removals are intentional Owner decisions; nothing is auto-enabled.
     */
    public static function publish(?string $reason = null, ?int $adminId = null): array
    {
        $result = Database::transaction(function () use ($reason, $adminId): array {
            $snapshot = self::buildSnapshot();
            $canonical = self::canonical($snapshot);
            $checksum = hash('sha256', $canonical);
            $latest = Database::fetch('SELECT * FROM package_config_versions ORDER BY version DESC LIMIT 1');
            if ($latest && hash_equals((string) $latest['checksum'], $checksum)) {
                $latest['_created'] = false;
                return $latest;
            }
            $version = $latest ? ((int) $latest['version'] + 1) : 1;
            $id = Database::insert('package_config_versions', [
                'version' => $version,
                'checksum' => $checksum,
                'snapshot' => $canonical,
                'reason' => $reason ? mb_substr($reason, 0, 191) : null,
                'created_by' => $adminId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $row = Database::fetch('SELECT * FROM package_config_versions WHERE id = ?', [$id]);
            $row['_created'] = true;
            return $row;
        });
        if (!empty($result['_created']) && (string) setting('sync_auto_request', '1') === '1') {
            FeatureRegistryService::requestSync();
        }
        unset($result['_created']);
        return $result;
    }

    public static function current(): array
    {
        $latest = self::latest();
        if ($latest) {
            return $latest;
        }
        return self::publish('Konfigurasi awal', null);
    }

    /**
     * Entitlements for the package attached to an installation license.
     */
    public static function forLicense(?array $license): array
    {
        $version = self::current();
        $snapshot = json_decode((string) $version['snapshot'], true) ?: ['schema' => self::SCHEMA_VERSION, 'packages' => []];
        $package = null;
        $granted = [];
        if ($license) {
            foreach ($snapshot['packages'] as $candidate) {
                if ((int) $candidate['id'] === (int) $license['package_id']) {
                    $package = $candidate;
                    break;
                }
            }
            // Fitur khusus pelanggan tidak ada di snapshot paket global karena
            // hanya boleh berlaku untuk lisensi yang mengajukan.
            $granted = LicenseService::grantedFeatureCodes((int) $license['id']);
        }
        $features = array_values(array_unique(array_merge($package['features'] ?? [], $granted)));
        if (!$package || empty($package['is_internal'])) {
            // Fitur khusus proyek utama tidak pernah diberikan ke paket pelanggan.
            $internalCodes = Database::fetchAll('SELECT code FROM features WHERE deleted_at IS NULL AND internal_only = 1');
            $internalSet = array_flip(array_map(static fn ($row) => (string) $row['code'], $internalCodes));
            $features = array_values(array_filter(
                $features,
                static fn ($code) => !isset($internalSet[(string) $code])
            ));
            $granted = array_values(array_filter(
                $granted,
                static fn ($code) => !isset($internalSet[(string) $code])
            ));
        }
        sort($features);
        return [
            'config_version' => (int) $version['version'],
            'checksum' => $version['checksum'],
            'generated_at' => $version['created_at'],
            'package' => $package,
            'granted_features' => $granted,
            'features' => $features,
        ];
    }

    public static function packageTypeSummary(): array
    {
        $rows = Database::fetchAll(
            "SELECT p.code, p.name, p.is_internal, p.is_trial,
                    (SELECT COUNT(*) FROM package_features pf JOIN features f ON f.id = pf.feature_id WHERE pf.package_id = p.id AND f.status = 'active') AS feature_count
             FROM packages p WHERE p.deleted_at IS NULL AND p.status = 'active' ORDER BY p.sort_order, p.code"
        );
        return $rows;
    }
}
