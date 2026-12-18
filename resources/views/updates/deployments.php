<?php use App\Core\Auth; $canManage = Auth::can('releases.manage'); ?>
<?= component('page-header', [
    'title' => 'Status Distribusi Update',
    'subtitle' => 'Pantau penerapan rilis per instalasi. Status rollback dan kegagalan dicatat.',
    'actions' => '<a href="' . e(url('/updates')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Rilis</a>',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Menunggu / unduh</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $counts['pending'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Terpasang</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['installed'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-rose-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Gagal</p><p class="mt-1.5 text-xl font-semibold text-rose-600"><?= (int) $counts['failed'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Dikembalikan</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['rolled_back'] ?></p></div>
</div>

<form action="<?= e(url('/updates/deployments')) ?>" method="get" class="mb-4 flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card">
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"><option value="">Semua status</option><?php foreach (['pending','downloading','installed','failed','rolled_back'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> distribusi</p></div>
    <?php if (empty($rows)): ?>
        <?= component('empty-state', ['icon' => 'git-branch', 'title' => 'Belum ada distribusi', 'message' => 'Tandai target distribusi dari halaman detail rilis.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1000px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Rilis</th><th class="px-4 py-3">Instalasi</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Target</th><th class="px-4 py-3">Percobaan</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Diperbarui</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($rows as $index => $row): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/updates/' . $row['release_id'])) ?>" class="font-mono font-medium text-navy-700 hover:underline">v<?= e($row['version']) ?></a><p class="max-w-[180px] truncate text-[10px] text-slate-400"><?= e($row['release_name']) ?></p></td>
                    <td class="px-4 py-3"><p class="text-slate-700"><?= e($row['installation_name']) ?></p><p class="text-[10px] text-slate-400"><?= e($row['domain']) ?></p></td>
                    <td class="px-4 py-3 text-slate-600"><?= e($row['customer_name']) ?></td>
                    <td class="px-4 py-3 font-mono text-[11px] text-slate-500"><?= e($row['target_version']) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= (int) $row['attempt_count'] ?>x</td>
                    <td class="px-4 py-3">
                        <?= badge($row['status']) ?>
                        <?php if ($row['error_message']): ?><p class="mt-1 max-w-[220px] text-[10px] text-rose-600"><?= e($row['error_message']) ?></p><?php endif; ?>
                    </td>
                    <td class="px-4 py-3">
                        <p class="text-slate-500"><?= e(ago($row['updated_at'])) ?></p>
                        <?php if ($canManage): ?>
                        <form action="<?= e(url('/updates/deployments/' . $row['id'] . '/status')) ?>" method="post" class="mt-1 flex items-center gap-1">
                            <?= csrf_field() ?>
                            <select name="status" class="rounded-lg border border-slate-200 px-2 py-1 text-[10px]"><?php foreach (['pending','downloading','installed','failed','rolled_back'] as $key): ?><option value="<?= $key ?>" <?= selected($row['status'], $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
                            <input name="error_message" placeholder="Error" class="w-20 rounded-lg border border-slate-200 px-2 py-1 text-[10px]">
                            <button class="rounded-lg bg-slate-100 px-2 py-1 text-[10px] font-medium text-slate-600 hover:bg-slate-200">Set</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>
