<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Per-installation update policy and update entitlement resolution.
 *
 * License type and update entitlement are deliberately separate:
 * a perpetual license may still have `paid_upgrade` updates, while an
 * internal license normally has `included`.
 */
final class UpdateService
{
    public const POLICIES = ['LATEST_ALLOWED', 'APPROVAL_REQUIRED', 'PINNED_VERSION'];
    public const DEFAULT_POLICY = 'APPROVAL_REQUIRED';

    public static function policyOf(array $installation): string
    {
        $policy = (string) ($installation['update_policy'] ?? '');
        if (!in_array($policy, self::POLICIES, true)) {
            $policy = (string) setting('update_default_policy', self::DEFAULT_POLICY);
        }
        return in_array($policy, self::POLICIES, true) ? $policy : self::DEFAULT_POLICY;
    }

    public static function entitlementOf(?array $license): string
    {
        if (!$license) {
            return 'none';
        }
        return LicenseService::updateEntitlement($license);
    }

    public static function activeLicense(?array $license): bool
    {
        if (!$license) {
            return false;
        }
        if (in_array((string) $license['status'], ['suspended', 'cancelled', 'expired'], true)) {
            return false;
        }
        $status = LicenseService::effectiveStatus($license);
        return in_array($status, ['active', 'renewal_due', 'grace'], true);
    }

    /**
     * @return array{0:bool,1:string}
     */
    public static function checkEntitlement(?array $license): array
    {
        if (!$license) {
            return [false, 'license_not_found'];
        }
        if (!self::activeLicense($license)) {
            return [false, 'license_inactive'];
        }
        $entitlement = self::entitlementOf($license);
        if ($entitlement === 'none') {
            return [false, 'update_not_entitled'];
        }
        return [true, 'ok'];
    }

    public static function packageCodeForLicense(?array $license): ?string
    {
        if (!$license) {
            return null;
        }
        $code = Database::value('SELECT code FROM packages WHERE id = ? AND deleted_at IS NULL', [(int) $license['package_id']]);
        return $code !== null ? (string) $code : null;
    }

    public static function targetPackageCodes(int $releaseId): array
    {
        $rows = Database::fetchAll(
            'SELECT p.code FROM release_target_packages rtp JOIN packages p ON p.id = rtp.package_id WHERE rtp.release_id = ? ORDER BY p.code',
            [$releaseId]
        );
        if ($rows) {
            return array_map(static fn ($row) => (string) $row['code'], $rows);
        }
        $json = Database::value('SELECT target_package_codes FROM software_releases WHERE id = ?', [$releaseId]);
        if (is_string($json) && $json !== '') {
            $codes = json_decode($json, true);
            if (is_array($codes)) {
                return array_values(array_filter(array_map('strval', $codes)));
            }
        }
        return [];
    }

    public static function releaseSupportsPackage(array $release, ?string $packageCode): bool
    {
        $codes = self::targetPackageCodes((int) $release['id']);
        if (!$codes) {
            return true; // No target restriction: applies to all packages.
        }
        return $packageCode !== null && in_array($packageCode, $codes, true);
    }

    /**
     * @return array{0:bool,1:string}
     */
    public static function compatibility(array $release, array $installation): array
    {
        $current = trim((string) ($installation['app_version'] ?? ''));
        $minVersion = trim((string) ($release['min_version'] ?? ''));
        if ($current !== '' && $minVersion !== '' && self::compareVersions($current, $minVersion) < 0) {
            return [false, 'min_version_not_met'];
        }
        $php = trim((string) ($installation['php_version'] ?? ''));
        $minPhp = trim((string) ($release['min_php_version'] ?? ''));
        if ($php !== '' && $minPhp !== '' && version_compare($php, $minPhp, '<')) {
            return [false, 'php_version_not_supported'];
        }
        return [true, 'ok'];
    }

    /**
     * Resolve the release an installation is allowed to install under its policy.
     *
     * @return array{release:?array,allowed:bool,reason:string,policy:string,entitlement:string}
     */
    public static function resolve(array $installation, ?array $license): array
    {
        $policy = self::policyOf($installation);
        $entitlement = self::entitlementOf($license);
        [$entitled, $reason] = self::checkEntitlement($license);
        $base = ['release' => null, 'allowed' => false, 'reason' => $reason, 'policy' => $policy, 'entitlement' => $entitlement];
        if (!$entitled) {
            return $base;
        }
        $packageCode = self::packageCodeForLicense($license);
        $channel = (string) ($installation['update_channel'] ?? 'stable');
        if (!in_array($channel, ['stable', 'beta', 'security'], true)) {
            $channel = 'stable';
        }

        if ($policy === 'PINNED_VERSION') {
            $pinned = trim((string) ($installation['pinned_version'] ?? ''));
            if ($pinned === '') {
                return array_merge($base, ['reason' => 'pinned_version_missing']);
            }
            $release = Database::fetch(
                "SELECT * FROM software_releases WHERE version = ? AND status = 'published' AND deleted_at IS NULL LIMIT 1",
                [$pinned]
            );
            if (!$release) {
                return array_merge($base, ['reason' => 'pinned_release_not_found']);
            }
            [$ok, $why] = self::compatibility($release, $installation);
            if (!$ok) {
                return array_merge($base, ['release' => $release, 'reason' => $why]);
            }
            if (!self::releaseSupportsPackage($release, $packageCode)) {
                return array_merge($base, ['release' => $release, 'reason' => 'package_not_supported']);
            }
            return array_merge($base, ['release' => $release, 'allowed' => true, 'reason' => 'ok']);
        }

        // Approval-required releases are assigned through update_deployments.
        $assigned = Database::fetch(
            "SELECT r.*, ud.id AS deployment_id FROM update_deployments ud
             JOIN software_releases r ON r.id = ud.release_id
             WHERE ud.installation_id = ? AND ud.status IN ('pending','downloading')
               AND r.status = 'published' AND r.deleted_at IS NULL
             ORDER BY r.created_at DESC LIMIT 1",
            [(int) $installation['id']]
        );
        if ($policy === 'APPROVAL_REQUIRED') {
            if (!$assigned) {
                return array_merge($base, ['reason' => 'approval_required']);
            }
            if (!self::releaseSupportsPackage($assigned, $packageCode)) {
                return array_merge($base, ['release' => $assigned, 'reason' => 'package_not_supported']);
            }
            [$ok, $why] = self::compatibility($assigned, $installation);
            return array_merge($base, ['release' => $assigned, 'allowed' => $ok, 'reason' => $ok ? 'ok' : $why]);
        }

        // LATEST_ALLOWED prefers an explicitly approved deployment, then the
        // newest compatible published release on the configured channel.
        if ($assigned) {
            [$ok, $why] = self::compatibility($assigned, $installation);
            if ($ok && self::releaseSupportsPackage($assigned, $packageCode)) {
                return array_merge($base, ['release' => $assigned, 'allowed' => true, 'reason' => 'ok']);
            }
        }
        if (setting('update_require_signature', '1') === '1') {
            $signatureClause = "AND r.signature IS NOT NULL AND r.signature <> ''";
        } else {
            $signatureClause = '';
        }
        $candidates = Database::fetchAll(
            "SELECT r.* FROM software_releases r
             WHERE r.status = 'published' AND r.deleted_at IS NULL
               AND r.channel IN (?, 'security') {$signatureClause}
             ORDER BY r.created_at DESC LIMIT 20",
            [$channel]
        );
        $compatibleButInstalled = false;
        foreach ($candidates as $candidate) {
            if (!self::releaseSupportsPackage($candidate, $packageCode)) {
                continue;
            }
            [$ok, $why] = self::compatibility($candidate, $installation);
            if (!$ok) {
                continue;
            }
            // Never offer a release that the installation already runs (or an
            // older one). Otherwise SIMAD would report a permanent update even
            // though nothing newer exists.
            if (self::installedAtLeast((string) ($installation['app_version'] ?? ''), (string) $candidate['version'])) {
                $compatibleButInstalled = true;
                continue;
            }
            return array_merge($base, ['release' => $candidate, 'allowed' => true, 'reason' => 'ok']);
        }
        return array_merge($base, ['reason' => $compatibleButInstalled ? 'up_to_date' : 'no_compatible_release']);
    }

    /**
     * True when the installed version is the same as, or newer than, the
     * candidate. Only compares versions that use the same format family so a
     * timestamp version is never compared against a semantic version.
     */
    private static function installedAtLeast(string $current, string $candidate): bool
    {
        $current = trim($current);
        $candidate = trim($candidate);
        if ($current === '' || $candidate === '') {
            return false;
        }
        if ($current === $candidate) {
            return true;
        }
        if (!preg_match('/^\d+(\.\d+)*$/', $current) || !preg_match('/^\d+(\.\d+)*$/', $candidate)) {
            return false;
        }
        $currentParts = explode('.', $current);
        $candidateParts = explode('.', $candidate);
        if (count($currentParts) !== count($candidateParts)) {
            return false;
        }
        if (count($currentParts) === 1 && strlen($current) !== strlen($candidate)) {
            return false;
        }
        return self::compareVersions($current, $candidate) >= 0;
    }

    /**
     * Sinkronkan deployment yang masih pending dengan versi aplikasi yang
     * benar-benar dilaporkan instalasi. Ini penting karena updater manual SIMAD
     * tidak selalu mengirim laporan installed eksplisit ke Superadmin.
     */
    public static function reconcileDeployments(?int $installationId = null): int
    {
        $sql = "SELECT ud.id, ud.installation_id, ud.release_id, ud.target_version, i.app_version
                FROM update_deployments ud
                JOIN installations i ON i.id = ud.installation_id
                WHERE ud.status IN ('pending', 'downloading')
                  AND ud.target_version IS NOT NULL AND ud.target_version <> ''
                  AND i.app_version IS NOT NULL AND i.app_version <> ''";
        $params = [];
        if ($installationId !== null) {
            $sql .= ' AND ud.installation_id = ?';
            $params[] = $installationId;
        }
        $rows = Database::fetchAll($sql, $params);
        if (!$rows) {
            return 0;
        }
        $now = date('Y-m-d H:i:s');
        $reconciled = 0;
        foreach ($rows as $row) {
            if (!self::installedAtLeast((string) $row['app_version'], (string) $row['target_version'])) {
                continue;
            }
            Database::update('update_deployments', [
                'status' => 'installed',
                'installed_at' => $now,
                'health_status' => 'ok',
                'updated_at' => $now,
            ], 'id = ?', [(int) $row['id']]);
            Database::update('installations', [
                'current_release_id' => (int) $row['release_id'],
                'last_update_status' => 'installed',
                'maintenance_mode' => 0,
                'updated_at' => $now,
            ], 'id = ?', [(int) $row['installation_id']]);
            $reconciled++;
        }
        return $reconciled;
    }

    /**
     * Compare version strings without float precision loss.
     *
     * Timestamp-style versions such as 20261129104945 exceed the precision of
     * PHP floats, so version_compare() reports two different values as equal.
     * All-digit versions are therefore compared as length-then-lexicographic
     * ASCII strings; everything else keeps version_compare() semantics.
     */
    private static function compareVersions(string $a, string $b): int
    {
        $a = trim($a);
        $b = trim($b);
        if ($a !== '' && $b !== '' && ctype_digit($a) && ctype_digit($b)) {
            $length = strlen($a) <=> strlen($b);
            if ($length !== 0) {
                return $length;
            }
            $cmp = strcmp($a, $b);
            return $cmp < 0 ? -1 : ($cmp > 0 ? 1 : 0);
        }
        return version_compare($a, $b);
    }

    /**
     * @return array{0:bool,1:string}
     */
    public static function checkDownload(array $installation, ?array $license, int $releaseId): array
    {
        $release = Database::fetch("SELECT * FROM software_releases WHERE id = ? AND status = 'published' AND deleted_at IS NULL", [$releaseId]);
        if (!$release) {
            return [false, 'release_not_found'];
        }
        [$entitled, $reason] = self::checkEntitlement($license);
        if (!$entitled) {
            return [false, $reason];
        }
        $packageCode = self::packageCodeForLicense($license);
        if (!self::releaseSupportsPackage($release, $packageCode)) {
            return [false, 'package_not_supported'];
        }
        [$compatible, $why] = self::compatibility($release, $installation);
        if (!$compatible) {
            return [false, $why];
        }
        $policy = self::policyOf($installation);
        if ($policy === 'APPROVAL_REQUIRED') {
            $assigned = Database::value(
                "SELECT COUNT(*) FROM update_deployments WHERE installation_id = ? AND release_id = ? AND status IN ('pending','downloading')",
                [(int) $installation['id'], $releaseId]
            );
            if ((int) $assigned === 0) {
                return [false, 'approval_required'];
            }
        }
        if ($policy === 'PINNED_VERSION') {
            $pinned = trim((string) ($installation['pinned_version'] ?? ''));
            if ($pinned === '' || $pinned !== (string) $release['version']) {
                return [false, 'pinned_version_mismatch'];
            }
        }
        if (setting('update_require_signature', '1') === '1' && trim((string) ($release['signature'] ?? '')) === '') {
            return [false, 'signature_missing'];
        }
        return [true, 'ok'];
    }

    public static function setPolicy(int $installationId, string $policy, ?string $pinnedVersion, ?int $adminId, ?string $notes = null): void
    {
        if (!in_array($policy, self::POLICIES, true)) {
            throw new \RuntimeException('Kebijakan update tidak valid.');
        }
        $installation = Database::fetch('SELECT * FROM installations WHERE id = ? AND deleted_at IS NULL', [$installationId]);
        if (!$installation) {
            throw new \RuntimeException('Instalasi tidak ditemukan.');
        }
        $pinned = trim((string) $pinnedVersion);
        if ($policy === 'PINNED_VERSION') {
            if ($pinned === '') {
                throw new \RuntimeException('Versi pin wajib diisi untuk kebijakan PINNED_VERSION.');
            }
            $exists = Database::value("SELECT COUNT(*) FROM software_releases WHERE version = ? AND status = 'published' AND deleted_at IS NULL", [$pinned]);
            if ((int) $exists === 0) {
                throw new \RuntimeException('Versi pin harus rilis yang sudah dipublikasikan.');
            }
        } else {
            $pinned = '';
        }
        $now = date('Y-m-d H:i:s');
        Database::transaction(function () use ($installation, $installationId, $policy, $pinned, $adminId, $notes, $now): void {
            Database::update('installations', [
                'update_policy' => $policy,
                'pinned_version' => $pinned !== '' ? $pinned : null,
                'updated_at' => $now,
            ], 'id = ?', [$installationId]);
            Database::insert('installation_update_policy_histories', [
                'installation_id' => $installationId,
                'old_policy' => $installation['update_policy'] ?? null,
                'new_policy' => $policy,
                'old_pinned_version' => $installation['pinned_version'] ?? null,
                'new_pinned_version' => $pinned !== '' ? $pinned : null,
                'admin_id' => $adminId,
                'notes' => $notes ? mb_substr($notes, 0, 255) : null,
                'created_at' => $now,
            ]);
        });
    }

    /**
     * Hapus permanen rilis beserta file arsip dan relasi turunannya.
     * Rilis yang dihapus dapat diimpor kembali dari sumber resmi.
     *
     * @param int[] $ids
     * @return array{deleted:int,versions:string[],files:int}
     */
    public static function deleteReleases(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return ['deleted' => 0, 'versions' => [], 'files' => 0];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $releases = Database::fetchAll(
            "SELECT id, version, archive_path FROM software_releases WHERE id IN ({$placeholders})",
            $ids
        );
        if (!$releases) {
            return ['deleted' => 0, 'versions' => [], 'files' => 0];
        }
        $releaseIds = array_map('intval', array_column($releases, 'id'));
        $versionById = [];
        $versions = [];
        $paths = [];
        foreach ($releases as $release) {
            $rid = (int) $release['id'];
            $versionById[$rid] = (string) $release['version'];
            $versions[] = (string) $release['version'];
            if (!empty($release['archive_path'])) {
                $paths[] = (string) $release['archive_path'];
            }
        }
        $releasePlaceholders = implode(',', array_fill(0, count($releaseIds), '?'));
        $files = Database::fetchAll(
            "SELECT release_id, file_path FROM release_files WHERE release_id IN ({$releasePlaceholders})",
            $releaseIds
        );
        foreach ($files as $file) {
            if (!empty($file['file_path'])) {
                $paths[] = (string) $file['file_path'];
            }
        }

        Database::transaction(function () use ($releaseIds, $releasePlaceholders): void {
            $now = date('Y-m-d H:i:s');
            Database::query(
                "UPDATE installations SET current_release_id = NULL, updated_at = ? WHERE current_release_id IN ({$releasePlaceholders})",
                array_merge([$now], $releaseIds)
            );
            Database::delete('software_releases', "id IN ({$releasePlaceholders})", $releaseIds);
        });

        $deletedFiles = 0;
        foreach (array_values(array_unique($paths)) as $path) {
            $deletedFiles += self::deleteReleaseFile($path);
        }
        foreach (array_values(array_unique($versionById)) as $version) {
            self::deleteReleaseDirectory($version);
        }

        return ['deleted' => count($releaseIds), 'versions' => $versions, 'files' => $deletedFiles];
    }

    private static function deleteReleaseFile(string $relativePath): int
    {
        $clean = str_replace(['..', '\\'], ['', '/'], trim($relativePath));
        if (!str_starts_with($clean, 'releases/')) {
            return 0;
        }
        $absolute = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (is_file($absolute)) {
            @unlink($absolute);
            return 1;
        }
        return 0;
    }

    private static function deleteReleaseDirectory(string $version): void
    {
        $safeVersion = basename(str_replace('\\', '/', trim($version)));
        if ($safeVersion === '' || $safeVersion === '.' || $safeVersion === '..') {
            return;
        }
        $root = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'releases';
        $directory = $root . DIRECTORY_SEPARATOR . $safeVersion;
        if (!is_dir($directory) || is_link($directory)) {
            return;
        }
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $directory . DIRECTORY_SEPARATOR . $entry;
            if (is_file($path) && !is_link($path)) {
                @unlink($path);
            }
        }
        @rmdir($directory);
    }

    public static function recordClientEvent(array $installation, ?array $license, ?int $releaseId, string $action, string $status, array $extra = []): void
    {
        Database::insert('simad_update_clients', array_merge([
            'installation_id' => (int) $installation['id'],
            'license_id' => $license ? (int) $license['id'] : null,
            'release_id' => $releaseId,
            'action' => mb_substr($action, 0, 30),
            'status' => mb_substr($status, 0, 30),
            'from_version' => $installation['app_version'] ?? null,
            'to_version' => $extra['to_version'] ?? null,
            'signature_verified' => !empty($extra['signature_verified']) ? 1 : 0,
            'checksum_verified' => !empty($extra['checksum_verified']) ? 1 : 0,
            'backup_path' => $extra['backup_path'] ?? null,
            'backup_db_path' => $extra['backup_db_path'] ?? null,
            'health_status' => $extra['health_status'] ?? null,
            'message' => isset($extra['message']) ? mb_substr((string) $extra['message'], 0, 2000) : null,
            'ip_address' => $extra['ip_address'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]));
    }
}
