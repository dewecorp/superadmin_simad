<?= component('page-header', [
    'title' => 'Backup Database',
    'subtitle' => 'Salinan SQL dibuat dari koneksi PDO dan disimpan di penyimpanan privat. Unduh hanya oleh administrator berwenang.',
    'actions' => '<a href="' . e(url('/settings')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Pengaturan</a>',
]) ?>

<div class="mb-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-[11px] leading-relaxed text-amber-800">
    Backup berisi data sensitif termasuk hash kata sandi dan secret terenkripsi. Simpan di tempat aman dan hapus salinan lama sesuai kebijakan retensi.
</div>

<form action="<?= e(url('/settings/backup')) ?>" method="post" class="mb-4" data-confirm="Buat backup database sekarang? Proses dapat berjalan beberapa saat pada data besar." data-confirm-title="Buat Backup">
    <?= csrf_field() ?>
    <button class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="database-backup" class="mr-1.5 inline h-4 w-4"></i>Buat backup baru</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= count($files) ?> file backup</p></div>
    <?php if (empty($files)): ?>
        <?= component('empty-state', ['icon' => 'database', 'title' => 'Belum ada backup', 'message' => 'Buat backup pertama sebelum melakukan perubahan besar.']) ?>
    <?php else: ?>
    <div class="divide-y divide-slate-50">
        <?php foreach ($files as $file): ?>
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <div>
                <p class="font-mono text-xs font-medium text-slate-700"><?= e($file['name']) ?></p>
                <p class="text-[10px] text-slate-400"><?= number_format((float) $file['size'] / 1024, 1, ',', '.') ?> KB · <?= e(datetime_id($file['modified'])) ?></p>
            </div>
            <a href="<?= e(url('/settings/backup/' . $file['name'])) ?>" class="rounded-xl border border-slate-200 px-3 py-2 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">Unduh</a>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
