<div class="flex min-h-full items-start justify-center px-5 py-10 sm:py-14">
    <div class="w-full max-w-3xl">
        <div class="mb-8 flex items-center gap-3">
            <div class="h-11 w-11 overflow-hidden rounded-2xl bg-white p-1 ring-1 ring-slate-200"><img src="<?= e(asset('images/logo-512.png')) ?>" alt="Logo SIMAD" class="h-full w-full object-contain"></div>
            <div>
                <p class="text-sm font-semibold text-slate-900">SIMAD Business Management</p>
                <p class="text-xs text-slate-500">Instalasi otomatis · tanpa terminal</p>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white shadow-card">
            <div class="border-b border-slate-100 px-6 py-5 sm:px-8">
                <h1 class="text-xl font-semibold text-slate-900">Pasang aplikasi</h1>
                <p class="mt-1 text-sm text-slate-500">Isi data database dan akun pemilik. Tabel, data awal, dan kunci lisensi dibuat otomatis.</p>
            </div>

            <div class="px-6 py-5 sm:px-8">
                <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    <span class="rounded-full bg-navy-50 px-3 py-1 font-medium text-navy-700">1. Upload file</span>
                    <span class="text-slate-300">/</span>
                    <span class="rounded-full bg-navy-50 px-3 py-1 font-medium text-navy-700">2. Isi formulir</span>
                    <span class="text-slate-300">/</span>
                    <span class="rounded-full bg-navy-50 px-3 py-1 font-medium text-navy-700">3. Masuk</span>
                </div>

                <details class="mt-5 rounded-xl border border-slate-200 bg-slate-50" <?= $requiredOk ? '' : 'open' ?>>
                    <summary class="cursor-pointer px-4 py-3 text-sm font-medium text-slate-700">
                        Pemeriksaan server
                        <span class="<?= $requiredOk ? 'text-emerald-600' : 'text-rose-600' ?>">
                            · <?= $requiredOk ? 'semua syarat wajib terpenuhi' : 'ada syarat wajib belum terpenuhi' ?>
                        </span>
                    </summary>
                    <ul class="space-y-1.5 border-t border-slate-200 px-4 py-3 text-xs">
                        <?php foreach ($checks as $check): ?>
                            <?php if ($check['required'] || !$check['ok']): ?>
                                <li class="flex items-start gap-2">
                                    <span class="mt-0.5 <?= $check['ok'] ? 'text-emerald-600' : ($check['required'] ? 'text-rose-600' : 'text-amber-600') ?>">
                                        <?= $check['ok'] ? '&#10003;' : '&#10007;' ?>
                                    </span>
                                    <span class="flex-1">
                                        <span class="font-medium text-slate-700"><?= e($check['label']) ?></span>
                                        <span class="text-slate-500"><?= $check['ok'] ? '' : ' — ' . e($check['detail']) ?></span>
                                        <?php if (!$check['required'] && !$check['ok']): ?>
                                            <span class="text-amber-600"> (opsional, fitur terkait nonaktif)</span>
                                        <?php endif; ?>
                                    </span>
                                </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ul>
                </details>
            </div>

            <form action="<?= e(url('/install')) ?>" method="post" class="border-t border-slate-100 px-6 py-6 sm:px-8" id="install-form">
                <?= csrf_field() ?>

                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Database MySQL</h2>
                    <p class="mt-1 text-xs text-slate-500">Buat database dan user terlebih dahulu di cPanel → MySQL® Databases. Masukkan nama lengkapnya, misalnya <code class="rounded bg-slate-100 px-1">ux28him1_simad</code>.</p>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="db_host">Host</label>
                            <input id="db_host" name="db_host" required value="<?= e(old('db_host', 'localhost')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="off">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="db_port">Port</label>
                            <input id="db_port" name="db_port" type="number" min="1" max="65535" required value="<?= e(old('db_port', '3306')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" inputmode="numeric">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="db_database">Nama database</label>
                            <input id="db_database" name="db_database" required value="<?= e(old('db_database')) ?>" placeholder="ux28him1_simad" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="off">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="db_username">Username database</label>
                            <input id="db_username" name="db_username" required value="<?= e(old('db_username')) ?>" placeholder="ux28him1_simad" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="off">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="db_password">Password database</label>
                            <input id="db_password" name="db_password" type="password" value="<?= e(old('db_password')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="new-password">
                        </div>
                    </div>
                </div>

                <div class="mt-8 border-t border-slate-100 pt-6">
                    <h2 class="text-sm font-semibold text-slate-900">Akun pemilik (Super Admin)</h2>
                    <p class="mt-1 text-xs text-slate-500">Akun ini memiliki akses penuh. Gunakan password kuat dan simpan di tempat aman.</p>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="owner_name">Nama lengkap</label>
                            <input id="owner_name" name="owner_name" required value="<?= e(old('owner_name')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="name">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="owner_email">Email</label>
                            <input id="owner_email" name="owner_email" type="email" required value="<?= e(old('owner_email')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="email">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="owner_username">Username</label>
                            <input id="owner_username" name="owner_username" required minlength="3" maxlength="100" value="<?= e(old('owner_username')) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="username">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="owner_password">Password</label>
                            <input id="owner_password" name="owner_password" type="password" required minlength="8" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="new-password">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="owner_password_confirmation">Ulangi password</label>
                            <input id="owner_password_confirmation" name="owner_password_confirmation" type="password" required minlength="8" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="new-password">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-medium text-slate-700" for="app_url">Alamat aplikasi</label>
                            <input id="app_url" name="app_url" value="<?= e(old('app_url', $appUrl)) ?>" class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm outline-none focus:border-navy-600 focus:ring-2 focus:ring-navy-600/10" autocomplete="off">
                            <p class="mt-1 text-[11px] text-slate-400">Terisi otomatis. Ubah bila memakai domain lain.</p>
                        </div>
                    </div>
                </div>

                <div class="mt-8 flex flex-col gap-3 border-t border-slate-100 pt-6 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-xs text-slate-500">Tidak perlu mengedit file konfigurasi manual.</p>
                    <button type="submit" id="install-submit" <?= $requiredOk ? '' : 'disabled' ?> class="inline-flex items-center justify-center gap-2 rounded-xl bg-navy-900 px-6 py-3 text-sm font-semibold text-white transition hover:bg-navy-800 disabled:cursor-not-allowed disabled:bg-slate-300">
                        <span id="install-submit-label">Pasang sekarang</span>
                    </button>
                </div>
            </form>
        </div>

        <p class="mt-6 text-center text-[11px] text-slate-400">Halaman ini hanya tersedia sebelum aplikasi terpasang.</p>
    </div>
</div>

<script>
    (function () {
        var form = document.getElementById('install-form');
        var button = document.getElementById('install-submit');
        var label = document.getElementById('install-submit-label');
        if (!form || !button) { return; }
        form.addEventListener('submit', function () {
            if (button.disabled) { return; }
            button.disabled = true;
            label.textContent = 'Memasang…';
            button.classList.add('opacity-80');
        });
    })();
</script>
