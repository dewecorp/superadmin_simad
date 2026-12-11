<?php $product = $product ?? []; $formId = $formId ?? 'product-form'; ?>
<form id="<?= e($formId) ?>" action="<?= e($action ?? url('/products')) ?>" method="post" class="space-y-4">
    <?= csrf_field() ?>
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="p-name">Nama produk <span class="text-rose-500">*</span></label><input id="p-name" name="name" required value="<?= e($product['name'] ?? old('name')) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="p-slug">Slug <span class="text-rose-500">*</span></label><input id="p-slug" name="slug" required value="<?= e($product['slug'] ?? old('slug')) ?>" placeholder="simad-cloud" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="p-dist">Jenis distribusi</label><select id="p-dist" name="distribution" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="cloud" <?= selected($product['distribution'] ?? '', 'cloud') ?>>Cloud</option><option value="self_hosted" <?= selected($product['distribution'] ?? '', 'self_hosted') ?>>Self-Hosted</option></select></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="p-status">Status</label><select id="p-status" name="status" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><option value="active" <?= selected($product['status'] ?? 'active', 'active') ?>>Aktif</option><option value="inactive" <?= selected($product['status'] ?? '', 'inactive') ?>>Tidak Aktif</option></select></div>
        <div><label class="mb-1.5 block text-xs font-medium text-slate-700" for="p-sort">Urutan</label><input id="p-sort" name="sort_order" type="number" value="<?= e($product['sort_order'] ?? 0) ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"></div>
        <div class="sm:col-span-2"><label class="mb-1.5 block text-xs font-medium text-slate-700" for="p-desc">Deskripsi</label><textarea id="p-desc" name="description" rows="3" class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"><?= e($product['description'] ?? old('description')) ?></textarea></div>
    </div>
</form>
