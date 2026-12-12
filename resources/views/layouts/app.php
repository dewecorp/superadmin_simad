<?php
use App\Core\Auth;
use App\Core\BrandingLogo;
use App\Core\Flash;
use App\Core\Settings;

$admin = Auth::user();
$flashes = Flash::pull();
$appName = (string) Settings::get('business_name', config('app.name'));
$appVersion = null;
try {
    $appVersion = App\Services\SystemUpdateService::currentLabel();
} catch (Throwable) {
    $appVersion = null;
}
$pageTitle = $title ?? 'Dashboard';
$businessLogo = BrandingLogo::displayUrl();
$notifications = [];
$unreadCount = 0;
if ($admin) {
    try {
        $notifications = App\Core\Database::fetchAll(
            "SELECT * FROM notifications WHERE admin_id = ? AND read_at IS NULL ORDER BY created_at DESC LIMIT 5",
            [(int) $admin['id']]
        );
        $unreadCount = (int) App\Core\Database::value("SELECT COUNT(*) FROM notifications WHERE admin_id = ? AND read_at IS NULL", [(int) $admin['id']]);
    } catch (Throwable) {
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> · <?= e($appName) ?></title>
    <?php if ($businessLogo): ?>
    <link rel="icon" href="<?= e($businessLogo) ?>" type="<?= str_ends_with((string) parse_url($businessLogo, PHP_URL_PATH), '.ico') ? 'image/x-icon' : 'image/png' ?>">
    <link rel="apple-touch-icon" href="<?= e($businessLogo) ?>">
    <?php endif; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        navy: { 50:'#f1f5f9', 100:'#e2e8f0', 600:'#1d4a75', 700:'#123a5f', 800:'#0d3050', 900:'#0b2b4e', 950:'#071d35' },
                        accent: { 50:'#ecfdf5', 100:'#d1fae5', 500:'#10b981', 600:'#059669', 700:'#047857' }
                    },
                    fontFamily: { sans: ['Plus Jakarta Sans','Inter','ui-sans-serif','system-ui','Segoe UI','sans-serif'] },
                    boxShadow: { card: '0 1px 2px rgba(15,23,42,.04), 0 8px 24px rgba(15,23,42,.04)' }
                }
            }
        }
    </script>
    <link rel="preload" href="<?= e(asset('fonts/plus-jakarta-sans-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script src="<?= e(asset('vendor/sweetalert2.all.min.js')) ?>"></script>
    <script>window.Swal || document.write('<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"><\/script>');</script>
    <script src="<?= e(asset('vendor/chart.umd.min.js')) ?>"></script>
    <script>window.Chart || document.write('<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"><\/script>');</script>
    <script src="<?= e(asset('vendor/lucide.min.js')) ?>"></script>
    <script>window.lucide || document.write('<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"><\/script>');</script>
</head>
<body class="h-full font-sans text-slate-700 antialiased" data-auto-modal="<?= e($autoModal ?? '') ?>" data-flashes="<?= e(json_encode($flashes, JSON_UNESCAPED_UNICODE)) ?>">
<div class="min-h-full">
    <?= component('sidebar', ['admin' => $admin]) ?>

    <div id="app-main" class="transition-all duration-200 lg:pl-64">
        <?= component('topbar', ['admin' => $admin, 'notifications' => $notifications, 'unreadCount' => $unreadCount, 'title' => $pageTitle]) ?>

        <main class="mx-auto max-w-[1600px] px-4 py-6 sm:px-6 lg:px-8">
            <?php if (!empty($breadcrumbs)): ?>
                <nav class="mb-4 flex items-center gap-2 text-xs text-slate-500" aria-label="Breadcrumb">
                    <a href="<?= e(url('/dashboard')) ?>" class="hover:text-navy-900">Dashboard</a>
                    <?php foreach ($breadcrumbs as $crumb): ?>
                        <i data-lucide="chevron-right" class="h-3.5 w-3.5"></i>
                        <?php if (!empty($crumb['url'])): ?>
                            <a href="<?= e($crumb['url']) ?>" class="hover:text-navy-900"><?= e($crumb['label']) ?></a>
                        <?php else: ?>
                            <span class="font-medium text-slate-700"><?= e($crumb['label']) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <?= $content ?>
        </main>

        <footer class="mx-auto max-w-[1600px] px-4 pb-6 text-xs text-slate-400 sm:px-6 lg:px-8">
            <?= e($appName) ?> · SIMAD Super Admin · <?= date('Y') ?><?php if ($appVersion !== null): ?> · v<?= e($appVersion) ?><?php endif; ?>
        </footer>
    </div>
</div>

<div id="mobile-sidebar-backdrop" class="fixed inset-0 z-30 hidden bg-slate-900/40 backdrop-blur-sm lg:hidden"></div>

<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php if (!empty($pageScripts)): foreach ($pageScripts as $script): ?>
<script src="<?= e($script) ?>"></script>
<?php endforeach; endif; ?>
<?php if (!empty($inlineScript)): ?>
<script><?= $inlineScript ?></script>
<?php endif; ?>
</body>
</html>
