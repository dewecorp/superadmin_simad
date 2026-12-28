<?php
use App\Core\Auth;

$canManage = Auth::can('releases.manage');
$latest = $source['latest'] ?? null;
$imported = $source['imported'] ?? null;
$sourceOk = !empty($source['ok']);
$sourceStale = !empty($source['stale']);
$available = !empty($source['available']) && is_array($latest);

$actions = '<a href="' . e(url('/updates/deployments')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Status distribusi</a>';
if ($canManage) {
    $actions .= '<form action="' . e(url('/updates/refresh')) . '" method="post" class="inline" data-progress-form data-progress-title="Memeriksa Sumber Rilis" data-progress-description="Menghubungi sumber rilis resmi dan membandingkan commit terbaru.">' . csrf_field()
        . '<button type="submit" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800">'
        . '<i data-lucide="refresh-cw" class="mr-1.5 inline h-4 w-4"></i>Periksa sumber</button></form>';
}
?>
<?= component('page-header', [
    'title' => 'Rilis & Update',
    'subtitle' => 'Rilis SIMAD dikenali otomatis dari sumber resmi, diverifikasi checksum SHA-256 dan tanda tangan Ed25519, lalu dibuka untuk pembaruan daring.',
    'actions' => $actions,
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Terpublikasi</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['published'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Draf</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['draft'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Target distribusi</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['deployments'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-rose-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Distribusi gagal</p><p class="mt-1.5 text-xl font-semibold text-rose-600"><?= (int) $counts['failed'] ?></p></div>
</div>

<section class="mb-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
        <div class="flex items-start gap-3">
            <div class="grid h-10 w-10 place-items-center rounded-xl bg-navy-900 text-white"><i data-lucide="radio-tower" class="h-5 w-5"></i></div>
            <div>
                <p class="text-sm font-semibold text-slate-900">Sumber Rilis Resmi</p>
                <p class="text-[11px] text-slate-400">Rilis SIMAD dikenali otomatis. Tidak perlu mengunggah ZIP manual.</p>
            </div>
        </div>
        <?php if (!$sourceOk): ?>
            <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[10px] font-semibold text-amber-700">Belum terhubung</span>
        <?php elseif ($sourceStale): ?>
            <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[10px] font-semibold text-amber-700">Data terakhir</span>
        <?php elseif ($available): ?>
            <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold text-emerald-700">Rilis baru tersedia</span>
        <?php else: ?>
            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold text-slate-600">Sudah terbaru</span>
        <?php endif; ?>
    </div>
    <div class="px-5 py-4">
        <?php if (!$sourceOk): ?>
            <div class="rounded-xl bg-amber-50 p-3 text-xs leading-relaxed text-amber-800">
                <?= e((string) ($source['message'] ?? 'Sumber rilis resmi belum dapat diperiksa.')) ?>
                <?php if ($canManage): ?><span class="block pt-1 text-amber-700">Klik <strong>Periksa sumber</strong> untuk mencoba lagi.</span><?php endif; ?>
            </div>
        <?php else: ?>
            <?php if ($sourceStale): ?>
                <div class="mb-3 rounded-xl bg-amber-50 p-3 text-xs leading-relaxed text-amber-800">
                    <?= e((string) ($source['message'] ?? 'Menampilkan data terakhir.')) ?>
                </div>
            <?php endif; ?>
            <div class="grid gap-3 text-xs sm:grid-cols-3">
                <div class="rounded-xl border border-slate-100 p-3">
                    <p class="text-[10px] uppercase tracking-wide text-slate-400">Versi sumber</p>
                    <p class="mt-1 font-mono text-sm font-semibold text-slate-800">v<?= e((string) ($latest['version'] ?? '—')) ?></p>
                </div>
                <div class="rounded-xl border border-slate-100 p-3">
                    <p class="text-[10px] uppercase tracking-wide text-slate-400">Commit</p>
                    <p class="mt-1 font-mono text-sm font-semibold text-slate-800"><?= e((string) ($latest['short'] ?? '—')) ?></p>
                </div>
                <div class="rounded-xl border border-slate-100 p-3">
                    <p class="text-[10px] uppercase tracking-wide text-slate-400">Waktu rilis</p>
                    <p class="mt-1 text-sm font-semibold text-slate-800"><?= e($latest && !empty($latest['date']) ? datetime_id($latest['date']) : '—') ?></p>
                </div>
            </div>

            <?php if ($latest && !empty($latest['message'])): ?>
                <div class="mt-3 rounded-xl bg-slate-50 p-3">
                    <p class="text-[10px] uppercase tracking-wide text-slate-400">Catatan sumber</p>
                    <p class="mt-1 whitespace-pre-line text-xs leading-relaxed text-slate-600"><?= e((string) $latest['message']) ?></p>
                </div>
            <?php endif; ?>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                <?php if ($imported): ?>
                    <a href="<?= e(url('/updates/' . (int) $imported['id'])) ?>" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                        Lihat rilis v<?= e((string) $imported['version']) ?>
                    </a>
                    <span class="text-[11px] text-slate-400">Rilis ini sudah diterbitkan dan dapat diperiksa SIMAD melalui API.</span>
                <?php elseif ($available): ?>
                    <?php if ($canManage): ?>
                        <form action="<?= e(url('/updates/import')) ?>" method="post" data-confirm="Terbitkan rilis v<?= e((string) $latest['version']) ?> dan buka pembaruan untuk instalasi aktif? Paket akan diunduh, dihitung checksum, dan ditandatangani." data-confirm-title="Terbitkan Rilis" data-progress-form data-progress-title="Menerbitkan Rilis v<?= e((string) $latest['version']) ?>" data-progress-description="Mengunduh arsip rilis resmi, memverifikasi checksum dan tanda tangan, lalu membukanya untuk instalasi aktif.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="sha" value="<?= e((string) $latest['sha']) ?>">
                            <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                                <i data-lucide="cloud-download" class="mr-1.5 inline h-4 w-4"></i>Terbitkan &amp; Buka Pembaruan
                            </button>
                        </form>
                    <?php else: ?>
                        <span class="text-[11px] text-slate-500">Rilis baru tersedia. Hubungi pemilik sistem untuk menerbitkannya.</span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
$releaseLog = $releaseLog ?? ['path' => '', 'relative' => 'storage/logs/release-error.log', 'exists' => false, 'writable' => false, 'size' => 0, 'entries' => []];
$logEntries = (array) ($releaseLog['entries'] ?? []);
?>
<section class="mb-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
        <div class="flex items-start gap-3">
            <div class="grid h-10 w-10 place-items-center rounded-xl <?= $logEntries ? 'bg-rose-50 text-rose-600' : 'bg-slate-100 text-slate-500' ?>"><i data-lucide="file-warning" class="h-5 w-5"></i></div>
            <div>
                <p class="text-sm font-semibold text-slate-900">Log Error Rilis &amp; Checksum</p>
                <p class="text-[11px] text-slate-400">Kegagalan penerbitan, validasi checksum/tanda tangan, dan pembukaan update tercatat di hosting.</p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold text-slate-600"><?= count($logEntries) ?> entri terbaru</span>
            <span class="rounded-full px-2.5 py-1 text-[10px] font-semibold <?= !empty($releaseLog['writable']) ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' ?>"><?= !empty($releaseLog['writable']) ? 'Log dapat ditulis' : 'Log tidak dapat ditulis' ?></span>
        </div>
    </div>
    <div class="px-5 py-4">
        <p class="text-[10px] text-slate-400">Berkas: <code class="font-mono text-slate-600"><?= e((string) ($releaseLog['relative'] ?? 'storage/logs/release-error.log')) ?></code></p>
        <?php if (!$logEntries): ?>
            <p class="mt-2 rounded-xl bg-slate-50 p-3 text-xs text-slate-500">Belum ada error rilis yang tercatat di hosting.</p>
        <?php else: ?>
            <div class="mt-3 space-y-2">
                <?php foreach ($logEntries as $entry): ?>
                    <div class="rounded-xl border border-rose-100 bg-rose-50/40 p-3 text-xs">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <p class="break-words font-semibold text-rose-800"><?= e((string) ($entry['message'] ?? 'Error tidak diketahui')) ?></p>
                                <p class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-[10px] text-slate-500">
                                    <span><?= e((string) ($entry['event'] ?? 'release_error')) ?></span>
                                    <?php if (!empty($entry['sha'])): ?><span class="font-mono">sha <?= e(substr((string) $entry['sha'], 0, 12)) ?></span><?php endif; ?>
                                    <?php if (!empty($entry['version'])): ?><span>v<?= e((string) $entry['version']) ?></span><?php endif; ?>
                                    <?php if (isset($entry['percent'])): ?><span><?= (int) $entry['percent'] ?>%</span><?php endif; ?>
                                    <?php if (!empty($entry['stage'])): ?><span>tahap <?= e((string) $entry['stage']) ?></span><?php endif; ?>
                                </p>
                                <p class="mt-1 break-all font-mono text-[10px] text-slate-500"><?= e((string) ($entry['type'] ?? 'Error')) ?>: <?= e((string) ($entry['file'] ?? '')) ?>:<?= e((string) ($entry['line'] ?? '')) ?></p>
                            </div>
                            <span class="shrink-0 text-[10px] text-slate-400"><?= e(!empty($entry['time']) ? datetime_id((string) $entry['time']) : '-') ?></span>
                        </div>
                        <?php if (!empty($entry['trace'])): ?>
                            <details class="mt-2">
                                <summary class="cursor-pointer text-[10px] font-medium text-rose-700">Detail teknis</summary>
                                <pre class="mt-1 max-h-48 overflow-auto whitespace-pre-wrap break-all rounded-lg bg-white/70 p-2 text-[10px] text-slate-600"><?= e((string) $entry['trace']) ?></pre>
                            </details>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<form action="<?= e(url('/updates')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card md:grid-cols-12">
    <div class="relative md:col-span-5"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Versi atau nama rilis..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua status</option><?php foreach (['draft','published','archived'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
    <select name="channel" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-3"><option value="">Semua channel</option><option value="stable" <?= selected($channel, 'stable') ?>>Stable</option><option value="beta" <?= selected($channel, 'beta') ?>>Beta</option><option value="security" <?= selected($channel, 'security') ?>>Security</option></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-2">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
        <p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> rilis</p>
        <?php if ($canManage && !empty($releases)): ?>
        <form id="bulk-delete-form" action="<?= e(url('/updates/bulk-delete')) ?>" method="post" class="flex flex-wrap items-center gap-2" data-confirm="Hapus permanen semua rilis yang dipilih beserta arsip paketnya? Tindakan ini tidak dapat dibatalkan." data-confirm-title="Hapus Rilis Terpilih" data-confirm-button="Ya, hapus permanen">
            <?= csrf_field() ?>
            <span class="text-[11px] text-slate-400">Centang rilis untuk dihapus sekaligus.</span>
            <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-rose-600 px-3.5 py-2 text-[11px] font-semibold text-white hover:bg-rose-700">
                <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Hapus terpilih
            </button>
        </form>
        <?php endif; ?>
    </div>
    <?php if (empty($releases)): ?>
        <?= component('empty-state', ['icon' => 'rocket', 'title' => 'Belum ada rilis', 'message' => 'Klik Periksa sumber. Rilis SIMAD akan dikenali otomatis, diverifikasi, lalu dibuka untuk pembaruan daring.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1000px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><?php if ($canManage): ?><th class="w-10 px-4 py-3"><input type="checkbox" data-check-all="input[name='ids[]']" class="rounded border-slate-300" aria-label="Pilih semua rilis"></th><?php endif; ?><th class="w-16 min-w-[4rem] px-4 py-3 text-center">No</th><th class="px-4 py-3">Versi</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Channel</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Paket</th><th class="px-4 py-3">Distribusi</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($releases as $index => $release): ?>
                <tr class="hover:bg-slate-50/60">
                    <?php if ($canManage): ?><td class="px-4 py-3"><input type="checkbox" name="ids[]" value="<?= (int) $release['id'] ?>" form="bulk-delete-form" class="rounded border-slate-300" aria-label="Pilih rilis v<?= e($release['version']) ?>"></td><?php endif; ?>
                    <td class="w-16 min-w-[4rem] whitespace-nowrap px-4 py-3 text-center text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3">
                        <a href="<?= e(url('/updates/' . $release['id'])) ?>" class="font-mono text-xs font-medium text-slate-800 hover:text-navy-700">v<?= e($release['version']) ?></a>
                        <?php if (!empty($release['source_commit'])): ?><span class="ml-1 font-mono text-[10px] text-slate-400" title="Commit sumber"><?= e(substr((string) $release['source_commit'], 0, 7)) ?></span><?php endif; ?>
                        <?php if ($release['is_mandatory']): ?><span class="ml-1 rounded bg-rose-50 px-1.5 py-0.5 text-[9px] font-semibold text-rose-600">WAJIB</span><?php endif; ?>
                    </td>
                    <td class="px-4 py-3"><p class="max-w-[220px] truncate text-slate-700"><?= e($release['name']) ?></p><p class="text-[10px] text-slate-400"><?= e($release['creator_name'] ?: 'Sistem') ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= e(ucfirst($release['channel'])) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($release['release_date'] ? date_id($release['release_date']) : '—') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= (int) $release['file_count'] ?> file</td>
                    <td class="px-4 py-3 text-slate-500"><?= (int) $release['installed_count'] ?>/<?= (int) $release['deployment_count'] ?> terpasang</td>
                    <td class="px-4 py-3"><?= badge($release['status']) ?></td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-end gap-1">
                            <a href="<?= e(url('/updates/' . $release['id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Detail"><i data-lucide="eye" class="h-4 w-4"></i></a>
                            <?php if ($canManage): ?>
                            <form action="<?= e(url('/updates/' . $release['id'] . '/delete')) ?>" method="post" data-confirm="Hapus permanen rilis v<?= e($release['version']) ?> beserta arsip paketnya? Tindakan ini tidak dapat dibatalkan." data-confirm-title="Hapus Rilis" data-confirm-button="Ya, hapus permanen"><?= csrf_field() ?><button class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Hapus"><i data-lucide="trash-2" class="h-4 w-4"></i></button></form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>

<?= component('progress-modal') ?>
