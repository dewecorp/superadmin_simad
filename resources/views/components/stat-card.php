<?php
$colors = [
    'navy' => 'bg-navy-50 text-navy-800',
    'green' => 'bg-emerald-50 text-emerald-700',
    'amber' => 'bg-amber-50 text-amber-700',
    'rose' => 'bg-rose-50 text-rose-700',
    'sky' => 'bg-sky-50 text-sky-700',
    'violet' => 'bg-violet-50 text-violet-700',
];
$bars = [
    'navy' => 'from-navy-700 via-navy-600 to-accent-500',
    'green' => 'from-emerald-500 via-emerald-500 to-teal-400',
    'amber' => 'from-amber-400 via-amber-500 to-orange-400',
    'rose' => 'from-rose-400 via-rose-500 to-pink-400',
    'sky' => 'from-sky-400 via-sky-500 to-cyan-400',
    'violet' => 'from-violet-400 via-violet-500 to-fuchsia-400',
];
$colorClass = $colors[$color ?? 'navy'] ?? $colors['navy'];
$barClass = $bars[$color ?? 'navy'] ?? $bars['navy'];
$cardTones = [
    'navy' => 'bg-navy-50/80',
    'green' => 'bg-emerald-50/70',
    'amber' => 'bg-amber-50/70',
    'rose' => 'bg-rose-50/70',
    'sky' => 'bg-sky-50/70',
    'violet' => 'bg-violet-50/70',
];
$cardTone = $cardTones[$color ?? 'navy'] ?? $cardTones['navy'];
$tag = !empty($url) ? 'a' : 'div';
?>
<<?= $tag ?> <?= !empty($url) ? 'href="' . e($url) . '"' : '' ?> class="group relative flex h-full flex-col justify-between overflow-hidden rounded-2xl border border-slate-200/80 <?= e($cardTone) ?> p-4 shadow-card transition duration-200 hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-lg">
    <div class="flex items-start justify-between gap-3">
        <p class="text-[10px] font-semibold uppercase leading-4 tracking-[0.12em] text-slate-500"><?= e($label) ?></p>
        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl <?= e($colorClass) ?>">
            <i data-lucide="<?= e($icon ?? 'activity') ?>" class="h-[18px] w-[18px]"></i>
        </span>
    </div>
    <div class="mt-3 min-w-0">
        <p class="truncate text-[1.35rem] font-bold leading-tight tracking-tight text-slate-900"><?= e($value) ?></p>
        <?php if (!empty($hint)): ?>
            <p class="mt-1 truncate text-[11px] text-slate-400"><?= e($hint) ?></p>
        <?php endif; ?>
    </div>
    <span aria-hidden="true" class="pointer-events-none absolute inset-x-0 bottom-0 h-0.5 bg-gradient-to-r <?= e($barClass) ?> opacity-0 transition duration-200 group-hover:opacity-100"></span>
</<?= $tag ?>>
