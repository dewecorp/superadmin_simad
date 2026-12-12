<?php
use App\Core\BrandingLogo;
use App\Core\Flash;
$flashes = Flash::pull();
$appName = (string) config('app.name', 'SIMAD Business Management');
$businessLogo = BrandingLogo::displayUrl();
?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($title ?? 'Instalasi') ?> · <?= e($appName) ?></title>
    <?php if ($businessLogo): ?>
    <link rel="icon" href="<?= e($businessLogo) ?>" type="<?= str_ends_with((string) parse_url($businessLogo, PHP_URL_PATH), '.ico') ? 'image/x-icon' : 'image/png' ?>">
    <link rel="apple-touch-icon" href="<?= e($businessLogo) ?>">
    <?php endif; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { colors: {
            navy: { 50:'#f1f5f9',100:'#e2e8f0',600:'#1d4a75',700:'#123a5f',800:'#0d3050',900:'#0b2b4e',950:'#071d35' },
            accent: { 50:'#ecfdf5',100:'#d1fae5',500:'#10b981',600:'#059669',700:'#047857' }
        }, fontFamily:{ sans:['Plus Jakarta Sans','Inter','ui-sans-serif','system-ui','Segoe UI','sans-serif'] } } } }
    </script>
    <link rel="preload" href="<?= e(asset('fonts/plus-jakarta-sans-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script src="<?= e(asset('vendor/sweetalert2.all.min.js')) ?>"></script>
    <script>window.Swal || document.write('<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"><\/script>');</script>
    <script src="<?= e(asset('vendor/lucide.min.js')) ?>"></script>
    <script>window.lucide || document.write('<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"><\/script>');</script>
</head>
<body class="h-full font-sans text-slate-700 antialiased" data-flashes="<?= e(json_encode($flashes, JSON_UNESCAPED_UNICODE)) ?>">
<?= $content ?>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
