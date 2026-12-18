<?php use App\Core\Auth; $canManage = Auth::can('foundations.manage'); ?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
    <div class="flex items-start gap-3">
        <a href="<?= e(url('/foundations')) ?>" class="mt-0.5 rounded-xl border border-slate-200 bg-white p-2 text-slate-500 hover:bg-slate-50"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
        <div class="flex items-start gap-3">
            <div class="grid h-12 w-12 place-items-center rounded-2xl bg-navy-900 text-white"><i data-lucide="landmark" class="h-6 w-6"></i></div>
            <div>
                <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-semibold text-slate-900"><?= e($foundation['name']) ?></h1><?= badge($foundation['status']) ?></div>
                <p class="mt-1 text-xs text-slate-500"><?= e($foundation['customer_number']) ?> · <?= count($members) ?> madrasah dinaungi</p>
            </div>
        </div>
    </div>
    <div class="flex flex-wrap gap-2">
        <?php if ($canManage): ?>
            <button type="button" data-modal-open="modal-attach-institution" class="rounded-xl bg-navy-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1 inline h-3.5 w-3.5"></i>Tambah madrasah</button>
            <button type="button" data-modal-open="modal-edit-foundation" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Edit</button>
        <?php endif; ?>
        <a href="<?= e(url('/customers/' . $foundation['customer_id'])) ?>" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Akun pelanggan</a>
    </div>
</div>

<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Madrasah</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= count($members) ?></p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Lisensi aktif</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= count(array_filter($licenses, static fn ($l) => in_array($l['status'], ['active','renewal_due','grace'], true))) ?></p><p class="text-[10px] text-slate-400"><?= count($licenses) ?> total</p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Pendapatan</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= money($revenue) ?></p><p class="text-[10px] text-slate-400">Terverifikasi</p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] uppercase tracking-wide text-slate-500">Piutang</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= money($receivables) ?></p></div>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-2">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Profil Yayasan</h2>
        <dl class="mt-4 space-y-3 text-xs">
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Legalitas</dt><dd class="text-right text-slate-700"><?= e($foundation['legal_number'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Ketua</dt><dd class="text-right text-slate-700"><?= e($foundation['leader_name'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">WhatsApp</dt><dd class="text-right text-slate-700"><?= e($foundation['phone'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Email</dt><dd class="truncate text-right text-slate-700"><?= e($foundation['email'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Alamat</dt><dd class="max-w-[60%] text-right text-slate-700"><?= nl2br(e($foundation['address'] ?: '—')) ?></dd></div>
        </dl>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div><h2 class="text-sm font-semibold text-slate-900">Madrasah Dinaungi</h2><p class="text-[11px] text-slate-400">Satu madrasah hanya dapat terhubung ke satu yayasan.</p></div>
            <?php if ($canManage): ?><button type="button" data-modal-open="modal-attach-institution" class="text-[11px] font-medium text-navy-700 hover:underline">Tambah</button><?php endif; ?>
        </div>
        <?php if (empty($members)): ?>
            <?= component('empty-state', ['icon' => 'school', 'title' => 'Belum ada madrasah', 'message' => 'Tambahkan madrasah ke yayasan ini. Perpindahan dari yayasan lain akan tercatat pada riwayat.']) ?>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[600px] text-left text-xs">
                <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-2.5">No</th><th class="px-4 py-2.5">Madrasah</th><th class="px-4 py-2.5">NPSN</th><th class="px-4 py-2.5">Jenjang</th><th class="px-4 py-2.5">Status</th><th class="px-4 py-2.5 text-right">Aksi</th></tr></thead>
                <tbody class="divide-y divide-slate-50">
                    <?php foreach ($members as $index => $member): ?>
                    <tr>
                        <td class="px-4 py-3 text-slate-400"><?= $index + 1 ?></td>
                        <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $member['customer_id'])) ?>" class="font-medium text-slate-800 hover:text-navy-700"><?= e($member['name']) ?></a><p class="text-[10px] text-slate-400"><?= e($member['customer_number']) ?></p></td>
                        <td class="px-4 py-3 text-slate-500"><?= e($member['npsn'] ?: '—') ?></td>
                        <td class="px-4 py-3 text-slate-500"><?= e($member['level'] ?: '—') ?></td>
                        <td class="px-4 py-3"><?= badge($member['status']) ?></td>
                        <td class="px-4 py-3 text-right">
                            <?php if ($canManage): ?>
                            <form action="<?= e(url('/foundations/' . $foundation['id'] . '/institutions/' . $member['id'] . '/detach')) ?>" method="post" class="inline" data-confirm="Lepas <?= e($member['name']) ?> dari yayasan ini? Madrasah akan menjadi mandiri." data-confirm-title="Lepas Madrasah">
                                <?= csrf_field() ?>
                                <button class="text-[11px] font-medium text-rose-600 hover:underline">Lepas</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-2">
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Lisensi Yayasan</h2></div>
        <?php if (empty($licenses)): ?><p class="px-5 py-6 text-xs text-slate-400">Belum ada lisensi untuk akun yayasan.</p><?php else: ?>
        <div class="divide-y divide-slate-50">
            <?php foreach ($licenses as $license): ?>
            <a href="<?= e(url('/licenses/' . $license['id'])) ?>" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50"><div><p class="text-xs font-medium text-slate-800"><?= e($license['license_number']) ?></p><p class="text-[10px] text-slate-400"><?= e($license['package_name']) ?> · <?= e($license['domain']) ?></p></div><div class="text-right"><p class="text-[11px] text-slate-600"><?= e(date_id($license['ends_at'])) ?></p><div class="mt-0.5"><?= badge($license['status']) ?></div></div></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-sm font-semibold text-slate-900">Riwayat Perpindahan & Afiliasi</h2></div>
        <?php if (empty($history)): ?><p class="px-5 py-6 text-xs text-slate-400">Belum ada riwayat perpindahan.</p><?php else: ?>
        <div class="max-h-80 divide-y divide-slate-50 overflow-y-auto">
            <?php foreach ($history as $entry): ?>
            <div class="px-5 py-3">
                <div class="flex items-center justify-between gap-2"><p class="text-xs font-medium text-slate-800"><?= e($entry['institution_name']) ?></p><span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] text-slate-600"><?= e($entry['action'] === 'moved' ? 'Dipindahkan' : ($entry['action'] === 'detached' ? 'Dilepas' : 'Ditambahkan')) ?></span></div>
                <p class="mt-1 text-[10px] text-slate-400"><?= e($entry['admin_name'] ?: 'Sistem') ?> · <?= e(datetime_id($entry['created_at'])) ?><?= $entry['from_name'] ? ' · dari ' . e($entry['from_name']) : '' ?></p>
                <?php if ($entry['notes']): ?><p class="mt-1 text-[10px] text-slate-500"><?= e($entry['notes']) ?></p><?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</div>

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-attach-institution',
    'title' => 'Tambah Madrasah ke Yayasan',
    'description' => 'Jika madrasah sudah berada di yayasan lain, perpindahan akan dicatat pada riwayat.',
    'content' => '<form id="form-attach" action="' . e(url('/foundations/' . $foundation['id'] . '/institutions')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="institution_id">Pilih madrasah</label>'
        . '<select id="institution_id" name="institution_id" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">'
        . '<option value="">Pilih madrasah</option>'
        . implode('', array_map(static fn ($institution) => '<option value="' . (int) $institution['id'] . '">' . e($institution['name']) . ' (' . e($institution['npsn'] ?: 'tanpa NPSN') . ')' . ($institution['current_foundation'] ? ' — saat ini: ' . e($institution['current_foundation']) : ' — mandiri') . '</option>', $availableInstitutions))
        . '</select></div>'
        . '<p class="rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">Sistem memvalidasi bahwa madrasah hanya memiliki satu yayasan. Pemindahan tercatat dengan pelaku dan waktu.</p>'
        . '</form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-attach" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
]) ?>

<?= component('modal', [
    'id' => 'modal-edit-foundation',
    'title' => 'Edit Yayasan',
    'description' => $foundation['customer_number'],
    'size' => 'max-w-2xl',
    'content' => App\Core\View::capture('foundations/_form', [
        'foundation' => $foundation,
        'isEdit' => true,
        'action' => url('/foundations/' . $foundation['id'] . '/update'),
        'formId' => 'foundation-form-edit',
    ]),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="foundation-form-edit" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan perubahan</button>',
]) ?>
<?php endif; ?>
