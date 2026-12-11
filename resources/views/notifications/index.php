<?= component('page-header', [
    'title' => 'Notifikasi',
    'subtitle' => 'Pemberitahuan internal untuk akun Anda. Membuka notifikasi menandainya sudah dibaca.',
    'actions' => ($unread > 0 ? '<form action="' . e(url('/notifications/read-all')) . '" method="post">' . csrf_field() . '<button class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Tandai semua dibaca</button></form>' : ''),
]) ?>

<div class="mb-4 flex flex-wrap items-center gap-2">
    <?php foreach (['all' => 'Semua', 'unread' => 'Belum dibaca', 'read' => 'Sudah dibaca'] as $key => $label): ?>
        <a href="<?= e(url('/notifications?filter=' . $key)) ?>" class="rounded-xl px-3.5 py-2 text-xs font-medium <?= $filter === $key ? 'bg-navy-900 text-white' : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50' ?>"><?= e($label) ?><?= $key === 'unread' && $unread > 0 ? ' (' . (int) $unread . ')' : '' ?></a>
    <?php endforeach; ?>
</div>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <?php if (empty($notifications)): ?>
        <?= component('empty-state', ['icon' => 'bell-off', 'title' => 'Tidak ada notifikasi', 'message' => $filter === 'unread' ? 'Semua notifikasi sudah dibaca.' : 'Notifikasi baru akan tampil di sini.']) ?>
    <?php else: ?>
    <div class="divide-y divide-slate-50">
        <?php foreach ($notifications as $notification): ?>
        <a href="<?= e(url('/notifications/' . $notification['id'] . '/open')) ?>" class="flex gap-3 px-4 py-3.5 hover:bg-slate-50/70">
            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full <?= $notification['read_at'] ? 'bg-slate-200' : 'bg-accent-500' ?>"></span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs font-semibold <?= $notification['read_at'] ? 'text-slate-600' : 'text-slate-900' ?>"><?= e($notification['title']) ?></p>
                    <p class="text-[10px] text-slate-400"><?= e(ago($notification['created_at'])) ?></p>
                </div>
                <?php if ($notification['message']): ?><p class="mt-1 text-[11px] leading-relaxed text-slate-500"><?= e($notification['message']) ?></p><?php endif; ?>
                <p class="mt-1 text-[10px] uppercase tracking-wide text-slate-400"><?= e($notification['type']) ?></p>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>
