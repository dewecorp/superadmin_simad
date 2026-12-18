<?php use App\Core\Auth; $canManage = Auth::can('licenses.manage'); ?>
<?= component('page-header', [
    'title' => 'Lisensi',
    'subtitle' => 'Lisensi terikat pada instalasi, domain, dan paket. Validasi dilakukan berkala oleh server lisensi.',
    'actions' => ($canManage ? '<button type="button" data-modal-open="modal-create-license" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Terbitkan lisensi</button>' : '')
        . '<a href="' . e(url('/subscriptions')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Langganan</a>',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">Aktif</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['active'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">Masa tenggang</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $counts['grace'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">Belum aktivasi</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['pending'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-rose-50/70 p-4 shadow-card"><p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">Kedaluwarsa</p><p class="mt-1.5 text-xl font-semibold text-rose-600"><?= (int) $counts['expired'] ?></p></div>
</div>

<form action="<?= e(url('/licenses')) ?>" method="get" class="mb-4 rounded-2xl border border-slate-200 bg-white p-3 shadow-card">
    <div class="grid gap-2 md:grid-cols-12">
        <div class="relative md:col-span-4">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Nomor lisensi, domain, pelanggan..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs">
        </div>
        <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2">
            <option value="">Semua status</option>
            <?php foreach (['pending','active','renewal_due','grace','expired','suspended','cancelled'] as $key): ?>
                <option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="type" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2">
            <option value="">Semua distribusi</option>
            <option value="cloud" <?= selected($type, 'cloud') ?>>Cloud</option>
            <option value="self_hosted" <?= selected($type, 'self_hosted') ?>>Self-Hosted</option>
        </select>
        <select name="customer_id" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-3">
            <option value="">Semua pelanggan</option>
            <?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>" <?= selected($customerFilter, $customer['id']) ?>><?= e($customer['name']) ?></option><?php endforeach; ?>
        </select>
        <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-1">Reset</button>
    </div>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> lisensi</p></div>
    <?php if (empty($licenses)): ?>
        <?= component('empty-state', ['icon' => 'key-round', 'title' => 'Belum ada lisensi', 'message' => 'Terbitkan lisensi dari paket aktif setelah pelanggan dan instalasi siap.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[950px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500">
                <tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Lisensi</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Paket</th><th class="px-4 py-3">Domain</th><th class="px-4 py-3">Berakhir</th><th class="px-4 py-3">Validasi 7h</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($licenses as $index => $license): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3">
                        <a href="<?= e(url('/licenses/' . $license['id'])) ?>" class="font-medium text-slate-800 hover:text-navy-700"><?= e($license['license_number']) ?></a>
                        <p class="text-[10px] text-slate-400"><?= $license['type'] === 'cloud' ? 'Cloud' : 'Self-Hosted' ?><?= $license['activated_at'] ? ' · aktivasi ' . e(date_id($license['activated_at'])) : ' · belum aktivasi' ?></p>
                    </td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $license['customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($license['customer_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($license['customer_number']) ?></p></td>
                    <td class="px-4 py-3 text-slate-600"><?= e($license['package_name']) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($license['domain']) ?></td>
                    <td class="px-4 py-3"><p class="text-slate-600"><?= in_array($license['license_type'] ?? '', ['perpetual', 'internal'], true) ? 'Selamanya' : e(date_id($license['ends_at'])) ?></p><p class="text-[10px] text-slate-400"><?= e($license['last_validated_at'] ? 'cek ' . ago($license['last_validated_at']) : 'belum divalidasi') ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= (int) $license['validations_7d'] ?>x</td>
                    <td class="px-4 py-3"><?= badge($license['status']) ?></td>
                    <td class="px-4 py-3 text-right"><a href="<?= e(url('/licenses/' . $license['id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Detail"><i data-lucide="eye" class="h-4 w-4"></i></a></td>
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
    'id' => 'modal-create-license',
    'title' => 'Terbitkan Lisensi',
    'description' => 'Lisensi baru berstatus belum aktif hingga diaktivasi dari instalasi dengan token.',
    'size' => 'max-w-3xl',
    'content' => App\Core\View::capture('licenses/_form', ['customers' => $customers, 'packages' => $packages, 'formId' => 'license-form-create']),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="license-form-create" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Terbitkan</button>',
]) ?>
<?php endif; ?>
