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

<?php if (empty($groups)): ?>
    <?= component('empty-state', ['icon' => 'settings', 'title' => 'Belum ada pengaturan', 'message' => 'Jalankan scripts/seed.php untuk mengisi pengaturan default.']) ?>
<?php else: ?>
<form action="<?= e(url('/settings')) ?>" method="post" class="space-y-5">
    <?= csrf_field() ?>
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
</form>
<?php endif; ?>
