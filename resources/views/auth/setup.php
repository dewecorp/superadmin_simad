<div class="flex min-h-full items-center justify-center px-5 py-12">
    <div class="w-full max-w-lg">
        <div class="mb-8 flex items-center gap-3">
            <div class="h-11 w-11 overflow-hidden rounded-2xl bg-white p-1 ring-1 ring-slate-200"><img src="<?= e(App\Core\BrandingLogo::displayUrl()) ?>" alt="Logo SIMAD" class="h-full w-full object-contain"></div>
            <div>
                <p class="text-sm font-semibold text-slate-900">SIMAD Business Management</p>
                <p class="text-xs text-slate-500">Setup administrator pertama</p>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card sm:p-8">
            <h1 class="text-xl font-semibold text-slate-900">Buat akun pemilik</h1>
            <p class="mt-1 text-sm text-slate-500">Akun ini memiliki akses penuh (Super Admin). Gunakan password kuat dan simpan di tempat aman.</p>

            <?php if (empty($ready)): ?>
                <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                    <p class="font-semibold">Role sistem belum tersedia.</p>
                    <p class="mt-1 text-xs">Jalankan <code class="rounded bg-amber-100 px-1">php scripts/seed.php</code> melalui terminal, lalu muat ulang halaman ini.</p>
                </div>
            <?php else: ?>
                <form action="<?= e(url('/setup')) ?>" method="post" class="mt-6 space-y-4">
                    <?= csrf_field() ?>
                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-slate-700" for="name">Nama lengkap</label>
                        <input id="name" name="name" required value="<?= e(old('name')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="name">
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="email">Email</label>
                            <input id="email" name="email" type="email" required value="<?= e(old('email')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="email">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="username">Username</label>
                            <input id="username" name="username" required value="<?= e(old('username')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="username">
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="password">Password</label>
                            <input id="password" name="password" type="password" required minlength="8" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="new-password">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="password_confirmation">Ulangi password</label>
                            <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="new-password">
                        </div>
                    </div>
                    <button type="submit" class="w-full rounded-xl bg-navy-900 px-4 py-3 text-sm font-semibold text-white hover:bg-navy-800">Buat akun & masuk</button>
                </form>
            <?php endif; ?>
        </div>
        <p class="mt-6 text-center text-[11px] text-slate-400">Halaman ini hanya tersedia selama belum ada administrator.</p>
    </div>
</div>
