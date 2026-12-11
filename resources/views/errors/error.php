<div class="mx-auto max-w-2xl py-12 text-center">
    <div class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-rose-50 text-rose-600">
        <i data-lucide="<?= (int) ($status ?? 500) === 403 ? 'shield-x' : 'triangle-alert' ?>" class="h-7 w-7"></i>
    </div>
    <p class="mt-5 text-xs font-semibold uppercase tracking-widest text-slate-400">Error <?= (int) ($status ?? 500) ?></p>
    <h1 class="mt-2 text-2xl font-semibold text-slate-900">
        <?= (int) ($status ?? 500) === 403 ? 'Akses ditolak' : ((int) ($status ?? 500) === 404 ? 'Halaman tidak ditemukan' : 'Terjadi kesalahan') ?>
    </h1>
    <p class="mx-auto mt-3 max-w-md text-sm text-slate-500"><?= e($message ?? 'Permintaan tidak dapat diproses.') ?></p>
    <?php if (!empty($debug) && isset($exception)): ?>
        <div class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-slate-900 p-4 text-left">
            <p class="text-xs font-semibold text-rose-300"><?= e(get_class($exception)) ?> · <?= e(basename($exception->getFile())) ?>:<?= (int) $exception->getLine() ?></p>
            <pre class="mt-2 max-h-80 overflow-auto whitespace-pre-wrap text-[11px] leading-relaxed text-slate-300"><?= e($exception->getTraceAsString()) ?></pre>
        </div>
    <?php endif; ?>
    <div class="mt-8 flex items-center justify-center gap-3">
        <a href="<?= e(url('/dashboard')) ?>" class="rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Kembali ke dashboard</a>
        <button type="button" onclick="history.back()" class="rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Halaman sebelumnya</button>
    </div>
</div>
