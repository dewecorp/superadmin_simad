<?php use App\Core\Auth; $canManage = Auth::can('promos.manage'); ?>
<?= component('page-header', [
    'title' => 'Promo & Referral',
    'subtitle' => 'Diskon langganan dan insentif referral. Pemakaian promo tercatat pada invoice.',
    'actions' => '<a href="' . e(url('/referrals')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Referral</a>'
        . ($canManage ? '<button type="button" data-modal-open="modal-create-promo" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Promo baru</button>' : ''),
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Promo aktif</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['active'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Total pemakaian</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['usage'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Total diskon</p><p class="mt-1.5 text-lg font-semibold text-slate-900"><?= money($counts['discount']) ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Referral</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['referrals'] ?></p></div>
</div>

<form action="<?= e(url('/promos')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card sm:grid-cols-4">
    <div class="relative sm:col-span-2"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Kode atau nama promo..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"><option value="">Semua status</option><?php foreach (['active','inactive','expired'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> promo</p></div>
    <?php if (empty($promotions)): ?>
        <?= component('empty-state', ['icon' => 'badge-percent', 'title' => 'Belum ada promo', 'message' => 'Buat kode promo untuk diskon langganan.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1000px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Diskon</th><th class="px-4 py-3">Periode</th><th class="px-4 py-3">Kuota</th><th class="px-4 py-3">Pemakaian</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($promotions as $index => $promo): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><span class="rounded-lg bg-slate-100 px-2 py-1 font-mono text-[11px] font-semibold text-slate-700"><?= e($promo['code']) ?></span></td>
                    <td class="px-4 py-3"><p class="max-w-[180px] truncate text-slate-700"><?= e($promo['name']) ?></p><p class="text-[10px] text-slate-400"><?= e($promo['package_name'] ?: 'Semua paket') ?><?= $promo['eligible_type'] ? ' · ' . ($promo['eligible_type'] === 'foundation' ? 'Yayasan' : 'Madrasah') : '' ?></p></td>
                    <td class="px-4 py-3 text-slate-700"><?= $promo['discount_type'] === 'percent' ? (float) $promo['discount_value'] . '%' : money($promo['discount_value']) ?><?php if ((float) $promo['min_amount'] > 0): ?><p class="text-[10px] text-slate-400">min <?= money($promo['min_amount']) ?></p><?php endif; ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($promo['starts_at'] ? date_id($promo['starts_at']) : '—') ?> – <?= e($promo['ends_at'] ? date_id($promo['ends_at']) : '—') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= $promo['quota'] !== null ? (int) $promo['quota'] : '∞' ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= (int) $promo['usage_count'] ?>x<p class="text-[10px] text-slate-400"><?= money($promo['discount_total']) ?></p></td>
                    <td class="px-4 py-3"><?= badge($promo['status']) ?></td>
                    <td class="px-4 py-3">
                        <?php if ($canManage): ?>
                        <div class="flex items-center justify-end gap-1">
                            <button type="button" data-modal-open="modal-edit-promo-<?= (int) $promo['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Edit"><i data-lucide="pencil" class="h-4 w-4"></i></button>
                            <form action="<?= e(url('/promos/' . $promo['id'] . '/delete')) ?>" method="post" data-confirm="Nonaktifkan promo <?= e($promo['code']) ?>? Riwayat pemakaian tetap tersimpan." data-confirm-title="Nonaktifkan Promo"><?= csrf_field() ?><button class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Nonaktifkan"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form>
                        </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-create-promo',
    'title' => 'Promo Baru',
    'description' => 'Diskon diterapkan saat invoice langganan dibuat.',
    'size' => 'max-w-2xl',
    'content' => App\Core\View::capture('promos/_form', ['action' => url('/promos'), 'formId' => 'promo-form', 'packages' => $packages]),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="promo-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan promo</button>',
]) ?>
<?php foreach ($promotions as $promo): ?>
<?= component('modal', [
    'id' => 'modal-edit-promo-' . (int) $promo['id'],
    'title' => 'Edit Promo',
    'description' => $promo['code'],
    'size' => 'max-w-2xl',
    'content' => App\Core\View::capture('promos/_form', ['action' => url('/promos/' . $promo['id'] . '/update'), 'formId' => 'promo-form-' . (int) $promo['id'], 'promo' => $promo, 'packages' => $packages]),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="promo-form-' . (int) $promo['id'] . '" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan perubahan</button>',
]) ?>
<?php endforeach; ?>
<?php endif; ?>
