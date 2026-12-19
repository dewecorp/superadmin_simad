<?php
use App\Core\Auth;
$canManage = Auth::can('monitoring.manage');
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
    <div class="flex items-start gap-3">
        <a href="<?= e(url('/monitoring')) ?>" class="mt-0.5 rounded-xl border border-slate-200 bg-white p-2 text-slate-500 hover:bg-slate-50"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
        <div class="flex items-start gap-3">
            <div class="grid h-12 w-12 place-items-center rounded-2xl bg-navy-900 text-white"><i data-lucide="activity" class="h-6 w-6"></i></div>
            <div>
                <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-semibold tracking-tight text-slate-900"><?= e($installation['name']) ?></h1><?= badge($installation['status']) ?></div>
                <p class="mt-1 text-xs text-slate-500"><?= e($installation['installation_id']) ?> · <?= e($installation['domain']) ?></p>
            </div>
        </div>
    </div>
    <?php if ($canManage && $installation['status'] === 'active'): ?>
    <form action="<?= e(url('/monitoring/' . $installation['id'] . '/rotate-secret')) ?>" method="post" data-confirm="Rotasi API secret? Secret lama langsung tidak berlaku dan instalasi harus memperbarui konfigurasi." data-confirm-title="Rotasi API Secret">
        <?= csrf_field() ?><button class="rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-rose-700">Rotasi API secret</button>
    </form>
    <?php endif; ?>
</div>

<?php if ($rotatedSecret): ?>
<div class="mb-4 rounded-2xl border border-rose-200 bg-rose-50 p-4">
    <p class="text-xs font-semibold text-rose-900">API secret baru (hanya ditampilkan sekali)</p>
    <p class="mt-1 text-[11px] text-rose-800">Kirimkan melalui kanal aman. Simpan di konfigurasi instalasi segera.</p>
    <div class="mt-3 flex items-center gap-2">
        <code class="flex-1 break-all rounded-xl bg-white px-3 py-2.5 text-[11px] text-rose-900 ring-1 ring-rose-200"><?= e($rotatedSecret) ?></code>
        <button type="button" data-copy="<?= e($rotatedSecret) ?>" class="rounded-xl bg-rose-600 px-3 py-2 text-xs font-semibold text-white">Salin</button>
    </div>
</div>
<?php endif; ?>

<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Terakhir terlihat</p><p class="mt-1.5 text-sm font-semibold text-slate-900"><?= e(ago($installation['last_seen_at'])) ?></p><p class="text-[10px] text-slate-400"><?= e($installation['last_seen_at'] ? datetime_id($installation['last_seen_at']) : 'Belum ada heartbeat') ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Versi aplikasi</p><p class="mt-1.5 text-sm font-semibold text-slate-900"><?= e($installation['app_version'] ?: '—') ?></p><p class="text-[10px] text-slate-400">PHP <?= e($installation['php_version'] ?: '—') ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Penyimpanan</p><p class="mt-1.5 text-sm font-semibold text-slate-900"><?= $installation['storage_used_mb'] !== null ? number_format((float) $installation['storage_used_mb'] / 1024, 2, ',', '.') . ' GB' : '—' ?></p><p class="text-[10px] text-slate-400"><?= $installation['storage_limit_mb'] ? 'Batas ' . number_format((float) $installation['storage_limit_mb'] / 1024, 1, ',', '.') . ' GB' : 'Tanpa batas' ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Persetujuan monitoring</p><p class="mt-1.5 text-sm font-semibold <?= $installation['monitoring_consent'] ? 'text-emerald-600' : 'text-amber-600' ?>"><?= $installation['monitoring_consent'] ? 'Disetujui' : 'Belum disetujui' ?></p><p class="text-[10px] text-slate-400">Hanya metadata, tanpa konten</p></div>
</div>

<section class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div><h2 class="text-sm font-semibold text-slate-900">Kebijakan Update</h2><p class="mt-1 text-[11px] text-slate-400">Terpisah dari hak update lisensi. Semua perubahan dicatat.</p></div>
        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-medium text-slate-600"><?= e($installation['update_policy'] ?? 'APPROVAL_REQUIRED') ?></span>
    </div>
    <?php
    $release = $updateResolution['release'] ?? null;
    $reasonLabels = [
        'ok' => 'Rilis tersedia',
        'approval_required' => 'Menunggu persetujuan Owner',
        'update_not_entitled' => 'Lisensi tanpa hak update',
        'license_inactive' => 'Lisensi tidak aktif',
        'license_not_found' => 'Lisensi tidak ditemukan',
        'min_version_not_met' => 'Versi aplikasi belum memenuhi syarat',
        'php_version_not_supported' => 'Versi PHP tidak didukung',
        'signature_missing' => 'Rilis belum ditandatangani',
        'package_not_supported' => 'Rilis tidak untuk paket ini',
        'no_compatible_release' => 'Belum ada rilis yang cocok',
        'up_to_date' => 'Versi terbaru',
        'pinned_version_missing' => 'Versi pin belum diisi',
        'pinned_release_not_found' => 'Versi pin tidak ditemukan',
        'pinned_version_mismatch' => 'Versi pin tidak cocok',
    ];
    $updateStatus = (string) ($installation['last_update_status'] ?? $lastHeartbeat['update_status'] ?? '');
    $updateStatusLabels = [
        'available' => 'Rilis tersedia',
        'idle' => 'Menunggu pemeriksaan',
        'failed' => 'Gagal',
        'rolled_back' => 'Dikembalikan',
        'installed' => 'Terpasang',
        'up_to_date' => 'Versi terbaru',
        'approval_required' => 'Menunggu persetujuan',
        'no_compatible_release' => 'Belum ada rilis cocok',
        'update_not_entitled' => 'Lisensi tanpa hak update',
        'license_inactive' => 'Lisensi tidak aktif',
    ];
    ?>
    <div class="mt-4 grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p class="text-[10px] uppercase tracking-wide text-slate-500">Terakhir diperiksa SIMAD</p>
            <p class="mt-1 text-xs font-semibold text-slate-800"><?= e($installation['last_update_check_at'] ? datetime_id($installation['last_update_check_at']) : 'Belum pernah') ?></p>
            <p class="text-[10px] text-slate-400"><?= e($installation['last_update_check_at'] ? ago($installation['last_update_check_at']) : 'Menunggu Update Center') ?></p>
        </div>
        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p class="text-[10px] uppercase tracking-wide text-slate-500">Status update dari SIMAD</p>
            <p class="mt-1 text-xs font-semibold <?= $updateStatus === 'available' ? 'text-emerald-600' : (in_array($updateStatus, ['failed', 'rolled_back'], true) ? 'text-rose-600' : 'text-slate-800') ?>"><?= e($updateStatusLabels[$updateStatus] ?? ($updateStatus !== '' ? ucfirst($updateStatus) : 'Belum ada heartbeat')) ?></p>
            <p class="text-[10px] text-slate-400">Dilaporkan saat pemeriksaan/heartbeat</p>
        </div>
        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p class="text-[10px] uppercase tracking-wide text-slate-500">Rilis sesuai kebijakan</p>
            <p class="mt-1 text-xs font-semibold text-slate-800"><?= $release ? 'v' . e((string) $release['version']) : '—' ?></p>
            <p class="text-[10px] text-slate-400"><?= e($reasonLabels[$updateResolution['reason'] ?? ''] ?? ucfirst((string) ($updateResolution['reason'] ?? 'Belum ada rilis'))) ?> · <?= e((string) ($updateResolution['entitlement'] ?? 'none')) ?></p>
        </div>
    </div>
    <?php if ($canManage): ?>
    <form action="<?= e(url('/monitoring/' . $installation['id'] . '/update-policy')) ?>" method="post" class="mt-4 grid gap-3 lg:grid-cols-4">
        <?= csrf_field() ?>
        <div>
            <label for="ins-policy" class="mb-1.5 block text-xs font-medium text-slate-700">Kebijakan</label>
            <select id="ins-policy" name="update_policy" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <?php foreach (['APPROVAL_REQUIRED' => 'Persetujuan Owner', 'LATEST_ALLOWED' => 'Selalu versi terbaru', 'PINNED_VERSION' => 'Pin versi tertentu'] as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= selected($installation['update_policy'] ?? 'APPROVAL_REQUIRED', $value) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="ins-pinned" class="mb-1.5 block text-xs font-medium text-slate-700">Versi pin</label>
            <select id="ins-pinned" name="pinned_version" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <option value="">Tidak ada</option>
                <?php foreach ($publishedReleases as $release): ?><option value="<?= e($release['version']) ?>" <?= selected($installation['pinned_version'] ?? '', $release['version']) ?>>v<?= e($release['version']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="ins-channel" class="mb-1.5 block text-xs font-medium text-slate-700">Channel</label>
            <select id="ins-channel" name="update_channel" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                <?php foreach (['stable' => 'Stable', 'beta' => 'Beta', 'security' => 'Security'] as $value => $label): ?><option value="<?= e($value) ?>" <?= selected($installation['update_channel'] ?? 'stable', $value) ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="flex items-end"><button class="w-full rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800">Simpan kebijakan</button></div>
        <input type="hidden" name="notes" value="Diubah dari halaman monitoring.">
    </form>
    <?php endif; ?>
    <?php if ($policyHistories): ?>
    <div class="mt-4 overflow-x-auto border-t border-slate-100 pt-3">
        <table class="w-full min-w-[620px] text-left text-[11px]">
            <thead class="text-[10px] uppercase text-slate-400"><tr><th class="w-8 py-1.5">No</th><th class="py-1.5">Waktu</th><th class="py-1.5">Lama</th><th class="py-1.5">Baru</th><th class="py-1.5">Pin</th><th class="py-1.5">Oleh</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
            <?php foreach ($policyHistories as $index => $history): ?>
                <tr><td class="py-1.5 text-slate-400"><?= $index + 1 ?></td><td class="py-1.5 text-slate-500"><?= e(datetime_id($history['created_at'])) ?></td><td class="py-1.5"><?= e($history['old_policy'] ?? '—') ?></td><td class="py-1.5 font-medium text-slate-700"><?= e($history['new_policy']) ?></td><td class="py-1.5"><?= e($history['new_pinned_version'] ?: '—') ?></td><td class="py-1.5 text-slate-500"><?= e($history['admin_name'] ?: 'Sistem') ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<section class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold text-slate-900">Profil Madrasah</h2>
            <p class="mt-1 text-[11px] text-slate-400">Identitas utama dari profil madrasah.</p>
        </div>
        <?php if ($institution): ?>
        <a href="<?= e(url('/customers/' . $installation['customer_id'])) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Lihat profil</a>
        <?php endif; ?>
    </div>
    <?php if (!$institution): ?>
        <p class="mt-4 rounded-xl bg-slate-50 p-3 text-[11px] text-slate-500">Profil madrasah belum tersedia untuk pelanggan ini.</p>
    <?php else: ?>
    <dl class="mt-4 grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl bg-sky-50/60 p-3"><dt class="text-[10px] uppercase tracking-wide text-slate-500">Nama Madrasah</dt><dd class="mt-1 font-medium text-slate-800"><?= e($institution['name']) ?></dd></div>
        <div class="rounded-xl bg-sky-50/60 p-3"><dt class="text-[10px] uppercase tracking-wide text-slate-500">NPSN</dt><dd class="mt-1 text-slate-700"><?= e($institution['npsn'] ?: '—') ?></dd></div>
        <div class="rounded-xl bg-sky-50/60 p-3"><dt class="text-[10px] uppercase tracking-wide text-slate-500">Jenjang</dt><dd class="mt-1 text-slate-700"><?= e($institution['level'] ?: '—') ?></dd></div>
        <div class="rounded-xl bg-sky-50/60 p-3"><dt class="text-[10px] uppercase tracking-wide text-slate-500">Kepala Madrasah</dt><dd class="mt-1 text-slate-700"><?= e($institution['head_name'] ?: '—') ?></dd></div>
        <div class="rounded-xl bg-sky-50/60 p-3"><dt class="text-[10px] uppercase tracking-wide text-slate-500">WhatsApp</dt><dd class="mt-1 text-slate-700"><?= e($institution['phone'] ?: '—') ?></dd></div>
        <div class="rounded-xl bg-sky-50/60 p-3"><dt class="text-[10px] uppercase tracking-wide text-slate-500">Email</dt><dd class="mt-1 truncate text-slate-700"><?= e($institution['email'] ?: '—') ?></dd></div>
        <div class="rounded-xl bg-sky-50/60 p-3 sm:col-span-2 lg:col-span-4"><dt class="text-[10px] uppercase tracking-wide text-slate-500">Alamat</dt><dd class="mt-1 text-slate-700"><?= nl2br(e($institution['address'] ?: '—')) ?></dd></div>
    </dl>
    <?php endif; ?>
</section>

<div class="mt-5 grid gap-5 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Instalasi</h2>
        <dl class="mt-4 space-y-3 text-xs">
            <div class="flex justify-between gap-3"><dt class="text-slate-400">ID publik</dt><dd class="truncate text-right font-mono text-[10px] text-slate-600"><?= e($installation['installation_id']) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Tipe hosting</dt><dd class="text-right text-slate-600"><?= $installation['hosting_type'] === 'cloud' ? 'Cloud' : 'Self-Hosted' ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Domain</dt><dd class="text-right text-slate-600"><?= e($installation['domain']) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Fingerprint</dt><dd class="max-w-[60%] truncate text-right font-mono text-[10px] text-slate-600"><?= e($installation['fingerprint'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Backup</dt><dd class="text-right text-slate-600"><?= e($installation['backup_status'] ? ucfirst($installation['backup_status']) : 'Tidak diketahui') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Secret dirotasi</dt><dd class="text-right text-slate-600"><?= e($installation['api_secret_rotated_at'] ? datetime_id($installation['api_secret_rotated_at']) : '—') ?></dd></div>
        </dl>
        <?php if (!$installation['monitoring_consent']): ?><div class="mt-4 rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">Pelanggan belum memberikan persetujuan monitoring. Data heartbeat hanya ditampilkan bila pelanggan mengaktifkannya.</div><?php endif; ?>
        <?php if ($installation['notes']): ?><div class="mt-4 rounded-xl bg-slate-50 p-3 text-[11px] text-slate-600"><?= nl2br(e($installation['notes'])) ?></div><?php endif; ?>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Pelanggan</h2>
        <dl class="mt-4 space-y-3 text-xs">
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Nama</dt><dd class="text-right font-medium text-slate-700"><a href="<?= e(url('/customers/' . $installation['customer_id'])) ?>" class="hover:text-navy-700"><?= e($installation['customer_name']) ?></a></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Nomor</dt><dd class="text-right text-slate-600"><?= e($installation['customer_number']) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">WhatsApp</dt><dd class="text-right text-slate-600"><?= e($installation['phone'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Email</dt><dd class="truncate text-right text-slate-600"><?= e($installation['email'] ?: '—') ?></dd></div>
        </dl>
        <h3 class="mt-5 text-xs font-semibold text-slate-700">Lisensi</h3>
        <?php if (empty($licenses)): ?><p class="mt-2 text-[11px] text-slate-400">Belum ada lisensi.</p><?php else: ?>
        <div class="mt-2 space-y-2">
            <?php foreach ($licenses as $license): ?>
            <a href="<?= e(url('/licenses/' . $license['id'])) ?>" class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 p-2.5 hover:bg-slate-50">
                <div><p class="text-[11px] font-medium text-slate-700"><?= e($license['license_number']) ?></p><p class="text-[10px] text-slate-400"><?= e($license['package_name']) ?> · s/d <?= e(date_id($license['ends_at'])) ?></p></div>
                <?= badge($license['status']) ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Distribusi Update</h2>
        <?php if (empty($deployments)): ?><p class="mt-3 text-[11px] text-slate-400">Belum ada distribusi update.</p><?php else: ?>
        <div class="mt-3 space-y-2">
            <?php foreach ($deployments as $deployment): ?>
            <a href="<?= e(url('/updates/' . $deployment['release_id'])) ?>" class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 p-2.5 hover:bg-slate-50">
                <div><p class="font-mono text-[11px] font-medium text-slate-700">v<?= e($deployment['version']) ?></p><p class="text-[10px] text-slate-400"><?= e(ago($deployment['updated_at'])) ?> · <?= (int) $deployment['attempt_count'] ?>x</p></div>
                <?= badge($deployment['status']) ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</div>

<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Heartbeat Metadata</h2><p class="text-[11px] text-slate-400">Versi, penyimpanan, status lisensi, dan update. Tidak ada konten madrasah.</p></div>
    <?php if (empty($heartbeats)): ?>
        <p class="px-5 py-6 text-center text-xs text-slate-400">Belum ada heartbeat. Instalasi mengirim metadata saat validasi lisensi.</p>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-left text-xs">
            <thead class="text-[10px] uppercase text-slate-400"><tr><th class="w-12 px-5 py-3">No</th><th class="px-5 py-3">Waktu</th><th class="px-5 py-3">Versi</th><th class="px-5 py-3">PHP</th><th class="px-5 py-3">Penyimpanan</th><th class="px-5 py-3">Backup</th><th class="px-5 py-3">Lisensi</th><th class="px-5 py-3">Update</th><th class="px-5 py-3">IP</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($heartbeats as $index => $heartbeat): ?>
                <tr>
                    <td class="px-5 py-3 text-slate-400"><?= $index + 1 ?></td>
                    <td class="px-5 py-3 text-slate-500"><?= e(datetime_id($heartbeat['received_at'])) ?></td>
                    <td class="px-5 py-3 text-slate-600"><?= e($heartbeat['app_version'] ?: '—') ?></td>
                    <td class="px-5 py-3 text-slate-500"><?= e($heartbeat['php_version'] ?: '—') ?></td>
                    <td class="px-5 py-3 text-slate-500"><?= $heartbeat['storage_used_mb'] !== null ? number_format((float) $heartbeat['storage_used_mb'], 0, ',', '.') . ' MB' : '—' ?></td>
                    <td class="px-5 py-3 text-slate-500"><?= e($heartbeat['backup_status'] ? ucfirst($heartbeat['backup_status']) : '—') ?></td>
                    <td class="px-5 py-3"><?= $heartbeat['license_status'] ? badge((string) $heartbeat['license_status']) : '—' ?></td>
                    <td class="px-5 py-3 text-slate-500"><?= e($heartbeat['update_status'] ? ucfirst($heartbeat['update_status']) : '—') ?></td>
                    <td class="px-5 py-3 font-mono text-[10px] text-slate-400"><?= e($heartbeat['ip_address'] ?: '-') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Peristiwa Update Client</h2><p class="text-[11px] text-slate-400">Unduhan, verifikasi tanda tangan, backup, pemasangan, dan rollback yang dilaporkan SIMAD.</p></div>
    <?php if (empty($clientEvents)): ?>
        <p class="px-5 py-6 text-center text-xs text-slate-400">Belum ada peristiwa update dari instalasi.</p>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-left text-xs">
            <thead class="text-[10px] uppercase text-slate-400"><tr><th class="w-12 px-5 py-3">No</th><th class="px-5 py-3">Waktu</th><th class="px-5 py-3">Aksi</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Versi</th><th class="px-5 py-3">Tanda tangan</th><th class="px-5 py-3">Health</th><th class="px-5 py-3">Pesan</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
            <?php foreach ($clientEvents as $index => $event): ?>
                <tr>
                    <td class="px-5 py-3 text-slate-400"><?= $index + 1 ?></td>
                    <td class="px-5 py-3 text-slate-500"><?= e(datetime_id($event['created_at'])) ?></td>
                    <td class="px-5 py-3 text-slate-600"><?= e(ucfirst($event['action'])) ?></td>
                    <td class="px-5 py-3"><?= badge((string) $event['status']) ?></td>
                    <td class="px-5 py-3 font-mono text-[10px] text-slate-600"><?= e($event['from_version'] ?: '-') ?> → <?= e($event['to_version'] ?: '-') ?></td>
                    <td class="px-5 py-3 <?= $event['signature_verified'] ? 'text-emerald-600' : 'text-slate-400' ?>"><?= $event['signature_verified'] ? 'Terverifikasi' : 'Belum' ?></td>
                    <td class="px-5 py-3 text-slate-500"><?= e($event['health_status'] ?: '-') ?></td>
                    <td class="max-w-[260px] truncate px-5 py-3 text-[10px] text-slate-500"><?= e($event['message'] ?: '-') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
