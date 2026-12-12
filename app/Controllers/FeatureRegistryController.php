<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\FeatureRegistryService;
use App\Services\PackageConfigService;

final class FeatureRegistryController extends Controller
{
    public function index(): void
    {
        $this->authorize('catalog.view');
        $all = $this->request->all();
        $q = trim((string) ($all['q'] ?? ''));
        $status = (string) ($all['status'] ?? '');
        $category = (string) ($all['category'] ?? '');
        $module = (string) ($all['module'] ?? '');
        $page = max(1, (int) ($all['page'] ?? 1));

        [$whereSql, $params] = $this->buildFilters($all);
        $total = (int) Database::value('SELECT COUNT(*) FROM features WHERE ' . $whereSql, $params);
        $meta = $this->paginate($total, $page, 20);
        $features = Database::fetchAll(
            'SELECT * FROM features WHERE ' . $whereSql . ' ORDER BY status, category, module, name LIMIT ' . (int) $meta['per_page'] . ' OFFSET ' . (int) $meta['offset'],
            $params
        );

        $stats = ['all' => (int) Database::value('SELECT COUNT(*) FROM features WHERE deleted_at IS NULL')];
        foreach (FeatureRegistryService::STATUSES as $item) {
            $stats[$item] = (int) Database::value('SELECT COUNT(*) FROM features WHERE deleted_at IS NULL AND status = ?', [$item]);
        }
        $categories = array_column(Database::fetchAll("SELECT DISTINCT category FROM features WHERE deleted_at IS NULL AND category IS NOT NULL AND category <> '' ORDER BY category"), 'category');
        $modules = array_column(Database::fetchAll("SELECT DISTINCT module FROM features WHERE deleted_at IS NULL AND module IS NOT NULL AND module <> '' ORDER BY module"), 'module');
        $syncLogs = Database::fetchAll(
            "SELECT l.*, i.name AS installation_name, i.installation_id AS public_id, c.name AS customer_name
             FROM feature_sync_logs l
             JOIN installations i ON i.id = l.installation_id
             LEFT JOIN customers c ON c.id = i.customer_id
             ORDER BY l.id DESC LIMIT 8"
        );
        $config = PackageConfigService::current();
        $filteredUnassigned = 0;
        if ($status === '' || $status === 'unassigned') {
            [$unassignedWhere, $unassignedParams] = $this->buildFilters($all, 'unassigned');
            $filteredUnassigned = (int) Database::value('SELECT COUNT(*) FROM features WHERE ' . $unassignedWhere, $unassignedParams);
        }

        $this->view('feature-registry/index', [
            'title' => 'Katalog Fitur',
            'subtitle' => 'Fitur dari manifest SIMAD. Status belum ditetapkan berarti belum dijual pada paket mana pun.',
            'features' => $features,
            'stats' => $stats,
            'categories' => $categories,
            'modules' => $modules,
            'syncLogs' => $syncLogs,
            'config' => $config,
            'filteredUnassigned' => $filteredUnassigned,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'category' => $category,
            'module' => $module,
            'breadcrumbs' => [['label' => 'Produk & Paket', 'url' => url('/products')], ['label' => 'Katalog Fitur']],
        ]);
    }

    /**
     * Build WHERE clause for catalog listing and bulk actions from current filters.
     *
     * @param array<string,mixed> $input
     * @return array{0:string,1:array<int,string>}
     */
    private function buildFilters(array $input, ?string $forceStatus = null): array
    {
        $q = trim((string) ($input['q'] ?? ''));
        $status = $forceStatus ?? (string) ($input['status'] ?? '');
        $category = trim((string) ($input['category'] ?? ''));
        $module = trim((string) ($input['module'] ?? ''));

        $where = ['deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(code LIKE ? OR name LIKE ? OR description LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if (in_array($status, FeatureRegistryService::STATUSES, true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        if ($category !== '') {
            $where[] = 'category = ?';
            $params[] = $category;
        }
        if ($module !== '') {
            $where[] = 'module = ?';
            $params[] = $module;
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Activate every not-yet-assigned feature in the current filter scope.
     * Deliberately inactive features stay inactive: the Owner must opt them back in one by one.
     */
    public function activateAll(): void
    {
        $this->authorize('catalog.manage');
        $all = $this->request->all();
        [$whereSql, $params] = $this->buildFilters($all, 'unassigned');

        $affected = Database::query(
            'UPDATE features SET status = ?, updated_at = ? WHERE ' . $whereSql,
            array_merge(['active', date('Y-m-d H:i:s')], $params)
        )->rowCount();

        if ($affected < 1) {
            flash('info', 'Tidak Ada Perubahan', 'Semua fitur pada cakupan filter ini sudah aktif atau tidak ada fitur berstatus belum ditetapkan.');
            redirect('/feature-registry' . $this->filterQuery($all));
        }

        $version = PackageConfigService::publish('Aktivasi massal ' . $affected . ' fitur', (int) $this->admin()['id']);
        $this->audit('feature.status.bulk', 'feature', null, 'Aktivasi massal ' . $affected . ' fitur menjadi aktif', ['config_version' => (int) $version['version']]);
        flash('success', 'Fitur Diaktifkan', $affected . ' fitur berhasil diaktifkan. Konfigurasi paket versi ' . (int) $version['version'] . ' diterbitkan. Centang fitur pada paket untuk mulai dijual.');
        redirect('/feature-registry' . $this->filterQuery($all));
    }

    /** Preserve active filters after a bulk action. */
    private function filterQuery(array $input): string
    {
        $query = array_filter([
            'q' => trim((string) ($input['q'] ?? '')),
            'status' => trim((string) ($input['status'] ?? '')),
            'category' => trim((string) ($input['category'] ?? '')),
            'module' => trim((string) ($input['module'] ?? '')),
        ], static fn ($value) => $value !== '');
        return $query ? '?' . http_build_query($query) : '';
    }

    public function setStatus(string $id): void
    {
        $this->authorize('catalog.manage');
        $feature = Database::fetch('SELECT * FROM features WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$feature) {
            $this->abort(404, 'Fitur tidak ditemukan.');
        }
        $status = (string) $this->request->input('status', '');
        if (!in_array($status, FeatureRegistryService::STATUSES, true)) {
            flash('error', 'Status Tidak Valid', 'Pilih status fitur yang benar.');
            redirect('/feature-registry');
        }
        FeatureRegistryService::setStatus((int) $feature['id'], $status);
        $version = PackageConfigService::publish('Status fitur diubah: ' . $feature['code'], (int) $this->admin()['id']);
        $this->audit('feature.status', 'feature', (string) $feature['id'], 'Status fitur ' . $feature['code'] . ' menjadi ' . $status, ['config_version' => (int) $version['version']]);
        flash('success', 'Status Fitur Disimpan', $feature['code'] . ' kini berstatus ' . status_label($status) . '. Konfigurasi paket versi ' . (int) $version['version'] . ' diterbitkan.');
        redirect('/feature-registry');
    }

    public function requestSync(): void
    {
        $this->authorize('catalog.sync');
        $count = FeatureRegistryService::requestSync();
        $this->audit('feature.sync.requested', 'installation', null, 'Permintaan sinkronisasi manifest fitur dikirim ke ' . $count . ' instalasi.');
        flash('success', 'Sinkronisasi Diminta', $count > 0
            ? 'Instalasi aktif akan mengirim manifest pada permintaan konfigurasi berikutnya.'
            : 'Belum ada instalasi aktif yang perlu disinkronkan, atau jeda minimal permintaan belum lewat.');
        redirect('/feature-registry');
    }

    public function versions(): void
    {
        $this->authorize('catalog.view');
        $page = max(1, (int) $this->request->query('page', 1));
        $total = (int) Database::value('SELECT COUNT(*) FROM package_config_versions');
        $meta = $this->paginate($total, $page, 15);
        $versions = Database::fetchAll(
            'SELECT v.*, a.name AS admin_name FROM package_config_versions v LEFT JOIN admins a ON a.id = v.created_by
             ORDER BY v.version DESC LIMIT ' . (int) $meta['per_page'] . ' OFFSET ' . (int) $meta['offset']
        );
        foreach ($versions as &$version) {
            $snapshot = json_decode((string) $version['snapshot'], true) ?: ['packages' => []];
            $version['package_count'] = count($snapshot['packages'] ?? []);
            $version['feature_total'] = array_sum(array_map(static fn ($pkg) => count($pkg['features'] ?? []), $snapshot['packages'] ?? []));
        }
        unset($version);
        $this->view('feature-registry/versions', [
            'title' => 'Riwayat Konfigurasi Paket',
            'subtitle' => 'Setiap perubahan fitur paket menghasilkan versi konfigurasi bertanda tangan saat dikirim ke SIMAD.',
            'versions' => $versions,
            'meta' => $meta,
            'breadcrumbs' => [['label' => 'Katalog Fitur', 'url' => url('/feature-registry')], ['label' => 'Riwayat Konfigurasi']],
        ]);
    }
}
