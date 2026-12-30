<?= component('page-header', [
    'title' => 'Tiket Bantuan',
    'subtitle' => 'Tiket dikirim pelanggan dari SIMAD. Tim support menangani dan membalas dari halaman ini.',
    'actions' => '<a href="' . e(url('/features')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Permintaan fitur</a>',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Terbuka</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['open'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Baru</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $counts['new'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-rose-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Prioritas tinggi</p><p class="mt-1.5 text-xl font-semibold text-rose-600"><?= (int) $counts['urgent'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Selesai</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['done'] ?></p></div>
</div>

<form action="<?= e(url('/support/tickets')) ?>" method="get" class="mb-4 rounded-2xl border border-slate-200 bg-white p-3 shadow-card">
    <div class="grid gap-2 md:grid-cols-12">
        <div class="relative md:col-span-4"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nomor tiket, subjek, pelanggan..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
        <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua status</option><?php foreach (['new','in_progress','waiting_customer','done','closed'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
        <select name="priority" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua prioritas</option><?php foreach (['low','normal','high','urgent'] as $key): ?><option value="<?= $key ?>" <?= selected($priority, $key) ?>><?= ucfirst($key) ?></option><?php endforeach; ?></select>
        <select name="assigned" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua PIC</option><?php foreach ($admins as $admin): ?><option value="<?= (int) $admin['id'] ?>" <?= selected($assignedFilter, $admin['id']) ?>><?= e($admin['name']) ?></option><?php endforeach; ?></select>
        <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-2">Reset</button>
    </div>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> tiket</p></div>
    <?php if (empty($tickets)): ?>
        <?= component('empty-state', ['icon' => 'life-buoy', 'title' => 'Belum ada tiket', 'message' => 'Tiket baru akan muncul di sini untuk ditangani tim support.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1000px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Tiket</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3">Prioritas</th><th class="px-4 py-3">PIC</th><th class="px-4 py-3">Pesan</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($tickets as $index => $ticket): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/support/tickets/' . $ticket['id'])) ?>" class="font-medium text-slate-800 hover:text-navy-700"><?= e($ticket['ticket_number']) ?></a><p class="max-w-[220px] truncate text-[10px] text-slate-400"><?= e($ticket['subject']) ?></p></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $ticket['customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($ticket['customer_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($ticket['customer_number']) ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= e(ucfirst($ticket['category'])) ?></td>
                    <td class="px-4 py-3"><?= badge($ticket['priority']) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($ticket['assignee_name'] ?: 'Belum ditugaskan') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= (int) $ticket['message_count'] ?> · <?= e(ago($ticket['last_reply_at'] ?: $ticket['created_at'])) ?></td>
                    <td class="px-4 py-3"><?= badge($ticket['status']) ?></td>
                    <td class="px-4 py-3 text-right"><div class="inline-flex items-center gap-1"><a href="<?= e(url('/support/tickets/' . $ticket['id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Buka"><i data-lucide="arrow-right" class="h-4 w-4"></i></a><form action="<?= e(url('/support/tickets/' . $ticket['id'] . '/delete')) ?>" method="post" class="inline" data-confirm="Hapus tiket <?= e($ticket['ticket_number']) ?>?" data-confirm-title="Hapus Tiket" data-confirm-button="Ya, hapus"><?= csrf_field() ?><button class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Hapus"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form></div></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>
