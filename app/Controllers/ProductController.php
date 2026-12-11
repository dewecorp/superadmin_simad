<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;

final class ProductController extends Controller
{
    public function index(): void
    {
        $this->authorize('products.view');
        $products = Database::fetchAll(
            'SELECT pr.*, (SELECT COUNT(*) FROM packages p WHERE p.product_id = pr.id AND p.deleted_at IS NULL) AS package_count,
                    (SELECT COUNT(*) FROM packages p WHERE p.product_id = pr.id AND p.deleted_at IS NULL AND p.status = "active") AS active_packages
             FROM products pr ORDER BY pr.sort_order, pr.name'
        );
        $this->view('products/index', [
            'title' => 'Produk & Paket',
            'products' => $products,
            'breadcrumbs' => [['label' => 'Produk & Paket']],
        ]);
    }

    public function store(): void
    {
        $this->authorize('products.manage');
        $data = $this->validateOrBack([
            'name' => 'required|max:150',
            'slug' => 'required|max:150|regex:/^[a-z0-9-]+$/|unique:products,slug',
            'distribution' => 'required|in:cloud,self_hosted',
            'description' => 'nullable',
            'status' => 'required|in:active,inactive',
            'sort_order' => 'nullable|integer',
        ], '/products');
        $id = Database::insert('products', [
            'name' => $data['name'],
            'slug' => strtolower((string) $data['slug']),
            'distribution' => $data['distribution'],
            'description' => $data['description'] ?: null,
            'status' => $data['status'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->audit('product.created', 'product', (string) $id, 'Produk dibuat: ' . $data['name']);
        flash('success', 'Produk Ditambahkan', $data['name'] . ' berhasil disimpan.');
        redirect('/products');
    }

    public function update(string $id): void
    {
        $this->authorize('products.manage');
        $product = Database::fetch('SELECT * FROM products WHERE id = ?', [(int) $id]);
        if (!$product) $this->abort(404, 'Produk tidak ditemukan.');
        $data = $this->validateOrBack([
            'name' => 'required|max:150',
            'slug' => 'required|max:150|regex:/^[a-z0-9-]+$/|unique:products,slug,' . (int) $id,
            'distribution' => 'required|in:cloud,self_hosted',
            'description' => 'nullable',
            'status' => 'required|in:active,inactive',
            'sort_order' => 'nullable|integer',
        ], '/products');
        Database::update('products', [
            'name' => $data['name'],
            'slug' => strtolower((string) $data['slug']),
            'distribution' => $data['distribution'],
            'description' => $data['description'] ?: null,
            'status' => $data['status'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $id]);
        $this->audit('product.updated', 'product', $id, 'Produk diperbarui: ' . $data['name']);
        flash('success', 'Perubahan Disimpan', 'Produk berhasil diperbarui.');
        redirect('/products');
    }

    public function destroy(string $id): void
    {
        $this->authorize('products.manage');
        $product = Database::fetch('SELECT * FROM products WHERE id = ?', [(int) $id]);
        if (!$product) $this->abort(404, 'Produk tidak ditemukan.');
        $packages = (int) Database::value('SELECT COUNT(*) FROM packages WHERE product_id = ? AND deleted_at IS NULL', [(int) $id]);
        if ($packages > 0) {
            flash('error', 'Tidak Dapat Dihapus', 'Hapus atau pindahkan paket terlebih dahulu (' . $packages . ' paket).');
            redirect('/products');
        }
        Database::delete('products', 'id = ?', [(int) $id]);
        $this->audit('product.deleted', 'product', $id, 'Produk dihapus: ' . $product['name']);
        flash('success', 'Produk Dihapus', 'Produk berhasil dihapus.');
        redirect('/products');
    }
}
