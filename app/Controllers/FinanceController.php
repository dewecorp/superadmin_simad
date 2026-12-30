<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\UploadService;
use App\Services\DashboardService;
use App\Services\InvoiceService;

final class FinanceController extends Controller
{
    public function invoices(): void
    {
        $this->authorize('finance.view');
        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $type = (string) $this->request->query('type', '');
        $customerId = (int) $this->request->query('customer_id', 0);
        $page = max(1, (int) $this->request->query('page', 1));

        $where = ['i.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(i.invoice_number LIKE ? OR c.name LIKE ? OR c.customer_number LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if (in_array($status, ['unpaid', 'waiting_verification', 'paid', 'cancelled'], true)) {
            $where[] = 'i.status = ?';
            $params[] = $status;
        }
        if (in_array($type, ['new', 'renewal', 'perpetual', 'custom', 'update_upgrade'], true)) {
            $where[] = 'i.invoice_type = ?';
            $params[] = $type;
        }
        if ($customerId > 0) {
            $where[] = 'i.customer_id = ?';
            $params[] = $customerId;
        }
        $whereSql = implode(' AND ', $where);
        $join = 'FROM invoices i JOIN customers c ON c.id = i.customer_id';
        $total = (int) Database::value("SELECT COUNT(*) {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 20);
        $invoices = Database::fetchAll(
            "SELECT i.*, c.name AS customer_name, c.customer_number,
                    (SELECT COUNT(*) FROM payments p WHERE p.invoice_id = i.id AND p.status = 'verified') AS verified_payments,
                    (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.invoice_id = i.id AND p.status = 'verified') AS paid_amount
             {$join} WHERE {$whereSql} ORDER BY i.created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $invoiceItems = [];
        if ($invoices) {
            $ids = array_map(static fn ($invoice) => (int) $invoice['id'], $invoices);
            foreach (Database::fetchAll('SELECT * FROM invoice_items WHERE invoice_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY sort_order, id', $ids) as $item) {
                $invoiceItems[(int) $item['invoice_id']][] = $item;
            }
        }
        $customers = Database::fetchAll('SELECT id, name, customer_number, type FROM customers WHERE deleted_at IS NULL ORDER BY name');
        $counts = [
            'unpaid' => (int) Database::value("SELECT COUNT(*) FROM invoices WHERE deleted_at IS NULL AND status = 'unpaid'"),
            'waiting' => (int) Database::value("SELECT COUNT(*) FROM invoices WHERE deleted_at IS NULL AND status = 'waiting_verification'"),
            'paid' => (int) Database::value("SELECT COUNT(*) FROM invoices WHERE deleted_at IS NULL AND status = 'paid'"),
            'receivables' => (float) Database::value("SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE deleted_at IS NULL AND status IN ('unpaid','waiting_verification')"),
        ];

        $this->view('finance/invoices', [
            'title' => 'Tagihan',
            'invoices' => $invoices,
            'invoiceItems' => $invoiceItems,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'type' => $type,
            'customerFilter' => $customerId,
            'customers' => $customers,
            'counts' => $counts,
            'breadcrumbs' => [['label' => 'Keuangan'], ['label' => 'Tagihan']],
        ]);
    }

    public function storeInvoice(): void
    {
        $this->authorize('finance.manage');
        $customerId = (int) $this->request->input('customer_id', 0);
        $customer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]);
        if (!$customer) {
            flash('error', 'Pelanggan Tidak Valid', 'Pilih pelanggan yang benar.');
            redirect('/finance/invoices');
        }
        $descriptions = (array) $this->request->input('descriptions', []);
        $quantities = (array) $this->request->input('quantities', []);
        $unitPrices = (array) $this->request->input('unit_prices', []);
        $items = [];
        foreach ($descriptions as $index => $description) {
            $description = trim((string) $description);
            if ($description === '') continue;
            $items[] = [
                'description' => $description,
                'quantity' => max(1, (int) ($quantities[$index] ?? 1)),
                'unit_price' => max(0, (float) ($unitPrices[$index] ?? 0)),
            ];
        }
        if (!$items) {
            flash('error', 'Item Kosong', 'Tambahkan minimal satu item dengan deskripsi dan harga.');
            redirect('/finance/invoices');
        }
        try {
            $invoiceId = InvoiceService::createCustom([
                'customer_id' => $customerId,
                'issue_date' => (string) $this->request->input('issue_date', date('Y-m-d')),
                'due_date' => (string) $this->request->input('due_date', ''),
                'discount_amount' => (float) $this->request->input('discount_amount', 0),
                'notes' => (string) $this->request->input('notes', ''),
                'items' => $items,
            ]);
        } catch (\Throwable $e) {
            flash('error', 'Invoice Gagal Dibuat', $e->getMessage());
            redirect('/finance/invoices');
        }
        $this->audit('invoice.created', 'invoice', (string) $invoiceId, 'Invoice manual untuk ' . $customer['name']);
        flash('success', 'Invoice Dibuat', 'Invoice baru berhasil diterbitkan.');
        redirect('/finance/invoices/' . $invoiceId);
    }

    public function showInvoice(string $id): void
    {
        $this->authorize('finance.view');
        $invoice = Database::fetch(
            'SELECT i.*, c.name AS customer_name, c.customer_number, c.type AS customer_type, c.phone, c.email, c.address, c.district, c.regency, c.province,
                    s.subscription_number
             FROM invoices i JOIN customers c ON c.id = i.customer_id
             LEFT JOIN subscriptions s ON s.id = i.subscription_id
             WHERE i.id = ? AND i.deleted_at IS NULL',
            [(int) $id]
        );
        if (!$invoice) $this->abort(404, 'Invoice tidak ditemukan.');
        $items = Database::fetchAll('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order, id', [(int) $id]);
        $payments = Database::fetchAll(
            'SELECT p.*, a.name AS verifier_name FROM payments p LEFT JOIN admins a ON a.id = p.verified_by WHERE p.invoice_id = ? ORDER BY p.id DESC',
            [(int) $id]
        );
        $proofs = [];
        foreach (Database::fetchAll('SELECT pp.* FROM payment_proofs pp JOIN payments p ON p.id = pp.payment_id WHERE p.invoice_id = ? ORDER BY pp.id DESC', [(int) $id]) as $proof) {
            $proofs[(int) $proof['payment_id']][] = $proof;
        }
        $promo = $invoice['promotion_id'] ? Database::fetch('SELECT code, name FROM promotions WHERE id = ?', [(int) $invoice['promotion_id']]) : null;

        $this->view('finance/show', [
            'title' => 'Invoice ' . $invoice['invoice_number'],
            'invoice' => $invoice,
            'items' => $items,
            'payments' => $payments,
            'proofs' => $proofs,
            'promo' => $promo,
            'breadcrumbs' => [['label' => 'Tagihan', 'url' => url('/finance/invoices')], ['label' => $invoice['invoice_number']]],
        ]);
    }

    public function printInvoice(string $id): void
    {
        $this->authorize('finance.view');
        $invoice = Database::fetch('SELECT i.*, c.name AS customer_name, c.customer_number, c.phone, c.email, c.address, c.district, c.regency FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.id = ? AND i.deleted_at IS NULL', [(int) $id]);
        if (!$invoice) $this->abort(404, 'Invoice tidak ditemukan.');
        $items = Database::fetchAll('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order, id', [(int) $id]);
        $payments = Database::fetchAll("SELECT * FROM payments WHERE invoice_id = ? AND status = 'verified' ORDER BY id", [(int) $id]);
        $this->view('finance/print', [
            'invoice' => $invoice,
            'items' => $items,
            'payments' => $payments,
        ], null);
    }

    public function updateInvoice(string $id): void
    {
        $this->authorize('finance.manage');
        $data = $this->invoiceFormData();
        try {
            InvoiceService::updateInvoice((int) $id, $data);
        } catch (\Throwable $e) {
            flash('error', 'Invoice Gagal Diperbarui', $e->getMessage());
            redirect('/finance/invoices');
        }
        $this->audit('invoice.updated', 'invoice', $id, 'Invoice diperbarui');
        flash('success', 'Invoice Diperbarui', 'Perubahan invoice disimpan.');
        redirect('/finance/invoices/' . $id);
    }

    public function destroyInvoice(string $id): void
    {
        $this->authorize('finance.manage');
        try {
            InvoiceService::deleteInvoice((int) $id);
        } catch (\Throwable $e) {
            flash('error', 'Gagal Menghapus', $e->getMessage());
            redirect('/finance/invoices');
        }
        $this->audit('invoice.deleted', 'invoice', $id, 'Invoice dihapus');
        flash('success', 'Invoice Dihapus', 'Invoice berhasil dihapus.');
        redirect('/finance/invoices');
    }

    private function invoiceFormData(): array
    {
        $descriptions = (array) $this->request->input('descriptions', []);
        $quantities = (array) $this->request->input('quantities', []);
        $unitPrices = (array) $this->request->input('unit_prices', []);
        $items = [];
        foreach ($descriptions as $index => $description) {
            $description = trim((string) $description);
            if ($description === '') continue;
            $items[] = [
                'description' => $description,
                'quantity' => max(1, (int) ($quantities[$index] ?? 1)),
                'unit_price' => max(0, (float) ($unitPrices[$index] ?? 0)),
            ];
        }
        return [
            'issue_date' => (string) $this->request->input('issue_date', ''),
            'due_date' => (string) $this->request->input('due_date', ''),
            'discount_amount' => (float) $this->request->input('discount_amount', 0),
            'notes' => (string) $this->request->input('notes', ''),
            'items' => $items,
        ];
    }

    public function storePayment(string $id): void
    {
        $this->authorize('finance.manage');
        $data = $this->validateOrBack([
            'amount' => 'required|numeric',
            'paid_at' => 'required|date',
            'method' => 'nullable|max:30',
            'reference' => 'nullable|max:150',
            'notes' => 'nullable',
        ], '/finance/invoices/' . $id);
        try {
            $paymentId = InvoiceService::storePayment((int) $id, $data, $this->request->file('proof'));
        } catch (\Throwable $e) {
            flash('error', 'Pembayaran Gagal Dicatat', $e->getMessage());
            redirect('/finance/invoices/' . $id);
        }
        $this->audit('payment.recorded', 'payment', (string) $paymentId, 'Pembayaran dicatat, menunggu verifikasi', ['invoice_id' => (int) $id, 'amount' => (float) $data['amount']]);
        flash('success', 'Pembayaran Dicatat', 'Status menunggu verifikasi. Hak layanan belum berubah sebelum diverifikasi.');
        redirect('/finance/invoices/' . $id);
    }

    public function cancelInvoice(string $id): void
    {
        $this->authorize('finance.manage');
        try {
            InvoiceService::cancelInvoice((int) $id);
        } catch (\Throwable $e) {
            flash('error', 'Gagal Membatalkan', $e->getMessage());
            redirect('/finance/invoices/' . $id);
        }
        $this->audit('invoice.cancelled', 'invoice', $id, 'Invoice dibatalkan');
        flash('success', 'Invoice Dibatalkan', 'Invoice tidak dapat menerima pembayaran baru.');
        redirect('/finance/invoices/' . $id);
    }

    public function payments(): void
    {
        $this->authorize('finance.view');
        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $page = max(1, (int) $this->request->query('page', 1));
        $where = ['1 = 1'];
        $params = [];
        if ($q !== '') {
            $where[] = '(p.payment_number LIKE ? OR i.invoice_number LIKE ? OR c.name LIKE ? OR p.reference LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if (in_array($status, ['waiting_verification', 'verified', 'rejected'], true)) {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);
        $join = 'FROM payments p JOIN invoices i ON i.id = p.invoice_id JOIN customers c ON c.id = p.customer_id';
        $total = (int) Database::value("SELECT COUNT(*) {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 20);
        $payments = Database::fetchAll(
            "SELECT p.*, i.invoice_number, i.total_amount, c.name AS customer_name, c.customer_number, a.name AS verifier_name,
                    (SELECT COUNT(*) FROM payment_proofs pp WHERE pp.payment_id = p.id) AS proof_count
             {$join} LEFT JOIN admins a ON a.id = p.verified_by
             WHERE {$whereSql} ORDER BY p.created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $counts = [
            'waiting' => (int) Database::value("SELECT COUNT(*) FROM payments WHERE status = 'waiting_verification'"),
            'verified' => (float) Database::value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'verified'"),
            'rejected' => (int) Database::value("SELECT COUNT(*) FROM payments WHERE status = 'rejected'"),
        ];
        $proofs = [];
        foreach (Database::fetchAll("SELECT pp.* FROM payment_proofs pp JOIN payments p ON p.id = pp.payment_id WHERE p.status = 'waiting_verification' ORDER BY pp.id DESC") as $proof) {
            $proofs[(int) $proof['payment_id']][] = $proof;
        }

        $this->view('finance/payments', [
            'title' => 'Pembayaran',
            'payments' => $payments,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'counts' => $counts,
            'proofs' => $proofs,
            'breadcrumbs' => [['label' => 'Keuangan'], ['label' => 'Pembayaran']],
        ]);
    }

    public function verifyPayment(string $id): void
    {
        $this->authorize('finance.verify');
        try {
            InvoiceService::verifyPayment((int) $id);
        } catch (\Throwable $e) {
            flash('error', 'Verifikasi Gagal', $e->getMessage());
            redirect('/finance/payments');
        }
        $this->audit('payment.verified', 'payment', $id, 'Pembayaran diverifikasi');
        flash('success', 'Pembayaran Diverifikasi', 'Hak langganan/lisensi diterapkan sesuai invoice.');
        back('/finance/payments');
    }

    public function rejectPayment(string $id): void
    {
        $this->authorize('finance.verify');
        $reason = trim((string) $this->request->input('reason', ''));
        if ($reason === '') {
            flash('error', 'Alasan Wajib', 'Isi alasan penolakan pembayaran.');
            back('/finance/payments');
        }
        try {
            InvoiceService::rejectPayment((int) $id, $reason);
        } catch (\Throwable $e) {
            flash('error', 'Penolakan Gagal', $e->getMessage());
            redirect('/finance/payments');
        }
        $this->audit('payment.rejected', 'payment', $id, 'Pembayaran ditolak: ' . $reason);
        flash('success', 'Pembayaran Ditolak', 'Alasan tercatat pada pembayaran.');
        back('/finance/payments');
    }

    public function updatePayment(string $id): void
    {
        $this->authorize('finance.manage');
        $data = $this->validateOrBack([
            'amount' => 'required|numeric',
            'paid_at' => 'required|date',
            'method' => 'nullable|max:30',
            'reference' => 'nullable|max:150',
            'notes' => 'nullable',
        ], '/finance/payments');
        try {
            InvoiceService::updatePayment((int) $id, $data);
        } catch (\Throwable $e) {
            flash('error', 'Pembayaran Gagal Diperbarui', $e->getMessage());
            redirect('/finance/payments');
        }
        $this->audit('payment.updated', 'payment', $id, 'Pembayaran diperbarui');
        flash('success', 'Pembayaran Diperbarui', 'Perubahan pembayaran disimpan.');
        redirect('/finance/payments');
    }

    public function destroyPayment(string $id): void
    {
        $this->authorize('finance.manage');
        try {
            InvoiceService::deletePayment((int) $id);
        } catch (\Throwable $e) {
            flash('error', 'Gagal Menghapus', $e->getMessage());
            redirect('/finance/payments');
        }
        $this->audit('payment.deleted', 'payment', $id, 'Pembayaran dihapus');
        flash('success', 'Pembayaran Dihapus', 'Pembayaran berhasil dihapus.');
        redirect('/finance/payments');
    }

    public function serveProof(string $id): void
    {
        $this->authorize('finance.view');
        $proof = Database::fetch('SELECT * FROM payment_proofs WHERE id = ?', [(int) $id]);
        if (!$proof) $this->abort(404, 'Bukti pembayaran tidak ditemukan.');
        UploadService::serve((string) $proof['file_path'], (string) $proof['original_name'], (string) $proof['mime_type']);
    }

    public function revenue(): void
    {
        $this->authorize('finance.view');
        $service = new DashboardService();
        $preset = (string) $this->request->query('preset', 'this_month');
        [$start, $end, $label] = $service->period($preset, (string) $this->request->query('from', ''), (string) $this->request->query('to', ''));
        $revenue = (float) Database::value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'verified' AND paid_at BETWEEN ? AND ?", [$start . ' 00:00:00', $end . ' 23:59:59']);
        $count = (int) Database::value("SELECT COUNT(*) FROM payments WHERE status = 'verified' AND paid_at BETWEEN ? AND ?", [$start . ' 00:00:00', $end . ' 23:59:59']);
        $monthly = Database::fetchAll(
            "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS ym, COALESCE(SUM(amount),0) AS total, COUNT(*) AS count
             FROM payments WHERE status = 'verified' AND paid_at BETWEEN ? AND ? GROUP BY ym ORDER BY ym",
            [$start . ' 00:00:00', $end . ' 23:59:59']
        );
        $byPackage = Database::fetchAll(
            "SELECT pk.name AS label, COALESCE(SUM(p.amount),0) AS total FROM payments p
             JOIN invoices i ON i.id = p.invoice_id LEFT JOIN subscriptions s ON s.id = i.subscription_id LEFT JOIN packages pk ON pk.id = s.package_id
             WHERE p.status = 'verified' AND p.paid_at BETWEEN ? AND ? GROUP BY pk.name ORDER BY total DESC",
            [$start . ' 00:00:00', $end . ' 23:59:59']
        );
        $topCustomers = Database::fetchAll(
            "SELECT c.id, c.name, COALESCE(SUM(p.amount),0) AS total, COUNT(p.id) AS payments
             FROM payments p JOIN customers c ON c.id = p.customer_id
             WHERE p.status = 'verified' AND p.paid_at BETWEEN ? AND ? GROUP BY c.id, c.name ORDER BY total DESC LIMIT 10",
            [$start . ' 00:00:00', $end . ' 23:59:59']
        );
        $recent = Database::fetchAll(
            "SELECT p.*, i.invoice_number, c.name AS customer_name FROM payments p JOIN invoices i ON i.id = p.invoice_id JOIN customers c ON c.id = p.customer_id
             WHERE p.status = 'verified' ORDER BY p.paid_at DESC LIMIT 10"
        );

        $this->view('finance/revenue', [
            'title' => 'Pendapatan',
            'revenue' => $revenue,
            'count' => $count,
            'monthly' => $monthly,
            'byPackage' => $byPackage,
            'topCustomers' => $topCustomers,
            'recent' => $recent,
            'start' => $start,
            'end' => $end,
            'label' => $label,
            'preset' => $preset,
            'breadcrumbs' => [['label' => 'Keuangan'], ['label' => 'Pendapatan']],
        ]);
    }

    public function arrears(): void
    {
        $this->authorize('finance.view');
        $today = date('Y-m-d');
        $rows = Database::fetchAll(
            "SELECT i.*, c.name AS customer_name, c.customer_number, c.phone, c.email,
                    DATEDIFF(CURDATE(), i.due_date) AS days_overdue
             FROM invoices i JOIN customers c ON c.id = i.customer_id
             WHERE i.deleted_at IS NULL AND i.status IN ('unpaid','waiting_verification') AND i.due_date < CURDATE()
             ORDER BY i.due_date ASC"
        );
        $total = (float) array_sum(array_map(static fn ($row) => (float) $row['total_amount'], $rows));
        $buckets = ['1-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '>90' => 0.0];
        foreach ($rows as $row) {
            $days = (int) $row['days_overdue'];
            $key = $days <= 30 ? '1-30' : ($days <= 60 ? '31-60' : ($days <= 90 ? '61-90' : '>90'));
            $buckets[$key] += (float) $row['total_amount'];
        }
        $this->view('finance/arrears', [
            'title' => 'Tunggakan',
            'rows' => $rows,
            'total' => $total,
            'buckets' => $buckets,
            'breadcrumbs' => [['label' => 'Keuangan'], ['label' => 'Tunggakan']],
        ]);
    }
}
