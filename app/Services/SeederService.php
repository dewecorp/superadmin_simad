<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Seeds permissions, roles, package skeleton, and default settings.
 * Shared by the CLI script and the web installer.
 */
final class SeederService
{
    public static function run(PDO $pdo): void
    {
        $permissions = require SBM_ROOT . '/config/permissions.php';

        $permStmt = $pdo->prepare('INSERT INTO permissions (name, slug, group_name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), group_name = VALUES(group_name)');
        foreach ($permissions as $slug => [$name, $group]) {
            $permStmt->execute([$name, $slug, $group]);
        }

        $roles = [
            'super-admin' => ['Super Admin / Owner', 'Akses penuh seluruh sistem', 1],
            'administrator' => ['Administrator', 'Pelanggan, langganan, lisensi, dan operasional', 1],
            'finance' => ['Finance', 'Invoice, pembayaran, dan laporan keuangan', 1],
            'support' => ['Support', 'Tiket bantuan dan komunikasi pelanggan', 1],
            'developer' => ['Developer', 'Permintaan fitur, rilis, dan distribusi update', 1],
        ];
        $roleStmt = $pdo->prepare('INSERT INTO roles (name, slug, description, is_system) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description)');
        foreach ($roles as $slug => [$name, $description, $isSystem]) {
            $roleStmt->execute([$name, $slug, $description, $isSystem]);
        }

        $roleMap = [];
        foreach ($pdo->query('SELECT id, slug FROM roles')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $roleMap[$row['slug']] = (int) $row['id'];
        }
        $permMap = [];
        foreach ($pdo->query('SELECT id, slug FROM permissions')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $permMap[$row['slug']] = (int) $row['id'];
        }

        $grants = [
            'super-admin' => array_keys($permMap),
            'administrator' => [
                'dashboard.view', 'customers.view', 'customers.create', 'customers.update', 'customers.delete', 'customers.export',
                'foundations.view', 'foundations.manage', 'products.view', 'catalog.view', 'catalog.sync', 'licenses.view', 'licenses.manage',
                'subscriptions.view', 'subscriptions.manage', 'finance.view', 'tickets.view', 'features.view',
                'releases.view', 'monitoring.view', 'promos.view', 'reports.view', 'settings.view', 'admins.view', 'audit.view',
            ],
            'finance' => [
                'dashboard.view', 'customers.view', 'products.view', 'subscriptions.view', 'finance.view', 'finance.manage',
                'finance.verify', 'finance.export', 'reports.view', 'reports.export',
            ],
            'support' => [
                'dashboard.view', 'customers.view', 'licenses.view', 'subscriptions.view', 'tickets.view', 'tickets.manage',
                'features.view', 'features.manage', 'monitoring.view', 'reports.view',
            ],
            'developer' => [
                'dashboard.view', 'customers.view', 'products.view', 'catalog.view', 'licenses.view', 'tickets.view', 'features.view',
                'features.manage', 'releases.view', 'releases.manage', 'monitoring.view', 'monitoring.manage', 'reports.view',
            ],
        ];

        $pdo->exec('DELETE FROM role_permissions WHERE role_id IN (SELECT id FROM roles WHERE is_system = 1)');
        $assign = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
        foreach ($grants as $roleSlug => $permissionSlugs) {
            foreach ($permissionSlugs as $permissionSlug) {
                if (isset($roleMap[$roleSlug], $permMap[$permissionSlug])) {
                    $assign->execute([$roleMap[$roleSlug], $permMap[$permissionSlug]]);
                }
            }
        }

        $pdo->exec("INSERT INTO products (name, slug, distribution, description, status, sort_order) VALUES
            ('SIMAD Cloud', 'simad-cloud', 'cloud', 'Distribusi SIMAD yang dikelola penuh oleh penyedia layanan.', 'active', 1),
            ('SIMAD Self-Hosted', 'simad-self-hosted', 'self_hosted', 'Distribusi SIMAD yang dipasang pada server milik pelanggan.', 'active', 2)
            ON DUPLICATE KEY UPDATE name = VALUES(name), distribution = VALUES(distribution)");

        $productMap = [];
        foreach ($pdo->query('SELECT id, slug FROM products')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $productMap[$row['slug']] = (int) $row['id'];
        }
        $packageSkeleton = [
            ['cloud-starter', 'Cloud Starter', 'cloud', 'simad-cloud', 0, 0, 365],
            ['cloud-professional', 'Cloud Professional', 'cloud', 'simad-cloud', 0, 0, 365],
            ['cloud-yayasan', 'Cloud Yayasan', 'cloud', 'simad-cloud', 0, 0, 365],
            ['cloud-trial', 'Trial Terbatas', 'cloud', 'simad-cloud', 0, 1, 30],
            ['cloud-internal', 'Internal', 'cloud', 'simad-cloud', 1, 0, 3650],
            ['selfhosted-starter', 'Self-Hosted Starter', 'self_hosted', 'simad-self-hosted', 0, 0, 365],
            ['selfhosted-professional', 'Self-Hosted Professional', 'self_hosted', 'simad-self-hosted', 0, 0, 365],
            ['selfhosted-premium', 'Self-Hosted Premium', 'self_hosted', 'simad-self-hosted', 0, 0, 365],
        ];
        $pkg = $pdo->prepare("INSERT INTO packages (product_id, name, code, distribution, duration_days, is_internal, is_trial, promo_price, regular_price, activation_fee, description, status, sort_order)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, 'Konfigurasi awal. Atur harga, batas, dan fasilitas sebelum diaktifkan.', 'draft', ?)
            ON DUPLICATE KEY UPDATE name = VALUES(name), product_id = VALUES(product_id)");
        $sort = 1;
        foreach ($packageSkeleton as [$code, $name, $distribution, $productSlug, $isInternal, $isTrial, $durationDays]) {
            $pkg->execute([$productMap[$productSlug], $name, $code, $distribution, $durationDays, $isInternal, $isTrial, $sort++]);
        }

        $defaults = [
            ['business_name', 'SIMAD', 'business', 'text', 'Nama bisnis'],
            ['business_legal_name', '', 'business', 'text', 'Nama badan usaha'],
            ['business_email', '', 'business', 'email', 'Email bisnis'],
            ['business_phone', '', 'business', 'text', 'Nomor WhatsApp bisnis'],
            ['business_address', '', 'business', 'textarea', 'Alamat bisnis'],
            ['business_logo', '', 'business', 'file', 'Logo bisnis'],
            ['bank_name', '', 'payment', 'text', 'Nama bank'],
            ['bank_account_number', '', 'payment', 'text', 'Nomor rekening'],
            ['bank_account_name', '', 'payment', 'text', 'Nama pemilik rekening'],
            ['invoice_prefix', 'INV', 'invoice', 'text', 'Prefix nomor invoice'],
            ['invoice_due_days', '14', 'invoice', 'number', 'Jatuh tempo invoice (hari)'],
            ['invoice_notes', 'Pembayaran diverifikasi maksimal 1x24 jam pada hari kerja.', 'invoice', 'textarea', 'Catatan invoice'],
            ['tax_percent', '0', 'invoice', 'number', 'Persentase pajak'],
            ['license_grace_days', '30', 'license', 'number', 'Masa tenggang lisensi (hari)'],
            ['license_offline_grace_days', '30', 'license', 'number', 'Toleransi offline default (hari)'],
            ['license_validation_interval_hours', '24', 'license', 'number', 'Interval validasi default (jam)'],
            ['sync_auto_request', '1', 'sync', 'boolean', 'Minta manifest otomatis setelah konfigurasi paket berubah'],
            ['sync_request_interval_hours', '24', 'sync', 'number', 'Jeda minimal permintaan sinkronisasi per instalasi (jam)'],
            ['sync_offline_tolerance_days', '30', 'sync', 'number', 'Toleransi cache offline SIMAD (hari)'],
            ['reminder_days', '30,14,7', 'notifications', 'text', 'Hari pengingat sebelum berakhir'],
            ['notifications_enabled', '0', 'notifications', 'boolean', 'Aktifkan pengiriman notifikasi eksternal'],
            ['email_from', '', 'email', 'email', 'Email pengirim'],
            ['whatsapp_gateway_url', '', 'whatsapp', 'text', 'Endpoint gateway WhatsApp'],
            ['whatsapp_token', '', 'whatsapp', 'password', 'Token gateway WhatsApp'],
        ];
        $setting = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value, setting_group, setting_type, label) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE label = VALUES(label)');
        foreach ($defaults as [$key, $value, $group, $type, $label]) {
            $setting->execute([$key, $value, $group, $type, $label]);
        }
    }
}
