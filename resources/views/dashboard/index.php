<?= component('page-header', [
    'title' => 'Dashboard',
    'subtitle' => 'Ringkasan bisnis SIMAD untuk ' . strtolower($periodLabel) . '.',
    'actions' => '<a href="' . e(url('/reports')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"><i data-lucide="chart-no-axes-combined" class="mr-1.5 inline h-4 w-4"></i>Laporan lengkap</a>'
        . (App\Core\Auth::can('customers.create') ? '<button type="button" data-modal-open="modal-quick-customer" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Pelanggan baru</button>' : ''),
]) ?>

<div class="mb-5 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-card sm:flex-row sm:items-center sm:justify-between">
    <div class="flex flex-wrap items-center gap-1.5">
        <?php
        $presets = ['this_month' => 'Bulan Ini', 'last_month' => 'Bulan Lalu', '30d' => '30 Hari', 'year' => 'Tahun Ini', 'all' => 'Semua'];
        foreach ($presets as $key => $label):
        ?>
        <a href="<?= e(url('/dashboard' . query_string(['period' => $key, 'from' => null, 'to' => null]))) ?>" class="rounded-lg px-3 py-1.5 text-xs font-medium <?= $periodPreset === $key ? 'bg-navy-900 text-white' : 'text-slate-600 hover:bg-slate-100' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <form action="<?= e(url('/dashboard')) ?>" method="get" class="flex items-center gap-2">
        <input type="hidden" name="period" value="custom">
        <input type="date" name="from" value="<?= e($periodStart) ?>" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs">
        <span class="text-xs text-slate-400">s/d</span>
        <input type="date" name="to" value="<?= e($periodEnd) ?>" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs">
        <button class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-200">Terapkan</button>
    </form>
</div>

<div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
    <?= component('stat-card', ['label' => 'Total Pelanggan', 'value' => number_format($stats['total_customers'], 0, ',', '.'), 'icon' => 'building-2', 'color' => 'navy', 'url' => url('/customers')]) ?>
    <?= component('stat-card', ['label' => 'Pelanggan Aktif', 'value' => number_format($stats['active_customers'], 0, ',', '.'), 'icon' => 'circle-check-big', 'color' => 'green', 'hint' => $stats['inactive_customers'] . ' tidak aktif', 'url' => url('/customers?status=active')]) ?>
    <?= component('stat-card', ['label' => 'Pelanggan Baru', 'value' => number_format($stats['new_customers'], 0, ',', '.'), 'icon' => 'user-plus', 'color' => 'sky', 'hint' => 'Bulan berjalan']) ?>
    <?= component('stat-card', ['label' => 'Madrasah', 'value' => number_format($stats['total_institutions'], 0, ',', '.'), 'icon' => 'school', 'color' => 'violet', 'url' => url('/institutions')]) ?>
    <?= component('stat-card', ['label' => 'Yayasan', 'value' => number_format($stats['total_foundations'], 0, ',', '.'), 'icon' => 'landmark', 'color' => 'navy', 'url' => url('/foundations')]) ?>
    <?= component('stat-card', ['label' => 'Lisensi Aktif', 'value' => number_format($stats['active_licenses'], 0, ',', '.'), 'icon' => 'key-round', 'color' => 'green', 'url' => url('/licenses?status=active')]) ?>
    <?= component('stat-card', ['label' => 'Akan Berakhir', 'value' => number_format($stats['expiring_licenses'], 0, ',', '.'), 'icon' => 'calendar-clock', 'color' => 'amber', 'hint' => '≤ 30 hari', 'url' => url('/licenses?expiring=1')]) ?>
    <?= component('stat-card', ['label' => 'Tagihan Terbuka', 'value' => number_format($stats['unpaid_invoices'], 0, ',', '.'), 'icon' => 'receipt-text', 'color' => 'rose', 'hint' => money($stats['receivables']) . ' piutang', 'url' => url('/finance/invoices?status=unpaid')]) ?>
    <?= component('stat-card', ['label' => 'Pendapatan Periode', 'value' => money($stats['revenue']), 'icon' => 'trending-up', 'color' => 'green', 'hint' => $periodLabel, 'url' => url('/finance/revenue')]) ?>
    <?= component('stat-card', ['label' => 'Tiket Terbuka', 'value' => number_format($stats['open_tickets'], 0, ',', '.'), 'icon' => 'life-buoy', 'color' => 'amber', 'hint' => 'Belum selesai', 'url' => url('/support/tickets?open=1')]) ?>
</div>

<div class="mt-5 grid gap-5 xl:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card xl:col-span-2">
        <div class="mb-4 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Pendapatan Bulanan</h2>
                <p class="text-[11px] text-slate-400">Pembayaran terverifikasi 12 bulan terakhir</p>
            </div>
            <span class="rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-medium text-emerald-700"><?= money(array_sum(array_column($monthlyRevenue, 'value'))) ?></span>
        </div>
        <div class="h-64"><canvas id="chart-revenue"></canvas></div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Cloud vs Self-Hosted</h2>
        <p class="text-[11px] text-slate-400">Komposisi lisensi aktif</p>
        <?php if (empty($hostingMix)): ?>
            <?= component('empty-state', ['icon' => 'pie-chart', 'title' => 'Belum ada lisensi aktif', 'message' => 'Komposisi distribusi muncul setelah lisensi diaktifkan.']) ?>
        <?php else: ?>
            <div class="relative mx-auto mt-3 h-52 w-52"><canvas id="chart-hosting"></canvas></div>
            <div class="mt-3 space-y-2">
                <?php foreach ($hostingMix as $mix): ?>
                <div class="flex items-center justify-between text-xs">
                    <span class="flex items-center gap-2 text-slate-600"><span class="h-2 w-2 rounded-full <?= $mix['label'] === 'cloud' ? 'bg-emerald-500' : 'bg-navy-700' ?>"></span><?= $mix['label'] === 'cloud' ? 'Cloud' : 'Self-Hosted' ?></span>
                    <span class="font-semibold text-slate-800"><?= (int) $mix['value'] ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<div class="mt-5 grid gap-5 xl:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card xl:col-span-2">
        <h2 class="text-sm font-semibold text-slate-900">Pertumbuhan Pelanggan</h2>
        <p class="text-[11px] text-slate-400">Pelanggan baru per bulan (berdasarkan tanggal bergabung)</p>
        <div class="mt-4 h-56"><canvas id="chart-growth"></canvas></div>
    </section>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Komposisi Paket</h2>
        <p class="text-[11px] text-slate-400">Lisensi aktif per paket</p>
        <?php if (empty($packageMix)): ?>
            <?= component('empty-state', ['icon' => 'package-open', 'title' => 'Belum ada paket aktif', 'message' => 'Lisensi aktif akan terdistribusi per paket di sini.']) ?>
        <?php else: ?>
            <div class="mt-4 h-56"><canvas id="chart-packages"></canvas></div>
        <?php endif; ?>
        <div class="mt-3 rounded-xl border border-slate-100 bg-slate-50 p-3">
            <div class="flex items-center justify-between">
                <p class="text-[11px] font-medium text-slate-600">Tingkat perpanjangan</p>
                <p class="text-sm font-semibold text-slate-900"><?= $renewal['rate'] === null ? '—' : e((string) $renewal['rate']) . '%' ?></p>
            </div>
            <p class="mt-1 text-[10px] text-slate-400"><?= (int) $renewal['renewed'] ?> dari <?= (int) $renewal['due'] ?> riwayat langganan jatuh tempo 12 bulan terakhir diperpanjang.</p>
            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200">
                <div class="h-full rounded-full bg-accent-500" style="width: <?= e((string) ($renewal['rate'] ?? 0)) ?>%"></div>
            </div>
        </div>
    </section>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-2 xl:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <h2 class="text-sm font-semibold text-slate-900">Pelanggan Terbaru</h2>
            <a href="<?= e(url('/customers')) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Semua</a>
        </div>
        <div class="divide-y divide-slate-50">
            <?php if (empty($activities['customers'])): ?><p class="px-5 py-6 text-xs text-slate-400">Belum ada pelanggan.</p><?php endif; ?>
            <?php foreach ($activities['customers'] as $customer): ?>
            <a href="<?= e(url('/customers/' . $customer['id'])) ?>" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                <div class="grid h-8 w-8 place-items-center rounded-full bg-navy-50 text-[10px] font-semibold text-navy-800"><?= e(initials($customer['name'])) ?></div>
                <div class="min-w-0 flex-1"><p class="truncate text-xs font-medium text-slate-800"><?= e($customer['name']) ?></p><p class="text-[10px] text-slate-400"><?= e($customer['customer_number']) ?> · <?= e(ago($customer['created_at'])) ?></p></div>
                <span class="text-[10px] text-slate-400"><?= $customer['type'] === 'foundation' ? 'Yayasan' : 'Madrasah' ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <h2 class="text-sm font-semibold text-slate-900">Pembayaran Terbaru</h2>
            <a href="<?= e(url('/finance/payments')) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Semua</a>
        </div>
        <div class="divide-y divide-slate-50">
            <?php if (empty($activities['payments'])): ?><p class="px-5 py-6 text-xs text-slate-400">Belum ada pembayaran.</p><?php endif; ?>
            <?php foreach ($activities['payments'] as $payment): ?>
            <a href="<?= e(url('/finance/invoices/' . $payment['id'])) ?>" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                <div class="grid h-8 w-8 place-items-center rounded-full bg-emerald-50 text-emerald-700"><i data-lucide="wallet" class="h-4 w-4"></i></div>
                <div class="min-w-0 flex-1"><p class="truncate text-xs font-medium text-slate-800"><?= e($payment['customer_name']) ?></p><p class="text-[10px] text-slate-400"><?= e($payment['invoice_number']) ?> · <?= e(ago($payment['paid_at'])) ?></p></div>
                <div class="text-right"><p class="text-xs font-semibold text-slate-800"><?= money($payment['amount']) ?></p><p class="mt-0.5"><?= badge($payment['status']) ?></p></div>
            </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <h2 class="text-sm font-semibold text-slate-900">Lisensi Akan Berakhir</h2>
            <a href="<?= e(url('/licenses?expiring=1')) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Semua</a>
        </div>
        <div class="divide-y divide-slate-50">
            <?php if (empty($activities['licenses'])): ?><p class="px-5 py-6 text-xs text-slate-400">Tidak ada lisensi yang berakhir dalam 30 hari.</p><?php endif; ?>
            <?php foreach ($activities['licenses'] as $license): ?>
            <a href="<?= e(url('/licenses/' . $license['id'])) ?>" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                <div class="grid h-8 w-8 place-items-center rounded-full bg-amber-50 text-amber-700"><i data-lucide="calendar-clock" class="h-4 w-4"></i></div>
                <div class="min-w-0 flex-1"><p class="truncate text-xs font-medium text-slate-800"><?= e($license['customer_name']) ?></p><p class="text-[10px] text-slate-400"><?= e($license['license_number']) ?></p></div>
                <div class="text-right"><p class="text-xs font-semibold text-slate-800"><?= e(date_id($license['ends_at'])) ?></p><p class="text-[10px] text-slate-400"><?= e(status_label($license['status'])) ?></p></div>
            </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <h2 class="text-sm font-semibold text-slate-900">Tiket Terbaru</h2>
            <a href="<?= e(url('/support/tickets')) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Semua</a>
        </div>
        <div class="divide-y divide-slate-50">
            <?php if (empty($activities['tickets'])): ?><p class="px-5 py-6 text-xs text-slate-400">Belum ada tiket.</p><?php endif; ?>
            <?php foreach ($activities['tickets'] as $ticket): ?>
            <a href="<?= e(url('/support/tickets/' . $ticket['id'])) ?>" class="flex items-start gap-3 px-5 py-3 hover:bg-slate-50">
                <div class="mt-1 h-2 w-2 shrink-0 rounded-full <?= $ticket['priority'] === 'urgent' || $ticket['priority'] === 'high' ? 'bg-rose-500' : 'bg-slate-300' ?>"></div>
                <div class="min-w-0 flex-1"><p class="truncate text-xs font-medium text-slate-800"><?= e($ticket['subject']) ?></p><p class="text-[10px] text-slate-400"><?= e($ticket['customer_name']) ?> · <?= e($ticket['ticket_number']) ?></p></div>
                <?= badge($ticket['status']) ?>
            </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <h2 class="text-sm font-semibold text-slate-900">Permintaan Custom</h2>
            <a href="<?= e(url('/features')) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Semua</a>
        </div>
        <div class="divide-y divide-slate-50">
            <?php if (empty($activities['features'])): ?><p class="px-5 py-6 text-xs text-slate-400">Belum ada permintaan.</p><?php endif; ?>
            <?php foreach ($activities['features'] as $feature): ?>
            <a href="<?= e(url('/features/' . $feature['id'])) ?>" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                <div class="grid h-8 w-8 place-items-center rounded-full bg-violet-50 text-violet-700"><i data-lucide="lightbulb" class="h-4 w-4"></i></div>
                <div class="min-w-0 flex-1"><p class="truncate text-xs font-medium text-slate-800"><?= e($feature['title']) ?></p><p class="text-[10px] text-slate-400"><?= e($feature['customer_name']) ?> · <?= e($feature['request_number']) ?></p></div>
                <?= badge($feature['status']) ?>
            </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <h2 class="text-sm font-semibold text-slate-900">Update Aplikasi</h2>
            <a href="<?= e(url('/updates')) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Semua</a>
        </div>
        <div class="divide-y divide-slate-50">
            <?php if (empty($activities['releases'])): ?><p class="px-5 py-6 text-xs text-slate-400">Belum ada rilis.</p><?php endif; ?>
            <?php foreach ($activities['releases'] as $release): ?>
            <a href="<?= e(url('/updates/' . $release['id'])) ?>" class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50">
                <div class="grid h-8 w-8 place-items-center rounded-full bg-sky-50 text-sky-700"><i data-lucide="rocket" class="h-4 w-4"></i></div>
                <div class="min-w-0 flex-1"><p class="truncate text-xs font-medium text-slate-800">v<?= e($release['version']) ?> · <?= e($release['name']) ?></p><p class="text-[10px] text-slate-400"><?= e(date_id($release['release_date'])) ?></p></div>
                <?= badge($release['status']) ?>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<?php if (App\Core\Auth::can('customers.create')): ?>
<?= component('modal', [
    'id' => 'modal-quick-customer',
    'title' => 'Pelanggan Baru',
    'description' => 'Tambahkan madrasah atau yayasan. Data lengkap dapat dilengkapi kemudian.',
    'content' => App\Core\View::capture('customers/_quick_form', []),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-quick-customer" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
]) ?>
<?php endif; ?>

<?php
$revenueLabels = array_column($monthlyRevenue, 'label');
$revenueValues = array_column($monthlyRevenue, 'value');
$growthLabels = array_column($customerGrowth, 'label');
$growthValues = array_column($customerGrowth, 'value');
$hostingLabels = array_map(static fn ($row) => $row['label'] === 'cloud' ? 'Cloud' : 'Self-Hosted', $hostingMix);
$hostingValues = array_column($hostingMix, 'value');
$packageLabels = array_column($packageMix, 'label');
$packageValues = array_column($packageMix, 'value');
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
$revenueLabelsJson = json_encode($revenueLabels, $jsonFlags);
$revenueValuesJson = json_encode($revenueValues, $jsonFlags);
$growthLabelsJson = json_encode($growthLabels, $jsonFlags);
$growthValuesJson = json_encode($growthValues, $jsonFlags);
$hostingLabelsJson = json_encode($hostingLabels, $jsonFlags);
$hostingValuesJson = json_encode($hostingValues, $jsonFlags);
$packageLabelsJson = json_encode($packageLabels, $jsonFlags);
$packageValuesJson = json_encode($packageValues, $jsonFlags);
$inlineScript = <<<JS
(function(){
  const rupiah = v => 'Rp ' + new Intl.NumberFormat('id-ID').format(v || 0);
  const base = { responsive:true, maintainAspectRatio:false, plugins:{ legend:{ display:false } }, scales:{ x:{ grid:{ display:false }, ticks:{ font:{size:10}, color:'#94a3b8' } }, y:{ border:{ display:false }, grid:{ color:'#f1f5f9' }, ticks:{ font:{size:10}, color:'#94a3b8', callback: v => rupiah(v) } } } };
  if (document.getElementById('chart-revenue')) new Chart(document.getElementById('chart-revenue'), { type:'line', data:{ labels: {$revenueLabelsJson}, datasets:[{ data: {$revenueValuesJson}, borderColor:'#0b2b4e', backgroundColor:'rgba(11,43,78,.08)', fill:true, tension:.35, pointRadius:3, pointBackgroundColor:'#10b981', borderWidth:2 }] }, options: base });
  if (document.getElementById('chart-growth')) new Chart(document.getElementById('chart-growth'), { type:'bar', data:{ labels: {$growthLabelsJson}, datasets:[{ data: {$growthValuesJson}, backgroundColor:'#10b981', borderRadius:6, maxBarThickness:28 }] }, options: { ...base, scales:{ ...base.scales, y:{ ...base.scales.y, ticks:{ font:{size:10}, color:'#94a3b8', precision:0 } } } } });
  if (document.getElementById('chart-hosting')) new Chart(document.getElementById('chart-hosting'), { type:'doughnut', data:{ labels: {$hostingLabelsJson}, datasets:[{ data: {$hostingValuesJson}, backgroundColor:['#10b981','#0b2b4e'], borderWidth:0, cutout:'68%' }] }, options:{ responsive:true, maintainAspectRatio:false, plugins:{ legend:{ display:false } } } });
  if (document.getElementById('chart-packages')) new Chart(document.getElementById('chart-packages'), { type:'bar', data:{ labels: {$packageLabelsJson}, datasets:[{ data: {$packageValuesJson}, backgroundColor:['#0b2b4e','#10b981','#38bdf8','#a78bfa','#f59e0b','#f43f5e'], borderRadius:6, maxBarThickness:22 }] }, options:{ indexAxis:'y', responsive:true, maintainAspectRatio:false, plugins:{ legend:{ display:false } }, scales:{ x:{ grid:{ color:'#f1f5f9' }, ticks:{ font:{size:10}, color:'#94a3b8', precision:0 } }, y:{ grid:{ display:false }, ticks:{ font:{size:10}, color:'#64748b' } } } } });
})();
JS;
?>
<script>
<?= $inlineScript ?>
</script>
