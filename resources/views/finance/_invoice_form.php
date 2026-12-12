<?php $customers = $customers ?? []; ?>
<form id="invoice-form" action="<?= e(url('/finance/invoices')) ?>" method="post" class="space-y-4">
    <?= csrf_field() ?>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label for="inv-customer" class="mb-1.5 block text-xs font-medium text-slate-700">Pelanggan <span class="text-rose-500">*</span></label>
            <select id="inv-customer" name="customer_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Pilih pelanggan</option>
                <?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>"><?= e($customer['name']) ?> — <?= e($customer['customer_number']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div><label for="inv-issue" class="mb-1.5 block text-xs font-medium text-slate-700">Tanggal terbit</label><input id="inv-issue" name="issue_date" type="date" value="<?= date('Y-m-d') ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label for="inv-due" class="mb-1.5 block text-xs font-medium text-slate-700">Jatuh tempo</label><input id="inv-due" name="due_date" type="date" value="<?= date('Y-m-d', strtotime('+' . (int) setting('invoice_due_days', 14) . ' days')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
    </div>
    <div>
        <div class="mb-2 flex items-center justify-between">
            <span class="text-xs font-medium text-slate-700">Item invoice</span>
            <button type="button" id="invoice-add-item" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-[11px] font-medium text-slate-600 hover:bg-slate-50">Tambah item</button>
        </div>
        <div id="invoice-items" class="space-y-2">
            <div class="grid gap-2 rounded-xl border border-slate-100 p-3 sm:grid-cols-12" data-item="1">
                <div class="sm:col-span-6"><input name="descriptions[]" placeholder="Deskripsi item" required class="w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs"></div>
                <div class="sm:col-span-2"><input name="quantities[]" type="number" min="1" value="1" class="w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs"></div>
                <div class="sm:col-span-3"><input name="unit_prices[]" type="text" inputmode="numeric" data-money placeholder="Harga satuan" required class="w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs"></div>
                <div class="sm:col-span-1"><button type="button" class="w-full rounded-lg border border-slate-200 px-2 py-2 text-xs text-rose-600" data-remove-item>Hapus</button></div>
            </div>
        </div>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            <div><label for="inv-discount" class="mb-1.5 block text-xs font-medium text-slate-700">Diskon manual</label><input id="inv-discount" name="discount_amount" type="text" inputmode="numeric" data-money value="0" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
            <div><label for="inv-notes" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan</label><input id="inv-notes" name="notes" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        </div>
    </div>
    <p class="rounded-xl bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-500">Pajak mengikuti pengaturan (<?= e(setting('tax_percent', 0)) ?>%). Invoice manual tidak otomatis mengubah masa lisensi; gunakan perpanjangan lisensi atau langganan untuk itu.</p>
</form>
