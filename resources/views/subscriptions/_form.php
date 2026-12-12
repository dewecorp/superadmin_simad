<?php
$formId = $formId ?? 'subscription-form';
$customers = $customers ?? [];
$packages = $packages ?? [];
$licenses = $licenses ?? [];
?>
<form id="<?= e($formId) ?>" action="<?= e(url('/subscriptions')) ?>" method="post" class="space-y-4">
    <?= csrf_field() ?>
    <div>
        <label for="sub-customer" class="mb-1.5 block text-xs font-medium text-slate-700">Pelanggan <span class="text-rose-500">*</span></label>
        <select id="sub-customer" name="customer_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            <option value="">Pilih pelanggan</option>
            <?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>" <?= selected(old('customer_id'), $customer['id']) ?>><?= e($customer['name']) ?> — <?= e($customer['customer_number']) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="sub-package" class="mb-1.5 block text-xs font-medium text-slate-700">Paket <span class="text-rose-500">*</span></label>
            <select id="sub-package" name="package_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Pilih paket</option>
                <?php foreach ($packages as $package): ?>
                    <?php $isPerpetual = ($package['sale_model'] ?? 'subscription') === 'perpetual'; ?>
                    <option value="<?= (int) $package['id'] ?>" <?= selected(old('package_id'), $package['id']) ?>><?= e($package['name']) ?> — <?= $isPerpetual ? 'Jual putus ' . money($package['perpetual_price']) : ((int) $package['duration_days'] . ' hari · ' . money($package['regular_price'])) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="mt-1 text-[10px] text-slate-400">Paket jual putus memakai harga sekali bayar dan lisensi wajib dipilih.</p>
        </div>
        <div>
            <label for="sub-license" class="mb-1.5 block text-xs font-medium text-slate-700">Lisensi (opsional)</label>
            <select id="sub-license" name="license_id" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Tanpa lisensi</option>
                <?php foreach ($licenses as $license): ?><option value="<?= (int) $license['id'] ?>" <?= selected(old('license_id'), $license['id']) ?>><?= e($license['license_number']) ?> — pelanggan #<?= (int) $license['customer_id'] ?> (<?= status_label($license['status']) ?>)</option><?php endforeach; ?>
            </select>
            <p class="mt-1 text-[10px] text-slate-400">Lisensi harus milik pelanggan yang sama.</p>
        </div>
        <div>
            <label for="sub-starts" class="mb-1.5 block text-xs font-medium text-slate-700">Mulai <span class="text-rose-500">*</span></label>
            <input id="sub-starts" name="starts_at" type="date" required value="<?= e(old('starts_at', date('Y-m-d'))) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="sub-ends" class="mb-1.5 block text-xs font-medium text-slate-700">Berakhir</label>
            <input id="sub-ends" name="ends_at" type="date" value="<?= e(old('ends_at')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            <p class="mt-1 text-[10px] text-slate-400">Kosongkan untuk mengikuti durasi paket.</p>
        </div>
    </div>
    <label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="auto_renew" value="1" class="rounded border-slate-300" <?= checked(old('auto_renew')) ?>> Tandai untuk perpanjangan otomatis (kebijakan manual)</label>
    <div>
        <label for="sub-notes" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan</label>
        <textarea id="sub-notes" name="notes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea>
    </div>
    <p class="rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">Tagihan dibuat sebagai draf. Langganan berkala aktif setelah pembayaran diverifikasi; paket jual putus mengaktifkan lisensi lifetime setelah pembayaran diverifikasi.</p>
</form>
