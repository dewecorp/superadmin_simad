<?php
use App\Core\Auth;
$canManage = Auth::can('releases.manage');
$deploymentStatuses = ['pending', 'downloading', 'installed', 'failed', 'rolled_back'];
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
    <div class="flex items-start gap-3">
        <a href="<?= e(url('/updates')) ?>" class="mt-0.5 rounded-xl border border-slate-200 bg-white p-2 text-slate-500 hover:bg-slate-50"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
        <div class="flex items-start gap-3">
            <div class="grid h-12 w-12 place-items-center rounded-2xl bg-navy-900 text-white"><i data-lucide="rocket" class="h-6 w-6"></i></div>
            <div>
                <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-semibold tracking-tight text-slate-900">v<?= e($release['version']) ?></h1><?= badge($release['status']) ?><?php if ($release['is_mandatory']): ?><span class="rounded-full bg-rose-50 px-2.5 py-1 text-[10px] font-semibold text-rose-600">Wajib</span><?php endif; ?></div>
                <p class="mt-1 text-xs text-slate-500"><?= e($release['name']) ?> · <?= e(ucfirst($release['channel'])) ?> · <?= e($release['release_date'] ? date_id($release['release_date']) : 'belum dirilis') ?></p>
            </div>
        </div>
    </div>
    <?php if ($canManage): ?>
    <div class="flex flex-wrap gap-2">
        <?php if ($release['status'] === 'draft'): ?>
            <form action="<?= e(url('/updates/' . $release['id'] . '/publish')) ?>" method="post" data-confirm="Publikasikan rilis ini? Instalasi akan dapat mengunduh paket." data-confirm-title="Publikasikan Rilis" data-progress-form data-progress-mode="native" data-progress-title="Mempublikasikan Rilis" data-progress-description="Memvalidasi paket dan membuka rilis untuk diunduh instalasi."><?= csrf_field() ?><button class="rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-700">Publikasikan</button></form>
            <button type="button" data-modal-open="modal-edit-release" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Edit</button>
        <?php endif; ?>
        <?php if ($release['status'] === 'published'): ?><button type="button" data-modal-open="modal-deploy-release" class="rounded-xl bg-navy-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-navy-800">Atur target paket</button><?php endif; ?>
        <?php if (!empty($files)): ?><form action="<?= e(url('/updates/' . $release['id'] . '/sign')) ?>" method="post" data-confirm="Hitung ulang checksum dan tanda tangani ulang paket dengan kunci Ed25519?" data-confirm-title="Tanda Tangani Ulang Rilis" data-progress-form data-progress-mode="native" data-progress-title="Menandatangani Rilis" data-progress-description="Menghitung ulang checksum SHA-256 dan menandatangani paket dengan kunci Ed25519."><?= csrf_field() ?><button class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-100"><?= !empty($release['signature']) ? 'Tanda Tangani Ulang' : 'Tandatangani' ?></button></form><?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="grid gap-5 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card lg:col-span-2">
        <h2 class="text-sm font-semibold text-slate-900">Catatan Rilis</h2>
        <div class="mt-4 space-y-4 text-xs leading-relaxed text-slate-600">
            <?php if ($release['description']): ?><div><p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400">Deskripsi</p><p class="whitespace-pre-line"><?= e($release['description']) ?></p></div><?php endif; ?>
            <?php if ($release['changelog']): ?><div><p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400">Changelog</p><p class="whitespace-pre-line"><?= e($release['changelog']) ?></p></div><?php endif; ?>
            <?php if ($release['new_features']): ?><div><p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400">Fitur baru</p><p class="whitespace-pre-line"><?= e($release['new_features']) ?></p></div><?php endif; ?>
            <?php if ($release['bug_fixes']): ?><div><p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400">Perbaikan</p><p class="whitespace-pre-line"><?= e($release['bug_fixes']) ?></p></div><?php endif; ?>
            <?php if ($release['database_changes']): ?><div class="rounded-xl bg-amber-50 p-3 text-amber-800"><p class="mb-1 text-[10px] font-semibold uppercase tracking-wide">Perubahan database</p><p class="whitespace-pre-line"><?= e($release['database_changes']) ?></p></div><?php endif; ?>
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Paket & Integritas</h2>
        <?php if (empty($files)): ?>
            <p class="mt-3 text-xs text-rose-600">Belum ada file. Rilis tidak dapat dipublikasikan.</p>
        <?php else: foreach ($files as $file): ?>
            <div class="mt-4 rounded-xl border border-slate-100 p-3">
                <p class="truncate text-xs font-medium text-slate-700"><?= e($file['file_name']) ?></p>
                <p class="mt-1 text-[10px] text-slate-400"><?= number_format((int) $file['file_size'] / 1048576, 2, ',', '.') ?> MB · <?= e($file['mime_type']) ?></p>
                <p class="mt-2 break-all rounded-lg bg-slate-50 p-2 font-mono text-[10px] text-slate-500">SHA-256: <?= e($file['checksum_sha256']) ?></p>
                <p class="mt-1 text-[10px] <?= !empty($file['signature']) ? 'text-emerald-600' : 'text-rose-600' ?>">Tanda tangan: <?= !empty($file['signature']) ? 'Ed25519 · ' . e($file['signing_key_id']) : 'belum ada' ?></p>
                <?php if (!empty($file['signature'])): ?><p class="mt-1 break-all rounded-lg bg-emerald-50 p-2 font-mono text-[9px] text-emerald-700"><?= e($file['signature']) ?></p><?php endif; ?>
                <a href="<?= e(url('/updates/files/' . $file['id'])) ?>" class="mt-2 inline-flex text-[11px] font-medium text-navy-700 hover:underline">Unduh paket</a>
            </div>
        <?php endforeach; endif; ?>
        <dl class="mt-4 space-y-2 border-t border-slate-100 pt-3 text-xs">
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Versi minimum</dt><dd class="text-slate-600"><?= e($release['min_version'] ? 'v' . $release['min_version'] : '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Skema DB</dt><dd class="text-slate-600"><?= e($release['db_schema_version'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">PHP minimum</dt><dd class="text-slate-600"><?= e($release['min_php_version'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Paket target</dt><dd class="text-right text-slate-600"><?= !empty($targetPackageNames) ? e(implode(', ', $targetPackageNames)) : 'Semua paket' ?></dd></div>
            <?php if (!empty($release['source_commit'])): ?><div class="flex justify-between gap-3"><dt class="text-slate-400">Commit sumber</dt><dd class="font-mono text-slate-600"><?= e(substr((string) $release['source_commit'], 0, 7)) ?></dd></div><?php endif; ?>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Dibuat</dt><dd class="text-slate-600"><?= e($release['creator_name'] ?: 'Sistem') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Tanggal</dt><dd class="text-slate-600"><?= e(datetime_id($release['created_at'])) ?></dd></div>
        </dl>
    </section>
</div>

<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
        <div><h2 class="text-sm font-semibold text-slate-900">Distribusi</h2><p class="text-[11px] text-slate-400">Status dilaporkan instalasi melalui API update report.</p></div>
        <a href="<?= e(url('/updates/deployments')) ?>" class="text-[11px] font-medium text-navy-700 hover:underline">Semua distribusi</a>
    </div>
    <?php if (empty($deployments)): ?>
        <p class="px-5 py-6 text-center text-xs text-slate-400">Belum ada target distribusi.</p>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-left text-xs">
            <thead class="text-[10px] uppercase text-slate-400"><tr><th class="w-12 px-5 py-3">No</th><th class="px-5 py-3">Instalasi</th><th class="px-5 py-3">Pelanggan</th><th class="px-5 py-3">Target</th><th class="px-5 py-3">Percobaan</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Diperbarui</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($deployments as $index => $deployment): ?>
                <tr>
                    <td class="px-5 py-3 text-slate-400"><?= $index + 1 ?></td>
                    <td class="px-5 py-3"><p class="font-medium text-slate-700"><?= e($deployment['installation_name']) ?></p><p class="text-[10px] text-slate-400"><?= e($deployment['domain']) ?></p></td>
                    <td class="px-5 py-3 text-slate-600"><?= e($deployment['customer_name']) ?></td>
                    <td class="px-5 py-3 font-mono text-[11px] text-slate-500"><?= e($deployment['target_version']) ?></td>
                    <td class="px-5 py-3 text-slate-500"><?= (int) $deployment['attempt_count'] ?>x</td>
                    <td class="px-5 py-3">
                        <?= badge($deployment['status']) ?>
                        <?php if ($canManage): ?>
                        <form action="<?= e(url('/updates/deployments/' . $deployment['id'] . '/status')) ?>" method="post" class="mt-1 flex items-center gap-1">
                            <?= csrf_field() ?>
                            <select name="status" class="rounded-lg border border-slate-200 px-2 py-1 text-[10px]">
                                <?php foreach ($deploymentStatuses as $key): ?><option value="<?= $key ?>" <?= selected($deployment['status'], $key) ?>><?= status_label($key) ?></option><?php endforeach; ?>
                            </select>
                            <button class="rounded-lg bg-slate-100 px-2 py-1 text-[10px] font-medium text-slate-600 hover:bg-slate-200">Set</button>
                        </form>
                        <?php endif; ?>
                    </td>
                    <td class="px-5 py-3 text-slate-500"><?= e(ago($deployment['updated_at'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-deploy-release',
    'title' => 'Target Paket Pembaruan',
    'description' => 'Pilih paket yang berhak menerima rilis ini. Instalasi aktif dengan paket terpilih akan menerima pembaruan saat memeriksa update.',
    'size' => 'max-w-2xl',
    'content' => '<form id="deploy-form" action="' . e(url('/updates/' . $release['id'] . '/deploy')) . '" method="post" class="space-y-3">' . csrf_field()
        . '<label class="flex items-center gap-2 rounded-xl bg-slate-50 p-3 text-xs text-slate-600"><input type="checkbox" name="all_packages" value="1" ' . (empty($targetPackages) ? 'checked' : '') . ' data-check-all="input[name=\'package_ids[]\']" class="rounded border-slate-300"> Semua paket berhak pembaruan</label>'
        . (empty($packages)
            ? '<p class="rounded-xl bg-amber-50 p-3 text-[11px] text-amber-700">Belum ada paket aktif. Tambahkan paket terlebih dahulu.</p>'
            : '<div class="max-h-64 space-y-1 overflow-y-auto rounded-xl border border-slate-100 p-2">'
                . implode('', array_map(static fn ($package) => '<label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-[11px] text-slate-600 hover:bg-slate-50"><input type="checkbox" name="package_ids[]" value="' . (int) $package['id'] . '" ' . (empty($targetPackages) || in_array((int) $package['id'], $targetPackages, true) ? 'checked' : '') . ' class="rounded border-slate-300"> ' . e($package['name']) . ' <span class="text-slate-400">· ' . e($package['code']) . ' · ' . e(ucfirst((string) $package['distribution'])) . '</span></label>', $packages))
                . '</div>')
        . '<p class="text-[10px] text-slate-400">Hanya instalasi aktif dengan paket terpilih yang dibuka untuk pembaruan ini. Paket tanpa hak pembaruan (mis. trial atau lifetime) tidak ditampilkan. Instalasi tetap memverifikasi checksum dan tanda tangan.</p></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="deploy-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan target</button>',
]) ?>

<?php if ($release['status'] === 'draft'): ?>
<?= component('modal', [
    'id' => 'modal-edit-release',
    'title' => 'Edit Rilis',
    'description' => 'v' . $release['version'],
    'size' => 'max-w-2xl',
    'content' => '<form id="edit-release-form" action="' . e(url('/updates/' . $release['id'] . '/update')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div class="grid gap-4 sm:grid-cols-3"><div class="sm:col-span-2"><label for="edit-rel-name" class="mb-1.5 block text-xs font-medium text-slate-700">Nama</label><input id="edit-rel-name" name="name" required maxlength="150" value="' . e($release['name']) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="edit-rel-channel" class="mb-1.5 block text-xs font-medium text-slate-700">Channel</label><select id="edit-rel-channel" name="channel" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">'
        . implode('', array_map(static fn ($key) => '<option value="' . $key . '" ' . selected($release['channel'], $key) . '>' . ucfirst($key) . '</option>', ['stable', 'beta', 'security'])) . '</select></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="edit-rel-date" class="mb-1.5 block text-xs font-medium text-slate-700">Tanggal</label><input id="edit-rel-date" name="release_date" type="date" value="' . e($release['release_date']) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="edit-rel-min" class="mb-1.5 block text-xs font-medium text-slate-700">Versi minimum</label><input id="edit-rel-min" name="min_version" maxlength="30" value="' . e($release['min_version']) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div><label for="edit-rel-changelog" class="mb-1.5 block text-xs font-medium text-slate-700">Changelog</label><textarea id="edit-rel-changelog" name="changelog" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">' . e($release['changelog']) . '</textarea></div>'
        . '<div><label for="edit-rel-features" class="mb-1.5 block text-xs font-medium text-slate-700">Fitur baru</label><textarea id="edit-rel-features" name="new_features" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">' . e($release['new_features']) . '</textarea></div>'
        . '<div><label for="edit-rel-bugs" class="mb-1.5 block text-xs font-medium text-slate-700">Perbaikan bug</label><textarea id="edit-rel-bugs" name="bug_fixes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">' . e($release['bug_fixes']) . '</textarea></div>'
        . '<div><label for="edit-rel-db" class="mb-1.5 block text-xs font-medium text-slate-700">Perubahan database</label><textarea id="edit-rel-db" name="database_changes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">' . e($release['database_changes']) . '</textarea></div>'
        . '<label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="is_mandatory" value="1" ' . ($release['is_mandatory'] ? 'checked' : '') . ' class="rounded border-slate-300"> Rilis wajib</label></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="edit-release-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
]) ?>
<?php endif; ?>
<?php endif; ?>

<?= component('progress-modal') ?>
