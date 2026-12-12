<?php
use App\Core\Auth;
$canManage = Auth::can('finance.manage');
$canVerify = Auth::can('finance.verify');
$payable = !in_array($invoice['status'], ['paid', 'cancelled'], true);
$paidAmount = array_sum(array_map(static fn ($payment) => $payment['status'] === 'verified' ? (float) $payment['amount'] : 0, $payments));
$remaining = max(0, (float) $invoice['total_amount'] - $paidAmount);
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
    <div class="flex items-start gap-3">
        <a href="<?= e(url('/finance/invoices')) ?>" class="mt-0.5 rounded-xl border border-slate-200 bg-white p-2 text-slate-500 hover:bg-slate-50"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
        <div class="flex items-start gap-3">
            <div class="grid h-12 w-12 place-items-center rounded-2xl bg-navy-900 text-white"><i data-lucide="receipt-text" class="h-6 w-6"></i></div>
            <div>
                <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-semibold tracking-tight text-slate-900"><?= e($invoice['invoice_number']) ?></h1><?= badge($invoice['status']) ?></div>
                <p class="mt-1 text-xs text-slate-500"><?= e($invoice['customer_name']) ?> · <?= e($invoice['customer_number']) ?><?= $invoice['subscription_number'] ? ' · ' . e($invoice['subscription_number']) : '' ?></p>
            </div>
        </div>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="<?= e(url('/finance/invoices/' . $invoice['id'] . '/print')) ?>" target="_blank" rel="noopener" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"><i data-lucide="printer" class="mr-1 inline h-3.5 w-3.5"></i>Cetak</a>
        <?php if ($canManage && $payable): ?>
            <button type="button" data-modal-open="modal-payment" class="rounded-xl bg-navy-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-navy-800">Catat pembayaran</button>
            <form action="<?= e(url('/finance/invoices/' . $invoice['id'] . '/cancel')) ?>" method="post" data-confirm="Batalkan invoice ini? Invoice tidak dapat menerima pembayaran baru." data-confirm-title="Batalkan Invoice">
                <?= csrf_field() ?><button class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50">Batalkan</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="grid gap-5 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card lg:col-span-2">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Rincian Tagihan</h2>
                <p class="text-[11px] text-slate-400">Terbit <?= e(date_id($invoice['issue_date'])) ?> · jatuh tempo <?= e(date_id($invoice['due_date'])) ?><?= $invoice['period_start'] ? ' · periode ' . e(date_id($invoice['period_start'])) . '–' . e(date_id($invoice['period_end'])) : '' ?></p>
            </div>
            <?php if ($promo): ?><span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-medium text-emerald-700">Promo <?= e($promo['code']) ?></span><?php endif; ?>
        </div>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[500px] text-left text-xs">
                <thead class="border-b border-slate-100 text-[10px] uppercase text-slate-400"><tr><th class="w-10 pb-2">No</th><th class="pb-2">Deskripsi</th><th class="pb-2 text-right">Qty</th><th class="pb-2 text-right">Harga</th><th class="pb-2 text-right">Jumlah</th></tr></thead>
                <tbody class="divide-y divide-slate-50">
                    <?php foreach ($items as $index => $item): ?>
                    <tr><td class="py-2.5 text-slate-400"><?= $index + 1 ?></td><td class="py-2.5 text-slate-700"><?= e($item['description']) ?></td><td class="py-2.5 text-right text-slate-500"><?= (int) $item['quantity'] ?></td><td class="py-2.5 text-right text-slate-500"><?= money($item['unit_price']) ?></td><td class="py-2.5 text-right font-medium text-slate-700"><?= money($item['amount']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <dl class="mt-4 ml-auto max-w-xs space-y-2 border-t border-slate-100 pt-3 text-xs">
            <div class="flex justify-between"><dt class="text-slate-400">Subtotal</dt><dd class="text-slate-700"><?= money($invoice['subtotal']) ?></dd></div>
            <?php if ((float) $invoice['discount_amount'] > 0): ?><div class="flex justify-between"><dt class="text-slate-400">Diskon</dt><dd class="text-emerald-700">-<?= money($invoice['discount_amount']) ?></dd></div><?php endif; ?>
            <?php if ((float) $invoice['tax_amount'] > 0): ?><div class="flex justify-between"><dt class="text-slate-400">Pajak</dt><dd class="text-slate-700"><?= money($invoice['tax_amount']) ?></dd></div><?php endif; ?>
            <div class="flex justify-between border-t border-slate-100 pt-2"><dt class="font-semibold text-slate-700">Total</dt><dd class="text-base font-semibold text-slate-900"><?= money($invoice['total_amount']) ?></dd></div>
            <div class="flex justify-between"><dt class="text-slate-400">Terverifikasi</dt><dd class="text-emerald-700"><?= money($paidAmount) ?></dd></div>
            <div class="flex justify-between"><dt class="text-slate-400">Sisa</dt><dd class="font-medium <?= $remaining > 0 ? 'text-rose-600' : 'text-emerald-700' ?>"><?= money($remaining) ?></dd></div>
        </dl>
        <?php if ($invoice['notes']): ?><div class="mt-4 rounded-xl bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-600"><?= nl2br(e($invoice['notes'])) ?></div><?php endif; ?>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Pelanggan</h2>
        <dl class="mt-4 space-y-3 text-xs">
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Nama</dt><dd class="text-right font-medium text-slate-700"><?= e($invoice['customer_name']) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">WhatsApp</dt><dd class="text-right text-slate-700"><?= e($invoice['phone'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Email</dt><dd class="truncate text-right text-slate-700"><?= e($invoice['email'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Alamat</dt><dd class="max-w-[60%] text-right text-slate-700"><?= nl2br(e($invoice['address'] ?: '—')) ?></dd></div>
        </dl>
        <div class="mt-4 rounded-xl bg-slate-50 p-3 text-[11px] text-slate-600">
            <p class="font-semibold text-slate-700">Rekening tujuan</p>
            <p class="mt-1"><?= e(setting('bank_name', '—')) ?></p>
            <p><?= e(setting('bank_account_number', '—')) ?></p>
            <p><?= e(setting('bank_account_name', '—')) ?></p>
        </div>
        <a href="<?= e(url('/customers/' . $invoice['customer_id'])) ?>" class="mt-4 inline-flex text-xs font-medium text-navy-700 hover:underline">Buka pelanggan</a>
    </section>
</div>

<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
        <div><h2 class="text-sm font-semibold text-slate-900">Pembayaran</h2><p class="text-[11px] text-slate-400">Bukti transfer tidak mengaktifkan lisensi. Verifikasi manual wajib.</p></div>
        <?php if ($canManage && $payable): ?><button type="button" data-modal-open="modal-payment" class="text-[11px] font-medium text-navy-700 hover:underline">Catat pembayaran</button><?php endif; ?>
    </div>
    <?php if (empty($payments)): ?>
        <p class="px-5 py-6 text-center text-xs text-slate-400">Belum ada pembayaran tercatat.</p>
    <?php else: ?>
    <div class="divide-y divide-slate-50">
        <?php foreach ($payments as $payment): ?>
        <div class="px-5 py-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <div class="flex flex-wrap items-center gap-2"><p class="text-xs font-semibold text-slate-800"><?= e($payment['payment_number']) ?></p><?= badge($payment['status']) ?></div>
                    <p class="mt-1 text-[11px] text-slate-500"><?= money($payment['amount']) ?> · <?= e(date_id($payment['paid_at'])) ?> · <?= e($payment['method'] === 'bank_transfer' ? 'Transfer bank' : $payment['method']) ?><?= $payment['reference'] ? ' · ref ' . e($payment['reference']) : '' ?></p>
                    <p class="text-[10px] text-slate-400"><?= $payment['verifier_name'] ? 'Diproses ' . e($payment['verifier_name']) : 'Menunggu verifikasi' ?><?= $payment['rejection_reason'] ? ' · ' . e($payment['rejection_reason']) : '' ?></p>
                    <?php if (!empty($proofs[(int) $payment['id']])): ?>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <?php foreach ($proofs[(int) $payment['id']] as $proof): ?>
                                <a href="<?= e(url('/finance/proofs/' . $proof['id'])) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2 py-1 text-[10px] font-medium text-slate-600 hover:bg-slate-200"><i data-lucide="paperclip" class="h-3 w-3"></i><?= e($proof['original_name']) ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($canVerify && $payment['status'] === 'waiting_verification'): ?>
                <div class="flex items-center gap-2">
                    <form action="<?= e(url('/finance/payments/' . $payment['id'] . '/verify')) ?>" method="post" data-confirm="Verifikasi pembayaran ini? Hak lisensi/langganan akan diterapkan setelah verifikasi." data-confirm-title="Verifikasi Pembayaran">
                        <?= csrf_field() ?><button class="rounded-xl bg-emerald-600 px-3 py-2 text-[11px] font-semibold text-white hover:bg-emerald-700">Verifikasi</button>
                    </form>
                    <button type="button" data-modal-open="modal-reject-<?= (int) $payment['id'] ?>" class="rounded-xl border border-slate-200 px-3 py-2 text-[11px] font-medium text-rose-600 hover:bg-rose-50">Tolak</button>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<?php if ($canManage && $payable): ?>
<?= component('modal', [
    'id' => 'modal-payment',
    'title' => 'Catat Pembayaran',
    'description' => 'Unggah bukti transfer bila ada. Status menunggu verifikasi sampai disetujui finance.',
    'content' => '<form id="form-payment" action="' . e(url('/finance/invoices/' . $invoice['id'] . '/payment')) . '" method="post" enctype="multipart/form-data" class="space-y-4">' . csrf_field()
        . '<div class="grid gap-4 sm:grid-cols-2">'
        . '<div><label for="pay-amount" class="mb-1.5 block text-xs font-medium text-slate-700">Nominal <span class="text-rose-500">*</span></label><input id="pay-amount" name="amount" type="text" inputmode="numeric" data-money required value="' . e((string) (int) $remaining) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="pay-date" class="mb-1.5 block text-xs font-medium text-slate-700">Tanggal bayar</label><input id="pay-date" name="paid_at" type="date" required value="' . date('Y-m-d') . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="pay-method" class="mb-1.5 block text-xs font-medium text-slate-700">Metode</label><select id="pay-method" name="method" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="bank_transfer">Transfer bank</option><option value="cash">Tunai</option><option value="other">Lainnya</option></select></div>'
        . '<div><label for="pay-reference" class="mb-1.5 block text-xs font-medium text-slate-700">Referensi</label><input id="pay-reference" name="reference" maxlength="150" placeholder="Nomor transaksi / berita" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '</div>'
        . '<div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pay-proof">Bukti transfer <span class="font-normal text-slate-400">(JPG/PNG/PDF, maks 5 MB)</span></label><input id="pay-proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs"><span class="mt-1 block text-[10px] text-slate-400" data-file-name>Belum ada file</span></div>'
        . '<div><label for="pay-notes" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan</label><textarea id="pay-notes" name="notes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div>'
        . '<p class="rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">Mengunggah bukti tidak mengaktifkan atau memperpanjang lisensi. Hanya pembayaran yang diverifikasi yang diterapkan.</p></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-payment" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan pembayaran</button>',
]) ?>
<?php endif; ?>

<?php if ($canVerify): foreach ($payments as $payment): if ($payment['status'] !== 'waiting_verification') continue; ?>
    <?= component('modal', [
        'id' => 'modal-reject-' . (int) $payment['id'],
        'title' => 'Tolak Pembayaran',
        'description' => $payment['payment_number'] . ' · ' . money($payment['amount']),
        'content' => '<form id="form-reject-' . (int) $payment['id'] . '" action="' . e(url('/finance/payments/' . $payment['id'] . '/reject')) . '" method="post" class="space-y-4">' . csrf_field()
            . '<div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="reject-reason-' . (int) $payment['id'] . '">Alasan penolakan</label><textarea id="reject-reason-' . (int) $payment['id'] . '" name="reason" rows="3" required maxlength="255" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div></form>',
        'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-reject-' . (int) $payment['id'] . '" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white">Tolak pembayaran</button>',
    ]) ?>
<?php endforeach; endif; ?>
