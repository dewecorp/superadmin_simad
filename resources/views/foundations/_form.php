<?php $isEdit = !empty($isEdit); $foundation = $foundation ?? []; $formId = $formId ?? 'foundation-form'; ?>
<form id="<?= e($formId) ?>" action="<?= e($action ?? url('/foundations')) ?>" method="post" class="space-y-4">
    <?= csrf_field() ?>
    <div>
        <label for="f-name" class="mb-1.5 block text-xs font-medium text-slate-700">Nama yayasan <span class="text-rose-500">*</span></label>
        <input id="f-name" name="name" required value="<?= e($foundation['name'] ?? old('name')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label for="f-legal" class="mb-1.5 block text-xs font-medium text-slate-700">Nomor identitas / legalitas</label><input id="f-legal" name="legal_number" value="<?= e($foundation['legal_number'] ?? old('legal_number')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label for="f-leader" class="mb-1.5 block text-xs font-medium text-slate-700">Ketua yayasan</label><input id="f-leader" name="leader_name" value="<?= e($foundation['leader_name'] ?? old('leader_name')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label for="f-phone" class="mb-1.5 block text-xs font-medium text-slate-700">Nomor WhatsApp</label><input id="f-phone" name="phone" value="<?= e($foundation['phone'] ?? old('phone')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label for="f-email" class="mb-1.5 block text-xs font-medium text-slate-700">Email</label><input id="f-email" name="email" type="email" value="<?= e($foundation['email'] ?? old('email')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label for="f-district" class="mb-1.5 block text-xs font-medium text-slate-700">Kecamatan</label><input id="f-district" name="district" value="<?= e($foundation['district'] ?? old('district')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label for="f-regency" class="mb-1.5 block text-xs font-medium text-slate-700">Kabupaten/Kota</label><input id="f-regency" name="regency" value="<?= e($foundation['regency'] ?? old('regency')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div class="sm:col-span-2"><label for="f-address" class="mb-1.5 block text-xs font-medium text-slate-700">Alamat</label><textarea id="f-address" name="address" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><?= e($foundation['address'] ?? old('address')) ?></textarea></div>
        <div><label for="f-status" class="mb-1.5 block text-xs font-medium text-slate-700">Status layanan</label><select id="f-status" name="status" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="active" <?= selected($foundation['status'] ?? 'active', 'active') ?>>Aktif</option><option value="inactive" <?= selected($foundation['status'] ?? '', 'inactive') ?>>Tidak Aktif</option></select></div>
        <div class="sm:col-span-2"><label for="f-notes" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan</label><textarea id="f-notes" name="notes" rows="3" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><?= e($foundation['notes'] ?? old('notes')) ?></textarea></div>
    </div>
</form>
