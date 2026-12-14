<?php
$entities = ['' => 'Semua aktivitas', 'customer' => 'Pelanggan', 'license' => 'Lisensi', 'subscription' => 'Langganan', 'invoice' => 'Invoice', 'ticket' => 'Tiket', 'feature_request' => 'Permintaan fitur', 'installation' => 'Instalasi'];
?>
<?= component('page-header', ['title' => 'Riwayat Aktivitas', 'subtitle' => 'Jejak audit penting yang tercatat pada sistem.', 'actions' => '<a href="' . e(url('/settings/audit')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Audit log lengkap</a>']) ?>

<form action="<?= e(url('/customers/activity')) ?>" method="get" class="mb-4 flex flex-wrap items-center gap-2">
    <select name="entity" class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs">
        <?php foreach ($entities as $value => $label): ?><option value="<?= e($value) ?>" <?= selected($entity, $value) ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <button type="button" data-filter-reset class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <?php if (empty($logs)): ?>
        <?= component('empty-state', ['icon' => 'history', 'title' => 'Belum ada aktivitas', 'message' => 'Aktivitas akan tercatat saat data pelanggan, lisensi, atau transaksi diubah.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[800px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Pelaku</th><th class="px-4 py-3">Aksi</th><th class="px-4 py-3">Entitas</th><th class="px-4 py-3">Keterangan</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($logs as $index => $log): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="whitespace-nowrap px-4 py-3 text-slate-500"><?= e(datetime_id($log['created_at'])) ?></td>
                    <td class="px-4 py-3 text-slate-700"><?= e($log['actor_name'] ?: 'Sistem') ?></td>
                    <td class="px-4 py-3"><code class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600"><?= e($log['action']) ?></code></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($log['entity_type'] ?: '—') ?><?= $log['entity_id'] ? ' #' . e($log['entity_id']) : '' ?></td>
                    <td class="px-4 py-3 text-slate-600"><?= e($log['description'] ?: '—') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>
