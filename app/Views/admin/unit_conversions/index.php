<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $conversions
 * @var list<array<string, mixed>> $fgItems
 * @var list<array<string, mixed>> $units
 * @var array<string, string> $filters
 */
$conversions = $conversions ?? [];
$fgItems     = $fgItems ?? [];
$units       = $units ?? [];
$filters     = $filters ?? ['q' => '', 'item_id' => '', 'unit_id' => '', 'status' => ''];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Konversi Satuan Jual (Barang Jadi)</h1>
        <p class="jfn-caption mt-1 mb-0">Atur variasi satuan penjualan per item FG (Pack, Dus, Karton, Pallet) dan faktor konversinya ke satuan dasar (PCS)</p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <?php $currentRole = strtolower(trim((string) session()->get('role_code'))); ?>
        <?php if ($currentRole !== 'sales'): ?>
            <a href="<?= site_url('admin/export/unit_conversions') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
        <?php endif; ?>
        <?php if (in_array($currentRole, ['manager_sales', 'manajemen'], true)): ?>
            <a href="<?= site_url('master/export/unit_conversions/pdf') . ($qs !== '' ? '?' . $qs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> Unduh PDF
            </a>
        <?php endif; ?>
        <?php if ($currentRole === 'admin_master'): ?>
            <a href="<?= site_url('admin/unit-conversions/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> Tambah Konversi
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="jfn-alert jfn-alert-info">
    <i class="bi bi-info-circle-fill me-2"></i>
    Customer dapat memesan dalam aneka rupa kemasan dalam satuan Pack, Dus, Karton, maupun Pallet. Seluruh perhitungan order diskon, produksi (PRO/WO), QC, dan mutasi stok gudang tetap berjalan otomatis dalam satuan dasar (PCS).
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url('admin/unit-conversions') ?>" class="row g-2 mb-3">
        <div class="col-lg-4">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="Cari kode atau nama Barang Jadi...">
        </div>
        <div class="col-lg-3">
            <select name="item_id" class="form-select">
                <option value="">Semua Barang Jadi</option>
                <?php foreach ($fgItems as $fg): ?>
                    <option value="<?= esc((string) $fg['id']) ?>" <?= (string) $fg['id'] === ($filters['item_id'] ?? '') ? 'selected' : '' ?>>
                        <?= esc((string) $fg['code']) ?> &mdash; <?= esc((string) $fg['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2">
            <select name="unit_id" class="form-select">
                <option value="">Semua Satuan</option>
                <?php foreach ($units as $u): ?>
                    <option value="<?= esc((string) $u['id']) ?>" <?= (string) $u['id'] === ($filters['unit_id'] ?? '') ? 'selected' : '' ?>>
                        <?= esc((string) $u['code']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2">
            <select name="status" class="form-select">
                <option value="">Semua Status</option>
                <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Aktif</option>
                <option value="inactive" <?= ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary">Filter</button>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Kode FG</th>
                    <th>Nama Barang Jadi</th>
                    <th>Satuan Jual</th>
                    <th class="jfn-num">Faktor Konversi</th>
                    <th>Satuan Dasar</th>
                    <th>Default Jual</th>
                    <th>Status</th>
                    <?php if ((string) session()->get('role_code') === 'admin_master'): ?>
                        <th class="text-end">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($conversions === []): ?>
                    <tr>
                        <td colspan="8" class="jfn-empty-state">Belum ada data konversi satuan jual sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($conversions as $cv): ?>
                        <?php
                        $isActive  = (bool) ($cv['is_active'] ?? false);
                        $isDefault = (bool) ($cv['is_default_sales'] ?? false);
                        $factorFmt = rtrim(rtrim((string) $cv['conversion_factor'], '0'), '.');
                        ?>
                        <tr>
                            <td><span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $cv['item_code']) ?></span></td>
                            <td class="fw-semibold"><?= esc((string) $cv['item_name']) ?></td>
                            <td><span class="jfn-mono fw-semibold"><?= esc((string) $cv['sales_unit_code']) ?></span></td>
                            <td class="jfn-num jfn-mono fw-semibold"><?= esc($factorFmt) ?></td>
                            <td><?= esc((string) $cv['base_unit_code']) ?></td>
                            <td>
                                <?php if ($isDefault): ?>
                                    <span class="jfn-chip jfn-chip-amber"><i class="bi bi-star-fill me-1"></i>Default SO</span>
                                <?php else: ?>
                                    <span class="text-muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <?php if ((string) session()->get('role_code') === 'admin_master'): ?>
                                <td class="text-end jfn-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <a href="<?= site_url('admin/unit-conversions/' . $cv['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">Ubah</a>
                                        <form method="post" action="<?= site_url('admin/unit-conversions/' . $cv['id'] . '/toggle-status') ?>" class="d-inline js-confirm-form"
                                            data-confirm-title="<?= $isActive ? 'Nonaktifkan Konversi' : 'Aktifkan Konversi' ?>"
                                            data-confirm-msg="Yakin ingin <?= $isActive ? 'menonaktifkan' : 'mengaktifkan' ?> konversi <?= esc((string) $cv['item_code']) ?> (<?= esc((string) $cv['sales_unit_code']) ?>)?">
                                            <?= csrf_field() ?>
                                            <?php if ($isActive): ?>
                                                <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm">Nonaktifkan</button>
                                            <?php else: ?>
                                                <button type="submit" class="btn-jfn-secondary btn-jfn-sm">Aktifkan</button>
                                            <?php endif; ?>
                                        </form>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="jfn-caption mt-3">Menampilkan <?= count($conversions) ?> konversi satuan jual</div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
    document.querySelectorAll('.js-confirm-form').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const ok = await JfnERP.confirm({
                title: form.dataset.confirmTitle,
                message: form.dataset.confirmMsg,
                confirmText: 'Ya, Lanjutkan',
                variant: 'danger'
            });
            if (ok) form.submit();
        });
    });
</script>
<?php $this->endSection(); ?>
