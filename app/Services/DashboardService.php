<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class DashboardService
{
    public function stats(string $start, string $end): array
    {
        $today = date('Y-m-d');
        $in30 = date('Y-m-d', strtotime('+30 days'));
        $monthStart = date('Y-m-01');

        return [
            'total_customers' => (int) Database::value('SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL'),
            'active_customers' => (int) Database::value("SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL AND status = 'active'"),
            'inactive_customers' => (int) Database::value("SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL AND status <> 'active'"),
            'new_customers' => (int) Database::value('SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL AND created_at >= ?', [$monthStart . ' 00:00:00']),
            'total_institutions' => (int) Database::value('SELECT COUNT(*) FROM institutions WHERE deleted_at IS NULL'),
            'total_foundations' => (int) Database::value('SELECT COUNT(*) FROM foundations WHERE deleted_at IS NULL'),
            'active_licenses' => (int) Database::value("SELECT COUNT(*) FROM licenses WHERE deleted_at IS NULL AND status IN ('active','renewal_due','grace')"),
            'expiring_licenses' => (int) Database::value("SELECT COUNT(*) FROM licenses WHERE deleted_at IS NULL AND status IN ('active','renewal_due') AND ends_at BETWEEN ? AND ?", [$today, $in30]),
            'licenses_overdue' => (int) Database::value("SELECT COUNT(*) FROM licenses WHERE deleted_at IS NULL AND status IN ('grace','expired')"),
            'licenses_client_locked' => (int) Database::value('SELECT COUNT(*) FROM installations WHERE deleted_at IS NULL AND license_client_lockdown = 1'),
            'unpaid_invoices' => (int) Database::value("SELECT COUNT(*) FROM invoices WHERE deleted_at IS NULL AND status IN ('unpaid','waiting_verification')"),
            'revenue' => (float) Database::value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'verified' AND paid_at BETWEEN ? AND ?", [$start . ' 00:00:00', $end . ' 23:59:59']),
            'revenue_total' => (float) Database::value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'verified'"),
            'receivables' => (float) Database::value("SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE deleted_at IS NULL AND status IN ('unpaid','waiting_verification')"),
            'open_tickets' => (int) Database::value("SELECT COUNT(*) FROM tickets WHERE deleted_at IS NULL AND status NOT IN ('done','closed')"),
        ];
    }

    public function monthlyRevenue(int $months = 12): array
    {
        $rows = Database::fetchAll(
            "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS ym, COALESCE(SUM(amount),0) AS total
             FROM payments WHERE status = 'verified' AND paid_at >= DATE_SUB(CURDATE(), INTERVAL ? MONTH)
             GROUP BY ym ORDER BY ym",
            [$months - 1]
        );
        $map = array_column($rows, 'total', 'ym');
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $key = date('Y-m', strtotime('-' . $i . ' months'));
            $out[] = ['label' => date('M Y', strtotime($key . '-01')), 'value' => (float) ($map[$key] ?? 0)];
        }
        return $out;
    }

    public function customerGrowth(int $months = 12): array
    {
        $rows = Database::fetchAll(
            "SELECT DATE_FORMAT(COALESCE(joined_at, DATE(created_at)), '%Y-%m') AS ym, COUNT(*) AS total
             FROM customers WHERE deleted_at IS NULL AND COALESCE(joined_at, DATE(created_at)) >= DATE_SUB(CURDATE(), INTERVAL ? MONTH)
             GROUP BY ym ORDER BY ym",
            [$months - 1]
        );
        $map = array_column($rows, 'total', 'ym');
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $key = date('Y-m', strtotime('-' . $i . ' months'));
            $out[] = ['label' => date('M Y', strtotime($key . '-01')), 'value' => (int) ($map[$key] ?? 0)];
        }
        return $out;
    }

    public function hostingMix(): array
    {
        return Database::fetchAll("SELECT type AS label, COUNT(*) AS value FROM licenses WHERE deleted_at IS NULL AND status IN ('active','renewal_due','grace') GROUP BY type");
    }

    public function packageMix(): array
    {
        return Database::fetchAll(
            "SELECT p.name AS label, COUNT(*) AS value FROM licenses l JOIN packages p ON p.id = l.package_id
             WHERE l.deleted_at IS NULL AND l.status IN ('active','renewal_due','grace') GROUP BY p.id, p.name ORDER BY value DESC"
        );
    }

    public function renewalRate(): array
    {
        $start = date('Y-m-d', strtotime('-365 days'));
        $denominator = (int) Database::value("SELECT COUNT(DISTINCT subscription_id) FROM subscription_histories WHERE old_ends_at BETWEEN ? AND CURDATE()", [$start]);
        $numerator = (int) Database::value("SELECT COUNT(DISTINCT subscription_id) FROM subscription_histories WHERE action = 'renewed' AND old_ends_at BETWEEN ? AND CURDATE()", [$start]);
        return [
            'rate' => $denominator > 0 ? round($numerator / $denominator * 100, 1) : null,
            'renewed' => $numerator,
            'due' => $denominator,
        ];
    }

    public function activities(): array
    {
        return [
            'customers' => Database::fetchAll("SELECT id, customer_number, name, type, created_at FROM customers WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT 5"),
            'payments' => Database::fetchAll("SELECT p.id, p.amount, p.status, p.paid_at, i.invoice_number, c.name AS customer_name FROM payments p JOIN invoices i ON i.id = p.invoice_id JOIN customers c ON c.id = p.customer_id ORDER BY p.created_at DESC LIMIT 5"),
            'licenses' => Database::fetchAll("SELECT l.id, l.license_number, l.ends_at, l.status, c.name AS customer_name FROM licenses l JOIN customers c ON c.id = l.customer_id WHERE l.deleted_at IS NULL AND l.status IN ('active','renewal_due','grace') AND l.ends_at <= ? ORDER BY l.ends_at ASC LIMIT 5", [date('Y-m-d', strtotime('+30 days'))]),
            'tickets' => Database::fetchAll("SELECT t.id, t.ticket_number, t.subject, t.status, t.priority, t.created_at, c.name AS customer_name FROM tickets t JOIN customers c ON c.id = t.customer_id WHERE t.deleted_at IS NULL ORDER BY t.created_at DESC LIMIT 5"),
            'features' => Database::fetchAll("SELECT f.id, f.request_number, f.title, f.status, f.created_at, c.name AS customer_name FROM feature_requests f JOIN customers c ON c.id = f.customer_id WHERE f.deleted_at IS NULL ORDER BY f.created_at DESC LIMIT 5"),
            'releases' => Database::fetchAll("SELECT id, version, name, status, release_date FROM software_releases WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT 5"),
        ];
    }

    public function period(string $preset, ?string $from, ?string $to): array
    {
        $today = date('Y-m-d');
        switch ($preset) {
            case 'last_month':
                return [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month')), 'Bulan Lalu'];
            case '30d':
                return [date('Y-m-d', strtotime('-29 days')), $today, '30 Hari Terakhir'];
            case 'year':
                return [date('Y-01-01'), $today, 'Tahun Ini'];
            case 'all':
                return ['2000-01-01', $today, 'Semua Periode'];
            case 'custom':
                $start = $from && strtotime($from) ? date('Y-m-d', strtotime($from)) : date('Y-m-01');
                $end = $to && strtotime($to) ? date('Y-m-d', strtotime($to)) : $today;
                if ($start > $end) [$start, $end] = [$end, $start];
                return [$start, $end, 'Periode Kustom'];
            case 'this_month':
            default:
                return [date('Y-m-01'), $today, 'Bulan Ini'];
        }
    }
}
