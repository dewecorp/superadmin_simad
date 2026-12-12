<?php
$license = $license ?? [];
$isEdit = !empty($isEdit);
$isOpenEnded = $isEdit && (
    App\Services\LicenseService::isPerpetual($license)
    || (int) ($license['package_is_internal'] ?? 0) === 1
    || ($license['package_sale_model'] ?? '') === 'perpetual'
);
$formId = $formId ?? 'license-form';
$customers = $customers ?? [];
$packages = $packages ?? [];
$installations = $installations ?? [];
?>
<form id="<?= e($formId) ?>" action="<?= e($action ?? url('/licenses')) ?>" method="post" class="space-y-4">
    <?= csrf_field() ?>
    <div class="grid gap-4 sm:grid-cols-2">
        <?php if (!$isEdit): ?>
        <div class="sm:col-span-2">
            <label for="l-customer" class="mb-1.5 block text-xs font-medium text-slate-700">Pelanggan <span class="text-rose-500">*</span></label>
            <select id="l-customer" name="customer_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Pilih pelanggan</option>
                <?php foreach ($customers as $customer): ?>
                    <option value="<?= (int) $customer['id'] ?>" <?= selected(old('customer_id'), $customer['id']) ?>><?= e($customer['name']) ?><?= !empty($customer['customer_number']) ? ' — ' . e($customer['customer_number']) : '' ?> (<?= ($customer['type'] ?? 'institution') === 'foundation' ? 'Yayasan' : 'Madrasah' ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="sm:col-span-2">
            <label for="l-package" class="mb-1.5 block text-xs font-medium text-slate-700">Paket <span class="text-rose-500">*</span></label>
            <select id="l-package" name="package_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Pilih paket aktif</option>
                <?php foreach ($packages as $package): ?>
                    <?php $packageSelected = old('package_id', $isEdit ? ($license['package_id'] ?? null) : null); ?>
                    <option value="<?= (int) $package['id'] ?>" <?= selected($packageSelected, $package['id']) ?>><?= e($package['name']) ?> — <?= e($package['product_name'] ?? '') ?> · <?= (int) $package['duration_days'] ?> hari · <?= (float) $package['regular_price'] > 0 ? money($package['regular_price']) : 'harga belum diatur' ?></option>
                <?php endforeach; ?>
            </select>
            <p class="mt-1 text-[10px] text-slate-400">Mengganti paket ikut menyesuaikan model lisensi, masa berlaku, dan hak update. Riwayat perubahan tetap dicatat.</p>
            <?php if (empty($packages)): ?><p class="mt-1 text-[10px] text-rose-600">Belum ada paket aktif. Aktifkan dan atur harga paket terlebih dahulu.</p><?php endif; ?>
        </div>
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label for="l-domain" class="mb-1.5 block text-xs font-medium text-slate-700">URL SIMAD lengkap <span class="text-rose-500">*</span></label>
            <input id="l-domain" name="domain" required value="<?= e($license['domain'] ?? old('domain')) ?>" placeholder="https://simad.sekolah.sch.id" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            <p class="mt-1 text-[10px] text-slate-400">Sertakan https:// dan subfolder bila ada, contoh: https://simad.sekolah.sch.id/simad. Verifikasi aktivasi hanya mencocokkan host.</p>
        </div>
        <div>
            <label for="l-installation" class="mb-1.5 block text-xs font-medium text-slate-700">Installation ID SIMAD <span class="font-normal text-slate-400">(penting untuk sinkron)</span></label>
            <input id="l-installation" name="installation_id" value="<?= e($license['installation_public_id'] ?? old('installation_id')) ?>" placeholder="Tempel ID dari halaman Lisensi SIMAD, contoh: INS-2026-XXXXXXXX" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" <?= ($isEdit && !empty($license['activated_at'])) ? 'readonly' : '' ?>>
            <p class="mt-1 text-[10px] text-slate-500">
                <?php if ($isEdit && !empty($license['activated_at'])): ?>
                    Installation ID terkunci karena lisensi sudah diaktivasi.
                <?php else: ?>
                    Jika SIMAD sudah punya Installation ID, <strong>wajib tempel di sini</strong> agar sama. Kosongkan hanya bila instalasi baru dan belum ada ID dari SIMAD.
                <?php endif; ?>
            </p>
        </div>
        <div>
            <label for="l-fingerprint" class="mb-1.5 block text-xs font-medium text-slate-700">Fingerprint (opsional)</label>
            <input id="l-fingerprint" name="fingerprint" value="<?= e($license['fingerprint'] ?? old('fingerprint')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <?php if (!$isEdit): ?>
        <div>
            <label for="l-model" class="mb-1.5 block text-xs font-medium text-slate-700">Model lisensi</label>
            <select id="l-model" name="license_type" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <?php foreach (['subscription' => 'Langganan', 'perpetual' => 'Perpetual / lifetime', 'trial' => 'Trial', 'internal' => 'Internal (Owner)'] as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= selected(old('license_type', 'subscription'), $value) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="mt-1 text-[10px] text-slate-400">Internal/trial hanya untuk paket bertanda sesuai.</p>
        </div>
        <div>
            <label for="l-entitlement" class="mb-1.5 block text-xs font-medium text-slate-700">Hak update</label>
            <select id="l-entitlement" name="update_entitlement" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <?php foreach (['included' => 'Termasuk', 'none' => 'Tanpa update', 'paid_upgrade' => 'Upgrade berbayar'] as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= selected(old('update_entitlement', 'included'), $value) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <?php if (!$isEdit): ?>
        <div>
            <label for="l-starts" class="mb-1.5 block text-xs font-medium text-slate-700">Mulai berlaku</label>
            <input id="l-starts" name="starts_at" type="date" value="<?= e(old('starts_at', date('Y-m-d'))) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="l-ends" class="mb-1.5 block text-xs font-medium text-slate-700">Berakhir</label>
            <input id="l-ends" name="ends_at" type="date" value="<?= e(old('ends_at')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            <p class="mt-1 text-[10px] text-slate-400">Kosongkan untuk mengikuti durasi paket.</p>
        </div>
        <?php else: ?>
        <div>
            <label for="l-starts" class="mb-1.5 block text-xs font-medium text-slate-700">Mulai berlaku</label>
            <input id="l-starts" name="starts_at" type="date" required value="<?= e($license['starts_at'] ?? '') ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="l-ends" class="mb-1.5 block text-xs font-medium text-slate-700">Berakhir</label>
            <input id="l-ends" name="ends_at" type="date" value="<?= e(old('ends_at', ((string) ($license['ends_at'] ?? '') >= '9000-01-01' ? '' : ($license['ends_at'] ?? '')))) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            <p class="mt-1 text-[10px] text-slate-400">Kosongkan untuk paket internal/perpetual atau agar mengikuti durasi paket.</p>
        </div>
        <?php endif; ?>
        <div>
            <label for="l-grace" class="mb-1.5 block text-xs font-medium text-slate-700">Toleransi offline (hari)</label>
            <input id="l-grace" name="offline_grace_days" type="number" min="0" value="<?= e($license['offline_grace_days'] ?? setting('license_offline_grace_days', 30)) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="l-interval" class="mb-1.5 block text-xs font-medium text-slate-700">Interval validasi (jam)</label>
            <input id="l-interval" name="validation_interval_hours" type="number" min="1" value="<?= e($license['validation_interval_hours'] ?? setting('license_validation_interval_hours', 24)) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label for="l-notes" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan internal</label>
            <textarea id="l-notes" name="notes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><?= e($license['notes'] ?? old('notes')) ?></textarea>
        </div>
    </div>
</form>
