<div class="grid min-h-full lg:grid-cols-2">
    <div class="relative hidden overflow-hidden bg-navy-950 p-12 lg:flex lg:flex-col lg:justify-between">
        <div class="absolute -right-24 -top-24 h-96 w-96 rounded-full bg-accent-500/10 blur-3xl"></div>
        <div class="absolute -bottom-32 -left-20 h-96 w-96 rounded-full bg-navy-600/30 blur-3xl"></div>
        <div class="relative">
            <div class="flex items-center gap-3">
                <div class="h-11 w-11 overflow-hidden rounded-2xl bg-white p-1 ring-1 ring-white/20"><img src="<?= e(App\Core\BrandingLogo::displayUrl()) ?>" alt="Logo SIMAD" class="h-full w-full object-contain"></div>
                <div>
                    <p class="text-sm font-semibold text-white">SIMAD Business Management</p>
                    <p class="text-xs text-slate-400">Super Admin Console</p>
                </div>
            </div>
        </div>
        <div class="relative max-w-md">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-accent-400">Pusat Kendali Bisnis</p>
            <h2 class="mt-4 text-3xl font-semibold leading-tight text-white">Kelola pelanggan, lisensi, langganan, dan dukungan dalam satu tempat.</h2>
            <p class="mt-4 text-sm leading-relaxed text-slate-400">Dirancang untuk operasional SIMAD Cloud dan Self-Hosted — dari penerbitan lisensi hingga distribusi pembaruan.</p>
            <div class="mt-8 grid grid-cols-2 gap-3 text-xs text-slate-300">
                <div class="rounded-xl border border-white/10 bg-white/5 p-4"><i data-lucide="shield-check" class="mb-2 h-5 w-5 text-accent-400"></i><p>Akses berbasis permission dan audit log.</p></div>
                <div class="rounded-xl border border-white/10 bg-white/5 p-4"><i data-lucide="key-round" class="mb-2 h-5 w-5 text-accent-400"></i><p>Lisensi bertanda tangan dengan masa tenggang.</p></div>
            </div>
        </div>
        <p class="relative text-[11px] text-slate-500">Internal use only · SIMAD Business Management</p>
    </div>

    <div class="flex items-center justify-center px-5 py-12 sm:px-10">
        <div class="w-full max-w-sm">
            <div class="mb-8 flex items-center gap-3 lg:hidden">
                <div class="h-10 w-10 overflow-hidden rounded-xl bg-white p-0.5 ring-1 ring-slate-200"><img src="<?= e(App\Core\BrandingLogo::displayUrl()) ?>" alt="Logo SIMAD" class="h-full w-full object-contain"></div>
                <div>
                    <p class="text-sm font-semibold text-slate-900">SIMAD Business</p>
                    <p class="text-xs text-slate-500">Super Admin</p>
                </div>
            </div>
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Masuk ke dashboard</h1>
            <p class="mt-1 text-sm text-slate-500">Gunakan akun administrator SIMAD Business.</p>

            <form action="<?= e(url('/login')) ?>" method="post" class="mt-8 space-y-5">
                <?= csrf_field() ?>
                <div>
                    <label for="identifier" class="mb-1.5 block text-xs font-medium text-slate-700">Username atau email</label>
                    <input id="identifier" name="identifier" type="text" required autofocus value="<?= e(old('identifier')) ?>" autocomplete="username" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none transition focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" placeholder="admin">
                </div>
                <div>
                    <label for="password" class="mb-1.5 block text-xs font-medium text-slate-700">Password</label>
                    <div class="relative">
                        <input id="password" name="password" type="password" required autocomplete="current-password" class="w-full rounded-xl border border-slate-200 px-4 py-3 pr-11 text-sm outline-none transition focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" placeholder="••••••••">
                        <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600" data-password-toggle="password" aria-label="Tampilkan password">
                            <i data-lucide="eye" class="h-4 w-4"></i>
                        </button>
                    </div>
                </div>
                <button type="submit" class="w-full rounded-xl bg-navy-900 px-4 py-3 text-sm font-semibold text-white transition hover:bg-navy-800 focus:outline-none focus:ring-2 focus:ring-navy-600/30">
                    Masuk
                </button>
            </form>
            <p class="mt-4 text-center text-xs text-slate-500"><a href="<?= e(url('/recover')) ?>" class="font-medium text-navy-700 hover:underline">Lupa password pemilik?</a></p>

            <?php if (!empty($showSetupLink)): ?>
                <p class="mt-6 text-center text-xs text-slate-500">Belum ada administrator. <a href="<?= e(url('/setup')) ?>" class="font-medium text-navy-700 hover:underline">Jalankan setup awal</a>.</p>
            <?php endif; ?>
            <p class="mt-8 text-center text-[11px] leading-relaxed text-slate-400">Dengan masuk, aktivitas Anda dicatat pada audit log sistem.</p>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.dataset.passwordToggle);
            if (!input) return;
            input.type = input.type === 'password' ? 'text' : 'password';
            var icon = button.querySelector('[data-lucide]');
            if (icon) icon.setAttribute('data-lucide', input.type === 'password' ? 'eye' : 'eye-off');
            if (window.lucide) window.lucide.createIcons();
        });
    });
});
</script>
