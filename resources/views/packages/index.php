<?php use App\Core\Auth; $canManage = Auth::can('products.manage'); ?>
<?= component('page-header', [
    'title' => 'Paket Langganan',
    'subtitle' => 'Harga, durasi, batas, dan fasilitas paket dapat diubah tanpa mengubah kode.',
    'actions' => '<a href="' . e(url('/products')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Produk</a>'
        . '<a href="' . e(url('/packages/export?format=xlsx')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"><i data-lucide="file-spreadsheet" class="mr-1.5 inline h-4 w-4"></i>Ekspor Excel</a>'
        . '<a href="' . e(url('/packages/print')) . '" target="_blank" rel="noopener" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"><i data-lucide="printer" class="mr-1.5 inline h-4 w-4"></i>Ekspor PDF</a>'
        . ($canManage ? '<button type="button" data-modal-open="modal-create-package" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Tambah paket</button>' : ''),
]) ?>

<form action="<?= e(url('/packages')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card sm:grid-cols-5">
    <div class="relative sm:col-span-2"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nama atau kode paket..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="distribution" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"><option value="">Semua distribusi</option><option value="cloud" <?= selected($distribution, 'cloud') ?>>Cloud</option><option value="self_hosted" <?= selected($distribution, 'self_hosted') ?>>Self-Hosted</option></select>
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"><option value="">Semua status</option><option value="draft" <?= selected($status, 'draft') ?>>Draf</option><option value="active" <?= selected($status, 'active') ?>>Aktif</option><option value="inactive" <?= selected($status, 'inactive') ?>>Tidak Aktif</option></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700">Reset</button>
</form>

<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
    <?php if (empty($packages)): ?>
        <div class="md:col-span-2 xl:col-span-3 rounded-2xl border border-slate-200 bg-white shadow-card"><?= component('empty-state', ['icon' => 'package-open', 'title' => 'Belum ada paket', 'message' => 'Buat paket dan atur harga sebelum menerbitkan lisensi.']) ?></div>
    <?php else: foreach ($packages as $package): ?>
        <?php $pkFeatures = $features[(int) $package['id']] ?? []; $isPerpetual = ($package['sale_model'] ?? 'subscription') === 'perpetual'; ?>
        <section class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
            <div class="flex items-start justify-between gap-2">
                <div><h2 class="text-sm font-semibold text-slate-900"><?= e($package['name']) ?></h2><p class="mt-0.5 text-[10px] text-slate-400"><?= e($package['product_name']) ?> · <?= e($package['code']) ?></p></div>
                <div class="flex shrink-0 flex-col items-end gap-1">
                    <span class="rounded-full px-2.5 py-1 text-[10px] font-medium ring-1 ring-inset <?= $isPerpetual ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-sky-50 text-sky-700 ring-sky-600/20' ?>"><?= $isPerpetual ? 'Jual putus' : 'Langganan' ?></span>
                    <?= badge($package['status']) ?>
                </div>
            </div>
            <div class="mt-4">
                <?php if ($isPerpetual): ?>
                    <?php if ((float) $package['regular_price'] > 0): ?>
                        <p class="text-2xl font-semibold tracking-tight text-slate-900"><?= money($package['regular_price']) ?><span class="text-xs font-normal text-slate-400"> sekali bayar / lifetime</span></p>
                        <?php if ((float) $package['promo_price'] > 0 && (float) $package['promo_price'] < (float) $package['regular_price']): ?><p class="text-[11px] text-emerald-700">Promo <?= money($package['promo_price']) ?></p><?php endif; ?>
                    <?php else: ?>
                        <p class="rounded-lg bg-amber-50 px-2.5 py-2 text-xs font-medium text-amber-800">Harga jual putus belum diatur</p>
                    <?php endif; ?>
                <?php elseif ((float) $package['regular_price'] > 0): ?>
                    <p class="text-2xl font-semibold tracking-tight text-slate-900"><?= money($package['regular_price']) ?><span class="text-xs font-normal text-slate-400"> / <?= (int) $package['duration_days'] ?> hari</span></p>
                    <?php if ((float) $package['promo_price'] > 0 && (float) $package['promo_price'] < (float) $package['regular_price']): ?><p class="text-[11px] text-emerald-700">Promo <?= money($package['promo_price']) ?></p><?php endif; ?>
                <?php else: ?>
                    <p class="rounded-lg bg-amber-50 px-2.5 py-2 text-xs font-medium text-amber-800">Harga belum diatur</p>
                <?php endif; ?>
                <?php if ((float) ($package['update_upgrade_price'] ?? 0) > 0): ?><p class="mt-1 text-[10px] text-slate-400">Harga per tahun <?= money($package['update_upgrade_price']) ?></p><?php endif; ?>
            </div>
            <div class="mt-3 grid grid-cols-3 gap-1.5 text-center text-[10px] text-slate-500">
                <div class="rounded-lg bg-slate-50 p-2"><p class="font-semibold text-slate-800"><?= $package['institution_limit'] ? (int) $package['institution_limit'] : '∞' ?></p>Lembaga</div>
                <div class="rounded-lg bg-slate-50 p-2"><p class="font-semibold text-slate-800"><?= $package['user_limit'] ? (int) $package['user_limit'] : '∞' ?></p>Pengguna</div>
                <div class="rounded-lg bg-slate-50 p-2"><p class="font-semibold text-slate-800"><?= $package['storage_limit_gb'] ? (int) $package['storage_limit_gb'] . ' GB' : '∞' ?></p>Penyimpanan</div>
            </div>
            <?php if (!empty($pkFeatures)): ?>
                <ul class="mt-4 space-y-1.5 text-[11px] text-slate-600">
                    <?php foreach (array_slice($pkFeatures, 0, 5) as $feature): ?><li class="flex gap-2"><i data-lucide="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-600"></i><span><?= e($feature) ?></span></li><?php endforeach; ?>
                    <?php if (count($pkFeatures) > 5): ?><li class="text-slate-400">+<?= count($pkFeatures) - 5 ?> fasilitas lain</li><?php endif; ?>
                </ul>
            <?php endif; ?>
            <div class="mt-auto flex items-center justify-between border-t border-slate-100 pt-3 text-[11px]">
                <span class="text-slate-400"><?= (int) $package['active_licenses'] ?> lisensi aktif</span>
                <?php if ($canManage): ?>
                <div class="flex gap-1">
                    <button type="button" data-modal-open="modal-edit-package-<?= (int) $package['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Edit"><i data-lucide="pencil" class="h-4 w-4"></i></button>
                    <?php if ((int) $package['active_licenses'] === 0): ?>
                    <form action="<?= e(url('/packages/' . $package['id'] . '/delete')) ?>" method="post" data-confirm="Hapus paket ini? Paket yang sudah dipakai tidak dapat dihapus." data-confirm-title="Hapus Paket"><?= csrf_field() ?><button class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Hapus"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; endif; ?>
</div>

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-create-package',
    'title' => 'Tambah Paket',
    'size' => 'max-w-3xl',
    'content' => App\Core\View::capture('packages/_form', ['products' => $products, 'featureGroups' => $featureGroups, 'formId' => 'package-form-create']),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="package-form-create" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
]) ?>
<?php foreach ($packages as $package): ?>
    <?= component('modal', [
        'id' => 'modal-edit-package-' . (int) $package['id'],
        'title' => 'Edit Paket',
        'description' => $package['code'],
        'size' => 'max-w-3xl',
        'content' => App\Core\View::capture('packages/_form', [
            'package' => $package,
            'products' => $products,
            'features' => $features[(int) $package['id']] ?? [],
            'featureGroups' => $featureGroups,
            'featureCodes' => $featureCodes[(int) $package['id']] ?? [],
            'action' => url('/packages/' . $package['id'] . '/update'),
            'formId' => 'package-form-edit-' . (int) $package['id'],
        ]),
        'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="package-form-edit-' . (int) $package['id'] . '" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
    ]) ?>
<?php endforeach; ?>
<?php endif; ?>
