<?php
use App\Core\BrandingLogo;

$business = (string) setting('business_name', config('app.name'));
$logo = BrandingLogo::displayUrl();
$limitLabel = static function ($value) {
    return $value !== null && $value !== '' ? (string) (int) $value : '-';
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
        @page { size: A4 landscape; margin: 12mm; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; font-family: ui-sans-serif, system-ui, 'Segoe UI', sans-serif; font-size: 12px; }
        .sheet { max-width: 1000px; margin: 0 auto; background: #fff; padding: 16px 20px; box-shadow: 0 10px 30px rgba(15,23,42,.08); }
        .sheet-header { display: flex; align-items: center; gap: 12px; margin-bottom: 8px; text-transform: uppercase; }
        .header-logo { width: 40px; height: 40px; flex: 0 0 auto; }
        .header-text { flex: 1; text-align: center; }
        .muted { color: #64748b; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { text-align: center; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; border: 1px solid #cbd5e1; padding: 7px 8px; }
        td { font-size: 11px; padding: 7px 8px; border: 1px solid #cbd5e1; vertical-align: top; }
        .actions { max-width: 1000px; margin: 0 auto; display: flex; justify-content: flex-end; gap: 8px; }
        button { border: 0; border-radius: 10px; padding: 8px 14px; font-size: 12px; font-weight: 600; cursor: pointer; }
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
    <div class="sheet-header">
        <img src="<?= e($logo) ?>" alt="Logo <?= e($business) ?>" class="header-logo">
        <div class="header-text">
            <h1><?= e($business) ?></h1>
            <p class="muted" style="margin:4px 0 0; font-weight: 600;">Daftar Paket Aktif SIMAD</p>
            <p class="muted" style="margin:2px 0 0">Dibuat <?= e($printedAt) ?></p>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th class="right">No</th>
                <th>Nama Paket</th>
                <th>Kode</th>
                <th>Produk</th>
                <th>Distribusi</th>
                <th>Model</th>
                <th class="right">Harga Reguler</th>
                <th class="right">Harga Promo</th>
                <th class="right">Harga/Tahun</th>
                <th class="right">Durasi (Hari)</th>
                <th class="right">Batas L/P/GB</th>
                <th class="right">Fitur</th>
                <th class="right">Lisensi Aktif</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($packages as $index => $package): ?>
            <tr>
                <td class="right"><?= $index + 1 ?></td>
                <td><?= e((string) $package['name']) ?></td>
                <td><?= e((string) $package['code']) ?></td>
                <td><?= e((string) $package['product_name']) ?></td>
                <td><?= e($package['distribution'] === 'cloud' ? 'Cloud' : 'Self-Hosted') ?></td>
                <td><?= e($package['sale_model'] === 'perpetual' ? 'Jual putus' : 'Langganan') ?></td>
                <td class="right"><?= money($package['regular_price']) ?></td>
                <td class="right"><?= money($package['promo_price']) ?></td>
                <td class="right"><?= money($package['update_upgrade_price'] ?? 0) ?></td>
                <td class="right"><?= (int) $package['duration_days'] ?></td>
                <td class="right"><?= e($limitLabel($package['institution_limit']) . '/' . $limitLabel($package['user_limit']) . '/' . $limitLabel($package['storage_limit_gb'])) ?></td>
                <td class="right"><?= (int) ($package['feature_count'] ?? 0) ?></td>
                <td class="right"><?= (int) ($package['active_licenses'] ?? 0) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$packages): ?><tr><td colspan="14" class="muted">Tidak ada paket aktif yang cocok kriteria.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <p class="muted" style="margin-top:16px;font-size:10px">Dicetak <?= e($printedAt) ?>.</p>
</div>
<script>
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 250);
    });
</script>
</body>
</html>

