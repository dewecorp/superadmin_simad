<?php
use App\Core\Auth;
$canManage = Auth::can('settings.manage');
?>
<?= component('page-header', [
    'title' => 'Pengaturan',
    'subtitle' => 'Konfigurasi bisnis, pembayaran, invoice, lisensi, dan kanal notifikasi.',
    'actions' => '<a href="' . e(url('/settings/sync')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Sinkronisasi SIMAD</a>'
        . '<a href="' . e(url('/settings/audit')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Audit log</a>'
        . '<a href="' . e(url('/settings/backup')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Backup</a>',
]) ?>

<?php if (empty($groups) && !$canManage): ?>
    <?= component('empty-state', ['icon' => 'settings', 'title' => 'Belum ada pengaturan', 'message' => 'Jalankan scripts/seed.php untuk mengisi pengaturan default.']) ?>
<?php else: ?>
<form action="<?= e(url('/settings')) ?>" method="post" enctype="multipart/form-data" class="space-y-5">
    <?= csrf_field() ?>
    <section id="branding-logo" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card sm:p-6">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
            <div class="grid h-24 w-24 shrink-0 place-items-center overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 p-3">
                <div class="grid h-14 w-14 place-items-center rounded-2xl bg-navy-900 text-white <?= !empty($businessLogo) ? 'hidden' : '' ?>" data-logo-placeholder><i data-lucide="image" class="h-7 w-7"></i></div>
                <img src="<?= e($businessLogo ?? '') ?>" alt="Logo bisnis saat ini" class="<?= !empty($businessLogo) ? '' : 'hidden' ?> max-h-full max-w-full object-contain" data-logo-preview>
            </div>
            <div class="min-w-0 flex-1">
                <h2 class="text-sm font-semibold text-slate-900">Logo & favicon</h2>
                <p class="mt-1 max-w-xl text-xs leading-5 text-slate-500">Unggah logo bisnis untuk sidebar, tab browser, dan favicon. Format PNG, JPG, WEBP, atau ICO; maksimal 2 MB, 4096 × 4096 piksel.</p>
                <?php if ($canManage): ?>
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <input id="business-logo" name="business_logo" type="file" accept="image/png,image/jpeg,image/webp,image/x-icon,.ico" class="sr-only" data-logo-input>
                    <button type="button" data-logo-select class="inline-flex items-center gap-2 rounded-xl bg-navy-900 px-3.5 py-2.5 text-xs font-semibold text-white transition hover:bg-navy-800"><i data-lucide="upload" class="h-4 w-4"></i>Pilih gambar</button>
                    <?php if (!empty($businessLogo)): ?>
                    <button type="submit" name="remove_business_logo" value="1" formnovalidate class="inline-flex items-center gap-2 rounded-xl border border-rose-200 px-3.5 py-2.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50" onclick="return confirm('Hapus logo bisnis?')"><i data-lucide="trash-2" class="h-4 w-4"></i>Hapus logo</button>
                    <?php endif; ?>
                    <span class="text-xs text-slate-400" data-logo-name>Pilih gambar untuk melihat pratinjau.</span>
                </div>
                <?php else: ?>
                    <p class="mt-3 text-xs text-slate-400">Anda tidak memiliki izin untuk mengubah logo.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php foreach ($groups as $group => $items): ?>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900"><?= e($groupLabels[$group] ?? ucfirst((string) $group)) ?></h2>
        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <?php foreach ($items as $item): ?>
                <?php
                $key = (string) $item['setting_key'];
                $type = (string) $item['setting_type'];
                $value = (string) ($item['setting_value'] ?? '');
                $inputId = 'setting-' . $key;
                if ($type === 'file') { continue; }
                ?>
                <div class="<?= $type === 'textarea' ? 'md:col-span-2' : '' ?>">
                    <label for="<?= e($inputId) ?>" class="mb-1.5 block text-xs font-medium text-slate-700"><?= e($item['label']) ?></label>
                    <?php if ($type === 'boolean'): ?>
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs text-slate-600">
                            <input id="<?= e($inputId) ?>" type="checkbox" name="settings[<?= e($key) ?>]" value="1" <?= checked($value) ?> <?= $canManage ? '' : 'disabled' ?> class="rounded border-slate-300">
                            <?= e($item['label']) ?>
                        </label>
                    <?php elseif ($type === 'textarea'): ?>
                        <textarea id="<?= e($inputId) ?>" name="settings[<?= e($key) ?>]" rows="3" <?= $canManage ? '' : 'readonly' ?> class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><?= e($value) ?></textarea>
                    <?php elseif ($type === 'password'): ?>
                        <input id="<?= e($inputId) ?>" type="password" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>" autocomplete="new-password" <?= $canManage ? '' : 'readonly' ?> class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    <?php else: ?>
                        <input id="<?= e($inputId) ?>" type="<?= $type === 'number' ? 'number' : ($type === 'email' ? 'email' : 'text') ?>" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>" <?= $type === 'number' ? 'step="0.01"' : '' ?> <?= $canManage ? '' : 'readonly' ?> class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    <?php endif; ?>
                    <p class="mt-1 text-[10px] text-slate-400">Key: <span class="font-mono"><?= e($key) ?></span></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>
    <?php if ($canManage): ?>
    <div class="flex justify-end">
        <button class="rounded-xl bg-navy-900 px-5 py-2.5 text-xs font-semibold text-white hover:bg-navy-800">Simpan pengaturan</button>
    </div>
    <?php endif; ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const input = document.querySelector('[data-logo-input]');
            const button = document.querySelector('[data-logo-select]');
            if (!input || !button) return;
            const preview = document.querySelector('[data-logo-preview]');
            const placeholder = document.querySelector('[data-logo-placeholder]');
            const name = document.querySelector('[data-logo-name]');
            button.addEventListener('click', () => input.click());
            input.addEventListener('change', () => {
                const file = input.files && input.files[0];
                if (!file) return;
                if (!['image/png', 'image/jpeg', 'image/webp', 'image/x-icon', 'image/vnd.microsoft.icon'].includes(file.type) || file.size > 2 * 1024 * 1024) {
                    input.value = '';
                    if (name) name.textContent = 'Format tidak didukung atau ukuran melebihi 2 MB.';
                    return;
                }
                if (preview) {
                    preview.src = URL.createObjectURL(file);
                    preview.classList.remove('hidden');
                }
                if (placeholder) placeholder.classList.add('hidden');
                if (name) name.textContent = file.name;
            });
        });
    </script>
</form>
<?php endif; ?>
