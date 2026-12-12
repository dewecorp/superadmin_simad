<?php
$promo = $promo ?? [];
$isEdit = !empty($promo);
$formId = $formId ?? 'promo-form';
$packages = $packages ?? [];
?>
<form id="<?= e($formId) ?>" action="<?= e($action ?? url('/promos')) ?>" method="post" class="space-y-4">
    <?= csrf_field() ?>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="<?= e($formId) ?>-code" class="mb-1.5 block text-xs font-medium text-slate-700">Kode promo <span class="text-rose-500">*</span></label>
            <?php if ($isEdit): ?>
                <input id="<?= e($formId) ?>-code" value="<?= e($promo['code']) ?>" disabled class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 font-mono text-sm text-slate-500">
            <?php else: ?>
                <input id="<?= e($formId) ?>-code" name="code" required maxlength="60" placeholder="HEMAT2026" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 font-mono text-sm uppercase">
            <?php endif; ?>
        </div>
        <div>
            <label for="<?= e($formId) ?>-name" class="mb-1.5 block text-xs font-medium text-slate-700">Nama promo <span class="text-rose-500">*</span></label>
            <input id="<?= e($formId) ?>-name" name="name" required maxlength="150" value="<?= e($promo['name'] ?? '') ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="<?= e($formId) ?>-type" class="mb-1.5 block text-xs font-medium text-slate-700">Jenis diskon</label>
            <select id="<?= e($formId) ?>-type" name="discount_type" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="percent" <?= selected($promo['discount_type'] ?? 'percent', 'percent') ?>>Persen</option>
                <option value="fixed" <?= selected($promo['discount_type'] ?? '', 'fixed') ?>>Nominal</option>
            </select>
        </div>
        <div>
            <label for="<?= e($formId) ?>-value" class="mb-1.5 block text-xs font-medium text-slate-700">Nilai diskon <span class="text-rose-500">*</span></label>
            <input id="<?= e($formId) ?>-value" name="discount_value" type="number" min="0" step="0.01" required value="<?= e((string) ($promo['discount_value'] ?? '')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="<?= e($formId) ?>-starts" class="mb-1.5 block text-xs font-medium text-slate-700">Mulai</label>
            <input id="<?= e($formId) ?>-starts" name="starts_at" type="date" value="<?= e($promo['starts_at'] ?? '') ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="<?= e($formId) ?>-ends" class="mb-1.5 block text-xs font-medium text-slate-700">Berakhir</label>
            <input id="<?= e($formId) ?>-ends" name="ends_at" type="date" value="<?= e($promo['ends_at'] ?? '') ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="<?= e($formId) ?>-quota" class="mb-1.5 block text-xs font-medium text-slate-700">Kuota</label>
            <input id="<?= e($formId) ?>-quota" name="quota" type="number" min="1" value="<?= e((string) ($promo['quota'] ?? '')) ?>" placeholder="Tanpa batas" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="<?= e($formId) ?>-min" class="mb-1.5 block text-xs font-medium text-slate-700">Minimum belanja</label>
            <input id="<?= e($formId) ?>-min" name="min_amount" type="text" inputmode="numeric" data-money value="<?= e((string) ($promo['min_amount'] ?? 0)) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="<?= e($formId) ?>-package" class="mb-1.5 block text-xs font-medium text-slate-700">Paket</label>
            <select id="<?= e($formId) ?>-package" name="package_id" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Semua paket</option>
                <?php foreach ($packages as $package): ?><option value="<?= (int) $package['id'] ?>" <?= selected($promo['package_id'] ?? '', $package['id']) ?>><?= e($package['name']) ?> — <?= e($package['product_name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="<?= e($formId) ?>-eligible" class="mb-1.5 block text-xs font-medium text-slate-700">Jenis pelanggan</label>
            <select id="<?= e($formId) ?>-eligible" name="eligible_type" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Semua</option>
                <option value="institution" <?= selected($promo['eligible_type'] ?? '', 'institution') ?>>Madrasah</option>
                <option value="foundation" <?= selected($promo['eligible_type'] ?? '', 'foundation') ?>>Yayasan</option>
            </select>
        </div>
        <div>
            <label for="<?= e($formId) ?>-status" class="mb-1.5 block text-xs font-medium text-slate-700">Status</label>
            <select id="<?= e($formId) ?>-status" name="status" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="active" <?= selected($promo['status'] ?? 'active', 'active') ?>>Aktif</option>
                <option value="inactive" <?= selected($promo['status'] ?? '', 'inactive') ?>>Tidak Aktif</option>
            </select>
        </div>
        <div class="sm:col-span-2">
            <label for="<?= e($formId) ?>-notes" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan</label>
            <textarea id="<?= e($formId) ?>-notes" name="notes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><?= e($promo['notes'] ?? '') ?></textarea>
        </div>
    </div>
</form>
