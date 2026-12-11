<?php /* Reusable modal wrapper: id, title, description, content, footer (raw HTML), size */ ?>
<div id="<?= e($id) ?>" data-modal class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm">
    <div class="max-h-[92vh] w-full <?= e($size ?? 'max-w-lg') ?> overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
            <div>
                <h2 class="text-base font-semibold text-slate-900"><?= e($title) ?></h2>
                <?php if (!empty($description)): ?><p class="mt-0.5 text-xs text-slate-500"><?= e($description) ?></p><?php endif; ?>
            </div>
            <button type="button" data-modal-close class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Tutup">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>
        <div class="max-h-[calc(92vh-9rem)] overflow-y-auto px-5 py-5">
            <?= $content ?? '' ?>
        </div>
        <?php if (!empty($footer)): ?>
            <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-5 py-3"><?= $footer ?></div>
        <?php endif; ?>
    </div>
</div>
