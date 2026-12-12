<div class="flex min-h-full items-center justify-center px-5 py-12">
    <div class="w-full max-w-lg">
        <div class="mb-8 flex items-center gap-3">
            <div class="h-11 w-11 overflow-hidden rounded-2xl bg-white p-1 ring-1 ring-slate-200"><img src="<?= e(App\Core\BrandingLogo::displayUrl()) ?>" alt="Logo SIMAD" class="h-full w-full object-contain"></div>
            <div>
                <p class="text-sm font-semibold text-slate-900">SIMAD Business Management</p>
                <p class="text-xs text-slate-500">Pemulihan akun pemilik</p>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card sm:p-8">
            <h1 class="text-xl font-semibold text-slate-900">Reset password super admin</h1>
            <p class="mt-1 text-sm text-slate-500"><?= !empty($dbCredentialsRequired) ? 'Masukkan kredensial database dari cPanel dan password baru. Tidak perlu terminal atau edit file.' : 'Masukkan password baru. Instalasi lokal tanpa password database tidak memerlukan kredensial database.' ?></p>

            <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-800">
                <?php if (!empty($dbCredentialsRequired)): ?>
                    <p class="font-semibold">Kredensial database, bukan password login.</p>
                    <p class="mt-1">Gunakan username dan password database yang sama dengan yang diisi saat instalasi (cPanel → MySQL® Databases).</p>
                <?php else: ?>
                    <p class="font-semibold">Kredensial database opsional.</p>
                    <p class="mt-1">Database lokal ini tidak memakai password, jadi kolom database boleh dikosongkan. Isi hanya jika ingin memverifikasi koneksi.</p>
                <?php endif; ?>
            </div>

            <form action="<?= e(url('/recover')) ?>" method="post" class="mt-6 space-y-4">
                <?= csrf_field() ?>
                <div>
                    <label class="mb-1.5 block text-xs font-medium text-slate-700" for="identifier">Username atau email pemilik</label>
                    <input id="identifier" name="identifier" value="<?= e(old('identifier')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="username">
                    <p class="mt-1 text-[11px] text-slate-400">Kosongkan jika hanya ada satu akun super admin.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-slate-700" for="db_username">Username database<?= empty($dbCredentialsRequired) ? ' (opsional)' : '' ?></label>
                        <input id="db_username" name="db_username" <?= !empty($dbCredentialsRequired) ? 'required' : '' ?> value="<?= e(old('db_username')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="off">
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-slate-700" for="db_password">Password database<?= empty($dbCredentialsRequired) ? ' (opsional)' : '' ?></label>
                        <input id="db_password" name="db_password" type="password" <?= !empty($dbCredentialsRequired) ? 'required' : '' ?> class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="new-password">
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-slate-700" for="password">Password baru</label>
                        <input id="password" name="password" type="password" required minlength="8" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="new-password">
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-medium text-slate-700" for="password_confirmation">Ulangi password baru</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="new-password">
                    </div>
                </div>
                <button type="submit" class="w-full rounded-xl bg-navy-900 px-4 py-3 text-sm font-semibold text-white hover:bg-navy-800">Simpan password baru</button>
            </form>

            <p class="mt-5 text-center text-xs text-slate-500"><a href="<?= e(url('/login')) ?>" class="font-medium text-navy-700 hover:underline">Kembali ke halaman masuk</a></p>
        </div>
    </div>
</div>
