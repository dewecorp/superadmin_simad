<?php
use App\Core\BrandingLogo;

$business = (string) setting('business_name', config('app.name'));
$logo = BrandingLogo::displayUrl();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan · <?= e($business) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; font-family: ui-sans-serif, system-ui, 'Segoe UI', sans-serif; font-size: 12px; }
        .sheet { max-width: 900px; margin: 24px auto; background: #fff; padding: 40px; box-shadow: 0 10px 30px rgba(15,23,42,.08); }
        h1 { font-size: 22px; margin: 0; letter-spacing: -.02em; }
        h2 { font-size: 13px; margin: 26px 0 8px; }
        .muted { color: #64748b; }
        .row { display: flex; justify-content: space-between; gap: 24px; }
        .cards { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-top: 22px; }
        .card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; }
        .card p { margin: 0; }
        .card .label { font-size: 9px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; }
        .card .value { font-size: 16px; font-weight: 700; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; border-bottom: 1px solid #e2e8f0; padding: 7px 6px; }
        td { padding: 8px 6px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
        .right { text-align: right; }
        .no { width: 32px; }
        .brand { display: flex; align-items: center; gap: 12px; }
        .logo { width: 40px; height: 40px; border-radius: 11px; overflow: hidden; border: 1px solid #e2e8f0; background: #fff; }
        .logo img { width: 100%; height: 100%; object-fit: contain; display: block; }
        .badge { display: inline-block; border-radius: 999px; background: #f1f5f9; padding: 3px 8px; font-size: 9px; }
        .actions { max-width: 900px; margin: 0 auto; display: flex; justify-content: flex-end; gap: 8px; }
        button { border: 0; border-radius: 10px; padding: 10px 16px; font-size: 12px; font-weight: 600; cursor: pointer; }
        .print { background: #0b2b4e; color: #fff; }
        .close { background: #e2e8f0; color: #0f172a; }
        @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; padding: 0; max-width: none; } .actions { display: none; } }
    </style>
</head>
<body>
<div class="actions">
    <button class="close" onclick="window.close()">Tutup</button>
    <button class="print" onclick="window.print()">Cetak / Simpan PDF</button>
</div>
<div class="sheet">
    <div class="row">
        <div class="brand">
            <div class="logo"><img src="<?= e($logo) ?>" alt="Logo <?= e($business) ?>"></div>
            <div>
                <h1><?= e($business) ?></h1>
                <p class="muted" style="margin:4px 0 0">Laporan bisnis SIMAD</p>
            </div>
        </div>
        <div class="right">
            <p class="muted" style="margin:0">Periode</p>
            <p style="margin:2px 0 0;font-weight:600"><?= e($label) ?></p>
            <p class="muted" style="margin:2px 0 0"><?= e(date_id($start)) ?> – <?= e(date_id($end)) ?></p>
        </div>
    </div>

    <div class="cards">
        <div class="card"><p class="label">Pendapatan</p><p class="value"><?= money($revenue) ?></p></div>
        <div class="card"><p class="label">Invoice terbit</p><p class="value"><?= money($invoiceIssued) ?></p></div>
        <div class="card"><p class="label">Pelanggan baru</p><p class="value"><?= number_format($newCustomers, 0, ',', '.') ?></p></div>
        <div class="card"><p class="label">Pembayaran</p><p class="value"><?= number_format($paymentCount, 0, ',', '.') ?></p></div>
    </div>

    <h2>Pendapatan per bulan</h2>
    <table>
        <thead><tr><th class="no">No</th><th>Bulan</th><th class="right">Total</th></tr></thead>
        <tbody><?php foreach ($monthly as $index => $row): ?><tr><td><?= $index + 1 ?></td><td><?= e(date_id($row['ym'] . '-01', 'F Y')) ?></td><td class="right"><?= money($row['total']) ?></td></tr><?php endforeach; ?><?php if (!$monthly): ?><tr><td colspan="3" class="muted">Tidak ada data.</td></tr><?php endif; ?></tbody>
    </table>

    <h2>Status lisensi</h2>
    <table>
        <thead><tr><th class="no">No</th><th>Status</th><th class="right">Jumlah</th></tr></thead>
        <tbody><?php foreach ($licenseStatus as $index => $row): ?><tr><td><?= $index + 1 ?></td><td><span class="badge"><?= e(status_label((string) $row['label'])) ?></span></td><td class="right"><?= (int) $row['total'] ?></td></tr><?php endforeach; ?><?php if (!$licenseStatus): ?><tr><td colspan="3" class="muted">Tidak ada lisensi.</td></tr><?php endif; ?></tbody>
    </table>

    <h2>Tunggakan jatuh tempo</h2>
    <table>
        <thead><tr><th class="no">No</th><th>Umur</th><th class="right">Invoice</th><th class="right">Total</th></tr></thead>
        <tbody><?php foreach ($aging as $index => $row): ?><tr><td><?= $index + 1 ?></td><td><?= e($row['bucket']) ?> hari</td><td class="right"><?= (int) $row['total_invoices'] ?></td><td class="right"><?= money($row['total']) ?></td></tr><?php endforeach; ?><?php if (!$aging): ?><tr><td colspan="4" class="muted">Tidak ada tunggakan.</td></tr><?php endif; ?></tbody>
    </table>

    <h2>Pelanggan teratas</h2>
    <table>
        <thead><tr><th class="no">No</th><th>Pelanggan</th><th class="right">Pembayaran</th><th class="right">Total</th></tr></thead>
        <tbody><?php foreach ($topCustomers as $index => $row): ?><tr><td><?= $index + 1 ?></td><td><?= e($row['name']) ?></td><td class="right"><?= (int) $row['payments'] ?></td><td class="right"><?= money($row['total']) ?></td></tr><?php endforeach; ?><?php if (!$topCustomers): ?><tr><td colspan="4" class="muted">Tidak ada data.</td></tr><?php endif; ?></tbody>
    </table>

    <p class="muted" style="margin-top:24px;font-size:10px">Dicetak <?= e(datetime_id(date('Y-m-d H:i:s'))) ?>. Pendapatan dihitung hanya dari pembayaran terverifikasi.</p>
</div>
</body>
</html>
