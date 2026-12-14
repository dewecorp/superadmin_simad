<?php use App\Core\Auth; $canManage = Auth::can('foundations.manage'); ?>
<?= component('page-header', [
    'title' => 'Data Madrasah',
    'subtitle' => 'Seluruh madrasah, baik mandiri maupun yang dinaungi yayasan.',
    'actions' => ($canManage ? '<button type="button" data-modal-open="modal-create-institution" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="plus" class="mr-1.5 inline h-4 w-4"></i>Tambah madrasah</button>' : '') . '<a href="' . e(url('/foundations')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Yayasan</a>',
]) ?>

<form action="<?= e(url('/institutions')) ?>" method="get" class="mb-4 grid gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-card sm:grid-cols-4">
    <div class="relative sm:col-span-2"><i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama, NPSN, nomor pelanggan..." class="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-xs"></div>
    <select name="foundation" class="rounded-xl border border-slate-200 px-3 py-2.5 text-xs"><option value="">Semua yayasan</option><?php foreach ($foundations as $foundation): ?><option value="<?= (int) $foundation['id'] ?>" <?= selected($foundationFilter, $foundation['id']) ?>><?= e($foundation['name']) ?></option><?php endforeach; ?></select>
    <button type="button" data-filter-reset class="rounded-xl bg-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Reset</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= number_format($meta['total'], 0, ',', '.') ?> madrasah</p></div>
    <?php if (empty($institutions)): ?>
        <?= component('empty-state', ['icon' => 'school', 'title' => 'Belum ada madrasah', 'message' => 'Tambahkan data madrasah untuk memulai.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[800px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Madrasah</th><th class="px-4 py-3">NPSN</th><th class="px-4 py-3">Jenjang</th><th class="px-4 py-3">Yayasan</th><th class="px-4 py-3">Kontak</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($institutions as $index => $institution): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= row_number($meta, $index) ?></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $institution['customer_id'])) ?>" class="font-medium text-slate-800 hover:text-navy-700"><?= e($institution['name']) ?></a><p class="text-[10px] text-slate-400"><?= e($institution['customer_number']) ?></p></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($institution['npsn'] ?: '—') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($institution['level'] ?: '—') ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= $institution['foundation_name'] ? '<a href="' . e(url('/foundations/' . $institution['foundation_id'])) . '" class="hover:underline">' . e($institution['foundation_name']) . '</a>' : '<span class="text-slate-400">Mandiri</span>' ?></td>
                    <td class="px-4 py-3"><p class="text-slate-600"><?= e($institution['phone'] ?: '—') ?></p><p class="text-[10px] text-slate-400"><?= e($institution['email'] ?: '') ?></p></td>
                    <td class="px-4 py-3"><?= badge($institution['status']) ?></td>
                    <td class="px-4 py-3 text-right">
                        <?php if ($canManage): ?>
                        <button type="button" data-modal-open="modal-edit-institution-<?= (int) $institution['id'] ?>" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-navy-700" title="Edit"><i data-lucide="pencil" class="h-4 w-4"></i></button>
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

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-create-institution',
    'title' => 'Tambah Madrasah',
    'size' => 'max-w-2xl',
    'content' => App\Core\View::capture('institutions/_form', ['foundations' => $foundations, 'formId' => 'institution-form-create']),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="institution-form-create" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
]) ?>
<?php foreach ($institutions as $institution): ?>
    <?= component('modal', [
        'id' => 'modal-edit-institution-' . (int) $institution['id'],
        'title' => 'Edit Madrasah',
        'description' => $institution['customer_number'],
        'size' => 'max-w-2xl',
        'content' => App\Core\View::capture('institutions/_form', [
            'institution' => $institution,
            'foundations' => $foundations,
            'isEdit' => true,
            'action' => url('/institutions/' . $institution['id'] . '/update'),
            'formId' => 'institution-form-edit-' . (int) $institution['id'],
        ]),
        'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="institution-form-edit-' . (int) $institution['id'] . '" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan</button>',
    ]) ?>
<?php endforeach; ?>
<?php endif; ?>
