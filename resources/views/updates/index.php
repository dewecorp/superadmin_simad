<?php use App\Core\Auth; $canManage = Auth::can('releases.manage'); ?>
<?= component('page-header', [
    'title' => 'Rilis & Update',
    'subtitle' => 'Distribusi rilis pull-based dengan checksum SHA-256. Instalasi tidak ditimpa paksa tanpa verifikasi.',
    'actions' => '<a href="' . e(url('/updates/deployments')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Status distribusi</a>'
        . ($canManage ? '<button type="button" data-modal-open="modal-create-release" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Rilis baru</button>' : ''),
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Terpublikasi</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['published'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Draf</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['draft'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Target distribusi</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['deployments'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Distribusi gagal</p><p class="mt-1.5 text-xl font-semibold text-rose-600"><?= (int) $counts['failed'] ?></p></div>
</div>

<form action="<?= e(url('/updates')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card md:grid-cols-12">
    <div class="relative md:col-span-5"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Versi atau nama rilis..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-2"><option value="">Semua status</option><?php foreach (['draft','published','archived'] as $key): ?><option value="<?= $key ?>" <?= selected($status, $key) ?>><?= status_label($key) ?></option><?php endforeach; ?></select>
    <select name="channel" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs md:col-span-3"><option value="">Semua channel</option><option value="stable" <?= selected($channel, 'stable') ?>>Stable</option><option value="beta" <?= selected($channel, 'beta') ?>>Beta</option><option value="security" <?= selected($channel, 'security') ?>>Security</option></select>
    <button class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200 md:col-span-2">Terapkan</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> rilis</p></div>
    <?php if (empty($releases)): ?>
        <?= component('empty-state', ['icon' => 'rocket', 'title' => 'Belum ada rilis', 'message' => 'Unggah paket rilis ZIP. Checksum dihitung otomatis sebelum publikasi.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1000px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Versi</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Channel</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Paket</th><th class="px-4 py-3">Distribusi</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($releases as $release): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3"><a href="<?= e(url('/updates/' . $release['id'])) ?>" class="font-mono text-xs font-medium text-slate-800 hover:text-navy-700">v<?= e($release['version']) ?></a><?php if ($release['is_mandatory']): ?><span class="ml-1 rounded bg-rose-50 px-1.5 py-0.5 text-[9px] font-semibold text-rose-600">WAJIB</span><?php endif; ?></td>
                    <td class="px-4 py-3"><p class="max-w-[220px] truncate text-slate-700"><?= e($release['name']) ?></p><p class="text-[10px] text-slate-400"><?= e($release['creator_name'] ?: 'Sistem') ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= e(ucfirst($release['channel'])) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($release['release_date'] ? date_id($release['release_date']) : '—') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= (int) $release['file_count'] ?> file</td>
                    <td class="px-4 py-3 text-slate-500"><?= (int) $release['installed_count'] ?>/<?= (int) $release['deployment_count'] ?> terpasang</td>
                    <td class="px-4 py-3"><?= badge($release['status']) ?></td>
                    <td class="px-4 py-3 text-right"><a href="<?= e(url('/updates/' . $release['id'])) ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Detail"><i data-lucide="eye" class="h-4 w-4"></i></a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-create-release',
    'title' => 'Rilis Baru',
    'description' => 'Unggah paket ZIP. Checksum SHA-256 dihitung saat unggah dan diverifikasi instalasi saat mengunduh.',
    'size' => 'max-w-3xl',
    'content' => '<form id="release-form" action="' . e(url('/updates')) . '" method="post" enctype="multipart/form-data" class="space-y-4">' . csrf_field()
        . '<div class="grid gap-4 sm:grid-cols-3"><div><label for="rel-version" class="mb-1.5 block text-xs font-medium text-slate-700">Versi <span class="text-rose-500">*</span></label><input id="rel-version" name="version" required maxlength="30" placeholder="1.2.0" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div class="sm:col-span-2"><label for="rel-name" class="mb-1.5 block text-xs font-medium text-slate-700">Nama rilis <span class="text-rose-500">*</span></label><input id="rel-name" name="name" required maxlength="150" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-3"><div><label for="rel-channel" class="mb-1.5 block text-xs font-medium text-slate-700">Channel</label><select id="rel-channel" name="channel" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="stable">Stable</option><option value="beta">Beta</option><option value="security">Security</option></select></div>'
        . '<div><label for="rel-date" class="mb-1.5 block text-xs font-medium text-slate-700">Tanggal rilis</label><input id="rel-date" name="release_date" type="date" value="' . date('Y-m-d') . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="rel-min" class="mb-1.5 block text-xs font-medium text-slate-700">Versi minimum</label><input id="rel-min" name="min_version" maxlength="30" placeholder="1.0.0" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-3"><div><label for="rel-schema" class="mb-1.5 block text-xs font-medium text-slate-700">Versi skema DB</label><input id="rel-schema" name="db_schema_version" maxlength="30" placeholder="005" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="rel-php" class="mb-1.5 block text-xs font-medium text-slate-700">PHP minimum</label><input id="rel-php" name="min_php_version" maxlength="30" placeholder="8.1" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="rel-targets" class="mb-1.5 block text-xs font-medium text-slate-700">Kode paket target</label><input id="rel-targets" name="target_package_codes" placeholder="starter, pro (kosong = semua)" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div><label for="rel-deps" class="mb-1.5 block text-xs font-medium text-slate-700">Dependensi (JSON)</label><input id="rel-deps" name="dependencies" placeholder="[{&quot;extension&quot;:&quot;zip&quot;}]" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><span class="mt-1 block text-[10px] text-slate-400">Opsional. Diperiksa update client sebelum memasang.</span></div>'
        . '<div><label for="rel-package" class="mb-1.5 block text-xs font-medium text-slate-700">Paket ZIP <span class="text-rose-500">*</span></label><input id="rel-package" name="package" type="file" required accept="application/zip,application/x-zip-compressed,application/octet-stream" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs"><span class="mt-1 block text-[10px] text-slate-400" data-file-name>Belum ada file · maks 200 MB</span></div>'
        . '<div><label for="rel-changelog" class="mb-1.5 block text-xs font-medium text-slate-700">Changelog</label><textarea id="rel-changelog" name="changelog" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="rel-bugs" class="mb-1.5 block text-xs font-medium text-slate-700">Perbaikan bug</label><textarea id="rel-bugs" name="bug_fixes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div>'
        . '<div><label for="rel-features" class="mb-1.5 block text-xs font-medium text-slate-700">Fitur baru</label><textarea id="rel-features" name="new_features" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></textarea></div></div>'
        . '<div><label for="rel-db" class="mb-1.5 block text-xs font-medium text-slate-700">Perubahan database / migrasi</label><textarea id="rel-db" name="database_changes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" placeholder="Deskripsikan migrasi dan rollback"></textarea></div>'
        . '<label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="is_mandatory" value="1" class="rounded border-slate-300"> Rilis wajib (keamanan / perbaikan kritis)</label>'
        . '<p class="rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">Rilis tersimpan sebagai draf. Publikasikan hanya setelah paket dan checksum diverifikasi.</p></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="release-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan rilis</button>',
]) ?>
<?php endif; ?>
