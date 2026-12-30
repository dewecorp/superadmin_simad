<?php use App\Core\Auth; $canManage = Auth::can('finance.manage'); ?>
<?= component('page-header', [
    'title' => 'Tagihan',
    'subtitle' => 'Invoice manual maupun otomatis. Hak layanan hanya aktif setelah pembayaran diverifikasi.',
    'actions' => ($canManage ? '<button type="button" data-modal-open="modal-create-invoice" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Invoice manual</button>' : '')
        . '<a href="' . e(url('/finance/payments')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Pembayaran</a>',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Belum dibayar</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['unpaid'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Menunggu verifikasi</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $counts['waiting'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Lunas</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['paid'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Total piutang</p><p class="mt-1.5 text-lg font-semibold text-slate-900"><?= money($counts['receivables']) ?></p></div>
</div>

<form action="<?= e(url('/finance/invoices')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card md:grid-cols-12">
    <div class="relative md:col-span-4"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nomor invoice, pelanggan..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua status</option><?php foreach (['unpaid','waiting_verification','paid','cancelled'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
    <select name="type" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua jenis</option><option value="new" <?= selected($type, 'new') ?>>Baru</option><option value="renewal" <?= selected($type, 'renewal') ?>>Perpanjangan</option><option value="custom" <?= selected($type, 'custom') ?>>Manual</option></select>
    <select name="customer_id" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-3"><option value="">Semua pelanggan</option><?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>" <?= selected($customerFilter, $customer['id']) ?>><?= e($customer['name']) ?></option><?php endforeach; ?></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-1">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> invoice</p></div>
    <?php if (empty($invoices)): ?>
        <?= component('empty-state', ['icon' => 'receipt-text', 'title' => 'Belum ada invoice', 'message' => 'Buat invoice manual atau dari langganan.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1000px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Jenis</th><th class="px-4 py-3">Terbit / Jatuh Tempo</th><th class="px-4 py-3">Total</th><th class="px-4 py-3">Dibayar</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($invoices as $index => $invoice): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/finance/invoices/' . $invoice['id'])) ?>" class="font-medium text-slate-800 hover:text-navy-700"><?= e($invoice['invoice_number']) ?></a><p class="text-[10px] text-slate-400"><?= $invoice['subscription_id'] ? 'Langganan' : 'Manual' ?><?= $invoice['period_start'] ? ' · ' . e(date_id($invoice['period_start'])) . '–' . e(date_id($invoice['period_end'])) : '' ?></p></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $invoice['customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($invoice['customer_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($invoice['customer_number']) ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= match($invoice['invoice_type'] ?? 'custom') { 'renewal' => 'Perpanjangan', 'new' => 'Baru', 'perpetual' => 'Jual Putus', 'update_upgrade' => 'Upgrade Update', default => 'Manual' } ?></td>
                    <td class="px-4 py-3"><p class="text-slate-600"><?= e(date_id($invoice['issue_date'])) ?></p><p class="text-[10px] <?= $invoice['status'] !== 'paid' && $invoice['due_date'] < date('Y-m-d') ? 'text-rose-600' : 'text-slate-400' ?>">JT <?= e(date_id($invoice['due_date'])) ?></p></td>
                    <td class="px-4 py-3 font-medium text-slate-700"><?= money($invoice['total_amount']) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= money($invoice['paid_amount']) ?></td>
                    <td class="px-4 py-3"><?= badge($invoice['status']) ?></td>
                    <td class="px-4 py-3 text-right">
                        <div class="flex items-center justify-end gap-1">
                            <a href="<?= e(url('/finance/invoices/' . $invoice['id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Detail"><i data-lucide="eye" class="h-4 w-4"></i></a>
                            <?php if ($canManage): ?>
                                <button type="button" data-modal-open="modal-edit-invoice-<?= (int) $invoice['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Edit"><i data-lucide="pencil" class="h-4 w-4"></i></button>
                                <form action="<?= e(url('/finance/invoices/' . $invoice['id'] . '/delete')) ?>" method="post" class="inline" data-confirm="Hapus invoice <?= e($invoice['invoice_number']) ?>? Tindakan ini tidak dapat dibatalkan." data-confirm-title="Hapus Invoice" data-confirm-button="Ya, hapus"><?= csrf_field() ?><button class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Hapus"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form>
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
    'id' => 'modal-create-invoice',
    'title' => 'Invoice Manual',
    'description' => 'Gunakan untuk biaya aktivasi, jasa, atau tagihan khusus di luar langganan.',
    'size' => 'max-w-3xl',
    'content' => App\Core\View::capture('finance/_invoice_form', ['customers' => $customers]),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="invoice-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Terbitkan invoice</button>',
]) ?>
<?php foreach ($invoices as $invoice): ?>
<?= component('modal', [
    'id' => 'modal-edit-invoice-' . (int) $invoice['id'],
    'title' => 'Edit Invoice ' . $invoice['invoice_number'],
    'description' => 'Perbarui tanggal, item, diskon, atau catatan. Nomor invoice tidak berubah.',
    'size' => 'max-w-3xl',
    'content' => App\Core\View::capture('finance/_invoice_form', [
        'customers' => $customers,
        'invoice' => $invoice,
        'customerName' => $invoice['customer_name'] . ' — ' . $invoice['customer_number'],
        'items' => $invoiceItems[(int) $invoice['id']] ?? [],
        'formId' => 'invoice-edit-form-' . (int) $invoice['id'],
        'formAction' => url('/finance/invoices/' . $invoice['id'] . '/update'),
        'suffix' => (string) (int) $invoice['id'],
    ]),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="invoice-edit-form-' . (int) $invoice['id'] . '" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan perubahan</button>',
]) ?>
<?php endforeach; ?>
<?php endif; ?>
