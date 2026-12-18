<?php use App\Core\Auth; $canManage = Auth::can('subscriptions.manage'); ?>
<?= component('page-header', [
    'title' => 'Langganan',
    'subtitle' => 'Perpanjangan dan perubahan paket diterapkan setelah pembayaran diverifikasi. Tidak ada penghapusan data otomatis.',
    'actions' => ($canManage ? '<button type="button" data-modal-open="modal-create-subscription" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Buat langganan</button>' : '')
        . '<a href="' . e(url('/finance/invoices')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Invoice</a>',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Aktif</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['active'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Perlu perpanjangan</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $counts['due'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-rose-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Masa tenggang</p><p class="mt-1.5 text-xl font-semibold text-rose-600"><?= (int) $counts['grace'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Draf</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['draft'] ?></p></div>
</div>

<form action="<?= e(url('/subscriptions')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card md:grid-cols-12">
    <div class="relative md:col-span-4"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nomor langganan, pelanggan, paket..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua status</option><?php foreach (['draft','active','renewal_due','grace','expired','stopped'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
    <select name="customer_id" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-4"><option value="">Semua pelanggan</option><?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>" <?= selected($customerFilter, $customer['id']) ?>><?= e($customer['name']) ?></option><?php endforeach; ?></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-2">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> langganan</p></div>
    <?php if (empty($subscriptions)): ?>
        <?= component('empty-state', ['icon' => 'refresh-cw', 'title' => 'Belum ada langganan', 'message' => 'Buat langganan dari paket aktif. Invoice awal akan dibuat otomatis.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1000px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Langganan</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Paket</th><th class="px-4 py-3">Periode</th><th class="px-4 py-3">Nilai</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($subscriptions as $index => $subscription): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><p class="font-medium text-slate-800"><?= e($subscription['subscription_number']) ?></p><p class="text-[10px] text-slate-400"><?= $subscription['license_number'] ? 'Lisensi ' . e($subscription['license_number']) : 'Tanpa lisensi' ?></p></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $subscription['customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($subscription['customer_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($subscription['customer_number']) ?></p></td>
                    <td class="px-4 py-3 text-slate-600"><?= e($subscription['package_name']) ?></td>
                    <td class="px-4 py-3"><p class="text-slate-600"><?= e(date_id($subscription['starts_at'])) ?> – <?= e(date_id($subscription['ends_at'])) ?></p><p class="text-[10px] text-slate-400"><?= $subscription['auto_renew'] ? 'Auto-renew ditandai' : 'Manual' ?></p></td>
                    <td class="px-4 py-3 text-slate-600"><?= money($subscription['total_amount']) ?></td>
                    <td class="px-4 py-3"><?= badge($subscription['status']) ?></td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-end gap-1">
                            <?php if ($canManage && $subscription['status'] !== 'stopped'): $isPerpetualSub = ($subscription['billing_model'] ?? '') === 'perpetual'; ?>
                                <?php if (!$isPerpetualSub): ?><button type="button" data-modal-open="modal-renew-<?= (int) $subscription['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-emerald-50 hover:text-emerald-700" title="Perpanjang"><i data-lucide="calendar-plus" class="h-4 w-4"></i></button><?php endif; ?>
                                <button type="button" data-modal-open="modal-change-<?= (int) $subscription['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-sky-50 hover:text-sky-700" title="Ubah paket"><i data-lucide="arrow-left-right" class="h-4 w-4"></i></button>
                                <button type="button" data-modal-open="modal-stop-<?= (int) $subscription['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Hentikan"><i data-lucide="circle-stop" class="h-4 w-4"></i></button>
                            <?php endif; ?>
                        </div>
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
    'id' => 'modal-create-subscription',
    'title' => 'Buat Langganan',
    'description' => 'Invoice awal dibuat otomatis dan harus diverifikasi sebelum hak aktif.',
    'size' => 'max-w-3xl',
    'content' => App\Core\View::capture('subscriptions/_form', ['customers' => $customers, 'packages' => $packages, 'licenses' => $licenses]),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="subscription-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Buat & terbitkan invoice</button>',
]) ?>
<?php foreach ($subscriptions as $subscription): ?>
    <?= component('modal', [
        'id' => 'modal-renew-' . (int) $subscription['id'],
        'title' => 'Perpanjang Langganan',
        'description' => $subscription['subscription_number'],
        'content' => '<form id="form-renew-' . (int) $subscription['id'] . '" action="' . e(url('/subscriptions/' . $subscription['id'] . '/renew')) . '" method="post" class="space-y-4">' . csrf_field()
            . '<p class="rounded-xl bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-600">Invoice perpanjangan diterbitkan untuk periode setelah tanggal berakhir saat ini. Hak tidak diperpanjang sebelum pembayaran diverifikasi.</p>'
            . '<div class="rounded-xl border border-slate-200 p-3 text-xs text-slate-600"><p class="flex justify-between"><span>Paket</span><strong>' . e($subscription['package_name']) . '</strong></p><p class="mt-1 flex justify-between"><span>Berakhir sekarang</span><strong>' . e(date_id($subscription['ends_at'])) . '</strong></p><p class="mt-1 flex justify-between"><span>Durasi</span><strong>' . (int) $subscription['duration_days'] . ' hari</strong></p></div>'
            . '</form>',
        'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-renew-' . (int) $subscription['id'] . '" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Buat invoice perpanjangan</button>',
    ]) ?>
    <?= component('modal', [
        'id' => 'modal-change-' . (int) $subscription['id'],
        'title' => 'Ubah Paket Langganan',
        'description' => $subscription['subscription_number'],
        'content' => '<form id="form-change-' . (int) $subscription['id'] . '" action="' . e(url('/subscriptions/' . $subscription['id'] . '/change-package')) . '" method="post" class="space-y-4">' . csrf_field()
            . '<div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="change-package-' . (int) $subscription['id'] . '">Paket baru</label><select id="change-package-' . (int) $subscription['id'] . '" name="package_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">'
            . implode('', array_map(static fn ($package) => '<option value="' . (int) $package['id'] . '" ' . selected($subscription['package_id'], $package['id']) . '>' . e($package['name']) . ' — ' . money($package['regular_price']) . '</option>', $packages))
            . '</select></div><div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="change-license-' . (int) $subscription['id'] . '">Lisensi tujuan</label><select id="change-license-' . (int) $subscription['id'] . '" name="license_id" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="">Otomatis (lisensi tertaut atau satu-satunya)</option>'
            . implode('', array_map(function ($license) use ($subscription) {
                if ((int) $license['customer_id'] !== (int) $subscription['customer_id']) return '';
                return '<option value="' . (int) $license['id'] . '" ' . selected($subscription['license_id'], $license['id']) . '>' . e($license['license_number']) . ' — ' . status_label($license['status']) . '</option>';
            }, $licenses))
            . '</select><p class="mt-1 text-[10px] text-slate-400">Paket Internal otomatis menyinkronkan lisensi dan hak update.</p></div><div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="change-notes-' . (int) $subscription['id'] . '">Catatan perubahan</label><textarea id="change-notes-' . (int) $subscription['id'] . '" name="notes" rows="2" maxlength="255" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div>'
            . '<p class="rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">Perubahan paket langsung memperbarui lisensi terkait (paket, tipe, masa berlaku, dan hak update) serta dicatat pada riwayat langganan. Pastikan selisih pembayaran ditangani sesuai kebijakan.</p></form>',
        'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-change-' . (int) $subscription['id'] . '" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Ubah paket</button>',
    ]) ?>
    <?= component('modal', [
        'id' => 'modal-stop-' . (int) $subscription['id'],
        'title' => 'Hentikan Langganan',
        'description' => $subscription['subscription_number'],
        'content' => '<form id="form-stop-' . (int) $subscription['id'] . '" action="' . e(url('/subscriptions/' . $subscription['id'] . '/stop')) . '" method="post" class="space-y-4">' . csrf_field()
            . '<p class="rounded-xl bg-rose-50 p-3 text-[11px] leading-relaxed text-rose-800">Langganan berhenti dan tidak diperpanjang. Data pelanggan tidak dihapus. Lisensi tetap mengikuti tanggal berakhir sampai ditindaklanjuti.</p>'
            . '<div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="stop-reason-' . (int) $subscription['id'] . '">Alasan</label><textarea id="stop-reason-' . (int) $subscription['id'] . '" name="reason" rows="2" maxlength="255" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div></form>',
        'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-stop-' . (int) $subscription['id'] . '" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white">Hentikan langganan</button>',
    ]) ?>
<?php endforeach; ?>
<?php endif; ?>
