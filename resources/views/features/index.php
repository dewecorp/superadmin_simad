<?php use App\Core\Auth; $canManage = Auth::can('features.manage'); ?>
<?= component('page-header', [
    'title' => 'Permintaan Fitur',
    'subtitle' => 'Usulan pengembangan dari pelanggan, termasuk estimasi dan penawaran biaya kustom.',
    'actions' => ($canManage ? '<button type="button" data-modal-open="modal-create-feature" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Permintaan baru</button>' : '')
        . '<a href="' . e(url('/support/tickets')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Tiket</a>',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Terbuka</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['open'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Baru diajukan</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $counts['submitted'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Dikembangkan</p><p class="mt-1.5 text-xl font-semibold text-sky-600"><?= (int) $counts['development'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Selesai</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['done'] ?></p></div>
</div>

<form action="<?= e(url('/features')) ?>" method="get" class="mb-4 rounded-2xl border border-slate-200 bg-white p-3 shadow-card">
    <div class="grid gap-2 md:grid-cols-12">
        <div class="relative md:col-span-4"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nomor, judul, pelanggan..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
        <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua status</option><?php foreach ($statuses as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
        <select name="urgency" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua urgensi</option><?php foreach (['low','normal','high','urgent'] as $key): ?><option value="<?= $key ?>" <?= selected($urgency, $key) ?>><?= ucfirst($key) ?></option><?php endforeach; ?></select>
        <select name="customer_id" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-3"><option value="">Semua pelanggan</option><?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>" <?= selected($customerFilter, $customer['id']) ?>><?= e($customer['name']) ?></option><?php endforeach; ?></select>
        <button class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-1">Filter</button>
    </div>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> permintaan</p></div>
    <?php if (empty($requests)): ?>
        <?= component('empty-state', ['icon' => 'lightbulb', 'title' => 'Belum ada permintaan fitur', 'message' => 'Permintaan dari pelanggan akan tampil di sini.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1000px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Permintaan</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Modul</th><th class="px-4 py-3">Urgensi</th><th class="px-4 py-3">Estimasi</th><th class="px-4 py-3">PIC</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($requests as $request): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3"><a href="<?= e(url('/features/' . $request['id'])) ?>" class="font-medium text-slate-800 hover:text-navy-700"><?= e($request['request_number']) ?></a><p class="max-w-[220px] truncate text-[10px] text-slate-400"><?= e($request['title']) ?></p></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $request['customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($request['customer_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($request['customer_number']) ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($request['module'] ?: '—') ?></td>
                    <td class="px-4 py-3"><?= badge($request['urgency']) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($request['estimate_date'] ? date_id($request['estimate_date']) : '—') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($request['assignee_name'] ?: 'Belum') ?></td>
                    <td class="px-4 py-3"><?= badge($request['status']) ?></td>
                    <td class="px-4 py-3 text-right"><a href="<?= e(url('/features/' . $request['id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Buka"><i data-lucide="arrow-right" class="h-4 w-4"></i></a></td>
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
    'id' => 'modal-create-feature',
    'title' => 'Permintaan Fitur Baru',
    'description' => 'Catat usulan pelanggan beserta konteks dan urgensi.',
    'size' => 'max-w-2xl',
    'content' => '<form id="feature-form" action="' . e(url('/features')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div><label for="feature-customer" class="mb-1.5 block text-xs font-medium text-slate-700">Pelanggan <span class="text-rose-500">*</span></label><select id="feature-customer" name="customer_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="">Pilih pelanggan</option>'
        . implode('', array_map(static fn ($customer) => '<option value="' . (int) $customer['id'] . '">' . e($customer['name']) . ' — ' . e($customer['customer_number']) . '</option>', $customers)) . '</select></div>'
        . '<div class="grid gap-4 sm:grid-cols-3"><div class="sm:col-span-2"><label for="feature-title" class="mb-1.5 block text-xs font-medium text-slate-700">Judul <span class="text-rose-500">*</span></label><input id="feature-title" name="title" required maxlength="191" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="feature-urgency" class="mb-1.5 block text-xs font-medium text-slate-700">Urgensi</label><select id="feature-urgency" name="urgency" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="low">Rendah</option><option value="normal" selected>Normal</option><option value="high">Tinggi</option><option value="urgent">Mendesak</option></select></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="feature-module" class="mb-1.5 block text-xs font-medium text-slate-700">Modul</label><input id="feature-module" name="module" maxlength="100" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="feature-quote" class="mb-1.5 block text-xs font-medium text-slate-700">Penawaran (opsional)</label><input id="feature-quote" name="quoted_amount" type="text" inputmode="numeric" data-money class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div><label for="feature-description" class="mb-1.5 block text-xs font-medium text-slate-700">Deskripsi <span class="text-rose-500">*</span></label><textarea id="feature-description" name="description" rows="3" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div>'
        . '<div><label for="feature-reason" class="mb-1.5 block text-xs font-medium text-slate-700">Alasan kebutuhan</label><textarea id="feature-reason" name="reason" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="feature-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan permintaan</button>',
]) ?>
<?php endif; ?>
