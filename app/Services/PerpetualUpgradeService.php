<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

/**
 * Paid upgrade path for perpetual licenses.
 *
 * A purchase always produces an invoice. Entitlement is only extended after
 * finance verifies the payment; nothing is applied on request alone.
 */
final class PerpetualUpgradeService
{
    public static function create(int $licenseId, string $toVersion, ?float $amount, ?int $adminId, ?string $notes = null): array
    {
        $license = Database::fetch(
            'SELECT l.*, c.name AS customer_name, p.code AS package_code, p.name AS package_name, p.update_upgrade_price
             FROM licenses l JOIN customers c ON c.id = l.customer_id JOIN packages p ON p.id = l.package_id
             WHERE l.id = ? AND l.deleted_at IS NULL',
            [$licenseId]
        );
        if (!$license) {
            throw new \RuntimeException('Lisensi tidak ditemukan.');
        }
        if (LicenseService::modelOf($license) !== 'perpetual') {
            throw new \RuntimeException('Upgrade berbayar hanya untuk lisensi perpetual.');
        }
        $toVersion = trim($toVersion);
        if ($toVersion === '') {
            throw new \RuntimeException('Versi tujuan wajib diisi.');
        }
        $release = Database::fetch("SELECT * FROM software_releases WHERE version = ? AND status = 'published' AND deleted_at IS NULL", [$toVersion]);
        if (!$release) {
            throw new \RuntimeException('Versi tujuan harus rilis yang sudah dipublikasikan.');
        }
        $price = $amount !== null && $amount > 0 ? $amount : (float) ($license['update_upgrade_price'] ?? 0);
        if ($price <= 0) {
            throw new \RuntimeException('Harga upgrade paket belum diatur. Atur harga upgrade pada paket terlebih dahulu.');
        }
        $now = date('Y-m-d H:i:s');
        return Database::transaction(function () use ($license, $release, $price, $notes, $adminId, $now): array {
            $purchaseId = Database::insert('perpetual_upgrade_purchases', [
                'purchase_number' => SequenceService::next('UPG', 'perpetual_upgrade_purchases', 'purchase_number'),
                'customer_id' => (int) $license['customer_id'],
                'license_id' => (int) $license['id'],
                'package_id' => (int) $license['package_id'],
                'from_version' => $license['version'] ?: null,
                'to_version' => (string) $release['version'],
                'amount' => $price,
                'status' => 'invoiced',
                'notes' => $notes ?: null,
                'requested_by' => $adminId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $advanceDays = max(1, (int) setting('invoice_due_days', 14));
            $prefix = strtoupper((string) setting('invoice_prefix', 'INV'));
            $invoiceId = Database::insert('invoices', [
                'invoice_number' => SequenceService::next($prefix ?: 'INV', 'invoices', 'invoice_number'),
                'invoice_type' => 'update_upgrade',
                'customer_id' => (int) $license['customer_id'],
                'upgrade_purchase_id' => $purchaseId,
                'issue_date' => date('Y-m-d'),
                'due_date' => date('Y-m-d', strtotime('+' . $advanceDays . ' days')),
                'subtotal' => $price,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'total_amount' => $price,
                'status' => 'unpaid',
                'notes' => 'Upgrade perpetual ke versi ' . $release['version'] . '. Hak update setelah pembayaran diverifikasi.',
                'created_by' => $adminId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            Database::insert('invoice_items', [
                'invoice_id' => $invoiceId,
                'package_id' => (int) $license['package_id'],
                'description' => 'Upgrade perpetual ' . $license['package_name'] . ' ke versi ' . $release['version'],
                'quantity' => 1,
                'unit_price' => $price,
                'amount' => $price,
                'sort_order' => 0,
            ]);
            Database::update('perpetual_upgrade_purchases', ['invoice_id' => $invoiceId, 'updated_at' => $now], 'id = ?', [$purchaseId]);
            return ['purchase_id' => $purchaseId, 'invoice_id' => $invoiceId];
        });
    }

    public static function apply(int $purchaseId, ?int $paymentId = null): void
    {
        $purchase = Database::fetch('SELECT * FROM perpetual_upgrade_purchases WHERE id = ?', [$purchaseId]);
        if (!$purchase) {
            throw new \RuntimeException('Pembelian upgrade tidak ditemukan.');
        }
        if (in_array($purchase['status'], ['applied', 'cancelled'], true)) {
            return;
        }
        $invoice = $purchase['invoice_id'] ? Database::fetch('SELECT * FROM invoices WHERE id = ?', [(int) $purchase['invoice_id']]) : null;
        if (!$invoice || $invoice['status'] !== 'paid') {
            throw new \RuntimeException('Invoice upgrade belum lunas.');
        }
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [(int) $purchase['license_id']]);
        if (!$license) {
            throw new \RuntimeException('Lisensi tidak ditemukan.');
        }
        $now = date('Y-m-d H:i:s');
        Database::update('perpetual_upgrade_purchases', [
            'status' => 'applied',
            'payment_id' => $paymentId,
            'applied_at' => $now,
            'updated_at' => $now,
        ], 'id = ?', [$purchaseId]);
        LicenseService::setUpdateEntitlement(
            (int) $license['id'],
            'included',
            'paid_upgrade',
            'Upgrade perpetual ke versi ' . $purchase['to_version'] . ' (purchase ' . $purchase['purchase_number'] . ').',
            Auth::id()
        );
        try {
            LicenseService::issuePerpetualToken((int) $license['id'], Auth::id());
        } catch (\Throwable $e) {
            error_log('Token refresh after upgrade failed: ' . $e->getMessage());
        }
    }

    public static function applyForInvoice(array $invoice, ?int $paymentId = null): bool
    {
        if (empty($invoice['upgrade_purchase_id'])) {
            return false;
        }
        self::apply((int) $invoice['upgrade_purchase_id'], $paymentId);
        return true;
    }
}
