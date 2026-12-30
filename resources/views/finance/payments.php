<?php use App\Core\Auth; $canVerify = Auth::can('finance.verify'); $canManage = Auth::can('finance.manage'); ?>
<?= component('page-header', [
    'title' => 'Pembayaran',
    'subtitle' => 'Verifikasi manual transfer bank. Hanya pembayaran terverifikasi yang mengaktifkan atau memperpanjang lisensi.',
    'actions' => '<a href="' . e(url('/finance/invoices')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Tagihan</a><a href="' . e(url('/finance/revenue')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Pendapatan</a>',
]) ?>

<div class="mb-4 grid grid-cols-3 gap-3">
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Menunggu verifikasi</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $counts['waiting'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Total terverifikasi</p><p class="mt-1.5 text-lg font-semibold text-emerald-600"><?= money($counts['verified']) ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-rose-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Ditolak</p><p class="mt-1.5 text-xl font-semibold text-rose-600"><?= (int) $counts['rejected'] ?></p></div>
</div>

<form action="<?= e(url('/finance/payments')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card sm:grid-cols-4">
    <div class="relative sm:col-span-2"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nomor pembayaran, invoice, pelanggan..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"><option value="">Semua status</option><?php foreach (['waiting_verification','verified','rejected'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> pembayaran</p></div>
    <?php if (empty($payments)): ?>
        <?= component('empty-state', ['icon' => 'wallet-cards', 'title' => 'Belum ada pembayaran', 'message' => 'Pembayaran dicatat dari halaman invoice.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1000px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Pembayaran</th><th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Nominal</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($payments as $index => $payment): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><p class="font-medium text-slate-800"><?= e($payment['payment_number']) ?></p><p class="text-[10px] text-slate-400"><?= e($payment['method'] === 'bank_transfer' ? 'Transfer bank' : $payment['method']) ?><?= $payment['reference'] ? ' · ' . e($payment['reference']) : '' ?></p>
                        <?php if (!empty($proofs[(int) $payment['id']])): ?><div class="mt-1 flex flex-wrap gap-1"><?php foreach ($proofs[(int) $payment['id']] as $proof): ?><a href="<?= e(url('/finance/proofs/' . $proof['id'])) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-[10px] font-medium text-navy-700 hover:underline"><i data-lucide="paperclip" class="h-3 w-3"></i><?= e($proof['original_name']) ?></a><?php endforeach; ?></div><?php endif; ?>
                    </td>
                    <td class="px-4 py-3"><a href="<?= e(url('/finance/invoices/' . $payment['invoice_id'])) ?>" class="text-navy-700 hover:underline"><?= e($payment['invoice_number']) ?></a><p class="text-[10px] text-slate-400">Total <?= money($payment['total_amount']) ?></p></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $payment['customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($payment['customer_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($payment['customer_number']) ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= e(date_id($payment['paid_at'])) ?></td>
                    <td class="px-4 py-3 font-medium text-slate-700"><?= money($payment['amount']) ?></td>
                    <td class="px-4 py-3"><?= badge($payment['status']) ?><?php if ($payment['verifier_name']): ?><p class="mt-1 text-[10px] text-slate-400"><?= e($payment['verifier_name']) ?></p><?php endif; ?><?php if ($payment['rejection_reason']): ?><p class="mt-1 text-[10px] text-rose-600"><?= e($payment['rejection_reason']) ?></p><?php endif; ?></td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-end gap-1">
                            <?php if ($canVerify && $payment['status'] === 'waiting_verification'): ?>
                                <form action="<?= e(url('/finance/payments/' . $payment['id'] . '/verify')) ?>" method="post" data-confirm="Verifikasi pembayaran <?= e($payment['payment_number']) ?>? Hak lisensi akan diterapkan." data-confirm-title="Verifikasi Pembayaran"><?= csrf_field() ?><button class="rounded-lg bg-emerald-50 px-2.5 py-1.5 text-[10px] font-semibold text-emerald-700 hover:bg-emerald-100">Verifikasi</button></form>
                                <button type="button" data-modal-open="modal-reject-payment-<?= (int) $payment['id'] ?>" class="rounded-lg bg-rose-50 px-2.5 py-1.5 text-[10px] font-semibold text-rose-700 hover:bg-rose-100">Tolak</button>
                            <?php endif; ?>
                            <a href="<?= e(url('/finance/invoices/' . $payment['invoice_id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Invoice"><i data-lucide="eye" class="h-4 w-4"></i></a>
                            <?php if ($canManage && $payment['status'] !== 'verified'): ?>
                                <button type="button" data-modal-open="modal-edit-payment-<?= (int) $payment['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Edit"><i data-lucide="pencil" class="h-4 w-4"></i></button>
                                <form action="<?= e(url('/finance/payments/' . $payment['id'] . '/delete')) ?>" method="post" class="inline" data-confirm="Hapus pembayaran <?= e($payment['payment_number']) ?>? Tindakan ini tidak dapat dibatalkan." data-confirm-title="Hapus Pembayaran" data-confirm-button="Ya, hapus"><?= csrf_field() ?><button class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Hapus"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form>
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

<?php if ($canVerify): foreach ($payments as $payment): if ($payment['status'] !== 'waiting_verification') continue; ?>
    <?= component('modal', [
        'id' => 'modal-reject-payment-' . (int) $payment['id'],
        'title' => 'Tolak Pembayaran',
        'description' => $payment['payment_number'] . ' · ' . money($payment['amount']),
        'content' => '<form id="form-reject-payment-' . (int) $payment['id'] . '" action="' . e(url('/finance/payments/' . $payment['id'] . '/reject')) . '" method="post" class="space-y-4">' . csrf_field()
            . '<div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="reject-pay-' . (int) $payment['id'] . '">Alasan penolakan</label><textarea id="reject-pay-' . (int) $payment['id'] . '" name="reason" rows="3" required maxlength="255" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div>'
            . '<p class="rounded-xl bg-rose-50 p-3 text-[11px] leading-relaxed text-rose-800">Penolakan tidak mengubah status lisensi. Pelanggan perlu mengunggah bukti pembayaran yang benar.</p></form>',
        'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-reject-payment-' . (int) $payment['id'] . '" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white">Tolak pembayaran</button>',
    ]) ?>
<?php endforeach; endif; ?>

<?php if ($canManage): foreach ($payments as $payment): if ($payment['status'] === 'verified') continue; ?>
    <?= component('modal', [
        'id' => 'modal-edit-payment-' . (int) $payment['id'],
        'title' => 'Edit Pembayaran ' . $payment['payment_number'],
        'description' => 'Perbarui nominal, tanggal, metode, atau referensi.',
        'content' => '<form id="form-edit-payment-' . (int) $payment['id'] . '" action="' . e(url('/finance/payments/' . $payment['id'] . '/update')) . '" method="post" class="space-y-4">' . csrf_field()
            . '<div class="grid gap-4 sm:grid-cols-2">'
            . '<div><label for="edit-pay-amount-' . (int) $payment['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Nominal <span class="text-rose-500">*</span></label><input id="edit-pay-amount-' . (int) $payment['id'] . '" name="amount" type="text" inputmode="numeric" data-money required value="' . e((string) (int) $payment['amount']) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
            . '<div><label for="edit-pay-date-' . (int) $payment['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Tanggal bayar</label><input id="edit-pay-date-' . (int) $payment['id'] . '" name="paid_at" type="date" required value="' . e(date('Y-m-d', strtotime((string) $payment['paid_at']))) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
            . '<div><label for="edit-pay-method-' . (int) $payment['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Metode</label><select id="edit-pay-method-' . (int) $payment['id'] . '" name="method" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="bank_transfer" ' . selected($payment['method'], 'bank_transfer') . '>Transfer bank</option><option value="cash" ' . selected($payment['method'], 'cash') . '>Tunai</option><option value="other" ' . selected($payment['method'], 'other') . '>Lainnya</option></select></div>'
            . '<div><label for="edit-pay-reference-' . (int) $payment['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Referensi</label><input id="edit-pay-reference-' . (int) $payment['id'] . '" name="reference" maxlength="150" value="' . e((string) ($payment['reference'] ?? '')) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
            . '</div>'
            . '<div><label for="edit-pay-notes-' . (int) $payment['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan</label><textarea id="edit-pay-notes-' . (int) $payment['id'] . '" name="notes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">' . e((string) ($payment['notes'] ?? '')) . '</textarea></div></form>',
        'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-edit-payment-' . (int) $payment['id'] . '" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan perubahan</button>',
    ]) ?>
<?php endforeach; endif; ?>
