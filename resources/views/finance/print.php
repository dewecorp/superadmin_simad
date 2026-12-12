<?php
use App\Core\BrandingLogo;

$paid = array_sum(array_map(static fn ($payment) => (float) $payment['amount'], $payments));
$business = (string) setting('business_name', config('app.name'));
$address = (string) setting('business_address', '');
$phone = (string) setting('business_phone', '');
$email = (string) setting('business_email', '');
$logo = BrandingLogo::displayUrl();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($invoice['invoice_number']) ?> · <?= e($business) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; font-family: ui-sans-serif, system-ui, 'Segoe UI', sans-serif; font-size: 12px; }
        .sheet { max-width: 820px; margin: 24px auto; background: #fff; padding: 40px; box-shadow: 0 10px 30px rgba(15,23,42,.08); }
        .row { display: flex; justify-content: space-between; gap: 24px; }
        .muted { color: #64748b; }
        h1 { font-size: 22px; margin: 0; letter-spacing: -.02em; }
        h2 { font-size: 13px; margin: 0 0 6px; }
        .brand { display: flex; align-items: center; gap: 12px; }
        .logo { width: 52px; height: 52px; border-radius: 13px; overflow: hidden; display: grid; place-items: center; background: #fff; border: 1px solid #e2e8f0; }
        .logo img { width: 100%; height: 100%; object-fit: contain; display: block; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; border-bottom: 1px solid #e2e8f0; padding: 8px 6px; }
        td { padding: 10px 6px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
        .right { text-align: right; }
        .no { width: 32px; }
        .totals { margin-left: auto; max-width: 300px; margin-top: 18px; }
        .totals div { display: flex; justify-content: space-between; padding: 6px 0; }
        .totals .grand { border-top: 1px solid #e2e8f0; margin-top: 6px; padding-top: 10px; font-size: 16px; font-weight: 700; }
        .badge { display: inline-block; border-radius: 999px; background: #ecfdf5; color: #047857; padding: 4px 10px; font-size: 10px; font-weight: 600; }
        .note { margin-top: 26px; border-radius: 10px; background: #f8fafc; padding: 14px; color: #475569; line-height: 1.6; }
        .actions { max-width: 820px; margin: 0 auto 0; display: flex; justify-content: flex-end; gap: 8px; }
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
                <p class="muted" style="margin:4px 0 0"><?= e($address) ?><?= $phone ? ' · ' . e($phone) : '' ?><?= $email ? ' · ' . e($email) : '' ?></p>
            </div>
        </div>
        <div class="right">
            <h2>INVOICE</h2>
            <p style="margin:0;font-weight:600"><?= e($invoice['invoice_number']) ?></p>
            <p class="muted" style="margin:4px 0 0">Terbit: <?= e(date_id($invoice['issue_date'])) ?><br>Jatuh tempo: <?= e(date_id($invoice['due_date'])) ?></p>
            <p style="margin:8px 0 0"><?= badge($invoice['status']) ?></p>
        </div>
    </div>

    <div class="row" style="margin-top:28px">
        <div>
            <p class="muted" style="margin:0 0 4px">Ditagihkan kepada</p>
            <p style="margin:0;font-weight:600"><?= e($invoice['customer_name']) ?></p>
            <p class="muted" style="margin:3px 0 0"><?= e($invoice['customer_number']) ?><?= $invoice['district'] ? ' · ' . e($invoice['district']) : '' ?><?= $invoice['regency'] ? ', ' . e($invoice['regency']) : '' ?></p>
            <p class="muted" style="margin:3px 0 0"><?= e($invoice['phone'] ?: '') ?><?= $invoice['email'] ? ' · ' . e($invoice['email']) : '' ?></p>
        </div>
        <div class="right">
            <p class="muted" style="margin:0 0 4px">Rekening pembayaran</p>
            <p style="margin:0;font-weight:600"><?= e(setting('bank_name', '—')) ?></p>
            <p style="margin:3px 0 0"><?= e(setting('bank_account_number', '—')) ?></p>
            <p class="muted" style="margin:3px 0 0"><?= e(setting('bank_account_name', '—')) ?></p>
        </div>
    </div>

    <table>
        <thead><tr><th class="no">No</th><th>Deskripsi</th><th class="right">Qty</th><th class="right">Harga</th><th class="right">Jumlah</th></tr></thead>
        <tbody>
        <?php foreach ($items as $index => $item): ?>
            <tr><td><?= $index + 1 ?></td><td><?= e($item['description']) ?></td><td class="right"><?= (int) $item['quantity'] ?></td><td class="right"><?= money($item['unit_price']) ?></td><td class="right"><?= money($item['amount']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="totals">
        <div><span class="muted">Subtotal</span><span><?= money($invoice['subtotal']) ?></span></div>
        <?php if ((float) $invoice['discount_amount'] > 0): ?><div><span class="muted">Diskon</span><span>-<?= money($invoice['discount_amount']) ?></span></div><?php endif; ?>
        <?php if ((float) $invoice['tax_amount'] > 0): ?><div><span class="muted">Pajak</span><span><?= money($invoice['tax_amount']) ?></span></div><?php endif; ?>
        <div class="grand"><span>Total</span><span><?= money($invoice['total_amount']) ?></span></div>
        <div><span class="muted">Terverifikasi</span><span><?= money($paid) ?></span></div>
    </div>

    <div class="note">
        <strong>Catatan:</strong> <?= e(setting('invoice_notes', 'Pembayaran diverifikasi maksimal 1x24 jam pada hari kerja.')) ?><br>
        Pembayaran dianggap sah setelah diverifikasi oleh tim keuangan. Bukti transfer saja tidak mengaktifkan lisensi.
    </div>
</div>
</body>
</html>
