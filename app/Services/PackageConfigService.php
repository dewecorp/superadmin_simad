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
            "SELECT p.id, p.code, p.name, p.distribution, p.sale_model, p.is_internal, p.is_trial, p.is_addon,
                    p.institution_limit, p.user_limit, p.storage_limit_gb, p.duration_days
             FROM packages p JOIN products pr ON pr.id = p.product_id
             WHERE p.deleted_at IS NULL AND p.status = 'active' AND pr.status = 'active'
             ORDER BY p.sort_order, p.code"
        );
        $activeCodes = FeatureRegistryService::activeCodes();
        $assignments = Database::fetchAll(
            "SELECT pf.package_id, f.code
             FROM package_features pf JOIN features f ON f.id = pf.feature_id
             WHERE f.deleted_at IS NULL AND f.status = 'active'
             ORDER BY pf.sort_order, f.code"
        );
        $byPackage = [];
        foreach ($assignments as $row) {
            $byPackage[(int) $row['package_id']][] = $row['code'];
        }

        $snapshotPackages = [];
        foreach ($packages as $package) {
            $codes = (int) $package['is_internal'] === 1
                ? $activeCodes
                : ($byPackage[(int) $package['id']] ?? []);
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
                'is_addon' => (int) ($package['is_addon'] ?? 0) === 1,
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
        $addons = [];
        $features = [];
        if ($license) {
            $byId = [];
            foreach ($snapshot['packages'] as $candidate) {
                $byId[(int) $candidate['id']] = $candidate;
            }
            $package = $byId[(int) $license['package_id']] ?? null;
            if ($package) {
                $features = $package['features'] ?? [];
            }
            $rows = Database::fetchAll(
                "SELECT pk.id
                 FROM license_addons la JOIN packages pk ON pk.id = la.package_id
                 WHERE la.license_id = ? AND la.status = 'active'
                   AND pk.deleted_at IS NULL AND pk.status = 'active' AND pk.is_addon = 1
                 ORDER BY la.id",
                [(int) $license['id']]
            );
            foreach ($rows as $row) {
                $addon = $byId[(int) $row['id']] ?? null;
                if ($addon) {
                    $addons[] = $addon;
                    foreach ($addon['features'] ?? [] as $code) {
                        $features[] = $code;
                    }
                }
            }
        }
        $features = array_values(array_unique($features));
        sort($features);
        return [
            'config_version' => (int) $version['version'],
            'checksum' => $version['checksum'],
            'generated_at' => $version['created_at'],
            'package' => $package,
            'addons' => $addons,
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
