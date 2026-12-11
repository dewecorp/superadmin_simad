<?php
$colors = [
    'navy' => 'bg-navy-50 text-navy-800',
    'green' => 'bg-emerald-50 text-emerald-700',
    'amber' => 'bg-amber-50 text-amber-700',
    'rose' => 'bg-rose-50 text-rose-700',
    'sky' => 'bg-sky-50 text-sky-700',
    'violet' => 'bg-violet-50 text-violet-700',
];
$colorClass = $colors[$color ?? 'navy'] ?? $colors['navy'];
$tag = !empty($url) ? 'a' : 'div';
?>
<<?= $tag ?> <?= !empty($url) ? 'href="' . e($url) . '"' : '' ?> class="group rounded-2xl border border-slate-200 bg-white p-4 shadow-card transition hover:-translate-y-0.5 hover:border-slate-300">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="truncate text-[11px] font-medium uppercase tracking-wide text-slate-500"><?= e($label) ?></p>
            <p class="mt-2 truncate text-xl font-semibold tracking-tight text-slate-900"><?= e($value) ?></p>
            <?php if (!empty($hint)): ?>
                <p class="mt-1 text-[11px] text-slate-400"><?= e($hint) ?></p>
            <?php endif; ?>
        </div>
        <div class="grid h-9 w-9 shrink-0 place-items-center rounded-xl <?= e($colorClass) ?>">
            <i data-lucide="<?= e($icon ?? 'activity') ?>" class="h-[18px] w-[18px]"></i>
        </div>
    </div>
</<?= $tag ?>>
