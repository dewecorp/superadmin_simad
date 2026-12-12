<?php
use App\Core\Auth;
use App\Services\LicenseService;
$canManage = Auth::can('licenses.manage');
$canValidate = Auth::can('licenses.validate');
$active = in_array($license['status'], ['active', 'renewal_due', 'grace'], true);
$perpetual = LicenseService::isPerpetual($license)
    || (int) ($license['package_is_internal'] ?? 0) === 1
    || ($license['package_sale_model'] ?? '') === 'perpetual';
$daysLeft = (int) floor((strtotime((string) $license['ends_at']) - strtotime(date('Y-m-d'))) / 86400);
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
    <div class="flex items-start gap-3">
        <a href="<?= e(url('/licenses')) ?>" class="mt-0.5 rounded-xl border border-slate-200 bg-white p-2 text-slate-500 hover:bg-slate-50"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
        <div class="flex items-start gap-3">
            <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl <?= $active ? 'bg-emerald-600' : 'bg-navy-900' ?> text-white"><i data-lucide="key-round" class="h-6 w-6"></i></div>
            <div>
                <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-semibold tracking-tight text-slate-900"><?= e($license['license_number']) ?></h1><?= badge($license['status']) ?></div>
                <p class="mt-1 text-xs text-slate-500"><?= e($license['customer_name']) ?> · <?= e($license['package_name']) ?> · <?= $license['type'] === 'cloud' ? 'Cloud' : 'Self-Hosted' ?> · <?= e(ucfirst(LicenseService::modelOf($license))) ?></p>
            </div>
        </div>
    </div>
    <div class="flex flex-wrap gap-2">
        <?php if ($canValidate): ?>
        <form action="<?= e(url('/licenses/' . $license['id'] . '/validate')) ?>" method="post" data-confirm="Jalankan validasi manual sekarang? Tindakan ini mencatat log validasi." data-confirm-title="Validasi Lisensi">
            <?= csrf_field() ?><button class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"><i data-lucide="shield-check" class="mr-1 inline h-3.5 w-3.5"></i>Validasi sekarang</button>
        </form>
        <?php endif; ?>
        <?php if ($canManage): ?>
        <?php if (!$perpetual): ?><button type="button" data-modal-open="modal-extend-license" class="rounded-xl bg-navy-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-navy-800">Perpanjang</button><?php endif; ?>
        <button type="button" data-modal-open="modal-edit-license" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Edit</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($activationToken): ?>
<div class="mb-4 rounded-2xl border border-amber-200 bg-amber-50 p-4">
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="text-xs font-semibold text-amber-900">Token aktivasi (hanya ditampilkan sekali)</p>
            <p class="mt-1 text-[11px] text-amber-800">Kirimkan melalui kanal aman. Token kedaluwarsa dalam 30 hari atau setelah digunakan.</p>
        </div>
    </div>
    <div class="mt-3 flex items-center gap-2">
        <code class="flex-1 break-all rounded-xl bg-white px-3 py-2.5 text-[11px] text-amber-900 ring-1 ring-amber-200"><?= e($activationToken) ?></code>
        <button type="button" data-copy="<?= e($activationToken) ?>" class="rounded-xl bg-amber-600 px-3 py-2 text-xs font-semibold text-white">Salin</button>
    </div>
</div>
<?php endif; ?>

<?php if (!$activationToken && $canManage && !in_array($license['status'], ['cancelled', 'suspended'], true)): ?>
<div class="mb-4 rounded-2xl border border-slate-200 bg-slate-50 p-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-xs font-semibold text-slate-900">Token aktivasi tidak tersedia</p>
            <p class="mt-1 text-[11px] text-slate-500">Token lama tidak dapat ditampilkan lagi. Terbitkan token baru jika token hilang, kedaluwarsa, atau aktivasi gagal dengan <em>Token aktivasi tidak valid</em>.</p>
            <?php if (!empty($license['activated_at'])): ?>
            <p class="mt-1 text-[11px] text-amber-700">Lisensi ini sudah pernah diaktivasi. Aktivasi ulang akan merotasi API secret, sehingga SIMAD wajib mengaktifkan ulang dengan token baru ini.</p>
            <?php endif; ?>
        </div>
        <form action="<?= e(url('/licenses/' . $license['id'] . '/regenerate-token')) ?>" method="post" data-confirm="Token aktivasi lama akan langsung tidak berlaku. Terbitkan token baru?" data-confirm-title="Terbitkan Token Aktivasi">
            <?= csrf_field() ?>
            <button class="rounded-xl bg-amber-600 px-3 py-2 text-xs font-semibold text-white hover:bg-amber-700">Terbitkan token aktivasi</button>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="mb-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-card">
    <p class="text-xs font-semibold text-slate-900">Data untuk aktivasi SIMAD</p>
    <p class="mt-1 text-[11px] text-slate-500">Pastikan nilai ini sama persis dengan yang ada di halaman Lisensi SIMAD.</p>
    <div class="mt-3 grid gap-3 sm:grid-cols-2">
        <div>
            <p class="mb-1 text-[10px] font-medium uppercase tracking-wide text-slate-400">Installation ID</p>
            <div class="flex items-center gap-2">
                <code class="flex-1 break-all rounded-xl bg-slate-50 px-3 py-2 text-[11px] text-slate-800 ring-1 ring-slate-200"><?= e($license['installation_public_id'] ?? '') ?></code>
                <button type="button" data-copy="<?= e($license['installation_public_id'] ?? '') ?>" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Salin</button>
            </div>
        </div>
        <div>
            <p class="mb-1 text-[10px] font-medium uppercase tracking-wide text-slate-400">Domain</p>
            <div class="flex items-center gap-2">
                <code class="flex-1 break-all rounded-xl bg-slate-50 px-3 py-2 text-[11px] text-slate-800 ring-1 ring-slate-200"><?= e($license['domain'] ?? '') ?></code>
                <button type="button" data-copy="<?= e($license['domain'] ?? '') ?>" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Salin</button>
            </div>
        </div>
    </div>
    <p class="mt-3 text-[11px] text-amber-700">Jika Installation ID di SIMAD berbeda, buat lisensi baru di Superadmin dan tempel Installation ID dari SIMAD pada field "Installation ID SIMAD".</p>
</div>

<?php if ($rotatedSecret): ?>
<div class="mb-4 rounded-2xl border border-rose-200 bg-rose-50 p-4">
    <p class="text-xs font-semibold text-rose-900">API secret baru (hanya ditampilkan sekali)</p>
    <p class="mt-1 text-[11px] text-rose-800">Secret lama langsung tidak berlaku. Instalasi harus segera memperbarui konfigurasi.</p>
    <div class="mt-3 flex items-center gap-2">
        <code class="flex-1 break-all rounded-xl bg-white px-3 py-2.5 text-[11px] text-rose-900 ring-1 ring-rose-200"><?= e($rotatedSecret) ?></code>
        <button type="button" data-copy="<?= e($rotatedSecret) ?>" class="rounded-xl bg-rose-600 px-3 py-2 text-xs font-semibold text-white">Salin</button>
    </div>
</div>
<?php endif; ?>

<?php if ($perpetual && $perpetualToken): ?>
<div class="mb-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-xs font-semibold text-emerald-900">Token lisensi perpetual (Ed25519)</p>
            <p class="mt-1 text-[11px] text-emerald-800">Dapat diverifikasi offline oleh SIMAD tanpa koneksi berkelanjutan. Tanda tangan tidak dirahasiakan.</p>
        </div>
        <?php if ($canManage): ?>
        <form action="<?= e(url('/licenses/' . $license['id'] . '/issue-token')) ?>" method="post">
            <?= csrf_field() ?><button class="rounded-xl bg-emerald-700 px-3 py-2 text-[11px] font-semibold text-white hover:bg-emerald-800">Terbitkan ulang</button>
        </form>
        <?php endif; ?>
    </div>
    <div class="mt-3 flex items-center gap-2">
        <code class="max-h-24 flex-1 overflow-auto break-all rounded-xl bg-white px-3 py-2.5 text-[10px] text-emerald-900 ring-1 ring-emerald-200"><?= e($perpetualToken) ?></code>
        <button type="button" data-copy="<?= e($perpetualToken) ?>" class="rounded-xl bg-emerald-600 px-3 py-2 text-xs font-semibold text-white">Salin</button>
    </div>
</div>
<?php elseif ($perpetual && $canManage): ?>
<div class="mb-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><p class="text-xs font-semibold text-emerald-900">Lisensi perpetual belum memiliki token</p><p class="mt-1 text-[11px] text-emerald-800">Terbitkan token agar SIMAD dapat memverifikasi lisensi secara offline.</p></div>
        <form action="<?= e(url('/licenses/' . $license['id'] . '/issue-token')) ?>" method="post"><?= csrf_field() ?><button class="rounded-xl bg-emerald-700 px-3 py-2 text-xs font-semibold text-white">Terbitkan token</button></form>
    </div>
</div>
<?php endif; ?>

<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Berakhir</p><p class="mt-1.5 text-lg font-semibold text-slate-900"><?= $perpetual ? 'Selamanya' : e(date_id($license['ends_at'])) ?></p><p class="text-[10px] <?= !$perpetual && $daysLeft <= 30 ? 'text-amber-600' : 'text-slate-400' ?>"><?= $perpetual ? 'Verifikasi offline' : ($daysLeft >= 0 ? $daysLeft . ' hari lagi' : 'lewat ' . abs($daysLeft) . ' hari') ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Validasi terakhir</p><p class="mt-1.5 text-sm font-semibold text-slate-900"><?= e($license['last_validated_at'] ? ago($license['last_validated_at']) : 'Belum ada') ?></p><p class="text-[10px] text-slate-400">Interval <?= (int) $license['validation_interval_hours'] ?> jam</p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Toleransi offline</p><p class="mt-1.5 text-lg font-semibold text-slate-900"><?= (int) $license['offline_grace_days'] ?> hari</p><p class="text-[10px] text-slate-400">Tanpa hapus data otomatis</p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Aktivasi</p><p class="mt-1.5 text-sm font-semibold text-slate-900"><?= e($license['activated_at'] ? date_id($license['activated_at']) : 'Belum') ?></p><p class="text-[10px] text-slate-400"><?= e($license['installation_name']) ?></p></div>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Instalasi & Domain</h2>
        <dl class="mt-4 space-y-3 text-xs">
            <div class="flex justify-between gap-3"><dt class="text-slate-400">ID instalasi</dt><dd class="truncate text-right font-mono text-[11px] text-slate-700"><?= e($license['installation_public_id']) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Domain</dt><dd class="text-right text-slate-700"><?= e($license['domain']) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Versi aplikasi</dt><dd class="text-right text-slate-700"><?= e($license['app_version'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">PHP</dt><dd class="text-right text-slate-700"><?= e($license['php_version'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Terakhir terlihat</dt><dd class="text-right text-slate-700"><?= e(ago($license['last_seen_at'])) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Fingerprint</dt><dd class="max-w-[60%] truncate text-right font-mono text-[10px] text-slate-600"><?= e($license['fingerprint'] ?: '—') ?></dd></div>
        </dl>
        <div class="mt-4 flex gap-2">
            <a href="<?= e(url('/monitoring/' . $license['installation_row_id'])) ?>" class="rounded-xl border border-slate-200 px-3 py-2 text-[11px] font-medium text-slate-700 hover:bg-slate-50">Monitoring</a>
            <?php if ($canManage): ?><button type="button" data-modal-open="modal-status-license" class="rounded-xl border border-slate-200 px-3 py-2 text-[11px] font-medium text-slate-700 hover:bg-slate-50">Ubah status</button><?php endif; ?>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Paket & Hak</h2>
        <dl class="mt-4 space-y-3 text-xs">
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Paket</dt><dd class="text-right text-slate-700"><?= e($license['package_name']) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Model lisensi</dt><dd class="text-right text-slate-700"><?= e(ucfirst(LicenseService::modelOf($license))) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Hak update</dt><dd class="text-right text-slate-700"><?= e(['none' => 'Tanpa update', 'included' => 'Termasuk', 'paid_upgrade' => 'Upgrade berbayar'][LicenseService::updateEntitlement($license)] ?? 'Termasuk') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Kode</dt><dd class="text-right font-mono text-[11px] text-slate-600"><?= e($license['package_code']) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Batas lembaga</dt><dd class="text-right text-slate-700"><?= $license['institution_limit'] ? (int) $license['institution_limit'] : 'Tanpa batas' ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Batas pengguna</dt><dd class="text-right text-slate-700"><?= $license['user_limit'] ? (int) $license['user_limit'] : 'Tanpa batas' ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Penyimpanan</dt><dd class="text-right text-slate-700"><?= $license['storage_limit_gb'] ? (int) $license['storage_limit_gb'] . ' GB' : 'Tanpa batas' ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Monitoring</dt><dd class="text-right text-slate-700"><?= $license['monitoring_consent'] ? 'Diizinkan' : 'Belum diizinkan' ?></dd></div>
        </dl>
        <?php if ($features): ?>
        <ul class="mt-4 space-y-1.5 border-t border-slate-100 pt-3 text-[11px] text-slate-600">
            <?php foreach ($features as $feature): ?><li class="flex gap-2"><i data-lucide="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-600"></i><?= e($feature['feature']) ?></li><?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <div class="mt-4 border-t border-slate-100 pt-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-xs font-semibold text-slate-800">Paket Add-on</h3>
                    <p class="mt-0.5 text-[10px] text-slate-400">Fitur tambahan/custom yang hanya berlaku untuk lisensi pelanggan ini.</p>
                </div>
                <span class="rounded-full bg-violet-50 px-2 py-1 text-[10px] font-medium text-violet-700"><?= count($addons) ?> aktif</span>
            </div>
            <?php if ($addons): ?>
            <div class="mt-2.5 space-y-1.5">
                <?php foreach ($addons as $addon): ?>
                <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-100 px-2.5 py-2">
                    <div class="min-w-0">
                        <p class="truncate text-[11px] font-medium text-slate-700"><?= e($addon['name']) ?></p>
                        <p class="text-[9px] text-slate-400"><code><?= e($addon['code']) ?></code> · <?= (int) $addon['feature_count'] ?> fitur · sejak <?= e(date_id($addon['activated_at'] ?? $addon['created_at'])) ?></p>
                    </div>
                    <?php if ($canManage): ?>
                    <form action="<?= e(url('/licenses/' . $license['id'] . '/addons/' . $addon['id'] . '/remove')) ?>" method="post" data-confirm="Lepas add-on ini dari lisensi? Fitur tambahan akan berhenti berlaku untuk lisensi ini." data-confirm-title="Lepas Add-on"><?= csrf_field() ?><button class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Lepas add-on"><i data-lucide="x" class="h-3.5 w-3.5"></i></button></form>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($addonFeatures): ?>
            <div class="mt-2.5 rounded-xl bg-violet-50/60 p-2.5">
                <p class="text-[9px] font-semibold uppercase tracking-wide text-violet-700">Fitur add-on aktif</p>
                <ul class="mt-1.5 space-y-1 text-[10px] text-slate-600">
                    <?php foreach ($addonFeatures as $feature): ?><li class="flex gap-1.5"><i data-lucide="plus" class="mt-0.5 h-3 w-3 shrink-0 text-violet-600"></i><span><?= e($feature['feature']) ?> <span class="text-slate-400">· <?= e($feature['package_name']) ?></span></span></li><?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <?php if ($canManage && $addonPackages): ?>
            <form action="<?= e(url('/licenses/' . $license['id'] . '/addons')) ?>" method="post" class="mt-3 space-y-2">
                <?= csrf_field() ?>
                <div>
                    <label for="license-addon-package" class="mb-1 block text-[10px] font-medium text-slate-600">Pasang paket add-on</label>
                    <select id="license-addon-package" name="package_id" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-[11px]">
                        <option value="">Pilih paket add-on</option>
                        <?php foreach ($addonPackages as $addonPackage): ?><option value="<?= (int) $addonPackage['id'] ?>"><?= e($addonPackage['name']) ?> · <?= (int) $addonPackage['feature_count'] ?> fitur</option><?php endforeach; ?>
                    </select>
                </div>
                <input name="notes" maxlength="255" placeholder="Catatan (opsional)" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-[11px]">
                <button class="w-full rounded-xl bg-violet-700 px-3 py-2 text-[11px] font-semibold text-white hover:bg-violet-800">Pasang add-on</button>
            </form>
            <?php elseif ($canManage): ?>
            <p class="mt-3 rounded-xl border border-dashed border-slate-200 bg-slate-50 p-2.5 text-[10px] text-slate-500">Belum ada paket add-on aktif dengan distribusi yang sama. Buat paket add-on di <a href="<?= e(url('/packages')) ?>" class="font-semibold text-navy-700 hover:underline">Paket</a>.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Pelanggan</h2>
        <dl class="mt-4 space-y-3 text-xs">
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Nama</dt><dd class="text-right font-medium text-slate-700"><?= e($license['customer_name']) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Nomor</dt><dd class="text-right text-slate-700"><?= e($license['customer_number']) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Jenis</dt><dd class="text-right text-slate-700"><?= $license['customer_type'] === 'foundation' ? 'Yayasan' : 'Madrasah' ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">WhatsApp</dt><dd class="text-right text-slate-700"><?= e($license['customer_phone'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Email</dt><dd class="truncate text-right text-slate-700"><?= e($license['customer_email'] ?: '—') ?></dd></div>
        </dl>
        <div class="mt-4 flex flex-wrap gap-2">
            <a href="<?= e(url('/customers/' . $license['customer_id'])) ?>" class="rounded-xl border border-slate-200 px-3 py-2 text-[11px] font-medium text-slate-700 hover:bg-slate-50">Akun pelanggan</a>
            <?php if ($canManage): ?><button type="button" data-modal-open="modal-transfer-license" class="rounded-xl border border-slate-200 px-3 py-2 text-[11px] font-medium text-slate-700 hover:bg-slate-50">Transfer</button><?php endif; ?>
        </div>
        <?php if ($license['notes']): ?><div class="mt-4 rounded-xl bg-slate-50 p-3 text-[11px] text-slate-600"><?= nl2br(e($license['notes'])) ?></div><?php endif; ?>
    </section>
</div>

<section class="mt-5 grid gap-5 lg:grid-cols-2">
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Hak Update & Upgrade</h2>
        <p class="mt-1 text-[11px] text-slate-400">Hak update terpisah dari model lisensi. Perubahan dicatat pada riwayat.</p>
        <?php if ($canManage): ?>
        <form action="<?= e(url('/licenses/' . $license['id'] . '/update-entitlement')) ?>" method="post" class="mt-4 flex flex-wrap items-end gap-3">
            <?= csrf_field() ?>
            <div class="min-w-[180px] flex-1">
                <label for="lic-entitlement" class="mb-1.5 block text-xs font-medium text-slate-700">Hak update</label>
                <select id="lic-entitlement" name="update_entitlement" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                    <?php foreach (['included' => 'Termasuk update', 'none' => 'Tanpa update', 'paid_upgrade' => 'Upgrade berbayar'] as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= selected(LicenseService::updateEntitlement($license), $value) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800">Simpan hak</button>
        </form>
        <?php endif; ?>
        <?php if ($canManage && LicenseService::modelOf($license) === 'perpetual'): ?>
        <form action="<?= e(url('/licenses/' . $license['id'] . '/perpetual-upgrade')) ?>" method="post" class="mt-4 space-y-3 border-t border-slate-100 pt-4">
            <?= csrf_field() ?>
            <p class="text-xs font-semibold text-slate-700">Ajukan upgrade perpetual</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="lic-upgrade-version" class="mb-1.5 block text-xs font-medium text-slate-700">Versi tujuan</label>
                    <select id="lic-upgrade-version" name="to_version" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                        <option value="">Pilih rilis terpublikasi</option>
                        <?php foreach ($publishedReleases as $release): ?><option value="<?= e($release['version']) ?>">v<?= e($release['version']) ?> — <?= e($release['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="lic-upgrade-amount" class="mb-1.5 block text-xs font-medium text-slate-700">Harga (opsional)</label>
                    <input id="lic-upgrade-amount" name="amount" type="text" inputmode="numeric" data-money placeholder="Mengikuti paket" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">
                </div>
            </div>
            <input type="hidden" name="notes" value="Upgrade perpetual dari halaman lisensi.">
            <button class="rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-semibold text-white hover:bg-emerald-800">Buat invoice upgrade</button>
            <p class="text-[10px] text-slate-400">Hak update baru aktif setelah pembayaran diverifikasi finance.</p>
        </form>
        <?php endif; ?>
        <?php if ($upgradePurchases): ?>
        <div class="mt-4 overflow-x-auto border-t border-slate-100 pt-3">
            <table class="w-full text-left text-[11px]">
                <thead class="text-[10px] uppercase text-slate-400"><tr><th class="py-1.5">Upgrade</th><th class="py-1.5">Versi</th><th class="py-1.5">Status</th><th class="py-1.5 text-right">Invoice</th></tr></thead>
                <tbody class="divide-y divide-slate-50">
                <?php foreach ($upgradePurchases as $purchase): ?>
                    <tr><td class="py-1.5 font-mono text-[10px] text-slate-500"><?= e($purchase['purchase_number']) ?></td><td class="py-1.5">v<?= e($purchase['to_version']) ?></td><td class="py-1.5"><?= badge($purchase['status']) ?></td><td class="py-1.5 text-right"><?= $purchase['invoice_id'] ? '<a class="text-navy-700 hover:underline" href="' . e(url('/finance/invoices/' . $purchase['invoice_id'])) . '">Lihat</a>' : '—' ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Riwayat Hak Update</h2>
        <?php if (empty($entitlementHistories)): ?>
            <p class="mt-4 text-xs text-slate-400">Belum ada perubahan hak update.</p>
        <?php else: ?>
        <div class="mt-3 space-y-2">
            <?php foreach ($entitlementHistories as $history): ?>
            <div class="rounded-xl border border-slate-100 p-2.5 text-[11px]">
                <div class="flex items-center justify-between gap-2"><span class="font-medium text-slate-700"><?= e($history['old_entitlement'] ?? '—') ?> → <?= e($history['new_entitlement']) ?></span><span class="text-[10px] text-slate-400"><?= e(datetime_id($history['created_at'])) ?></span></div>
                <p class="mt-0.5 text-[10px] text-slate-500"><?= e($history['source']) ?><?= $history['admin_name'] ? ' · ' . e($history['admin_name']) : '' ?><?= $history['notes'] ? ' · ' . e($history['notes']) : '' ?></p>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card" data-tabs>
    <div class="flex gap-1 overflow-x-auto border-b border-slate-100 px-3 pt-3">
        <?php foreach (['validations' => 'Riwayat Validasi (' . count($validations) . ')', 'subscriptions' => 'Langganan (' . count($subscriptions) . ')', 'invoices' => 'Invoice (' . count($invoices) . ')'] as $key => $label): ?>
            <button type="button" data-tab="<?= e($key) ?>" class="whitespace-nowrap rounded-t-lg px-3.5 py-2.5 text-[11px] font-medium <?= $key === 'validations' ? 'border-b-2 border-navy-900 text-navy-900' : 'text-slate-500 hover:text-slate-800' ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
    </div>
    <div data-panel="validations" class="p-4">
        <?php if (empty($validations)): ?><p class="py-4 text-center text-xs text-slate-400">Belum ada riwayat validasi.</p><?php else: ?>
        <div class="overflow-x-auto"><table class="w-full min-w-[700px] text-left text-xs"><thead class="text-[10px] uppercase text-slate-400"><tr><th class="pb-2">Waktu</th><th class="pb-2">Status</th><th class="pb-2">Kode</th><th class="pb-2">Domain</th><th class="pb-2">Versi</th><th class="pb-2">IP</th><th class="pb-2">Pesan</th></tr></thead><tbody class="divide-y divide-slate-50">
            <?php foreach ($validations as $row): ?><tr><td class="py-2.5 text-slate-500"><?= e(datetime_id($row['created_at'])) ?></td><td class="py-2.5"><?= badge($row['status']) ?></td><td class="py-2.5"><code class="text-[10px] text-slate-600"><?= e($row['response_code']) ?></code></td><td class="py-2.5 text-slate-500"><?= e($row['domain'] ?: '—') ?></td><td class="py-2.5 text-slate-500"><?= e($row['app_version'] ?: '—') ?></td><td class="py-2.5 text-slate-500"><?= e($row['ip_address'] ?: '—') ?></td><td class="py-2.5 text-slate-600"><?= e($row['message'] ?: '—') ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div>
    <div data-panel="subscriptions" class="hidden p-4">
        <?php if (empty($subscriptions)): ?><p class="py-4 text-center text-xs text-slate-400">Belum ada langganan terkait lisensi ini.</p><?php else: ?>
        <div class="divide-y divide-slate-50"><?php foreach ($subscriptions as $subscription): ?><div class="flex items-center justify-between gap-3 py-3"><div><p class="text-xs font-medium text-slate-700"><?= e($subscription['subscription_number']) ?></p><p class="text-[10px] text-slate-400"><?= e($subscription['package_name']) ?> · <?= e(date_id($subscription['starts_at'])) ?> – <?= e(date_id($subscription['ends_at'])) ?></p></div><div class="text-right"><?= badge($subscription['status']) ?></div></div><?php endforeach; ?></div>
        <?php endif; ?>
    </div>
    <div data-panel="invoices" class="hidden p-4">
        <?php if (empty($invoices)): ?><p class="py-4 text-center text-xs text-slate-400">Belum ada invoice.</p><?php else: ?>
        <div class="divide-y divide-slate-50"><?php foreach ($invoices as $invoice): ?><a href="<?= e(url('/finance/invoices/' . $invoice['id'])) ?>" class="flex items-center justify-between gap-3 py-3 hover:bg-slate-50"><div><p class="text-xs font-medium text-navy-700"><?= e($invoice['invoice_number']) ?></p><p class="text-[10px] text-slate-400"><?= e(date_id($invoice['issue_date'])) ?> · jatuh tempo <?= e(date_id($invoice['due_date'])) ?></p></div><div class="text-right"><p class="text-xs font-medium text-slate-700"><?= money($invoice['total_amount']) ?></p><?= badge($invoice['status']) ?></div></a><?php endforeach; ?></div>
        <?php endif; ?>
    </div>
</section>

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-edit-license',
    'title' => 'Edit Lisensi',
    'description' => $license['license_number'],
    'size' => 'max-w-2xl',
    'content' => App\Core\View::capture('licenses/_form', ['license' => $license, 'isEdit' => true, 'action' => url('/licenses/' . $license['id'] . '/update'), 'formId' => 'license-form-edit']),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="license-form-edit" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan perubahan</button>',
]) ?>

<?php if (!$perpetual): ?>
<?= component('modal', [
    'id' => 'modal-extend-license',
    'title' => 'Perpanjang Lisensi',
    'description' => 'Perubahan berlaku langsung dan dicatat pada audit log.',
    'content' => '<form id="form-extend-license" action="' . e(url('/licenses/' . $license['id'] . '/extend')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div><label for="extend-ends" class="mb-1.5 block text-xs font-medium text-slate-700">Berlaku hingga</label><input id="extend-ends" name="ends_at" type="date" required value="' . e(date('Y-m-d', strtotime((string) $license['ends_at'] . ' +1 year'))) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="extend-reason" class="mb-1.5 block text-xs font-medium text-slate-700">Alasan</label><textarea id="extend-reason" name="reason" rows="2" maxlength="255" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Perpanjangan manual, kompensasi, dsb."></textarea></div>'
        . '<p class="rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">Pastikan perpanjangan manual hanya dilakukan setelah pembayaran terverifikasi atau sesuai kebijakan tertulis.</p></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-extend-license" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Perpanjang</button>',
]) ?>
<?php endif; ?>

<?= component('modal', [
    'id' => 'modal-status-license',
    'title' => 'Ubah Status Lisensi',
    'description' => $license['license_number'],
    'content' => '<form id="form-status-license" action="' . e(url('/licenses/' . $license['id'] . '/status')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div><label for="license-status" class="mb-1.5 block text-xs font-medium text-slate-700">Status</label><select id="license-status" name="status" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">'
        . status_options(['pending' => 'Belum Aktif', 'active' => 'Aktif', 'suspended' => 'Ditangguhkan', 'cancelled' => 'Dibatalkan'], $license['status'])
        . '</select></div>'
        . '<p class="rounded-xl bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-500">Penangguhan menghentikan validasi tanpa menghapus data. Pembatalan bersifat administratif dan tidak menghapus data pelanggan.</p></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-status-license" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan status</button>',
]) ?>

<?= component('modal', [
    'id' => 'modal-transfer-license',
    'title' => 'Transfer Lisensi',
    'description' => 'Pindahkan lisensi dan instalasinya ke pelanggan lain. Tindakan dicatat pada audit log.',
    'content' => '<form id="form-transfer-license" action="' . e(url('/licenses/' . $license['id'] . '/transfer')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div><label for="transfer-customer" class="mb-1.5 block text-xs font-medium text-slate-700">Pelanggan tujuan</label><select id="transfer-customer" name="customer_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="">Pilih pelanggan</option>'
        . implode('', array_map(static fn ($customer) => '<option value="' . (int) $customer['id'] . '">' . e($customer['name']) . ' — ' . e($customer['customer_number']) . '</option>', $customers))
        . '</select></div><p class="rounded-xl bg-rose-50 p-3 text-[11px] leading-relaxed text-rose-800">Transfer memindahkan kepemilikan lisensi. Pastikan tidak ada pelanggan lain yang masih bergantung pada lisensi ini.</p></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-transfer-license" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white">Transfer</button>',
]) ?>
<?php endif; ?>
