<?php
use App\Core\AdminAvatar;
use App\Core\Auth;
use App\Services\SystemUpdateService; 

$avatarUrl = AdminAvatar::url(Auth::user());

$systemVersion = null;
if (Auth::isSuperAdmin()) {
    try {
        $systemVersion = SystemUpdateService::currentLabel();
    } catch (Throwable) {
        $systemVersion = null;
    }
}
?>
<header class="sticky top-0 z-20 border-b border-[#123451]/15 bg-gradient-to-r from-[#102a43] via-[#123451] to-[#0b2238] text-white shadow-md shadow-slate-950/10">
    <div class="flex h-16 items-center gap-3 px-4 sm:px-6 lg:px-8">
        <button type="button" class="rounded-xl p-2 text-slate-300 transition hover:bg-white/10 hover:text-white lg:hidden" data-sidebar-open aria-label="Buka menu">
            <i data-lucide="menu" class="h-5 w-5"></i>
        </button>

        <div class="hidden min-w-0 md:block">
            <h1 class="truncate text-sm font-semibold text-white"><?= e($title ?? 'Dashboard') ?></h1>
            <p class="text-[11px] text-slate-300/80"><time data-jakarta-clock datetime="<?= e(date('c')) ?>"><?= e(date_id(date('Y-m-d H:i:s'), 'l, d F Y · H:i')) ?> WIB</time></p>
        </div>

        <form action="<?= e(url('/search')) ?>" method="get" class="ml-auto hidden w-full max-w-md md:block">
            <label class="relative block">
                <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-300"></i>
                <input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Cari pelanggan, lisensi, invoice..." class="w-full rounded-xl border border-white/15 bg-white/[0.08] py-2.5 pl-9 pr-4 text-sm text-white outline-none transition placeholder:text-slate-300/70 focus:border-emerald-300/60 focus:bg-white/[0.12] focus:ring-2 focus:ring-emerald-300/15">
            </label>
        </form>

        <div class="flex items-center gap-1">
            <a href="<?= e(url('/search')) ?>" class="rounded-xl p-2 text-slate-300 transition hover:bg-white/10 hover:text-white md:hidden" aria-label="Cari">
                <i data-lucide="search" class="h-5 w-5"></i>
            </a>

            <div class="relative" data-dropdown>
                <button type="button" class="relative rounded-xl p-2 text-slate-300 transition hover:bg-white/10 hover:text-white" data-dropdown-toggle aria-label="Notifikasi">
                    <i data-lucide="bell" class="h-5 w-5"></i>
                    <?php if (($unreadCount ?? 0) > 0): ?>
                        <span class="absolute right-1.5 top-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-rose-500 px-1 text-[9px] font-bold text-white"><?= (int) $unreadCount > 9 ? '9+' : (int) $unreadCount ?></span>
                    <?php endif; ?>
                </button>
                <div class="absolute right-0 mt-2 hidden w-80 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl" data-dropdown-menu>
                    <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                        <p class="text-sm font-semibold text-slate-900">Notifikasi</p>
                        <a href="<?= e(url('/notifications')) ?>" class="text-xs font-semibold text-emerald-700 hover:underline">Lihat semua</a>
                    </div>
                    <div class="max-h-80 overflow-y-auto">
                        <?php if (empty($notifications)): ?>
                            <div class="px-4 py-8 text-center text-xs text-slate-400">Belum ada notifikasi baru.</div>
                        <?php else: foreach ($notifications as $notification): ?>
                            <a href="<?= e(url('/notifications/' . $notification['id'] . '/open')) ?>" class="block border-b border-slate-50 px-4 py-3 hover:bg-slate-50">
                                <p class="text-xs font-semibold text-slate-800"><?= e($notification['title']) ?></p>
                                <p class="mt-0.5 line-clamp-2 text-[11px] text-slate-500"><?= e($notification['message'] ?? '') ?></p>
                                <p class="mt-1 text-[10px] text-slate-400"><?= e(ago($notification['created_at'])) ?></p>
                            </a>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            </div>

            <div class="relative" data-dropdown>
                <button type="button" class="flex items-center gap-2 rounded-xl p-1.5 pl-2 transition hover:bg-white/10" data-dropdown-toggle>
                    <div class="grid h-8 w-8 place-items-center overflow-hidden rounded-full bg-gradient-to-br from-emerald-300 to-teal-400 text-[11px] font-bold text-[#102a43] ring-2 ring-white/15"><?php if ($avatarUrl): ?><img src="<?= e($avatarUrl) ?>" alt="Foto profil" class="h-full w-full object-cover"><?php else: ?><?= e(initials($admin['name'] ?? 'A')) ?><?php endif; ?></div>
                    <i data-lucide="chevron-down" class="hidden h-4 w-4 text-slate-300 sm:block"></i>
                </button>
                <div class="absolute right-0 mt-2 hidden w-56 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl" data-dropdown-menu>
                    <div class="border-b border-slate-100 px-4 py-3">
                        <p class="truncate text-sm font-semibold text-slate-900"><?= e($admin['name'] ?? '') ?></p>
                        <p class="truncate text-[11px] text-slate-400"><?= e($admin['email'] ?? '') ?></p>
                    </div>
                    <a href="<?= e(url('/settings')) ?>" class="flex items-center gap-2 px-4 py-2.5 text-xs text-slate-600 hover:bg-slate-50">
                        <i data-lucide="settings" class="h-4 w-4"></i> Pengaturan
                    </a>
                    <?php if ($systemVersion !== null): ?>
                    <button type="button" data-system-update data-system-update-url="<?= e(url('/system/update')) ?>" class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-xs text-slate-600 hover:bg-slate-50">
                        <i data-lucide="refresh-cw" class="h-4 w-4"></i>
                        <span>Perbarui Sistem</span>
                        <span class="ml-auto rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-500" data-system-version><?= e($systemVersion) ?></span>
                    </button>
                    <?php endif; ?>
                    <?php if (Auth::can('admins.view')): ?>
                    <a href="<?= e(url('/admins')) ?>" class="flex items-center gap-2 px-4 py-2.5 text-xs text-slate-600 hover:bg-slate-50">
                        <i data-lucide="users" class="h-4 w-4"></i> Administrator
                    </a>
                    <?php endif; ?>
                    <form action="<?= e(url('/logout')) ?>" method="post">
                        <?= csrf_field() ?>
                        <button type="submit" class="flex w-full items-center gap-2 border-t border-slate-100 px-4 py-2.5 text-left text-xs text-rose-600 hover:bg-rose-50">
                            <i data-lucide="log-out" class="h-4 w-4"></i> Keluar
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</header>
