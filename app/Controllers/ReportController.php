<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;
use App\Services\DashboardService;

final class ReportController extends Controller
{
    public function index(): void
    {
        $this->authorize('reports.view');
        $service = new DashboardService();
        $preset = (string) $this->request->query('preset', 'this_month');
        [$start, $end, $label] = $service->period($preset, (string) $this->request->query('from', ''), (string) $this->request->query('to', ''));
        $data = $this->reportData($start, $end);
        $this->view('reports/index', array_merge($data, [
            'title' => 'Laporan',
            'preset' => $preset,
            'start' => $start,
            'end' => $end,
            'label' => $label,
            'breadcrumbs' => [['label' => 'Laporan']],
        ]));
    }

    public function export(): void
    {
        $this->authorize('reports.export');
        $service = new DashboardService();
        $preset = (string) $this->request->query('preset', 'this_month');
        [$start, $end] = $service->period($preset, (string) $this->request->query('from', ''), (string) $this->request->query('to', ''));
        $type = (string) $this->request->query('type', 'revenue');
        $rows = match ($type) {
            'customers' => Database::fetchAll('SELECT customer_number, name, type, npsn, level, phone, email, status, COALESCE(joined_at, DATE(created_at)) AS joined_at FROM customers WHERE deleted_at IS NULL ORDER BY name'),
            'invoices' => Database::fetchAll(
                'SELECT i.invoice_number, c.name AS customer, i.invoice_type, i.issue_date, i.due_date, i.total_amount, i.status
                 FROM invoices i JOIN customers c ON c.id = i.customer_id
                 WHERE i.deleted_at IS NULL AND i.issue_date BETWEEN ? AND ? ORDER BY i.issue_date',
                [$start, $end]
            ),
            default => Database::fetchAll(
                "SELECT p.payment_number, i.invoice_number, c.name AS customer, p.paid_at, p.amount, p.method, p.status
                 FROM payments p JOIN invoices i ON i.id = p.invoice_id JOIN customers c ON c.id = p.customer_id
                 WHERE p.status = 'verified' AND p.paid_at BETWEEN ? AND ? ORDER BY p.paid_at",
                [$start . ' 00:00:00', $end . ' 23:59:59']
            ),
        };
        $filename = 'laporan-' . $type . '-' . $start . '-' . $end . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        $out = fopen('php://output', 'wb');
        if ($rows) {
            fputcsv($out, array_keys($rows[0]));
            foreach ($rows as $row) {
                fputcsv($out, array_values($row));
            }
        } else {
            fputcsv($out, ['Tidak ada data']);
        }
        fclose($out);
        exit;
    }

    public function printView(): void
    {
        $this->authorize('reports.view');
        $service = new DashboardService();
        $preset = (string) $this->request->query('preset', 'this_month');
        [$start, $end, $label] = $service->period($preset, (string) $this->request->query('from', ''), (string) $this->request->query('to', ''));
        $data = $this->reportData($start, $end);
        $this->view('reports/print', array_merge($data, [
            'start' => $start,
            'end' => $end,
            'label' => $label,
        ]), null);
    }

    private function reportData(string $start, string $end): array
    {
        $revenue = (float) Database::value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'verified' AND paid_at BETWEEN ? AND ?", [$start . ' 00:00:00', $end . ' 23:59:59']);
        $paymentCount = (int) Database::value("SELECT COUNT(*) FROM payments WHERE status = 'verified' AND paid_at BETWEEN ? AND ?", [$start . ' 00:00:00', $end . ' 23:59:59']);
        $invoiceIssued = (float) Database::value('SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE deleted_at IS NULL AND issue_date BETWEEN ? AND ?', [$start, $end]);
        $invoiceCount = (int) Database::value('SELECT COUNT(*) FROM invoices WHERE deleted_at IS NULL AND issue_date BETWEEN ? AND ?', [$start, $end]);
        $newCustomers = (int) Database::value('SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL AND COALESCE(joined_at, DATE(created_at)) BETWEEN ? AND ?', [$start, $end]);
        $monthly = Database::fetchAll(
            "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS ym, COALESCE(SUM(amount),0) AS total FROM payments
             WHERE status = 'verified' AND paid_at BETWEEN ? AND ? GROUP BY ym ORDER BY ym",
            [$start . ' 00:00:00', $end . ' 23:59:59']
        );
        $customerMonthly = Database::fetchAll(
            "SELECT DATE_FORMAT(COALESCE(joined_at, DATE(created_at)), '%Y-%m') AS ym, COUNT(*) AS total FROM customers
             WHERE deleted_at IS NULL AND COALESCE(joined_at, DATE(created_at)) BETWEEN ? AND ? GROUP BY ym ORDER BY ym",
            [$start, $end]
        );
        $licenseStatus = Database::fetchAll('SELECT status AS label, COUNT(*) AS total FROM licenses WHERE deleted_at IS NULL GROUP BY status ORDER BY total DESC');
        $packageMix = Database::fetchAll(
            "SELECT pk.name AS label, COUNT(*) AS total FROM licenses l JOIN packages pk ON pk.id = l.package_id
             WHERE l.deleted_at IS NULL AND l.status IN ('active','renewal_due','grace') GROUP BY pk.id, pk.name ORDER BY total DESC"
        );
        $aging = Database::fetchAll(
            "SELECT CASE WHEN DATEDIFF(CURDATE(), due_date) <= 30 THEN '1-30' WHEN DATEDIFF(CURDATE(), due_date) <= 60 THEN '31-60' WHEN DATEDIFF(CURDATE(), due_date) <= 90 THEN '61-90' ELSE '>90' END AS bucket,
                    COUNT(*) AS total_invoices, COALESCE(SUM(total_amount),0) AS total
             FROM invoices WHERE deleted_at IS NULL AND status IN ('unpaid','waiting_verification') AND due_date < CURDATE() GROUP BY bucket"
        );
        $topCustomers = Database::fetchAll(
            "SELECT c.name, COALESCE(SUM(p.amount),0) AS total, COUNT(p.id) AS payments FROM payments p JOIN customers c ON c.id = p.customer_id
             WHERE p.status = 'verified' AND p.paid_at BETWEEN ? AND ? GROUP BY c.id, c.name ORDER BY total DESC LIMIT 8",
            [$start . ' 00:00:00', $end . ' 23:59:59']
        );
        $tickets = Database::fetchAll('SELECT status AS label, COUNT(*) AS total FROM tickets WHERE deleted_at IS NULL GROUP BY status');
        $features = Database::fetchAll('SELECT status AS label, COUNT(*) AS total FROM feature_requests WHERE deleted_at IS NULL GROUP BY status');

        return [
            'revenue' => $revenue,
            'paymentCount' => $paymentCount,
            'invoiceIssued' => $invoiceIssued,
            'invoiceCount' => $invoiceCount,
            'newCustomers' => $newCustomers,
            'monthly' => $monthly,
            'customerMonthly' => $customerMonthly,
            'licenseStatus' => $licenseStatus,
            'packageMix' => $packageMix,
            'aging' => $aging,
            'topCustomers' => $topCustomers,
            'tickets' => $tickets,
            'features' => $features,
        ];
    }
}
