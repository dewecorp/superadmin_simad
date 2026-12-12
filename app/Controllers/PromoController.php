<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\NotificationService;

final class PromoController extends Controller
{
    public function index(): void
    {
        $this->authorize('promos.view');
        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $page = max(1, (int) $this->request->query('page', 1));

        $where = ['p.deleted_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(p.code LIKE ? OR p.name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like);
        }
        if (in_array($status, ['active', 'inactive', 'expired'], true)) {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);
        $join = 'FROM promotions p LEFT JOIN packages pk ON pk.id = p.package_id';
        $total = (int) Database::value("SELECT COUNT(*) {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 20);
        $promotions = Database::fetchAll(
            "SELECT p.*, pk.name AS package_name,
                    (SELECT COUNT(*) FROM promotion_usages pu WHERE pu.promotion_id = p.id) AS usage_count,
                    (SELECT COALESCE(SUM(discount_amount),0) FROM promotion_usages pu WHERE pu.promotion_id = p.id) AS discount_total
             {$join} WHERE {$whereSql} ORDER BY p.created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $packages = Database::fetchAll("SELECT p.id, p.name, pr.name AS product_name FROM packages p JOIN products pr ON pr.id = p.product_id WHERE p.deleted_at IS NULL AND p.is_addon = 0 ORDER BY pr.name, p.sort_order");
        $counts = [
            'active' => (int) Database::value("SELECT COUNT(*) FROM promotions WHERE deleted_at IS NULL AND status = 'active'"),
            'usage' => (int) Database::value('SELECT COUNT(*) FROM promotion_usages'),
            'discount' => (float) Database::value('SELECT COALESCE(SUM(discount_amount),0) FROM promotion_usages'),
            'referrals' => (int) Database::value('SELECT COUNT(*) FROM referrals'),
        ];

        $this->view('promos/index', [
            'title' => 'Promo & Referral',
            'promotions' => $promotions,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'packages' => $packages,
            'counts' => $counts,
            'breadcrumbs' => [['label' => 'Promo & Referral']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('promos.manage');
        $data = $this->validateOrBack([
            'code' => 'required|max:60|unique:promotions,code',
            'name' => 'required|max:150',
            'discount_type' => 'required|in:percent,fixed',
            'discount_value' => 'required|numeric',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date',
            'quota' => 'nullable|integer',
            'package_id' => 'nullable|integer',
            'min_amount' => 'nullable|numeric',
            'eligible_type' => 'nullable|in:institution,foundation',
            'status' => 'required|in:active,inactive',
            'notes' => 'nullable',
        ], '/promos');
        $code = strtoupper(trim((string) $data['code']));
        $value = (float) $data['discount_value'];
        if ($data['discount_type'] === 'percent' && ($value <= 0 || $value > 100)) {
            flash('error', 'Nilai Diskon Tidak Valid', 'Diskon persen harus antara 1 dan 100.');
            redirect('/promos');
        }
        if ($data['discount_type'] === 'fixed' && $value <= 0) {
            flash('error', 'Nilai Diskon Tidak Valid', 'Diskon nominal harus lebih dari nol.');
            redirect('/promos');
        }
        try {
            $id = Database::insert('promotions', [
                'code' => $code,
                'name' => $data['name'],
                'discount_type' => $data['discount_type'],
                'discount_value' => $value,
                'starts_at' => $data['starts_at'] ?: null,
                'ends_at' => $data['ends_at'] ?: null,
                'quota' => $data['quota'] !== null && $data['quota'] !== '' ? (int) $data['quota'] : null,
                'used_count' => 0,
                'package_id' => (int) ($data['package_id'] ?? 0) > 0 ? (int) $data['package_id'] : null,
                'min_amount' => (float) ($data['min_amount'] ?? 0),
                'eligible_type' => $data['eligible_type'] ?: null,
                'status' => $data['status'],
                'notes' => $data['notes'] ?: null,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            flash('error', 'Promo Gagal Dibuat', $e->getMessage());
            redirect('/promos');
        }
        $this->audit('promotion.created', 'promotion', (string) $id, 'Promo ' . $code . ' dibuat');
        flash('success', 'Promo Dibuat', 'Kode promo dapat digunakan pada invoice langganan berikutnya.');
        redirect('/promos');
    }

    public function update(string $id): void
    {
        $this->authorize('promos.manage');
        $promo = Database::fetch('SELECT * FROM promotions WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$promo) $this->abort(404, 'Promo tidak ditemukan.');
        $data = $this->validateOrBack([
            'name' => 'required|max:150',
            'discount_type' => 'required|in:percent,fixed',
            'discount_value' => 'required|numeric',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date',
            'quota' => 'nullable|integer',
            'package_id' => 'nullable|integer',
            'min_amount' => 'nullable|numeric',
            'eligible_type' => 'nullable|in:institution,foundation',
            'status' => 'required|in:active,inactive',
            'notes' => 'nullable',
        ], '/promos');
        $value = (float) $data['discount_value'];
        if ($data['discount_type'] === 'percent' && ($value <= 0 || $value > 100)) {
            flash('error', 'Nilai Diskon Tidak Valid', 'Diskon persen harus antara 1 dan 100.');
            redirect('/promos');
        }
        Database::update('promotions', [
            'name' => $data['name'],
            'discount_type' => $data['discount_type'],
            'discount_value' => $value,
            'starts_at' => $data['starts_at'] ?: null,
            'ends_at' => $data['ends_at'] ?: null,
            'quota' => $data['quota'] !== null && $data['quota'] !== '' ? (int) $data['quota'] : null,
            'package_id' => (int) ($data['package_id'] ?? 0) > 0 ? (int) $data['package_id'] : null,
            'min_amount' => (float) ($data['min_amount'] ?? 0),
            'eligible_type' => $data['eligible_type'] ?: null,
            'status' => $data['status'],
            'notes' => $data['notes'] ?: null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $id]);
        $this->audit('promotion.updated', 'promotion', $id, 'Promo ' . $promo['code'] . ' diperbarui');
        flash('success', 'Promo Diperbarui', 'Perubahan promo disimpan.');
        redirect('/promos');
    }

    public function destroy(string $id): void
    {
        $this->authorize('promos.manage');
        $promo = Database::fetch('SELECT * FROM promotions WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$promo) $this->abort(404, 'Promo tidak ditemukan.');
        Database::update('promotions', ['status' => 'inactive', 'deleted_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $id]);
        $this->audit('promotion.deleted', 'promotion', $id, 'Promo ' . $promo['code'] . ' dinonaktifkan');
        flash('success', 'Promo Dinonaktifkan', 'Riwayat pemakaian tetap tersimpan.');
        redirect('/promos');
    }

    public function referrals(): void
    {
        $this->authorize('promos.view');
        $q = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $page = max(1, (int) $this->request->query('page', 1));
        $where = ['1 = 1'];
        $params = [];
        if ($q !== '') {
            $where[] = '(r.code LIKE ? OR c.name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like);
        }
        if (in_array($status, ['pending', 'converted', 'rewarded', 'cancelled'], true)) {
            $where[] = 'r.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);
        $join = 'FROM referrals r JOIN customers c ON c.id = r.referrer_customer_id LEFT JOIN customers rc ON rc.id = r.referred_customer_id';
        $total = (int) Database::value("SELECT COUNT(*) {$join} WHERE {$whereSql}", $params);
        $meta = $this->paginate($total, $page, 20);
        $referrals = Database::fetchAll(
            "SELECT r.*, c.name AS referrer_name, c.customer_number AS referrer_number, rc.name AS referred_name, rc.customer_number AS referred_number
             {$join} WHERE {$whereSql} ORDER BY r.created_at DESC LIMIT {$meta['per_page']} OFFSET {$meta['offset']}",
            $params
        );
        $customers = Database::fetchAll('SELECT id, name, customer_number FROM customers WHERE deleted_at IS NULL ORDER BY name');
        $counts = [
            'pending' => (int) Database::value("SELECT COUNT(*) FROM referrals WHERE status = 'pending'"),
            'converted' => (int) Database::value("SELECT COUNT(*) FROM referrals WHERE status IN ('converted','rewarded')"),
            'incentive' => (float) Database::value("SELECT COALESCE(SUM(CASE WHEN incentive_type = 'fixed' THEN incentive_value ELSE 0 END),0) FROM referrals WHERE status IN ('converted','rewarded')"),
        ];
        $this->view('promos/referrals', [
            'title' => 'Referral',
            'referrals' => $referrals,
            'meta' => $meta,
            'q' => $q,
            'status' => $status,
            'customers' => $customers,
            'counts' => $counts,
            'breadcrumbs' => [['label' => 'Promo & Referral', 'url' => url('/promos')], ['label' => 'Referral']],
        ]);
    }

    public function storeReferral(): void
    {
        $this->authorize('promos.manage');
        $data = $this->validateOrBack([
            'referrer_customer_id' => 'required|integer|exists:customers,id',
            'incentive_type' => 'required|in:fixed,percent',
            'incentive_value' => 'required|numeric',
            'reward_notes' => 'nullable',
        ], '/referrals');
        do {
            $code = 'REF-' . strtoupper(bin2hex(random_bytes(4)));
        } while (Database::fetch('SELECT 1 FROM referrals WHERE code = ?', [$code]));
        $id = Database::insert('referrals', [
            'code' => $code,
            'referrer_customer_id' => (int) $data['referrer_customer_id'],
            'referred_customer_id' => null,
            'status' => 'pending',
            'incentive_type' => $data['incentive_type'],
            'incentive_value' => (float) $data['incentive_value'],
            'reward_notes' => $data['reward_notes'] ?: null,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->audit('referral.created', 'referral', (string) $id, 'Kode referral ' . $code . ' dibuat');
        flash('success', 'Referral Dibuat', 'Kode referral: ' . $code);
        redirect('/referrals');
    }

    public function convertReferral(string $id): void
    {
        $this->authorize('promos.manage');
        $referral = Database::fetch('SELECT * FROM referrals WHERE id = ?', [(int) $id]);
        if (!$referral) $this->abort(404, 'Referral tidak ditemukan.');
        if ($referral['status'] !== 'pending') {
            flash('warning', 'Sudah Diproses', 'Referral ini sudah dikonversi.');
            redirect('/referrals');
        }
        $data = $this->validateOrBack([
            'referred_customer_id' => 'required|integer|exists:customers,id',
        ], '/referrals');
        if ((int) $data['referred_customer_id'] === (int) $referral['referrer_customer_id']) {
            flash('error', 'Pelanggan Tidak Valid', 'Pelanggan yang direferensikan harus berbeda dari pereferensi.');
            redirect('/referrals');
        }
        $referred = Database::fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $data['referred_customer_id']]);
        if (!$referred) {
            flash('error', 'Pelanggan Tidak Ditemukan', 'Pelanggan yang direferensikan tidak valid.');
            redirect('/referrals');
        }
        Database::update('referrals', [
            'referred_customer_id' => (int) $referred['id'],
            'status' => 'converted',
            'converted_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $id]);
        NotificationService::customer((int) $referral['referrer_customer_id'], 'referral', 'Referral berhasil dikonversi', 'Pelanggan ' . $referred['name'] . ' tercatat sebagai hasil referral Anda.', '/referrals');
        $this->audit('referral.converted', 'referral', $id, 'Referral dikonversi untuk ' . $referred['name']);
        flash('success', 'Referral Dikonversi', 'Insentif dapat diberikan sesuai kebijakan.');
        redirect('/referrals');
    }
}
