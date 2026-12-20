<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\InvoiceService;
use App\Services\LicenseService;
use App\Services\SequenceService;

final class SubscriptionController extends Controller
{
    public function index(): void
    {
        $this->authorize('subscriptions.view');
        LicenseService::syncStatuses();

        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $customerId = (int) $this->request->query('customer_id', 0);
        $page = max(1, (int) $this->request->query('page', 1));

        $where = ['s.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(s.subscription_number LIKE ? OR c.name LIKE ? OR p.name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if (in_array($status, ['draft', 'active', 'renewal_due', 'grace', 'expired', 'stopped'], true)) {
            $where[] = 's.status = ?';
            $params[] = $status;
        }
        if ($customerId > 0) {
            $where[] = 's.customer_id = ?';
            $params[] = $customerId;
        }
        $whereSql = implode(' AND ', $where);
        $join = 'FROM subscriptions s JOIN customers c ON c.id = s.customer_id JOIN packages p ON p.id = s.package_id LEFT JOIN licenses l ON l.id = s.license_id';
        $total = (int) Database::value("SELECT COUNT(*) {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 15);
        $subscriptions = Database::fetchAll(
            "SELECT s.*, c.name AS customer_name, c.customer_number, c.type AS customer_type, p.name AS package_name, p.duration_days,
                    l.license_number
             {$join} WHERE {$whereSql} ORDER BY s.created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $customers = Database::fetchAll('SELECT id, name, customer_number, type FROM customers WHERE deleted_at IS NULL ORDER BY name');
        $packages = Database::fetchAll("SELECT p.*, pr.name AS product_name FROM packages p JOIN products pr ON pr.id = p.product_id WHERE p.deleted_at IS NULL AND p.status = 'active' ORDER BY pr.name, p.sort_order");
        $licenses = Database::fetchAll('SELECT l.id, l.license_number, l.customer_id, l.status FROM licenses l WHERE l.deleted_at IS NULL ORDER BY l.license_number');
        $counts = [
            'active' => (int) Database::value("SELECT COUNT(*) FROM subscriptions WHERE deleted_at IS NULL AND status IN ('active','renewal_due')"),
            'due' => (int) Database::value("SELECT COUNT(*) FROM subscriptions WHERE deleted_at IS NULL AND status = 'renewal_due'"),
            'grace' => (int) Database::value("SELECT COUNT(*) FROM subscriptions WHERE deleted_at IS NULL AND status = 'grace'"),
            'draft' => (int) Database::value("SELECT COUNT(*) FROM subscriptions WHERE deleted_at IS NULL AND status = 'draft'"),
        ];

        $this->view('subscriptions/index', [
            'title' => 'Langganan',
            'subscriptions' => $subscriptions,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'customerFilter' => $customerId,
            'customers' => $customers,
            'packages' => $packages,
            'licenses' => $licenses,
            'counts' => $counts,
            'breadcrumbs' => [['label' => 'Langganan']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('subscriptions.manage');
        $data = $this->validateOrBack([
            'customer_id' => 'required|integer|exists:customers,id',
            'package_id' => 'required|integer|exists:packages,id',
            'license_id' => 'nullable|integer',
            'starts_at' => 'required|date',
            'ends_at' => 'nullable|date',
            'auto_renew' => 'nullable',
            'notes' => 'nullable',
        ], '/subscriptions');

        $customer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $data['customer_id']]);
        $package = Database::fetch('SELECT * FROM packages WHERE id = ? AND deleted_at IS NULL', [(int) $data['package_id']]);
        if (!$customer || !$package) {
            flash('error', 'Data Tidak Valid', 'Pelanggan atau paket tidak ditemukan.');
            redirect('/subscriptions');
        }
        if ($package['status'] !== 'active') {
            flash('error', 'Paket Belum Aktif', 'Aktifkan paket dan atur harga sebelum membuat langganan.');
            redirect('/subscriptions');
        }
        $isInternal = (int) ($package['is_internal'] ?? 0) === 1;
        $billingModel = ($package['sale_model'] ?? 'subscription') === 'perpetual' ? 'perpetual' : 'subscription';
        if ($billingModel === 'perpetual') {
            if ((float) $package['regular_price'] <= 0) {
                flash('error', 'Harga Jual Putus Belum Diatur', 'Atur harga paket terlebih dahulu.');
                redirect('/subscriptions');
            }
        } elseif (!$isInternal && (float) $package['regular_price'] <= 0) {
            flash('error', 'Harga Belum Diatur', 'Atur harga reguler paket terlebih dahulu.');
            redirect('/subscriptions');
        }

        $licenseId = (int) ($data['license_id'] ?? 0);
        if ($licenseId > 0) {
            $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [$licenseId]);
            if (!$license || (int) $license['customer_id'] !== (int) $customer['id']) {
                flash('error', 'Lisensi Tidak Valid', 'Lisensi harus milik pelanggan yang sama.');
                redirect('/subscriptions');
            }
        } else {
            $licenseId = 0;
            // Paket internal tidak menagih langganan dan biasanya menumpang
            // lisensi yang sudah ada. Bila pelanggan hanya punya satu lisensi,
            // tautkan otomatis agar perubahan paket ikut memperbarui lisensi.
            if ($isInternal) {
                $owned = Database::fetchAll(
                    'SELECT id FROM licenses WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC',
                    [(int) $customer['id']]
                );
                if (count($owned) === 1) {
                    $licenseId = (int) $owned[0]['id'];
                }
            }
        }
        if ($billingModel === 'perpetual' && $licenseId <= 0) {
            flash('error', 'Lisensi Wajib Dipilih', 'Paket jual putus membutuhkan lisensi. Terbitkan lisensi perpetual untuk pelanggan ini terlebih dahulu.');
            redirect('/subscriptions');
        }

        $startsAt = $data['starts_at'];
        $endsAt = $billingModel === 'perpetual'
            ? LicenseService::PERPETUAL_END
            : ($data['ends_at'] ?: date('Y-m-d', strtotime($startsAt . ' +' . ((int) $package['duration_days'] - 1) . ' days')));
        if ($endsAt < $startsAt) {
            flash('error', 'Periode Tidak Valid', 'Tanggal berakhir tidak boleh sebelum tanggal mulai.');
            redirect('/subscriptions');
        }
        if ($billingModel === 'perpetual') {
            $price = (float) (($package['promo_price'] > 0 && $package['promo_price'] < $package['regular_price']) ? $package['promo_price'] : $package['regular_price']);
        } else {
            $price = (float) (($package['promo_price'] > 0 && $package['promo_price'] < $package['regular_price']) ? $package['promo_price'] : $package['regular_price']);
        }

        try {
            $result = Database::transaction(function () use ($data, $customer, $package, $licenseId, $startsAt, $endsAt, $price, $isInternal, $billingModel): array {
                $subscriptionId = Database::insert('subscriptions', [
                    'subscription_number' => SequenceService::next('SUB', 'subscriptions', 'subscription_number'),
                    'customer_id' => (int) $customer['id'],
                    'package_id' => (int) $package['id'],
                    'billing_model' => $billingModel,
                    'license_id' => $licenseId ?: null,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'price' => $isInternal ? 0 : $price,
                    'discount_amount' => 0,
                    'total_amount' => $isInternal ? 0 : $price,
                    'status' => $isInternal ? 'active' : 'draft',
                    'auto_renew' => !empty($data['auto_renew']) ? 1 : 0,
                    'notes' => $data['notes'] ?: null,
                    'created_by' => Auth::id(),
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $invoiceId = 0;
                if ($isInternal) {
                    if ($licenseId > 0) {
                        Database::update('licenses', [
                            'status' => 'active',
                            'license_type' => 'internal',
                            'update_entitlement' => 'included',
                            'ends_at' => LicenseService::PERPETUAL_END,
                            'update_entitlement_updated_at' => date('Y-m-d H:i:s'),
                            'updated_at' => date('Y-m-d H:i:s'),
                        ], 'id = ?', [$licenseId]);
                    }
                    Database::insert('subscription_histories', [
                        'subscription_id' => $subscriptionId,
                        'license_id' => $licenseId ?: null,
                        'action' => 'created',
                        'from_package_id' => null,
                        'to_package_id' => (int) $package['id'],
                        'old_ends_at' => null,
                        'new_ends_at' => $endsAt,
                        'amount' => 0,
                        'notes' => 'Paket Internal aktif tanpa tagihan langganan.',
                        'admin_id' => Auth::id(),
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    return ['subscription_id' => $subscriptionId, 'invoice_id' => 0, 'internal' => true];
                }
                $isPerpetualSale = $billingModel === 'perpetual';
                $invoiceId = InvoiceService::createSubscriptionInvoice(
                    $subscriptionId,
                    $isPerpetualSale ? 'perpetual' : 'new',
                    $startsAt,
                    $endsAt,
                    $price,
                    null,
                    $isPerpetualSale
                        ? 'Tagihan lisensi jual putus (lifetime). Lisensi aktif selamanya setelah pembayaran diverifikasi.'
                        : 'Tagihan langganan awal. Hak aktif setelah pembayaran diverifikasi.'
                );
                $invoice = Database::fetch('SELECT total_amount FROM invoices WHERE id = ?', [$invoiceId]);
                Database::update('subscriptions', ['total_amount' => (float) $invoice['total_amount'], 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$subscriptionId]);
                Database::insert('subscription_histories', [
                    'subscription_id' => $subscriptionId,
                    'license_id' => $licenseId ?: null,
                    'action' => 'created',
                    'from_package_id' => null,
                    'to_package_id' => (int) $package['id'],
                    'old_ends_at' => null,
                    'new_ends_at' => $endsAt,
                    'amount' => $price,
                    'notes' => $isPerpetualSale ? 'Lisensi jual putus dibuat; menunggu pembayaran.' : 'Langganan dibuat; menunggu pembayaran.',
                    'admin_id' => Auth::id(),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                return ['subscription_id' => $subscriptionId, 'invoice_id' => $invoiceId, 'internal' => false];
            });
        } catch (\Throwable $e) {
            flash('error', 'Langganan Gagal Dibuat', $e->getMessage());
            redirect('/subscriptions');
        }
        $this->audit('subscription.created', 'subscription', (string) $result['subscription_id'], 'Langganan baru untuk ' . $customer['name']);
        if (!empty($result['internal'])) {
            flash('success', 'Langganan Internal Aktif', 'Paket Internal mendapat seluruh fitur yang disetujui Owner tanpa tagihan langganan.');
            redirect('/subscriptions');
        }
        flash(
            'success',
            $billingModel === 'perpetual' ? 'Penjualan Jual Putus Dibuat' : 'Langganan Dibuat',
            $billingModel === 'perpetual'
                ? 'Invoice jual putus dibuat. Lisensi perpetual aktif setelah pembayaran diverifikasi.'
                : 'Invoice awal dibuat. Langganan aktif setelah pembayaran diverifikasi.'
        );
        redirect('/finance/invoices/' . $result['invoice_id']);
    }

    public function renew(string $id): void
    {
        $this->authorize('subscriptions.manage');
        $subscription = Database::fetch('SELECT s.*, p.name AS package_name, p.duration_days, p.regular_price, p.promo_price, p.is_internal, c.name AS customer_name FROM subscriptions s JOIN packages p ON p.id = s.package_id JOIN customers c ON c.id = s.customer_id WHERE s.id = ? AND s.deleted_at IS NULL', [(int) $id]);
        if (!$subscription) $this->abort(404, 'Langganan tidak ditemukan.');
        if ($subscription['status'] === 'stopped') {
            flash('error', 'Langganan Dihentikan', 'Langganan yang dihentikan tidak dapat diperpanjang.');
            redirect('/subscriptions');
        }
        if (($subscription['billing_model'] ?? '') === 'perpetual') {
            flash('error', 'Lisensi Lifetime', 'Lisensi jual putus (lifetime) tidak perlu diperpanjang.');
            redirect('/subscriptions');
        }
        $isInternal = (int) ($subscription['is_internal'] ?? 0) === 1;
        $price = (float) (($subscription['promo_price'] > 0 && $subscription['promo_price'] < $subscription['regular_price']) ? $subscription['promo_price'] : $subscription['regular_price']);
        if (!$isInternal && $price <= 0) {
            flash('error', 'Harga Belum Diatur', 'Atur harga paket sebelum membuat invoice perpanjangan.');
            redirect('/subscriptions');
        }
        $start = date('Y-m-d', max(strtotime(date('Y-m-d')), strtotime((string) $subscription['ends_at'] . ' +1 day')));
        $end = date('Y-m-d', strtotime($start . ' +' . ((int) $subscription['duration_days'] - 1) . ' days'));
        if ($isInternal) {
            Database::transaction(function () use ($subscription, $end): void {
                $now = date('Y-m-d H:i:s');
                Database::update('subscriptions', ['status' => 'active', 'ends_at' => $end, 'price' => 0, 'total_amount' => 0, 'updated_at' => $now], 'id = ?', [(int) $subscription['id']]);
                if ($subscription['license_id']) {
                    Database::update('licenses', [
                        'status' => 'active',
                        'license_type' => 'internal',
                        'update_entitlement' => 'included',
                        'update_entitlement_updated_at' => $now,
                        'ends_at' => LicenseService::PERPETUAL_END,
                        'updated_at' => $now,
                    ], 'id = ?', [(int) $subscription['license_id']]);
                }
                Database::insert('subscription_histories', [
                    'subscription_id' => (int) $subscription['id'],
                    'license_id' => $subscription['license_id'] ? (int) $subscription['license_id'] : null,
                    'action' => 'renewed',
                    'from_package_id' => (int) $subscription['package_id'],
                    'to_package_id' => (int) $subscription['package_id'],
                    'old_ends_at' => $subscription['ends_at'],
                    'new_ends_at' => $end,
                    'amount' => 0,
                    'notes' => 'Paket Internal diperpanjang tanpa tagihan langganan.',
                    'admin_id' => Auth::id(),
                    'created_at' => $now,
                ]);
            });
            $this->audit('subscription.renewed_internal', 'subscription', $id, 'Paket Internal diperpanjang untuk ' . $subscription['customer_name']);
            flash('success', 'Langganan Internal Diperpanjang', 'Paket Internal diperpanjang tanpa tagihan langganan.');
            redirect('/subscriptions');
        }
        try {
            $invoiceId = InvoiceService::createSubscriptionInvoice((int) $subscription['id'], 'renewal', $start, $end, $price, null, 'Invoice perpanjangan. Hak diperpanjang setelah pembayaran diverifikasi.');
        } catch (\Throwable $e) {
            flash('error', 'Perpanjangan Gagal', $e->getMessage());
            redirect('/subscriptions');
        }
        Database::insert('subscription_histories', [
            'subscription_id' => (int) $subscription['id'],
            'license_id' => $subscription['license_id'] ? (int) $subscription['license_id'] : null,
            'action' => 'renewal_invoiced',
            'from_package_id' => (int) $subscription['package_id'],
            'to_package_id' => (int) $subscription['package_id'],
            'old_ends_at' => $subscription['ends_at'],
            'new_ends_at' => $end,
            'amount' => $price,
            'notes' => 'Invoice perpanjangan diterbitkan.',
            'admin_id' => Auth::id(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $this->audit('subscription.renewal_invoiced', 'subscription', $id, 'Invoice perpanjangan untuk ' . $subscription['customer_name']);
        flash('success', 'Invoice Perpanjangan Dibuat', 'Hak langganan diperpanjang hanya setelah pembayaran diverifikasi.');
        redirect('/finance/invoices/' . $invoiceId);
    }

    public function changePackage(string $id): void
    {
        $this->authorize('subscriptions.manage');
        $subscription = Database::fetch('SELECT * FROM subscriptions WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$subscription) $this->abort(404, 'Langganan tidak ditemukan.');
        $data = $this->validateOrBack([
            'package_id' => 'required|integer|exists:packages,id',
            'license_id' => 'nullable|integer',
            'notes' => 'nullable|max:255',
        ], '/subscriptions');
        $package = Database::fetch('SELECT * FROM packages WHERE id = ? AND deleted_at IS NULL', [(int) $data['package_id']]);
        if (!$package || $package['status'] !== 'active') {
            flash('error', 'Paket Tidak Valid', 'Paket tujuan harus aktif.');
            redirect('/subscriptions');
        }
        if ((int) $package['id'] === (int) $subscription['package_id']) {
            flash('warning', 'Tidak Ada Perubahan', 'Langganan sudah menggunakan paket tersebut.');
            redirect('/subscriptions');
        }

        // Langganan lama bisa belum tertaut ke lisensi. Tanpa langkah ini paket
        // pada lisensi (dan hak update-nya) akan tertinggal di paket sebelumnya.
        $license = null;
        $requestedLicenseId = (int) ($data['license_id'] ?? 0);
        if ($requestedLicenseId > 0) {
            $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [$requestedLicenseId]);
            if (!$license || (int) $license['customer_id'] !== (int) $subscription['customer_id']) {
                flash('error', 'Lisensi Tidak Valid', 'Lisensi harus milik pelanggan yang sama.');
                redirect('/subscriptions');
            }
        } elseif ((int) ($subscription['license_id'] ?? 0) > 0) {
            $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [(int) $subscription['license_id']]);
        }
        if (!$license) {
            $owned = Database::fetchAll(
                'SELECT * FROM licenses WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC',
                [(int) $subscription['customer_id']]
            );
            if (count($owned) === 1) {
                $license = $owned[0];
            }
        }

        $isInternal = (int) ($package['is_internal'] ?? 0) === 1;
        $isTrial = (int) ($package['is_trial'] ?? 0) === 1;
        $isPerpetualPackage = ($package['sale_model'] ?? 'subscription') === 'perpetual';
        $licenseType = $isInternal ? 'internal' : ($isTrial ? 'trial' : ($isPerpetualPackage ? 'perpetual' : 'subscription'));
        $openEnded = in_array($licenseType, ['internal', 'perpetual'], true);
        $licenseEndsAt = $openEnded ? LicenseService::PERPETUAL_END : (string) $subscription['ends_at'];
        if (!$openEnded && $licenseEndsAt >= '9000-01-01') {
            // Langganan lama bisa berupa perpetual. Saat pindah ke paket
            // berlangganan, tetapkan tanggal berakhir dari durasi paket.
            $licenseEndsAt = date('Y-m-d', strtotime(date('Y-m-d') . ' +' . max(1, (int) $package['duration_days']) . ' days'));
        }
        $price = $isInternal
            ? 0.0
            : ($isPerpetualPackage
                ? ((float) $package['promo_price'] > 0 && (float) $package['promo_price'] < (float) $package['regular_price']
                    ? (float) $package['promo_price']
                    : (float) $package['regular_price'])
                : ((float) $package['promo_price'] > 0 && (float) $package['promo_price'] < (float) $package['regular_price']
                    ? (float) $package['promo_price']
                    : (float) $package['regular_price']));
        $billingModel = $isPerpetualPackage ? 'perpetual' : 'subscription';
        $licenseId = $license ? (int) $license['id'] : null;
        $adminId = Auth::id();

        Database::transaction(function () use ($subscription, $package, $price, $data, $license, $licenseId, $licenseType, $licenseEndsAt, $isInternal, $isPerpetualPackage, $billingModel, $adminId): void {
            $now = date('Y-m-d H:i:s');
            Database::update('subscriptions', [
                'package_id' => (int) $package['id'],
                'license_id' => $licenseId,
                'billing_model' => $billingModel,
                'price' => $price,
                'total_amount' => $price,
                'ends_at' => $licenseEndsAt,
                'updated_at' => $now,
            ], 'id = ?', [(int) $subscription['id']]);
            if ($license) {
                Database::update('licenses', [
                    'package_id' => (int) $package['id'],
                    'type' => $package['distribution'],
                    'license_type' => $licenseType,
                    'ends_at' => $licenseEndsAt,
                    'updated_at' => $now,
                ], 'id = ?', [(int) $license['id']]);
                $current = LicenseService::updateEntitlement($license);
                $default = $isInternal
                    ? 'included'
                    : ($isPerpetualPackage
                        ? (in_array((string) ($package['perpetual_update_entitlement'] ?? ''), LicenseService::UPDATE_ENTITLEMENTS, true)
                            ? (string) $package['perpetual_update_entitlement']
                            : 'included')
                        : 'included');
                $entitlement = $current === 'paid_upgrade' ? 'paid_upgrade' : $default;
                if ($entitlement !== $current) {
                    LicenseService::setUpdateEntitlement((int) $license['id'], $entitlement, 'package_change', 'Sinkron dengan paket ' . $package['name'], $adminId);
                }
            }
            Database::insert('subscription_histories', [
                'subscription_id' => (int) $subscription['id'],
                'license_id' => $licenseId,
                'action' => 'package_changed',
                'from_package_id' => (int) $subscription['package_id'],
                'to_package_id' => (int) $package['id'],
                'old_ends_at' => $subscription['ends_at'],
                'new_ends_at' => $licenseEndsAt,
                'amount' => $price,
                'notes' => $data['notes'] ?: 'Perubahan paket oleh administrator.',
                'admin_id' => $adminId,
                'created_at' => $now,
            ]);
        });

        if ($license) {
            // Token perpetual memuat paket/tipe. Terbitkan ulang setelah paket
            // berubah agar SIMAD memverifikasi entitlement yang benar.
            if (in_array($licenseType, ['perpetual', 'internal'], true)) {
                try {
                    LicenseService::issuePerpetualToken((int) $license['id'], $adminId);
                } catch (\Throwable $e) {
                    error_log('Perpetual token refresh after package change failed: ' . $e->getMessage());
                }
            }
            // Minta SIMAD menarik konfigurasi fitur bertanda tangan terbaru.
            Database::update('installations', [
                'feature_sync_requested_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $license['installation_id']]);
        }

        $this->audit('subscription.package_changed', 'subscription', $id, 'Paket langganan diubah ke ' . $package['name'], ['license_id' => $licenseId]);
        if (!$license) {
            flash('warning', 'Paket Diubah, Lisensi Belum Tertaut', 'Langganan sudah memakai paket baru, tetapi belum ada lisensi yang ikut diperbarui. Tautkan lisensi pelanggan pada langganan agar hak update ikut berubah.');
            redirect('/subscriptions');
        }
        flash('success', 'Paket Diubah', 'Paket langganan, lisensi, dan hak update terkait sudah disinkronkan.');
        redirect('/subscriptions');
    }

    public function stop(string $id): void
    {
        $this->authorize('subscriptions.manage');
        $subscription = Database::fetch('SELECT * FROM subscriptions WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$subscription) $this->abort(404, 'Langganan tidak ditemukan.');
        if ($subscription['status'] === 'stopped') {
            flash('warning', 'Sudah Dihentikan', 'Langganan sudah berstatus dihentikan.');
            redirect('/subscriptions');
        }
        $reason = trim((string) $this->request->input('reason', ''));
        Database::transaction(function () use ($subscription, $reason): void {
            $now = date('Y-m-d H:i:s');
            Database::update('subscriptions', ['status' => 'stopped', 'auto_renew' => 0, 'updated_at' => $now], 'id = ?', [(int) $subscription['id']]);
            Database::insert('subscription_histories', [
                'subscription_id' => (int) $subscription['id'],
                'license_id' => $subscription['license_id'] ? (int) $subscription['license_id'] : null,
                'action' => 'stopped',
                'from_package_id' => (int) $subscription['package_id'],
                'to_package_id' => (int) $subscription['package_id'],
                'old_ends_at' => $subscription['ends_at'],
                'new_ends_at' => $subscription['ends_at'],
                'notes' => $reason !== '' ? mb_substr($reason, 0, 255) : 'Langganan dihentikan oleh administrator.',
                'admin_id' => Auth::id(),
                'created_at' => $now,
            ]);
        });
        $this->audit('subscription.stopped', 'subscription', $id, 'Langganan dihentikan' . ($reason !== '' ? ': ' . $reason : ''));
        flash('success', 'Langganan Dihentikan', 'Data tidak dihapus. Lisensi tetap mengikuti tanggal berakhirnya sampai ditindaklanjuti.');
        redirect('/subscriptions');
    }
}
