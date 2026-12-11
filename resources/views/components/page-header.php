<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl"><?= e($title) ?></h1>
        <?php if (!empty($subtitle)): ?>
            <p class="mt-1 max-w-2xl text-sm text-slate-500"><?= e($subtitle) ?></p>
        <?php endif; ?>
    </div>
    <?php if (!empty($actions)): ?>
        <div class="flex flex-wrap items-center gap-2"><?= $actions ?></div>
    <?php endif; ?>
</div>
