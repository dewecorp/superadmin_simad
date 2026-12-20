<?php
use App\Core\Auth;
$canManage = Auth::can('catalog.manage');
$canSync = Auth::can('catalog.sync');
?>
<?= component('page-header', [
    'title' => 'Katalog Fitur',
    'subtitle' => 'Identitas fitur memakai kode permanen dari manifest SIMAD. Nama menu boleh berubah tanpa menghapus kode.',
    'actions' => ($canSync ? '<form action="' . e(url('/feature-registry/request-sync')) . '" method="post" class="inline">' . csrf_field() . '<button class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="refresh-cw" class="mr-1.5 inline h-4 w-4"></i>Sinkronisasi katalog</button></form>' : '')
        . '<a href="' . e(url('/feature-registry/versions')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Riwayat konfigurasi</a>',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Total fitur</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $stats['all'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Belum ditetapkan</p><p class="mt-1.5 text-xl font-semibold text-amber-600"><?= (int) $stats['unassigned'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Dijual (aktif)</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $stats['active'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-slate-100/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Nonaktif</p><p class="mt-1.5 text-xl font-semibold text-slate-500"><?= (int) $stats['inactive'] ?></p></div>
</div>

<div class="mb-4 rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 text-xs text-emerald-800">
    <p class="font-semibold">Konfigurasi paket versi <?= (int) $config['version'] ?> · checksum <span class="font-mono"><?= e(substr((string) $config['checksum'], 0, 16)) ?>…</span></p>
    <p class="mt-1 text-emerald-700">Diterbitkan <?= e(date_id($config['created_at'])) ?>. Fitur baru dari manifest tidak otomatis masuk paket pelanggan; Owner harus mengaktifkan lalu mencentangnya pada paket.</p>
</div>

<form action="<?= e(url('/feature-registry')) ?>" method="get" class="mb-4 rounded-2xl border border-slate-200 bg-white p-3 shadow-card">
    <div class="grid gap-2 md:grid-cols-12">
        <div class="relative md:col-span-4"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Kode, nama, atau deskripsi fitur..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
        <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua status</option><?php foreach (App\Services\FeatureRegistryService::STATUSES as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
        <select name="category" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua kategori</option><?php foreach ($categories as $key): ?><option value="<?= e($key) ?>" <?= selected($category, $key) ?>><?= e($key) ?></option><?php endforeach; ?></select>
        <select name="module" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua modul</option><?php foreach ($modules as $key): ?><option value="<?= e($key) ?>" <?= selected($module, $key) ?>><?= e($key) ?></option><?php endforeach; ?></select>
        <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-2">Reset</button>
    </div>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
        <p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> fitur terdaftar<?= $filteredUnassigned > 0 ? ' · <span class="text-amber-600">' . (int) $filteredUnassigned . ' belum ditetapkan</span>' : '' ?></p>
        <?php if ($canManage): ?>
        <form action="<?= e(url('/feature-registry/activate-all')) ?>" method="post" data-confirm="<?= (int) $filteredUnassigned ?> fitur berstatus belum ditetapkan pada cakupan filter ini akan diaktifkan sekaligus. Fitur yang sengaja dinonaktifkan tidak ikut diubah. Lanjutkan?" data-confirm-title="Aktifkan Semua Fitur" data-confirm-button="Ya, aktifkan semua">
            <?= csrf_field() ?>
            <?php foreach (['q' => $q, 'category' => $category, 'module' => $module] as $name => $value): ?>
                <?php if ((string) $value !== ''): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e((string) $value) ?>"><?php endif; ?>
            <?php endforeach; ?>
            <button type="submit" class="rounded-xl bg-emerald-600 px-3.5 py-2 text-[11px] font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:bg-slate-300" <?= $filteredUnassigned > 0 ? '' : 'disabled' ?>>
                <i data-lucide="check-check" class="mr-1 inline h-3.5 w-3.5"></i>Aktifkan semua<?= $filteredUnassigned > 0 ? ' (' . (int) $filteredUnassigned . ')' : '' ?>
            </button>
        </form>
        <?php endif; ?>
    </div>
    <?php if (empty($features)): ?>
        <?= component('empty-state', ['icon' => 'blocks', 'title' => 'Katalog masih kosong', 'message' => 'Minta instalasi SIMAD mengirim manifest fitur melalui sinkronisasi.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[980px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Kode fitur</th><th class="px-4 py-3">Nama & deskripsi</th><th class="px-4 py-3">Induk Menu / Modul</th><th class="px-4 py-3">Versi</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($features as $index => $feature): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><span class="font-mono text-[11px] font-semibold text-navy-900"><?= e($feature['code']) ?></span><p class="mt-0.5 text-[10px] text-slate-400">Terakhir terlihat <?= e($feature['last_seen_at'] ? date_id($feature['last_seen_at']) : '—') ?></p></td>
                    <td class="px-4 py-3"><p class="font-medium text-slate-800"><?= e($feature['name']) ?></p><p class="mt-0.5 max-w-[340px] text-[10px] leading-relaxed text-slate-400"><?= e($feature['description'] ?: 'Tanpa deskripsi') ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><p><?= e($feature['category'] ?: '—') ?></p><p class="text-[10px] text-slate-400"><?= e($feature['module'] ?: '—') ?></p></td>
                    <td class="px-4 py-3 font-mono text-[11px] text-slate-500"><?= e($feature['version'] ?: '—') ?></td>
                    <td class="px-4 py-3"><?= badge($feature['status']) ?><?php if (!empty($feature['internal_only'])): ?> <span class="ml-1 inline-flex rounded-full bg-indigo-50 px-2 py-0.5 text-[9px] font-semibold text-indigo-700" title="Hanya untuk proyek utama/paket internal">Khusus internal</span><?php endif; ?></td>
                    <td class="px-4 py-3 text-right">
                        <?php if ($canManage): ?>
                        <div class="inline-flex gap-1">
                            <?php if ($feature['status'] !== 'active'): ?>
                            <form action="<?= e(url('/feature-registry/' . $feature['id'] . '/status')) ?>" method="post" data-confirm="Aktifkan fitur <?= e($feature['code']) ?> untuk dapat dipilih pada paket?" data-confirm-title="Aktifkan Fitur"><?= csrf_field() ?><input type="hidden" name="status" value="active"><button class="rounded-lg bg-emerald-50 px-2.5 py-1.5 text-[10px] font-semibold text-emerald-700 hover:bg-emerald-100">Aktifkan</button></form>
                            <?php endif; ?>
                            <?php if ($feature['status'] !== 'inactive'): ?>
                            <form action="<?= e(url('/feature-registry/' . $feature['id'] . '/status')) ?>" method="post" data-confirm="Nonaktifkan fitur <?= e($feature['code']) ?>? Fitur akan dicabut dari konfigurasi paket berikutnya." data-confirm-title="Nonaktifkan Fitur"><?= csrf_field() ?><input type="hidden" name="status" value="inactive"><button class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-[10px] font-semibold text-slate-600 hover:bg-slate-200">Nonaktifkan</button></form>
                            <?php endif; ?>
                        </div>
                        <?php else: ?><span class="text-[10px] text-slate-400">Hanya Owner</span><?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>

<div class="mt-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-semibold text-slate-700">Riwayat sinkronisasi manifest</p></div>
    <?php if (empty($syncLogs)): ?>
        <p class="px-4 py-6 text-center text-xs text-slate-400">Belum ada manifest yang diterima.</p>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Instalasi</th><th class="px-4 py-3">Manifest</th><th class="px-4 py-3">Diterima</th><th class="px-4 py-3">Baru</th><th class="px-4 py-3">Diperbarui</th><th class="px-4 py-3">IP</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($syncLogs as $index => $log): ?>
                <tr>
                    <td class="px-4 py-3 text-slate-400"><?= $index + 1 ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e(datetime_id($log['received_at'])) ?></td>
                    <td class="px-4 py-3"><p class="font-medium text-slate-700"><?= e($log['installation_name'] ?: $log['public_id']) ?></p><p class="text-[10px] text-slate-400"><?= e($log['customer_name'] ?: '—') ?></p></td>
                    <td class="px-4 py-3 font-mono text-[10px] text-slate-500"><?= e($log['manifest_version'] ?: '—') ?></td>
                    <td class="px-4 py-3"><?= (int) $log['received_count'] ?></td>
                    <td class="px-4 py-3 text-emerald-600"><?= (int) $log['created_count'] ?></td>
                    <td class="px-4 py-3 text-sky-600"><?= (int) $log['updated_count'] ?></td>
                    <td class="px-4 py-3 font-mono text-[10px] text-slate-400"><?= e($log['ip_address'] ?: '—') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
