<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\UploadService;

final class InvoiceService
{
    public static function createSubscriptionInvoice(int $subscriptionId, string $type, string $periodStart, string $periodEnd, float $amount, ?string $promoCode, ?string $notes = null): int
    {
        $subscription = Database::fetch('SELECT s.*, p.name AS package_name, c.name AS customer_name, c.type AS customer_type FROM subscriptions s JOIN packages p ON p.id = s.package_id JOIN customers c ON c.id = s.customer_id WHERE s.id = ? AND s.deleted_at IS NULL', [$subscriptionId]);
        if (!$subscription) throw new \RuntimeException('Langganan tidak ditemukan.');
        $promo = self::resolvePromotion($promoCode, $subscription, (int) $subscription['package_id'], $amount);
        $discount = $promo ? self::promotionDiscount($promo, $amount) : 0.0;
        $taxPercent = (float) setting('tax_percent', 0);
        $tax = round(max(0, $amount - $discount) * $taxPercent / 100, 2);
        $total = max(0, $amount - $discount + $tax);
        $dueDays = max(1, (int) setting('invoice_due_days', 14));
        $prefix = strtoupper((string) setting('invoice_prefix', 'INV'));

        $invoiceId = Database::insert('invoices', [
            'invoice_number' => SequenceService::next($prefix ?: 'INV', 'invoices', 'invoice_number'),
            'invoice_type' => $type,
            'customer_id' => (int) $subscription['customer_id'],
            'subscription_id' => $subscriptionId,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'promotion_id' => $promo ? (int) $promo['id'] : null,
            'issue_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d', strtotime('+' . $dueDays . ' days')),
            'subtotal' => $amount,
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'total_amount' => $total,
            'status' => 'unpaid',
            'notes' => $notes,
            'created_by' => Auth::id(),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $isPerpetual = $type === 'perpetual';
        $description = $isPerpetual
            ? 'Lisensi jual putus (lifetime) ' . $subscription['package_name'] . ' (sekali bayar)'
            : (($type === 'renewal' ? 'Perpanjangan ' : 'Langganan ') . $subscription['package_name'] . ' (' . $periodStart . ' s/d ' . $periodEnd . ')');
        Database::insert('invoice_items', [
            'invoice_id' => $invoiceId,
            'package_id' => (int) $subscription['package_id'],
            'description' => $description,
            'quantity' => 1,
            'unit_price' => $amount,
            'amount' => $amount,
            'sort_order' => 0,
        ]);
        if ($promo) {
            self::recordPromotionUsage($promo, $subscription, $invoiceId, $discount);
        }
        return $invoiceId;
    }

    public static function createCustom(array $data): int
    {
        $customer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $data['customer_id']]);
        if (!$customer) throw new \RuntimeException('Pelanggan tidak ditemukan.');
        $items = [];
        $subtotal = 0.0;
        foreach ($data['items'] as $item) {
            $description = trim((string) ($item['description'] ?? ''));
            $quantity = max(1, (int) ($item['quantity'] ?? 1));
            $unitPrice = max(0, (float) ($item['unit_price'] ?? 0));
            if ($description === '' || $unitPrice <= 0) continue;
            $amount = $quantity * $unitPrice;
            $items[] = ['description' => $description, 'quantity' => $quantity, 'unit_price' => $unitPrice, 'amount' => $amount];
            $subtotal += $amount;
        }
        if (!$items) throw new \RuntimeException('Minimal satu item invoice dengan harga lebih dari nol.');
        $manualDiscount = max(0, (float) ($data['discount_amount'] ?? 0));
        $discount = min($manualDiscount, $subtotal);
        $taxPercent = (float) setting('tax_percent', 0);
        $tax = round(max(0, $subtotal - $discount) * $taxPercent / 100, 2);
        $total = max(0, $subtotal - $discount + $tax);
        $dueDays = max(1, (int) setting('invoice_due_days', 14));
        $prefix = strtoupper((string) setting('invoice_prefix', 'INV'));

        $invoiceId = Database::insert('invoices', [
            'invoice_number' => SequenceService::next($prefix ?: 'INV', 'invoices', 'invoice_number'),
            'invoice_type' => 'custom',
            'customer_id' => (int) $customer['id'],
            'subscription_id' => null,
            'period_start' => null,
            'period_end' => null,
            'promotion_id' => null,
            'issue_date' => $data['issue_date'] ?: date('Y-m-d'),
            'due_date' => $data['due_date'] ?: date('Y-m-d', strtotime('+' . $dueDays . ' days')),
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'total_amount' => $total,
            'status' => 'unpaid',
            'notes' => $data['notes'] ?: null,
            'created_by' => Auth::id(),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $sort = 0;
        foreach ($items as $item) {
            Database::insert('invoice_items', array_merge($item, [
                'invoice_id' => $invoiceId,
                'package_id' => null,
                'sort_order' => $sort++,
            ]));
        }
        return $invoiceId;
    }

    public static function storePayment(int $invoiceId, array $data, ?array $proof): int
    {
        $invoice = Database::fetch('SELECT * FROM invoices WHERE id = ? AND deleted_at IS NULL', [$invoiceId]);
        if (!$invoice) throw new \RuntimeException('Invoice tidak ditemukan.');
        if (in_array($invoice['status'], ['paid', 'cancelled'], true)) throw new \RuntimeException('Invoice tidak dapat menerima pembayaran pada status ini.');
        $amount = (float) $data['amount'];
        if ($amount <= 0) throw new \RuntimeException('Nominal pembayaran harus lebih dari nol.');

        return Database::transaction(function () use ($invoice, $amount, $data, $proof): int {
            $paymentId = Database::insert('payments', [
                'payment_number' => SequenceService::next('PAY', 'payments', 'payment_number'),
                'invoice_id' => (int) $invoice['id'],
                'customer_id' => (int) $invoice['customer_id'],
                'method' => $data['method'] ?: 'bank_transfer',
                'amount' => $amount,
                'paid_at' => $data['paid_at'] ?: date('Y-m-d H:i:s'),
                'status' => 'waiting_verification',
                'reference' => $data['reference'] ?: null,
                'notes' => $data['notes'] ?: null,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            if ($proof && !empty($proof['name'])) {
                $stored = UploadService::store($proof, 'proofs', (array) config('uploads.proof_mimes'), (int) config('uploads.max_bytes'));
                Database::insert('payment_proofs', [
                    'payment_id' => $paymentId,
                    'file_path' => $stored['file_path'],
                    'original_name' => $stored['original_name'],
                    'mime_type' => $stored['mime_type'],
                    'size_bytes' => $stored['size_bytes'],
                    'uploaded_by' => Auth::id(),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
            Database::update('invoices', ['status' => 'waiting_verification', 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $invoice['id']]);
            NotificationService::permission('finance.verify', 'payment', 'Pembayaran menunggu verifikasi',
                'Pembayaran ' . money($amount) . ' untuk invoice ' . $invoice['invoice_number'] . ' menunggu verifikasi.',
                '/finance/payments');
            return $paymentId;
        });
    }

    public static function verifyPayment(int $paymentId): void
    {
        $payment = Database::fetch('SELECT p.*, i.invoice_number, i.total_amount, i.subscription_id, i.period_start, i.period_end, i.invoice_type, i.customer_id AS invoice_customer_id FROM payments p JOIN invoices i ON i.id = p.invoice_id WHERE p.id = ?', [$paymentId]);
        if (!$payment) throw new \RuntimeException('Pembayaran tidak ditemukan.');
        if ($payment['status'] !== 'waiting_verification') throw new \RuntimeException('Pembayaran sudah diproses.');

        Database::transaction(function () use ($payment, $paymentId): void {
            $now = date('Y-m-d H:i:s');
            Database::update('payments', [
                'status' => 'verified',
                'verified_by' => Auth::id(),
                'verified_at' => $now,
                'rejection_reason' => null,
                'updated_at' => $now,
            ], 'id = ?', [$paymentId]);

            $verifiedTotal = (float) Database::value('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = ? AND status = ?', [(int) $payment['invoice_id'], 'verified']);
            $invoice = Database::fetch('SELECT * FROM invoices WHERE id = ?', [(int) $payment['invoice_id']]);
            $fullyPaid = $verifiedTotal >= (float) $invoice['total_amount'];
            Database::update('invoices', [
                'status' => $fullyPaid ? 'paid' : 'unpaid',
                'paid_at' => $fullyPaid ? $now : null,
                'updated_at' => $now,
            ], 'id = ?', [(int) $invoice['id']]);

            if ($fullyPaid) {
                self::applyEntitlement($invoice, (float) $verifiedTotal);
            }
            NotificationService::customer(
                (int) $invoice['customer_id'],
                'payment',
                $fullyPaid ? 'Pembayaran diterima' : 'Pembayaran sebagian diverifikasi',
                'Invoice ' . $invoice['invoice_number'] . ' — total diverifikasi ' . money($verifiedTotal) . '.',
                null
            );
            Audit::log('payment.verified', 'payment', (string) $paymentId, 'Pembayaran diverifikasi untuk invoice ' . $invoice['invoice_number'], ['invoice_id' => (int) $invoice['id'], 'amount' => (float) $payment['amount']]);
        });
    }

    public static function rejectPayment(int $paymentId, string $reason): void
    {
        $payment = Database::fetch('SELECT p.*, i.invoice_number FROM payments p JOIN invoices i ON i.id = p.invoice_id WHERE p.id = ?', [$paymentId]);
        if (!$payment) throw new \RuntimeException('Pembayaran tidak ditemukan.');
        if ($payment['status'] !== 'waiting_verification') throw new \RuntimeException('Pembayaran sudah diproses.');
        Database::transaction(function () use ($payment, $paymentId, $reason): void {
            Database::update('payments', [
                'status' => 'rejected',
                'verified_by' => Auth::id(),
                'verified_at' => date('Y-m-d H:i:s'),
                'rejection_reason' => mb_substr($reason, 0, 255),
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$paymentId]);
            $pending = (int) Database::value('SELECT COUNT(*) FROM payments WHERE invoice_id = ? AND status = ?', [(int) $payment['invoice_id'], 'waiting_verification']);
            if ($pending === 0) {
                Database::update('invoices', ['status' => 'unpaid', 'updated_at' => date('Y-m-d H:i:s')], 'id = ? AND status = ?', [(int) $payment['invoice_id'], 'waiting_verification']);
            }
            Audit::log('payment.rejected', 'payment', (string) $paymentId, 'Pembayaran ditolak: ' . $reason);
        });
    }

    public static function cancelInvoice(int $invoiceId): void
    {
        $invoice = Database::fetch('SELECT * FROM invoices WHERE id = ? AND deleted_at IS NULL', [$invoiceId]);
        if (!$invoice) throw new \RuntimeException('Invoice tidak ditemukan.');
        if (in_array($invoice['status'], ['paid', 'cancelled'], true)) throw new \RuntimeException('Invoice pada status ini tidak dapat dibatalkan.');
        Database::transaction(function () use ($invoice, $invoiceId): void {
            Database::update('invoices', ['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$invoiceId]);
            $usage = Database::fetch('SELECT * FROM promotion_usages WHERE invoice_id = ?', [$invoiceId]);
            if ($usage) {
                Database::query('UPDATE promotions SET used_count = GREATEST(0, used_count - 1) WHERE id = ?', [(int) $usage['promotion_id']]);
            }
            Audit::log('invoice.cancelled', 'invoice', (string) $invoiceId, 'Invoice dibatalkan: ' . $invoice['invoice_number']);
        });
    }

    public static function updateInvoice(int $invoiceId, array $data): void
    {
        $invoice = Database::fetch('SELECT * FROM invoices WHERE id = ? AND deleted_at IS NULL', [$invoiceId]);
        if (!$invoice) throw new \RuntimeException('Invoice tidak ditemukan.');
        if (in_array($invoice['status'], ['paid', 'cancelled'], true)) throw new \RuntimeException('Invoice pada status ini tidak dapat diedit.');
        $items = [];
        $subtotal = 0.0;
        foreach ((array) ($data['items'] ?? []) as $item) {
            $description = trim((string) ($item['description'] ?? ''));
            $quantity = max(1, (int) ($item['quantity'] ?? 1));
            $unitPrice = max(0, (float) ($item['unit_price'] ?? 0));
            if ($description === '' || $unitPrice <= 0) continue;
            $amount = $quantity * $unitPrice;
            $items[] = ['description' => $description, 'quantity' => $quantity, 'unit_price' => $unitPrice, 'amount' => $amount];
            $subtotal += $amount;
        }
        if (!$items) throw new \RuntimeException('Minimal satu item invoice dengan harga lebih dari nol.');
        $manualDiscount = max(0, (float) ($data['discount_amount'] ?? 0));
        $discount = min($manualDiscount, $subtotal);
        $taxPercent = (float) setting('tax_percent', 0);
        $tax = round(max(0, $subtotal - $discount) * $taxPercent / 100, 2);
        $total = max(0, $subtotal - $discount + $tax);
        Database::transaction(function () use ($invoice, $invoiceId, $items, $subtotal, $discount, $tax, $total, $data): void {
            $now = date('Y-m-d H:i:s');
            Database::update('invoices', [
                'issue_date' => ($data['issue_date'] ?? '') ?: $invoice['issue_date'],
                'due_date' => ($data['due_date'] ?? '') ?: $invoice['due_date'],
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'tax_amount' => $tax,
                'total_amount' => $total,
                'notes' => ($data['notes'] ?? '') ?: null,
                'updated_at' => $now,
            ], 'id = ?', [$invoiceId]);
            Database::delete('invoice_items', 'invoice_id = ?', [$invoiceId]);
            $sort = 0;
            foreach ($items as $item) {
                Database::insert('invoice_items', array_merge($item, [
                    'invoice_id' => $invoiceId,
                    'package_id' => null,
                    'sort_order' => $sort++,
                ]));
            }
            Audit::log('invoice.updated', 'invoice', (string) $invoiceId, 'Invoice diperbarui: ' . $invoice['invoice_number']);
        });
    }

    public static function deleteInvoice(int $invoiceId): void
    {
        $invoice = Database::fetch('SELECT * FROM invoices WHERE id = ? AND deleted_at IS NULL', [$invoiceId]);
        if (!$invoice) throw new \RuntimeException('Invoice tidak ditemukan.');
        $verified = (int) Database::value('SELECT COUNT(*) FROM payments WHERE invoice_id = ? AND status = ?', [$invoiceId, 'verified']);
        if ($verified > 0) throw new \RuntimeException('Invoice yang memiliki pembayaran terverifikasi tidak dapat dihapus. Batalkan invoice sebagai gantinya.');
        Database::transaction(function () use ($invoice, $invoiceId): void {
            Database::update('invoices', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [$invoiceId]);
            $usage = Database::fetch('SELECT * FROM promotion_usages WHERE invoice_id = ?', [$invoiceId]);
            if ($usage) {
                Database::query('UPDATE promotions SET used_count = GREATEST(0, used_count - 1) WHERE id = ?', [(int) $usage['promotion_id']]);
                Database::delete('promotion_usages', 'invoice_id = ?', [$invoiceId]);
            }
            Audit::log('invoice.deleted', 'invoice', (string) $invoiceId, 'Invoice dihapus: ' . $invoice['invoice_number']);
        });
    }

    public static function updatePayment(int $paymentId, array $data): void
    {
        $payment = Database::fetch('SELECT * FROM payments WHERE id = ?', [$paymentId]);
        if (!$payment) throw new \RuntimeException('Pembayaran tidak ditemukan.');
        if ($payment['status'] === 'verified') throw new \RuntimeException('Pembayaran terverifikasi tidak dapat diedit.');
        $amount = (float) ($data['amount'] ?? 0);
        if ($amount <= 0) throw new \RuntimeException('Nominal pembayaran harus lebih dari nol.');
        Database::update('payments', [
            'amount' => $amount,
            'paid_at' => ($data['paid_at'] ?? '') ?: $payment['paid_at'],
            'method' => ($data['method'] ?? '') ?: $payment['method'],
            'reference' => ($data['reference'] ?? '') ?: null,
            'notes' => ($data['notes'] ?? '') ?: null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$paymentId]);
        Audit::log('payment.updated', 'payment', (string) $paymentId, 'Pembayaran diperbarui: ' . $payment['payment_number']);
    }

    public static function deletePayment(int $paymentId): void
    {
        $payment = Database::fetch('SELECT * FROM payments WHERE id = ?', [$paymentId]);
        if (!$payment) throw new \RuntimeException('Pembayaran tidak ditemukan.');
        if ($payment['status'] === 'verified') throw new \RuntimeException('Pembayaran terverifikasi tidak dapat dihapus.');
        Database::transaction(function () use ($payment, $paymentId): void {
            Database::delete('payment_proofs', 'payment_id = ?', [$paymentId]);
            Database::delete('payments', 'id = ?', [$paymentId]);
            $pending = (int) Database::value('SELECT COUNT(*) FROM payments WHERE invoice_id = ? AND status = ?', [(int) $payment['invoice_id'], 'waiting_verification']);
            if ($pending === 0) {
                Database::update('invoices', ['status' => 'unpaid', 'updated_at' => date('Y-m-d H:i:s')], 'id = ? AND status = ?', [(int) $payment['invoice_id'], 'waiting_verification']);
            }
            Audit::log('payment.deleted', 'payment', (string) $paymentId, 'Pembayaran dihapus: ' . $payment['payment_number']);
        });
    }

    private static function applyEntitlement(array $invoice, float $amount): void
    {
        if (!empty($invoice['upgrade_purchase_id'])) {
            PerpetualUpgradeService::applyForInvoice($invoice);
            return;
        }
        if (!$invoice['subscription_id'] || !$invoice['period_start'] || !$invoice['period_end']) {
            return;
        }
        $subscription = Database::fetch(
            'SELECT s.*, p.perpetual_update_entitlement, p.sale_model
             FROM subscriptions s LEFT JOIN packages p ON p.id = s.package_id
             WHERE s.id = ? AND s.deleted_at IS NULL',
            [(int) $invoice['subscription_id']]
        );
        if (!$subscription || $subscription['status'] === 'stopped') {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $isPerpetual = ($invoice['invoice_type'] ?? '') === 'perpetual'
            || ($subscription['billing_model'] ?? '') === 'perpetual'
            || ($subscription['sale_model'] ?? '') === 'perpetual';

        if ($isPerpetual) {
            Database::update('subscriptions', [
                'starts_at' => $invoice['period_start'],
                'ends_at' => LicenseService::PERPETUAL_END,
                'status' => 'active',
                'billing_model' => 'perpetual',
                'updated_at' => $now,
            ], 'id = ?', [(int) $subscription['id']]);
        } elseif ($invoice['invoice_type'] === 'new') {
            Database::update('subscriptions', [
                'starts_at' => $invoice['period_start'],
                'ends_at' => $invoice['period_end'],
                'status' => 'active',
                'updated_at' => $now,
            ], 'id = ?', [(int) $subscription['id']]);
        } else {
            $newEnd = max((string) $subscription['ends_at'], (string) $invoice['period_end']);
            Database::update('subscriptions', [
                'ends_at' => $newEnd,
                'status' => 'active',
                'updated_at' => $now,
            ], 'id = ?', [(int) $subscription['id']]);
        }

        if ($subscription['license_id']) {
            $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [(int) $subscription['license_id']]);
            if ($license && !in_array($license['status'], ['cancelled'], true)) {
                if ($isPerpetual) {
                    $entitlement = (string) ($subscription['perpetual_update_entitlement'] ?? LicenseService::updateEntitlement($license));
                    if (!in_array($entitlement, LicenseService::UPDATE_ENTITLEMENTS, true)) {
                        $entitlement = 'included';
                    }
                    $newLicenseStatus = in_array($license['status'], ['suspended'], true)
                        ? 'suspended'
                        : ($license['activated_at'] ? 'active' : 'pending');
                    Database::update('licenses', [
                        'license_type' => 'perpetual',
                        'update_entitlement' => $entitlement,
                        'starts_at' => $invoice['period_start'] ?: $license['starts_at'],
                        'ends_at' => LicenseService::PERPETUAL_END,
                        'status' => $newLicenseStatus,
                        'update_entitlement_updated_at' => $now,
                        'updated_at' => $now,
                    ], 'id = ?', [(int) $license['id']]);
                    Database::insert('update_entitlement_histories', [
                        'license_id' => (int) $license['id'],
                        'old_entitlement' => LicenseService::updateEntitlement($license),
                        'new_entitlement' => $entitlement,
                        'source' => 'perpetual_sale',
                        'notes' => 'Lisensi jual putus diaktifkan setelah pembayaran diverifikasi.',
                        'admin_id' => Auth::id(),
                        'created_at' => $now,
                    ]);
                    if ($license['activated_at']) {
                        try {
                            LicenseService::issuePerpetualToken((int) $license['id'], Auth::id());
                        } catch (\Throwable $e) {
                            error_log('Perpetual token issue after sale payment failed: ' . $e->getMessage());
                        }
                    }
                } else {
                    $newLicenseStatus = in_array($license['status'], ['suspended'], true)
                        ? 'suspended'
                        : ($license['activated_at'] ? LicenseService::effectiveStatus(array_merge($license, ['ends_at' => $invoice['period_end']])) : 'pending');
                    Database::update('licenses', [
                        'starts_at' => $invoice['invoice_type'] === 'new' ? $invoice['period_start'] : $license['starts_at'],
                        'ends_at' => $invoice['invoice_type'] === 'new' ? $invoice['period_end'] : max((string) $license['ends_at'], (string) $invoice['period_end']),
                        'status' => $newLicenseStatus,
                        'updated_at' => $now,
                    ], 'id = ?', [(int) $license['id']]);
                }
            }
        }

        Database::insert('subscription_histories', [
            'subscription_id' => (int) $subscription['id'],
            'license_id' => $subscription['license_id'] ? (int) $subscription['license_id'] : null,
            'action' => 'payment_verified',
            'from_package_id' => (int) $subscription['package_id'],
            'to_package_id' => (int) $subscription['package_id'],
            'old_ends_at' => $subscription['ends_at'],
            'new_ends_at' => $isPerpetual ? LicenseService::PERPETUAL_END : $invoice['period_end'],
            'amount' => $amount,
            'notes' => $isPerpetual
                ? 'Pembayaran jual putus diverifikasi. Lisensi berlaku selamanya (lifetime).'
                : 'Hak langganan diterapkan setelah pembayaran diverifikasi.',
            'admin_id' => Auth::id(),
            'created_at' => $now,
        ]);
    }

    private static function resolvePromotion(?string $code, array $subscription, int $packageId, float $amount): ?array
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') return null;
        $promo = Database::fetch('SELECT * FROM promotions WHERE UPPER(code) = ? AND deleted_at IS NULL LIMIT 1', [$code]);
        if (!$promo) throw new \RuntimeException('Kode promo tidak ditemukan.');
        if ($promo['status'] !== 'active') throw new \RuntimeException('Kode promo tidak aktif.');
        $today = date('Y-m-d');
        if ($promo['starts_at'] && $today < $promo['starts_at']) throw new \RuntimeException('Kode promo belum berlaku.');
        if ($promo['ends_at'] && $today > $promo['ends_at']) throw new \RuntimeException('Kode promo sudah berakhir.');
        if ($promo['quota'] !== null && (int) $promo['used_count'] >= (int) $promo['quota']) throw new \RuntimeException('Kuota promo sudah habis.');
        if ($promo['package_id'] !== null && (int) $promo['package_id'] !== $packageId) throw new \RuntimeException('Kode promo tidak berlaku untuk paket ini.');
        if ($promo['eligible_type'] && $promo['eligible_type'] !== $subscription['customer_type']) throw new \RuntimeException('Kode promo tidak berlaku untuk jenis pelanggan ini.');
        if ((float) $promo['min_amount'] > 0 && $amount < (float) $promo['min_amount']) throw new \RuntimeException('Nilai invoice belum memenuhi minimum promo.');
        return $promo;
    }

    private static function promotionDiscount(array $promo, float $amount): float
    {
        $discount = $promo['discount_type'] === 'percent'
            ? $amount * min(100, max(0, (float) $promo['discount_value'])) / 100
            : (float) $promo['discount_value'];
        return round(min($amount, max(0, $discount)), 2);
    }

    private static function recordPromotionUsage(array $promo, array $subscription, int $invoiceId, float $discount): void
    {
        Database::insert('promotion_usages', [
            'promotion_id' => (int) $promo['id'],
            'customer_id' => (int) $subscription['customer_id'],
            'invoice_id' => $invoiceId,
            'discount_amount' => $discount,
            'used_at' => date('Y-m-d H:i:s'),
        ]);
        Database::query('UPDATE promotions SET used_count = used_count + 1 WHERE id = ?', [(int) $promo['id']]);
    }
}
