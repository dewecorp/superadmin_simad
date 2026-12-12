<?= component('page-header', [
    'title' => 'Riwayat Konfigurasi Paket',
    'subtitle' => 'Versi konfigurasi bertambah saat fitur paket berubah. Respons API selalu ditandatangani HMAC-SHA256.',
    'actions' => '<a href="' . e(url('/feature-registry')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Katalog fitur</a>',
]) ?>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> versi konfigurasi</p></div>
    <?php if (empty($versions)): ?>
        <?= component('empty-state', ['icon' => 'history', 'title' => 'Belum ada konfigurasi', 'message' => 'Versi pertama dibuat saat paket atau status fitur diubah.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Versi</th><th class="px-4 py-3">Checksum SHA-256</th><th class="px-4 py-3">Paket</th><th class="px-4 py-3">Entri fitur</th><th class="px-4 py-3">Alasan</th><th class="px-4 py-3">Dibuat oleh</th><th class="px-4 py-3">Waktu</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($versions as $index => $version): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><span class="inline-flex rounded-lg bg-navy-900 px-2.5 py-1 text-[11px] font-semibold text-white">v<?= (int) $version['version'] ?></span></td>
                    <td class="px-4 py-3 font-mono text-[10px] text-slate-500"><?= e($version['checksum']) ?></td>
                    <td class="px-4 py-3 text-slate-600"><?= (int) $version['package_count'] ?></td>
                    <td class="px-4 py-3 text-slate-600"><?= (int) $version['feature_total'] ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($version['reason'] ?: '—') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($version['admin_name'] ?: 'Sistem') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e(datetime_id($version['created_at'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>

<p class="mt-3 text-[11px] text-slate-400">Riwayat tidak dihapus. Instalasi SIMAD menyimpan cache konfigurasi terakhir dan tetap berjalan jika API sementara tidak tersedia.</p>
