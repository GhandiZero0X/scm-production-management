<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var list<array<string, mixed>> $rows
 * @var array<string, string> $filters
 * @var array<string, int> $stageCounts
 * @var array<string, int> $pagination
 * @var bool $canWrite
 * @var bool $canDeactivate
 * @var bool $canExportCsv
 * @var bool $canExportPdf
 */
$rows          = $rows ?? [];
$filters       = $filters ?? ['q' => '', 'inspection_stage' => '', 'data_type' => '', 'status' => 'active'];
$stageCounts   = $stageCounts ?? ['ALL' => 0, 'WO_L1' => 0, 'WO_L2' => 0, 'WO_L3' => 0, 'FINAL_IR' => 0];
$pagination    = $pagination ?? ['page' => 1, 'per_page' => 10, 'total' => count($rows), 'total_pages' => 1, 'from' => 0, 'to' => 0];
$canWrite      = $canWrite ?? false;
$canDeactivate = $canDeactivate ?? false;
$canExportCsv  = $canExportCsv ?? false;
$canExportPdf  = $canExportPdf ?? false;

$activeStage = (string) ($filters['inspection_stage'] ?? '');
$dataType    = (string) ($filters['data_type'] ?? '');
$status      = (string) ($filters['status'] ?? 'active');

$exportParams = array_filter([
    'q'         => (string) ($filters['q'] ?? ''),
    'stage'     => $activeStage,
    'data_type' => $dataType,
    'status'    => $status,
], static fn (string $v): bool => $v !== '');
$qs = http_build_query($exportParams);

$stageTabs = [
    ''         => ['label' => 'Semua', 'count' => (int) ($stageCounts['ALL'] ?? 0)],
    'WO_L1'    => ['label' => 'WO L1 Penggorengan', 'count' => (int) ($stageCounts['WO_L1'] ?? 0)],
    'WO_L2'    => ['label' => 'WO L2 Pembumbuan', 'count' => (int) ($stageCounts['WO_L2'] ?? 0)],
    'WO_L3'    => ['label' => 'WO L3 Pengemasan', 'count' => (int) ($stageCounts['WO_L3'] ?? 0)],
    'FINAL_IR' => ['label' => 'QC Akhir (IR)', 'count' => (int) ($stageCounts['FINAL_IR'] ?? 0)],
];

$stageChipClasses = [
    'WO_L1'    => 'jfn-chip-amber',
    'WO_L2'    => 'jfn-chip-blue',
    'WO_L3'    => 'jfn-chip-bluegray',
    'FINAL_IR' => 'jfn-chip-green',
];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h1 class="jfn-h1 mb-0"><?= esc(lang('QualityLogistics.parameters.index_title')) ?></h1>
            <?php if (! $canWrite): ?>
                <span class="jfn-chip jfn-chip-gray">Read-Only</span>
            <?php endif; ?>
        </div>
        <p class="jfn-caption mt-1 mb-0">
            <?= esc(lang('QualityLogistics.dashboard.qc_subtitle')) ?>
        </p>
    </div>
    <div class="jfn-page-actions">
        <?php if ($canExportExcel ?? $canExportCsv): ?>
            <a href="<?= site_url('master/export/qc_parameters') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canExportPdf): ?>
            <a href="<?= site_url('qc/parameters/export.pdf') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canWrite): ?>
            <a href="<?= site_url('qc/parameters/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> <?= esc(lang('QualityLogistics.parameters.add_btn')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Stage Filter Tabs -->
<div role="tablist" aria-label="Filter Tahap Inspeksi" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <?php foreach ($stageTabs as $stageKey => $tabInfo): ?>
        <?php
        $tabParams = array_filter([
            'q'         => (string) ($filters['q'] ?? ''),
            'stage'     => $stageKey,
            'data_type' => $dataType,
            'status'    => $status,
        ], static fn (string $v): bool => $v !== '');
        $tabUrl   = site_url('qc/parameters') . ($tabParams !== [] ? '?' . http_build_query($tabParams) : '');
        $isTabAct = ($activeStage === $stageKey);
        ?>
        <a href="<?= $tabUrl ?>"
           role="tab"
           aria-selected="<?= $isTabAct ? 'true' : 'false' ?>"
           class="<?= $isTabAct ? 'btn-jfn-primary' : 'btn-jfn-secondary' ?> btn-jfn-sm">
            <?= esc($tabInfo['label']) ?> (<?= (int) $tabInfo['count'] ?>)
        </a>
    <?php endforeach; ?>
</div>

<section class="jfn-card">
    <form method="get" action="<?= site_url('qc/parameters') ?>" class="row g-2 mb-3">
        <?php if ($activeStage !== ''): ?>
            <input type="hidden" name="stage" value="<?= esc($activeStage) ?>">
        <?php endif; ?>
        <div class="col-lg-5">
            <input type="search"
                   name="q"
                   class="form-control"
                   value="<?= esc((string) ($filters['q'] ?? '')) ?>"
                   placeholder="Cari kode atau nama parameter mutu...">
        </div>
        <div class="col-lg-3">
            <select name="data_type" aria-label="Filter Tipe Uji" class="form-select">
                <option value="" <?= $dataType === '' ? 'selected' : '' ?>>Semua Tipe Uji</option>
                <option value="BOOLEAN_STATUS" <?= $dataType === 'BOOLEAN_STATUS' ? 'selected' : '' ?>>Status Lulus / Tidak Lulus</option>
                <option value="NUMERIC_MIN" <?= $dataType === 'NUMERIC_MIN' ? 'selected' : '' ?>>Batas Minimal</option>
                <option value="NUMERIC_MAX" <?= $dataType === 'NUMERIC_MAX' ? 'selected' : '' ?>>Batas Maksimal</option>
                <option value="NUMERIC_RANGE" <?= $dataType === 'NUMERIC_RANGE' ? 'selected' : '' ?>>Rentang Numerik</option>
            </select>
        </div>
        <div class="col-lg-2">
            <select name="status" aria-label="Filter Status" class="form-select">
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua Status</option>
            </select>
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary">Filter</button>
        </div>
        <div class="col-lg-1 d-grid">
            <a href="<?= site_url('qc/parameters') ?>" class="btn-jfn-secondary text-center">Reset</a>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Parameter</th>
                    <th>Tahap Inspeksi</th>
                    <th>Tipe Uji</th>
                    <th>Standar Batas</th>
                    <th>Label Lulus / Tidak Lulus</th>
                    <th>Wajib</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="9" class="jfn-empty-state">Belum ada data parameter QC sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $isActive    = ! empty($row['is_active']);
                        $isMandatory = ! empty($row['is_mandatory']);
                        $stageCode   = (string) ($row['inspection_stage'] ?? '');
                        $stageChip   = $stageChipClasses[$stageCode] ?? 'jfn-chip-gray';
                        ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <span class="jfn-doc-pill jfn-doc-qc"><?= esc((string) ($row['code'] ?? '')) ?></span>
                            </td>
                            <td class="fw-semibold"><?= esc((string) ($row['name'] ?? '')) ?></td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= $stageChip ?>"><?= esc((string) ($row['stage_short_label'] ?? $stageCode)) ?></span>
                            </td>
                            <td class="jfn-nowrap text-muted"><?= esc((string) ($row['data_type_label'] ?? '')) ?></td>
                            <td class="jfn-mono fw-semibold jfn-nowrap"><?= esc((string) ($row['standard_limit_display'] ?? 'Status')) ?></td>
                            <td>
                                <span class="text-success fw-semibold"><?= esc((string) ($row['pass_label'] ?? '')) ?></span>
                                <span class="text-muted">/</span>
                                <span class="text-danger fw-semibold"><?= esc((string) ($row['fail_label'] ?? '')) ?></span>
                            </td>
                            <td class="jfn-nowrap">
                                <?php if ($isMandatory): ?>
                                    <span class="jfn-chip jfn-chip-amber">Wajib</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray">Opsional</span>
                                <?php endif; ?>
                            </td>
                            <td class="jfn-nowrap">
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green">Aktif</span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <?php if ($canWrite || $canDeactivate): ?>
                                    <div class="d-inline-flex gap-1">
                                        <?php if ($canWrite): ?>
                                            <a href="<?= site_url('qc/parameters/' . $row['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">
                                                Ubah
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($canDeactivate): ?>
                                            <button type="button"
                                                    class="<?= $isActive ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> btn-jfn-sm js-toggle-qc-param"
                                                    data-url="<?= site_url('qc/parameters/' . $row['id'] . '/toggle-status') ?>"
                                                    data-title="<?= $isActive ? 'Nonaktifkan Parameter QC' : 'Aktifkan Parameter QC' ?>"
                                                    data-msg="Yakin ingin <?= $isActive ? 'menonaktifkan' : 'mengaktifkan kembali' ?> parameter <?= esc((string) $row['code']) ?>?<?= $isActive ? ' Parameter yang sudah dipakai pada histori inspeksi tidak dihapus, hanya dinonaktifkan.' : '' ?>"
                                                    data-variant="<?= $isActive ? 'danger' : 'primary' ?>">
                                                <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="jfn-caption">Hanya Baca</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pagination['total'] > 0): ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
            <div class="jfn-caption">
                Menampilkan <?= (int) $pagination['from'] ?>–<?= (int) $pagination['to'] ?> dari <?= (int) $pagination['total'] ?> parameter QC
            </div>
            <?php if ($pagination['total_pages'] > 1): ?>
                <div class="d-flex align-items-center gap-1">
                    <?php
                    $buildPageUrl = static function (int $p) use ($exportParams): string {
                        $params         = $exportParams;
                        $params['page'] = $p;
                        return site_url('qc/parameters') . '?' . http_build_query($params);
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

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
(function () {
    document.querySelectorAll('.js-toggle-qc-param').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const ok = await JfnERP.confirm({
                title: btn.dataset.title,
                message: btn.dataset.msg,
                confirmText: 'Ya, Lanjutkan',
                variant: btn.dataset.variant || 'danger',
            });
            if (!ok) return;

            try {
                const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'PATCH', domain: 'D4' });
                JfnERP.toast(res.message || 'Status parameter QC berhasil diperbarui.', 'success');
                setTimeout(() => window.location.reload(), 400);
            } catch (_) {}
        });
    });
})();
</script>
<?php $this->endSection(); ?>
