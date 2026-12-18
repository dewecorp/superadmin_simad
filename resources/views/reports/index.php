<?php use App\Core\Auth; $canExport = Auth::can('reports.export'); ?>
<?= component('page-header', [
    'title' => 'Laporan',
    'subtitle' => 'Ringkasan pendapatan, pelanggan, lisensi, dan piutang. Ekspor CSV mengikuti filter periode.',
    'actions' => '<a href="' . e(url('/reports/print' . query_string())) . '" target="_blank" rel="noopener" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"><i data-lucide="printer" class="mr-1 inline h-3.5 w-3.5"></i>Cetak</a>'
        . ($canExport ? '<a href="' . e(url('/reports/export' . query_string(['type' => 'revenue']))) . '" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800">Ekspor pendapatan</a>' : ''),
]) ?>

<form action="<?= e(url('/reports')) ?>" method="get" class="mb-4 flex flex-wrap items-end gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card">
    <div><label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-slate-400" for="rep-preset">Periode</label><select id="rep-preset" name="preset" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"><option value="this_month" <?= selected($preset, 'this_month') ?>>Bulan ini</option><option value="last_month" <?= selected($preset, 'last_month') ?>>Bulan lalu</option><option value="30d" <?= selected($preset, '30d') ?>>30 hari</option><option value="year" <?= selected($preset, 'year') ?>>Tahun ini</option><option value="all" <?= selected($preset, 'all') ?>>Semua</option><option value="custom" <?= selected($preset, 'custom') ?>>Kustom</option></select></div>
    <div><label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-slate-400" for="rep-from">Dari</label><input id="rep-from" type="date" name="from" value="<?= e($start) ?>" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"></div>
    <div><label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-slate-400" for="rep-to">Sampai</label><input id="rep-to" type="date" name="to" value="<?= e($end) ?>" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"></div>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Reset</button>
    <span class="ml-auto text-[11px] text-slate-400"><?= e($label) ?> · <?= e(date_id($start)) ?>–<?= e(date_id($end)) ?></span>
</form>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Pendapatan terverifikasi</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= money($revenue) ?></p><p class="text-[10px] text-slate-400"><?= number_format($paymentCount, 0, ',', '.') ?> pembayaran</p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Invoice terbit</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= money($invoiceIssued) ?></p><p class="text-[10px] text-slate-400"><?= number_format($invoiceCount, 0, ',', '.') ?> invoice</p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Pelanggan baru</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= number_format($newCustomers, 0, ',', '.') ?></p><p class="text-[10px] text-slate-400">Periode terpilih</p></div>
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Lisensi aktif</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) array_sum(array_map(static fn ($row) => in_array($row['label'], ['active', 'renewal_due', 'grace'], true) ? (int) $row['total'] : 0, $licenseStatus)) ?></p><p class="text-[10px] text-slate-400">Aktif + tenggang</p></div>
</div>

<div class="grid gap-5 lg:grid-cols-2">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Pendapatan per bulan</h2>
        <div class="mt-4 h-64"><canvas id="chart-revenue"></canvas></div>
    </section>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Pertumbuhan pelanggan</h2>
        <div class="mt-4 h-64"><canvas id="chart-customers"></canvas></div>
    </section>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Status lisensi</h2>
        <ul class="mt-4 space-y-2 text-xs"><?php foreach ($licenseStatus as $row): ?><li class="flex items-center justify-between gap-2"><span><?= badge((string) $row['label']) ?></span><strong class="text-slate-700"><?= (int) $row['total'] ?></strong></li><?php endforeach; ?><?php if (!$licenseStatus): ?><li class="text-slate-400">Belum ada lisensi.</li><?php endif; ?></ul>
    </section>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Komposisi paket aktif</h2>
        <ul class="mt-4 space-y-2 text-xs"><?php foreach ($packageMix as $row): ?><li class="flex items-center justify-between gap-2"><span class="truncate text-slate-600"><?= e($row['label']) ?></span><strong class="text-slate-700"><?= (int) $row['total'] ?></strong></li><?php endforeach; ?><?php if (!$packageMix): ?><li class="text-slate-400">Belum ada paket aktif.</li><?php endif; ?></ul>
    </section>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Tunggakan per umur</h2>
        <ul class="mt-4 space-y-2 text-xs"><?php foreach ($aging as $row): ?><li class="flex items-center justify-between gap-2"><span class="text-slate-600"><?= e($row['bucket']) ?> hari</span><span class="text-right"><strong class="text-slate-700"><?= money($row['total']) ?></strong><span class="block text-[10px] text-slate-400"><?= (int) $row['total_invoices'] ?> invoice</span></span></li><?php endforeach; ?><?php if (!$aging): ?><li class="text-slate-400">Tidak ada tunggakan jatuh tempo.</li><?php endif; ?></ul>
    </section>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-2">
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Pelanggan teratas</h2></div>
        <?php if (empty($topCustomers)): ?><p class="px-5 py-6 text-xs text-slate-400">Belum ada data.</p><?php else: ?>
        <div class="divide-y divide-slate-50"><?php foreach ($topCustomers as $row): ?><div class="flex items-center justify-between gap-3 px-5 py-3"><div><p class="text-xs font-medium text-slate-700"><?= e($row['name']) ?></p><p class="text-[10px] text-slate-400"><?= (int) $row['payments'] ?> pembayaran</p></div><span class="text-xs font-semibold text-slate-800"><?= money($row['total']) ?></span></div><?php endforeach; ?></div>
        <?php endif; ?>
    </section>
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Operasional</h2></div>
        <div class="grid grid-cols-2 gap-4 p-5 text-xs">
            <div><p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Tiket</p><ul class="mt-2 space-y-1"><?php foreach ($tickets as $row): ?><li class="flex justify-between gap-2"><span class="text-slate-500"><?= e(status_label((string) $row['label'])) ?></span><strong class="text-slate-700"><?= (int) $row['total'] ?></strong></li><?php endforeach; ?><?php if (!$tickets): ?><li class="text-slate-400">Belum ada.</li><?php endif; ?></ul></div>
            <div><p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Permintaan fitur</p><ul class="mt-2 space-y-1"><?php foreach ($features as $row): ?><li class="flex justify-between gap-2"><span class="text-slate-500"><?= e(status_label((string) $row['label'])) ?></span><strong class="text-slate-700"><?= (int) $row['total'] ?></strong></li><?php endforeach; ?><?php if (!$features): ?><li class="text-slate-400">Belum ada.</li><?php endif; ?></ul></div>
        </div>
        <?php if ($canExport): ?>
        <div class="flex flex-wrap gap-2 border-t border-slate-100 px-5 py-3">
            <a href="<?= e(url('/reports/export' . query_string(['type' => 'invoices']))) ?>" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-[10px] font-medium text-slate-600 hover:bg-slate-50">CSV invoice</a>
            <a href="<?= e(url('/reports/export' . query_string(['type' => 'customers']))) ?>" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-[10px] font-medium text-slate-600 hover:bg-slate-50">CSV pelanggan</a>
        </div>
        <?php endif; ?>
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.Chart) return;
    const revenueLabels = <?= json_encode(array_map(static fn ($row) => date_id($row['ym'] . '-01', 'M Y'), $monthly), JSON_UNESCAPED_UNICODE) ?>;
    const revenueValues = <?= json_encode(array_map(static fn ($row) => (float) $row['total'], $monthly)) ?>;
    const customerLabels = <?= json_encode(array_map(static fn ($row) => date_id($row['ym'] . '-01', 'M Y'), $customerMonthly), JSON_UNESCAPED_UNICODE) ?>;
    const customerValues = <?= json_encode(array_map(static fn ($row) => (int) $row['total'], $customerMonthly)) ?>;
    const common = { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: '#f1f5f9' } }, x: { grid: { display: false } } } };
    const revCanvas = document.getElementById('chart-revenue');
    if (revCanvas) new Chart(revCanvas, { type: 'line', data: { labels: revenueLabels, datasets: [{ data: revenueValues, borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,.12)', fill: true, tension: 0.35, pointRadius: 3 }] }, options: common });
    const custCanvas = document.getElementById('chart-customers');
    if (custCanvas) new Chart(custCanvas, { type: 'bar', data: { labels: customerLabels, datasets: [{ data: customerValues, backgroundColor: '#0b2b4e', borderRadius: 6, maxBarThickness: 32 }] }, options: common });
});
</script>
