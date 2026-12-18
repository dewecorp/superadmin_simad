<?php use App\Core\Auth; $canManage = Auth::can('promos.manage'); ?>
<?= component('page-header', [
    'title' => 'Referral',
    'subtitle' => 'Kode referral per pelanggan. Konversi dicatat setelah pelanggan baru bergabung.',
    'actions' => '<a href="' . e(url('/promos')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Promo</a>'
        . ($canManage ? '<button type="button" data-modal-open="modal-create-referral" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Buat referral</button>' : ''),
]) ?>

<div class="mb-4 grid grid-cols-3 gap-3">
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Menunggu</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $counts['pending'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Terkonversi</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['converted'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Insentif tetap</p><p class="mt-1.5 text-lg font-semibold text-slate-900"><?= money($counts['incentive']) ?></p></div>
</div>

<form action="<?= e(url('/referrals')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card sm:grid-cols-4">
    <div class="relative sm:col-span-2"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Kode referral atau pelanggan..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"><option value="">Semua status</option><?php foreach (['pending','converted','rewarded','cancelled'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> referral</p></div>
    <?php if (empty($referrals)): ?>
        <?= component('empty-state', ['icon' => 'share-2', 'title' => 'Belum ada referral', 'message' => 'Buat kode referral untuk pelanggan yang mengajak madrasah lain.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[950px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Pereferensi</th><th class="px-4 py-3">Direferensikan</th><th class="px-4 py-3">Insentif</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Dibuat</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($referrals as $index => $referral): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><span class="rounded-lg bg-slate-100 px-2 py-1 font-mono text-[11px] font-semibold text-slate-700"><?= e($referral['code']) ?></span></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $referral['referrer_customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($referral['referrer_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($referral['referrer_number']) ?></p></td>
                    <td class="px-4 py-3"><?php if ($referral['referred_customer_id']): ?><a href="<?= e(url('/customers/' . $referral['referred_customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($referral['referred_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($referral['referred_number']) ?></p><?php else: ?><span class="text-slate-400">Belum ada</span><?php endif; ?></td>
                    <td class="px-4 py-3 text-slate-600"><?= $referral['incentive_type'] === 'percent' ? (float) $referral['incentive_value'] . '%' : money($referral['incentive_value']) ?></td>
                    <td class="px-4 py-3"><?= badge($referral['status']) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e(date_id($referral['created_at'])) ?></td>
                    <td class="px-4 py-3 text-right">
                        <?php if ($canManage && $referral['status'] === 'pending'): ?><button type="button" data-modal-open="modal-convert-referral-<?= (int) $referral['id'] ?>" class="rounded-lg bg-emerald-50 px-2.5 py-1.5 text-[10px] font-semibold text-emerald-700 hover:bg-emerald-100">Konversi</button><?php endif; ?>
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
    'id' => 'modal-create-referral',
    'title' => 'Buat Kode Referral',
    'description' => 'Kode unik dibuat otomatis. Bagikan ke pelanggan pereferensi.',
    'content' => '<form id="referral-form" action="' . e(url('/referrals')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div><label for="ref-customer" class="mb-1.5 block text-xs font-medium text-slate-700">Pelanggan pereferensi <span class="text-rose-500">*</span></label><select id="ref-customer" name="referrer_customer_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="">Pilih pelanggan</option>'
        . implode('', array_map(static fn ($customer) => '<option value="' . (int) $customer['id'] . '">' . e($customer['name']) . ' — ' . e($customer['customer_number']) . '</option>', $customers)) . '</select></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="ref-type" class="mb-1.5 block text-xs font-medium text-slate-700">Jenis insentif</label><select id="ref-type" name="incentive_type" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="fixed">Nominal</option><option value="percent">Persen</option></select></div>'
        . '<div><label for="ref-value" class="mb-1.5 block text-xs font-medium text-slate-700">Nilai <span class="text-rose-500">*</span></label><input id="ref-value" name="incentive_value" type="number" min="0" step="1" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div><label for="ref-notes" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan hadiah</label><textarea id="ref-notes" name="reward_notes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="referral-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Buat referral</button>',
]) ?>
<?php foreach ($referrals as $referral): if ($referral['status'] !== 'pending') continue; ?>
<?= component('modal', [
    'id' => 'modal-convert-referral-' . (int) $referral['id'],
    'title' => 'Konversi Referral',
    'description' => $referral['code'],
    'content' => '<form id="convert-referral-' . (int) $referral['id'] . '" action="' . e(url('/referrals/' . $referral['id'] . '/convert')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div><label for="referred-' . (int) $referral['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Pelanggan baru</label><select id="referred-' . (int) $referral['id'] . '" name="referred_customer_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="">Pilih pelanggan</option>'
        . implode('', array_map(static fn ($customer) => '<option value="' . (int) $customer['id'] . '" ' . ((int) $customer['id'] === (int) $referral['referrer_customer_id'] ? 'disabled' : '') . '>' . e($customer['name']) . ' — ' . e($customer['customer_number']) . '</option>', $customers)) . '</select></div>'
        . '<p class="rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">Pastikan pelanggan baru memang berasal dari referral ini. Konversi dicatat permanen.</p></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="convert-referral-' . (int) $referral['id'] . '" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white">Konversi</button>',
]) ?>
<?php endforeach; ?>
<?php endif; ?>
