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
$simadProfile = $simadProfile ?? \App\Services\SimadProfileService::profile();

// Field non-editable: mode edit ambil dari data pelanggan (customer/institusi);
// mode tambah untuk jenis madrasah ambil dari profil SIMAD (tb_profil_madrasah).
$useSimadProfile = !$isEdit && ($type === 'institution');
$srcNpsn = $isEdit ? ($customer['npsn'] ?? $institution['npsn'] ?? '') : ((($useSimadProfile && $simadProfile !== null) ? ($simadProfile['npsn'] ?? '') : ''));
$srcHead = $isEdit ? ($customer['head_name'] ?? $institution['head_name'] ?? '') : ((($useSimadProfile && $simadProfile !== null) ? ($simadProfile['kepala_madrasah'] ?? '') : ''));
$srcEmail = $isEdit ? ($customer['email'] ?? '') : ((($useSimadProfile && $simadProfile !== null) ? ($simadProfile['email_madrasah'] ?? '') : ''));
$srcAddress = $isEdit ? ($customer['address'] ?? '') : ((($useSimadProfile && $simadProfile !== null) ? ($simadProfile['alamat'] ?? '') : ''));
$srcDistrict = $isEdit ? ($customer['district'] ?? '') : '';
$srcRegency = $isEdit ? ($customer['regency'] ?? '') : '';
$srcProvince = $isEdit ? ($customer['province'] ?? '') : '';
$srcSource = $isEdit ? ($customer['source'] ?? '') : '';
$srcStatus = $isEdit ? ($customer['status'] ?? 'active') : 'active';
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

    <input type="hidden" name="npsn" value="<?= e($srcNpsn) ?>">
    <input type="hidden" name="head_name" value="<?= e($srcHead) ?>">
    <input type="hidden" name="email" value="<?= e($srcEmail) ?>">
    <input type="hidden" name="address" value="<?= e($srcAddress) ?>">
    <input type="hidden" name="district" value="<?= e($srcDistrict) ?>">
    <input type="hidden" name="regency" value="<?= e($srcRegency) ?>">
    <input type="hidden" name="province" value="<?= e($srcProvince) ?>">
    <input type="hidden" name="source" value="<?= e($srcSource) ?>">
    <input type="hidden" name="status" value="<?= e($srcStatus) ?>">

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label for="name" class="mb-1.5 block text-xs font-medium text-slate-700">Nama madrasah <span class="text-rose-500">*</span></label>
            <?php $formName = $isEdit ? ($customer['name'] ?? old('name')) : (($type === 'institution' && $simadProfile) ? ($simadProfile['nama_madrasah'] ?? '') : ($customer['name'] ?? old('name'))); ?>
            <input id="name" name="name" required value="<?= e($formName) ?>" <?= !$isEdit && $type === 'institution' ? 'readonly' : '' ?> class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10">
            <?php if (!$isEdit && $type === 'institution'): ?><p class="mt-1 text-[10px] text-slate-400">Nama ditarik dari profil SIMAD.</p><?php endif; ?>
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
    <?php if (!$isEdit && $type === 'institution'): ?>
    <div>
        <label for="foundation_id" class="mb-1.5 block text-xs font-medium text-slate-700">Yayasan</label>
        <select id="foundation_id" name="foundation_id" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            <option value="">Madrasah mandiri</option>
            <?php foreach ($foundations ?? [] as $foundationOption): ?>
                <option value="<?= (int) $foundationOption['id'] ?>" <?= selected($selectedFoundation, $foundationOption['id']) ?>><?= e($foundationOption['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
</form>
