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
    <div class="rounded-2xl border border-slate-200 bg-amber-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Persetujuan monitoring</p><p class="mt-1.5 text-sm font-semibold <?= $installation['monitoring_consent'] ? 'text-emerald-600' : 'text-amber-600' ?>"><?= $installation['monitoring_consent'] ? 'Disetujui' : 'Belum disetujui' ?></p><p class="text-[10px] text-slate-400">Operasional &amp; diagnosa keamanan</p></div>
</div>

<?php
$latestSecurityCounts = [];
if ($latestSecurityScan && !empty($latestSecurityScan['counts_json'])) {
    $decodedCounts = json_decode((string) $latestSecurityScan['counts_json'], true);
    if (is_array($decodedCounts)) $latestSecurityCounts = $decodedCounts;
}
$latestSecurityMeta = [];
if ($latestSecurityScan && !empty($latestSecurityScan['meta_json'])) {
    $decodedMeta = json_decode((string) $latestSecurityScan['meta_json'], true);
    if (is_array($decodedMeta)) $latestSecurityMeta = $decodedMeta;
}
$openSecurityCount = 0;
$ackSecurityCount = 0;
foreach ($securityFindings as $findingRow) {
    if ($findingRow['status'] === 'open') $openSecurityCount++;
    if ($findingRow['status'] === 'acknowledged') $ackSecurityCount++;
}
$securityRisk = (string) ($installation['security_risk_level'] ?? ($latestSecurityScan['risk_level'] ?? ''));
?>
<section id="keamanan" class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="flex items-center gap-2 text-sm font-semibold text-slate-900"><i data-lucide="shield-check" class="h-4 w-4 text-navy-700"></i> Diagnosa Keamanan</h2>
            <p class="mt-1 text-[11px] text-slate-400">Pengunjung mencurigakan, aktivitas mencurigakan, kerentanan, malware, backdoor, dan integritas file. Dilaporkan agen SIMAD bertanda tangan.</p>
        </div>
        <?php if ($securityRisk !== ''): ?><?= badge($securityRisk, $securityRiskLevels[$securityRisk] ?? status_label($securityRisk)) ?><?php endif; ?>
    </div>

    <?php if (!$latestSecurityScan): ?>
        <p class="mt-4 rounded-xl bg-slate-50 p-4 text-[11px] leading-relaxed text-slate-500">Belum ada laporan diagnosa keamanan. Di SIMAD, buka <strong>Lisensi &amp; Aktivasi</strong>, aktifkan persetujuan monitoring, lalu jalankan <strong>Diagnosa Keamanan</strong> atau jadwalkan <code>php scripts/security_scan.php</code>.</p>
    <?php else: ?>
    <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p class="text-[10px] uppercase tracking-wide text-slate-500">Skor keamanan</p>
            <p class="mt-1 text-lg font-semibold <?= (int) $latestSecurityScan['score'] >= 80 ? 'text-emerald-600' : ((int) $latestSecurityScan['score'] >= 50 ? 'text-amber-600' : 'text-rose-600') ?>"><?= (int) $latestSecurityScan['score'] ?>/100</p>
            <p class="text-[10px] text-slate-400">Risiko <?= e($securityRiskLevels[(string) $latestSecurityScan['risk_level']] ?? status_label((string) $latestSecurityScan['risk_level'])) ?></p>
        </div>
        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p class="text-[10px] uppercase tracking-wide text-slate-500">Pemindaian terakhir</p>
            <p class="mt-1 text-xs font-semibold text-slate-800"><?= e(datetime_id($latestSecurityScan['received_at'])) ?></p>
            <p class="text-[10px] text-slate-400"><?= e(ago($latestSecurityScan['received_at'])) ?> &middot; agen <?= e($latestSecurityScan['agent_version'] ?: '-') ?></p>
        </div>
        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p class="text-[10px] uppercase tracking-wide text-slate-500">Temuan terbuka</p>
            <p class="mt-1 text-lg font-semibold <?= $openSecurityCount > 0 ? 'text-rose-600' : 'text-emerald-600' ?>"><?= $openSecurityCount ?></p>
            <p class="text-[10px] text-slate-400"><?= $ackSecurityCount ?> diketahui &middot; <?= (int) $latestSecurityScan['findings_count'] ?> pada scan terakhir</p>
        </div>
        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p class="text-[10px] uppercase tracking-wide text-slate-500">Cakupan scan</p>
            <p class="mt-1 text-xs font-semibold text-slate-800"><?= (int) ($latestSecurityMeta['scanned_files'] ?? 0) ?> file PHP</p>
            <p class="text-[10px] text-slate-400"><?= (int) ($latestSecurityMeta['log_lines'] ?? 0) ?> baris log &middot; PHP <?= e($latestSecurityScan['php_version'] ?: '-') ?></p>
        </div>
    </div>

    <div class="mt-3 flex flex-wrap gap-2">
        <?php foreach ($securityCategories as $categoryKey => $categoryLabel): ?>
            <?php $categoryCount = (int) ($latestSecurityCounts['by_category'][$categoryKey] ?? 0); ?>
            <span class="inline-flex items-center gap-1.5 rounded-full border <?= $categoryCount > 0 ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-slate-200 bg-slate-50 text-slate-500' ?> px-2.5 py-1 text-[10px] font-medium">
                <?= e($categoryLabel) ?> <span class="font-semibold"><?= $categoryCount ?></span>
            </span>
        <?php endforeach; ?>
    </div>

    <?php if ($openSecurityCount > 0 || $securityFindings): ?>
    <div class="mt-4 overflow-x-auto border-t border-slate-100 pt-4">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-xs font-semibold text-slate-700">Daftar Temuan</h3>
            <p class="text-[10px] text-slate-400"><?= count($securityFindings) ?> terbaru dari <?= $securityFindingsTotal ?> total</p>
        </div>
        <table class="w-full min-w-[1080px] text-left text-xs">
            <thead class="text-[10px] uppercase text-slate-400"><tr><th class="w-10 py-2">No</th><th class="py-2">Kategori</th><th class="py-2">Tingkat</th><th class="py-2">Temuan</th><th class="py-2">Aktor / IP</th><th class="py-2">Waktu</th><th class="py-2">Status</th><?php if ($canManage): ?><th class="py-2 text-right">Tindakan</th><?php endif; ?></tr></thead>
            <tbody class="divide-y divide-slate-50">
            <?php foreach ($securityFindings as $fIndex => $finding): ?>
                <tr class="align-top">
                    <td class="py-2.5 text-slate-400"><?= $fIndex + 1 ?></td>
                    <td class="py-2.5 text-[11px] text-slate-600"><?= e($securityCategories[$finding['category']] ?? ucfirst((string) $finding['category'])) ?></td>
                    <td class="py-2.5"><?= badge((string) $finding['severity'], $securitySeverities[$finding['severity']] ?? null) ?></td>
                    <td class="max-w-[360px] py-2.5">
                        <p class="font-medium text-slate-800"><?= e($finding['title']) ?></p>
                        <?php if (!empty($finding['location'])): ?><p class="mt-0.5 break-all font-mono text-[10px] text-slate-500"><?= e($finding['location']) ?></p><?php endif; ?>
                        <?php if (!empty($finding['description']) || !empty($finding['evidence'])): ?>
                        <details class="mt-1 text-[10px] text-slate-500">
                            <summary class="cursor-pointer text-navy-700">Detail temuan</summary>
                            <?php if (!empty($finding['description'])): ?><p class="mt-1 leading-relaxed"><?= nl2br(e($finding['description'])) ?></p><?php endif; ?>
                            <?php if (!empty($finding['evidence'])): ?><pre class="mt-1 max-h-40 overflow-auto whitespace-pre-wrap break-all rounded-lg bg-slate-50 p-2 font-mono text-[10px] text-slate-600"><?= e($finding['evidence']) ?></pre><?php endif; ?>
                        </details>
                        <?php endif; ?>
                        <p class="mt-1 text-[10px] text-slate-400"><?= (int) $finding['occurrences'] ?>x terdeteksi &middot; pertama <?= e(datetime_id($finding['first_seen_at'])) ?></p>
                    </td>
                    <td class="py-2.5 text-[10px] text-slate-500">
                        <?php if (!empty($finding['actor'])): ?><p><?= e($finding['actor']) ?></p><?php endif; ?>
                        <?php if (!empty($finding['ip_address'])): ?><p class="font-mono"><?= e($finding['ip_address']) ?></p><?php endif; ?>
                    </td>
                    <td class="py-2.5 text-[10px] text-slate-500">
                        <p><?= e(datetime_id($finding['occurred_at'] ?: $finding['last_seen_at'])) ?></p>
                        <p class="text-slate-400"><?= e(ago($finding['occurred_at'] ?: $finding['last_seen_at'])) ?></p>
                    </td>
                    <td class="py-2.5"><?= badge((string) $finding['status'], $securityStatuses[$finding['status']] ?? null) ?></td>
                    <?php if ($canManage): ?>
                    <td class="py-2.5 text-right">
                        <form action="<?= e(url('/monitoring/' . $installation['id'] . '/security-findings/' . $finding['id'] . '/status')) ?>" method="post" class="flex flex-wrap items-center justify-end gap-1.5">
                            <?= csrf_field() ?>
                            <select name="status" class="rounded-lg border border-slate-200 px-2 py-1 text-[10px]">
                                <?php foreach ($securityStatuses as $statusKey => $statusLabel): ?>
                                    <option value="<?= e($statusKey) ?>" <?= selected($finding['status'], $statusKey) ?>><?= e($statusLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="note" value="<?= e($finding['resolution_note'] ?? '') ?>" maxlength="500" placeholder="Catatan" class="w-28 rounded-lg border border-slate-200 px-2 py-1 text-[10px]">
                            <button class="rounded-lg bg-navy-900 px-2.5 py-1 text-[10px] font-semibold text-white hover:bg-navy-800">Simpan</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if (count($securityScans) > 1): ?>
    <div class="mt-4 border-t border-slate-100 pt-3">
        <h3 class="mb-2 text-xs font-semibold text-slate-700">Riwayat Scan Keamanan</h3>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[620px] text-left text-[11px]">
                <thead class="text-[10px] uppercase text-slate-400"><tr><th class="py-1.5">Waktu</th><th class="py-1.5">Risiko</th><th class="py-1.5">Skor</th><th class="py-1.5">Temuan</th><th class="py-1.5">Agen</th><th class="py-1.5">Versi</th><th class="py-1.5">Durasi</th></tr></thead>
                <tbody class="divide-y divide-slate-50">
                <?php foreach ($securityScans as $scan): ?>
                    <tr>
                        <td class="py-1.5 text-slate-500"><?= e(datetime_id($scan['received_at'])) ?></td>
                        <td class="py-1.5"><?= badge((string) $scan['risk_level'], $securityRiskLevels[$scan['risk_level']] ?? null) ?></td>
                        <td class="py-1.5 text-slate-600"><?= (int) $scan['score'] ?></td>
                        <td class="py-1.5 text-slate-600"><?= (int) $scan['findings_count'] ?></td>
                        <td class="py-1.5 text-slate-500"><?= e($scan['agent_version'] ?: '-') ?></td>
                        <td class="py-1.5 text-slate-500"><?= e($scan['app_version'] ?: '-') ?></td>
                        <td class="py-1.5 text-slate-500"><?= $scan['scan_started_at'] && $scan['scan_finished_at'] ? max(0, strtotime((string) $scan['scan_finished_at']) - strtotime((string) $scan['scan_started_at'])) . 's' : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</section>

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
            <p class="mt-1 text-[11px] text-slate-400">Identitas utama dari profil SIMAD.</p>
        </div>
    </div>
    <?php if (!$simadProfile): ?>
        <p class="mt-4 rounded-xl bg-slate-50 p-3 text-[11px] text-slate-500">Profil SIMAD belum tersedia.</p>
    <?php else: ?>
    <dl class="mt-4 space-y-3 text-xs">
        <div class="flex justify-between gap-3"><dt class="text-slate-400">Nama Madrasah</dt><dd class="text-right font-medium text-slate-700"><?= e($simadProfile['nama_madrasah'] ?: '-') ?></dd></div>
        <?php if (!empty($simadProfile['npsn'])): ?><div class="flex justify-between gap-3"><dt class="text-slate-400">NPSN</dt><dd class="text-right font-medium text-slate-700"><?= e($simadProfile['npsn']) ?></dd></div><?php endif; ?>
        <div class="flex justify-between gap-3"><dt class="text-slate-400">Kepala Madrasah</dt><dd class="text-right font-medium text-slate-700"><?= e($simadProfile['kepala_madrasah'] ?: '-') ?></dd></div>
        <div class="flex justify-between gap-3"><dt class="text-slate-400">Alamat</dt><dd class="max-w-[60%] text-right"><?= nl2br(e($simadProfile['alamat'] ?: '—')) ?></dd></div>
        <div class="flex justify-between gap-3"><dt class="text-slate-400">Email</dt><dd class="truncate text-right"><?= e($simadProfile['email_madrasah'] ?: '—') ?></dd></div>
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
            <?php if (!empty($installation['backup_last_at'])): ?>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Backup terakhir</dt><dd class="text-right text-slate-600"><?= e(datetime_id($installation['backup_last_at'])) ?><br><span class="text-[10px] text-slate-400"><?= e(number_format((float) ($installation['backup_last_size_mb'] ?? 0), 2, ',', '.')) ?> MB &middot; <?= (int) ($installation['backup_count'] ?? 0) ?> file</span></dd></div>
            <?php endif; ?>
            <?php if ($installation['backup_auto_enabled'] !== null): ?>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Backup otomatis</dt><dd class="text-right text-slate-600"><?= !empty($installation['backup_auto_enabled']) ? 'Aktif' : 'Nonaktif' ?></dd></div>
            <?php endif; ?>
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
                    <td class="px-5 py-3 text-slate-500">
                        <?= e($heartbeat['backup_status'] ? ucfirst($heartbeat['backup_status']) : '-') ?>
                        <?php if (!empty($heartbeat['backup_last_at'])): ?>
                            <div class="text-[10px] text-slate-400"><?= e(datetime_id($heartbeat['backup_last_at'])) ?> &middot; <?= e(number_format((float) ($heartbeat['backup_last_size_mb'] ?? 0), 2, ',', '.')) ?> MB &middot; <?= (int) ($heartbeat['backup_count'] ?? 0) ?> file</div>
                        <?php endif; ?>
                    </td>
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

<?php
$backupRequestRows = $backupRequests ?? [];
$backupStatusLabels = $backupStatuses ?? [];
$activeBackupRequest = null;
foreach ($backupRequestRows as $backupRow) {
    if (in_array((string) ($backupRow['status'] ?? ''), ['pending', 'delivered'], true)) {
        $activeBackupRequest = $backupRow;
        break;
    }
}
?>
<section id="backup" class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
        <div>
            <h2 class="flex items-center gap-2 text-sm font-semibold text-slate-900"><i data-lucide="database-backup" class="h-4 w-4 text-navy-700"></i> Backup Database Client</h2>
            <p class="mt-1 text-[11px] text-slate-400">Dua arah: client menjalankan backup lokal otomatis, Superadmin dapat meminta backup saat dibutuhkan. File backup tetap di server client; Superadmin hanya menerima status dan metadata.</p>
        </div>
        <?= badge((string) ($installation['backup_status'] ?? 'unknown'), $installation['backup_status'] ? ucfirst((string) $installation['backup_status']) : 'Tidak diketahui') ?>
    </div>
    <div class="grid gap-3 p-5 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p class="text-[10px] uppercase tracking-wide text-slate-500">Backup lokal terakhir</p>
            <p class="mt-1 text-xs font-semibold text-slate-800"><?= e($installation['backup_last_at'] ? datetime_id($installation['backup_last_at']) : 'Belum ada laporan') ?></p>
            <p class="text-[10px] text-slate-400"><?= e($installation['backup_last_at'] ? ago($installation['backup_last_at']) : 'Dilaporkan lewat heartbeat') ?></p>
        </div>
        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p class="text-[10px] uppercase tracking-wide text-slate-500">Ukuran file terakhir</p>
            <p class="mt-1 text-xs font-semibold text-slate-800"><?= $installation['backup_last_size_mb'] !== null ? e(number_format((float) $installation['backup_last_size_mb'], 2, ',', '.')) . ' MB' : 'Belum ada data' ?></p>
            <p class="text-[10px] text-slate-400">File disimpan di folder backup client</p>
        </div>
        <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
            <p class="text-[10px] uppercase tracking-wide text-slate-500">Jumlah &amp; jadwal</p>
            <p class="mt-1 text-xs font-semibold text-slate-800"><?= (int) ($installation['backup_count'] ?? 0) ?> file &middot; <?= $installation['backup_auto_enabled'] !== null ? (!empty($installation['backup_auto_enabled']) ? 'Otomatis aktif' : 'Otomatis nonaktif') : 'Status otomatis belum dilaporkan' ?></p>
            <p class="text-[10px] text-slate-400">Retensi dan interval diatur di client</p>
        </div>
    </div>
    <?php if ($canManage): ?>
    <div class="border-t border-slate-100 px-5 py-4">
        <?php if ($installation['status'] !== 'active'): ?>
            <p class="rounded-xl bg-slate-50 p-3 text-[11px] text-slate-500">Permintaan backup hanya dapat dikirim ke instalasi berstatus aktif.</p>
        <?php elseif ($activeBackupRequest): ?>
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50/70 p-3">
                <div class="text-[11px] leading-relaxed text-amber-900">
                    Permintaan <strong>#<?= (int) $activeBackupRequest['id'] ?></strong> sedang aktif (<?= e((string) ($backupStatusLabels[$activeBackupRequest['status']] ?? status_label((string) $activeBackupRequest['status']))) ?>).
                    <?= !empty($activeBackupRequest['reason']) ? ' Alasan: ' . e((string) $activeBackupRequest['reason']) : '' ?>
                </div>
                <form action="<?= e(url('/monitoring/' . $installation['id'] . '/backup-requests/' . (int) $activeBackupRequest['id'] . '/cancel')) ?>" method="post" data-confirm="Batalkan permintaan backup aktif ini?" data-confirm-title="Batalkan Permintaan Backup">
                    <?= csrf_field() ?>
                    <button class="rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100">Batalkan permintaan</button>
                </form>
            </div>
        <?php else: ?>
            <form action="<?= e(url('/monitoring/' . $installation['id'] . '/backup-request')) ?>" method="post" class="grid gap-3 lg:grid-cols-[1fr_auto] lg:items-end">
                <?= csrf_field() ?>
                <div>
                    <label for="backup-reason" class="mb-1.5 block text-xs font-medium text-slate-700">Alasan permintaan backup (opsional)</label>
                    <input id="backup-reason" name="reason" type="text" maxlength="255" placeholder="Contoh: sebelum migrasi / investigasi insiden" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    <p class="mt-1 text-[10px] text-slate-400">Client akan membuat backup pada heartbeat bertanda tangan berikutnya. File tidak diunduh ke Superadmin.</p>
                </div>
                <button class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="database-backup" class="mr-1.5 inline h-3.5 w-3.5"></i>Minta Backup Client</button>
            </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="border-t border-slate-100 px-5 py-4">
        <h3 class="mb-3 text-xs font-semibold text-slate-700">Riwayat Permintaan Backup</h3>
        <?php if (!$backupRequestRows): ?>
            <p class="rounded-xl bg-slate-50 p-3 text-[11px] text-slate-500">Belum ada permintaan backup dari Superadmin. Backup otomatis client tetap berjalan sesuai jadwal lokal dan dilaporkan melalui heartbeat.</p>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[860px] text-left text-xs">
                <thead class="text-[10px] uppercase text-slate-400">
                    <tr><th class="w-10 py-2">No</th><th class="py-2">Diminta</th><th class="py-2">Oleh</th><th class="py-2">Alasan</th><th class="py-2">Status</th><th class="py-2">Hasil</th><th class="py-2">Selesai</th><th class="py-2 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                <?php foreach ($backupRequestRows as $index => $backupRow): ?>
                    <tr class="align-top">
                        <td class="py-2.5 text-slate-400"><?= $index + 1 ?></td>
                        <td class="py-2.5 text-slate-500"><?= e(datetime_id($backupRow['requested_at'])) ?><div class="text-[10px] text-slate-400"><?= e(ago($backupRow['requested_at'])) ?></div></td>
                        <td class="py-2.5 text-slate-500"><?= e($backupRow['admin_name'] ?: 'Sistem') ?></td>
                        <td class="max-w-[220px] py-2.5 text-[11px] text-slate-600"><?= e($backupRow['reason'] ?: '-') ?></td>
                        <td class="py-2.5"><?= badge((string) $backupRow['status'], $backupStatusLabels[$backupRow['status']] ?? null) ?></td>
                        <td class="py-2.5 text-[10px] text-slate-500">
                            <?php if (!empty($backupRow['backup_file'])): ?>
                                <p class="break-all font-mono text-slate-700"><?= e($backupRow['backup_file']) ?></p>
                                <p><?= e(number_format((float) ($backupRow['backup_size_mb'] ?? 0), 2, ',', '.')) ?> MB<?= !empty($backupRow['backup_method']) ? ' &middot; ' . e($backupRow['backup_method']) : '' ?><?= !empty($backupRow['backup_duration_ms']) ? ' &middot; ' . e(number_format((int) $backupRow['backup_duration_ms'] / 1000, 1, ',', '.')) . ' dtk' : '' ?></p>
                            <?php endif; ?>
                            <?php if (!empty($backupRow['error_message'])): ?><p class="break-words text-rose-600"><?= e($backupRow['error_message']) ?></p><?php endif; ?>
                            <?php if (empty($backupRow['backup_file']) && empty($backupRow['error_message'])): ?>-<?php endif; ?>
                        </td>
                        <td class="py-2.5 text-[10px] text-slate-500"><?= e(!empty($backupRow['finished_at']) ? datetime_id($backupRow['finished_at']) : '-') ?><?php if (!empty($backupRow['delivered_at'])): ?><div class="text-slate-400">Diterima <?= e(datetime_id($backupRow['delivered_at'])) ?></div><?php endif; ?></td>
                        <td class="py-2.5 text-right">
                            <?php if ($canManage && in_array((string) $backupRow['status'], ['pending', 'delivered'], true)): ?>
                                <form action="<?= e(url('/monitoring/' . $installation['id'] . '/backup-requests/' . (int) $backupRow['id'] . '/cancel')) ?>" method="post" data-confirm="Batalkan permintaan backup ini?" data-confirm-title="Batalkan Permintaan Backup">
                                    <?= csrf_field() ?>
                                    <button class="rounded-lg border border-slate-200 px-2.5 py-1 text-[10px] font-semibold text-slate-600 hover:bg-slate-50">Batalkan</button>
                                </form>
                            <?php else: ?>-<?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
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
