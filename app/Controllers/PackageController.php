<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\ExportService;
use App\Services\FeatureRegistryService;
use App\Services\PackageConfigService;

final class PackageController extends Controller
{
    public function index(): void
    {
        $this->authorize('products.view');
        $q = trim((string) $this->request->query('q', ''));
        $distribution = (string) $this->request->query('distribution', '');
        $status = (string) $this->request->query('status', '');
        $where = ['p.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(p.name LIKE ? OR p.code LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like);
        }
        if (in_array($distribution, ['cloud', 'self_hosted'], true)) {
            $where[] = 'p.distribution = ?';
            $params[] = $distribution;
        }
        if (in_array($status, ['draft', 'active', 'inactive'], true)) {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }
        $packages = Database::fetchAll(
            'SELECT p.*, pr.name AS product_name,
                    (SELECT COUNT(*) FROM licenses l WHERE l.package_id = p.id AND l.deleted_at IS NULL AND l.status IN ("active","renewal_due","grace")) AS active_licenses,
                    (SELECT COUNT(DISTINCT i.id)
                     FROM licenses l
                     JOIN institutions i ON i.deleted_at IS NULL
                     JOIN customers c ON c.id = i.customer_id AND c.deleted_at IS NULL
                     LEFT JOIN foundations f ON f.id = i.foundation_id AND f.deleted_at IS NULL
                     WHERE l.package_id = p.id AND l.deleted_at IS NULL
                       AND l.status IN ("active","renewal_due","grace")
                       AND (i.customer_id = l.customer_id OR f.customer_id = l.customer_id)) AS active_institutions,
                    (SELECT COUNT(*) FROM package_features pf JOIN features f ON f.id = pf.feature_id WHERE pf.package_id = p.id AND f.status = \'active\') AS feature_count
             FROM packages p JOIN products pr ON pr.id = p.product_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY p.distribution, p.sort_order, p.name',
            $params
        );
        $features = [];
        $featureCodes = [];
        foreach (Database::fetchAll(
            'SELECT pf.package_id, pf.feature, f.code, f.name
             FROM package_features pf LEFT JOIN features f ON f.id = pf.feature_id
             WHERE f.id IS NULL OR (f.deleted_at IS NULL AND f.status = \'active\')
             ORDER BY pf.sort_order, pf.id'
        ) as $row) {
            $packageId = (int) $row['package_id'];
            if (!empty($row['code'])) {
                $features[$packageId][] = $row['name'];
                $featureCodes[$packageId][] = $row['code'];
            } elseif (!empty($row['feature'])) {
                $features[$packageId][] = $row['feature'];
            }
        }
        $products = Database::fetchAll('SELECT * FROM products WHERE status = ? ORDER BY sort_order, name', ['active']);
        $this->view('packages/index', [
            'title' => 'Paket Langganan',
            'packages' => $packages,
            'features' => $features,
            'featureCodes' => $featureCodes,
            'featureGroups' => FeatureRegistryService::groupedForSelection(),
            'products' => $products,
            'q' => $q,
            'distribution' => $distribution,
            'status' => $status,
            'breadcrumbs' => [['label' => 'Produk & Paket', 'url' => url('/products')], ['label' => 'Paket']],
        ]);
    }

    public function export(): void
    {
        $this->authorize('products.view');
        $format = strtolower(trim((string) $this->request->query('format', 'xlsx')));
        if ($format === 'pdf') {
            redirect('/packages/print');
        }
        $packages = $this->exportPackages();
        $features = $this->packageFeatures();

        $modelLabel = static fn (string $model): string => $model === 'perpetual' ? 'Jual putus' : 'Langganan';
        $entitlementLabel = static fn (?string $value): string => match ($value) {
            'none' => 'Tanpa update',
            'paid_upgrade' => 'Upgrade berbayar',
            default => 'Termasuk update',
        };
        $activeLicenses = static fn (array $row): int => (int) ($row['active_licenses'] ?? 0);

        $headers = [
            'No', 'Nama Paket', 'Kode', 'Produk', 'Distribusi', 'Model Penjualan',
            'Harga Reguler', 'Harga Promo', 'Harga per Tahun', 'Biaya Aktivasi',
            'Durasi (Hari)', 'Batas Lembaga', 'Batas Pengguna', 'Penyimpanan (GB)',
            'Hak Update Jual Putus', 'Jumlah Fitur', 'Rincian Fitur', 'Lisensi Aktif', 'Deskripsi',
        ];
        $rows = [];
        foreach ($packages as $index => $package) {
            $packageFeatures = $features[(int) $package['id']] ?? [];
            $rows[] = [
                $index + 1,
                (string) $package['name'],
                (string) $package['code'],
                (string) $package['product_name'],
                $package['distribution'] === 'cloud' ? 'Cloud' : 'Self-Hosted',
                $modelLabel((string) ($package['sale_model'] ?? 'subscription')),
                (float) $package['regular_price'],
                (float) $package['promo_price'],
                (float) ($package['update_upgrade_price'] ?? 0),
                (float) ($package['activation_fee'] ?? 0),
                (int) $package['duration_days'],
                $package['institution_limit'] !== null ? (int) $package['institution_limit'] : 'Tanpa batas',
                $package['user_limit'] !== null ? (int) $package['user_limit'] : 'Tanpa batas',
                $package['storage_limit_gb'] !== null ? (int) $package['storage_limit_gb'] : 'Tanpa batas',
                $entitlementLabel($package['perpetual_update_entitlement'] ?? null),
                (int) $package['feature_count'],
                implode(', ', $packageFeatures),
                $activeLicenses($package),
                (string) ($package['description'] ?? ''),
            ];
        }
        $this->audit('packages.exported', 'package', null, 'Ekspor Excel paket aktif (' . count($rows) . ' baris)');
        ExportService::xlsx(
            'paket-aktif-' . date('Ymd-His') . '.xlsx',
            'Paket Aktif',
            $headers,
            $rows
        );
    }

    public function printView(): void
    {
        $this->authorize('products.view');
        $packages = $this->exportPackages();
        $this->view('packages/print', [
            'packages' => $packages,
            'features' => $this->packageFeatures(),
            'printedAt' => date('Y-m-d H:i:s'),
        ], null);
    }

    /**
     * @return array<int,array<int,string>>
     */
    private function packageFeatures(): array
    {
        $features = [];
        foreach (Database::fetchAll(
            "SELECT pf.package_id, pf.feature, f.name
             FROM package_features pf LEFT JOIN features f ON f.id = pf.feature_id
             WHERE f.id IS NULL OR (f.deleted_at IS NULL AND f.status = 'active')
             ORDER BY pf.sort_order, pf.id"
        ) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($row['feature'] ?? ''));
            }
            if ($name === '') {
                continue;
            }
            $features[(int) $row['package_id']][] = $name;
        }
        return array_map(static fn (array $list): array => array_values(array_unique($list)), $features);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function exportPackages(): array
    {
        return Database::fetchAll(
            "SELECT p.*, pr.name AS product_name,
                    (SELECT COUNT(*) FROM package_features pf JOIN features f ON f.id = pf.feature_id
                     WHERE pf.package_id = p.id AND f.deleted_at IS NULL AND f.status = 'active') AS feature_count,
                    (SELECT COUNT(*) FROM licenses l WHERE l.package_id = p.id AND l.deleted_at IS NULL
                       AND l.status IN ('active','renewal_due','grace')) AS active_licenses
             FROM packages p JOIN products pr ON pr.id = p.product_id
             WHERE p.deleted_at IS NULL
               AND p.status = 'active'
               AND COALESCE(p.is_trial, 0) = 0
               AND COALESCE(p.is_internal, 0) = 0
               AND pr.status = 'active'
             ORDER BY pr.sort_order, pr.name, p.distribution, p.sort_order, p.name"
        );
    }

    public function store(): void
    {
        $this->authorize('products.manage');
        $data = $this->validateOrBack([
            'product_id' => 'required|integer|exists:products,id',
            'name' => 'required|max:150',
            'code' => 'required|max:80|regex:/^[a-z0-9-]+$/|unique:packages,code',
            'distribution' => 'required|in:cloud,self_hosted',
            'promo_price' => 'required|numeric',
            'regular_price' => 'required|numeric',
            'perpetual_price' => 'nullable|numeric',
            'update_upgrade_price' => 'nullable|numeric',
            'sale_model' => 'nullable|in:subscription,perpetual',
            'perpetual_update_entitlement' => 'nullable|in:none,included,paid_upgrade',
            'duration_days' => 'required|integer',
            'activation_fee' => 'nullable|numeric',
            'institution_limit' => 'nullable|integer',
            'user_limit' => 'nullable|integer',
            'storage_limit_gb' => 'nullable|integer',
            'description' => 'nullable',
            'status' => 'required|in:draft,active,inactive',
            'sort_order' => 'nullable|integer',
            'features' => 'nullable',
        ], '/packages');
        $featureCodes = array_values(array_unique(array_map('strval', (array) $this->request->input('feature_codes', []))));
        $isInternal = $this->request->boolean('is_internal') ? 1 : 0;
        $isTrial = !$isInternal && $this->request->boolean('is_trial') ? 1 : 0;
        $saleModel = $this->saleModel((string) ($data['sale_model'] ?? ''));
        $perpetualEntitlement = $this->perpetualEntitlement((string) ($data['perpetual_update_entitlement'] ?? ''));
        $regularPrice = (float) $data['regular_price'];
        $perpetualPrice = $saleModel === 'perpetual' ? $regularPrice : 0.0;
        $this->guardPerpetualPrice($saleModel, (string) $data['status'], $regularPrice);
        $id = Database::transaction(function () use ($data, $featureCodes, $isInternal, $isTrial, $saleModel, $perpetualEntitlement, $perpetualPrice): int {
            $id = Database::insert('packages', [
                'product_id' => (int) $data['product_id'],
                'name' => $data['name'],
                'code' => strtolower((string) $data['code']),
                'sale_model' => $saleModel,
                'distribution' => $data['distribution'],
                'promo_price' => (float) $data['promo_price'],
                'regular_price' => (float) $data['regular_price'],
                'perpetual_price' => $perpetualPrice,
                'update_upgrade_price' => (float) ($data['update_upgrade_price'] ?? 0),
                'perpetual_update_entitlement' => $perpetualEntitlement,
                'duration_days' => max(1, (int) $data['duration_days']),
                'activation_fee' => (float) ($data['activation_fee'] ?? 0),
                'institution_limit' => $data['institution_limit'] !== null && $data['institution_limit'] !== '' ? (int) $data['institution_limit'] : null,
                'user_limit' => $data['user_limit'] !== null && $data['user_limit'] !== '' ? (int) $data['user_limit'] : null,
                'storage_limit_gb' => $data['storage_limit_gb'] !== null && $data['storage_limit_gb'] !== '' ? (int) $data['storage_limit_gb'] : null,
                'is_internal' => $isInternal,
                'is_trial' => $isTrial,
                'description' => $data['description'] ?: null,
                'status' => $data['status'],
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->saveFeatures($id, $featureCodes, (string) ($data['features'] ?? ''), (bool) $isInternal);
            return $id;
        });
        $version = PackageConfigService::publish('Paket dibuat: ' . $data['name'], (int) $this->admin()['id']);
        $this->audit('package.created', 'package', (string) $id, 'Paket dibuat: ' . $data['name'], ['config_version' => (int) $version['version']]);
        flash('success', 'Paket Ditambahkan', $data['name'] . ' berhasil disimpan.');
        redirect('/packages');
    }

    public function update(string $id): void
    {
        $this->authorize('products.manage');
        $package = Database::fetch('SELECT * FROM packages WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$package) $this->abort(404, 'Paket tidak ditemukan.');
        $data = $this->validateOrBack([
            'product_id' => 'required|integer|exists:products,id',
            'name' => 'required|max:150',
            'code' => 'required|max:80|regex:/^[a-z0-9-]+$/|unique:packages,code,' . (int) $id,
            'distribution' => 'required|in:cloud,self_hosted',
            'promo_price' => 'required|numeric',
            'regular_price' => 'required|numeric',
            'perpetual_price' => 'nullable|numeric',
            'update_upgrade_price' => 'nullable|numeric',
            'sale_model' => 'nullable|in:subscription,perpetual',
            'perpetual_update_entitlement' => 'nullable|in:none,included,paid_upgrade',
            'duration_days' => 'required|integer',
            'activation_fee' => 'nullable|numeric',
            'institution_limit' => 'nullable|integer',
            'user_limit' => 'nullable|integer',
            'storage_limit_gb' => 'nullable|integer',
            'description' => 'nullable',
            'status' => 'required|in:draft,active,inactive',
            'sort_order' => 'nullable|integer',
            'features' => 'nullable',
        ], '/packages');
        $featureCodes = array_values(array_unique(array_map('strval', (array) $this->request->input('feature_codes', []))));
        $isInternal = $this->request->boolean('is_internal') ? 1 : 0;
        $isTrial = !$isInternal && $this->request->boolean('is_trial') ? 1 : 0;
        $saleModel = $this->saleModel((string) ($data['sale_model'] ?? ''));
        $perpetualEntitlement = $this->perpetualEntitlement((string) ($data['perpetual_update_entitlement'] ?? ''));
        $regularPrice = (float) $data['regular_price'];
        $perpetualPrice = $saleModel === 'perpetual' ? $regularPrice : 0.0;
        $this->guardPerpetualPrice($saleModel, (string) $data['status'], $regularPrice);
        Database::transaction(function () use ($data, $id, $featureCodes, $isInternal, $isTrial, $saleModel, $perpetualEntitlement, $perpetualPrice): void {
            Database::update('packages', [
                'product_id' => (int) $data['product_id'],
                'name' => $data['name'],
                'code' => strtolower((string) $data['code']),
                'sale_model' => $saleModel,
                'distribution' => $data['distribution'],
                'promo_price' => (float) $data['promo_price'],
                'regular_price' => (float) $data['regular_price'],
                'perpetual_price' => $perpetualPrice,
                'update_upgrade_price' => (float) ($data['update_upgrade_price'] ?? 0),
                'perpetual_update_entitlement' => $perpetualEntitlement,
                'duration_days' => max(1, (int) $data['duration_days']),
                'activation_fee' => (float) ($data['activation_fee'] ?? 0),
                'institution_limit' => $data['institution_limit'] !== null && $data['institution_limit'] !== '' ? (int) $data['institution_limit'] : null,
                'user_limit' => $data['user_limit'] !== null && $data['user_limit'] !== '' ? (int) $data['user_limit'] : null,
                'storage_limit_gb' => $data['storage_limit_gb'] !== null && $data['storage_limit_gb'] !== '' ? (int) $data['storage_limit_gb'] : null,
                'is_internal' => $isInternal,
                'is_trial' => $isTrial,
                'description' => $data['description'] ?: null,
                'status' => $data['status'],
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $id]);
            Database::delete('package_features', 'package_id = ?', [(int) $id]);
            $this->saveFeatures((int) $id, $featureCodes, (string) ($data['features'] ?? ''), (bool) $isInternal);
        });
        $version = PackageConfigService::publish('Paket diperbarui: ' . $data['name'], (int) $this->admin()['id']);
        $this->audit('package.updated', 'package', $id, 'Paket diperbarui: ' . $data['name'], ['config_version' => (int) $version['version']]);
        flash('success', 'Perubahan Disimpan', 'Paket berhasil diperbarui.');
        redirect('/packages');
    }

    public function destroy(string $id): void
    {
        $this->authorize('products.manage');
        $package = Database::fetch('SELECT * FROM packages WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$package) $this->abort(404, 'Paket tidak ditemukan.');
        $used = (int) Database::value('SELECT COUNT(*) FROM licenses WHERE package_id = ? AND deleted_at IS NULL', [(int) $id])
            + (int) Database::value('SELECT COUNT(*) FROM subscriptions WHERE package_id = ? AND deleted_at IS NULL', [(int) $id]);
        if ($used > 0) {
            flash('error', 'Tidak Dapat Dihapus', 'Paket sudah dipakai lisensi/langganan. Nonaktifkan paket sebagai gantinya.');
            redirect('/packages');
        }
        Database::update('packages', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $id]);
        $version = PackageConfigService::publish('Paket dihapus: ' . $package['name'], (int) $this->admin()['id']);
        $this->audit('package.deleted', 'package', $id, 'Paket dihapus: ' . $package['name'], ['config_version' => (int) $version['version']]);
        flash('success', 'Paket Dihapus', 'Paket berhasil dihapus.');
        redirect('/packages');
    }

    private function saleModel(string $value): string
    {
        return $value === 'perpetual' ? 'perpetual' : 'subscription';
    }

    private function perpetualEntitlement(string $value): string
    {
        return in_array($value, ['none', 'included', 'paid_upgrade'], true) ? $value : 'included';
    }

    private function guardPerpetualPrice(string $saleModel, string $status, float $regularPrice): void
    {
        if ($saleModel === 'perpetual' && $status === 'active' && $regularPrice <= 0) {
            flash('error', 'Harga Jual Putus Belum Diatur', 'Atur harga paket terlebih dahulu sebelum mengaktifkan paket jual putus.');
            redirect('/packages');
        }
    }

    private function saveFeatures(int $packageId, array $featureCodes, string $features, bool $isInternal = false): void
    {
        $sort = 0;
        if ($featureCodes) {
            $placeholders = implode(',', array_fill(0, count($featureCodes), '?'));
            $internalFilter = $isInternal ? '' : ' AND internal_only = 0';
            $rows = Database::fetchAll(
                "SELECT id, code, name FROM features WHERE deleted_at IS NULL AND status = 'active' AND code IN ({$placeholders}){$internalFilter} ORDER BY code",
                $featureCodes
            );
            foreach ($rows as $feature) {
                Database::insert('package_features', [
                    'package_id' => $packageId,
                    'feature_id' => (int) $feature['id'],
                    'feature' => mb_substr((string) $feature['name'], 0, 191),
                    'sort_order' => $sort++,
                ]);
            }
        }
        $lines = preg_split('/\r?\n/', $features) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;
            Database::insert('package_features', [
                'package_id' => $packageId,
                'feature' => mb_substr($line, 0, 191),
                'sort_order' => $sort++,
            ]);
        }
    }
}
