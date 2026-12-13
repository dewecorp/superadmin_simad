<?php
use App\Core\Auth;
$canManage = Auth::can('features.manage');
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
    <div class="flex items-start gap-3">
        <a href="<?= e(url('/features')) ?>" class="mt-0.5 rounded-xl border border-slate-200 bg-white p-2 text-slate-500 hover:bg-slate-50"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
        <div class="flex items-start gap-3">
            <div class="grid h-12 w-12 place-items-center rounded-2xl bg-navy-900 text-white"><i data-lucide="lightbulb" class="h-6 w-6"></i></div>
            <div>
                <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-semibold tracking-tight text-slate-900"><?= e($request['request_number']) ?></h1><?= badge($request['status']) ?><?= badge($request['urgency']) ?></div>
                <p class="mt-1 text-xs text-slate-500"><?= e($request['title']) ?></p>
            </div>
        </div>
    </div>
    <?php if ($canManage): ?><button type="button" data-modal-open="modal-update-feature" class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white hover:bg-navy-800">Kelola permintaan</button><?php endif; ?>
</div>

<div class="grid gap-5 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card lg:col-span-2">
        <h2 class="text-sm font-semibold text-slate-900">Permintaan</h2>
        <div class="mt-4 whitespace-pre-line text-xs leading-relaxed text-slate-600"><?= e($request['description']) ?></div>
        <?php if ($request['reason']): ?>
            <h3 class="mt-5 text-xs font-semibold text-slate-700">Alasan kebutuhan</h3>
            <div class="mt-2 whitespace-pre-line rounded-xl bg-slate-50 p-3 text-[11px] leading-relaxed text-slate-600"><?= e($request['reason']) ?></div>
        <?php endif; ?>
        <?php if ($request['developer_notes']): ?>
            <h3 class="mt-5 text-xs font-semibold text-slate-700">Catatan pengembang</h3>
            <div class="mt-2 whitespace-pre-line rounded-xl bg-emerald-50 p-3 text-[11px] leading-relaxed text-emerald-800"><?= e($request['developer_notes']) ?></div>
        <?php endif; ?>
    </section>

    <div class="space-y-5">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
            <h2 class="text-sm font-semibold text-slate-900">Ringkasan</h2>
            <dl class="mt-4 space-y-3 text-xs">
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Pelanggan</dt><dd class="text-right font-medium text-slate-700"><a href="<?= e(url('/customers/' . $request['customer_id'])) ?>" class="hover:text-navy-700"><?= e($request['customer_name']) ?></a></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Nomor pelanggan</dt><dd class="text-right text-slate-600"><?= e($request['customer_number']) ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Modul</dt><dd class="text-right text-slate-600"><?= e($request['module'] ?: '—') ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">PIC</dt><dd class="text-right text-slate-600"><?= e($request['assignee_name'] ?: 'Belum') ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Estimasi</dt><dd class="text-right text-slate-600"><?= e($request['estimate_date'] ? date_id($request['estimate_date']) : '—') ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Penawaran</dt><dd class="text-right text-slate-600"><?= $request['quoted_amount'] !== null ? money($request['quoted_amount']) : '—' ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Status penawaran</dt><dd class="text-right text-slate-600"><?= e(ucfirst($request['quote_status'])) ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Diajukan</dt><dd class="text-right text-slate-600"><?= e(datetime_id($request['created_at'])) ?></dd></div>
            </dl>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
            <h2 class="text-sm font-semibold text-slate-900">Riwayat</h2>
            <?php if (empty($history)): ?><p class="mt-3 text-xs text-slate-400">Belum ada riwayat.</p><?php else: ?>
            <ul class="mt-3 space-y-3">
                <?php foreach ($history as $row): ?>
                <li class="flex gap-2.5">
                    <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-accent-500"></span>
                    <div>
                        <p class="text-[11px] font-medium text-slate-700"><?= e($row['status'] ? status_label($row['status']) : 'Catatan') ?></p>
                        <p class="text-[10px] text-slate-400"><?= e(datetime_id($row['created_at'])) ?><?= $row['admin_name'] ? ' · ' . e($row['admin_name']) : '' ?></p>
                        <?php if ($row['note']): ?><p class="text-[10px] text-slate-500"><?= e($row['note']) ?></p><?php endif; ?>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
    </div>
</div>

<section class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h2 class="text-sm font-semibold text-slate-900">Fitur Khusus Pelanggan</h2>
            <p class="mt-1 max-w-2xl text-[11px] leading-relaxed text-slate-500">Fitur hasil pengembangan diberikan hanya kepada lisensi pelanggan yang mengajukan. Fitur tidak dimasukkan ke paket, sehingga pelanggan lain tidak mendapatkannya. Pemberian tetap berlaku saat pelanggan berganti paket.</p>
        </div>
        <?php if ($targetLicense): ?><a href="<?= e(url('/licenses/' . $targetLicense['id'])) ?>" class="shrink-0 rounded-xl border border-slate-200 px-3 py-2 text-[11px] font-medium text-slate-700 hover:bg-slate-50">Buka lisensi</a><?php endif; ?>
    </div>

    <?php if (!$targetLicense): ?>
    <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-[11px] text-amber-800">Pelanggan ini belum memiliki lisensi. Terbitkan lisensi terlebih dahulu agar fitur khusus dapat diberikan.</p>
    <?php else: ?>
    <div class="mt-4 grid gap-2 rounded-xl bg-slate-50 p-3 text-[11px] text-slate-600 sm:grid-cols-3">
        <div><span class="text-slate-400">Lisensi</span><p class="font-medium text-slate-800"><?= e($targetLicense['license_number']) ?></p></div>
        <div><span class="text-slate-400">Paket saat ini</span><p class="font-medium text-slate-800"><?= e($targetLicense['package_name'] ?? '—') ?></p></div>
        <div><span class="text-slate-400">Status</span><p class="font-medium text-slate-800"><?= e(status_label($targetLicense['status'])) ?></p></div>
    </div>

    <div class="mt-4">
        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Fitur khusus aktif (<?= count($grants) ?>)</p>
        <?php if (empty($grants)): ?>
        <p class="mt-2 rounded-xl border border-dashed border-slate-200 bg-slate-50 p-3 text-[11px] text-slate-500">Belum ada fitur khusus yang diberikan kepada pelanggan ini.</p>
        <?php else: ?>
        <ul class="mt-2 divide-y divide-slate-100 rounded-xl border border-slate-200">
            <?php foreach ($grants as $grant): ?>
            <li class="flex items-center justify-between gap-3 px-3 py-2.5">
                <div class="min-w-0">
                    <p class="truncate text-[11px] font-medium text-slate-700"><?= e($grant['name']) ?></p>
                    <p class="text-[10px] text-slate-400"><code><?= e($grant['code']) ?></code><?= $grant['module'] ? ' · ' . e($grant['module']) : '' ?> · sejak <?= e(date_id($grant['granted_at'] ?: $grant['created_at'])) ?></p>
                </div>
                <?php if ($canManage): ?>
                <form action="<?= e(url('/licenses/' . $targetLicense['id'] . '/features/' . $grant['id'] . '/revoke')) ?>" method="post" data-confirm="Cabut fitur ini dari lisensi pelanggan? Fitur berhenti berlaku untuk SIMAD pelanggan ini." data-confirm-title="Cabut Fitur Khusus">
                    <?= csrf_field() ?><button class="rounded-lg px-2.5 py-1.5 text-[10px] font-medium text-rose-600 hover:bg-rose-50">Cabut</button>
                </form>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>

    <?php if ($canManage): ?>
    <form action="<?= e(url('/features/' . $request['id'] . '/grant')) ?>" method="post" class="mt-4 grid gap-3 rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
        <?= csrf_field() ?>
        <div>
            <label for="grant-feature" class="mb-1.5 block text-[11px] font-medium text-slate-700">Fitur hasil pengembangan</label>
            <select id="grant-feature" name="feature_id" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-[11px]">
                <option value="">Pilih fitur aktif</option>
                <?php
                $newFeatures = array_values(array_filter($availableFeatures, static fn ($f) => !empty($f['is_new'])));
                $otherFeatures = array_values(array_filter($availableFeatures, static fn ($f) => empty($f['is_new'])));
                ?>
                <?php if ($newFeatures): ?>
                <optgroup label="Fitur BARU"><?php foreach ($newFeatures as $feature): ?>
                    <option value="<?= (int) $feature['id'] ?>">BARU · <?= e($feature['name']) ?> · <?= e($feature['code']) ?></option>
                <?php endforeach; ?></optgroup>
                <?php endif; ?>
                <?php if ($otherFeatures): ?>
                <optgroup label="Fitur lain">
                    <?php foreach ($otherFeatures as $feature): ?>
                    <option value="<?= (int) $feature['id'] ?>"><?= e($feature['name']) ?> · <?= e($feature['code']) ?><?= !empty($feature['in_package']) ? ' · sudah ada di paket' : ' · belum ada di paket' ?></option>
                    <?php endforeach; ?>
                </optgroup>
                <?php endif; ?>
            </select>
            <?php if (!empty($availableFeatures)): ?><p class="mt-1 text-[10px] text-slate-500"><span class="font-semibold text-emerald-700">BARU</span> = fitur muncul setelah permintaan ini dibuat atau belum masuk paket mana pun. Label <span class="font-medium">sudah ada di paket</span> berarti fitur sudah tersedia pada paket pelanggan saat ini.</p><?php endif; ?>
            <?php if (empty($availableFeatures)): ?><p class="mt-1 text-[10px] text-amber-700">Tidak ada fitur aktif yang belum diberikan. Aktifkan fitur baru di <a href="<?= e(url('/feature-registry')) ?>" class="font-semibold hover:underline">Katalog Fitur</a> setelah manifest SIMAD disinkronkan.</p><?php endif; ?>
        </div>
        <div>
            <label for="grant-notes" class="mb-1.5 block text-[11px] font-medium text-slate-700">Catatan (opsional)</label>
            <input id="grant-notes" name="notes" maxlength="255" placeholder="Kesepakatan, invoice, atau ruang lingkup" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-[11px]">
        </div>
        <button class="rounded-xl bg-emerald-700 px-4 py-2 text-[11px] font-semibold text-white hover:bg-emerald-800" <?= empty($availableFeatures) ? 'disabled' : '' ?>>Berikan ke pelanggan ini</button>
    </form>
    <p class="mt-2 text-[10px] text-slate-400">Fitur hanya muncul di SIMAD pelanggan ini setelah instalasi menarik konfigurasi bertanda tangan berikutnya. Fitur tidak perlu dicentang di paket mana pun.</p>
    <?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($canManage): ?>
<?= component('modal', [
    'id' => 'modal-update-feature',
    'title' => 'Kelola Permintaan Fitur',
    'description' => $request['request_number'],
    'size' => 'max-w-2xl',
    'content' => '<form id="form-update-feature" action="' . e(url('/features/' . $request['id'] . '/update')) . '" method="post" class="space-y-4">' . csrf_field()
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="feature-status" class="mb-1.5 block text-xs font-medium text-slate-700">Status</label><select id="feature-status" name="status" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">'
        . implode('', array_map(static fn ($key) => '<option value="' . $key . '" ' . selected($request['status'], $key) . '>' . status_label($key) . '</option>', $statuses)) . '</select></div>'
        . '<div><label for="feature-urgency2" class="mb-1.5 block text-xs font-medium text-slate-700">Urgensi</label><select id="feature-urgency2" name="urgency" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">'
        . implode('', array_map(static fn ($key) => '<option value="' . $key . '" ' . selected($request['urgency'], $key) . '>' . ucfirst($key) . '</option>', ['low', 'normal', 'high', 'urgent'])) . '</select></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="feature-assignee" class="mb-1.5 block text-xs font-medium text-slate-700">PIC</label><select id="feature-assignee" name="assigned_to" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="">Belum ditugaskan</option>'
        . implode('', array_map(static fn ($admin) => '<option value="' . (int) $admin['id'] . '" ' . selected($request['assigned_to'], $admin['id']) . '>' . e($admin['name']) . '</option>', $admins)) . '</select></div>'
        . '<div><label for="feature-estimate" class="mb-1.5 block text-xs font-medium text-slate-700">Estimasi selesai</label><input id="feature-estimate" name="estimate_date" type="date" value="' . e($request['estimate_date']) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></div>'
        . '<div class="grid gap-4 sm:grid-cols-2"><div><label for="feature-quote2" class="mb-1.5 block text-xs font-medium text-slate-700">Penawaran</label><input id="feature-quote2" name="quoted_amount" type="number" min="0" step="1" value="' . e((string) ($request['quoted_amount'] ?? '')) . '" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>'
        . '<div><label for="feature-quote-status" class="mb-1.5 block text-xs font-medium text-slate-700">Status penawaran</label><select id="feature-quote-status" name="quote_status" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">'
        . implode('', array_map(static fn ($key) => '<option value="' . $key . '" ' . selected($request['quote_status'], $key) . '>' . ucfirst($key) . '</option>', ['none', 'pending', 'approved', 'rejected'])) . '</select></div></div>'
        . '<div><label for="feature-devnotes" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan pengembang</label><textarea id="feature-devnotes" name="developer_notes" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm">' . e($request['developer_notes']) . '</textarea></div>'
        . '<div><label for="feature-note" class="mb-1.5 block text-xs font-medium text-slate-700">Catatan perubahan</label><input id="feature-note" name="note" maxlength="255" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div></form>',
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="form-update-feature" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan perubahan</button>',
]) ?>
<?php endif; ?>
