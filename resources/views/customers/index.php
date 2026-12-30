<?php use App\Core\Auth; ?>
<?= component('page-header', [
    'title' => $scope === 'independent' ? 'Madrasah Mandiri' : 'Pelanggan',
    'subtitle' => $scope === 'independent' ? 'Madrasah yang belum bergabung dengan yayasan.' : 'Seluruh madrasah dan yayasan yang menggunakan SIMAD.',
    'actions' => (Auth::can('customers.create') ? '<button type="button" data-modal-open="modal-create-customer" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Tambah pelanggan</button>' : '')
        . (Auth::can('customers.export') ? '<a href="' . e(url('/customers/export' . query_string())) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"><i data-lucide="download" class="mr-1.5 inline h-4 w-4"></i>Ekspor CSV</a>' : ''),
]) ?>

<form action="<?= e(url('/customers')) ?>" method="get" class="mb-4 rounded-2xl border border-slate-200 bg-white p-3 shadow-card">
    <div class="grid gap-2 md:grid-cols-12">
        <div class="relative md:col-span-4">
            <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Nama, nomor pelanggan, kontak, NPSN..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs outline-none focus:border-navy-600">
        </div>
        <select name="type" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2">
            <option value="">Semua jenis</option>
            <option value="institution" <?= selected($type, 'institution') ?>>Madrasah</option>
            <option value="foundation" <?= selected($type, 'foundation') ?>>Yayasan</option>
        </select>
        <select name="level" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2">
            <option value="">Semua jenjang</option>
            <?php foreach (['MI' => 'MI', 'MTs' => 'MTs', 'MA' => 'MA', 'other' => 'Lainnya'] as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= selected($level, $key) ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2">
            <option value="">Semua status</option>
            <option value="active" <?= selected($status, 'active') ?>>Aktif</option>
            <option value="inactive" <?= selected($status, 'inactive') ?>>Tidak Aktif</option>
        </select>
        <input type="hidden" name="scope" value="<?= e($scope) ?>">
        <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-2">Reset</button>
    </div>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
        <p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> pelanggan</p>
        <div class="flex items-center gap-2">
            <a href="<?= e(url('/customers')) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Semua</a>
            <span class="text-slate-300">·</span>
            <a href="<?= e(url('/customers?scope=independent')) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Mandiri</a>
            <span class="text-slate-300">·</span>
            <a href="<?= e(url('/customers/contacts')) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Kontak</a>
        </div>
    </div>
    <?php if (empty($customers)): ?>
        <?= component('empty-state', [
            'icon' => 'building-2',
            'title' => 'Belum ada pelanggan',
            'message' => 'Tambahkan madrasah atau yayasan pertama untuk mulai mengelola lisensi dan langganan.',
            'action' => Auth::can('customers.create') ? '<button type="button" data-modal-open="modal-create-customer" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white">Tambah pelanggan</button>' : '',
        ]) ?>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[850px] text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="w-12 px-4 py-3 font-semibold">No</th>
                        <th class="px-4 py-3 font-semibold">Pelanggan</th>
                        <th class="px-4 py-3 font-semibold">Jenis / Jenjang</th>
                        <th class="px-4 py-3 font-semibold">Kontak</th>
                        <th class="px-4 py-3 font-semibold">Yayasan</th>
                        <th class="px-4 py-3 font-semibold">Bergabung</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3 text-right font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php foreach ($customers as $index => $customer): ?>
                    <tr class="hover:bg-slate-50/60">
                        <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2.5">
                                <div class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-navy-50 text-[10px] font-semibold text-navy-800"><?= e(initials($customer['name'])) ?></div>
                                <div class="min-w-0">
                                    <a href="<?= e(url('/customers/' . $customer['id'])) ?>" class="block truncate font-medium text-slate-800 hover:text-navy-700"><?= e($customer['name']) ?></a>
                                    <p class="text-[10px] text-slate-400"><?= e($customer['customer_number']) ?><?= $customer['npsn'] ? ' · NPSN ' . e($customer['npsn']) : '' ?></p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <p class="text-slate-700"><?= $customer['type'] === 'foundation' ? 'Yayasan' : 'Madrasah' ?></p>
                            <p class="text-[10px] text-slate-400"><?= e($customer['level'] ?: '—') ?></p>
                        </td>
                        <td class="px-4 py-3">
                            <p class="text-slate-700"><?= e($customer['phone'] ?: '—') ?></p>
                            <p class="text-[10px] text-slate-400"><?= e($customer['email'] ?: '') ?></p>
                        </td>
                        <td class="px-4 py-3 text-slate-600"><?= e($customer['foundation_name'] ?: '—') ?></td>
                        <td class="px-4 py-3 text-slate-500"><?= e(date_id($customer['joined_at'])) ?></td>
                        <td class="px-4 py-3"><?= badge($customer['status']) ?></td>
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-1">
                                <a href="<?= e(url('/customers/' . $customer['id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Detail"><i data-lucide="eye" class="h-4 w-4"></i></a>
                                <?php if (Auth::can('customers.update')): ?>
                                <a href="<?= e(url('/customers/' . $customer['id'] . '?edit=1')) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Edit"><i data-lucide="pencil" class="h-4 w-4"></i></a>
                                <?php endif; ?>
                                <?php if (Auth::can('customers.delete')): ?>
                                <form action="<?= e(url('/customers/' . $customer['id'] . '/delete')) ?>" method="post" class="inline" data-confirm="Hapus pelanggan <?= e($customer['name']) ?>? Data disimpan untuk riwayat dan dapat dipulihkan dari database." data-confirm-title="Hapus Pelanggan" data-confirm-button="Ya, hapus"><?= csrf_field() ?><button class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Hapus"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form>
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

<?php if (Auth::can('customers.create')): ?>
<?= component('modal', [
    'id' => 'modal-create-customer',
    'title' => 'Tambah Pelanggan',
    'description' => 'Data awal pelanggan. Detail lain dapat dilengkapi dari halaman pelanggan.',
    'size' => 'max-w-3xl',
    'content' => App\Core\View::capture('customers/_form', ['foundations' => $foundations, 'formId' => 'customer-form-create']),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="customer-form-create" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan pelanggan</button>',
]) ?>
<?php endif; ?>
