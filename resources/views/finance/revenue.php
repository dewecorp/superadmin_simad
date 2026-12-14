<?php use App\Core\Auth; ?>
<?= component('page-header', [
    'title' => 'Pendapatan',
    'subtitle' => 'Pendapatan dihitung dari pembayaran terverifikasi, bukan dari invoice terbit.',
    'actions' => '<a href="' . e(url('/reports?preset=custom&from=' . $start . '&to=' . $end)) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Laporan</a><a href="' . e(url('/finance/invoices')) . '" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white">Tagihan</a>',
]) ?>

<form action="<?= e(url('/finance/revenue')) ?>" method="get" class="mb-4 flex flex-wrap items-end gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card">
    <div><label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-slate-400" for="rev-preset">Periode</label><select id="rev-preset" name="preset" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"><option value="this_month" <?= selected($preset, 'this_month') ?>>Bulan ini</option><option value="last_month" <?= selected($preset, 'last_month') ?>>Bulan lalu</option><option value="30d" <?= selected($preset, '30d') ?>>30 hari</option><option value="year" <?= selected($preset, 'year') ?>>Tahun ini</option><option value="all" <?= selected($preset, 'all') ?>>Semua</option><option value="custom" <?= selected($preset, 'custom') ?>>Kustom</option></select></div>
    <div><label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-slate-400" for="rev-from">Dari</label><input id="rev-from" type="date" name="from" value="<?= e($start) ?>" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"></div>
    <div><label class="mb-1 block text-[10px] font-medium uppercase tracking-wide text-slate-400" for="rev-to">Sampai</label><input id="rev-to" type="date" name="to" value="<?= e($end) ?>" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"></div>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Reset</button>
    <span class="ml-auto text-[11px] text-slate-400"><?= e($label) ?> · <?= e(date_id($start)) ?>–<?= e(date_id($end)) ?></span>
</form>

<div class="mb-4 grid gap-3 sm:grid-cols-3">
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card sm:col-span-2"><p class="text-[10px] uppercase tracking-wide text-slate-500">Total terverifikasi</p><p class="mt-1.5 text-2xl font-semibold text-slate-900"><?= money($revenue) ?></p><p class="text-[10px] text-slate-400"><?= number_format($count, 0, ',', '.') ?> pembayaran</p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Rata-rata</p><p class="mt-1.5 text-2xl font-semibold text-slate-900"><?= money($count > 0 ? $revenue / $count : 0) ?></p><p class="text-[10px] text-slate-400">Per pembayaran</p></div>
</div>

<div class="grid gap-5 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card lg:col-span-2">
        <h2 class="text-sm font-semibold text-slate-900">Tren pendapatan</h2>
        <div class="mt-4 h-64"><canvas id="revenue-chart"></canvas></div>
    </section>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Per paket</h2>
        <?php if (empty($byPackage)): ?><p class="mt-4 text-xs text-slate-400">Belum ada data paket.</p><?php else: ?>
        <ul class="mt-4 space-y-3 text-xs">
            <?php foreach ($byPackage as $row): ?>
                <li><div class="flex items-center justify-between gap-2"><span class="truncate text-slate-600"><?= e($row['label'] ?: 'Tanpa paket') ?></span><span class="font-medium text-slate-800"><?= money($row['total']) ?></span></div><div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-accent-500" style="width:<?= $revenue > 0 ? min(100, (float) $row['total'] / $revenue * 100) : 0 ?>%"></div></div></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-2">
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Pelanggan teratas</h2></div>
        <?php if (empty($topCustomers)): ?><p class="px-5 py-6 text-xs text-slate-400">Belum ada data.</p><?php else: ?>
        <div class="divide-y divide-slate-50">
            <?php foreach ($topCustomers as $row): ?><a href="<?= e(url('/customers/' . $row['id'])) ?>" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50"><div><p class="text-xs font-medium text-slate-700"><?= e($row['name']) ?></p><p class="text-[10px] text-slate-400"><?= (int) $row['payments'] ?> pembayaran</p></div><span class="text-xs font-semibold text-slate-800"><?= money($row['total']) ?></span></a><?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Pembayaran terbaru</h2></div>
        <?php if (empty($recent)): ?><p class="px-5 py-6 text-xs text-slate-400">Belum ada pembayaran terverifikasi.</p><?php else: ?>
        <div class="divide-y divide-slate-50">
            <?php foreach ($recent as $row): ?><a href="<?= e(url('/finance/invoices/' . $row['invoice_id'])) ?>" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50"><div><p class="text-xs font-medium text-slate-700"><?= e($row['customer_name']) ?></p><p class="text-[10px] text-slate-400"><?= e($row['invoice_number']) ?> · <?= e(date_id($row['paid_at'])) ?></p></div><span class="text-xs font-semibold text-slate-800"><?= money($row['amount']) ?></span></a><?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('revenue-chart');
    if (!canvas || !window.Chart) return;
    const labels = <?= json_encode(array_map(static fn ($row) => date_id($row['ym'] . '-01', 'M Y'), $monthly), JSON_UNESCAPED_UNICODE) ?>;
    const values = <?= json_encode(array_map(static fn ($row) => (float) $row['total'], $monthly)) ?>;
    new Chart(canvas, {
        type: 'bar',
        data: { labels: labels, datasets: [{ label: 'Pendapatan', data: values, backgroundColor: '#10b981', borderRadius: 6, maxBarThickness: 36 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { callback: (value) => 'Rp ' + new Intl.NumberFormat('id-ID').format(value) }, grid: { color: '#f1f5f9' } }, x: { grid: { display: false } } } }
    });
});
</script>
