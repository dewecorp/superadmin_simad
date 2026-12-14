<?= component('page-header', [
    'title' => 'Audit Log',
    'subtitle' => 'Jejak tindakan administrator: login, perubahan data, verifikasi pembayaran, dan konfigurasi.',
    'actions' => '<a href="' . e(url('/settings')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Pengaturan</a>',
]) ?>

<form action="<?= e(url('/settings/audit')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card sm:grid-cols-4">
    <div class="relative sm:col-span-2"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Aksi, deskripsi, aktor, entitas..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="action" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs">
        <option value="">Semua aksi</option>
        <?php foreach ($actions as $row): ?><option value="<?= e($row['prefix']) ?>" <?= selected($action, $row['prefix']) ?>><?= e($row['prefix']) ?></option><?php endforeach; ?>
    </select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> entri</p></div>
    <?php if (empty($logs)): ?>
        <?= component('empty-state', ['icon' => 'scroll-text', 'title' => 'Belum ada audit log', 'message' => 'Tindakan administrator akan tercatat di sini.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Aktor</th><th class="px-4 py-3">Aksi</th><th class="px-4 py-3">Entitas</th><th class="px-4 py-3">Deskripsi</th><th class="px-4 py-3">IP</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($logs as $index => $log): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="whitespace-nowrap px-4 py-3 text-slate-500"><?= e(datetime_id($log['created_at'])) ?></td>
                    <td class="px-4 py-3 text-slate-700"><?= e($log['admin_name'] ?: ($log['actor_name'] ?: 'Sistem')) ?></td>
                    <td class="px-4 py-3"><span class="rounded-lg bg-slate-100 px-2 py-1 font-mono text-[10px] text-slate-600"><?= e($log['action']) ?></span></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($log['entity_type'] ?: '—') ?><?= $log['entity_id'] ? ' #' . e($log['entity_id']) : '' ?></td>
                    <td class="max-w-[320px] px-4 py-3 text-slate-500"><?= e($log['description'] ?: '—') ?></td>
                    <td class="px-4 py-3 font-mono text-[10px] text-slate-400"><?= e($log['ip_address'] ?: '—') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>
