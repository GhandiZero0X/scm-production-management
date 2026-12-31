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
    ''         => ['label' => lang('Admin.qc_parameters.tab_all'), 'count' => (int) ($stageCounts['ALL'] ?? 0)],
    'WO_L1'    => ['label' => lang('Admin.qc_parameters.tab_wo_l1'), 'count' => (int) ($stageCounts['WO_L1'] ?? 0)],
    'WO_L2'    => ['label' => lang('Admin.qc_parameters.tab_wo_l2'), 'count' => (int) ($stageCounts['WO_L2'] ?? 0)],
    'WO_L3'    => ['label' => lang('Admin.qc_parameters.tab_wo_l3'), 'count' => (int) ($stageCounts['WO_L3'] ?? 0)],
    'FINAL_IR' => ['label' => lang('Admin.qc_parameters.tab_final_ir'), 'count' => (int) ($stageCounts['FINAL_IR'] ?? 0)],
];

$stageLabels = [
    'WO_L1'    => lang('Admin.qc_parameters.tab_wo_l1'),
    'WO_L2'    => lang('Admin.qc_parameters.tab_wo_l2'),
    'WO_L3'    => lang('Admin.qc_parameters.tab_wo_l3'),
    'FINAL_IR' => lang('Admin.qc_parameters.tab_final_ir'),
];

$typeLabels = [
    'BOOLEAN_STATUS' => lang('Admin.qc_parameters.type_boolean'),
    'NUMERIC_MIN'    => lang('Admin.qc_parameters.type_min'),
    'NUMERIC_MAX'    => lang('Admin.qc_parameters.type_max'),
    'NUMERIC_RANGE'  => lang('Admin.qc_parameters.type_range'),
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
                <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.qc_parameters.badge_readonly')) ?></span>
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
<div role="tablist" aria-label="<?= esc(lang('Admin.qc_parameters.tab_aria'), 'attr') ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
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
                   maxlength="100"
                   class="form-control"
                   value="<?= esc((string) ($filters['q'] ?? '')) ?>"
                   placeholder="<?= esc(lang('Admin.qc_parameters.search_ph'), 'attr') ?>">
        </div>
        <div class="col-lg-3">
            <select name="data_type" aria-label="<?= esc(lang('Admin.qc_parameters.filter_type_aria'), 'attr') ?>" class="form-select">
                <option value="" <?= $dataType === '' ? 'selected' : '' ?>><?= esc(lang('Admin.qc_parameters.all_types')) ?></option>
                <option value="BOOLEAN_STATUS" <?= $dataType === 'BOOLEAN_STATUS' ? 'selected' : '' ?>><?= esc(lang('Admin.qc_parameters.type_boolean')) ?></option>
                <option value="NUMERIC_MIN" <?= $dataType === 'NUMERIC_MIN' ? 'selected' : '' ?>><?= esc(lang('Admin.qc_parameters.type_min')) ?></option>
                <option value="NUMERIC_MAX" <?= $dataType === 'NUMERIC_MAX' ? 'selected' : '' ?>><?= esc(lang('Admin.qc_parameters.type_max')) ?></option>
                <option value="NUMERIC_RANGE" <?= $dataType === 'NUMERIC_RANGE' ? 'selected' : '' ?>><?= esc(lang('Admin.qc_parameters.type_range')) ?></option>
            </select>
        </div>
        <div class="col-lg-2">
            <select name="status" aria-label="<?= esc(lang('Admin.qc_parameters.filter_status_aria'), 'attr') ?>" class="form-select">
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>><?= esc(lang('Admin.qc_parameters.status_active')) ?></option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>><?= esc(lang('Admin.qc_parameters.status_inactive')) ?></option>
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?>><?= esc(lang('Admin.qc_parameters.all_status')) ?></option>
            </select>
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary"><?= esc(lang('Admin.qc_parameters.btn_filter')) ?></button>
        </div>
        <div class="col-lg-1 d-grid">
            <a href="<?= site_url('qc/parameters') ?>" class="btn-jfn-secondary text-center"><?= esc(lang('Admin.qc_parameters.btn_reset')) ?></a>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Admin.qc_parameters.col_code')) ?></th>
                    <th><?= esc(lang('Admin.qc_parameters.col_name')) ?></th>
                    <th><?= esc(lang('Admin.qc_parameters.col_stage')) ?></th>
                    <th><?= esc(lang('Admin.qc_parameters.col_limit')) ?></th>
                    <th><?= esc(lang('Admin.qc_parameters.col_status')) ?></th>
                    <th class="text-end"><?= esc(lang('Admin.qc_parameters.col_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="6" class="jfn-empty-state"><?= esc(lang('Admin.qc_parameters.empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $isActive    = ! empty($row['is_active']);
                        $isMandatory = ! empty($row['is_mandatory']);
                        $stageCode   = (string) ($row['inspection_stage'] ?? '');
                        $stageChip   = $stageChipClasses[$stageCode] ?? 'jfn-chip-gray';
                        $stageDisp   = $stageLabels[$stageCode] ?? (string) ($row['stage_short_label'] ?? $stageCode);
                        $typeCode    = (string) ($row['data_type'] ?? '');
                        $typeDisp    = $typeLabels[$typeCode] ?? (string) ($row['data_type_label'] ?? '');
                        $detailJson  = json_encode([
                            'code'        => (string) ($row['code'] ?? ''),
                            'name'        => (string) ($row['name'] ?? ''),
                            'description' => (string) ($row['description'] ?? ''),
                            'stage'       => $stageDisp,
                            'type'        => $typeDisp,
                            'limit'       => (string) ($row['standard_limit_display'] ?? 'Status'),
                            'unit'        => (string) ($row['unit_label'] ?? ''),
                            'pass_label'  => (string) ($row['pass_label'] ?? ''),
                            'fail_label'  => (string) ($row['fail_label'] ?? ''),
                            'mandatory'   => $isMandatory ? lang('Admin.qc_parameters.badge_mandatory') : lang('Admin.qc_parameters.badge_optional'),
                            'is_mandatory'=> $isMandatory,
                            'status'      => $isActive ? lang('Admin.qc_parameters.status_active') : lang('Admin.qc_parameters.status_inactive'),
                            'is_active'   => $isActive,
                            'edit_url'    => $canWrite ? site_url('qc/parameters/' . $row['id'] . '/edit') : '',
                        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                        ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <button type="button"
                                        class="btn btn-link p-0 text-decoration-none js-view-qc-param"
                                        data-detail="<?= esc($detailJson, 'attr') ?>"
                                        title="Lihat detail <?= esc((string) ($row['code'] ?? ''), 'attr') ?>">
                                    <span class="jfn-doc-pill jfn-doc-qc"><?= esc((string) ($row['code'] ?? '')) ?></span>
                                </button>
                            </td>
                            <td class="fw-semibold"><?= esc((string) ($row['name'] ?? '')) ?></td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= $stageChip ?>"><?= esc($stageDisp) ?></span>
                            </td>
                            <td class="jfn-mono fw-semibold jfn-nowrap"><?= esc((string) ($row['standard_limit_display'] ?? 'Status')) ?></td>
                            <td class="jfn-nowrap">
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.qc_parameters.status_active')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.qc_parameters.status_inactive')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn-jfn-secondary btn-jfn-sm js-view-qc-param"
                                            data-detail="<?= esc($detailJson, 'attr') ?>">
                                        Detail
                                    </button>
                                    <?php if ($canWrite): ?>
                                        <a href="<?= site_url('qc/parameters/' . $row['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm">
                                            <?= esc(lang('Admin.qc_parameters.btn_edit')) ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($canDeactivate): ?>
                                        <button type="button"
                                                class="<?= $isActive ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> btn-jfn-sm js-toggle-qc-param"
                                                data-url="<?= site_url('qc/parameters/' . $row['id'] . '/toggle-status') ?>"
                                                data-title="<?= esc($isActive ? lang('Admin.qc_parameters.confirm_deactivate_title') : lang('Admin.qc_parameters.confirm_activate_title'), 'attr') ?>"
                                                data-msg="<?= esc(lang($isActive ? 'Admin.qc_parameters.confirm_deactivate_msg' : 'Admin.qc_parameters.confirm_activate_msg', ['code' => (string) $row['code']]), 'attr') ?>"
                                                data-variant="<?= $isActive ? 'danger' : 'primary' ?>">
                                            <?= esc($isActive ? lang('Admin.qc_parameters.btn_deactivate') : lang('Admin.qc_parameters.btn_activate')) ?>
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

    <?php if ($pagination['total'] > 0): ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
            <div class="jfn-caption">
                <?= esc(lang('Admin.qc_parameters.pagination_summary', [
                    'from'  => (string) (int) $pagination['from'],
                    'to'    => (string) (int) $pagination['to'],
                    'total' => (string) (int) $pagination['total'],
                ])) ?>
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
                        <a href="<?= $buildPageUrl($pagination['page'] - 1) ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Admin.qc_parameters.page_prev')) ?></a>
                    <?php endif; ?>
                    <?php for ($p = 1; $p <= $pagination['total_pages']; $p++): ?>
                        <a href="<?= $buildPageUrl($p) ?>"
                           class="<?= $p === $pagination['page'] ? 'btn-jfn-primary' : 'btn-jfn-secondary' ?> btn-jfn-sm">
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>
                    <?php if ($pagination['page'] < $pagination['total_pages']): ?>
                        <a href="<?= $buildPageUrl($pagination['page'] + 1) ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Admin.qc_parameters.page_next')) ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Modal Detail Parameter QC -->
<div class="modal fade jfn-modal" id="qcParamDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="qcParamDetailTitle">Detail Parameter QC</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="qcParamDetailBody">
                <dl class="row g-2 mb-0 small">
                    <dt class="col-5 text-muted"><?= esc(lang('Admin.qc_parameters.col_code')) ?></dt>
                    <dd class="col-7 jfn-mono fw-semibold mb-2" data-field="code">-</dd>

                    <dt class="col-5 text-muted"><?= esc(lang('Admin.qc_parameters.col_name')) ?></dt>
                    <dd class="col-7 fw-semibold mb-2" data-field="name">-</dd>

                    <dt class="col-5 text-muted"><?= esc(lang('Admin.qc_parameters.col_stage')) ?></dt>
                    <dd class="col-7 mb-2" data-field="stage">-</dd>

                    <dt class="col-5 text-muted"><?= esc(lang('Admin.qc_parameters.col_type')) ?></dt>
                    <dd class="col-7 mb-2" data-field="type">-</dd>

                    <dt class="col-5 text-muted"><?= esc(lang('Admin.qc_parameters.col_limit')) ?></dt>
                    <dd class="col-7 jfn-mono fw-semibold mb-2" data-field="limit">-</dd>

                    <dt class="col-5 text-muted"><?= esc(lang('Admin.qc_parameters.col_labels')) ?></dt>
                    <dd class="col-7 mb-2">
                        <span class="text-success fw-semibold" data-field="pass_label">-</span>
                        <span class="text-muted">/</span>
                        <span class="text-danger fw-semibold" data-field="fail_label">-</span>
                    </dd>

                    <dt class="col-5 text-muted"><?= esc(lang('Admin.qc_parameters.col_mandatory')) ?></dt>
                    <dd class="col-7 mb-2" data-field="mandatory">-</dd>

                    <dt class="col-5 text-muted"><?= esc(lang('Admin.qc_parameters.col_status')) ?></dt>
                    <dd class="col-7 mb-2" data-field="status">-</dd>

                    <dt class="col-5 text-muted" data-desc-row>Deskripsi</dt>
                    <dd class="col-7 mb-0" data-field="description" data-desc-row>-</dd>
                </dl>
            </div>
            <div class="modal-footer">
                <?php if ($canWrite): ?>
                    <a href="#" id="qcParamDetailEditBtn" class="btn-jfn-secondary btn-jfn-sm d-none">
                        <?= esc(lang('Admin.qc_parameters.btn_edit')) ?>
                    </a>
                <?php endif; ?>
                <button type="button" class="btn-jfn-ghost btn-jfn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
(function () {
    const I18N = <?= json_encode([
        'confirm_continue' => lang('Admin.qc_parameters.btn_confirm_continue'),
        'status_updated'   => lang('Admin.qc_parameters.flash_status_updated'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    const detailModalEl = document.getElementById('qcParamDetailModal');
    const detailTitle   = document.getElementById('qcParamDetailTitle');
    const detailEditBtn = document.getElementById('qcParamDetailEditBtn');

    document.querySelectorAll('.js-view-qc-param').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!detailModalEl) return;
            let d = {};
            try { d = JSON.parse(btn.dataset.detail || '{}'); } catch (_) { return; }

            if (detailTitle) detailTitle.textContent = d.code ? `Detail · ${d.code}` : 'Detail Parameter QC';
            detailModalEl.querySelectorAll('[data-field]').forEach((el) => {
                const key = el.dataset.field;
                el.textContent = d[key] ? String(d[key]) : '-';
            });

            const hasDesc = Boolean(d.description && String(d.description).trim() !== '');
            detailModalEl.querySelectorAll('[data-desc-row]').forEach((el) => {
                el.classList.toggle('d-none', !hasDesc);
            });

            if (detailEditBtn) {
                if (d.edit_url) {
                    detailEditBtn.href = d.edit_url;
                    detailEditBtn.classList.remove('d-none');
                } else {
                    detailEditBtn.classList.add('d-none');
                }
            }

            bootstrap.Modal.getOrCreateInstance(detailModalEl).show();
        });
    });

    document.querySelectorAll('.js-toggle-qc-param').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const ok = await JfnERP.confirm({
                title: btn.dataset.title,
                message: btn.dataset.msg,
                confirmText: I18N.confirm_continue,
                variant: btn.dataset.variant || 'danger',
            });
            if (!ok) return;

            try {
                const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'PATCH', domain: 'D4' });
                JfnERP.toast(res.message || I18N.status_updated, 'success');
                setTimeout(() => window.location.reload(), 400);
            } catch (_) {}
        });
    });
})();
</script>
<?php $this->endSection(); ?>
