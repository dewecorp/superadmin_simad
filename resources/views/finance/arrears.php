<?php ?>
<?= component('page-header', [
    'title' => 'Tunggakan',
    'subtitle' => 'Invoice belum lunas yang sudah melewati jatuh tempo. Tindak lanjuti tanpa menghapus data pelanggan.',
    'actions' => '<a href="' . e(url('/finance/payments')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Pembayaran</a><a href="' . e(url('/finance/invoices')) . '" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white">Semua tagihan</a>',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
    <div class="col-span-2 rounded-2xl border border-slate-200 bg-rose-50/70 p-4 shadow-card lg:col-span-1"><p class="text-[10px] uppercase tracking-wide text-slate-500">Total tunggakan</p><p class="mt-1.5 text-lg font-semibold text-rose-600"><?= money($total) ?></p><p class="text-[10px] text-slate-400"><?= count($rows) ?> invoice</p></div>
    <?php foreach ($buckets as $label => $value): ?>
        <div class="rounded-2xl border border-slate-200 bg-amber-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500"><?= e($label) ?> hari</p><p class="mt-1.5 text-sm font-semibold <?= $value > 0 ? 'text-slate-800' : 'text-slate-400' ?>"><?= money($value) ?></p></div>
    <?php endforeach; ?>
</div>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600">Daftar tunggakan</p></div>
    <?php if (empty($rows)): ?>
        <?= component('empty-state', ['icon' => 'circle-check', 'title' => 'Tidak ada tunggakan', 'message' => 'Semua invoice yang jatuh tempo sudah lunas.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[950px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Jatuh tempo</th><th class="px-4 py-3">Terlambat</th><th class="px-4 py-3">Total</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($rows as $index => $row): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= $index + 1 ?></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/finance/invoices/' . $row['id'])) ?>" class="font-medium text-navy-700 hover:underline"><?= e($row['invoice_number']) ?></a><p class="text-[10px] text-slate-400">Terbit <?= e(date_id($row['issue_date'])) ?></p></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $row['customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($row['customer_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($row['customer_number']) ?><?= $row['phone'] ? ' · ' . e($row['phone']) : '' ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= e(date_id($row['due_date'])) ?></td>
                    <td class="px-4 py-3"><span class="font-medium <?= (int) $row['days_overdue'] > 90 ? 'text-rose-600' : 'text-amber-600' ?>"><?= (int) $row['days_overdue'] ?> hari</span></td>
                    <td class="px-4 py-3 font-medium text-slate-800"><?= money($row['total_amount']) ?></td>
                    <td class="px-4 py-3"><?= badge($row['status']) ?></td>
                    <td class="px-4 py-3 text-right"><a href="<?= e(url('/finance/invoices/' . $row['id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Buka invoice"><i data-lucide="arrow-right" class="h-4 w-4"></i></a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
