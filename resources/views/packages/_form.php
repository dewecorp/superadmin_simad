<?php
$package = $package ?? [];
$packageId = (int) ($package['id'] ?? 0);
$packageFeatures = $features ?? [];
$featureGroups = $featureGroups ?? [];
$featureCodes = $featureCodes ?? [];
$formId = $formId ?? 'package-form';
$registryNames = [];
foreach ($featureGroups as $group) {
    foreach ($group as $feature) {
        $registryNames[] = $feature['name'];
    }
}
$extraFeatures = array_values(array_filter($packageFeatures, static fn ($value) => !in_array($value, $registryNames, true)));
?>
<form id="<?= e($formId) ?>" action="<?= e($action ?? url('/packages')) ?>" method="post" class="space-y-4">
    <?= csrf_field() ?>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2"><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-name">Nama paket <span class="text-rose-500">*</span></label><input id="pk-name" name="name" required value="<?= e($package['name'] ?? old('name')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-code">Kode <span class="text-rose-500">*</span></label><input id="pk-code" name="code" required value="<?= e($package['code'] ?? old('code')) ?>" placeholder="cloud-starter" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-product">Produk</label><select id="pk-product" name="product_id" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><?php foreach ($products ?? [] as $product): ?><option value="<?= (int) $product['id'] ?>" <?= selected($package['product_id'] ?? '', $product['id']) ?>><?= e($product['name']) ?></option><?php endforeach; ?></select></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-dist">Distribusi</label><select id="pk-dist" name="distribution" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="cloud" <?= selected($package['distribution'] ?? 'cloud', 'cloud') ?>>Cloud</option><option value="self_hosted" <?= selected($package['distribution'] ?? '', 'self_hosted') ?>>Self-Hosted</option></select></div>
        <div>
            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-sale-model">Model penjualan</label>
            <select id="pk-sale-model" name="sale_model" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="subscription" <?= selected($package['sale_model'] ?? 'subscription', 'subscription') ?>>Langganan berkala</option>
                <option value="perpetual" <?= selected($package['sale_model'] ?? '', 'perpetual') ?>>Jual putus (lifetime)</option>
            </select>
            <p class="mt-1 text-[10px] text-slate-400">Jual putus memakai harga perpetual dan lisensi berlaku selamanya.</p>
        </div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-status">Status</label><select id="pk-status" name="status" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="draft" <?= selected($package['status'] ?? 'draft', 'draft') ?>>Draf</option><option value="active" <?= selected($package['status'] ?? '', 'active') ?>>Aktif</option><option value="inactive" <?= selected($package['status'] ?? '', 'inactive') ?>>Tidak Aktif</option></select></div>
        <div class="sm:col-span-2 grid gap-2 rounded-xl border border-slate-200 bg-slate-50/60 p-3 sm:grid-cols-2">
            <label class="flex items-start gap-2 text-xs text-slate-600"><input type="checkbox" name="is_internal" value="1" <?= !empty($package['is_internal']) ? 'checked' : '' ?> class="mt-0.5 rounded border-slate-300"><span><strong class="text-slate-800">Paket Internal</strong><br>Fitur mengikuti centang di bawah, tanpa tagihan langganan.</span></label>
            <label class="flex items-start gap-2 text-xs text-slate-600"><input type="checkbox" name="is_trial" value="1" <?= !empty($package['is_trial']) ? 'checked' : '' ?> class="mt-0.5 rounded border-slate-300"><span><strong class="text-slate-800">Paket Trial</strong><br>Kombinasi fitur terbatas sesuai centang di bawah.</span></label>
        </div>
        <div class="sm:col-span-2 rounded-xl border border-slate-200 bg-slate-50/70 p-3" data-package-price-box>
            <p class="text-[10px] uppercase tracking-wide text-slate-400">Total harga reguler</p>
            <p class="mt-1 text-sm font-semibold text-slate-800">Rp <span data-package-total><?= number_format((int) ($package['regular_price'] ?? 0), 0, ',', '.') ?></span></p>
            <p class="mt-0.5 text-[10px] text-slate-400">Harga reguler = harga awal + biaya aktivasi.</p>
        </div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700">Harga awal</label><input type="text" inputmode="numeric" data-money data-package-base value="<?= e(max(0, (int) ($package['regular_price'] ?? 0) - (int) ($package['activation_fee'] ?? 0))) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700">Biaya aktivasi</label><input name="activation_fee" type="text" inputmode="numeric" data-money data-package-activation value="<?= e((int) ($package['activation_fee'] ?? 0)) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700">Harga reguler (otomatis)</label><input name="regular_price" type="text" inputmode="numeric" data-money data-package-regular required readonly value="<?= e((int) ($package['regular_price'] ?? 0)) ?>" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm"><p class="mt-1 text-[10px] text-slate-400">Harga awal + biaya aktivasi.</p></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700">Persentase harga per tahun (%)</label><input type="number" min="0" max="100" step="0.01" value="<?= e(($package['regular_price'] ?? 0) > 0 ? round(((int) ($package['update_upgrade_price'] ?? 0) / max(1, (int) ($package['regular_price'] ?? 0))) * 100, 2) : 0) ?>" data-package-yearly-percent class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="0"><p class="mt-1 text-[10px] text-slate-400">Harga per tahun dihitung dari persentase harga reguler.</p></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700">Harga per tahun (otomatis)</label><input name="update_upgrade_price" type="text" inputmode="numeric" data-money data-package-yearly required readonly value="<?= e((int) ($package['update_upgrade_price'] ?? 0)) ?>" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700">Persentase promo (%)</label><input type="number" min="0" max="100" step="0.01" value="<?= e(($package['regular_price'] ?? 0) > 0 ? round((1 - (($package['promo_price'] ?? 0) / max(1, ($package['regular_price'] ?? 0)))) * 100, 2) : 0) ?>" data-package-promo-percent class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="0"><p class="mt-1 text-[10px] text-slate-400">Harga promo dihitung otomatis dari harga reguler.</p></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700">Harga promo (otomatis)</label><input name="promo_price" type="text" inputmode="numeric" data-money data-package-promo required readonly value="<?= e((int) ($package['promo_price'] ?? 0)) ?>" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-duration">Durasi (hari)</label><input id="pk-duration" name="duration_days" type="number" min="1" required value="<?= e($package['duration_days'] ?? 365) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div>
            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-perpetual-entitlement">Hak update jual putus</label>
            <select id="pk-perpetual-entitlement" name="perpetual_update_entitlement" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <?php foreach (['included' => 'Termasuk update', 'paid_upgrade' => 'Upgrade berbayar', 'none' => 'Tanpa update'] as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= selected($package['perpetual_update_entitlement'] ?? 'included', $value) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="mt-1 text-[10px] text-slate-400">Dipakai saat pembayaran jual putus diverifikasi.</p>
        </div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-inst">Batas lembaga</label><input id="pk-inst" name="institution_limit" type="number" min="0" value="<?= e($package['institution_limit'] ?? '') ?>" placeholder="Tanpa batas" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-user">Batas pengguna</label><input id="pk-user" name="user_limit" type="number" min="0" value="<?= e($package['user_limit'] ?? '') ?>" placeholder="Tanpa batas" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-storage">Batas penyimpanan (GB)</label><input id="pk-storage" name="storage_limit_gb" type="number" min="0" value="<?= e($package['storage_limit_gb'] ?? '') ?>" placeholder="Tanpa batas" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-sort">Urutan</label><input id="pk-sort" name="sort_order" type="number" value="<?= e($package['sort_order'] ?? 0) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div class="sm:col-span-2"><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-desc">Keterangan</label><textarea id="pk-desc" name="description" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><?= e($package['description'] ?? old('description')) ?></textarea></div>
        <div class="sm:col-span-2">
            <label class="mb-1.5 block text-xs font-medium text-slate-700">Fitur paket dari katalog</label>
            <?php if (empty($featureGroups)): ?>
                <p class="rounded-xl border border-dashed border-slate-200 bg-slate-50 px-3.5 py-4 text-xs text-slate-500">Katalog fitur belum berisi fitur aktif. Lakukan sinkronisasi manifest dan aktifkan fitur terlebih dahulu di <a href="<?= e(url('/feature-registry')) ?>" class="font-semibold text-navy-700 hover:underline">Katalog Fitur</a>.</p>
            <?php else: ?>
                <?php $selectAllId = 'pk-select-all-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $formId); ?>
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50/60 px-3 py-2">
                    <label for="<?= e($selectAllId) ?>" class="flex cursor-pointer items-center gap-2 text-[11px] font-medium text-slate-700">
                        <input type="checkbox" id="<?= e($selectAllId) ?>" data-feature-select-all class="rounded border-slate-300">
                        Pilih semua fitur
                    </label>
                    <span class="text-[10px] text-slate-400"><span data-feature-selected-count>0</span> / <?= count($registryNames) ?> dipilih</span>
                </div>
                <div class="max-h-64 space-y-3 overflow-y-auto rounded-xl border border-slate-200 p-3">
                    <?php foreach ($featureGroups as $groupLabel => $groupFeatures): ?>
                        <div>
                            <p class="mb-1.5 text-[10px] font-semibold uppercase tracking-wide text-slate-500"><?= e($groupLabel) ?> <span class="font-normal text-slate-400">(<?= count($groupFeatures) ?>)</span></p>
                            <div class="grid gap-1.5 sm:grid-cols-2">
                                <?php foreach ($groupFeatures as $feature): ?>
                                    <label class="flex items-start gap-2 rounded-lg px-2 py-1 text-[11px] text-slate-600 hover:bg-slate-50">
                                        <input type="checkbox" name="feature_codes[]" value="<?= e($feature['code']) ?>" <?= in_array($feature['code'], $featureCodes ?? [], true) ? 'checked' : '' ?> <?= !empty($feature['internal_only']) ? 'data-internal-only' : '' ?> class="mt-0.5 rounded border-slate-300">
                                        <span><span class="font-medium text-slate-800"><?= e($feature['name']) ?></span><?php if (!empty($feature['internal_only'])): ?> <span class="inline-flex rounded-full bg-indigo-50 px-1.5 py-0.5 text-[9px] font-semibold text-indigo-700">Khusus internal</span><?php endif; ?><br><span class="font-mono text-[9px] text-slate-400"><?= e($feature['code']) ?></span></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="mt-1 text-[10px] text-slate-400">Hanya fitur berstatus aktif yang dapat dipilih. Paket Internal juga mengikuti centang fitur dan bisa dikurangi. Fitur bertanda Khusus internal hanya dapat dipilih untuk Paket Internal.</p>
            <?php endif; ?>
        </div>
        <div class="sm:col-span-2"><label class="mb-1.5 block text-xs font-medium text-slate-700" for="pk-features">Fasilitas teks tambahan <span class="font-normal text-slate-400">(opsional, satu per baris)</span></label><textarea id="pk-features" name="features" rows="3" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm font-mono text-xs"><?= e(implode("\n", $extraFeatures)) ?></textarea></div>
    </div>
</form>
