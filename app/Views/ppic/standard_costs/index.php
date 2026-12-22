<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $rows
 * @var array<string, string> $filters
 * @var array<string, int> $pagination
 * @var bool $canWrite
 * @var bool $canDelete
 * @var bool $canExportCsv
 * @var bool $canExportPdf
 */
$rows         = $rows ?? [];
$filters      = $filters ?? ['q' => '', 'item_type' => '', 'status' => 'active'];
$pagination   = $pagination ?? ['page' => 1, 'per_page' => 10, 'total' => count($rows), 'total_pages' => 1, 'from' => 0, 'to' => 0];
$canWrite     = $canWrite ?? false;
$canDelete    = $canDelete ?? false;
$canExportCsv = $canExportCsv ?? false;
$canExportPdf = $canExportPdf ?? false;
$status       = $filters['status'] ?? 'active';
$itemType     = $filters['item_type'] ?? '';
$qs           = http_build_query(array_filter($filters, static fn (string $v): bool => $v !== ''));
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('styles'); ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?php $this->endSection(); ?>
<?php $this->section('content'); ?>
<?= view('d3/partials/toast_link') ?>

<div class="jfn-page-header">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h1 class="jfn-h1 mb-0">Harga Standar</h1>
        </div>
    </div>
    <div class="jfn-page-actions">
        <?php if ($canExportCsv): ?>
            <a href="<?= site_url('master/export/standard_costs') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-download"></i> Unduh CSV
            </a>
        <?php endif; ?>
        <?php if ($canExportPdf): ?>
            <a href="<?= site_url('master/standard-costs/export.pdf') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> Unduh PDF
            </a>
        <?php endif; ?>
        <?php if ($canWrite): ?>
            <a href="<?= site_url('master/standard-costs/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> Tambah Harga Standar
            </a>
        <?php endif; ?>
    </div>
</div>

<section class="jfn-card">
    <form method="get" action="<?= site_url('master/standard-costs') ?>" class="ppic-filter-grid ppic-filter-grid--bom mb-3">
        <div>
            <label class="form-label jfn-label" for="standardCostSearch">Cari item</label>
            <input type="search"
                   id="standardCostSearch" name="q" data-d3-search
                   class="form-control"
                   value="<?= esc((string) ($filters['q'] ?? '')) ?>"
                   placeholder="Kode atau nama item">
        </div>
        <div>
            <label class="form-label jfn-label" for="standardCostType">Jenis</label>
            <select id="standardCostType" name="item_type" aria-label="Filter Jenis" class="form-select">
                <option value="" <?= $itemType === '' ? 'selected' : '' ?>>Semua jenis</option>
                <option value="RM" <?= $itemType === 'RM' ? 'selected' : '' ?>>Bahan Baku</option>
                <option value="JASA" <?= $itemType === 'JASA' ? 'selected' : '' ?>>Jasa Utilitas</option>
            </select>
        </div>
        <div>
            <label class="form-label jfn-label" for="standardCostStatus">Status</label>
            <select id="standardCostStatus" name="status" aria-label="Filter Status" class="form-select">
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua status</option>
            </select>
        </div>
        <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('master/standard-costs'), 'submitLabel' => 'Terapkan']) ?>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th scope="col">Kode</th>
                    <th scope="col">Nama</th>
                    <th scope="col">Jenis</th>
                    <th scope="col">Satuan</th>
                    <th scope="col" class="jfn-num">Harga Standar (Rp)</th>
                    <th scope="col">Berlaku</th>
                    <th scope="col">Diperbarui</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="9" class="jfn-empty-state">Belum ada harga standar sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $isActive   = ! empty($row['is_active']);
                        $typeCode   = (string) ($row['item_type'] ?? '');
                        $typeChip   = $typeCode === 'JASA' ? 'jfn-chip-indigo' : 'jfn-chip-blue';
                        $effDateRaw = (string) ($row['effective_date'] ?? '');
                        $effDateFmt = formatDisplayWib($effDateRaw !== '' ? $effDateRaw : null, 'd/m/Y', '-');
                        $costFmt    = 'Rp ' . number_format((float) ($row['standard_cost'] ?? 0), 2, ',', '.');
                        ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <a href="<?= site_url('master/standard-costs/' . $row['id']) ?>" class="jfn-doc-pill jfn-doc-code text-decoration-none">
                                    <?= esc((string) $row['item_code']) ?>
                                </a>
                            </td>
                            <td class="fw-semibold"><?= esc((string) $row['item_name']) ?></td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= $typeChip ?>"><?= $typeCode === 'JASA' ? 'Jasa Utilitas' : 'Bahan Baku' ?></span>
                            </td>
                            <td class="jfn-mono jfn-nowrap"><?= esc((string) ($row['unit_code'] ?? '-')) ?></td>
                            <td class="jfn-num d3-money fw-bold jfn-nowrap"><?= esc($costFmt) ?></td>
                            <td class="jfn-num text-muted jfn-nowrap"><?= esc($effDateFmt) ?></td>
                            <td class="jfn-nowrap" data-order="<?= esc((string) ($row['updated_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['updated_at'] ?? null)) ?><div class="jfn-caption">oleh <?= esc((string) ($row['actor_name'] ?? '-')) ?></div></td>
                            <td class="jfn-nowrap">
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn-jfn-ghost btn-jfn-sm text-nowrap js-item-history" style="flex:0 0 auto;overflow-wrap:normal"
                                            data-url="<?= site_url('master/standard-costs/item/' . $row['item_id'] . '/history') ?>"
                                            data-item-label="<?= esc((string) $row['item_code'] . ' - ' . (string) $row['item_name']) ?>">
                                        Riwayat
                                    </button>
                                    <?php if ($canWrite): ?>
                                        <a href="<?= site_url('master/standard-costs/' . $row['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm text-nowrap" style="flex:0 0 auto;overflow-wrap:normal">
                                            Ubah Harga
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <button type="button"
                                                class="<?= $isActive ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> btn-jfn-sm js-toggle-standard-cost"
                                                data-url="<?= site_url('master/standard-costs/' . $row['id'] . '/toggle-status') ?>"
                                                data-title="<?= $isActive ? 'Nonaktifkan Harga Standar' : 'Aktifkan Harga Standar' ?>"
                                                data-msg="<?= $isActive ? 'Item ' . esc((string) $row['item_code']) . ' tidak akan punya harga aktif.' : 'Harga aktif ' . esc((string) $row['item_code']) . ' sebelumnya menjadi Nonaktif.' ?>"
                                                data-variant="<?= $isActive ? 'danger' : 'primary' ?>">
                                            <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <p class="jfn-caption mt-3 mb-0">
        Satu item hanya punya satu harga aktif. Harga baru berlaku untuk PRO baru. HPP lama tidak berubah.
    </p>

    <?php if ($pagination['total'] > 0): ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
            <div class="jfn-caption">
                Menampilkan <?= (int) $pagination['from'] ?>-<?= (int) $pagination['to'] ?> dari <?= (int) $pagination['total'] ?> harga
            </div>
            <?php if ($pagination['total_pages'] > 1): ?>
                <div class="d-flex align-items-center gap-1">
                    <?php
                    $buildPageUrl = static function (int $p) use ($filters): string {
                        $params = array_filter($filters, static fn (string $v): bool => $v !== '');
                        $params['page'] = $p;
                        return site_url('master/standard-costs') . '?' . http_build_query($params);
                    };
                    ?>
                    <?php if ($pagination['page'] > 1): ?>
                        <a href="<?= $buildPageUrl($pagination['page'] - 1) ?>" class="btn-jfn-secondary btn-jfn-sm">Sebelumnya</a>
                    <?php endif; ?>
                    <?php for ($p = 1; $p <= $pagination['total_pages']; $p++): ?>
                        <a href="<?= $buildPageUrl($p) ?>"
                           class="<?= $p === $pagination['page'] ? 'btn-jfn-primary' : 'btn-jfn-secondary' ?> btn-jfn-sm">
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>
                    <?php if ($pagination['page'] < $pagination['total_pages']): ?>
                        <a href="<?= $buildPageUrl($pagination['page'] + 1) ?>" class="btn-jfn-secondary btn-jfn-sm">Berikutnya</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Modal riwayat harga -->
<div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title fs-5 fw-bold" id="historyModalLabel">Riwayat Harga</h2>
                    <div class="jfn-caption" id="historyModalSubtitle">-</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="jfn-table-wrap">
                    <table class="jfn-table">
                        <thead>
                            <tr>
                                <th scope="col">Berlaku</th>
                                <th scope="col" class="jfn-num">Harga Standar</th>
                                <th scope="col">Diperbarui</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody id="historyModalBody">
                            <tr><td colspan="4"><div class="d3-skeleton" role="status" aria-label="Memuat riwayat"><div class="d3-skeleton__row"></div><div class="d3-skeleton__row"></div><div class="d3-skeleton__row"></div></div></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-standard-cost-index.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?php $this->endSection(); ?>
>