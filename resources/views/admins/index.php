<?php
use App\Core\Auth;
$canManage = Auth::can('admins.manage');
$roleNames = static function (array $roles, array $selected): string {
    $out = [];
    foreach ($roles as $role) {
        if (in_array((int) $role['id'], $selected, true)) $out[] = e($role['name']);
    }
    return $out ? implode(', ', $out) : '—';
};
?>
<?= component('page-header', [
    'title' => 'Administrator',
    'subtitle' => 'Kelola akun internal, peran, dan hak akses. Izin diperiksa di server pada setiap aksi.',
    'actions' => ($canManage ? '<button type="button" data-modal-open="modal-create-admin" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="user-plus" class="mr-1.5 inline h-4 w-4"></i>Administrator baru</button>' : '')
        . '<button type="button" data-modal-open="modal-profile" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Profil saya</button>',
]) ?>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Total akun</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['total'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-emerald-50/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Aktif</p><p class="mt-1.5 text-xl font-semibold text-emerald-600"><?= (int) $counts['active'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-slate-100/70 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Tidak aktif</p><p class="mt-1.5 text-xl font-semibold text-slate-500"><?= (int) $counts['inactive'] ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Peran tersedia</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= (int) $counts['roles'] ?></p></div>
</div>

<form action="<?= e(url('/admins')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card sm:grid-cols-4">
    <div class="relative sm:col-span-2"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nama, username, email..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="status" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"><option value="">Semua status</option><option value="active" <?= selected($status, 'active') ?>>Aktif</option><option value="inactive" <?= selected($status, 'inactive') ?>>Tidak Aktif</option></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> administrator</p></div>
    <?php if (empty($admins)): ?>
        <?= component('empty-state', ['icon' => 'users', 'title' => 'Belum ada administrator', 'message' => 'Buat akun administrator dan tetapkan peran.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[950px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Username</th><th class="px-4 py-3">Email</th><th class="px-4 py-3">Peran</th><th class="px-4 py-3">Login terakhir</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($admins as $index => $row): ?>
                <?php $selectedRoles = array_values(array_filter(array_map('intval', explode(',', (string) ($row['role_ids'] ?? ''))))); ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><div class="flex items-center gap-2"><div class="grid h-8 w-8 shrink-0 place-items-center overflow-hidden rounded-full bg-gradient-to-br from-emerald-300 to-teal-400 text-[10px] font-bold text-navy-950 ring-1 ring-slate-200"><?php if (!empty($avatarUrls[$row['id']])): ?><img src="<?= e($avatarUrls[$row['id']]) ?>" alt="Foto <?= e($row['name']) ?>" class="h-full w-full object-cover"><?php else: ?><?= e(initials($row['name'])) ?><?php endif; ?></div><div><p class="font-medium text-slate-700"><?= e($row['name']) ?><?= (int) $row['id'] === (int) ($self['id'] ?? 0) ? ' <span class="text-[10px] font-normal text-slate-400">(Anda)</span>' : '' ?></p><p class="text-[10px] text-slate-400"><?= e($row['phone'] ?: '—') ?></p></div></div></td>
                    <td class="px-4 py-3 font-mono text-[11px] text-slate-600"><?= e($row['username']) ?></td>
                    <td class="px-4 py-3 text-slate-600"><?= e($row['email']) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= $roleNames($roles, $selectedRoles) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($row['last_login_at'] ? ago($row['last_login_at']) : 'Belum pernah') ?></td>
                    <td class="px-4 py-3"><?= badge($row['status']) ?></td>
                    <td class="px-4 py-3">
                        <?php if ($canManage): ?>
                        <div class="flex items-center justify-end gap-1">
                            <button type="button" data-modal-open="modal-edit-admin-<?= (int) $row['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Edit akun"><i data-lucide="pencil" class="h-4 w-4"></i></button>
                            <button type="button" data-modal-open="modal-roles-admin-<?= (int) $row['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Atur peran"><i data-lucide="shield-check" class="h-4 w-4"></i></button>
                            <?php if ((int) $row['id'] !== (int) ($self['id'] ?? 0)): ?>
                            <form action="<?= e(url('/admins/' . $row['id'] . '/status')) ?>" method="post" data-confirm="Ubah status akun <?= e($row['name']) ?>? Pengguna akan langsung kehilangan atau mendapat akses." data-confirm-title="Ubah Status Akun"><?= csrf_field() ?><button class="rounded-lg p-1.5 <?= $row['status'] === 'active' ? 'text-slate-400 hover:bg-rose-50 hover:text-rose-600' : 'text-slate-400 hover:bg-emerald-50 hover:text-emerald-600' ?>" title="<?= $row['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan' ?>"><i data-lucide="<?= $row['status'] === 'active' ? 'user-x' : 'user-check' ?>" class="h-4 w-4"></i></button></form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= App\Core\Pagination::links($meta) ?>
    <?php endif; ?>
</div>

<?= component('modal', [
    'id' => 'modal-profile',
    'title' => 'Profil Saya',
    'description' => 'Perbarui nama, email, nomor telepon, dan kata sandi akun sendiri.',
    'content' => '<form id="profile-form" action="' . e(url('/profile')) . '" method="post" enctype="multipart/form-data" class="space-y-4">' . csrf_field()
        . '<div class="flex items-center gap-4"><div class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-full bg-gradient-to-br from-emerald-300 to-teal-400 text-lg font-bold text-navy-950 ring-2 ring-slate-100"><img src="' . e($selfAvatarUrl ?? '') . '" alt="Foto profil" class="' . ($selfAvatarUrl ? '' : 'hidden ') . 'h-full w-full object-cover" data-avatar-preview><span class="' . ($selfAvatarUrl ? 'hidden ' : '') . '" data-avatar-initial>' . e(initials($self['name'] ?? 'A')) . '</span></div><div class="flex flex-wrap items-center gap-2"><label for="profile-avatar" class="cursor-pointer rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Pilih foto</label><input id="profile-avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" data-avatar-input>' . ($selfAvatarUrl ? '<label class="flex items-center gap-1.5 text-xs text-slate-500"><input type="checkbox" name="remove_avatar" value="1" class="rounded border-slate-300">Hapus foto</label>' : '') . '<span class="basis-full text-[10px] text-slate-400">JPG, PNG, WEBP · Maks. 2 MB</span></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="profile-name" class="mb-1.5 block text-xs font-medium text-slate-700">Nama</label><input id="profile-name" name="name" required maxlength="150" value="' . e($self['name'] ?? '') . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="profile-email" class="mb-1.5 block text-xs font-medium text-slate-700">Email</label><input id="profile-email" name="email" type="email" required maxlength="191" value="' . e($self['email'] ?? '') . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div><label for="profile-phone" class="mb-1.5 block text-xs font-medium text-slate-700">Nomor telepon</label><input id="profile-phone" name="phone" maxlength="30" value="' . e($self['phone'] ?? '') . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div class="rounded-xl border border-slate-100 p-3"><p class="text-[11px] font-semibold text-slate-700">Ganti kata sandi (opsional)</p><div class="mt-2 grid gap-3 sm:grid-cols-3"><div><label for="profile-current" class="mb-1 block text-[10px] text-slate-500">Sandi saat ini</label><input id="profile-current" name="current_password" type="password" autocomplete="current-password" class="w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs"></div>'
        . '<div><label for="profile-password" class="mb-1 block text-[10px] text-slate-500">Sandi baru</label><input id="profile-password" name="password" type="password" minlength="8" autocomplete="new-password" class="w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs"></div>'
        . '<div><label for="profile-confirm" class="mb-1 block text-[10px] text-slate-500">Konfirmasi</label><input id="profile-confirm" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" class="w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs"></div></div></div></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="profile-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan profil</button>',
]) ?>

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-create-admin',
    'title' => 'Administrator Baru',
    'description' => 'Kata sandi minimal 8 karakter. Peran menentukan menu dan izin server.',
    'size' => 'max-w-2xl',
    'content' => '<form id="admin-form" action="' . e(url('/admins')) . '" method="post" enctype="multipart/form-data" class="space-y-4">' . csrf_field()
        . '<div class="flex items-center gap-4 rounded-xl border border-slate-100 p-3"><div class="grid h-14 w-14 shrink-0 place-items-center overflow-hidden rounded-full bg-gradient-to-br from-emerald-300 to-teal-400 text-base font-bold text-navy-950"><img alt="Pratinjau foto" class="hidden h-full w-full object-cover" data-avatar-preview><span data-avatar-initial>AD</span></div><div><label for="admin-avatar" class="cursor-pointer rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Pilih foto</label><input id="admin-avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" data-avatar-input><p class="mt-2 text-[10px] text-slate-400">Opsional · JPG, PNG, WEBP · Maks. 2 MB</p></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="admin-name" class="mb-1.5 block text-xs font-medium text-slate-700">Nama <span class="text-rose-500">*</span></label><input id="admin-name" name="name" required maxlength="150" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm" data-avatar-name></div>'
        . '<div><label for="admin-username" class="mb-1.5 block text-xs font-medium text-slate-700">Username <span class="text-rose-500">*</span></label><input id="admin-username" name="username" required maxlength="100" pattern="[A-Za-z0-9._-]+" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 font-mono text-sm"></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="admin-email" class="mb-1.5 block text-xs font-medium text-slate-700">Email <span class="text-rose-500">*</span></label><input id="admin-email" name="email" type="email" required maxlength="191" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="admin-phone" class="mb-1.5 block text-xs font-medium text-slate-700">Telepon</label><input id="admin-phone" name="phone" maxlength="30" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="admin-password" class="mb-1.5 block text-xs font-medium text-slate-700">Kata sandi <span class="text-rose-500">*</span></label><input id="admin-password" name="password" type="password" required minlength="8" autocomplete="new-password" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="admin-confirm" class="mb-1.5 block text-xs font-medium text-slate-700">Konfirmasi sandi <span class="text-rose-500">*</span></label><input id="admin-confirm" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div><p class="mb-1.5 text-xs font-medium text-slate-700">Peran <span class="text-rose-500">*</span></p><div class="grid gap-2 sm:grid-cols-2">'
        . implode('', array_map(static fn ($role) => '<label class="flex items-start gap-2 rounded-xl border border-slate-100 p-2.5 text-[11px] text-slate-600 hover:bg-slate-50"><input type="checkbox" name="role_ids[]" value="' . (int) $role['id'] . '" class="mt-0.5 rounded border-slate-300"><span><span class="font-medium text-slate-700">' . e($role['name']) . '</span><span class="block text-[10px] text-slate-400">' . e($role['description'] ?? '') . '</span></span></label>', $roles)) . '</div></div></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="admin-form" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Buat akun</button>',
]) ?>

<?php foreach ($admins as $row): ?>
<?php $selectedRoles = array_values(array_filter(array_map('intval', explode(',', (string) ($row['role_ids'] ?? ''))))); ?>
<?= component('modal', [
    'id' => 'modal-edit-admin-' . (int) $row['id'],
    'title' => 'Edit Administrator',
    'description' => $row['username'],
    'size' => 'max-w-2xl',
    'content' => '<form id="admin-edit-' . (int) $row['id'] . '" action="' . e(url('/admins/' . $row['id'] . '/update')) . '" method="post" enctype="multipart/form-data" class="space-y-4">' . csrf_field()
        . '<div class="flex items-center gap-4 rounded-xl border border-slate-100 p-3"><div class="grid h-14 w-14 shrink-0 place-items-center overflow-hidden rounded-full bg-gradient-to-br from-emerald-300 to-teal-400 text-base font-bold text-navy-950"><img src="' . e($avatarUrls[$row['id']] ?? '') . '" alt="Foto ' . e($row['name']) . '" class="' . (!empty($avatarUrls[$row['id']]) ? '' : 'hidden ') . 'h-full w-full object-cover" data-avatar-preview><span class="' . (!empty($avatarUrls[$row['id']]) ? 'hidden ' : '') . '" data-avatar-initial>' . e(initials($row['name'])) . '</span></div><div><label for="edit-avatar-' . (int) $row['id'] . '" class="cursor-pointer rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Pilih foto</label><input id="edit-avatar-' . (int) $row['id'] . '" name="avatar" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" data-avatar-input><p class="mt-2 text-[10px] text-slate-400">JPG, PNG, WEBP · Maks. 2 MB</p>' . (!empty($avatarUrls[$row['id']]) ? '<label class="mt-1 flex items-center gap-1.5 text-xs text-slate-500"><input type="checkbox" name="remove_avatar" value="1" class="rounded border-slate-300">Hapus foto</label>' : '') . '</div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="edit-name-' . (int) $row['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Nama</label><input id="edit-name-' . (int) $row['id'] . '" name="name" required maxlength="150" value="' . e($row['name']) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="edit-username-' . (int) $row['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Username</label><input id="edit-username-' . (int) $row['id'] . '" name="username" required maxlength="100" pattern="[A-Za-z0-9._-]+" value="' . e($row['username']) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 font-mono text-sm"></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="edit-email-' . (int) $row['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Email</label><input id="edit-email-' . (int) $row['id'] . '" name="email" type="email" required maxlength="191" value="' . e($row['email']) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="edit-phone-' . (int) $row['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Telepon</label><input id="edit-phone-' . (int) $row['id'] . '" name="phone" maxlength="30" value="' . e($row['phone']) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="edit-password-' . (int) $row['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Sandi baru (opsional)</label><input id="edit-password-' . (int) $row['id'] . '" name="password" type="password" minlength="8" autocomplete="new-password" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="edit-confirm-' . (int) $row['id'] . '" class="mb-1.5 block text-xs font-medium text-slate-700">Konfirmasi sandi</label><input id="edit-confirm-' . (int) $row['id'] . '" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="admin-edit-' . (int) $row['id'] . '" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
]) ?>
<?= component('modal', [
    'id' => 'modal-roles-admin-' . (int) $row['id'],
    'title' => 'Atur Peran',
    'description' => $row['name'],
    'content' => '<form id="admin-roles-' . (int) $row['id'] . '" action="' . e(url('/admins/' . $row['id'] . '/roles')) . '" method="post" class="space-y-2">' . csrf_field()
        . implode('', array_map(static fn ($role) => '<label class="flex items-start gap-2 rounded-xl border border-slate-100 p-2.5 text-[11px] text-slate-600 hover:bg-slate-50"><input type="checkbox" name="role_ids[]" value="' . (int) $role['id'] . '" ' . (in_array((int) $role['id'], $selectedRoles, true) ? 'checked' : '') . ' class="mt-0.5 rounded border-slate-300"><span><span class="font-medium text-slate-700">' . e($role['name']) . '</span><span class="block text-[10px] text-slate-400">' . e($role['description'] ?? '') . '</span></span></label>', $roles))
        . '<p class="rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">Perubahan peran langsung memengaruhi izin server pada permintaan berikutnya.</p></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="admin-roles-' . (int) $row['id'] . '" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan peran</button>',
]) ?>
<?php endforeach; ?>
<?php endif; ?>
