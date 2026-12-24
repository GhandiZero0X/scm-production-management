<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $items
 * @var array<string, int> $stats
 * @var list<array<string, mixed>> $units
 * @var array<string, string> $filters
 */
$items   = $items ?? [];
$stats   = $stats ?? ['all' => 0, 'FG' => 0, 'RM' => 0, 'QC_CONSUMABLE' => 0, 'JASA' => 0];
$units   = $units ?? [];
$filters = $filters ?? ['q' => '', 'item_type' => '', 'unit_id' => '', 'status' => ''];

$typeLabels = [
    'FG'            => ['Barang Jadi', 'jfn-chip-green'],
    'RM'            => ['Bahan Baku', 'jfn-chip-amber'],
    'QC_CONSUMABLE' => ['Perlengkapan QC', 'jfn-chip-blue'],
    'JASA'          => ['JASA (Non-Inventori)', 'jfn-chip-bluegray'],
];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Master Item</h1>
        <p class="jfn-caption mt-1 mb-0">Daftar identitas terpadu untuk Barang Jadi (FG), Bahan Baku (RM), Utilitas (JASA), dan Perlengkapan QC</p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <?php $currentRole = strtolower(trim((string) session()->get('role_code'))); ?>
        <?php if ($currentRole !== 'sales'): ?>
            <a href="<?= site_url('admin/export/items') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
        <?php endif; ?>
        <?php if (in_array($currentRole, ['manager_sales', 'manajemen'], true)): ?>
            <a href="<?= site_url('master/export/items/pdf') . ($qs !== '' ? '?' . $qs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> Unduh PDF
            </a>
        <?php endif; ?>
        <?php if ($currentRole === 'admin_master'): ?>
            <a href="<?= site_url('admin/items/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> Tambah Item
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ((string) session()->get('role_code') === 'admin_master'): ?>
<!-- Info Banner -->
<div class="jfn-alert jfn-alert-info d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div>
        <i class="bi bi-info-circle-fill me-2"></i>
        Item bertipe <strong>JASA</strong> (Listrik, Air, Gas) bersifat non-inventori &mdash; tidak masuk stok gudang/SPBB dan langsung digunakan pada perhitungan BOM &amp; HPP. Variasi satuan jual FG diatur pada Konversi Satuan Jual.
    </div>
    <a href="<?= site_url('admin/unit-conversions') ?>" class="btn-jfn-secondary btn-jfn-sm">
        <i class="bi bi-arrow-left-right"></i> Atur Konversi Satuan Jual
    </a>
</div>
<?php endif; ?>

<!-- 3 KPI Cards -->
<div class="row g-3">
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green h-100">
            <div class="jfn-kpi-title">Barang Jadi (FG)</div>
            <div class="jfn-kpi-value"><?= esc((string) ($stats['FG'] ?? 0)) ?> Item</div>
            <div class="jfn-kpi-caption">Produk snack siap jual</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--amber h-100">
            <div class="jfn-kpi-title">Bahan Baku (RM)</div>
            <div class="jfn-kpi-value"><?= esc((string) ($stats['RM'] ?? 0)) ?> Item</div>
            <div class="jfn-kpi-caption">Kentang, bumbu, minyak, kemasan</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--blue h-100">
            <div class="jfn-kpi-title">Perlengkapan QC &amp; Jasa</div>
            <div class="jfn-kpi-value"><?= esc((string) (($stats['QC_CONSUMABLE'] ?? 0) + ($stats['JASA'] ?? 0))) ?> Item</div>
            <div class="jfn-kpi-caption"><?= esc((string) ($stats['QC_CONSUMABLE'] ?? 0)) ?> QC &bull; <?= esc((string) ($stats['JASA'] ?? 0)) ?> Jasa Utilitas</div>
        </div>
    </div>
</div>

<div class="jfn-card">
    <!-- Quick Type Tabs -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php
        $tabs = [
            ''              => 'Semua Item (' . ($stats['all'] ?? 0) . ')',
            'FG'            => 'Barang Jadi (FG)',
            'RM'            => 'Bahan Baku (RM)',
            'QC_CONSUMABLE' => 'Perlengkapan QC',
            'JASA'          => 'JASA (Non-Inventori)',
        ];
        foreach ($tabs as $tVal => $tLabel):
            $isTabActive = ($filters['item_type'] ?? '') === $tVal;
            $tabUrl      = site_url('admin/items') . ($tVal !== '' ? '?item_type=' . urlencode($tVal) : '');
        ?>
            <a href="<?= $tabUrl ?>" class="<?= $isTabActive ? 'btn-jfn-primary' : 'btn-jfn-secondary' ?> btn-jfn-sm">
                <?= esc($tLabel) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="<?= site_url('admin/items') ?>" class="row g-2 mb-3">
        <div class="col-lg-5">
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="Cari kode atau nama item...">
        </div>
        <div class="col-lg-2">
            <select name="item_type" class="form-select">
                <option value="">Semua Tipe</option>
                <option value="FG" <?= ($filters['item_type'] ?? '') === 'FG' ? 'selected' : '' ?>>Barang Jadi (FG)</option>
                <option value="RM" <?= ($filters['item_type'] ?? '') === 'RM' ? 'selected' : '' ?>>Bahan Baku (RM)</option>
                <option value="QC_CONSUMABLE" <?= ($filters['item_type'] ?? '') === 'QC_CONSUMABLE' ? 'selected' : '' ?>>Perlengkapan QC</option>
                <option value="JASA" <?= ($filters['item_type'] ?? '') === 'JASA' ? 'selected' : '' ?>>JASA</option>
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
                    <th>Kode Item</th>
                    <th>Nama Item</th>
                    <th>Tipe Item</th>
                    <th>Satuan Dasar</th>
                    <th>Status</th>
                    <?php if ((string) session()->get('role_code') === 'admin_master'): ?>
                        <th class="text-end">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($items === []): ?>
                    <tr>
                        <td colspan="6" class="jfn-empty-state">Belum ada data item sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $it): ?>
                        <?php
                        $isActive = (bool) ($it['is_active'] ?? false);
                        [$tLabel, $tClass] = $typeLabels[$it['item_type']] ?? [$it['item_type'], 'jfn-chip-gray'];
                        ?>
                        <tr>
                            <td><span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $it['code']) ?></span></td>
                            <td class="fw-semibold"><?= esc((string) $it['name']) ?></td>
                            <td><span class="jfn-chip <?= $tClass ?>"><?= esc($tLabel) ?></span></td>
                            <td><span class="jfn-mono fw-semibold"><?= esc((string) $it['unit_code']) ?></span></td>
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
                                        <a href="<?= site_url('admin/items/' . $it['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">Ubah</a>
                                        <form method="post" action="<?= site_url('admin/items/' . $it['id'] . '/toggle-status') ?>" class="d-inline js-confirm-form"
                                            data-confirm-title="<?= $isActive ? 'Nonaktifkan Item' : 'Aktifkan Item' ?>"
                                            data-confirm-msg="Yakin ingin <?= $isActive ? 'menonaktifkan' : 'mengaktifkan' ?> item <?= esc((string) $it['code']) ?>?">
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
    <div class="jfn-caption mt-3">Menampilkan <?= count($items) ?> item</div>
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
