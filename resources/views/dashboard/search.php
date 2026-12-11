<?= component('page-header', ['title' => 'Pencarian', 'subtitle' => $query !== '' ? 'Hasil untuk “' . $query . '”' : 'Masukkan minimal 2 karakter untuk mencari.']) ?>

<form action="<?= e(url('/search')) ?>" method="get" class="mb-5 flex gap-2">
    <div class="relative flex-1">
        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
        <input type="search" name="q" value="<?= e($query) ?>" autofocus placeholder="Nama lembaga, nomor pelanggan, kontak, nomor lisensi, invoice..." class="w-full rounded-xl border border-slate-200 bg-white py-3 pl-10 pr-4 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10">
    </div>
    <button class="rounded-xl bg-navy-900 px-5 py-3 text-sm font-semibold text-white">Cari</button>
</form>

<?php if ($query !== '' && mb_strlen($query) < 2): ?>
    <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">Kata kunci terlalu pendek.</div>
<?php elseif ($query !== ''): ?>
    <div class="space-y-5">
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-100 px-5 py-3"><h2 class="text-sm font-semibold text-slate-900">Pelanggan <span class="ml-1 text-xs font-normal text-slate-400"><?= count($customers) ?></span></h2></div>
            <?php if (empty($customers)): ?>
                <p class="px-5 py-5 text-xs text-slate-400">Tidak ada pelanggan yang cocok.</p>
            <?php else: ?>
                <div class="divide-y divide-slate-50">
                    <?php foreach ($customers as $customer): ?>
                    <a href="<?= e(url('/customers/' . $customer['id'])) ?>" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                        <div class="grid h-8 w-8 place-items-center rounded-full bg-navy-50 text-[10px] font-semibold text-navy-800"><?= e(initials($customer['name'])) ?></div>
                        <div class="min-w-0 flex-1"><p class="truncate text-xs font-medium text-slate-800"><?= e($customer['name']) ?></p><p class="text-[10px] text-slate-400"><?= e($customer['customer_number']) ?> · <?= e($customer['phone'] ?? '') ?></p></div>
                        <?= badge($customer['status']) ?>
                    </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-100 px-5 py-3"><h2 class="text-sm font-semibold text-slate-900">Lisensi <span class="ml-1 text-xs font-normal text-slate-400"><?= count($licenses) ?></span></h2></div>
            <?php if (empty($licenses)): ?>
                <p class="px-5 py-5 text-xs text-slate-400">Tidak ada lisensi yang cocok.</p>
            <?php else: ?>
                <div class="divide-y divide-slate-50">
                    <?php foreach ($licenses as $license): ?>
                    <a href="<?= e(url('/licenses/' . $license['id'])) ?>" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                        <div class="grid h-8 w-8 place-items-center rounded-full bg-emerald-50 text-emerald-700"><i data-lucide="key-round" class="h-4 w-4"></i></div>
                        <div class="min-w-0 flex-1"><p class="truncate text-xs font-medium text-slate-800"><?= e($license['license_number']) ?> · <?= e($license['customer_name']) ?></p><p class="text-[10px] text-slate-400"><?= e($license['domain']) ?> · berakhir <?= e(date_id($license['ends_at'])) ?></p></div>
                        <?= badge($license['status']) ?>
                    </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-100 px-5 py-3"><h2 class="text-sm font-semibold text-slate-900">Invoice <span class="ml-1 text-xs font-normal text-slate-400"><?= count($invoices) ?></span></h2></div>
            <?php if (empty($invoices)): ?>
                <p class="px-5 py-5 text-xs text-slate-400">Tidak ada invoice yang cocok.</p>
            <?php else: ?>
                <div class="divide-y divide-slate-50">
                    <?php foreach ($invoices as $invoice): ?>
                    <a href="<?= e(url('/finance/invoices/' . $invoice['id'])) ?>" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                        <div class="grid h-8 w-8 place-items-center rounded-full bg-sky-50 text-sky-700"><i data-lucide="receipt-text" class="h-4 w-4"></i></div>
                        <div class="min-w-0 flex-1"><p class="truncate text-xs font-medium text-slate-800"><?= e($invoice['invoice_number']) ?> · <?= e($invoice['customer_name']) ?></p><p class="text-[10px] text-slate-400">Jatuh tempo <?= e(date_id($invoice['due_date'])) ?></p></div>
                        <div class="text-right"><p class="text-xs font-semibold text-slate-800"><?= money($invoice['total_amount']) ?></p><p class="mt-0.5"><?= badge($invoice['status']) ?></p></div>
                    </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>
