<?php
use App\Core\Auth;
$canUpdate = Auth::can('customers.update');
$outstanding = array_sum(array_map(static fn ($invoice) => in_array($invoice['status'], ['unpaid', 'waiting_verification'], true) ? (float) $invoice['total_amount'] : 0, $invoices));
$autoModal = ($canUpdate && ($_GET['edit'] ?? '') === '1') ? 'modal-edit-customer' : null;
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
    <div class="flex items-start gap-3">
        <a href="<?= e(url('/customers')) ?>" class="mt-0.5 rounded-xl border border-slate-200 bg-white p-2 text-slate-500 hover:bg-slate-50" title="Kembali"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
        <div class="flex items-start gap-3">
            <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-navy-900 text-sm font-semibold text-white"><?= e(initials($customer['name'])) ?></div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-semibold tracking-tight text-slate-900"><?= e($customer['name']) ?></h1>
                    <?= badge($customer['status']) ?>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-medium text-slate-600"><?= $customer['type'] === 'foundation' ? 'Yayasan' : 'Madrasah' ?></span>
                </div>
                <p class="mt-1 text-xs text-slate-500"><?= e($customer['customer_number']) ?><?= $customer['npsn'] ? ' · NPSN ' . e($customer['npsn']) : '' ?><?= $customer['level'] ? ' · ' . e($customer['level']) : '' ?></p>
            </div>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?php if ($canUpdate): ?>
            <a href="<?= e(url('/customers/' . $customer['id'] . '?edit=1')) ?>" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"><i data-lucide="pencil" class="mr-1 inline h-3.5 w-3.5"></i>Edit</a>
            <form action="<?= e(url('/customers/' . $customer['id'] . '/toggle')) ?>" method="post" data-confirm="<?= $customer['status'] === 'active' ? 'Nonaktifkan pelanggan ini? Lisensi dan layanan tidak dihapus.' : 'Aktifkan kembali pelanggan ini?' ?>" data-confirm-title="Ubah Status Pelanggan">
                <?= csrf_field() ?>
                <button class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium <?= $customer['status'] === 'active' ? 'text-amber-700' : 'text-emerald-700' ?> hover:bg-slate-50"><?= $customer['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan' ?></button>
            </form>
        <?php endif; ?>
        <?php if (Auth::can('licenses.manage')): ?>
            <a href="<?= e(url('/licenses?customer_id=' . $customer['id'])) ?>" class="rounded-xl bg-navy-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-navy-800"><i data-lucide="key-round" class="mr-1 inline h-3.5 w-3.5"></i>Lisensi</a>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">Lisensi</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= count(array_filter($licenses, static fn ($l) => in_array($l['status'], ['active', 'renewal_due', 'grace'], true))) ?></p><p class="text-[10px] text-slate-400"><?= count($licenses) ?> total</p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">Langganan</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= count(array_filter($subscriptions, static fn ($s) => $s['status'] === 'active')) ?></p><p class="text-[10px] text-slate-400"><?= count($subscriptions) ?> total</p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">Piutang</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= money($outstanding) ?></p><p class="text-[10px] text-slate-400"><?= count(array_filter($invoices, static fn ($i) => in_array($i['status'], ['unpaid', 'waiting_verification'], true))) ?> invoice terbuka</p></div>
    <div class="rounded-2xl border border-slate-200 bg-sky-50/60 p-4 shadow-card"><p class="text-[10px] font-medium uppercase tracking-wide text-slate-500">Bergabung</p><p class="mt-1.5 text-xl font-semibold text-slate-900"><?= e(date_id($customer['joined_at'], 'd M Y')) ?></p><p class="text-[10px] text-slate-400">Sumber: <?= e($customer['source'] ?: '—') ?></p></div>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Kontak & Identitas</h2>
        <dl class="mt-4 space-y-3 text-xs">
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Penanggung jawab</dt><dd class="text-right font-medium text-slate-700"><?= e($customer['head_name'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">WhatsApp</dt><dd class="text-right text-slate-700"><?= e($customer['phone'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Email</dt><dd class="truncate text-right text-slate-700"><?= e($customer['email'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Alamat</dt><dd class="max-w-[60%] text-right text-slate-700"><?= nl2br(e($customer['address'] ?: '—')) ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Kecamatan</dt><dd class="text-right text-slate-700"><?= e($customer['district'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Kabupaten/Kota</dt><dd class="text-right text-slate-700"><?= e($customer['regency'] ?: '—') ?></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-400">Provinsi</dt><dd class="text-right text-slate-700"><?= e($customer['province'] ?: '—') ?></dd></div>
        </dl>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900"><?= $customer['type'] === 'foundation' ? 'Yayasan' : 'Afiliasi Madrasah' ?></h2>
        <?php if ($customer['type'] === 'foundation' && $foundation): ?>
            <dl class="mt-4 space-y-3 text-xs">
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Nomor identitas</dt><dd class="text-right text-slate-700"><?= e($foundation['legal_number'] ?: '—') ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Ketua</dt><dd class="text-right text-slate-700"><?= e($foundation['leader_name'] ?: '—') ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Madrasah dinaungi</dt><dd class="text-right font-medium text-slate-700"><?= count($foundationMembers) ?></dd></div>
            </dl>
            <a href="<?= e(url('/foundations/' . $foundation['id'])) ?>" class="mt-4 inline-flex text-xs font-medium text-navy-700 hover:underline">Kelola yayasan <i data-lucide="arrow-right" class="ml-1 h-3.5 w-3.5"></i></a>
        <?php elseif ($customer['type'] === 'institution'): ?>
            <dl class="mt-4 space-y-3 text-xs">
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Status afiliasi</dt><dd class="text-right text-slate-700"><?= $institution && $institution['foundation_id'] ? 'Bergabung yayasan' : 'Madrasah mandiri' ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">Yayasan</dt><dd class="text-right text-slate-700"><?= e($foundation['name'] ?? '—') ?></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-400">NPSN</dt><dd class="text-right text-slate-700"><?= e($institution['npsn'] ?? '—') ?></dd></div>
            </dl>
            <?php if ($foundation): ?>
                <a href="<?= e(url('/foundations/' . $foundation['id'])) ?>" class="mt-4 inline-flex text-xs font-medium text-navy-700 hover:underline">Lihat yayasan <i data-lucide="arrow-right" class="ml-1 h-3.5 w-3.5"></i></a>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($customer['internal_notes'])): ?>
            <div class="mt-4 rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800"><span class="font-semibold">Catatan internal:</span> <?= nl2br(e($customer['internal_notes'])) ?></div>
        <?php endif; ?>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
        <h2 class="text-sm font-semibold text-slate-900">Instalasi</h2>
        <?php if (empty($installations)): ?>
            <p class="mt-4 rounded-xl bg-slate-50 p-4 text-xs text-slate-500">Belum ada instalasi terdaftar.</p>
        <?php else: ?>
            <div class="mt-3 space-y-2">
                <?php foreach ($installations as $installation): ?>
                <a href="<?= e(url('/monitoring/' . $installation['id'])) ?>" class="block rounded-xl border border-slate-100 p-3 hover:border-slate-200 hover:bg-slate-50">
                    <div class="flex items-center justify-between gap-2"><p class="text-xs font-medium text-slate-800"><?= e($installation['name']) ?></p><?= badge($installation['status']) ?></div>
                    <p class="mt-1 truncate text-[10px] text-slate-400"><?= e($installation['domain']) ?> · v<?= e($installation['app_version'] ?: '—') ?> · <?= e(ago($installation['last_seen_at'])) ?></p>
                </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($customer['type'] === 'foundation' && !empty($foundationMembers)): ?>
            <div class="mt-4 border-t border-slate-100 pt-4">
                <p class="text-[11px] font-semibold text-slate-700">Madrasah dinaungi</p>
                <ul class="mt-2 space-y-1.5">
                    <?php foreach ($foundationMembers as $member): ?>
                        <li class="flex items-center justify-between text-[11px]"><a href="<?= e(url('/customers/' . $member['customer_id'])) ?>" class="truncate text-navy-700 hover:underline"><?= e($member['name']) ?></a><span class="text-slate-400"><?= e($member['level'] ?: '') ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card" data-tabs>
    <div class="flex gap-1 overflow-x-auto border-b border-slate-100 px-3 pt-3">
        <?php
        $tabs = [
            'licenses' => 'Lisensi (' . count($licenses) . ')',
            'subscriptions' => 'Langganan (' . count($subscriptions) . ')',
            'invoices' => 'Invoice (' . count($invoices) . ')',
            'payments' => 'Pembayaran (' . count($payments) . ')',
            'tickets' => 'Tiket (' . count($tickets) . ')',
            'features' => 'Custom (' . count($features) . ')',
            'activity' => 'Aktivitas',
        ];
        foreach ($tabs as $key => $label): ?>
            <button type="button" data-tab="<?= e($key) ?>" class="whitespace-nowrap rounded-t-lg px-3.5 py-2.5 text-[11px] font-medium <?= $key === 'licenses' ? 'border-b-2 border-navy-900 text-navy-900' : 'text-slate-500 hover:text-slate-800' ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
    </div>

    <div data-panel="licenses" class="p-4">
        <?php if (empty($licenses)): ?><p class="py-4 text-center text-xs text-slate-400">Belum ada lisensi.</p><?php else: ?>
        <div class="overflow-x-auto"><table class="w-full min-w-[650px] text-left text-xs"><thead class="text-[10px] uppercase text-slate-400"><tr><th class="w-10 pb-2">No</th><th class="pb-2">Nomor</th><th class="pb-2">Paket</th><th class="pb-2">Domain</th><th class="pb-2">Berakhir</th><th class="pb-2">Status</th><th class="pb-2"></th></tr></thead><tbody class="divide-y divide-slate-50">
            <?php foreach ($licenses as $index => $license): ?><tr><td class="py-2.5 text-slate-400"><?= $index + 1 ?></td><td class="py-2.5 font-medium text-slate-700"><?= e($license['license_number']) ?></td><td class="py-2.5 text-slate-500"><?= e($license['package_name']) ?></td><td class="py-2.5 text-slate-500"><?= e($license['domain']) ?></td><td class="py-2.5 text-slate-500"><?= e(date_id($license['ends_at'])) ?></td><td class="py-2.5"><?= badge($license['status']) ?></td><td class="py-2.5 text-right"><a href="<?= e(url('/licenses/' . $license['id'])) ?>" class="text-navy-700 hover:underline">Detail</a></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div>

    <div data-panel="subscriptions" class="hidden p-4">
        <?php if (empty($subscriptions)): ?><p class="py-4 text-center text-xs text-slate-400">Belum ada langganan.</p><?php else: ?>
        <div class="overflow-x-auto"><table class="w-full min-w-[650px] text-left text-xs"><thead class="text-[10px] uppercase text-slate-400"><tr><th class="w-10 pb-2">No</th><th class="pb-2">Nomor</th><th class="pb-2">Paket</th><th class="pb-2">Periode</th><th class="pb-2">Nilai</th><th class="pb-2">Status</th></tr></thead><tbody class="divide-y divide-slate-50">
            <?php foreach ($subscriptions as $index => $subscription): ?><tr><td class="py-2.5 text-slate-400"><?= $index + 1 ?></td><td class="py-2.5 font-medium text-slate-700"><?= e($subscription['subscription_number']) ?></td><td class="py-2.5 text-slate-500"><?= e($subscription['package_name']) ?></td><td class="py-2.5 text-slate-500"><?= e(date_id($subscription['starts_at'])) ?> – <?= e(date_id($subscription['ends_at'])) ?></td><td class="py-2.5 text-slate-500"><?= money($subscription['total_amount']) ?></td><td class="py-2.5"><?= badge($subscription['status']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div>

    <div data-panel="invoices" class="hidden p-4">
        <?php if (empty($invoices)): ?><p class="py-4 text-center text-xs text-slate-400">Belum ada invoice.</p><?php else: ?>
        <div class="overflow-x-auto"><table class="w-full min-w-[650px] text-left text-xs"><thead class="text-[10px] uppercase text-slate-400"><tr><th class="w-10 pb-2">No</th><th class="pb-2">Invoice</th><th class="pb-2">Terbit</th><th class="pb-2">Jatuh Tempo</th><th class="pb-2">Total</th><th class="pb-2">Status</th></tr></thead><tbody class="divide-y divide-slate-50">
            <?php foreach ($invoices as $index => $invoice): ?><tr><td class="py-2.5 text-slate-400"><?= $index + 1 ?></td><td class="py-2.5"><a href="<?= e(url('/finance/invoices/' . $invoice['id'])) ?>" class="font-medium text-navy-700 hover:underline"><?= e($invoice['invoice_number']) ?></a></td><td class="py-2.5 text-slate-500"><?= e(date_id($invoice['issue_date'])) ?></td><td class="py-2.5 text-slate-500"><?= e(date_id($invoice['due_date'])) ?></td><td class="py-2.5 text-slate-500"><?= money($invoice['total_amount']) ?></td><td class="py-2.5"><?= badge($invoice['status']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div>

    <div data-panel="payments" class="hidden p-4">
        <?php if (empty($payments)): ?><p class="py-4 text-center text-xs text-slate-400">Belum ada pembayaran.</p><?php else: ?>
        <div class="overflow-x-auto"><table class="w-full min-w-[650px] text-left text-xs"><thead class="text-[10px] uppercase text-slate-400"><tr><th class="w-10 pb-2">No</th><th class="pb-2">Nomor</th><th class="pb-2">Invoice</th><th class="pb-2">Tanggal</th><th class="pb-2">Jumlah</th><th class="pb-2">Status</th></tr></thead><tbody class="divide-y divide-slate-50">
            <?php foreach ($payments as $index => $payment): ?><tr><td class="py-2.5 text-slate-400"><?= $index + 1 ?></td><td class="py-2.5 font-medium text-slate-700"><?= e($payment['payment_number']) ?></td><td class="py-2.5 text-slate-500"><?= e($payment['invoice_number']) ?></td><td class="py-2.5 text-slate-500"><?= e(date_id($payment['paid_at'])) ?></td><td class="py-2.5 text-slate-500"><?= money($payment['amount']) ?></td><td class="py-2.5"><?= badge($payment['status']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div>

    <div data-panel="tickets" class="hidden p-4">
        <?php if (empty($tickets)): ?><p class="py-4 text-center text-xs text-slate-400">Belum ada tiket.</p><?php else: ?>
        <div class="divide-y divide-slate-50">
            <?php foreach ($tickets as $ticket): ?><a href="<?= e(url('/support/tickets/' . $ticket['id'])) ?>" class="flex items-center justify-between gap-3 py-2.5"><div class="min-w-0"><p class="truncate text-xs font-medium text-slate-700"><?= e($ticket['subject']) ?></p><p class="text-[10px] text-slate-400"><?= e($ticket['ticket_number']) ?> · <?= e(ago($ticket['created_at'])) ?></p></div><?= badge($ticket['status']) ?></a><?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div data-panel="features" class="hidden p-4">
        <?php if (empty($features)): ?><p class="py-4 text-center text-xs text-slate-400">Belum ada permintaan custom.</p><?php else: ?>
        <div class="divide-y divide-slate-50">
            <?php foreach ($features as $feature): ?><a href="<?= e(url('/features/' . $feature['id'])) ?>" class="flex items-center justify-between gap-3 py-2.5"><div class="min-w-0"><p class="truncate text-xs font-medium text-slate-700"><?= e($feature['title']) ?></p><p class="text-[10px] text-slate-400"><?= e($feature['request_number']) ?> · <?= e(ago($feature['created_at'])) ?></p></div><?= badge($feature['status']) ?></a><?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div data-panel="activity" class="hidden p-4">
        <?php if (empty($audit)): ?><p class="py-4 text-center text-xs text-slate-400">Belum ada aktivitas tercatat.</p><?php else: ?>
        <ol class="relative space-y-4 border-l border-slate-200 pl-4">
            <?php foreach ($audit as $log): ?>
            <li class="relative">
                <span class="absolute -left-[21px] top-1 h-2.5 w-2.5 rounded-full border-2 border-white bg-navy-700"></span>
                <p class="text-xs font-medium text-slate-700"><?= e($log['description'] ?: $log['action']) ?></p>
                <p class="text-[10px] text-slate-400"><?= e($log['actor_name'] ?: 'Sistem') ?> · <?= e(datetime_id($log['created_at'])) ?></p>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </div>
</section>

<?php if ($canUpdate): ?>
<?= component('modal', [
    'id' => 'modal-edit-customer',
    'title' => 'Edit Pelanggan',
    'description' => $customer['customer_number'],
    'size' => 'max-w-3xl',
    'content' => App\Core\View::capture('customers/_form', [
        'customer' => $customer,
        'institution' => $institution,
        'foundation' => $foundation,
        'foundations' => $foundations,
        'isEdit' => true,
        'action' => url('/customers/' . $customer['id'] . '/update'),
        'formId' => 'customer-form-edit',
        'simadProfile' => $simadProfile ?? null,
    ]),
    'footer' => '<button type="button" data-modal-close class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600">Batal</button><button type="submit" form="customer-form-edit" class="rounded-xl bg-navy-900 px-4 py-2 text-xs font-semibold text-white">Simpan perubahan</button>',
]) ?>
<?php endif; ?>
