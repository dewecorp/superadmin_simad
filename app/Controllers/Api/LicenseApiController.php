<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiGuard;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\UploadService;
use App\Services\FeatureRegistryService;
use App\Services\LicenseService;
use App\Services\NotificationService;
use App\Services\PackageConfigService;
use App\Services\SigningService;
use App\Services\UpdateService;

final class LicenseApiController extends Controller
{
    public function health(): void
    {
        Response::json([
            'success' => true,
            'service' => 'SIMAD License Server',
            'status' => 'ok',
            'time' => date(DATE_ATOM),
            'version' => '1.0.0',
        ]);
    }

    public function activate(): void
    {
        $installationId = trim((string) $this->request->input('installation_id', ''));
        $token = trim((string) $this->request->input('activation_token', $this->request->input('token', '')));
        $domain = trim((string) $this->request->input('domain', ''));
        $fingerprint = trim((string) $this->request->input('fingerprint', '')) ?: null;
        $version = trim((string) $this->request->input('version', '')) ?: null;
        if ($installationId === '' || $token === '' || $domain === '') {
            Response::json(['success' => false, 'code' => 'invalid_request', 'message' => 'installation_id, activation_token, dan domain wajib diisi.'], 422);
        }
        $result = LicenseService::activate($installationId, $token, $domain, $fingerprint, $version, $this->request->ip());
        if ($result[0] === null) {
            Response::json(['success' => false, 'code' => $result[1], 'message' => $result[2]], 401);
        }
        [$license, $code, $message, $secret] = $result;
        $package = Database::fetch('SELECT * FROM packages WHERE id = ?', [(int) $license['package_id']]);
        $customer = Database::fetch('SELECT name FROM customers WHERE id = ?', [(int) $license['customer_id']]);
        NotificationService::admins(
            'license_activation',
            'Aktivasi lisensi baru',
            ($customer['name'] ?? 'Pelanggan') . ' · ' . $installationId . ' · ' . $license['license_number'],
            '/licenses/' . (int) $license['id']
        );
        $token = $result['perpetual_token'] ?? ($license['perpetual_token'] ?? null);
        ApiGuard::signedJson([
            'success' => true,
            'code' => $code,
            'message' => $message,
            'data' => [
                'license_number' => $license['license_number'],
                'installation_id' => $installationId,
                'api_secret' => $secret,
                'domain' => $license['domain'],
                'license_type' => LicenseService::modelOf($license),
                'update_entitlement' => LicenseService::updateEntitlement($license),
                'package' => $package ? [
                    'code' => $package['code'],
                    'name' => $package['name'],
                    'distribution' => $package['distribution'],
                ] : null,
                'perpetual_token' => $token,
                'token_key_id' => $token ? SigningService::keyId(SigningService::LICENSE) : null,
                'release_signing_key_id' => SigningService::purposeKeyId(SigningService::RELEASE),
                'release_signing_public_key' => SigningService::pinnedPublicKey(SigningService::RELEASE) ?? SigningService::publicKey(SigningService::RELEASE),
                'starts_at' => $license['starts_at'],
                'ends_at' => $license['ends_at'],
                'activated_at' => $license['activated_at'] ?? null,
                'status' => $license['status'],
                'offline_grace_days' => (int) $license['offline_grace_days'],
                'validation_interval_hours' => (int) $license['validation_interval_hours'],
            ],
            'notice' => 'Simpan api_secret pada konfigurasi instalasi. Secret tidak akan ditampilkan lagi.',
        ], $secret);
    }

    public function validateLicense(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $installation = $auth['installation'];
        $license = $auth['license'];
        if (!$license) {
            ApiGuard::signedJson(['success' => false, 'code' => 'license_not_found', 'message' => 'Lisensi tidak ditemukan.'], $auth['secret'], 404);
        }
        [$valid, $status, $message] = LicenseService::validateLicense($license, $installation, $this->request->ip());
        $license = array_merge($license, ['status' => $status]);
        $snapshot = LicenseService::snapshot($license);
        try {
            LicenseService::notifyRenewal($license, $installation);
        } catch (\Throwable $e) {
            error_log('License renewal notification failed: ' . $e->getMessage());
        }
        $package = Database::fetch('SELECT * FROM packages WHERE id = ?', [(int) $license['package_id']]);
        if (LicenseService::isPerpetual($license) && empty($license['perpetual_token']) && !in_array($status, ['suspended', 'cancelled'], true)) {
            try {
                $issued = LicenseService::issuePerpetualToken((int) $license['id']);
                $license['perpetual_token'] = $issued['token'];
            } catch (\Throwable $e) {
                error_log('Perpetual token refresh failed: ' . $e->getMessage());
            }
        }
        $update = UpdateService::resolve($installation, array_merge($license, ['status' => $status]));
        $updateEntitlement = UpdateService::entitlementOf($license);
        ApiGuard::signedJson([
            'success' => true,
            'code' => $valid ? 'valid' : 'invalid',
            'message' => $message,
            'data' => [
                'valid' => $valid,
                'status' => $status,
                'license_number' => $license['license_number'],
                'installation_id' => $installation['installation_id'],
                'domain' => $license['domain'],
                'license_type' => LicenseService::modelOf($license),
                'update_entitlement' => $updateEntitlement,
                'package' => $package['code'] ?? null,
                'package_name' => $package['name'] ?? null,
                'perpetual_token' => $license['perpetual_token'] ?? null,
                'token_key_id' => !empty($license['perpetual_token']) ? SigningService::keyId(SigningService::LICENSE) : null,
                'release_signing_key_id' => SigningService::purposeKeyId(SigningService::RELEASE),
                'release_signing_public_key' => SigningService::pinnedPublicKey(SigningService::RELEASE) ?? SigningService::publicKey(SigningService::RELEASE),
                'starts_at' => $license['starts_at'],
                'ends_at' => $license['ends_at'],
                'activated_at' => $license['activated_at'] ?? null,
                'license' => $snapshot,
                'license_status' => $status,
                'license_ends_at' => $snapshot['ends_at'],
                'license_grace_days' => (int) $snapshot['grace_days'],
                'license_grace_ends_at' => $snapshot['grace_ends_at'],
                'license_days_overdue' => (int) $snapshot['days_overdue'],
                'license_expired' => !empty($snapshot['expired']) ? 1 : 0,
                'read_only' => !empty($snapshot['read_only']) ? 1 : 0,
                'lockdown' => !empty($snapshot['locked']) ? 1 : 0,
                'offline_grace_days' => (int) $license['offline_grace_days'],
                'validation_interval_hours' => (int) $license['validation_interval_hours'],
                'server_time' => date(DATE_ATOM),
                'update_policy' => $update['policy'],
                'latest_allowed_version' => $update['release']['version'] ?? null,
                'update_reason' => $update['reason'],
                'policy' => [
                    'cache_response' => true,
                    'grace_days' => (int) $license['offline_grace_days'],
                    'delete_data_on_expiry' => false,
                ],
            ],
        ], $auth['secret']);
    }

    public function heartbeat(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $installation = $auth['installation'];
        $license = $auth['license'];
        $now = date('Y-m-d H:i:s');
        $profile = $this->request->input('institution_profile', null);
        if (is_string($profile)) {
            $decodedProfile = json_decode($profile, true);
            $profile = is_array($decodedProfile) ? $decodedProfile : null;
        }
        if (is_array($profile)) {
            $name = trim((string) ($profile['name'] ?? ''));
            $profileFields = [
                'name' => $name !== '' ? mb_substr($name, 0, 191) : null,
                'npsn' => $this->profileStringAny($profile, ['npsn', 'npsn_madrasah', 'nomor_npsn'], 30),
                'level' => $this->profileString($profile, 'level', 20),
                'head_name' => $this->profileString($profile, 'head_name', 150),
                'email' => $this->profileString($profile, 'email', 191),
                'address' => $this->profileString($profile, 'address', 5000),
                'updated_at' => $now,
            ];
            $customerFields = array_filter($profileFields, static fn ($value) => $value !== null);
            if ($customerFields !== []) {
                Database::update('customers', $customerFields, 'id = ?', [(int) $installation['customer_id']]);

                // Satu madrasah boleh memiliki beberapa instalasi/client. NPSN sama
                // bukan error; jangan biarkan UNIQUE institutions.npsn mematikan heartbeat.
                $institutionFields = $customerFields;
                $npsn = $institutionFields['npsn'] ?? null;
                if ($npsn !== null) {
                    $owner = Database::fetch(
                        'SELECT customer_id FROM institutions WHERE npsn = ? AND deleted_at IS NULL AND customer_id <> ? LIMIT 1',
                        [$npsn, (int) $installation['customer_id']]
                    );
                    if ($owner) {
                        unset($institutionFields['npsn']);
                        error_log('Institution profile NPSN shared by customer ' . (int) $owner['customer_id'] . ' and customer ' . (int) $installation['customer_id'] . '; heartbeat preserved.');
                    }
                }
                if ($institutionFields !== []) {
                    Database::update('institutions', $institutionFields, 'customer_id = ?', [(int) $installation['customer_id']]);
                }
            }
        }
        $backupLastAtRaw = trim((string) ($this->request->input('backup_last_at', '') ?? ''));
        $backupLastAt = null;
        if ($backupLastAtRaw !== '') {
            $backupTimestamp = strtotime($backupLastAtRaw);
            if ($backupTimestamp !== false && $backupTimestamp > 0) {
                $backupLastAt = date('Y-m-d H:i:s', $backupTimestamp);
            }
        }
        $backupLastSizeMb = $this->nullableNumber('backup_last_size_mb');
        $backupCountRaw = $this->request->input('backup_count', null);
        $backupCount = ($backupCountRaw !== null && $backupCountRaw !== '' && is_numeric($backupCountRaw))
            ? max(0, min(10000, (int) $backupCountRaw))
            : null;
        $backupAutoEnabled = $this->nullableBool('backup_auto_enabled');

        // Laporan penegakan lokal dari SIMAD (opsional; klien baru mengirim).
        $reportedStatus = $this->nullableString('license_status', 30);
        $reportedEndsRaw = $this->nullableString('license_ends_at', 40);
        $reportedEndsAt = null;
        if ($reportedEndsRaw !== null) {
            $ts = strtotime($reportedEndsRaw);
            if ($ts !== false && $ts > 0) $reportedEndsAt = date('Y-m-d H:i:s', $ts);
        }
        $reportedOverdueRaw = $this->request->input('license_days_overdue', null);
        $reportedOverdue = ($reportedOverdueRaw !== null && $reportedOverdueRaw !== '' && is_numeric($reportedOverdueRaw))
            ? max(0, min(36500, (int) $reportedOverdueRaw))
            : null;
        $reportedGraceRaw = $this->request->input('license_grace_days', null);
        $reportedGrace = ($reportedGraceRaw !== null && $reportedGraceRaw !== '' && is_numeric($reportedGraceRaw))
            ? max(0, min(3650, (int) $reportedGraceRaw))
            : null;
        $reportedReadOnly = $this->nullableBool('read_only');
        $reportedLockdown = $this->nullableBool('lockdown');

        // Status lisensi sisi server tetap sumber kebenaran. Simpan perubahan
        // agar dashboard/monitoring tidak menunggu kunjungan halaman lisensi.
        $licenseStatus = $license ? LicenseService::effectiveStatus($license) : 'not_found';
        if ($license && $licenseStatus !== (string) ($license['status'] ?? '')) {
            Database::update('licenses', ['status' => $licenseStatus, 'updated_at' => $now], 'id = ?', [(int) $license['id']]);
            $license['status'] = $licenseStatus;
        }
        $licenseSnapshot = LicenseService::snapshot($license ?: null);
        if ($license) {
            try {
                LicenseService::notifyRenewal($license, $installation);
            } catch (\Throwable $e) {
                error_log('License renewal notification failed: ' . $e->getMessage());
            }
        }

        $payload = [
            'app_version' => $this->nullableString('app_version', 30),
            'php_version' => $this->nullableString('php_version', 30),
            'storage_used_mb' => $this->nullableNumber('storage_used_mb'),
            'storage_limit_mb' => $this->nullableNumber('storage_limit_mb'),
            'backup_status' => $this->nullableEnum('backup_status', ['ok', 'failed', 'unknown']),
            'backup_last_at' => $backupLastAt,
            'backup_last_size_mb' => $backupLastSizeMb,
            'backup_count' => $backupCount,
            'backup_auto_enabled' => $backupAutoEnabled,
            'update_status' => $this->nullableString('update_status', 30),
            'domain' => $this->nullableString('domain', 191),
        ];
        // Consent monitoring dikirim oleh pelanggan melalui heartbeat bertanda tangan.
        $consent = $this->nullableBool('monitoring_consent');
        $fields = array_filter([
            'app_version' => $payload['app_version'],
            'php_version' => $payload['php_version'],
            'storage_used_mb' => $payload['storage_used_mb'],
            'storage_limit_mb' => $payload['storage_limit_mb'],
            'backup_status' => $payload['backup_status'],
            'backup_last_at' => $payload['backup_last_at'],
            'backup_last_size_mb' => $payload['backup_last_size_mb'],
            'backup_count' => $payload['backup_count'],
            'backup_auto_enabled' => $backupAutoEnabled === null ? null : ($backupAutoEnabled ? 1 : 0),
            'last_update_status' => $payload['update_status'],
            'license_client_status' => $reportedStatus ?? ($licenseSnapshot['present'] ? (string) $licenseSnapshot['status'] : null),
            'license_client_ends_at' => $reportedEndsAt ?? ($licenseSnapshot['ends_at'] ?: null),
            'license_client_days_overdue' => $reportedOverdue ?? (int) ($licenseSnapshot['days_overdue'] ?? 0),
            'license_client_read_only' => $reportedReadOnly !== null
                ? ($reportedReadOnly ? 1 : 0)
                : (!empty($licenseSnapshot['read_only']) ? 1 : 0),
            'license_client_lockdown' => $reportedLockdown !== null
                ? ($reportedLockdown ? 1 : 0)
                : (!empty($licenseSnapshot['locked']) ? 1 : 0),
            'license_reported_at' => $now,
            'last_seen_at' => $now,
            'updated_at' => $now,
        ], static fn ($value) => $value !== null);
        if ($consent !== null) {
            $fields['monitoring_consent'] = $consent ? 1 : 0;
        }
        Database::update('installations', $fields, 'id = ?', [(int) $installation['id']]);
        UpdateService::reconcileDeployments((int) $installation['id']);

        $effectiveConsent = $consent ?? ((int) $installation['monitoring_consent'] === 1);
        $recorded = false;
        if ($effectiveConsent) {
            Database::insert('installation_heartbeats', [
                'installation_id' => (int) $installation['id'],
                'app_version' => $payload['app_version'],
                'php_version' => $payload['php_version'],
                'storage_used_mb' => $payload['storage_used_mb'],
                'storage_limit_mb' => $payload['storage_limit_mb'],
                'backup_status' => $payload['backup_status'],
                'backup_last_at' => $payload['backup_last_at'],
                'backup_last_size_mb' => $payload['backup_last_size_mb'],
                'backup_count' => $payload['backup_count'],
                'backup_auto_enabled' => $backupAutoEnabled === null ? null : ($backupAutoEnabled ? 1 : 0),
                'license_status' => $license ? $licenseStatus : null,
                'license_ends_at' => $reportedEndsAt ?? ($licenseSnapshot['ends_at'] ?: null),
                'license_days_overdue' => $reportedOverdue ?? (int) ($licenseSnapshot['days_overdue'] ?? 0),
                'license_read_only' => $reportedReadOnly !== null
                    ? ($reportedReadOnly ? 1 : 0)
                    : (!empty($licenseSnapshot['read_only']) ? 1 : 0),
                'license_lockdown' => $reportedLockdown !== null
                    ? ($reportedLockdown ? 1 : 0)
                    : (!empty($licenseSnapshot['locked']) ? 1 : 0),
                'license_grace_days' => $reportedGrace ?? (int) ($licenseSnapshot['grace_days'] ?? 0),
                'update_status' => $payload['update_status'],
                'domain' => $payload['domain'] ?? $installation['domain'],
                'ip_address' => $this->request->ip(),
                'meta' => null,
                'received_at' => $now,
            ]);
            $recorded = true;
        }

        ApiGuard::signedJson([
            'success' => true,
            'message' => $recorded ? 'Heartbeat diterima.' : 'Heartbeat diterima. Metadata tidak disimpan karena pelanggan belum memberi persetujuan monitoring.',
            'data' => [
                'received_at' => $now,
                'monitoring_consent' => $effectiveConsent,
                'recorded' => $recorded,
                'license' => $licenseSnapshot,
                'license_status' => $license ? $licenseStatus : null,
                'offline_grace_days' => $license ? (int) $license['offline_grace_days'] : null,
            ],
        ], $auth['secret']);
    }

    public function packages(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $packages = Database::fetchAll(
            "SELECT pk.*, p.name AS product_name, p.slug AS product_slug
             FROM packages pk JOIN products p ON p.id = pk.product_id
             WHERE pk.deleted_at IS NULL AND pk.status = 'active' AND p.status = 'active'
             ORDER BY p.sort_order, pk.sort_order"
        );
        $features = [];
        $featureNames = [];
        if ($packages) {
            $ids = array_map(static fn ($row) => (int) $row['id'], $packages);
            $rows = Database::fetchAll(
                'SELECT pf.package_id, pf.feature, f.code, f.name
                 FROM package_features pf JOIN packages pk ON pk.id = pf.package_id
                 LEFT JOIN features f ON f.id = pf.feature_id
                 WHERE pf.package_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
                   AND (f.id IS NULL OR (f.deleted_at IS NULL AND f.status = \'active\' AND (pk.is_internal = 1 OR f.internal_only = 0)))
                 ORDER BY pf.sort_order, pf.id',
                $ids
            );
            foreach ($rows as $row) {
                $packageId = (int) $row['package_id'];
                if (!empty($row['code'])) {
                    $features[$packageId][] = $row['code'];
                    $featureNames[$packageId][] = $row['name'];
                } elseif (!empty($row['feature'])) {
                    $featureNames[$packageId][] = $row['feature'];
                }
            }
        }
        $data = array_map(static fn ($package) => [
            'id' => (int) $package['id'],
            'code' => $package['code'],
            'name' => $package['name'],
            'product' => $package['product_name'],
            'product_slug' => $package['product_slug'],
            'distribution' => $package['distribution'],
            'promo_price' => (float) $package['promo_price'],
            'regular_price' => (float) $package['regular_price'],
            'activation_fee' => (float) $package['activation_fee'],
            'duration_days' => (int) $package['duration_days'],
            'institution_limit' => $package['institution_limit'] !== null ? (int) $package['institution_limit'] : null,
            'user_limit' => $package['user_limit'] !== null ? (int) $package['user_limit'] : null,
            'storage_limit_gb' => $package['storage_limit_gb'] !== null ? (int) $package['storage_limit_gb'] : null,
            'is_internal' => (int) ($package['is_internal'] ?? 0) === 1,
            'is_trial' => (int) ($package['is_trial'] ?? 0) === 1,
            'features' => $features[(int) $package['id']] ?? [],
            'feature_names' => $featureNames[(int) $package['id']] ?? [],
        ], $packages);
        ApiGuard::signedJson(['success' => true, 'data' => $data], $auth['secret']);
    }

    public function latestRelease(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $installation = $auth['installation'];
        $license = $auth['license'];
        $resolution = UpdateService::resolve($installation, $license);
        $release = $resolution['release'];
        $now = date('Y-m-d H:i:s');
        $checkStatus = $release ? 'available' : ($resolution['reason'] === 'ok' ? 'up_to_date' : $resolution['reason']);
        Database::update('installations', [
            'last_update_check_at' => $now,
            'last_update_status' => mb_substr((string) $checkStatus, 0, 30),
            'last_seen_at' => $now,
            'updated_at' => $now,
        ], 'id = ?', [(int) $installation['id']]);
        if (!$release) {
            ApiGuard::signedJson([
                'success' => true,
                'data' => null,
                'policy' => [
                    'name' => $resolution['policy'],
                    'entitlement' => $resolution['entitlement'],
                    'allowed' => false,
                    'reason' => $resolution['reason'],
                ],
                'message' => $this->updateReasonMessage($resolution['reason']),
            ], $auth['secret']);
        }
        $releaseId = (int) $release['id'];
        $file = Database::fetch('SELECT * FROM release_files WHERE release_id = ? ORDER BY id LIMIT 1', [$releaseId]);
        // Self-heal metadata rilis lama: signature wajib cocok dengan checksum ZIP aktual.
        // Ini mencegah API mengirim signature stale meski paket sudah benar.
        if ($file) {
            $absolute = SBM_STORAGE . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR
                . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) ($file['file_path'] ?? ''));
            $checksum = is_file($absolute) ? hash_file('sha256', $absolute) : false;
            $keyId = SigningService::keyId(SigningService::RELEASE);
            $currentSignature = (string) ($file['signature'] ?? '');
            $valid = is_string($checksum) && $checksum !== '' && $currentSignature !== ''
                && SigningService::verify($checksum, $currentSignature, SigningService::RELEASE, (string) ($file['signing_key_id'] ?: $keyId));
            if (is_string($checksum) && $checksum !== '' && !$valid && SigningService::isConfigured(SigningService::RELEASE)) {
                $newSignature = SigningService::sign($checksum, SigningService::RELEASE);
                $now = date('Y-m-d H:i:s');
                Database::transaction(function () use ($releaseId, $file, $checksum, $newSignature, $keyId, $now): void {
                    Database::update('release_files', [
                        'checksum_sha256' => strtolower($checksum),
                        'signature' => $newSignature,
                        'signature_algorithm' => 'ed25519',
                        'signing_key_id' => $keyId,
                        'signed_at' => $now,
                    ], 'id = ?', [(int) $file['id']]);
                    Database::update('software_releases', [
                        'signature' => $newSignature,
                        'signature_algorithm' => 'ed25519',
                        'signing_key_id' => $keyId,
                        'signed_at' => $now,
                        'updated_at' => $now,
                    ], 'id = ?', [$releaseId]);
                });
                $file['checksum_sha256'] = strtolower($checksum);
                $file['signature'] = $newSignature;
                $file['signing_key_id'] = $keyId;
                $release['signature'] = $newSignature;
                $release['signing_key_id'] = $keyId;
            }
        }
        $dependencies = [];
        if (!empty($release['dependencies'])) {
            $decoded = json_decode((string) $release['dependencies'], true);
            $dependencies = is_array($decoded) ? $decoded : [];
        }
        ApiGuard::signedJson([
            'success' => true,
            'data' => [
                'release_id' => $releaseId,
                'version' => $release['version'],
                'name' => $release['name'],
                'channel' => $release['channel'],
                'release_date' => $release['release_date'],
                'description' => $release['description'],
                'changelog' => $release['changelog'],
                'bug_fixes' => $release['bug_fixes'],
                'new_features' => $release['new_features'],
                'database_changes' => $release['database_changes'],
                'db_schema_version' => $release['db_schema_version'] ?? null,
                'min_version' => $release['min_version'],
                'min_php_version' => $release['min_php_version'] ?? null,
                'dependencies' => $dependencies,
                'target_packages' => UpdateService::targetPackageCodes($releaseId),
                'is_mandatory' => (int) $release['is_mandatory'] === 1,
                'signature' => $release['signature'] ?? null,
                'signature_algorithm' => $release['signature_algorithm'] ?? 'ed25519',
                'signing_key_id' => $release['signing_key_id'] ?? null,
                'signing_public_key' => SigningService::publicKey(SigningService::RELEASE),
                'signed_at' => $release['signed_at'] ?? null,
                'assigned' => !empty($release['deployment_id']),
                'file' => $file ? [
                    'id' => (int) $file['id'],
                    'name' => $file['file_name'],
                    'size' => (int) $file['file_size'],
                    'checksum_sha256' => $file['checksum_sha256'],
                    'signature' => $file['signature'] ?? null,
                    'signature_algorithm' => $file['signature_algorithm'] ?? 'ed25519',
                    'signing_key_id' => $file['signing_key_id'] ?? null,
                    'mime_type' => $file['mime_type'],
                    'download_path' => '/api/v1/release/download/' . (int) $file['id'],
                ] : null,
                'current_version' => $installation['app_version'],
            ],
            'policy' => [
                'name' => $resolution['policy'],
                'entitlement' => $resolution['entitlement'],
                'allowed' => $resolution['allowed'],
                'reason' => $resolution['reason'],
                'pinned_version' => $installation['pinned_version'] ?? null,
                'channel' => $installation['update_channel'] ?? 'stable',
                'require_signature' => (string) setting('update_require_signature', '1') === '1',
                'allow_rollback' => (string) setting('update_allow_rollback', '1') === '1',
            ],
        ], $auth['secret']);
    }

    public function updatePolicy(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $installation = $auth['installation'];
        $license = $auth['license'];
        $resolution = UpdateService::resolve($installation, $license);
        ApiGuard::signedJson([
            'success' => true,
            'data' => [
                'policy' => $resolution['policy'],
                'pinned_version' => $installation['pinned_version'] ?? null,
                'channel' => $installation['update_channel'] ?? 'stable',
                'entitlement' => $resolution['entitlement'],
                'license_type' => $license ? LicenseService::modelOf($license) : null,
                'allowed' => $resolution['allowed'],
                'reason' => $resolution['reason'],
                'latest_allowed_version' => $resolution['release']['version'] ?? null,
                'require_signature' => (string) setting('update_require_signature', '1') === '1',
                'allow_rollback' => (string) setting('update_allow_rollback', '1') === '1',
                'retain_archives' => (string) setting('update_retain_archives', '1') === '1',
            ],
        ], $auth['secret']);
    }

    public function licenseToken(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $license = $auth['license'];
        if (!$license) {
            ApiGuard::signedJson(['success' => false, 'code' => 'license_not_found', 'message' => 'Lisensi tidak ditemukan.'], $auth['secret'], 404);
        }
        if (!LicenseService::isPerpetual($license)) {
            ApiGuard::signedJson(['success' => false, 'code' => 'not_perpetual', 'message' => 'Lisensi ini menggunakan validasi online.'], $auth['secret'], 422);
        }
        try {
            $result = LicenseService::issuePerpetualToken((int) $license['id']);
        } catch (\Throwable $e) {
            ApiGuard::signedJson(['success' => false, 'code' => 'token_failed', 'message' => $e->getMessage()], $auth['secret'], 500);
        }
        ApiGuard::signedJson([
            'success' => true,
            'data' => [
                'license_number' => $license['license_number'],
                'license_type' => LicenseService::modelOf($license),
                'perpetual_token' => $result['token'],
                'key_id' => SigningService::keyId(SigningService::LICENSE),
                'issued_at' => $result['issued_at'],
                'verify_offline' => true,
            ],
        ], $auth['secret']);
    }

    private function updateReasonMessage(string $reason): string
    {
        return match ($reason) {
            'approval_required' => 'Rilis menunggu persetujuan Owner untuk instalasi ini.',
            'update_not_entitled' => 'Lisensi tidak memiliki hak update.',
            'license_inactive' => 'Lisensi tidak aktif.',
            'license_not_found' => 'Lisensi tidak ditemukan.',
            'pinned_version_missing', 'pinned_release_not_found', 'pinned_version_mismatch' => 'Versi pin tidak tersedia atau tidak cocok.',
            'min_version_not_met' => 'Versi aplikasi saat ini belum memenuhi syarat minimum.',
            'php_version_not_supported' => 'Versi PHP tidak didukung rilis ini.',
            'signature_missing' => 'Rilis belum ditandatangani secara digital.',
            'package_not_supported' => 'Rilis tidak ditujukan untuk paket lisensi ini.',
            'no_compatible_release' => 'Belum ada rilis yang dapat dipasang.',
            'up_to_date' => 'Instalasi sudah menggunakan versi terbaru.',
            default => 'Belum ada rilis yang dapat dipasang.',
        };
    }

    public function download(string $id): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $file = Database::fetch(
            "SELECT rf.*, r.version, r.id AS release_id FROM release_files rf JOIN software_releases r ON r.id = rf.release_id
             WHERE rf.id = ? AND r.status = 'published' AND r.deleted_at IS NULL",
            [(int) $id]
        );
        if (!$file) {
            throw new HttpException(404, 'File rilis tidak ditemukan atau belum dipublikasikan.');
        }
        [$allowed, $reason] = UpdateService::checkDownload($auth['installation'], $auth['license'], (int) $file['release_id']);
        if (!$allowed) {
            ApiGuard::signedJson([
                'success' => false,
                'code' => $reason,
                'message' => $this->updateReasonMessage($reason),
            ], $auth['secret'], 403);
        }
        if ((string) setting('update_require_signature', '1') === '1' && empty($file['signature'])) {
            ApiGuard::signedJson([
                'success' => false,
                'code' => 'signature_missing',
                'message' => $this->updateReasonMessage('signature_missing'),
            ], $auth['secret'], 403);
        }
        UpdateService::recordClientEvent($auth['installation'], $auth['license'], (int) $file['release_id'], 'download', 'downloading', [
            'to_version' => $file['version'],
            'signature_verified' => !empty($file['signature']),
            'ip_address' => $this->request->ip(),
        ]);
        header('X-Checksum-Sha256: ' . $file['checksum_sha256']);
        header('X-Release-Version: ' . $file['version']);
        header('X-Signature: ' . (string) ($file['signature'] ?? ''));
        header('X-Signature-Algorithm: ' . (string) ($file['signature_algorithm'] ?? 'ed25519'));
        header('X-Signing-Key-Id: ' . (string) ($file['signing_key_id'] ?? ''));
        UploadService::serve((string) $file['file_path'], (string) $file['file_name'], 'application/zip');
    }

    public function reportUpdate(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $installation = $auth['installation'];
        $status = (string) $this->request->input('status', '');
        if (!in_array($status, ['verified', 'downloading', 'installed', 'failed', 'rolled_back'], true)) {
            ApiGuard::signedJson(['success' => false, 'code' => 'invalid_status', 'message' => 'Status update tidak valid.'], $auth['secret'], 422);
        }
        $releaseId = (int) $this->request->input('release_id', 0);
        if ($releaseId <= 0) {
            $version = trim((string) $this->request->input('version', ''));
            $release = $version !== '' ? Database::fetch('SELECT id FROM software_releases WHERE version = ? AND deleted_at IS NULL', [$version]) : null;
            $releaseId = $release ? (int) $release['id'] : 0;
        }
        $deployment = $releaseId > 0
            ? Database::fetch('SELECT * FROM update_deployments WHERE release_id = ? AND installation_id = ?', [$releaseId, (int) $installation['id']])
            : null;
        if (!$deployment && $releaseId > 0) {
            [$downloadAllowed] = UpdateService::checkDownload($installation, $auth['license'], $releaseId);
            if ($downloadAllowed) {
                $releaseRow = Database::fetch('SELECT * FROM software_releases WHERE id = ?', [$releaseId]);
                $deploymentId = Database::insert('update_deployments', [
                    'release_id' => $releaseId,
                    'installation_id' => (int) $installation['id'],
                    'license_id' => $auth['license'] ? (int) $auth['license']['id'] : null,
                    'status' => 'downloading',
                    'target_version' => $releaseRow['version'] ?? null,
                    'from_version' => $installation['app_version'] ?? null,
                    'attempt_count' => 0,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $deployment = Database::fetch('SELECT * FROM update_deployments WHERE id = ?', [$deploymentId]);
            }
        }
        if (!$deployment) {
            ApiGuard::signedJson(['success' => false, 'code' => 'deployment_not_found', 'message' => 'Rilis ini tidak ditugaskan ke instalasi Anda.'], $auth['secret'], 404);
        }
        $now = date('Y-m-d H:i:s');
        $error = mb_substr(trim((string) $this->request->input('error_message', '')), 0, 1000) ?: null;
        $backupPath = $this->nullableString('backup_path', 255);
        $backupDbPath = $this->nullableString('backup_db_path', 255);
        $healthStatus = $this->nullableString('health_status', 30);
        $deploymentStatus = $status === 'verified' ? 'downloading' : $status;
        Database::update('update_deployments', [
            'status' => $deploymentStatus,
            'error_message' => $status === 'failed' ? $error : null,
            'last_attempt_at' => $now,
            'attempt_count' => (int) $deployment['attempt_count'] + 1,
            'installed_at' => $status === 'installed' ? $now : $deployment['installed_at'],
            'signature_verified' => (int) $this->request->input('signature_verified', 0) === 1 ? 1 : (int) $deployment['signature_verified'],
            'backup_path' => $backupPath ?: $deployment['backup_path'],
            'backup_db_path' => $backupDbPath ?: $deployment['backup_db_path'],
            'health_status' => $healthStatus ?: ($status === 'installed' ? 'ok' : $deployment['health_status']),
            'rolled_back_at' => $status === 'rolled_back' ? $now : $deployment['rolled_back_at'],
            'updated_at' => $now,
        ], 'id = ?', [(int) $deployment['id']]);
        $version = trim((string) $this->request->input('version', ''));
        if ($status === 'installed') {
            $target = $version !== '' ? $version : (string) $deployment['target_version'];
            if ($target !== '') {
                Database::update('installations', [
                    'app_version' => $target,
                    'current_release_id' => $releaseId,
                    'maintenance_mode' => 0,
                    'last_update_status' => mb_substr($deploymentStatus, 0, 30),
                    'last_seen_at' => $now,
                    'updated_at' => $now,
                ], 'id = ?', [(int) $installation['id']]);
            }
        } elseif ($status === 'failed' || $status === 'rolled_back') {
            Database::update('installations', [
                'last_update_status' => mb_substr($deploymentStatus, 0, 30),
                'last_seen_at' => $now,
                'updated_at' => $now,
            ], 'id = ?', [(int) $installation['id']]);
        }
        UpdateService::recordClientEvent($installation, $auth['license'], $releaseId ?: null, 'report', $status, [
            'to_version' => $version ?: $deployment['target_version'],
            'signature_verified' => (int) $this->request->input('signature_verified', 0) === 1,
            'checksum_verified' => (int) $this->request->input('checksum_verified', 0) === 1,
            'backup_path' => $backupPath,
            'backup_db_path' => $backupDbPath,
            'health_status' => $healthStatus,
            'message' => $error,
            'ip_address' => $this->request->ip(),
        ]);
        ApiGuard::signedJson([
            'success' => true,
            'message' => 'Status distribusi dicatat.',
            'data' => ['status' => $deploymentStatus, 'release_id' => $releaseId, 'received_at' => $now],
        ], $auth['secret']);
    }

    public function syncFeatures(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        if (!$auth['license']) {
            ApiGuard::signedJson(['success' => false, 'code' => 'license_not_found', 'message' => 'Lisensi tidak ditemukan untuk instalasi ini.'], $auth['secret'], 403);
        }
        try {
            $result = FeatureRegistryService::sync(
                $auth['installation'],
                $auth['license'],
                [
                    'manifest_version' => $this->request->input('manifest_version'),
                    'features' => $this->request->input('features', []),
                ],
                $this->request->ip()
            );
        } catch (\InvalidArgumentException $e) {
            ApiGuard::signedJson(['success' => false, 'code' => 'invalid_manifest', 'message' => $e->getMessage()], $auth['secret'], 422);
        }
        ApiGuard::signedJson([
            'success' => true,
            'message' => 'Manifest fitur diterima. Fitur baru masuk katalog dengan status belum ditetapkan.',
            'data' => $result,
        ], $auth['secret']);
    }

    public function packageConfig(): void
    {
        $auth = ApiGuard::authenticate($this->request);
        $installation = $auth['installation'];
        $license = $auth['license'];
        $licenseStatus = $license ? LicenseService::effectiveStatus($license) : 'not_found';
        if ($license && $licenseStatus !== (string) ($license['status'] ?? '')) {
            Database::update('licenses', ['status' => $licenseStatus, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $license['id']]);
            $license['status'] = $licenseStatus;
        }
        // Masa tenggang masih penuh. Fitur hanya dicabut saat status expired.
        $licenseActive = LicenseService::isEntitled($license ?: null);
        $licenseSnapshot = LicenseService::snapshot($license ?: null);
        if ($license) {
            try {
                LicenseService::notifyRenewal($license, $installation);
            } catch (\Throwable $e) {
                error_log('License renewal notification failed: ' . $e->getMessage());
            }
        }
        $config = PackageConfigService::forLicense($licenseActive ? $license : null);
        $now = date('Y-m-d H:i:s');
        Database::update('installations', [
            'feature_config_version' => (int) $config['config_version'],
            'last_seen_at' => $now,
            'updated_at' => $now,
        ], 'id = ?', [(int) $installation['id']]);
        $syncRequested = !empty($installation['feature_sync_requested_at']);
        $update = UpdateService::resolve($installation, $licenseActive ? $license : null);
        ApiGuard::signedJson([
            'success' => true,
            'message' => $config['package'] ? 'Konfigurasi paket diterima.' : 'Instalasi belum memiliki lisensi aktif.',
            'data' => [
                'config_version' => $config['config_version'],
                'checksum' => $config['checksum'],
                'generated_at' => $config['generated_at'],
                'package' => $config['package'],
                'granted_features' => $config['granted_features'] ?? [],
                'features' => $config['features'],
                'license_type' => $license ? LicenseService::modelOf($license) : null,
                'license' => $licenseSnapshot,
                'license_status' => $license ? $licenseStatus : null,
                'license_ends_at' => $licenseSnapshot['ends_at'],
                'license_grace_days' => (int) $licenseSnapshot['grace_days'],
                'license_grace_ends_at' => $licenseSnapshot['grace_ends_at'],
                'license_days_overdue' => (int) $licenseSnapshot['days_overdue'],
                'offline_grace_days' => $license ? (int) $license['offline_grace_days'] : null,
                'update_entitlement' => $license ? LicenseService::updateEntitlement($license) : 'none',
                'sync_manifest' => $syncRequested,
                'policy' => [
                    'source_of_truth' => 'superadmin',
                    'auto_enable_new_features' => false,
                    'cache_locally' => true,
                    'offline_tolerance_days' => $license && $license['offline_grace_days'] !== null
                        ? (int) $license['offline_grace_days']
                        : max(1, (int) setting('sync_offline_tolerance_days', 30)),
                    'license_grace_ends_at' => $licenseSnapshot['grace_ends_at'],
                    'manifest_sync_interval_hours' => max(1, (int) setting('sync_request_interval_hours', 24)),
                    'update_policy' => $update['policy'],
                    'latest_allowed_version' => $update['release']['version'] ?? null,
                ],
            ],
        ], $auth['secret']);
    }

    private function profileString(array $profile, string $key, int $max): ?string
    {
        $value = trim((string) ($profile[$key] ?? ''));
        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function profileStringAny(array $profile, array $keys, int $max): ?string
    {
        foreach ($keys as $key) {
            $value = $this->profileString($profile, $key, $max);
            if ($value !== null) return $value;
        }
        return null;
    }

    private function nullableString(string $key, int $max): ?string
    {
        $value = trim((string) ($this->request->input($key, '') ?? ''));
        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function nullableNumber(string $key): ?float
    {
        $value = $this->request->input($key, null);
        if ($value === null || $value === '' || !is_numeric($value)) return null;
        return max(0, (float) $value);
    }

    private function nullableEnum(string $key, array $allowed): ?string
    {
        $value = $this->request->input($key, null);
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    private function nullableBool(string $key): ?bool
    {
        $value = $this->request->input($key, null);
        if ($value === null || $value === '') return null;
        if (is_bool($value)) return $value;
        if (is_int($value) || is_float($value)) return (int) $value === 1;
        $normalized = strtolower(trim((string) $value));
        if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) return true;
        if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) return false;
        return null;
    }
}
