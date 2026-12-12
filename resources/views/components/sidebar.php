<?php
use App\Core\AdminAvatar;
use App\Core\Auth;
use App\Core\BrandingLogo;
use App\Core\Settings;

$can = static fn (string $permission): bool => Auth::can($permission);
$isActive = static function (array $prefixes): bool {
    foreach ($prefixes as $prefix) {
        if (App\Core\Url::pathIs($prefix)) return true;
    }
    return false;
};
$active = static fn (array $prefixes): string => $isActive($prefixes) ? 'bg-white/15 text-white shadow-sm ring-1 ring-inset ring-white/10 before:absolute before:inset-y-2 before:left-0 before:w-0.5 before:rounded-full before:bg-emerald-300' : 'text-slate-300 hover:bg-white/[0.08] hover:text-white';
$icon = static fn (string $name): string => '<i data-lucide="' . e($name) . '" class="h-[18px] w-[18px] shrink-0"></i>';
$businessLogo = BrandingLogo::displayUrl();
$sidebarAvatar = AdminAvatar::url($admin ?? null);
$appName = (string) Settings::get('business_name', config('app.name'));
$groups = [
    [
        'label' => null,
        'items' => [
            ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'url' => '/dashboard', 'prefixes' => ['/dashboard'], 'show' => $can('dashboard.view')],
        ],
    ],
    [
        'label' => 'Bisnis',
        'items' => [
            ['label' => 'Pelanggan', 'icon' => 'building-2', 'url' => '/customers', 'prefixes' => ['/customers'], 'show' => $can('customers.view')],
            ['label' => 'Yayasan', 'icon' => 'landmark', 'url' => '/foundations', 'prefixes' => ['/foundations'], 'show' => $can('foundations.view')],
            ['label' => 'Madrasah', 'icon' => 'school', 'url' => '/institutions', 'prefixes' => ['/institutions'], 'show' => $can('foundations.view')],
            ['label' => 'Produk & Paket', 'icon' => 'package', 'url' => '/packages', 'prefixes' => ['/packages', '/products'], 'show' => $can('products.view')],
            ['label' => 'Katalog Fitur', 'icon' => 'blocks', 'url' => '/feature-registry', 'prefixes' => ['/feature-registry'], 'show' => $can('catalog.view')],
            ['label' => 'Lisensi', 'icon' => 'key-round', 'url' => '/licenses', 'prefixes' => ['/licenses'], 'show' => $can('licenses.view')],
            ['label' => 'Langganan', 'icon' => 'refresh-cw', 'url' => '/subscriptions', 'prefixes' => ['/subscriptions'], 'show' => $can('subscriptions.view')],
        ],
    ],
    [
        'label' => 'Keuangan',
        'items' => [
            ['label' => 'Tagihan', 'icon' => 'receipt-text', 'url' => '/finance/invoices', 'prefixes' => ['/finance/invoices'], 'show' => $can('finance.view')],
            ['label' => 'Pembayaran', 'icon' => 'wallet-cards', 'url' => '/finance/payments', 'prefixes' => ['/finance/payments'], 'show' => $can('finance.view')],
            ['label' => 'Pendapatan', 'icon' => 'trending-up', 'url' => '/finance/revenue', 'prefixes' => ['/finance/revenue'], 'show' => $can('finance.view')],
            ['label' => 'Tunggakan', 'icon' => 'circle-alert', 'url' => '/finance/arrears', 'prefixes' => ['/finance/arrears'], 'show' => $can('finance.view')],
        ],
    ],
    [
        'label' => 'Operasional',
        'items' => [
            ['label' => 'Tiket Bantuan', 'icon' => 'life-buoy', 'url' => '/support/tickets', 'prefixes' => ['/support/tickets'], 'show' => $can('tickets.view')],
            ['label' => 'Permintaan Fitur', 'icon' => 'lightbulb', 'url' => '/features', 'prefixes' => ['/features'], 'show' => $can('features.view')],
            ['label' => 'Promo & Referral', 'icon' => 'badge-percent', 'url' => '/promos', 'prefixes' => ['/promos'], 'show' => $can('promos.view')],
        ],
    ],
    [
        'label' => 'Teknologi',
        'items' => [
            ['label' => 'Rilis & Update', 'icon' => 'rocket', 'url' => '/updates', 'prefixes' => ['/updates'], 'show' => $can('releases.view')],
            ['label' => 'Monitoring', 'icon' => 'activity', 'url' => '/monitoring', 'prefixes' => ['/monitoring'], 'show' => $can('monitoring.view')],
        ],
    ],
    [
        'label' => 'Lainnya',
        'items' => [
            ['label' => 'Laporan', 'icon' => 'chart-no-axes-combined', 'url' => '/reports', 'prefixes' => ['/reports'], 'show' => $can('reports.view')],
            ['label' => 'Pengaturan', 'icon' => 'settings', 'url' => '/settings', 'prefixes' => ['/settings'], 'show' => $can('settings.view')],
            ['label' => 'Administrator', 'icon' => 'users', 'url' => '/admins', 'prefixes' => ['/admins'], 'show' => $can('admins.view')],
        ],
    ],
];
?>
<aside id="sidebar" class="fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col bg-gradient-to-b from-[#102a43] via-[#123451] to-[#0b2238] text-slate-200 shadow-2xl shadow-slate-950/20 transition-all duration-200 lg:translate-x-0 lg:w-64" data-sidebar>
    <div class="flex h-16 items-center gap-3 border-b border-white/10 bg-white/[0.035] px-5">
        <?php if ($businessLogo): ?>
            <div class="grid h-9 w-9 shrink-0 place-items-center overflow-hidden rounded-xl bg-white p-1.5 shadow-sm ring-1 ring-white/20"><img src="<?= e($businessLogo) ?>" alt="Logo <?= e($appName) ?>" class="max-h-full max-w-full object-contain"></div>
        <?php else: ?>
            <div class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-emerald-300 to-teal-400 text-sm font-bold text-[#102a43] shadow-sm shadow-emerald-950/20">SB</div>
        <?php endif; ?>
        <div class="min-w-0 sidebar-label">
            <p class="truncate text-sm font-semibold tracking-tight text-white"><?= e($appName) ?></p>
            <p class="truncate text-[11px] text-slate-400">Super Admin</p>
        </div>
        <button type="button" class="ml-auto rounded-lg p-2 text-slate-400 hover:bg-white/10 hover:text-white lg:hidden" data-sidebar-close aria-label="Tutup menu">
            <i data-lucide="x" class="h-5 w-5"></i>
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 py-4 sidebar-scroll">
        <?php foreach ($groups as $group): ?>
            <?php
            $visible = array_values(array_filter($group['items'], static fn (array $item): bool => $item['show']));
            if (!$visible) continue;
            ?>
            <?php if ($group['label']): ?>
                <p class="sidebar-label mb-1 mt-5 px-3 text-[10px] font-semibold uppercase tracking-widest text-slate-400/80"><?= e($group['label']) ?></p>
            <?php endif; ?>
            <div class="space-y-1">
                <?php foreach ($visible as $item): ?>
                    <a href="<?= e(url($item['url'])) ?>" class="group relative flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-medium transition-colors duration-150 <?= $active($item['prefixes']) ?>" title="<?= e($item['label']) ?>"<?= $isActive($item['prefixes']) ? ' data-sidebar-active' : '' ?>>
                        <?= $icon($item['icon']) ?>
                        <span class="sidebar-label truncate"><?= e($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="border-t border-white/10 p-3">
        <button type="button" class="hidden w-full items-center justify-center rounded-xl px-3 py-2 text-slate-400 hover:bg-white/5 hover:text-white lg:flex" data-sidebar-collapse>
            <i data-lucide="panel-left-close" class="h-5 w-5" data-collapse-icon></i>
            <span class="sr-only">Ciutkan sidebar</span>
        </button>
        <div class="mt-2 flex items-center gap-3 rounded-xl bg-white/5 p-3 sidebar-profile">
            <div class="grid h-9 w-9 shrink-0 place-items-center overflow-hidden rounded-full bg-accent-500/20 text-xs font-semibold text-accent-100 ring-1 ring-white/10"><?php if ($sidebarAvatar): ?><img src="<?= e($sidebarAvatar) ?>" alt="Foto <?= e($admin['name'] ?? '') ?>" class="h-full w-full object-cover"><?php else: ?><?= e(initials($admin['name'] ?? 'A')) ?><?php endif; ?></div>
            <div class="min-w-0 sidebar-label">
                <p class="truncate text-xs font-semibold text-white"><?= e($admin['name'] ?? '') ?></p>
                <p class="truncate text-[11px] text-slate-400"><?= e($admin['email'] ?? '') ?></p>
            </div>
        </div>
    </div>
</aside>
