<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ApiGuard;
use App\Core\Database;

final class LicenseService
{
    public const TYPES = ['subscription', 'perpetual', 'internal', 'trial'];
    public const UPDATE_ENTITLEMENTS = ['none', 'included', 'paid_upgrade'];
    public const PERPETUAL_END = '9999-12-31';

    public static function modelOf(array $license): string
    {
        $type = (string) ($license['license_type'] ?? '');
        return in_array($type, self::TYPES, true) ? $type : 'subscription';
    }

    public static function isPerpetual(array $license): bool
    {
        return in_array(self::modelOf($license), ['perpetual', 'internal'], true);
    }

    public static function updateEntitlement(array $license): string
    {
        $value = (string) ($license['update_entitlement'] ?? 'included');
        return in_array($value, self::UPDATE_ENTITLEMENTS, true) ? $value : 'included';
    }

    public static function effectiveStatus(array $license): string
    {
        $status = (string) $license['status'];
        if (in_array($status, ['suspended', 'cancelled'], true)) {
            return $status;
        }
        if (empty($license['activated_at']) && $status === 'pending') {
            return 'pending';
        }
        // Perpetual and internal licenses never expire by date. They stay valid
        // offline and are revoked only by explicit status changes.
        if (self::isPerpetual($license)) {
            if (!empty($license['starts_at']) && date('Y-m-d') < (string) $license['starts_at']) {
                return 'pending';
            }
            return 'active';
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

    /**
     * Status yang masih memberi hak fitur. Masa tenggang tetap penuh; hanya
     * status di luar grace (expired) yang mencabut fitur.
     */
    public static function isEntitled(?array $license): bool
    {
        if (!$license) return false;
        return in_array(self::effectiveStatus($license), ['active', 'renewal_due', 'grace'], true);
    }

    public static function graceEndsAt(array $license): ?string
    {
        if (self::isPerpetual($license)) return null;
        $ends = trim((string) ($license['ends_at'] ?? ''));
        if ($ends === '' || $ends >= '9000-01-01') return null;
        $grace = max(0, (int) ($license['offline_grace_days'] ?? 30));
        $ts = strtotime($ends . ' +' . $grace . ' days');
        return $ts !== false ? date('Y-m-d', $ts) : null;
    }

    public static function daysOverdue(array $license): int
    {
        if (self::isPerpetual($license)) return 0;
        $ends = trim((string) ($license['ends_at'] ?? ''));
        if ($ends === '' || $ends >= '9000-01-01' || strtotime($ends) === false) return 0;
        $today = new \DateTimeImmutable(date('Y-m-d'));
        $end = new \DateTimeImmutable(date('Y-m-d', strtotime($ends)));
        if ($today <= $end) return 0;
        return (int) $end->diff($today)->days;
    }

    /**
     * Snapshot status lisensi yang dikirim ke instalasi. Nilai ini menjadi
     * sumber kebenaran untuk hitung mundur grace, hari terlambat, dan kunci.
     *
     * @return array<string,mixed>
     */
    public static function snapshot(?array $license): array
    {
        $serverTime = date(DATE_ATOM);
        if (!$license) {
            return [
                'present' => false,
                'status' => 'not_found',
                'license_type' => null,
                'ends_at' => null,
                'starts_at' => null,
                'activated_at' => null,
                'grace_days' => 0,
                'grace_ends_at' => null,
                'days_overdue' => 0,
                'in_grace' => false,
                'expired' => false,
                'renewal_due' => false,
                'entitled' => false,
                'read_only' => true,
                'locked' => true,
                'server_time' => $serverTime,
            ];
        }
        $status = self::effectiveStatus($license);
        $noExpiry = self::isPerpetual($license);
        $endsAt = $noExpiry ? null : (trim((string) ($license['ends_at'] ?? '')) ?: null);
        if ($endsAt !== null && $endsAt >= '9000-01-01') $endsAt = null;
        $graceDays = $noExpiry ? 0 : max(0, (int) ($license['offline_grace_days'] ?? 30));
        $daysOverdue = self::daysOverdue($license);
        $expired = $status === 'expired';
        return [
            'present' => true,
            'status' => $status,
            'license_type' => self::modelOf($license),
            'ends_at' => $endsAt,
            'starts_at' => $license['starts_at'] ?? null,
            'activated_at' => $license['activated_at'] ?? null,
            'grace_days' => $graceDays,
            'grace_ends_at' => self::graceEndsAt($license),
            'days_overdue' => $daysOverdue,
            'in_grace' => $status === 'grace',
            'expired' => $expired,
            'renewal_due' => $status === 'renewal_due',
            'entitled' => in_array($status, ['active', 'renewal_due', 'grace'], true),
            'read_only' => in_array($status, ['pending', 'expired', 'suspended', 'cancelled'], true),
            'locked' => in_array($status, ['expired', 'suspended', 'cancelled'], true),
            'server_time' => $serverTime,
        ];
    }

    /**
     * Beri tahu admin (sekali per 24 jam) saat lisensi masuk grace/expired.
     */
    public static function notifyRenewal(array $license, array $installation): void
    {
        $status = self::effectiveStatus($license);
        if (!in_array($status, ['grace', 'expired'], true)) return;
        $snapshot = self::snapshot($license);
        $severity = $status === 'expired' ? 'Kedaluwarsa' : 'Masa tenggang';
        $days = (int) $snapshot['days_overdue'];
        $message = $severity . ': lisensi ' . (string) ($license['license_number'] ?? '-')
            . ' untuk ' . (string) ($installation['name'] ?? $installation['domain'] ?? '')
            . ' berakhir ' . ($days > 0 ? $days . ' hari lalu' : 'hari ini')
            . '. Instalasi akan dilaporkan ' . ($status === 'expired' ? 'terkunci/read-only' : 'masih penuh selama grace') . '.';
        NotificationService::permissionOnce(
            'monitoring.view',
            'license_renewal',
            'Perpanjangan lisensi: ' . $severity,
            $message,
            '/monitoring/' . (int) ($installation['id'] ?? 0),
            24
        );
    }

    public static function syncStatuses(): void
    {
        Database::query(
            "UPDATE licenses SET status = CASE
                WHEN status IN ('suspended','cancelled') THEN status
                WHEN license_type IN ('perpetual','internal') THEN (CASE WHEN activated_at IS NULL AND status = 'pending' THEN 'pending' ELSE 'active' END)
                WHEN ends_at >= '9000-01-01' THEN (CASE WHEN activated_at IS NULL AND status = 'pending' THEN 'pending' ELSE 'active' END)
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
                WHEN billing_model = 'perpetual' THEN 'active'
                WHEN ends_at >= '9000-01-01' THEN 'active'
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
            $domain = self::normalizeInstallationUrl((string) $data['domain']);
            if (self::normalizeDomain($domain) === '') throw new \RuntimeException('Domain instalasi wajib diisi.');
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
            $requestedType = (string) ($data['license_type'] ?? '');
            if (!in_array($requestedType, self::TYPES, true)) {
                $requestedType = (int) ($package['is_internal'] ?? 0) === 1
                    ? 'internal'
                    : ((int) ($package['is_trial'] ?? 0) === 1
                        ? 'trial'
                        : (($package['sale_model'] ?? 'subscription') === 'perpetual' ? 'perpetual' : 'subscription'));
            }
            // The package owns the commercial model. A license can never be a
            // time-bound subscription while sitting on an internal or perpetual package.
            if ((int) ($package['is_internal'] ?? 0) === 1) {
                $requestedType = 'internal';
            } elseif (($package['sale_model'] ?? 'subscription') === 'perpetual') {
                $requestedType = 'perpetual';
            }
            if ($requestedType === 'internal' && (int) ($package['is_internal'] ?? 0) !== 1) {
                throw new \RuntimeException('Tipe lisensi internal hanya untuk paket internal.');
            }
            if ($requestedType === 'trial' && (int) ($package['is_trial'] ?? 0) !== 1) {
                throw new \RuntimeException('Tipe lisensi trial hanya untuk paket trial.');
            }
            $perpetual = in_array($requestedType, ['perpetual', 'internal'], true);
            $endsAt = $perpetual
                ? self::PERPETUAL_END
                : ($data['ends_at'] ?: date('Y-m-d', strtotime($startsAt . ' +' . ((int) $package['duration_days'] - 1) . ' days')));
            if ($endsAt < $startsAt) throw new \RuntimeException('Tanggal berakhir tidak boleh sebelum tanggal mulai.');
            $entitlement = (string) ($data['update_entitlement'] ?? '');
            if (!in_array($entitlement, self::UPDATE_ENTITLEMENTS, true)) {
                $entitlement = $requestedType === 'perpetual'
                    ? (string) ($package['perpetual_update_entitlement'] ?? 'included')
                    : 'included';
            }
            if (!in_array($entitlement, self::UPDATE_ENTITLEMENTS, true)) {
                $entitlement = 'included';
            }

            $token = bin2hex(random_bytes(32));
            $licenseId = Database::insert('licenses', [
                'license_number' => SequenceService::next('LIC', 'licenses', 'license_number'),
                'customer_id' => (int) $customer['id'],
                'installation_id' => $installationId,
                'package_id' => (int) $package['id'],
                'type' => $package['distribution'],
                'license_type' => $requestedType,
                'update_entitlement' => $entitlement,
                'update_entitlement_updated_at' => date('Y-m-d H:i:s'),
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

        $result = Database::transaction(function () use ($license, $fingerprint, $version, $ip, $installationPublicId): array {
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
        $activatedLicense = $result[0];
        if ($activatedLicense && self::isPerpetual($activatedLicense)) {
            try {
                $token = self::issuePerpetualToken((int) $activatedLicense['id']);
                $result[0] = Database::fetch('SELECT * FROM licenses WHERE id = ?', [(int) $activatedLicense['id']]);
                $result['perpetual_token'] = $token['token'];
            } catch (\Throwable $e) {
                error_log('Perpetual token issue failed: ' . $e->getMessage());
            }
        }
        return $result;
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

    /**
     * Simpan URL SIMAD apa adanya (skema, host, subfolder) agar admin dapat
     * membuka dan menyinkronkan instalasi dengan alamat lengkap. Verifikasi
     * aktivasi tetap memakai normalizeDomain() sehingga perbandingan hanya
     * pada host dan tidak terpengaruh http/https, port, atau trailing slash.
     */
    public static function normalizeInstallationUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $value)) {
            $value = 'https://' . ltrim($value, '/');
        }
        $parts = parse_url($value);
        if (!is_array($parts) || empty($parts['host'])) {
            return self::normalizeDomain($value);
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        if (!in_array($scheme, ['http', 'https'], true)) {
            $scheme = 'https';
        }
        $url = $scheme . '://' . strtolower((string) $parts['host']);
        if (!empty($parts['port'])) {
            $url .= ':' . (int) $parts['port'];
        }
        $path = (string) ($parts['path'] ?? '');
        if ($path !== '' && $path !== '/') {
            $url .= '/' . ltrim($path, '/');
        }
        if (!empty($parts['query'])) {
            $url .= '?' . $parts['query'];
        }
        return rtrim($url, '/');
    }

    public static function normalizeDomain(string $domain): string
    {
        $domain = strtolower(trim($domain));
        $domain = preg_replace('~^[a-z][a-z0-9+.-]*://~i', '', $domain) ?? $domain;
        $domain = explode('/', $domain)[0];
        $domain = explode('?', $domain)[0];
        $domain = preg_replace('~:\d+$~', '', $domain) ?? $domain;
        return rtrim($domain, '.');
    }

    /**
     * Alamat lengkap SIMAD untuk ditampilkan/dibuka. Data lama hanya berisi
     * host sehingga otomatis memakai https://.
     */
    public static function installationUrl(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        return str_contains($stored, '://') ? $stored : 'https://' . ltrim($stored, '/');
    }

    public static function packageFeatureCodes(array $package): array
    {
        // Internal packages also use explicit feature assignments. Reducing an
        // internal package must remove features for its installations.
        $rows = Database::fetchAll(
            "SELECT f.code FROM package_features pf
             JOIN features f ON f.id = pf.feature_id
             WHERE pf.package_id = ? AND f.deleted_at IS NULL AND f.status = 'active'
             ORDER BY f.code",
            [(int) $package['id']]
        );
        return array_values(array_unique(array_map(static fn ($row) => (string) $row['code'], $rows)));
    }

    /**
     * Fitur khusus yang hanya diberikan kepada satu lisensi pelanggan.
     * Biasanya berasal dari permintaan fitur yang dikembangkan khusus.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function grantedFeatures(int $licenseId): array
    {
        return Database::fetchAll(
            "SELECT lf.*, f.code, f.name, f.module, f.category, f.status AS feature_status
             FROM license_features lf
             JOIN features f ON f.id = lf.feature_id
             WHERE lf.license_id = ? AND lf.status = 'active'
               AND f.deleted_at IS NULL AND f.status = 'active'
             ORDER BY f.name",
            [$licenseId]
        );
    }

    public static function grantedFeatureCodes(int $licenseId): array
    {
        return array_values(array_unique(array_map(
            static fn ($row) => (string) $row['code'],
            self::grantedFeatures($licenseId)
        )));
    }

    /**
     * Entitlement lengkap satu lisensi: fitur paket utama ditambah fitur
     * khusus pelanggan. Pergantian paket tidak menghapus fitur khusus karena
     * pemberian melekat pada lisensi.
     */
    public static function licenseFeatureCodes(array $license): array
    {
        $package = Database::fetch(
            'SELECT id, is_internal FROM packages WHERE id = ? AND deleted_at IS NULL',
            [(int) $license['package_id']]
        );
        $codes = $package ? self::packageFeatureCodes($package) : [];
        foreach (self::grantedFeatureCodes((int) $license['id']) as $code) {
            $codes[] = $code;
        }
        $codes = array_values(array_unique($codes));
        if (!$package || empty($package['is_internal'])) {
            $internalCodes = Database::fetchAll('SELECT code FROM features WHERE deleted_at IS NULL AND internal_only = 1');
            $internalSet = array_flip(array_map(static fn ($row) => (string) $row['code'], $internalCodes));
            $codes = array_values(array_filter($codes, static fn ($code) => !isset($internalSet[(string) $code])));
        }
        sort($codes);
        return $codes;
    }

    /**
     * Berikan fitur khusus kepada satu lisensi. Fitur harus sudah aktif
     * (disetujui Owner) agar tidak bisa dipakai sebelum siap dijual.
     */
    public static function grantFeature(
        int $licenseId,
        int $featureId,
        ?int $featureRequestId = null,
        ?int $adminId = null,
        ?string $notes = null,
        string $source = 'feature_request'
    ): array {
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [$licenseId]);
        if (!$license) {
            throw new \RuntimeException('Lisensi tidak ditemukan.');
        }
        if (in_array((string) $license['status'], ['cancelled', 'suspended', 'expired'], true)) {
            throw new \RuntimeException('Lisensi tidak aktif; fitur tidak dapat diberikan.');
        }
        $feature = Database::fetch('SELECT * FROM features WHERE id = ? AND deleted_at IS NULL', [$featureId]);
        if (!$feature) {
            throw new \RuntimeException('Fitur tidak ditemukan.');
        }
        if ((string) $feature['status'] !== 'active') {
            throw new \RuntimeException('Fitur belum aktif. Aktifkan fitur di Katalog Fitur terlebih dahulu.');
        }
        $existing = Database::fetch(
            'SELECT * FROM license_features WHERE license_id = ? AND feature_id = ?',
            [$licenseId, $featureId]
        );
        if ($existing && (string) $existing['status'] === 'active') {
            throw new \RuntimeException('Fitur ini sudah diberikan kepada lisensi tersebut.');
        }
        $now = date('Y-m-d H:i:s');
        if ($existing) {
            Database::update('license_features', [
                'feature_request_id' => $featureRequestId ?: $existing['feature_request_id'],
                'source' => mb_substr($source, 0, 40),
                'status' => 'active',
                'notes' => $notes ? mb_substr($notes, 0, 255) : null,
                'granted_by' => $adminId,
                'granted_at' => $now,
                'revoked_by' => null,
                'revoked_at' => null,
                'updated_at' => $now,
            ], 'id = ?', [(int) $existing['id']]);
            $grantId = (int) $existing['id'];
        } else {
            $grantId = Database::insert('license_features', [
                'license_id' => $licenseId,
                'feature_id' => $featureId,
                'feature_request_id' => $featureRequestId ?: null,
                'source' => mb_substr($source, 0, 40),
                'status' => 'active',
                'notes' => $notes ? mb_substr($notes, 0, 255) : null,
                'granted_by' => $adminId,
                'granted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        self::refreshPerpetualToken($licenseId);
        return Database::fetch('SELECT * FROM license_features WHERE id = ?', [$grantId]) ?: [];
    }

    public static function revokeFeature(int $licenseId, int $grantId, ?int $adminId = null): array
    {
        $grant = Database::fetch(
            'SELECT * FROM license_features WHERE id = ? AND license_id = ?',
            [$grantId, $licenseId]
        );
        if (!$grant) {
            throw new \RuntimeException('Pemberian fitur tidak ditemukan pada lisensi ini.');
        }
        if ((string) $grant['status'] !== 'active') {
            throw new \RuntimeException('Fitur ini sudah tidak aktif pada lisensi.');
        }
        $now = date('Y-m-d H:i:s');
        Database::update('license_features', [
            'status' => 'revoked',
            'revoked_by' => $adminId,
            'revoked_at' => $now,
            'updated_at' => $now,
        ], 'id = ?', [(int) $grantId]);
        self::refreshPerpetualToken($licenseId);
        return $grant;
    }

    /**
     * Lisensi yang menjadi tujuan pemberian fitur dari sebuah permintaan.
     * Utamakan lisensi pada instalasi asal permintaan, lalu lisensi aktif
     * terbaru milik pelanggan.
     */
    public static function licenseForFeatureRequest(array $request): ?array
    {
        $license = null;
        if (!empty($request['installation_id'])) {
            $license = Database::fetch(
                "SELECT l.*, pk.name AS package_name, pk.code AS package_code
                 FROM licenses l JOIN packages pk ON pk.id = l.package_id
                 WHERE l.installation_id = ? AND l.deleted_at IS NULL
                   AND l.status NOT IN ('cancelled')
                 ORDER BY FIELD(l.status, 'active', 'renewal_due', 'grace', 'pending', 'expired', 'suspended'), l.id DESC
                 LIMIT 1",
                [(int) $request['installation_id']]
            );
        }
        if (!$license && !empty($request['customer_id'])) {
            $license = Database::fetch(
                "SELECT l.*, pk.name AS package_name, pk.code AS package_code
                 FROM licenses l JOIN packages pk ON pk.id = l.package_id
                 WHERE l.customer_id = ? AND l.deleted_at IS NULL
                   AND l.status NOT IN ('cancelled')
                 ORDER BY FIELD(l.status, 'active', 'renewal_due', 'grace', 'pending', 'expired', 'suspended'), l.id DESC
                 LIMIT 1",
                [(int) $request['customer_id']]
            );
        }
        return $license;
    }

    private static function refreshPerpetualToken(int $licenseId): void
    {
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ?', [$licenseId]);
        if (!$license || !self::isPerpetual($license)) {
            return;
        }
        try {
            self::issuePerpetualToken($licenseId);
        } catch (\Throwable $e) {
            error_log('Perpetual token refresh after feature grant change failed: ' . $e->getMessage());
        }
    }

    /**
     * Signed, locally verifiable license token. Used for perpetual and internal
     * licenses so they do not require a live Superadmin connection.
     */
    public static function issuePerpetualToken(int $licenseId, ?int $adminId = null): array
    {
        $license = Database::fetch(
            'SELECT l.*, i.installation_id AS installation_public_id, pk.code AS package_code, pk.name AS package_name,
                    pk.distribution, pk.is_internal, pk.is_trial, pk.institution_limit, pk.user_limit, pk.storage_limit_gb
             FROM licenses l
             JOIN installations i ON i.id = l.installation_id
             JOIN packages pk ON pk.id = l.package_id
             WHERE l.id = ? AND l.deleted_at IS NULL',
            [$licenseId]
        );
        if (!$license) {
            throw new \RuntimeException('Lisensi tidak ditemukan.');
        }
        if (!self::isPerpetual($license)) {
            throw new \RuntimeException('Token perpetual hanya untuk lisensi perpetual atau internal.');
        }
        if (in_array($license['status'], ['cancelled', 'suspended'], true)) {
            throw new \RuntimeException('Lisensi tidak aktif; token tidak dapat diterbitkan.');
        }
        $features = self::licenseFeatureCodes($license);
        $payload = [
            'schema' => 1,
            'license_number' => (string) $license['license_number'],
            'license_type' => self::modelOf($license),
            'installation_id' => (string) $license['installation_public_id'],
            'customer_id' => (int) $license['customer_id'],
            'package' => [
                'id' => (int) $license['package_id'],
                'code' => (string) $license['package_code'],
                'name' => (string) $license['package_name'],
                'distribution' => (string) $license['distribution'],
                'is_internal' => (int) $license['is_internal'] === 1,
                'is_trial' => (int) $license['is_trial'] === 1,
            ],
            'features' => $features,
            'limits' => [
                'institution_limit' => $license['institution_limit'] !== null ? (int) $license['institution_limit'] : null,
                'user_limit' => $license['user_limit'] !== null ? (int) $license['user_limit'] : null,
                'storage_limit_gb' => $license['storage_limit_gb'] !== null ? (int) $license['storage_limit_gb'] : null,
            ],
            'update_entitlement' => self::updateEntitlement($license),
            'issued_at' => date(DATE_ATOM),
            'key_id' => SigningService::keyId(SigningService::LICENSE),
            'algorithm' => 'ed25519',
        ];
        $canonical = SigningService::canonical($payload);
        $signature = SigningService::sign($canonical, SigningService::LICENSE);
        $envelope = json_encode([
            'payload' => base64_encode($canonical),
            'signature' => $signature,
            'key_id' => $payload['key_id'],
            'algorithm' => 'ed25519',
        ], JSON_UNESCAPED_SLASHES);
        if ($envelope === false) {
            throw new \RuntimeException('Token lisensi gagal dibuat.');
        }
        $now = date('Y-m-d H:i:s');
        Database::update('licenses', [
            'perpetual_token' => $envelope,
            'perpetual_issued_at' => $now,
            'perpetual_payload_hash' => hash('sha256', $canonical),
            'update_entitlement_updated_at' => $license['update_entitlement_updated_at'] ?: $now,
            'updated_at' => $now,
        ], 'id = ?', [$licenseId]);
        Database::insert('license_tokens', [
            'license_id' => $licenseId,
            'token_hash' => hash('sha256', $envelope),
            'key_id' => (string) $payload['key_id'],
            'purpose' => 'perpetual',
            'issued_at' => $now,
        ]);
        return ['token' => $envelope, 'payload' => $payload, 'issued_at' => $now];
    }

    public static function verifyPerpetualToken(string $token): ?array
    {
        $envelope = json_decode($token, true);
        if (!is_array($envelope) || empty($envelope['payload']) || empty($envelope['signature'])) {
            return null;
        }
        $canonical = base64_decode((string) $envelope['payload'], true);
        if ($canonical === false) {
            return null;
        }
        $valid = SigningService::verify(
            $canonical,
            (string) $envelope['signature'],
            SigningService::LICENSE,
            isset($envelope['key_id']) ? (string) $envelope['key_id'] : null
        );
        if (!$valid) {
            return null;
        }
        $payload = json_decode($canonical, true);
        return is_array($payload) ? $payload : null;
    }

    public static function setUpdateEntitlement(int $licenseId, string $entitlement, string $source = 'manual', ?string $notes = null, ?int $adminId = null): void
    {
        if (!in_array($entitlement, self::UPDATE_ENTITLEMENTS, true)) {
            throw new \RuntimeException('Hak update tidak valid.');
        }
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [$licenseId]);
        if (!$license) {
            throw new \RuntimeException('Lisensi tidak ditemukan.');
        }
        $old = self::updateEntitlement($license);
        $now = date('Y-m-d H:i:s');
        $work = function () use ($licenseId, $entitlement, $source, $notes, $adminId, $old, $now): void {
            Database::update('licenses', [
                'update_entitlement' => $entitlement,
                'update_entitlement_updated_at' => $now,
                'updated_at' => $now,
            ], 'id = ?', [$licenseId]);
            Database::insert('update_entitlement_histories', [
                'license_id' => $licenseId,
                'old_entitlement' => $old,
                'new_entitlement' => $entitlement,
                'source' => mb_substr($source, 0, 40),
                'notes' => $notes ? mb_substr($notes, 0, 255) : null,
                'admin_id' => $adminId,
                'created_at' => $now,
            ]);
        };
        if (Database::inTransaction()) {
            $work();
        } else {
            Database::transaction($work);
        }
    }

    public static function defaultEntitlementFor(string $licenseType): string
    {
        return $licenseType === 'internal' ? 'included' : 'included';
    }

    public static function extend(int $licenseId, string $newEndsAt): void
    {
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [$licenseId]);
        if (!$license) throw new \RuntimeException('Lisensi tidak ditemukan.');
        if (self::isPerpetual($license)) throw new \RuntimeException('Lisensi internal dan perpetual tidak memiliki masa berakhir.');
        if ($newEndsAt < $license['starts_at']) throw new \RuntimeException('Tanggal berakhir tidak valid.');
        $status = self::effectiveStatus(array_merge($license, ['ends_at' => $newEndsAt]));
        Database::update('licenses', [
            'ends_at' => $newEndsAt,
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$licenseId]);
    }
}
