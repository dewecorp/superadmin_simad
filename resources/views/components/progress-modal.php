<?php /* Modal progres proses rilis. Dipakai oleh form[data-progress-form]. */ ?>
<div id="release-progress-modal" data-progress-modal data-progress-url="<?= e(url('/updates/progress/__OP__')) ?>" class="fixed inset-0 z-[70] hidden items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="release-progress-title">
    <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div class="px-5 py-5">
            <div class="flex items-start gap-3.5">
                <div class="relative grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-navy-900 text-white">
                    <span data-progress-loader class="block h-5 w-5 animate-spin rounded-full border-2 border-white/25 border-t-white"></span>
                    <span data-progress-success class="hidden h-5 w-5">
                        <i data-lucide="check" class="h-5 w-5 text-emerald-300"></i>
                    </span>
                    <span data-progress-error class="hidden h-5 w-5">
                        <i data-lucide="alert-triangle" class="h-5 w-5 text-rose-300"></i>
                    </span>
                </div>
                <div class="min-w-0 flex-1">
                    <h2 id="release-progress-title" data-progress-title class="text-base font-semibold text-slate-900">Memproses</h2>
                    <p data-progress-description class="mt-0.5 text-xs leading-relaxed text-slate-500"></p>
                </div>
            </div>

            <div class="mt-5">
                <div class="flex items-center justify-between gap-3 text-[11px]">
                    <p data-progress-label class="min-w-0 flex-1 truncate font-medium text-slate-600">Menyiapkan proses...</p>
                    <span data-progress-percent class="font-mono font-semibold text-navy-700">0%</span>
                </div>
                <div class="mt-2 h-2.5 w-full overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-progress-track>
                    <div data-progress-bar class="h-full w-0 rounded-full bg-gradient-to-r from-emerald-500 to-emerald-600 transition-all duration-300 ease-out"></div>
                </div>
                <p data-progress-note class="mt-3 text-[10px] leading-relaxed text-slate-400">Jangan tutup halaman ini. Proses dapat berlangsung beberapa saat.</p>
            </div>
        </div>
        <div data-progress-footer class="hidden items-center justify-end border-t border-slate-100 bg-slate-50 px-5 py-3">
            <button type="button" data-progress-close class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Tutup</button>
        </div>
    </div>
</div>
