<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ApiGuard;
use App\Core\Database;

final class LicenseService
{
    public static function effectiveStatus(array $license): string
    {
        $status = (string) $license['status'];
        if (in_array($status, ['suspended', 'cancelled'], true)) {
            return $status;
        }
        if (empty($license['activated_at']) && $status === 'pending') {
            return 'pending';
        }
        $today = date('Y-m-d');
        $ends = (string) $license['ends_at'];
        $graceDays = (int) ($license['offline_grace_days'] ?? 30);
        $graceEnd = date('Y-m-d', strtotime($ends . ' +' . $graceDays . ' days'));
        if ($today > $graceEnd) return 'expired';
        if ($today > $ends) return 'grace';
        if (!empty($license['starts_at']) && $today < (string) $license['starts_at']) return 'pending';
        if ($ends <= date('Y-m-d', strtotime('+30 days'))) return 'renewal_due';
        return 'active';
    }

    public static function syncStatuses(): void
    {
        Database::query(
            "UPDATE licenses SET status = CASE
                WHEN status IN ('suspended','cancelled') THEN status
                WHEN activated_at IS NULL AND status = 'pending' THEN 'pending'
                WHEN CURDATE() > DATE_ADD(ends_at, INTERVAL offline_grace_days DAY) THEN 'expired'
                WHEN CURDATE() > ends_at THEN 'grace'
                WHEN starts_at > CURDATE() THEN 'pending'
                WHEN ends_at <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'renewal_due'
                ELSE 'active' END
             WHERE deleted_at IS NULL"
        );
        Database::query(
            "UPDATE subscriptions SET status = CASE
                WHEN status IN ('stopped','draft') THEN status
                WHEN CURDATE() > DATE_ADD(ends_at, INTERVAL 30 DAY) THEN 'expired'
                WHEN CURDATE() > ends_at THEN 'grace'
                WHEN starts_at > CURDATE() THEN 'draft'
                WHEN ends_at <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'renewal_due'
                ELSE 'active' END
             WHERE deleted_at IS NULL"
        );
    }

    /**
     * @return array{license:array,secret:string}
     */
    public static function create(array $data, ?int $adminId): array
    {
        return Database::transaction(function () use ($data, $adminId): array {
            $customer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $data['customer_id']]);
            if (!$customer) throw new \RuntimeException('Pelanggan tidak ditemukan.');
            $package = Database::fetch('SELECT * FROM packages WHERE id = ? AND deleted_at IS NULL', [(int) $data['package_id']]);
            if (!$package) throw new \RuntimeException('Paket tidak ditemukan.');
            if ($package['status'] !== 'active') throw new \RuntimeException('Paket belum aktif. Aktifkan paket sebelum menerbitkan lisensi.');

            $installationPublicId = trim((string) ($data['installation_id'] ?? ''));
            $installation = null;
            if ($installationPublicId !== '') {
                $installation = Database::fetch('SELECT * FROM installations WHERE installation_id = ? AND deleted_at IS NULL', [$installationPublicId]);
            }
            $domain = self::normalizeDomain((string) $data['domain']);
            if ($domain === '') throw new \RuntimeException('Domain instalasi wajib diisi.');
            if ($installation && (int) $installation['customer_id'] !== (int) $customer['id']) {
                throw new \RuntimeException('Instalasi sudah terhubung dengan pelanggan lain.');
            }
            if (!$installation) {
                do {
                    $installationPublicId = 'INS-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
                } while (Database::fetch('SELECT 1 FROM installations WHERE installation_id = ?', [$installationPublicId]));
                $installationId = Database::insert('installations', [
                    'installation_id' => $installationPublicId,
                    'customer_id' => (int) $customer['id'],
                    'name' => $customer['name'],
                    'hosting_type' => $package['distribution'],
                    'domain' => $domain,
                    'fingerprint' => $data['fingerprint'] ?: null,
                    'status' => 'active',
                    'monitoring_consent' => 0,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            } else {
                $installationId = (int) $installation['id'];
                Database::update('installations', [
                    'hosting_type' => $package['distribution'],
                    'domain' => $domain,
                    'fingerprint' => $data['fingerprint'] ?: ($installation['fingerprint'] ?? null),
                    'updated_at' => date('Y-m-d H:i:s'),
                ], 'id = ?', [$installationId]);
                $installationPublicId = $installation['installation_id'];
            }

            $startsAt = $data['starts_at'] ?: date('Y-m-d');
            $endsAt = $data['ends_at'] ?: date('Y-m-d', strtotime($startsAt . ' +' . ((int) $package['duration_days'] - 1) . ' days'));
            if ($endsAt < $startsAt) throw new \RuntimeException('Tanggal berakhir tidak boleh sebelum tanggal mulai.');

            $token = bin2hex(random_bytes(32));
            $licenseId = Database::insert('licenses', [
                'license_number' => SequenceService::next('LIC', 'licenses', 'license_number'),
                'customer_id' => (int) $customer['id'],
                'installation_id' => $installationId,
                'package_id' => (int) $package['id'],
                'type' => $package['distribution'],
                'domain' => $domain,
                'fingerprint' => $data['fingerprint'] ?: null,
                'activation_token_hash' => hash('sha256', $token),
                'activation_expires_at' => date('Y-m-d H:i:s', strtotime('+30 days')),
                'activated_at' => null,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => 'pending',
                'version' => null,
                'offline_grace_days' => (int) ($data['offline_grace_days'] ?? setting('license_offline_grace_days', 30)),
                'validation_interval_hours' => (int) ($data['validation_interval_hours'] ?? setting('license_validation_interval_hours', 24)),
                'notes' => $data['notes'] ?: null,
                'created_by' => $adminId,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            return ['license' => Database::fetch('SELECT * FROM licenses WHERE id = ?', [$licenseId]), 'token' => $token];
        });
    }

    public static function regenerateToken(int $licenseId): string
    {
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [$licenseId]);
        if (!$license) throw new \RuntimeException('Lisensi tidak ditemukan.');
        if ($license['status'] === 'cancelled') throw new \RuntimeException('Lisensi yang dibatalkan tidak dapat diaktivasi.');
        $token = bin2hex(random_bytes(32));
        Database::update('licenses', [
            'activation_token_hash' => hash('sha256', $token),
            'activation_expires_at' => date('Y-m-d H:i:s', strtotime('+30 days')),
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$licenseId]);
        return $token;
    }

    public static function activate(string $installationPublicId, string $token, string $domain, ?string $fingerprint, ?string $version, string $ip): array
    {
        $license = Database::fetch(
            'SELECT l.*, i.installation_id AS installation_public_id FROM licenses l
             JOIN installations i ON i.id = l.installation_id
             WHERE i.installation_id = ? AND l.deleted_at IS NULL ORDER BY l.id DESC LIMIT 1',
            [$installationPublicId]
        );
        if (!$license) return [null, 'license_not_found', 'Lisensi tidak ditemukan untuk instalasi ini.'];
        if ($license['status'] === 'cancelled' || $license['status'] === 'suspended') {
            return [null, 'license_inactive', 'Lisensi sedang tidak aktif.'];
        }
        if (empty($license['activation_token_hash'])) {
            return [null, 'already_activated', 'Lisensi sudah pernah diaktivasi. Hubungi administrator untuk rotasi secret.'];
        }
        if (!$license['activation_expires_at'] || strtotime((string) $license['activation_expires_at']) < time()) {
            return [null, 'token_expired', 'Token aktivasi sudah kedaluwarsa.'];
        }
        if (!hash_equals((string) $license['activation_token_hash'], hash('sha256', $token))) {
            return [null, 'invalid_token', 'Token aktivasi tidak valid.'];
        }
        if (self::normalizeDomain($domain) !== self::normalizeDomain((string) $license['domain'])) {
            return [null, 'domain_mismatch', 'Domain tidak sesuai dengan lisensi.'];
        }
        if ($license['fingerprint'] && $fingerprint && !hash_equals((string) $license['fingerprint'], $fingerprint)) {
            return [null, 'fingerprint_mismatch', 'Fingerprint instalasi tidak sesuai.'];
        }

        return Database::transaction(function () use ($license, $fingerprint, $version, $ip, $installationPublicId): array {
            $secret = ApiGuard::rotateSecret((int) $license['installation_id']);
            $status = self::effectiveStatus(array_merge($license, ['activated_at' => date('Y-m-d H:i:s'), 'status' => 'active']));
            Database::update('licenses', [
                'activated_at' => date('Y-m-d H:i:s'),
                'activation_token_hash' => null,
                'activation_expires_at' => null,
                'fingerprint' => $fingerprint ?: ($license['fingerprint'] ?? null),
                'version' => $version,
                'status' => $status,
                'last_validated_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $license['id']]);
            Database::update('installations', [
                'app_version' => $version,
                'fingerprint' => $fingerprint ?: null,
                'last_seen_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $license['installation_id']]);
            Database::insert('license_validations', [
                'license_id' => (int) $license['id'],
                'installation_public_id' => $installationPublicId,
                'status' => $status,
                'response_code' => 'activated',
                'message' => 'Aktivasi berhasil.',
                'domain' => $license['domain'],
                'fingerprint' => $fingerprint,
                'app_version' => $version,
                'ip_address' => $ip,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            return [Database::fetch('SELECT * FROM licenses WHERE id = ?', [(int) $license['id']]), 'activated', 'Aktivasi berhasil.', $secret];
        });
    }

    public static function validateLicense(array $license, array $installation, string $ip): array
    {
        $status = self::effectiveStatus($license);
        if ($status !== $license['status'] && !in_array($license['status'], ['suspended', 'cancelled'], true)) {
            Database::update('licenses', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $license['id']]);
        }
        $valid = in_array($status, ['active', 'renewal_due', 'grace'], true);
        $message = match ($status) {
            'grace' => 'Lisensi dalam masa tenggang. Segera lakukan perpanjangan.',
            'expired' => 'Lisensi kedaluwarsa. Akses dibatasi sesuai kebijakan.',
            'suspended' => 'Lisensi ditangguhkan oleh administrator.',
            'cancelled' => 'Lisensi dibatalkan.',
            'pending' => 'Lisensi belum diaktivasi atau belum memasuki periode aktif.',
            default => 'Lisensi valid.',
        };
        Database::update('licenses', [
            'last_validated_at' => date('Y-m-d H:i:s'),
            'version' => $installation['app_version'] ?? $license['version'],
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $license['id']]);
        Database::update('installations', [
            'last_seen_at' => date('Y-m-d H:i:s'),
            'app_version' => $installation['app_version'] ?? null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $license['installation_id']]);
        Database::insert('license_validations', [
            'license_id' => (int) $license['id'],
            'installation_public_id' => $installation['installation_id'],
            'status' => $status,
            'response_code' => $valid ? 'valid' : 'invalid',
            'message' => $message,
            'domain' => $installation['domain'] ?? null,
            'fingerprint' => $installation['fingerprint'] ?? null,
            'app_version' => $installation['app_version'] ?? null,
            'ip_address' => $ip,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return [$valid, $status, $message];
    }

    public static function normalizeDomain(string $domain): string
    {
        $domain = strtolower(trim($domain));
        $domain = preg_replace('~^https?://~', '', $domain) ?? $domain;
        $domain = explode('/', $domain)[0];
        $domain = explode(':', $domain)[0];
        return rtrim($domain, '.');
    }

    public static function extend(int $licenseId, string $newEndsAt): void
    {
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [$licenseId]);
        if (!$license) throw new \RuntimeException('Lisensi tidak ditemukan.');
        if ($newEndsAt < $license['starts_at']) throw new \RuntimeException('Tanggal berakhir tidak valid.');
        $status = self::effectiveStatus(array_merge($license, ['ends_at' => $newEndsAt]));
        Database::update('licenses', [
            'ends_at' => $newEndsAt,
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$licenseId]);
    }
}
