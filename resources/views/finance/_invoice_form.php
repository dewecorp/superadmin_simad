<?php
$customers = $customers ?? [];
$invoice = $invoice ?? null;
$items = $items ?? [['description' => '', 'quantity' => 1, 'unit_price' => '']];
$formId = $formId ?? 'invoice-form';
$formAction = $formAction ?? url('/finance/invoices');
$suffix = $suffix ?? 'new';
$dueDefault = date('Y-m-d', strtotime('+' . (int) setting('invoice_due_days', 14) . ' days'));
?>
<form id="<?= e($formId) ?>" action="<?= e($formAction) ?>" method="post" class="space-y-4" data-invoice-form>
    <?= csrf_field() ?>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label for="inv-customer-<?= e($suffix) ?>" class="mb-1.5 block text-xs font-medium text-slate-700">Pelanggan <span class="text-rose-500">*</span></label>
            <?php if ($invoice): ?>
                <p class="rounded-xl bg-slate-50 px-3.5 py-2.5 text-sm text-slate-700"><?= e($customerName ?? '') ?></p>
            <?php else: ?>
            <select id="inv-customer-<?= e($suffix) ?>" name="customer_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Pilih pelanggan</option>
                <?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>"><?= e($customer['name']) ?> — <?= e($customer['customer_number']) ?></option><?php endforeach; ?>
            </select>
            <?php endif; ?>
        </div>
        <div><label for="inv-issue-<?= e($suffix) ?>" class="mb-1.5 block text-xs font-medium text-slate-700">Tanggal terbit</label><input id="inv-issue-<?= e($suffix) ?>" name="issue_date" type="date" value="<?= e($invoice['issue_date'] ?? date('Y-m-d')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label for="inv-due-<?= e($suffix) ?>" class="mb-1.5 block text-xs font-medium text-slate-700">Jatuh tempo</label><input id="inv-due-<?= e($suffix) ?>" name="due_date" type="date" value="<?= e($invoice['due_date'] ?? $dueDefault) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
    </div>
    <div>
        <div class="mb-2 flex items-center justify-between">
            <span class="text-xs font-medium text-slate-700">Item invoice</span>
            <button type="button" data-add-item class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-[11px] font-medium text-slate-600 hover:bg-slate-50">Tambah item</button>
        </div>
        <div data-invoice-items class="space-y-2">
            <?php foreach ($items as $item): ?>
            <div class="grid gap-2 rounded-xl border border-slate-100 p-3 sm:grid-cols-12" data-item="1">
                <div class="sm:col-span-6"><input name="descriptions[]" placeholder="Deskripsi item" required value="<?= e((string) ($item['description'] ?? '')) ?>" class="w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs"></div>
                <div class="sm:col-span-2"><input name="quantities[]" type="number" min="1" value="<?= (int) ($item['quantity'] ?? 1) ?>" class="w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs"></div>
                <div class="sm:col-span-3"><input name="unit_prices[]" type="text" inputmode="numeric" data-money placeholder="Harga satuan" required value="<?= e((string) (int) ($item['unit_price'] ?? 0)) ?>" class="w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs"></div>
                <div class="sm:col-span-1"><button type="button" class="w-full rounded-lg border border-slate-200 px-2 py-2 text-xs text-rose-600" data-remove-item>Hapus</button></div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            <div><label for="inv-discount-<?= e($suffix) ?>" class="mb-1.5 block text-xs font-medium text-slate-700">Diskon manual</label><input id="inv-discount-<?= e($suffix) ?>" name="discount_amount" type="text" inputmode="numeric" data-money value="<?= e((string) (int) ($invoice['discount_amount'] ?? 0)) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
            <div><label for="inv-notes-<?= e($suffix) ?>" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan</label><input id="inv-notes-<?= e($suffix) ?>" name="notes" value="<?= e((string) ($invoice['notes'] ?? '')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        </div>
    </div>
    <p class="rounded-xl bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-500">Pajak mengikuti pengaturan (<?= e(setting('tax_percent', 0)) ?>%). Invoice manual tidak otomatis mengubah masa lisensi; gunakan perpanjangan lisensi atau langganan untuk itu.</p>
</form>
<script>
(function () {
    const form = document.currentScript.previousElementSibling;
    if (!form || !form.matches('[data-invoice-form]')) return;
    const container = form.querySelector('[data-invoice-items]');
    const addButton = form.querySelector('[data-add-item]');
    if (!container || !addButton) return;
    addButton.addEventListener('click', () => {
        const item = container.querySelector('[data-item]').cloneNode(true);
        item.querySelectorAll('input').forEach((input) => {
            input.value = input.name === 'quantities[]' ? '1' : '';
        });
        container.appendChild(item);
        window.SBM?.initMoneyInputs(item);
    });
    container.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-item]');
        if (!button) return;
        if (container.querySelectorAll('[data-item]').length <= 1) return;
        button.closest('[data-item]').remove();
    });
})();
</script>
