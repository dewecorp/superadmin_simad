<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\LicenseService;
use App\Services\PerpetualUpgradeService;
use App\Services\SequenceService;

final class LicenseController extends Controller
{
    public function index(): void
    {
        $this->authorize('licenses.view');
        LicenseService::syncStatuses();

        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $type = (string) $this->request->query('type', '');
        $customerId = (int) $this->request->query('customer_id', 0);
        $page = max(1, (int) $this->request->query('page', 1));

        $where = ['l.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(l.license_number LIKE ? OR l.domain LIKE ? OR c.name LIKE ? OR c.customer_number LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if (in_array($status, ['pending', 'active', 'renewal_due', 'grace', 'expired', 'suspended', 'cancelled'], true)) {
            $where[] = 'l.status = ?';
            $params[] = $status;
        }
        if (in_array($type, ['cloud', 'self_hosted'], true)) {
            $where[] = 'l.type = ?';
            $params[] = $type;
        }
        if ($customerId > 0) {
            $where[] = 'l.customer_id = ?';
            $params[] = $customerId;
        }
        $whereSql = implode(' AND ', $where);
        $join = 'FROM licenses l JOIN customers c ON c.id = l.customer_id JOIN packages pk ON pk.id = l.package_id';

        $total = (int) Database::value("SELECT COUNT(*) {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 15);
        $licenses = Database::fetchAll(
            "SELECT l.*, c.name AS customer_name, c.customer_number, c.type AS customer_type, pk.name AS package_name,
                    (SELECT COUNT(*) FROM license_validations v WHERE v.license_id = l.id AND v.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS validations_7d
             {$join} WHERE {$whereSql} ORDER BY l.created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $counts = [
            'active' => (int) Database::value("SELECT COUNT(*) FROM licenses WHERE deleted_at IS NULL AND status IN ('active','renewal_due')"),
            'grace' => (int) Database::value("SELECT COUNT(*) FROM licenses WHERE deleted_at IS NULL AND status = 'grace'"),
            'expired' => (int) Database::value("SELECT COUNT(*) FROM licenses WHERE deleted_at IS NULL AND status = 'expired'"),
            'pending' => (int) Database::value("SELECT COUNT(*) FROM licenses WHERE deleted_at IS NULL AND status = 'pending'"),
        ];
        $customers = Database::fetchAll('SELECT id, name, customer_number, type, status FROM customers WHERE deleted_at IS NULL ORDER BY name');
        $packages = Database::fetchAll("SELECT p.*, pr.name AS product_name FROM packages p JOIN products pr ON pr.id = p.product_id WHERE p.deleted_at IS NULL AND p.status = 'active' ORDER BY pr.name, p.sort_order");

        $this->view('licenses/index', [
            'title' => 'Lisensi',
            'licenses' => $licenses,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'type' => $type,
            'customerFilter' => $customerId,
            'counts' => $counts,
            'customers' => $customers,
            'packages' => $packages,
            'breadcrumbs' => [['label' => 'Lisensi']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('licenses.manage');
        $data = $this->validateOrBack([
            'customer_id' => 'required|integer|exists:customers,id',
            'package_id' => 'required|integer|exists:packages,id',
            'domain' => 'required|max:191',
            'installation_id' => 'nullable|max:100',
            'fingerprint' => 'nullable|max:191',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date',
            'license_type' => 'nullable|in:subscription,perpetual,internal,trial',
            'update_entitlement' => 'nullable|in:none,included,paid_upgrade',
            'offline_grace_days' => 'nullable|integer',
            'validation_interval_hours' => 'nullable|integer',
            'notes' => 'nullable',
        ], '/licenses');

        try {
            $result = LicenseService::create($data, Auth::id());
        } catch (\RuntimeException $e) {
            flash('error', 'Lisensi Gagal Dibuat', $e->getMessage());
            redirect('/licenses');
        }
        $license = $result['license'];
        $_SESSION['license_activation_token'][(int) $license['id']] = $result['token'];
        $this->audit('license.created', 'license', (string) $license['id'], 'Lisensi dibuat: ' . $license['license_number'], [
            'customer_id' => (int) $license['customer_id'],
            'package_id' => (int) $license['package_id'],
        ]);
        flash('success', 'Lisensi Dibuat', 'Token aktivasi ditampilkan sekali pada halaman detail. Simpan dan kirimkan ke pelanggan.');
        redirect('/licenses/' . $license['id']);
    }

    public function show(string $id): void
    {
        $this->authorize('licenses.view');
        $license = Database::fetch(
            'SELECT l.*, c.name AS customer_name, c.customer_number, c.type AS customer_type, c.phone AS customer_phone, c.email AS customer_email,
                    pk.name AS package_name, pk.code AS package_code, pk.institution_limit, pk.user_limit, pk.storage_limit_gb,
                    pk.is_internal AS package_is_internal, pk.sale_model AS package_sale_model,
                    i.installation_id AS installation_public_id, i.name AS installation_name, i.hosting_type, i.app_version, i.php_version,
                    i.storage_used_mb, i.storage_limit_mb, i.backup_status, i.last_seen_at, i.monitoring_consent, i.id AS installation_row_id
             FROM licenses l JOIN customers c ON c.id = l.customer_id JOIN packages pk ON pk.id = l.package_id
             JOIN installations i ON i.id = l.installation_id
             WHERE l.id = ? AND l.deleted_at IS NULL',
            [(int) $id]
        );
        if (!$license) $this->abort(404, 'Lisensi tidak ditemukan.');
        LicenseService::syncStatuses();
        $fresh = Database::fetch('SELECT * FROM licenses WHERE id = ?', [(int) $license['id']]);
        if ($fresh) {
            // Keep joined aliases (customer, package, installation) while adopting the refreshed status.
            $license = array_merge($license, $fresh);
        }

        $validations = Database::fetchAll('SELECT * FROM license_validations WHERE license_id = ? ORDER BY id DESC LIMIT 50', [(int) $id]);
        $subscriptions = Database::fetchAll('SELECT s.*, p.name AS package_name FROM subscriptions s JOIN packages p ON p.id = s.package_id WHERE s.license_id = ? AND s.deleted_at IS NULL ORDER BY s.id DESC', [(int) $id]);
        $invoices = Database::fetchAll('SELECT * FROM invoices WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 10', [(int) $license['customer_id']]);
        $installations = Database::fetchAll('SELECT id, installation_id, name, domain FROM installations WHERE customer_id = ? AND deleted_at IS NULL ORDER BY name', [(int) $license['customer_id']]);
        $customers = Database::fetchAll('SELECT id, name, customer_number, type FROM customers WHERE deleted_at IS NULL ORDER BY name');
        $packages = Database::fetchAll(
            "SELECT p.*, pr.name AS product_name FROM packages p JOIN products pr ON pr.id = p.product_id
             WHERE p.deleted_at IS NULL AND (p.status = 'active' OR p.id = ?) ORDER BY pr.name, p.sort_order",
            [(int) $license['package_id']]
        );
        $features = Database::fetchAll('SELECT feature FROM package_features WHERE package_id = ? ORDER BY sort_order, id', [(int) $license['package_id']]);
        $specialFeatures = LicenseService::grantedFeatures((int) $license['id']);
        $upgradePurchases = Database::fetchAll(
            'SELECT pup.*, r.name AS release_name FROM perpetual_upgrade_purchases pup
             LEFT JOIN software_releases r ON r.version = pup.to_version
             WHERE pup.license_id = ? ORDER BY pup.id DESC LIMIT 20',
            [(int) $id]
        );
        $entitlementHistories = Database::fetchAll(
            'SELECT ueh.*, a.name AS admin_name FROM update_entitlement_histories ueh
             LEFT JOIN admins a ON a.id = ueh.admin_id
             WHERE ueh.license_id = ? ORDER BY ueh.id DESC LIMIT 20',
            [(int) $id]
        );
        $publishedReleases = Database::fetchAll(
            "SELECT id, version, name FROM software_releases WHERE status = 'published' AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 50"
        );

        $activationToken = $_SESSION['license_activation_token'][(int) $id] ?? null;
        unset($_SESSION['license_activation_token'][(int) $id]);
        $perpetualToken = $_SESSION['license_perpetual_token'][(int) $id] ?? ($license['perpetual_token'] ?? null);
        unset($_SESSION['license_perpetual_token'][(int) $id]);
        $rotatedSecret = $_SESSION['installation_secret'][(int) $license['installation_row_id']] ?? null;
        unset($_SESSION['installation_secret'][(int) $license['installation_row_id']]);

        $this->view('licenses/show', [
            'title' => $license['license_number'],
            'license' => $license,
            'validations' => $validations,
            'subscriptions' => $subscriptions,
            'invoices' => $invoices,
            'installations' => $installations,
            'customers' => $customers,
            'packages' => $packages,
            'features' => $features,
            'specialFeatures' => $specialFeatures,
            'upgradePurchases' => $upgradePurchases,
            'entitlementHistories' => $entitlementHistories,
            'publishedReleases' => $publishedReleases,
            'activationToken' => $activationToken,
            'perpetualToken' => $perpetualToken,
            'rotatedSecret' => $rotatedSecret,
            'breadcrumbs' => [['label' => 'Lisensi', 'url' => url('/licenses')], ['label' => $license['license_number']]],
        ]);
    }

    public function update(string $id): void
    {
        $this->authorize('licenses.manage');
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$license) $this->abort(404, 'Lisensi tidak ditemukan.');
        $data = $this->validateOrBack([
            'package_id' => 'nullable|integer|exists:packages,id',
            'domain' => 'required|max:191',
            'installation_id' => 'nullable|max:100',
            'fingerprint' => 'nullable|max:191',
            'starts_at' => 'required|date',
            'ends_at' => 'nullable|date',
            'update_entitlement' => 'nullable|in:none,included,paid_upgrade',
            'offline_grace_days' => 'required|integer',
            'validation_interval_hours' => 'required|integer',
            'notes' => 'nullable',
        ], '/licenses/' . $id);

        // Paket kini dapat diubah langsung dari modal edit lisensi. Model lisensi,
        // masa berlaku, dan hak update mengikuti paket tujuan.
        $packageId = (int) ($data['package_id'] ?? 0) ?: (int) $license['package_id'];
        $package = Database::fetch('SELECT * FROM packages WHERE id = ? AND deleted_at IS NULL', [$packageId]);
        if (!$package) {
            flash('error', 'Paket Tidak Ditemukan', 'Paket tujuan tidak tersedia.');
            redirect('/licenses/' . $id);
        }
        $packageChanged = $packageId !== (int) $license['package_id'];
        if ($packageChanged && $package['status'] !== 'active') {
            flash('error', 'Paket Tidak Aktif', 'Aktifkan paket tujuan sebelum memindahkan lisensi.');
            redirect('/licenses/' . $id);
        }

        $isInternal = (int) ($package['is_internal'] ?? 0) === 1;
        $isTrial = (int) ($package['is_trial'] ?? 0) === 1;
        $isPerpetualPackage = ($package['sale_model'] ?? 'subscription') === 'perpetual';
        $licenseType = $isInternal
            ? 'internal'
            : ($isTrial ? 'trial' : ($isPerpetualPackage ? 'perpetual' : 'subscription'));
        $openEnded = in_array($licenseType, ['perpetual', 'internal'], true);
        $endsAt = $openEnded ? LicenseService::PERPETUAL_END : trim((string) ($data['ends_at'] ?? ''));
        if (!$openEnded && $endsAt === '') {
            // Lisensi perpetual/internal tidak punya tanggal berakhir. Saat
            // dipindah ke paket berlangganan, pakai durasi paket sebagai default
            // agar perubahan tidak gagal hanya karena field tanggal kosong.
            $duration = max(1, (int) ($package['duration_days'] ?? 365));
            $endsAt = date('Y-m-d', strtotime((string) $data['starts_at'] . ' +' . $duration . ' days'));
        }
        if (!$openEnded && $endsAt < $data['starts_at']) {
            flash('error', 'Tanggal Tidak Valid', 'Tanggal berakhir tidak boleh sebelum tanggal mulai.');
            redirect('/licenses/' . $id);
        }
        $newInstallationId = trim((string) ($data['installation_id'] ?? ''));
        if ($newInstallationId !== '' && empty($license['activated_at'])) {
            $conflict = Database::fetch('SELECT id FROM installations WHERE installation_id = ? AND id <> ? AND deleted_at IS NULL', [$newInstallationId, (int) $license['installation_id']]);
            if ($conflict) {
                flash('error', 'Installation ID Sudah Dipakai', 'Installation ID tersebut sudah digunakan instalasi lain. Gunakan ID dari SIMAD yang benar.');
                redirect('/licenses/' . $id);
            }
        }
        $status = LicenseService::effectiveStatus(array_merge($license, [
            'license_type' => $licenseType,
            'starts_at' => $data['starts_at'],
            'ends_at' => $endsAt,
            'offline_grace_days' => (int) $data['offline_grace_days'],
        ]));
        if (in_array($license['status'], ['suspended', 'cancelled'], true)) {
            $status = $license['status'];
        }

        $currentEntitlement = LicenseService::updateEntitlement($license);
        $entitlement = $currentEntitlement;
        if ($packageChanged) {
            $default = $isInternal
                ? 'included'
                : ($isPerpetualPackage
                    ? (in_array((string) ($package['perpetual_update_entitlement'] ?? ''), LicenseService::UPDATE_ENTITLEMENTS, true)
                        ? (string) $package['perpetual_update_entitlement']
                        : 'included')
                    : 'included');
            // Hak update berbayar yang sudah dibeli tetap dipertahankan.
            $entitlement = ($currentEntitlement === 'paid_upgrade' && !$isInternal) ? 'paid_upgrade' : $default;
        }
        $requestedEntitlement = (string) ($data['update_entitlement'] ?? '');
        if (in_array($requestedEntitlement, LicenseService::UPDATE_ENTITLEMENTS, true)) {
            $entitlement = $requestedEntitlement;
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

        Database::transaction(function () use ($license, $data, $status, $newInstallationId, $endsAt, $licenseType, $package, $packageId, $packageChanged, $entitlement, $currentEntitlement, $price, $billingModel): void {
            $now = date('Y-m-d H:i:s');
            Database::update('licenses', [
                'package_id' => $packageId,
                'type' => $package['distribution'],
                'license_type' => $licenseType,
                'domain' => LicenseService::normalizeInstallationUrl((string) $data['domain']),
                'fingerprint' => $data['fingerprint'] ?: null,
                'starts_at' => $data['starts_at'],
                'ends_at' => $endsAt,
                'offline_grace_days' => max(0, (int) $data['offline_grace_days']),
                'validation_interval_hours' => max(1, (int) $data['validation_interval_hours']),
                'notes' => $data['notes'] ?: null,
                'status' => $status,
                'updated_at' => $now,
            ], 'id = ?', [(int) $license['id']]);

            if ($entitlement !== $currentEntitlement) {
                LicenseService::setUpdateEntitlement(
                    (int) $license['id'],
                    $entitlement,
                    $packageChanged ? 'package_change' : 'manual',
                    $packageChanged ? 'Sinkron dengan paket ' . $package['name'] : 'Diubah dari halaman lisensi.',
                    Auth::id()
                );
            }

            $installationUpdate = [
                'domain' => LicenseService::normalizeInstallationUrl((string) $data['domain']),
                'fingerprint' => $data['fingerprint'] ?: null,
                // Minta SIMAD menarik konfigurasi bertanda tangan terbaru pada
                // sinkronisasi berikutnya setelah URL/identitas diubah.
                'feature_sync_requested_at' => $now,
                'updated_at' => $now,
            ];
            if ($newInstallationId !== '' && empty($license['activated_at'])) {
                $installationUpdate['installation_id'] = $newInstallationId;
            }
            Database::update('installations', $installationUpdate, 'id = ?', [(int) $license['installation_id']]);

            // Jaga agar langganan yang tertaut tidak tertinggal di paket lama.
            if ($packageChanged) {
                $linked = Database::fetchAll(
                    'SELECT id, package_id FROM subscriptions WHERE license_id = ? AND deleted_at IS NULL',
                    [(int) $license['id']]
                );
                foreach ($linked as $subscription) {
                    Database::update('subscriptions', [
                        'package_id' => $packageId,
                        'billing_model' => $billingModel,
                        'price' => $price,
                        'total_amount' => $price,
                        'ends_at' => $endsAt,
                        'updated_at' => $now,
                    ], 'id = ?', [(int) $subscription['id']]);
                    Database::insert('subscription_histories', [
                        'subscription_id' => (int) $subscription['id'],
                        'license_id' => (int) $license['id'],
                        'action' => 'package_changed',
                        'from_package_id' => (int) $subscription['package_id'],
                        'to_package_id' => $packageId,
                        'old_ends_at' => $license['ends_at'],
                        'new_ends_at' => $endsAt,
                        'amount' => $price,
                        'notes' => 'Paket lisensi diubah dari halaman lisensi.',
                        'admin_id' => Auth::id(),
                        'created_at' => $now,
                    ]);
                }
            }
        });

        if (in_array($licenseType, ['perpetual', 'internal'], true)) {
            // Token perpetual memuat paket/tipe. Terbitkan ulang setelah paket berubah.
            try {
                LicenseService::issuePerpetualToken((int) $license['id'], Auth::id());
            } catch (\Throwable $e) {
                error_log('Perpetual token refresh after license edit failed: ' . $e->getMessage());
            }
        }

        $this->audit('license.updated', 'license', $id, 'Lisensi diperbarui: ' . $license['license_number'], [
            'package_id' => $packageId,
            'package_changed' => $packageChanged,
            'update_entitlement' => $entitlement,
        ]);
        flash('success', 'Perubahan Disimpan', $packageChanged
            ? 'Paket lisensi, masa berlaku, dan hak update sudah disinkronkan.'
            : 'Konfigurasi lisensi diperbarui.');
        redirect('/licenses/' . $id);
    }

    /**
     * Cabut fitur khusus pelanggan dari lisensi ini. Fitur tetap ada di
     * katalog dan paket lain, hanya berhenti berlaku untuk lisensi ini.
     */
    public function revokeFeature(string $id, string $grantId): void
    {
        $this->authorize('licenses.manage');
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$license) $this->abort(404, 'Lisensi tidak ditemukan.');
        try {
            $grant = LicenseService::revokeFeature((int) $id, (int) $grantId, Auth::id());
            $feature = Database::fetch('SELECT code, name FROM features WHERE id = ?', [(int) $grant['feature_id']]);
        } catch (\RuntimeException $e) {
            flash('error', 'Fitur Gagal Dicabut', $e->getMessage());
            redirect('/licenses/' . $id);
        }
        $this->audit('license.feature_revoked', 'license', $id, 'Fitur khusus dicabut: ' . ($feature['code'] ?? '-'), [
            'feature_id' => (int) ($grant['feature_id'] ?? 0),
            'grant_id' => (int) $grantId,
        ]);
        flash('success', 'Fitur Khusus Dicabut', ($feature['name'] ?? 'Fitur') . ' tidak lagi aktif untuk lisensi ini.');
        redirect('/licenses/' . $id);
    }

    public function updateEntitlement(string $id): void
    {
        $this->authorize('licenses.manage');
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$license) $this->abort(404, 'Lisensi tidak ditemukan.');
        $entitlement = (string) $this->request->input('update_entitlement', '');
        try {
            LicenseService::setUpdateEntitlement((int) $id, $entitlement, 'manual', 'Diubah dari halaman lisensi.', Auth::id());
            $fresh = Database::fetch('SELECT * FROM licenses WHERE id = ?', [(int) $id]);
            if ($fresh && LicenseService::isPerpetual($fresh)) {
                LicenseService::issuePerpetualToken((int) $id, Auth::id());
            }
        } catch (\RuntimeException $e) {
            flash('error', 'Hak Update Gagal Diubah', $e->getMessage());
            redirect('/licenses/' . $id);
        }
        $this->audit('license.update_entitlement', 'license', $id, 'Hak update menjadi ' . $entitlement);
        flash('success', 'Hak Update Disimpan', 'Entitlement update lisensi diperbarui dan dicatat pada riwayat.');
        redirect('/licenses/' . $id);
    }

    public function issueToken(string $id): void
    {
        $this->authorize('licenses.manage');
        try {
            $result = LicenseService::issuePerpetualToken((int) $id, Auth::id());
        } catch (\RuntimeException $e) {
            flash('error', 'Token Perpetual Gagal', $e->getMessage());
            redirect('/licenses/' . $id);
        }
        $_SESSION['license_perpetual_token'][(int) $id] = $result['token'];
        $this->audit('license.perpetual_token_issued', 'license', $id, 'Token perpetual ditandatangani ulang');
        flash('success', 'Token Perpetual Dibuat', 'Token ditandatangani Ed25519 dan dapat diverifikasi offline oleh SIMAD.');
        redirect('/licenses/' . $id);
    }

    public function upgradePerpetual(string $id): void
    {
        $this->authorize('licenses.manage');
        $data = $this->validateOrBack([
            'to_version' => 'required|max:30',
            'amount' => 'nullable|numeric',
            'notes' => 'nullable|max:255',
        ], '/licenses/' . $id);
        try {
            $result = PerpetualUpgradeService::create(
                (int) $id,
                (string) $data['to_version'],
                isset($data['amount']) && $data['amount'] !== '' ? (float) $data['amount'] : null,
                Auth::id(),
                $data['notes'] ?: null
            );
        } catch (\RuntimeException $e) {
            flash('error', 'Upgrade Gagal Diajukan', $e->getMessage());
            redirect('/licenses/' . $id);
        }
        $this->audit('license.perpetual_upgrade_invoiced', 'license', $id, 'Invoice upgrade perpetual ke versi ' . $data['to_version']);
        flash('success', 'Invoice Upgrade Dibuat', 'Hak update diterapkan hanya setelah pembayaran diverifikasi.');
        redirect('/finance/invoices/' . $result['invoice_id']);
    }

    public function regenerateToken(string $id): void
    {
        $this->authorize('licenses.manage');
        try {
            $token = LicenseService::regenerateToken((int) $id);
        } catch (\RuntimeException $e) {
            flash('error', 'Token Gagal Dibuat', $e->getMessage());
            redirect('/licenses/' . $id);
        }
        $_SESSION['license_activation_token'][(int) $id] = $token;
        $this->audit('license.token_regenerated', 'license', $id, 'Token aktivasi lisensi dibuat ulang');
        flash('success', 'Token Aktivasi Baru', 'Token lama tidak berlaku. Token baru hanya ditampilkan sekali.');
        redirect('/licenses/' . $id);
    }

    public function validateNow(string $id): void
    {
        $this->authorize('licenses.validate');
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$license) $this->abort(404, 'Lisensi tidak ditemukan.');
        $installation = Database::fetch('SELECT * FROM installations WHERE id = ?', [(int) $license['installation_id']]);
        if (!$installation) $this->abort(404, 'Instalasi lisensi tidak ditemukan.');
        [$valid, $status, $message] = LicenseService::validateLicense($license, $installation, $this->request->ip());
        $this->audit('license.validated_manual', 'license', $id, 'Validasi manual: ' . $status . ' (' . ($valid ? 'valid' : 'invalid') . ')');
        flash($valid ? 'success' : 'warning', 'Validasi Lisensi', $message);
        redirect('/licenses/' . $id);
    }

    public function extend(string $id): void
    {
        $this->authorize('licenses.manage');
        $data = $this->validateOrBack([
            'ends_at' => 'required|date',
            'reason' => 'nullable|max:255',
        ], '/licenses/' . $id);
        try {
            LicenseService::extend((int) $id, $data['ends_at']);
        } catch (\RuntimeException $e) {
            flash('error', 'Perpanjangan Gagal', $e->getMessage());
            redirect('/licenses/' . $id);
        }
        $this->audit('license.extended', 'license', $id, 'Masa berlaku diperpanjang hingga ' . $data['ends_at'], ['reason' => $data['reason'] ?? null]);
        flash('success', 'Lisensi Diperpanjang', 'Berlaku hingga ' . date_id($data['ends_at']) . '.');
        redirect('/licenses/' . $id);
    }

    public function changeStatus(string $id): void
    {
        $this->authorize('licenses.manage');
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$license) $this->abort(404, 'Lisensi tidak ditemukan.');
        $status = (string) $this->request->input('status', '');
        if (!in_array($status, ['pending', 'active', 'suspended', 'cancelled'], true)) {
            flash('error', 'Status Tidak Valid', 'Status lisensi tidak dikenali.');
            redirect('/licenses/' . $id);
        }
        if ($status === 'active' && $license['activated_at'] === null) {
            flash('error', 'Belum Diaktivasi', 'Lisensi harus diaktivasi dari instalasi menggunakan token sebelum dapat diaktifkan manual.');
            redirect('/licenses/' . $id);
        }
        Database::update('licenses', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $id]);
        if ($status === 'active') {
            LicenseService::syncStatuses();
        }
        $this->audit('license.status_changed', 'license', $id, 'Status lisensi menjadi ' . $status, ['from' => $license['status'], 'to' => $status]);
        flash('success', 'Status Diubah', 'Lisensi sekarang ' . status_label($status) . '.');
        redirect('/licenses/' . $id);
    }

    public function transfer(string $id): void
    {
        $this->authorize('licenses.manage');
        $license = Database::fetch('SELECT * FROM licenses WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$license) $this->abort(404, 'Lisensi tidak ditemukan.');
        $data = $this->validateOrBack([
            'customer_id' => 'required|integer|exists:customers,id',
        ], '/licenses/' . $id);
        $newCustomerId = (int) $data['customer_id'];
        if ($newCustomerId === (int) $license['customer_id']) {
            flash('warning', 'Tidak Ada Perubahan', 'Lisensi sudah dimiliki pelanggan tersebut.');
            redirect('/licenses/' . $id);
        }
        $newCustomer = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [$newCustomerId]);
        if (!$newCustomer) {
            flash('error', 'Pelanggan Tidak Ditemukan', 'Pelanggan tujuan tidak valid.');
            redirect('/licenses/' . $id);
        }
        $oldCustomer = Database::fetch('SELECT name FROM customers WHERE id = ?', [(int) $license['customer_id']]);
        Database::transaction(function () use ($license, $newCustomerId): void {
            $now = date('Y-m-d H:i:s');
            Database::update('licenses', ['customer_id' => $newCustomerId, 'updated_at' => $now], 'id = ?', [(int) $license['id']]);
            Database::update('installations', ['customer_id' => $newCustomerId, 'updated_at' => $now], 'id = ?', [(int) $license['installation_id']]);
            Database::update('subscriptions', ['customer_id' => $newCustomerId, 'updated_at' => $now], 'license_id = ? AND deleted_at IS NULL', [(int) $license['id']]);
        });
        $this->audit('license.transferred', 'license', $id, 'Lisensi dipindahkan dari ' . ($oldCustomer['name'] ?? '-') . ' ke ' . $newCustomer['name'], [
            'from_customer_id' => (int) $license['customer_id'],
            'to_customer_id' => $newCustomerId,
        ]);
        flash('success', 'Lisensi Dipindahkan', 'Lisensi sekarang tercatat untuk ' . $newCustomer['name'] . '.');
        redirect('/licenses/' . $id);
    }
}
