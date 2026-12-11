<?php use App\Core\Auth; ?>
<?= component('page-header', [
    'title' => 'Yayasan',
    'subtitle' => 'Badan penyelenggara yang menaungi satu atau beberapa madrasah.',
    'actions' => (Auth::can('foundations.manage') ? '<button type="button" data-modal-open="modal-create-foundation" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Tambah yayasan</button>' : '')
        . '<a href="' . e(url('/institutions')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Data madrasah</a>',
]) ?>

<form action="<?= e(url('/foundations')) ?>" method="get" class="mb-4 flex gap-2">
    <div class="relative flex-1"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama yayasan, nomor pelanggan, ketua..." class="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-9 pr-3 text-xs outline-none focus:border-navy-600"></div>
    <button class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white">Cari</button>
</form>

<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
    <?php if (empty($foundations)): ?>
        <div class="md:col-span-2 xl:col-span-3 rounded-2xl border border-slate-200 bg-white shadow-card">
            <?= component('empty-state', ['icon' => 'landmark', 'title' => 'Belum ada yayasan', 'message' => 'Tambahkan yayasan untuk mengelompokkan madrasah di bawah satu entitas dan lisensi.', 'action' => Auth::can('foundations.manage') ? '<button type="button" data-modal-open="modal-create-foundation" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white">Tambah yayasan</button>' : '']) ?>
        </div>
    <?php else: foreach ($foundations as $foundation): ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <div class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-navy-50 text-navy-800"><i data-lucide="landmark" class="h-5 w-5"></i></div>
                    <div><a href="<?= e(url('/foundations/' . $foundation['id'])) ?>" class="text-sm font-semibold text-slate-900 hover:text-navy-700"><?= e($foundation['name']) ?></a><p class="text-[10px] text-slate-400"><?= e($foundation['customer_number']) ?></p></div>
                </div>
                <?= badge($foundation['status']) ?>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 text-center">
                <div class="rounded-xl bg-slate-50 p-2.5"><p class="text-lg font-semibold text-slate-900"><?= (int) $foundation['institution_count'] ?></p><p class="text-[10px] text-slate-400">Madrasah</p></div>
                <div class="rounded-xl bg-slate-50 p-2.5"><p class="text-lg font-semibold text-slate-900"><?= (int) $foundation['active_licenses'] ?></p><p class="text-[10px] text-slate-400">Lisensi aktif</p></div>
            </div>
            <dl class="mt-4 space-y-1.5 text-[11px]">
                <div class="flex justify-between"><dt class="text-slate-400">Ketua</dt><dd class="text-slate-600"><?= e($foundation['leader_name'] ?: '—') ?></dd></div>
                <div class="flex justify-between"><dt class="text-slate-400">Kontak</dt><dd class="text-slate-600"><?= e($foundation['phone'] ?: '—') ?></dd></div>
                <div class="flex justify-between"><dt class="text-slate-400">Wilayah</dt><dd class="text-slate-600"><?= e($foundation['regency'] ?: '—') ?></dd></div>
            </dl>
            <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3">
                <a href="<?= e(url('/foundations/' . $foundation['id'])) ?>" class="text-xs font-medium text-navy-700 hover:underline">Kelola yayasan</a>
                <a href="<?= e(url('/customers/' . $foundation['customer_id'])) ?>" class="text-[11px] text-slate-500 hover:underline">Akun pelanggan</a>
            </div>
        </div>
    <?php endforeach; endif; ?>
</div>

<?php if (Auth::can('foundations.manage')): ?>
<?= component('modal', [
    'id' => 'modal-create-foundation',
    'title' => 'Tambah Yayasan',
    'description' => 'Akun pelanggan yayasan dibuat otomatis.',
    'size' => 'max-w-2xl',
    'content' => App\Core\View::capture('foundations/_form', ['formId' => 'foundation-form-create']),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="foundation-form-create" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
]) ?>
<?php endif; ?>
