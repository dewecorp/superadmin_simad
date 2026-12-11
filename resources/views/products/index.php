<?php use App\Core\Auth; $canManage = Auth::can('products.manage'); ?>
<?= component('page-header', [
    'title' => 'Produk & Paket',
    'subtitle' => 'Distribusi SIMAD Cloud dan Self-Hosted beserta konfigurasi paket.',
    'actions' => '<a href="' . e(url('/packages')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Kelola paket</a>' . ($canManage ? '<button type="button" data-modal-open="modal-create-product" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Tambah produk</button>' : ''),
]) ?>

<div class="grid gap-4 md:grid-cols-2">
    <?php if (empty($products)): ?>
        <div class="md:col-span-2 rounded-2xl border border-slate-200 bg-white shadow-card"><?= component('empty-state', ['icon' => 'package', 'title' => 'Belum ada produk', 'message' => 'Tambahkan SIMAD Cloud atau Self-Hosted.']) ?></div>
    <?php else: foreach ($products as $product): ?>
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <div class="grid h-11 w-11 place-items-center rounded-xl <?= $product['distribution'] === 'cloud' ? 'bg-emerald-50 text-emerald-700' : 'bg-navy-50 text-navy-800' ?>"><i data-lucide="<?= $product['distribution'] === 'cloud' ? 'cloud' : 'server' ?>" class="h-5 w-5"></i></div>
                    <div><h2 class="text-sm font-semibold text-slate-900"><?= e($product['name']) ?></h2><p class="text-[10px] text-slate-400"><?= e($product['slug']) ?> · <?= $product['distribution'] === 'cloud' ? 'Cloud' : 'Self-Hosted' ?></p></div>
                </div>
                <?= badge($product['status']) ?>
            </div>
            <p class="mt-3 text-xs leading-relaxed text-slate-500"><?= e($product['description'] ?: 'Belum ada deskripsi.') ?></p>
            <div class="mt-4 flex items-center gap-3 text-[11px] text-slate-500">
                <span class="rounded-lg bg-slate-50 px-2.5 py-1.5"><strong class="text-slate-800"><?= (int) $product['package_count'] ?></strong> paket</span>
                <span class="rounded-lg bg-slate-50 px-2.5 py-1.5"><strong class="text-slate-800"><?= (int) $product['active_packages'] ?></strong> aktif</span>
                <?php if ($canManage): ?>
                    <div class="ml-auto flex gap-1">
                        <button type="button" data-modal-open="modal-edit-product-<?= (int) $product['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Edit"><i data-lucide="pencil" class="h-4 w-4"></i></button>
                        <?php if ((int) $product['package_count'] === 0): ?>
                        <form action="<?= e(url('/products/' . $product['id'] . '/delete')) ?>" method="post" data-confirm="Hapus produk ini?" data-confirm-title="Hapus Produk"><?= csrf_field() ?><button class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Hapus"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; endif; ?>
</div>

<div class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
    <div class="flex items-center justify-between"><div><h2 class="text-sm font-semibold text-slate-900">Paket tersedia</h2><p class="text-[11px] text-slate-400">Harga & fasilitas dikelola dari menu paket.</p></div><a href="<?= e(url('/packages')) ?>" class="text-xs font-medium text-navy-700 hover:underline">Lihat semua</a></div>
    <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <?php
        $packages = App\Core\Database::fetchAll('SELECT p.*, pr.name AS product_name FROM packages p JOIN products pr ON pr.id = p.product_id WHERE p.deleted_at IS NULL ORDER BY p.distribution, p.sort_order LIMIT 6');
        foreach ($packages as $package): ?>
            <a href="<?= e(url('/packages')) ?>" class="rounded-xl border border-slate-100 p-3.5 hover:border-slate-200 hover:bg-slate-50">
                <div class="flex items-center justify-between gap-2"><p class="text-xs font-semibold text-slate-800"><?= e($package['name']) ?></p><?= badge($package['status']) ?></div>
                <p class="mt-1 text-[10px] text-slate-400"><?= e($package['product_name']) ?></p>
                <p class="mt-2 text-sm font-semibold text-slate-900"><?= (float) $package['regular_price'] > 0 ? money($package['regular_price']) : 'Harga belum diatur' ?></p>
            </a>
        <?php endforeach; ?>
        <?php if (!$packages): ?><p class="text-xs text-slate-400">Belum ada paket.</p><?php endif; ?>
    </div>
</div>

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-create-product',
    'title' => 'Tambah Produk',
    'content' => App\Core\View::capture('products/_form', ['formId' => 'product-form-create']),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="product-form-create" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
]) ?>
<?php foreach ($products as $product): ?>
    <?= component('modal', [
        'id' => 'modal-edit-product-' . (int) $product['id'],
        'title' => 'Edit Produk',
        'content' => App\Core\View::capture('products/_form', ['product' => $product, 'action' => url('/products/' . $product['id'] . '/update'), 'formId' => 'product-form-edit-' . (int) $product['id']]),
        'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="product-form-edit-' . (int) $product['id'] . '" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
    ]) ?>
<?php endforeach; ?>
<?php endif; ?>
