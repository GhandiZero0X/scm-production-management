<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed> $detail
 * @var bool $canWrite
 * @var bool $canDelete
 */
$detail    = $detail ?? [];
$canWrite  = $canWrite ?? false;
$canDelete = $canDelete ?? false;
$history   = $detail['history'] ?? [];
$typeCode  = (string) ($detail['item_type'] ?? '');
$typeLabel = match ($typeCode) {
    'JASA'          => lang('Admin.standard_costs.type_jasa'),
    'QC_CONSUMABLE' => lang('Admin.standard_costs.type_qc'),
    default         => lang('Admin.standard_costs.type_rm'),
};
$typeChip  = $typeCode === 'JASA' ? 'jfn-chip-indigo' : ($typeCode === 'QC_CONSUMABLE' ? 'jfn-chip-amber' : 'jfn-chip-blue');
$isActive  = ! empty($detail['is_active']);
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('styles'); ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?php $this->endSection(); ?>
<?php $this->section('content'); ?>
<?= view('d3/partials/toast_link') ?>

<div class="jfn-page-header">
    <div>
        <a class="jfn-back-link" href="<?= site_url('master/standard-costs') ?>">
            <i class="bi bi-arrow-left"></i> <?= esc(lang('Admin.standard_costs.back_to_list')) ?>
        </a>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h1 class="jfn-h1 mb-0"><?= esc((string) $detail['item_code']) ?> - <?= esc((string) $detail['item_name']) ?></h1>
            <span class="jfn-chip <?= $typeChip ?>"><?= esc($typeLabel) ?></span>
            <span class="jfn-chip <?= $isActive ? 'jfn-chip-green' : 'jfn-chip-gray' ?>"><?= esc($isActive ? lang('Admin.standard_costs.status_active') : lang('Admin.standard_costs.status_inactive')) ?></span>
        </div>
        <p class="jfn-caption mt-1 mb-0">
            <?= esc(lang('Admin.standard_costs.detail_unit_prefix')) ?> <span class="jfn-mono fw-semibold"><?= esc((string) $detail['unit_code']) ?></span> (<?= esc((string) ($detail['unit_name'] ?? '')) ?>)
        </p>
    </div>
    <div class="jfn-page-actions">
        <?php if ($canWrite): ?>
            <a class="btn-jfn-primary" href="<?= site_url('master/standard-costs/' . $detail['id'] . '/edit') ?>">
                <i class="bi bi-pencil-square"></i> <?= esc(lang('Admin.standard_costs.btn_edit')) ?>
            </a>
        <?php endif; ?>
        <?php if ($canDelete): ?>
            <button type="button"
                    class="<?= $isActive ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> js-toggle-detail-cost"
                    data-url="<?= site_url('master/standard-costs/' . $detail['id'] . '/toggle-status') ?>"
                    data-title="<?= esc($isActive ? lang('Admin.standard_costs.confirm_deactivate_title') : lang('Admin.standard_costs.confirm_activate_title'), 'attr') ?>"
                    data-msg="<?= esc(lang($isActive ? 'Admin.standard_costs.confirm_deactivate_msg' : 'Admin.standard_costs.confirm_activate_msg', ['code' => (string) $detail['item_code']]), 'attr') ?>">
                <?= esc($isActive ? lang('Admin.standard_costs.btn_deactivate') : lang('Admin.standard_costs.btn_activate')) ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="d3-kpi-grid">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--gold">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.standard_costs.kpi_cost_title')) ?></div>
            <div class="jfn-kpi-value jfn-num">Rp <?= esc(number_format((float) $detail['standard_cost'], 2, ',', '.')) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Admin.standard_costs.kpi_per_unit', ['unit' => (string) $detail['unit_code']])) ?></div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.standard_costs.kpi_effective_title')) ?></div>
            <div class="jfn-kpi-value jfn-num"><?= esc(formatDisplayWib((string) $detail['effective_date'], 'd/m/Y', '-')) ?></div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--green">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.standard_costs.kpi_updated_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($detail['updated_at'] ?? null)) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Admin.standard_costs.by_actor', ['actor' => (string) ($detail['actor_name'] ?? '-')])) ?> | <?= esc(lang('Admin.standard_costs.kpi_item_status', ['status' => ! empty($detail['item_is_active']) ? lang('Admin.standard_costs.status_active') : lang('Admin.standard_costs.status_inactive')])) ?></div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.standard_costs.kpi_history_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc(lang('Admin.standard_costs.kpi_versions', ['count' => (string) count($history)])) ?></div>
        </div>
    </div>
</div>

<section class="jfn-card">
    <div class="jfn-card-header">
        <div>
            <h2 class="jfn-h3 mb-0"><?= esc(lang('Admin.standard_costs.modal_history_title')) ?></h2>
            <div class="jfn-caption"><?= esc(lang('Admin.standard_costs.detail_history_hint')) ?></div>
        </div>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_effective')) ?></th>
                    <th scope="col" class="jfn-num"><?= esc(lang('Admin.standard_costs.col_cost_short')) ?></th>
                    <th scope="col" class="jfn-num"><?= esc(lang('Admin.standard_costs.col_diff')) ?></th>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_updated')) ?></th>
                    <th scope="col"><?= esc(lang('Admin.standard_costs.col_status')) ?></th>
                    <th scope="col" class="text-end"><?= esc(lang('Admin.standard_costs.col_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($history === []): ?>
                    <tr>
                        <td colspan="6" class="jfn-empty-state"><?= esc(lang('Admin.standard_costs.empty_history')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($history as $idx => $row): ?>
                        <?php
                        $prevRow   = $history[$idx + 1] ?? null;
                        $deltaHtml = '<span class="jfn-caption">-</span>';
                        if ($prevRow !== null && (float) $prevRow['standard_cost'] > 0) {
                            $diff      = (float) $row['standard_cost'] - (float) $prevRow['standard_cost'];
                            $pct       = ($diff / (float) $prevRow['standard_cost']) * 100;
                            $sign      = $diff > 0 ? '+' : '';
                            $cls       = $diff > 0 ? 'text-danger' : ($diff < 0 ? 'text-success' : 'text-muted');
                            $deltaHtml = '<span class="' . $cls . ' fw-semibold">' . $sign . 'Rp ' . esc(number_format($diff, 2, ',', '.')) . ' (' . $sign . number_format($pct, 1, ',', '.') . '%)</span>';
                        }
                        ?>
                        <tr class="<?= (int) $row['id'] === (int) $detail['id'] ? 'is-selected' : '' ?>">
                            <td class="jfn-num jfn-nowrap"><?= esc(formatDisplayWib((string) $row['effective_date'], 'd/m/Y', '-')) ?></td>
                            <td class="jfn-num fw-semibold jfn-nowrap">Rp <?= esc(number_format((float) $row['standard_cost'], 2, ',', '.')) ?></td>
                            <td class="jfn-num jfn-nowrap"><?= $deltaHtml ?></td>
                            <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['updated_at'] ?? null)) ?><div class="jfn-caption"><?= esc(lang('Admin.standard_costs.by_actor', ['actor' => (string) ($row['actor_name'] ?? '-')])) ?></div></td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= ! empty($row['is_active']) ? 'jfn-chip-green' : 'jfn-chip-gray' ?>">
                                    <?= esc(! empty($row['is_active']) ? lang('Admin.standard_costs.status_active') : lang('Admin.standard_costs.status_inactive')) ?>
                                </span>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('master/standard-costs/' . $row['id']) ?>"><?= esc(lang('Admin.standard_costs.btn_view')) ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script>
window.SC_I18N = <?= json_encode([
    'confirm_continue' => lang('Admin.standard_costs.btn_confirm_continue'),
    'status_updated'   => lang('Admin.standard_costs.flash_status_updated'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-standard-cost-detail.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?php $this->endSection(); ?>
