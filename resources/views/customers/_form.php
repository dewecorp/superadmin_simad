<?php
$isEdit = !empty($isEdit);
$customer = $customer ?? [];
$institution = $institution ?? [];
$foundation = $foundation ?? [];
$action = $action ?? url('/customers');
$formId = $formId ?? 'customer-form';
$type = $customer['type'] ?? old('type', 'institution');
$selectedLevel = $institution['level'] ?? $customer['level'] ?? old('level');
$selectedFoundation = $institution['foundation_id'] ?? old('foundation_id');
$simadProfile = $simadProfile ?? null;
?>
<form id="<?= e($formId) ?>" action="<?= e($action) ?>" method="post" class="space-y-5">
    <?= csrf_field() ?>
    <?php if (!$isEdit): ?>
    <div>
        <span class="mb-1.5 block text-xs font-medium text-slate-700">Jenis pelanggan</span>
        <div class="grid grid-cols-2 gap-2">
            <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-xs has-[:checked]:border-navy-600 has-[:checked]:bg-navy-50">
                <input type="radio" name="type" value="institution" <?= $type === 'institution' ? 'checked' : '' ?> class="mt-0.5 text-navy-900">
                <span><span class="block font-medium text-slate-800">Madrasah</span><span class="text-[10px] text-slate-500">Dapat berdiri sendiri atau bergabung yayasan.</span></span>
            </label>
            <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-xs has-[:checked]:border-navy-600 has-[:checked]:bg-navy-50">
                <input type="radio" name="type" value="foundation" <?= $type === 'foundation' ? 'checked' : '' ?> class="mt-0.5 text-navy-900">
                <span><span class="block font-medium text-slate-800">Yayasan</span><span class="text-[10px] text-slate-500">Badan penyelenggara beberapa madrasah.</span></span>
            </label>
        </div>
    </div>
    <?php else: ?>
        <input type="hidden" name="type" value="<?= e($type) ?>">
    <?php endif; ?>

    <?php if ($isEdit): ?>
    <input type="hidden" name="npsn" value="<?= e($institution['npsn'] ?? $customer['npsn'] ?? old('npsn')) ?>">
    <input type="hidden" name="head_name" value="<?= e(($simadProfile['kepala_madrasah'] ?? null) ?: ($customer['head_name'] ?? old('head_name'))) ?>">
    <input type="hidden" name="email" value="<?= e(($simadProfile['email_madrasah'] ?? null) ?: ($customer['email'] ?? old('email'))) ?>">
    <input type="hidden" name="address" value="<?= e(($simadProfile['alamat'] ?? null) ?: ($customer['address'] ?? old('address'))) ?>">
    <input type="hidden" name="district" value="<?= e($customer['district'] ?? old('district')) ?>">
    <input type="hidden" name="regency" value="<?= e($customer['regency'] ?? old('regency')) ?>">
    <input type="hidden" name="province" value="<?= e($customer['province'] ?? old('province')) ?>">
    <input type="hidden" name="source" value="<?= e($customer['source'] ?? old('source')) ?>">
    <input type="hidden" name="status" value="<?= e($customer['status'] ?? old('status', 'active')) ?>">

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label for="name" class="mb-1.5 block text-xs font-medium text-slate-700">Nama madrasah <span class="text-rose-500">*</span></label>
            <input id="name" name="name" required value="<?= e($customer['name'] ?? old('name')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10">
        </div>
        <div>
            <label for="level" class="mb-1.5 block text-xs font-medium text-slate-700">Jenjang</label>
            <select id="level" name="level" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Pilih jenjang</option>
                <option value="MI" <?= selected($selectedLevel, 'MI') ?>>MI</option>
                <option value="MTs" <?= selected($selectedLevel, 'MTs') ?>>MTs</option>
                <option value="MA" <?= selected($selectedLevel, 'MA') ?>>MA</option>
                <option value="other" <?= selected($selectedLevel, 'other') ?>>Lainnya</option>
            </select>
        </div>
        <div>
            <label for="phone" class="mb-1.5 block text-xs font-medium text-slate-700">Nomor WhatsApp</label>
            <input id="phone" name="phone" value="<?= e($customer['phone'] ?? old('phone')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
        <div>
            <label for="joined_at" class="mb-1.5 block text-xs font-medium text-slate-700">Tanggal bergabung</label>
            <input id="joined_at" name="joined_at" type="date" value="<?= e($customer['joined_at'] ?? old('joined_at', date('Y-m-d'))) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label for="internal_notes" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan internal</label>
            <textarea id="internal_notes" name="internal_notes" rows="3" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Tidak ditampilkan ke pelanggan."><?= e($customer['internal_notes'] ?? old('internal_notes')) ?></textarea>
        </div>
    </div>
    <?php else: ?>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label for="name" class="mb-1.5 block text-xs font-medium text-slate-700">Nama lembaga <span class="text-rose-500">*</span></label>
            <input id="name" name="name" required value="<?= e($customer['name'] ?? old('name')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10">
        </div>
        <div>
            <label for="npsn" class="mb-1.5 block text-xs font-medium text-slate-700">NPSN / Identitas</label>
            <input id="npsn" name="npsn" value="<?= e($institution['npsn'] ?? $customer['npsn'] ?? old('npsn')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
        <div>
            <label for="level" class="mb-1.5 block text-xs font-medium text-slate-700">Jenjang</label>
            <select id="level" name="level" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Pilih jenjang</option>
                <option value="MI" <?= selected($selectedLevel, 'MI') ?>>MI</option>
                <option value="MTs" <?= selected($selectedLevel, 'MTs') ?>>MTs</option>
                <option value="MA" <?= selected($selectedLevel, 'MA') ?>>MA</option>
                <option value="other" <?= selected($selectedLevel, 'other') ?>>Lainnya</option>
            </select>
        </div>
        <div>
            <label for="head_name" class="mb-1.5 block text-xs font-medium text-slate-700">Kepala madrasah / Ketua yayasan</label>
            <input id="head_name" name="head_name" value="<?= e($customer['head_name'] ?? old('head_name')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
        <div>
            <label for="phone" class="mb-1.5 block text-xs font-medium text-slate-700">Nomor WhatsApp</label>
            <input id="phone" name="phone" value="<?= e($customer['phone'] ?? old('phone')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
        <div class="sm:col-span-2">
            <label for="email" class="mb-1.5 block text-xs font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" value="<?= e($customer['email'] ?? old('email')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
        <div class="sm:col-span-2">
            <label for="address" class="mb-1.5 block text-xs font-medium text-slate-700">Alamat</label>
            <textarea id="address" name="address" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600"><?= e($customer['address'] ?? old('address')) ?></textarea>
        </div>
        <div>
            <label for="district" class="mb-1.5 block text-xs font-medium text-slate-700">Kecamatan</label>
            <input id="district" name="district" value="<?= e($customer['district'] ?? old('district')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
        <div>
            <label for="regency" class="mb-1.5 block text-xs font-medium text-slate-700">Kabupaten/Kota</label>
            <input id="regency" name="regency" value="<?= e($customer['regency'] ?? old('regency')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
        <div>
            <label for="province" class="mb-1.5 block text-xs font-medium text-slate-700">Provinsi</label>
            <input id="province" name="province" value="<?= e($customer['province'] ?? old('province')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
        <?php if (!$isEdit && $type === 'institution'): ?>
        <div>
            <label for="foundation_id" class="mb-1.5 block text-xs font-medium text-slate-700">Yayasan</label>
            <select id="foundation_id" name="foundation_id" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Madrasah mandiri</option>
                <?php foreach ($foundations ?? [] as $foundationOption): ?>
                    <option value="<?= (int) $foundationOption['id'] ?>" <?= selected($selectedFoundation, $foundationOption['id']) ?>><?= e($foundationOption['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($isEdit): ?><p class="mt-1 text-[10px] text-slate-400">Perpindahan yayasa dilakukan dari halaman yayasan agar tercatat.</p><?php endif; ?>
        </div>
        <?php endif; ?>
        <div>
            <label for="joined_at" class="mb-1.5 block text-xs font-medium text-slate-700">Tanggal bergabung</label>
            <input id="joined_at" name="joined_at" type="date" value="<?= e($customer['joined_at'] ?? old('joined_at', date('Y-m-d'))) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="source" class="mb-1.5 block text-xs font-medium text-slate-700">Sumber pelanggan</label>
            <input id="source" name="source" value="<?= e($customer['source'] ?? old('source')) ?>" placeholder="Referral, WhatsApp, website..." class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label for="status" class="mb-1.5 block text-xs font-medium text-slate-700">Status</label>
            <select id="status" name="status" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="active" <?= selected($customer['status'] ?? old('status', 'active'), 'active') ?>>Aktif</option>
                <option value="inactive" <?= selected($customer['status'] ?? old('status'), 'inactive') ?>>Tidak Aktif</option>
            </select>
        </div>
        <div class="sm:col-span-2">
            <label for="internal_notes" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan internal</label>
            <textarea id="internal_notes" name="internal_notes" rows="3" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Tidak ditampilkan ke pelanggan."><?= e($customer['internal_notes'] ?? old('internal_notes')) ?></textarea>
        </div>
    </div>
    <?php endif; ?>
</form>
