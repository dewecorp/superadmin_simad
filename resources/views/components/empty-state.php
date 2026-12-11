<div class="flex flex-col items-center justify-center px-6 py-14 text-center">
    <div class="grid h-12 w-12 place-items-center rounded-2xl bg-slate-100 text-slate-400">
        <i data-lucide="<?= e($icon ?? 'inbox') ?>" class="h-6 w-6"></i>
    </div>
    <p class="mt-4 text-sm font-semibold text-slate-800"><?= e($title ?? 'Belum ada data') ?></p>
    <p class="mt-1 max-w-sm text-xs leading-relaxed text-slate-500"><?= e($message ?? 'Data akan muncul di sini setelah ditambahkan.') ?></p>
    <?php if (!empty($action)): ?>
        <div class="mt-4"><?= $action ?></div>
    <?php endif; ?>
</div>
