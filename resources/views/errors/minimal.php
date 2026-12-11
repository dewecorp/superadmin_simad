<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Error <?= (int) ($status ?? 500) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="grid min-h-screen place-items-center bg-slate-50 px-6">
    <div class="max-w-md text-center">
        <p class="text-xs font-semibold uppercase tracking-widest text-slate-400">Error <?= (int) ($status ?? 500) ?></p>
        <h1 class="mt-3 text-2xl font-semibold text-slate-900"><?= (int) ($status ?? 500) === 404 ? 'Halaman tidak ditemukan' : 'Terjadi kesalahan' ?></h1>
        <p class="mt-2 text-sm text-slate-500"><?= e((!empty($debug) && isset($exception)) ? $exception->getMessage() : ($message ?? 'Permintaan tidak dapat diproses.')) ?></p>
        <?php if (!empty($debug) && isset($exception)): ?>
            <pre class="mt-5 max-h-64 overflow-auto rounded-xl bg-slate-900 p-4 text-left text-[11px] text-slate-300"><?= e($exception->getTraceAsString()) ?></pre>
        <?php endif; ?>
        <a href="<?= e(url('/login')) ?>" class="mt-6 inline-flex rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-semibold text-white">Ke halaman masuk</a>
    </div>
</body>
</html>
