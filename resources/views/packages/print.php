<?php
use App\Core\BrandingLogo;

$business = (string) setting('business_name', config('app.name'));
$logo = BrandingLogo::displayUrl();
$limitLabel = static function ($value): string {
    return $value !== null && $value !== '' ? (string) (int) $value : 'Tanpa batas';
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Paket Aktif <?= e($business) ?></title>
    <style>
        * { box-sizing: border-box; }
        @page { size: 215mm 330mm; margin: 10mm; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; font-family: ui-sans-serif, system-ui, 'Segoe UI', sans-serif; font-size: 12px; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; padding: 16px 20px; box-shadow: 0 10px 30px rgba(15,23,42,.08); }
        .sheet-header { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 2px solid #0b2b4e; text-transform: uppercase; }
        .header-logo { width: 44px; height: 44px; flex: 0 0 auto; object-fit: contain; }
        .header-text { flex: 1; text-align: center; }
        .header-text h1 { margin: 0; font-size: 20px; letter-spacing: .02em; }
        .header-text p { margin: 3px 0 0; }
        .muted { color: #64748b; }
        .cards { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 4px; }
        .card { border: 2px solid #cbd5e1; border-radius: 10px; padding: 12px 14px; break-inside: avoid; page-break-inside: avoid; }
        .card-head { border-bottom: 1px dashed #cbd5e1; padding-bottom: 8px; margin-bottom: 8px; }
        .card-title { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
        .card-title h2 { margin: 0; font-size: 15px; text-transform: uppercase; letter-spacing: .02em; }
        .card-code { color: #64748b; font-size: 10px; }
        .badges { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 6px; }
        .badge { border: 1px solid #cbd5e1; border-radius: 999px; padding: 2px 8px; font-size: 9px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; color: #334155; }
        .badge.primary { background: #0b2b4e; border-color: #0b2b4e; color: #fff; }
        .prices { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 12px; margin: 8px 0; }
        .price-row { display: flex; justify-content: space-between; gap: 8px; border-bottom: 1px solid #f1f5f9; padding: 3px 0; }
        .price-row span { color: #64748b; font-size: 10px; text-transform: uppercase; letter-spacing: .03em; }
        .price-row strong { font-size: 12px; white-space: nowrap; }
        .meta { display: flex; flex-wrap: wrap; gap: 4px 14px; margin: 6px 0 8px; font-size: 10px; color: #475569; }
        .features h3 { margin: 0 0 5px; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #0b2b4e; }
        .feature-list { margin: 0; padding: 0; list-style: none; display: flex; flex-wrap: wrap; gap: 4px; }
        .feature-list li { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 6px; padding: 2px 7px; font-size: 10px; }
        .empty { color: #64748b; font-size: 10px; font-style: italic; }
        .actions { max-width: 820px; margin: 0 auto 8px; display: flex; justify-content: flex-end; gap: 8px; }
        button { border: 0; border-radius: 10px; padding: 8px 14px; font-size: 12px; font-weight: 600; cursor: pointer; }
        .print { background: #0b2b4e; color: #fff; }
        .close { background: #e2e8f0; color: #0f172a; }
        .footer { margin-top: 12px; font-size: 10px; }
        @media print {
            body { background: #fff; }
            .sheet { box-shadow: none; margin: 0; padding: 0; max-width: none; }
            .actions { display: none; }
            .card { border-color: #94a3b8; }
        }
    </style>
</head>
<body>
<div class="actions">
    <button class="close" onclick="window.close()">Tutup</button>
    <button class="print" onclick="window.print()">Cetak / Simpan PDF</button>
</div>
<div class="sheet">
    <div class="sheet-header">
        <img src="<?= e($logo) ?>" alt="Logo <?= e($business) ?>" class="header-logo">
        <div class="header-text">
            <h1><?= e($business) ?></h1>
            <p class="muted" style="font-weight: 600;">Daftar Paket Aktif SIMAD</p>
            <p class="muted">Dibuat <?= e($printedAt) ?></p>
        </div>
    </div>

    <div class="cards">
        <?php foreach ($packages as $index => $package): ?>
            <?php
            $packageFeatures = $features[(int) $package['id']] ?? [];
            $isPerpetual = ($package['sale_model'] ?? 'subscription') === 'perpetual';
            ?>
            <div class="card">
                <div class="card-head">
                    <div class="card-title">
                        <div>
                            <h2><?= $index + 1 ?>. <?= e((string) $package['name']) ?></h2>
                            <div class="card-code"><?= e((string) $package['code']) ?> · <?= e((string) $package['product_name']) ?></div>
                        </div>
                    </div>
                    <div class="badges">
                        <span class="badge primary"><?= e($package['distribution'] === 'cloud' ? 'Cloud' : 'Self-Hosted') ?></span>
                        <span class="badge"><?= e($isPerpetual ? 'Jual putus' : 'Langganan') ?></span>
                        <span class="badge"><?= (int) ($package['active_licenses'] ?? 0) ?> lisensi aktif</span>
                    </div>
                </div>

                <div class="prices">
                    <div class="price-row"><span>Harga Reguler</span><strong><?= money($package['regular_price']) ?></strong></div>
                    <div class="price-row"><span>Harga Promo</span><strong><?= money($package['promo_price']) ?></strong></div>
                    <div class="price-row"><span>Harga / Tahun</span><strong><?= money($package['update_upgrade_price'] ?? 0) ?></strong></div>
                    <div class="price-row"><span>Biaya Aktivasi</span><strong><?= money($package['activation_fee'] ?? 0) ?></strong></div>
                </div>

                <div class="meta">
                    <span>Durasi: <strong><?= (int) $package['duration_days'] ?> hari</strong></span>
                    <span>Hak Update: <strong><?= ($package['perpetual_update_entitlement'] ?? null) === 'none' ? 'Tidak' : 'Ya' ?></strong></span>
                    <span>Lembaga: <strong><?= e($limitLabel($package['institution_limit'])) ?></strong></span>
                    <span>Pengguna: <strong><?= e($limitLabel($package['user_limit'])) ?></strong></span>
                    <span>Penyimpanan: <strong><?= e($limitLabel($package['storage_limit_gb'])) ?> GB</strong></span>
                </div>

                <div class="features">
                    <h3>Rincian Fitur (<?= count($packageFeatures) ?>)</h3>
                    <?php if ($packageFeatures): ?>
                        <ul class="feature-list">
                            <?php foreach ($packageFeatures as $feature): ?>
                                <li><?= e($feature) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="empty" style="margin:0">Belum ada fitur terpilih.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (!$packages): ?>
            <p class="muted">Tidak ada paket aktif yang cocok kriteria.</p>
        <?php endif; ?>
    </div>

    <p class="muted footer">Dicetak <?= e($printedAt) ?> · Hanya paket aktif, non-trial, non-internal.</p>
</div>
<script>
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 250);
    });
</script>
</body>
</html>
