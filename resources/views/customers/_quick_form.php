<form id="form-quick-customer" action="<?= e(url('/customers')) ?>" method="post" class="space-y-4">
    <?= csrf_field() ?>
    <input type="hidden" name="status" value="active">
    <input type="hidden" name="joined_at" value="<?= date('Y-m-d') ?>">
    <div>
        <span class="mb-1.5 block text-xs font-medium text-slate-700">Jenis pelanggan</span>
        <div class="grid grid-cols-2 gap-2">
            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 p-3 text-xs has-[:checked]:border-navy-600 has-[:checked]:bg-navy-50">
                <input type="radio" name="type" value="institution" checked class="text-navy-900"> Madrasah
            </label>
            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 p-3 text-xs has-[:checked]:border-navy-600 has-[:checked]:bg-navy-50">
                <input type="radio" name="type" value="foundation" class="text-navy-900"> Yayasan
            </label>
        </div>
    </div>
    <div>
        <label for="quick-name" class="mb-1.5 block text-xs font-medium text-slate-700">Nama lembaga</label>
        <input id="quick-name" name="name" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10">
    </div>
    <div class="grid gap-3 sm:grid-cols-2">
        <div>
            <label for="quick-phone" class="mb-1.5 block text-xs font-medium text-slate-700">Nomor WhatsApp</label>
            <input id="quick-phone" name="phone" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
        <div>
            <label for="quick-email" class="mb-1.5 block text-xs font-medium text-slate-700">Email</label>
            <input id="quick-email" name="email" type="email" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
    </div>
    <div class="grid gap-3 sm:grid-cols-2">
        <div>
            <label for="quick-level" class="mb-1.5 block text-xs font-medium text-slate-700">Jenjang</label>
            <select id="quick-level" name="level" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Pilih jenjang</option>
                <option value="MI">MI</option><option value="MTs">MTs</option><option value="MA">MA</option><option value="other">Lainnya</option>
            </select>
        </div>
        <div>
            <label for="quick-npsn" class="mb-1.5 block text-xs font-medium text-slate-700">NPSN</label>
            <input id="quick-npsn" name="npsn" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-navy-600">
        </div>
    </div>
    <div>
        <label for="quick-foundation" class="mb-1.5 block text-xs font-medium text-slate-700">Yayasan (opsional)</label>
        <select id="quick-foundation" name="foundation_id" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
            <option value="">Madrasah mandiri</option>
            <?php foreach ($foundations ?? [] as $foundationOption): ?>
                <option value="<?= (int) $foundationOption['id'] ?>"><?= e($foundationOption['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</form>
