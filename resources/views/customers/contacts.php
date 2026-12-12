<?= component('page-header', ['title' => 'Kontak Pelanggan', 'subtitle' => 'Daftar penanggung jawab dan kanal komunikasi pelanggan.', 'actions' => '<a href="' . e(url('/customers')) . '" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Semua pelanggan</a>']) ?>

<form action="<?= e(url('/customers/contacts')) ?>" method="get" class="mb-4 flex gap-2">
    <div class="relative flex-1">
        <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama, penanggung jawab, WhatsApp, email..." class="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-9 pr-3 text-xs outline-none focus:border-navy-600">
    </div>
    <button class="rounded-xl bg-navy-900 px-4 py-2.5 text-xs font-semibold text-white">Cari</button>
</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-card">
    <div class="border-b border-slate-100 px-4 py-3"><p class="text-xs font-medium text-slate-600"><?= count($customers) ?> kontak</p></div>
    <?php if (empty($customers)): ?>
        <?= component('empty-state', ['icon' => 'contact-round', 'title' => 'Kontak tidak ditemukan', 'message' => 'Ubah kata kunci atau tambahkan pelanggan baru.']) ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[750px] text-left text-xs">
            <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] uppercase tracking-wide text-slate-500"><tr><th class="w-12 px-4 py-3">No</th><th class="px-4 py-3">Lembaga</th><th class="px-4 py-3">Penanggung jawab</th><th class="px-4 py-3">WhatsApp</th><th class="px-4 py-3">Email</th><th class="px-4 py-3">Status</th></tr></thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($customers as $index => $customer): ?>
                <tr class="hover:bg-slate-50/60">
                    <td class="px-4 py-3 text-slate-400"><?= $index + 1 ?></td>
                    <td class="px-4 py-3"><a href="<?= e(url('/customers/' . $customer['id'])) ?>" class="font-medium text-slate-800 hover:text-navy-700"><?= e($customer['name']) ?></a><p class="text-[10px] text-slate-400"><?= e($customer['customer_number']) ?> · <?= $customer['type'] === 'foundation' ? 'Yayasan' : 'Madrasah' ?></p></td>
                    <td class="px-4 py-3 text-slate-600"><?= e($customer['head_name'] ?: '—') ?></td>
                    <td class="px-4 py-3"><?php if ($customer['phone']): ?><a href="https://wa.me/<?= e(preg_replace('/\D+/', '', $customer['phone'])) ?>" target="_blank" rel="noopener noreferrer" class="text-emerald-700 hover:underline"><?= e($customer['phone']) ?></a><?php else: ?>—<?php endif; ?></td>
                    <td class="px-4 py-3"><?php if ($customer['email']): ?><a href="mailto:<?= e($customer['email']) ?>" class="text-navy-700 hover:underline"><?= e($customer['email']) ?></a><?php else: ?>—<?php endif; ?></td>
                    <td class="px-4 py-3"><?= badge($customer['status']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
