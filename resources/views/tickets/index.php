<?php use App\Core\Auth; $canManage = Auth::can('tickets.manage'); ?>
<?= component('page-header', [
    'title' => 'Tiket Bantuan',
    'subtitle' => 'Keluhan, permintaan bantuan teknis, dan komunikasi pelanggan.',
    'actions' => ($canManage ? '<button type="button" data-modal-open="modal-create-ticket" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Tiket baru</button>' : '')
        . '<a href="' . e(url('/features')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Permintaan fitur</a>',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Terbuka</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['open'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Baru</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $counts['new'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Prioritas tinggi</p><p class="mt-1.5 text-xl font-semibold text-rose-600"><?= (int) $counts['urgent'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Selesai</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['done'] ?></p></div>
</div>

<form action="<?= e(url('/support/tickets')) ?>" method="get" class="mb-4 rounded-2xl border border-slate-200 bg-white p-3 shadow-card">
    <div class="grid gap-2 md:grid-cols-12">
        <div class="relative md:col-span-4"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nomor tiket, subjek, pelanggan..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
        <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua status</option><?php foreach (['new','in_progress','waiting_customer','done','closed'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
        <select name="priority" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua prioritas</option><?php foreach (['low','normal','high','urgent'] as $key): ?><option value="<?= $key ?>" <?= selected($priority, $key) ?>><?= ucfirst($key) ?></option><?php endforeach; ?></select>
        <select name="assigned" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua PIC</option><?php foreach ($admins as $admin): ?><option value="<?= (int) $admin['id'] ?>" <?= selected($assignedFilter, $admin['id']) ?>><?= e($admin['name']) ?></option><?php endforeach; ?></select>
        <button class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-2">Terapkan</button>
    </div>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> tiket</p></div>
    <?php if (empty($tickets)): ?>
        <?= component('empty-state', ['icon' => 'life-buoy', 'title' => 'Belum ada tiket', 'message' => 'Tiket baru akan muncul di sini untuk ditangani tim support.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1000px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Tiket</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3">Prioritas</th><th class="px-4 py-3">PIC</th><th class="px-4 py-3">Pesan</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($tickets as $ticket): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3"><a href="<?= e(url('/support/tickets/' . $ticket['id'])) ?>" class="font-medium text-slate-800 hover:text-navy-700"><?= e($ticket['ticket_number']) ?></a><p class="max-w-[220px] truncate text-[10px] text-slate-400"><?= e($ticket['subject']) ?></p></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $ticket['customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($ticket['customer_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($ticket['customer_number']) ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= e(ucfirst($ticket['category'])) ?></td>
                    <td class="px-4 py-3"><?= badge($ticket['priority']) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($ticket['assignee_name'] ?: 'Belum ditugaskan') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= (int) $ticket['message_count'] ?> · <?= e(ago($ticket['last_reply_at'] ?: $ticket['created_at'])) ?></td>
                    <td class="px-4 py-3"><?= badge($ticket['status']) ?></td>
                    <td class="px-4 py-3 text-right"><a href="<?= e(url('/support/tickets/' . $ticket['id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Buka"><i data-lucide="arrow-right" class="h-4 w-4"></i></a></td>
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
    'id' => 'modal-create-ticket',
    'title' => 'Buat Tiket Bantuan',
    'description' => 'Catat keluhan atau permintaan bantuan pelanggan.',
    'size' => 'max-w-2xl',
    'content' => '<form id="ticket-form" action="' . e(url('/support/tickets')) . '" method="post" enctype="multipart/form-data" class="space-y-4">' . csrf_field()
        . '<div><label for="ticket-customer" class="mb-1.5 block text-xs font-medium text-slate-700">Pelanggan <span class="text-rose-500">*</span></label><select id="ticket-customer" name="customer_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="">Pilih pelanggan</option>'
        . implode('', array_map(static fn ($customer) => '<option value="' . (int) $customer['id'] . '">' . e($customer['name']) . ' — ' . e($customer['customer_number']) . '</option>', $customers)) . '</select></div>'
        . '<div class="grid gap-4 sm:grid-cols-3"><div><label for="ticket-category" class="mb-1.5 block text-xs font-medium text-slate-700">Kategori</label><select id="ticket-category" name="category" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="technical">Teknis</option><option value="billing">Billing</option><option value="training">Pelatihan</option><option value="feature">Fitur</option><option value="other">Lainnya</option></select></div>'
        . '<div><label for="ticket-priority" class="mb-1.5 block text-xs font-medium text-slate-700">Prioritas</label><select id="ticket-priority" name="priority" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="low">Rendah</option><option value="normal" selected>Normal</option><option value="high">Tinggi</option><option value="urgent">Mendesak</option></select></div>'
        . '<div><label for="ticket-reported" class="mb-1.5 block text-xs font-medium text-slate-700">Pelapor</label><input id="ticket-reported" name="reported_by" maxlength="150" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div><label for="ticket-subject" class="mb-1.5 block text-xs font-medium text-slate-700">Subjek <span class="text-rose-500">*</span></label><input id="ticket-subject" name="subject" required maxlength="191" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="ticket-description" class="mb-1.5 block text-xs font-medium text-slate-700">Deskripsi <span class="text-rose-500">*</span></label><textarea id="ticket-description" name="description" rows="4" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div>'
        . '<div><label for="ticket-attachment" class="mb-1.5 block text-xs font-medium text-slate-700">Lampiran</label><input id="ticket-attachment" name="attachment" type="file" accept="image/jpeg,image/png,image/webp,application/pdf,text/plain,application/zip" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs"><span class="mt-1 block text-[10px] text-slate-400" data-file-name>Belum ada file</span></div></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="ticket-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan tiket</button>',
]) ?>
<?php endif; ?>
