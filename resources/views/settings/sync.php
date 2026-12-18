<?php
use App\Core\Auth;
$canManage = Auth::can('settings.manage');
$canSync = Auth::can('catalog.sync');
$values = array_column($settings, 'setting_value', 'setting_key');
$autoRequest = (string) ($values['sync_auto_request'] ?? '1') === '1';
$intervalHours = (int) ($values['sync_request_interval_hours'] ?? 24);
$offlineDays = (int) ($values['sync_offline_tolerance_days'] ?? 30);
$currentVersion = (int) $config['version'];
?>
<?= component('page-header', [
    'title' => 'Sinkronisasi SIMAD',
    'subtitle' => 'Atur kebijakan sinkronisasi manifest dan konfigurasi paket untuk instalasi SIMAD yang berjalan di hosting.',
    'actions' => '<a href="' . e(url('/settings')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Kembali ke pengaturan</a>'
        . ($canSync ? '<form action="' . e(url('/settings/sync/request')) . '" method="post" class="inline">' . csrf_field() . '<button class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="refresh-cw" class="mr-1.5 inline h-4 w-4"></i>Minta sinkronisasi semua</button></form>' : ''),
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Total instalasi</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $stats['total'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Aktif</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $stats['active'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Terhubung API</p><p class="mt-1.5 text-xl font-semibold text-sky-600"><?= (int) $stats['connected'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Sinkron 24 jam</p><p class="mt-1.5 text-xl font-semibold text-navy-900"><?= (int) $stats['synced_24h'] ?></p></div>
</div>

<div class="mb-4 rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 text-xs text-emerald-800">
    <p class="font-semibold">Konfigurasi paket versi <?= $currentVersion ?> · checksum <span class="font-mono"><?= e(substr((string) $config['checksum'], 0, 16)) ?>…</span></p>
    <p class="mt-1 text-emerald-700">Diterbitkan <?= e(date_id($config['created_at'])) ?>. Instalasi menarik konfigurasi bertanda tangan; Superadmin tidak mengirim file ke hosting.</p>
</div>

<div class="grid gap-4 lg:grid-cols-12">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card lg:col-span-5">
        <h2 class="text-sm font-semibold text-slate-900">Kebijakan sinkronisasi</h2>
        <p class="mt-1 text-[10px] leading-relaxed text-slate-400">Dipakai oleh endpoint konfigurasi paket dan permintaan manifest fitur.</p>
        <form action="<?= e(url('/settings/sync')) ?>" method="post" class="mt-4 space-y-4">
            <?= csrf_field() ?>
            <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3.5 text-xs text-slate-600">
                <input type="checkbox" name="sync_auto_request" value="1" <?= $autoRequest ? 'checked' : '' ?> <?= $canManage ? '' : 'disabled' ?> class="mt-0.5 rounded border-slate-300">
                <span><span class="block font-medium text-slate-700">Minta manifest otomatis</span><span class="mt-0.5 block text-[10px] text-slate-400">Saat konfigurasi paket berubah, instalasi aktif diminta mengirim manifest pada tarikan berikutnya.</span></span>
            </label>
            <div>
                <label for="sync_request_interval_hours" class="mb-1.5 block text-xs font-medium text-slate-700">Jeda minimal permintaan (jam)</label>
                <input id="sync_request_interval_hours" name="sync_request_interval_hours" type="number" min="1" max="365" value="<?= $intervalHours ?>" <?= $canManage ? '' : 'readonly' ?> class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <p class="mt-1 text-[10px] text-slate-400">Mencegah permintaan berulang ke instalasi yang baru saja disinkronkan.</p>
            </div>
            <div>
                <label for="sync_offline_tolerance_days" class="mb-1.5 block text-xs font-medium text-slate-700">Toleransi cache offline (hari)</label>
                <input id="sync_offline_tolerance_days" name="sync_offline_tolerance_days" type="number" min="1" max="365" value="<?= $offlineDays ?>" <?= $canManage ? '' : 'readonly' ?> class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <p class="mt-1 text-[10px] text-slate-400">Dipakai jika lisensi tidak memiliki nilai toleransi offline khusus. SIMAD tetap fail-closed setelah batas ini.</p>
            </div>
            <?php if ($canManage): ?>
            <div class="flex justify-end">
                <button class="rounded-xl bg-navy-900 px-5 py-2.5 text-xs font-semibold text-white hover:bg-navy-800">Simpan pengaturan</button>
            </div>
            <?php endif; ?>
        </form>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card lg:col-span-7">
        <h2 class="text-sm font-semibold text-slate-900">Konfigurasi hosting SIMAD</h2>
        <p class="mt-1 text-[10px] leading-relaxed text-slate-400">Isi environment di server hosting SIMAD, lalu jalankan sinkronisasi pertama. Secret API hanya ditampilkan sekali saat aktivasi atau rotasi.</p>
        <div class="mt-4 space-y-3">
            <div>
                <p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">URL Superadmin</p>
                <div class="mt-1 flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2.5">
                    <code class="flex-1 break-all font-mono text-[11px] text-slate-700"><?= e($superadminUrl) ?></code>
                    <button type="button" data-copy="<?= e($superadminUrl) ?>" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[10px] font-semibold text-slate-600 hover:bg-slate-100">Salin</button>
                </div>
            </div>
            <div>
                <p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">Endpoint tarik konfigurasi</p>
                <div class="mt-1 flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2.5">
                    <code class="flex-1 break-all font-mono text-[11px] text-slate-700">GET <?= e($configEndpoint) ?></code>
                    <button type="button" data-copy="<?= e($configEndpoint) ?>" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[10px] font-semibold text-slate-600 hover:bg-slate-100">Salin</button>
                </div>
            </div>
            <div>
                <p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">Endpoint kirim manifest</p>
                <div class="mt-1 flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2.5">
                    <code class="flex-1 break-all font-mono text-[11px] text-slate-700">POST <?= e($manifestEndpoint) ?></code>
                    <button type="button" data-copy="<?= e($manifestEndpoint) ?>" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[10px] font-semibold text-slate-600 hover:bg-slate-100">Salin</button>
                </div>
            </div>
            <div class="rounded-xl bg-slate-900 p-3.5 font-mono text-[10px] leading-relaxed text-slate-200">
                <p>SIMAD_FEATURE_SUPERADMIN=<?= e($superadminUrl) ?></p>
                <p>SIMAD_FEATURE_INSTALLATION_ID=&lt;dari detail lisensi&gt;</p>
                <p>SIMAD_FEATURE_API_SECRET=&lt;secret aktivasi/rotasi&gt;</p>
                <p>SIMAD_FEATURE_CACHE_MAX_AGE_DAYS=<?= $offlineDays ?></p>
                <p class="mt-2 text-slate-400"># cron harian di hosting</p>
                <p>15 2 * * * /usr/bin/php /path/simad/scripts/sync_features.php &gt;&gt; /path/simad/cache/feature_sync.log 2&gt;&amp;1</p>
            </div>
            <p class="text-[10px] leading-relaxed text-slate-400">Gunakan HTTPS. Jangan menaruh secret API di frontend. Instalasi tanpa kredensial tetap berjalan dalam mode legacy sampai dihubungkan.</p>
        </div>
    </section>
</div>

<div class="mt-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
        <p class="text-xs font-semibold text-slate-700">Instalasi SIMAD di hosting</p>
        <p class="text-[10px] text-slate-400"><?= (int) $stats['pending'] ?> permintaan sinkronisasi tertunda</p>
    </div>
    <?php if (empty($installations)): ?>
        <?= component('empty-state', ['icon' => 'server', 'title' => 'Belum ada instalasi', 'message' => 'Instalasi muncul setelah lisensi diaktivasi dari SIMAD menggunakan token aktivasi.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1180px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500">
                <tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Instalasi</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3">Paket / lisensi</th><th class="px-4 py-3">Versi config</th><th class="px-4 py-3">Manifest terakhir</th><th class="px-4 py-3">Terakhir terlihat</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($installations as $index => $installation): ?>
                <?php
                $installedVersion = $installation['feature_config_version'] !== null ? (int) $installation['feature_config_version'] : null;
                $versionState = $installedVersion === null ? 'never' : ($installedVersion >= $currentVersion ? 'current' : 'stale');
                ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= $index + 1 ?></td>
                    <td class="px-4 py-3">
                        <p class="font-medium text-slate-800"><?= e($installation['name']) ?></p>
                        <p class="mt-0.5 font-mono text-[10px] text-slate-400"><?= e($installation['installation_id']) ?></p>
                        <p class="mt-0.5 text-[10px] text-slate-400"><?= e($installation['domain']) ?> · <?= e($installation['hosting_type'] === 'self_hosted' ? 'Self-hosted' : ucfirst((string) $installation['hosting_type'])) ?></p>
                    </td>
                    <td class="px-4 py-3">
                        <p class="text-slate-700"><?= e($installation['customer_name']) ?></p>
                        <p class="mt-0.5 text-[10px] text-slate-400"><?= e($installation['customer_number'] ?: '—') ?></p>
                    </td>
                    <td class="px-4 py-3">
                        <?php if ($installation['license_id']): ?>
                        <a href="<?= e(url('/licenses/' . (int) $installation['license_id'])) ?>" class="font-medium text-navy-700 hover:underline"><?= e($installation['package_name'] ?: 'Paket tidak ditemukan') ?></a>
                        <p class="mt-0.5 text-[10px] text-slate-400"><?= e($installation['license_number']) ?></p>
                        <?php else: ?>
                        <span class="text-[10px] text-slate-400">Belum ada lisensi</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3">
                        <?php if ($versionState === 'never'): ?>
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-500">Belum pernah</span>
                        <?php elseif ($versionState === 'current'): ?>
                            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-medium text-emerald-700">v<?= $installedVersion ?> · terbaru</span>
                        <?php else: ?>
                            <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-medium text-amber-700">v<?= $installedVersion ?> · tertinggal</span>
                        <?php endif; ?>
                        <p class="mt-1 text-[10px] text-slate-400">Target v<?= $currentVersion ?></p>
                    </td>
                    <td class="px-4 py-3">
                        <?php if ($installation['last_manifest_at']): ?>
                        <p class="text-slate-600"><?= e(datetime_id($installation['last_manifest_at'])) ?></p>
                        <p class="mt-0.5 font-mono text-[10px] text-slate-400"><?= e($installation['last_manifest_version'] ?: '—') ?></p>
                        <p class="mt-0.5 text-[10px] text-slate-400">+<?= (int) $installation['last_created_count'] ?> baru · <?= (int) $installation['last_updated_count'] ?> diperbarui</p>
                        <?php else: ?>
                        <span class="text-[10px] text-slate-400">Belum ada manifest</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3">
                        <p class="text-slate-600"><?= $installation['last_seen_at'] ? e(datetime_id($installation['last_seen_at'])) : '—' ?></p>
                        <?php if (!empty($installation['feature_sync_requested_at'])): ?>
                        <p class="mt-1 text-[10px] font-medium text-amber-600">Diminta <?= e(datetime_id($installation['feature_sync_requested_at'])) ?></p>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3">
                        <?= badge($installation['status']) ?>
                        <p class="mt-1 text-[10px] text-slate-400"><?= !empty($installation['api_secret_encrypted']) ? 'API terhubung' : 'Belum terhubung' ?></p>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <?php if ($canSync && !empty($installation['api_secret_encrypted']) && $installation['status'] === 'active'): ?>
                        <form action="<?= e(url('/settings/sync/request/' . (int) $installation['id'])) ?>" method="post"><?= csrf_field() ?><button class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-[10px] font-semibold text-slate-700 hover:bg-slate-200">Minta sinkronisasi</button></form>
                        <?php else: ?>
                        <span class="text-[10px] text-slate-400">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
