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
    'FG'            => [lang('Admin.items.type_fg'), 'jfn-chip-green'],
    'RM'            => [lang('Admin.items.type_rm'), 'jfn-chip-amber'],
    'QC_CONSUMABLE' => [lang('Admin.items.type_qc'), 'jfn-chip-blue'],
    'JASA'          => [lang('Admin.items.type_jasa'), 'jfn-chip-bluegray'],
];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Admin.items.title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.items.subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $qs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <?php $currentRole = strtolower(trim((string) session()->get('role_code'))); ?>
        <?php if ($currentRole !== 'sales'): ?>
            <a href="<?= site_url('admin/export/items') . ($qs !== '' ? '?' . $qs : '') ?>" class="btn-jfn-secondary">
                <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
            </a>
        <?php endif; ?>
        <?php if (in_array($currentRole, ['manager_sales', 'manajemen'], true)): ?>
            <a href="<?= site_url('master/export/items/pdf') . ($qs !== '' ? '?' . $qs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
            </a>
        <?php endif; ?>
        <?php if ($currentRole === 'admin_master'): ?>
            <a href="<?= site_url('admin/items/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> <?= esc(lang('Admin.items.add_btn')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ((string) session()->get('role_code') === 'admin_master'): ?>
<!-- Info Banner -->
<div class="jfn-alert jfn-alert-info d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div>
        <i class="bi bi-info-circle-fill me-2"></i>
        <?= esc(lang('Admin.items.info_banner')) ?>
    </div>
    <a href="<?= site_url('admin/unit-conversions') ?>" class="btn-jfn-secondary btn-jfn-sm">
        <i class="bi bi-arrow-left-right"></i> <?= esc(lang('Admin.items.btn_manage_conversions')) ?>
    </a>
</div>
<?php endif; ?>

<!-- 3 KPI Cards -->
<div class="row g-3">
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--green h-100">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.items.kpi_fg_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc(lang('Admin.items.item_unit', ['count' => (int) ($stats['FG'] ?? 0)])) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Admin.items.kpi_fg_caption')) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--amber h-100">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.items.kpi_rm_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc(lang('Admin.items.item_unit', ['count' => (int) ($stats['RM'] ?? 0)])) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Admin.items.kpi_rm_caption')) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="jfn-kpi-card jfn-kpi-card--blue h-100">
            <div class="jfn-kpi-title"><?= esc(lang('Admin.items.kpi_qc_jasa_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc(lang('Admin.items.item_unit', ['count' => (int) (($stats['QC_CONSUMABLE'] ?? 0) + ($stats['JASA'] ?? 0))])) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Admin.items.kpi_qc_jasa_caption', ['qc' => (int) ($stats['QC_CONSUMABLE'] ?? 0), 'jasa' => (int) ($stats['JASA'] ?? 0)])) ?></div>
        </div>
    </div>
</div>

<div class="jfn-card">
    <!-- Quick Type Tabs -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php
        $tabs = [
            ''              => lang('Admin.items.tab_all', ['count' => (int) ($stats['all'] ?? 0)]),
            'FG'            => lang('Admin.items.type_fg_full'),
            'RM'            => lang('Admin.items.type_rm_full'),
            'QC_CONSUMABLE' => lang('Admin.items.type_qc'),
            'JASA'          => lang('Admin.items.type_jasa'),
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
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="<?= esc(lang('Admin.items.search_ph'), 'attr') ?>">
        </div>
        <div class="col-lg-2">
            <select name="item_type" class="form-select">
                <option value=""><?= esc(lang('Admin.items.all_types')) ?></option>
                <option value="FG" <?= ($filters['item_type'] ?? '') === 'FG' ? 'selected' : '' ?>><?= esc(lang('Admin.items.type_fg_full')) ?></option>
                <option value="RM" <?= ($filters['item_type'] ?? '') === 'RM' ? 'selected' : '' ?>><?= esc(lang('Admin.items.type_rm_full')) ?></option>
                <option value="QC_CONSUMABLE" <?= ($filters['item_type'] ?? '') === 'QC_CONSUMABLE' ? 'selected' : '' ?>><?= esc(lang('Admin.items.type_qc')) ?></option>
                <option value="JASA" <?= ($filters['item_type'] ?? '') === 'JASA' ? 'selected' : '' ?>><?= esc(lang('Admin.items.type_jasa_short')) ?></option>
            </select>
        </div>
        <div class="col-lg-2">
            <select name="unit_id" class="form-select">
                <option value=""><?= esc(lang('Admin.items.all_units')) ?></option>
                <?php foreach ($units as $u): ?>
                    <option value="<?= esc((string) $u['id']) ?>" <?= (string) $u['id'] === ($filters['unit_id'] ?? '') ? 'selected' : '' ?>>
                        <?= esc((string) $u['code']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2">
            <select name="status" class="form-select">
                <option value=""><?= esc(lang('Common.labels.all_status')) ?></option>
                <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>><?= esc(lang('Common.status.active')) ?></option>
                <option value="inactive" <?= ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' ?>><?= esc(lang('Common.status.inactive')) ?></option>
            </select>
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary"><?= esc(lang('Common.actions.filter')) ?></button>
        </div>
    </form>

    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Admin.items.col_code')) ?></th>
                    <th><?= esc(lang('Admin.items.col_name')) ?></th>
                    <th><?= esc(lang('Admin.items.col_type')) ?></th>
                    <th><?= esc(lang('Admin.items.col_base_unit')) ?></th>
                    <th><?= esc(lang('Admin.items.col_shelf')) ?></th>
                    <th><?= esc(lang('Common.labels.status')) ?></th>
                    <?php if ((string) session()->get('role_code') === 'admin_master'): ?>
                        <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($items === []): ?>
                    <tr>
                        <td colspan="7" class="jfn-empty-state"><?= esc(lang('Admin.items.empty')) ?></td>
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
                                <?php if (($it['item_type'] ?? '') === 'FG' && ! empty($it['shelf_life_months'])): ?>
                                    <span class="jfn-chip jfn-chip-blue"><?= esc(lang('Admin.items.shelf_life_unit', ['months' => (int) $it['shelf_life_months']])) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($isActive): ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Common.status.active')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Common.status.inactive')) ?></span>
                                <?php endif; ?>
                            </td>
                            <?php if ((string) session()->get('role_code') === 'admin_master'): ?>
                                <td class="text-end jfn-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <a href="<?= site_url('admin/items/' . $it['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.edit')) ?></a>
                                        <form method="post" action="<?= site_url('admin/items/' . $it['id'] . '/toggle-status') ?>" class="d-inline js-confirm-form"
                                            data-confirm-title="<?= esc($isActive ? lang('Common.actions.deactivate') : lang('Common.actions.activate'), 'attr') ?>"
                                            data-confirm-msg="<?= esc(lang('Common.confirm.default_message'), 'attr') ?>">
                                            <?= csrf_field() ?>
                                            <?php if ($isActive): ?>
                                                <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm"><?= esc(lang('Common.actions.deactivate')) ?></button>
                                            <?php else: ?>
                                                <button type="submit" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Common.actions.activate')) ?></button>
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
    <div class="jfn-caption mt-3"><?= esc(lang('Admin.items.showing_count', ['count' => count($items)])) ?></div>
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
                confirmText: <?= json_encode(lang('Admin.common.confirm_continue')) ?>,
                variant: 'danger'
            });
            if (ok) form.submit();
        });
    });
</script>
<?php $this->endSection(); ?>
