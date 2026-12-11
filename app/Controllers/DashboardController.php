<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\DashboardService;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $this->authorize('dashboard.view');
        $service = new DashboardService();
        $preset = (string) $this->request->query('period', 'this_month');
        [$start, $end, $label] = $service->period($preset, $this->request->query('from'), $this->request->query('to'));
        $stats = $service->stats($start, $end);
        $hostingMix = $service->hostingMix();
        $packageMix = $service->packageMix();
        $renewal = $service->renewalRate();

        $this->view('dashboard/index', [
            'title' => 'Dashboard',
            'stats' => $stats,
            'periodLabel' => $label,
            'periodPreset' => $preset,
            'periodStart' => $start,
            'periodEnd' => $end,
            'monthlyRevenue' => $service->monthlyRevenue(),
            'customerGrowth' => $service->customerGrowth(),
            'hostingMix' => $hostingMix,
            'packageMix' => $packageMix,
            'renewal' => $renewal,
            'activities' => $service->activities(),
        ]);
    }

    public function search(): void
    {
        $query = trim((string) $this->request->query('q', ''));
        $customers = [];
        $licenses = [];
        $invoices = [];
        if (mb_strlen($query) >= 2) {
            $like = '%' . $query . '%';
            $customers = Database::fetchAll(
                "SELECT id, customer_number, name, type, phone, status FROM customers WHERE deleted_at IS NULL AND (name LIKE ? OR customer_number LIKE ? OR phone LIKE ? OR email LIKE ?) ORDER BY name LIMIT 10",
                [$like, $like, $like, $like]
            );
            $licenses = Database::fetchAll(
                "SELECT l.id, l.license_number, l.domain, l.status, l.ends_at, c.name AS customer_name FROM licenses l JOIN customers c ON c.id = l.customer_id WHERE l.deleted_at IS NULL AND (l.license_number LIKE ? OR l.domain LIKE ? OR c.name LIKE ?) ORDER BY l.id DESC LIMIT 10",
                [$like, $like, $like]
            );
            $invoices = Database::fetchAll(
                "SELECT i.id, i.invoice_number, i.total_amount, i.status, i.due_date, c.name AS customer_name FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.deleted_at IS NULL AND (i.invoice_number LIKE ? OR c.name LIKE ?) ORDER BY i.id DESC LIMIT 10",
                [$like, $like]
            );
        }
        $this->view('dashboard/search', [
            'title' => 'Pencarian',
            'query' => $query,
            'customers' => $customers,
            'licenses' => $licenses,
            'invoices' => $invoices,
            'breadcrumbs' => [['label' => 'Pencarian']],
        ]);
    }
}
