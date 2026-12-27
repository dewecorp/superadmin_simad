<?php
use App\Core\Auth;
$canManage = Auth::can('monitoring.manage');
$updateStatusLabels = [
    'available' => 'Rilis tersedia',
    'idle' => 'Menunggu cek',
    'failed' => 'Gagal',
    'rolled_back' => 'Dikembalikan',
    'installed' => 'Terpasang',
    'up_to_date' => 'Terbaru',
    'approval_required' => 'Menunggu approval',
    'no_compatible_release' => 'Tanpa rilis',
    'update_not_entitled' => 'Tanpa hak update',
    'license_inactive' => 'Lisensi nonaktif',
];
?>
<?= component('page-header', [
    'title' => 'Monitoring Instalasi',
    'subtitle' => 'Metadata operasional dan diagnosa keamanan dengan persetujuan pelanggan. Tidak ada konten madrasah yang dikirim.',
    'actions' => '',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-6">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Total instalasi</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['total'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Terlihat 48 jam</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['online'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Monitoring disetujui</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['consent'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Tanpa persetujuan</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $counts['no_consent'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-rose-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Lisensi perlu perhatian</p><p class="mt-1.5 text-xl font-semibold text-rose-600"><?= (int) $counts['license_attention'] ?></p><p class="text-[10px] text-slate-500"><?= (int) $counts['license_locked_client'] ?> dikunci klien</p></div>
    <div class="rounded-2xl border border-slate-200 bg-rose-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Risiko keamanan tinggi</p><p class="mt-1.5 text-xl font-semibold text-rose-600"><?= (int) $counts['security_high'] ?></p><p class="text-[10px] text-slate-500"><?= (int) $counts['security_open'] ?> temuan terbuka</p></div>
</div>

<form action="<?= e(url('/monitoring')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card md:grid-cols-12">
    <div class="relative md:col-span-4"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="ID instalasi, nama, domain, pelanggan..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua status</option><?php foreach (['active','inactive','suspended'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
    <select name="consent" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua persetujuan</option><option value="yes" <?= selected($consent, 'yes') ?>>Disetujui</option><option value="no" <?= selected($consent, 'no') ?>>Belum</option></select>
    <select name="license" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua lisensi</option><?php foreach (['grace' => 'Masa tenggang', 'expired' => 'Kedaluwarsa', 'overdue' => 'Grace + kedaluwarsa', 'readonly' => 'Klien baca saja', 'locked' => 'Klien terkunci'] as $key => $label): ?><option value="<?= $key ?>" <?= selected($license, $key) ?>><?= e($label) ?></option><?php endforeach; ?></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-2">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> instalasi</p></div>
    <?php if (empty($installations)): ?>
        <?= component('empty-state', ['icon' => 'activity', 'title' => 'Belum ada instalasi', 'message' => 'Instalasi terbentuk saat lisensi diterbitkan.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1360px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Instalasi</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Lisensi</th><th class="px-4 py-3">Versi</th><th class="px-4 py-3">Update</th><th class="px-4 py-3">Penyimpanan</th><th class="px-4 py-3">Monitoring</th><th class="px-4 py-3">Keamanan</th><th class="px-4 py-3">Terakhir terlihat</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($installations as $index => $installation): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/monitoring/' . $installation['id'])) ?>" class="font-medium text-slate-800 hover:text-navy-700"><?= e($installation['name']) ?></a><p class="text-[10px] text-slate-400"><?= e($installation['domain']) ?></p></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $installation['customer_id'])) ?>" class="text-slate-700 hover:text-navy-700"><?= e($installation['customer_name']) ?></a><p class="text-[10px] text-slate-400"><?= e($installation['customer_number']) ?></p></td>
                    <td class="px-4 py-3"><?php if ($installation['license_number']): ?><?php
                        $licStatus = (string) ($installation['license_status'] ?? '');
                        $licEnds = (string) ($installation['ends_at'] ?? '');
                        $licOverdue = 0;
                        if ($licEnds !== '' && strtotime($licEnds) !== false) {
                            $endsTs = strtotime(date('Y-m-d', strtotime($licEnds)));
                            $todayTs = strtotime(date('Y-m-d'));
                            $licOverdue = $endsTs < $todayTs ? (int) floor(($todayTs - $endsTs) / 86400) : 0;
                        }
                        $clientLocked = (int) ($installation['license_client_lockdown'] ?? 0) === 1;
                        $clientReadOnly = (int) ($installation['license_client_read_only'] ?? 0) === 1;
                    ?>
                        <p class="text-slate-600"><?= e($installation['license_number']) ?></p>
                        <?= badge($licStatus !== '' ? $licStatus : 'pending') ?>
                        <?php if ($licEnds !== ''): ?>
                            <p class="mt-1 text-[10px] text-slate-400">s/d <?= e(date_id($licEnds)) ?><?php if ($licOverdue > 0): ?> · <span class="font-semibold text-rose-600"><?= $licOverdue ?> hari lewat</span><?php endif; ?></p>
                        <?php endif; ?>
                        <?php if ($clientLocked): ?><span class="mt-1 inline-block rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-semibold text-rose-700">Klien terkunci</span><?php elseif ($clientReadOnly): ?><span class="mt-1 inline-block rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700">Klien baca saja</span><?php endif; ?>
                    <?php else: ?><span class="text-slate-400">Tanpa lisensi</span><?php endif; ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($installation['app_version'] ?: '—') ?><p class="text-[10px] text-slate-400">PHP <?= e($installation['php_version'] ?: '—') ?></p></td>
                    <?php $updateStatus = (string) ($installation['last_update_status'] ?? ''); ?>
                    <td class="px-4 py-3"><p class="font-medium <?= $updateStatus === 'available' ? 'text-emerald-600' : (in_array($updateStatus, ['failed', 'rolled_back'], true) ? 'text-rose-600' : 'text-slate-600') ?>"><?= e($updateStatusLabels[$updateStatus] ?? ($updateStatus !== '' ? ucfirst($updateStatus) : 'Belum dicek')) ?></p><p class="text-[10px] text-slate-400"><?= e($installation['last_update_check_at'] ? ago($installation['last_update_check_at']) : '—') ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= $installation['storage_used_mb'] !== null ? number_format((float) $installation['storage_used_mb'], 0, ',', '.') . ' MB' : '—' ?><?php if ($installation['storage_limit_mb']): ?><p class="text-[10px] text-slate-400">dari <?= number_format((float) $installation['storage_limit_mb'] / 1024, 1, ',', '.') ?> GB</p><?php endif; ?></td>
                    <td class="px-4 py-3"><?= $installation['monitoring_consent'] ? badge('active', 'Disetujui') : badge('pending', 'Belum') ?></td>
                    <td class="px-4 py-3">
                        <?php $risk = (string) ($installation['security_risk_level'] ?? ''); ?>
                        <?php if ($risk !== ''): ?>
                            <?= badge($risk) ?>
                            <p class="mt-1 text-[10px] text-slate-500"><?= (int) ($installation['security_open_findings'] ?? 0) ?> terbuka &middot; skor <?= (int) ($installation['security_score'] ?? 0) ?></p>
                        <?php else: ?>
                            <span class="text-slate-400">Belum ada laporan</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3"><p class="text-slate-600"><?= e(ago($installation['last_seen_at'])) ?></p><p class="text-[10px] text-slate-400"><?= (int) $installation['heartbeats_7d'] ?> heartbeat 7h</p></td>
                    <td class="px-4 py-3 text-right"><a href="<?= e(url('/monitoring/' . $installation['id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Detail"><i data-lucide="eye" class="h-4 w-4"></i></a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>
