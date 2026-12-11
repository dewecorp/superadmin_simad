<?php
use App\Core\Auth;
$canManage = Auth::can('tickets.manage');
$priorityLabel = ['low' => 'Rendah', 'normal' => 'Normal', 'high' => 'Tinggi', 'urgent' => 'Mendesak'];
$categoryLabel = ['technical' => 'Teknis', 'billing' => 'Billing', 'training' => 'Pelatihan', 'feature' => 'Fitur', 'other' => 'Lainnya'];
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
    <div class="flex items-start gap-3">
        <a href="<?= e(url('/support/tickets')) ?>" class="mt-0.5 rounded-xl border border-slate-200 bg-white p-2 text-slate-500 hover:bg-slate-50"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
        <div class="flex items-start gap-3">
            <div class="grid h-12 w-12 place-items-center rounded-2xl bg-navy-900 text-white"><i data-lucide="life-buoy" class="h-6 w-6"></i></div>
            <div>
                <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-semibold tracking-tight text-slate-900"><?= e($ticket['ticket_number']) ?></h1><?= badge($ticket['status']) ?><?= badge($ticket['priority']) ?></div>
                <p class="mt-1 text-xs text-slate-500"><?= e($ticket['subject']) ?></p>
            </div>
        </div>
    </div>
    <?php if ($canManage): ?>
    <div class="flex flex-wrap gap-2">
        <button type="button" data-modal-open="modal-ticket-status" class="rounded-xl bg-navy-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-navy-800">Ubah status</button>
        <button type="button" data-modal-open="modal-ticket-assign" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Tugaskan PIC</button>
        <?php if (in_array($ticket['status'], ['done', 'closed'], true)): ?><button type="button" data-modal-open="modal-ticket-rate" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Rating</button><?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="grid gap-5 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card lg:col-span-2">
        <h2 class="text-sm font-semibold text-slate-900">Percakapan</h2>
        <?php if (empty($messages)): ?>
            <p class="mt-4 text-xs text-slate-400">Belum ada pesan.</p>
        <?php else: ?>
        <div class="mt-4 space-y-3">
            <?php foreach ($messages as $message): ?>
            <div class="rounded-xl border <?= $message['is_internal'] ? 'border-amber-200 bg-amber-50' : 'border-slate-100 bg-slate-50/60' ?> p-3.5">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-semibold text-slate-700"><?= e($message['admin_name'] ?: 'Sistem') ?><?= $message['is_internal'] ? ' · catatan internal' : '' ?></p>
                    <p class="text-[10px] text-slate-400"><?= e(datetime_id($message['created_at'])) ?></p>
                </div>
                <div class="mt-2 whitespace-pre-line text-xs leading-relaxed text-slate-600"><?= e($message['message']) ?></div>
                <?php if (!empty($attachments[(int) $message['id']])): ?>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <?php foreach ($attachments[(int) $message['id']] as $attachment): ?>
                            <a href="<?= e(url('/support/attachments/' . $attachment['id'])) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 rounded-lg bg-white px-2 py-1 text-[10px] font-medium text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50"><i data-lucide="paperclip" class="h-3 w-3"></i><?= e($attachment['original_name']) ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($canManage): ?>
        <form action="<?= e(url('/support/tickets/' . $ticket['id'] . '/reply')) ?>" method="post" enctype="multipart/form-data" class="mt-5 space-y-3 border-t border-slate-100 pt-4">
            <?= csrf_field() ?>
            <div>
                <label for="reply-message" class="mb-1.5 block text-xs font-medium text-slate-700">Balasan</label>
                <textarea id="reply-message" name="message" rows="3" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Tulis balasan untuk pelanggan..."></textarea>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <input name="attachment" type="file" accept="image/jpeg,image/png,image/webp,application/pdf,text/plain,application/zip" class="text-xs">
                <label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="is_internal" value="1" class="rounded border-slate-300"> Catatan internal (tidak untuk pelanggan)</label>
                <button class="ml-auto rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white hover:bg-navy-800">Kirim balasan</button>
            </div>
        </form>
        <?php endif; ?>
    </section>

    <div class="space-y-5">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
            <h2 class="text-sm font-semibold text-slate-900">Detail Tiket</h2>
            <dl class="mt-4 space-y-3 text-xs">
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Pelanggan</dt><dd class="text-right font-medium text-slate-700"><a href="<?= e(url('/customers/' . $ticket['customer_id'])) ?>" class="hover:text-navy-700"><?= e($ticket['customer_name']) ?></a></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Nomor pelanggan</dt><dd class="text-right text-slate-600"><?= e($ticket['customer_number']) ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Kategori</dt><dd class="text-right text-slate-600"><?= e($categoryLabel[$ticket['category']] ?? ucfirst($ticket['category'])) ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Prioritas</dt><dd class="text-right text-slate-600"><?= e($priorityLabel[$ticket['priority']] ?? ucfirst($ticket['priority'])) ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">PIC</dt><dd class="text-right text-slate-600"><?= e($ticket['assignee_name'] ?: 'Belum ditugaskan') ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Pelapor</dt><dd class="text-right text-slate-600"><?= e($ticket['reported_by'] ?: '—') ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Dibuat</dt><dd class="text-right text-slate-600"><?= e(datetime_id($ticket['created_at'])) ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Kontak</dt><dd class="max-w-[60%] text-right text-slate-600"><?= e($ticket['phone'] ?: '—') ?><?= $ticket['email'] ? ' · ' . e($ticket['email']) : '' ?></dd></div>
                <?php if ($ticket['satisfaction_rating']): ?><div class="flex justify-between gap-3"><dt class="text-slate-400">Rating</dt><dd class="text-right text-amber-600"><?= str_repeat('★', (int) $ticket['satisfaction_rating']) ?></dd></div><?php endif; ?>
            </dl>
            <?php if ($ticket['description']): ?><div class="mt-4 rounded-xl bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-600"><?= nl2br(e($ticket['description'])) ?></div><?php endif; ?>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
            <h2 class="text-sm font-semibold text-slate-900">Riwayat Status</h2>
            <?php if (empty($history)): ?><p class="mt-3 text-xs text-slate-400">Belum ada riwayat.</p><?php else: ?>
            <ul class="mt-3 space-y-3">
                <?php foreach ($history as $row): ?>
                <li class="flex gap-2.5">
                    <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-accent-500"></span>
                    <div>
                        <p class="text-[11px] font-medium text-slate-700"><?= e(status_label($row['to_status'])) ?></p>
                        <p class="text-[10px] text-slate-400"><?= e(datetime_id($row['created_at'])) ?><?= $row['admin_name'] ? ' · ' . e($row['admin_name']) : '' ?></p>
                        <?php if ($row['note']): ?><p class="text-[10px] text-slate-500"><?= e($row['note']) ?></p><?php endif; ?>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-ticket-status',
    'title' => 'Ubah Status Tiket',
    'description' => $ticket['ticket_number'],
    'content' => '<form id="form-ticket-status" action="' . e(url('/support/tickets/' . $ticket['id'] . '/status')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div><label for="ticket-status" class="mb-1.5 block text-xs font-medium text-slate-700">Status</label><select id="ticket-status" name="status" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">'
        . status_options($statuses, $ticket['status']) . '</select></div>'
        . '<div><label for="ticket-status-note" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan</label><textarea id="ticket-status-note" name="note" rows="2" maxlength="255" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-ticket-status" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan status</button>',
]) ?>
<?= component('modal', [
    'id' => 'modal-ticket-assign',
    'title' => 'Tugaskan PIC',
    'description' => $ticket['ticket_number'],
    'content' => '<form id="form-ticket-assign" action="' . e(url('/support/tickets/' . $ticket['id'] . '/assign')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div><label for="ticket-assignee" class="mb-1.5 block text-xs font-medium text-slate-700">Administrator</label><select id="ticket-assignee" name="assigned_to" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="">Lepas penugasan</option>'
        . implode('', array_map(static fn ($admin) => '<option value="' . (int) $admin['id'] . '" ' . selected($ticket['assigned_to'], $admin['id']) . '>' . e($admin['name']) . '</option>', $admins))
        . '</select></div></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-ticket-assign" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan PIC</button>',
]) ?>
<?= component('modal', [
    'id' => 'modal-ticket-rate',
    'title' => 'Rating Kepuasan',
    'description' => 'Catat rating pelanggan untuk tiket ini.',
    'content' => '<form id="form-ticket-rate" action="' . e(url('/support/tickets/' . $ticket['id'] . '/rate')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div><label for="ticket-rating" class="mb-1.5 block text-xs font-medium text-slate-700">Rating</label><select id="ticket-rating" name="satisfaction_rating" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">'
        . implode('', array_map(static fn ($n) => '<option value="' . $n . '" ' . selected($ticket['satisfaction_rating'], $n) . '>' . $n . ' bintang</option>', [1, 2, 3, 4, 5])) . '</select></div></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-ticket-rate" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan rating</button>',
]) ?>
<?php endif; ?>
