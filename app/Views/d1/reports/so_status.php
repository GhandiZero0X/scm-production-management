<?php
$filters   = $filters ?? [];
$kpi       = $kpi ?? [];
$rows      = $rows ?? [];
$customers = $customers ?? [];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Sales.reports.so_status_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Sales.reports.so_status_sub')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $repQs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '' && $v !== 0 && $v !== '0')); ?>
        <a href="<?= site_url('reports/so-status/export-excel') . ($repQs !== '' ? '?' . $repQs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-file-earmark-excel"></i> <?= esc(ui_locale() === 'default' ? 'Export Excel' : lang('Common.actions.export_excel')) ?>
        </a>
        <a href="<?= site_url('reports/so-status/export-pdf') . ($repQs !== '' ? '?' . $repQs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
            <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
        </a>
    </div>
</div>

<!-- Filter Bar -->
<div class="jfn-card mt-3">
    <form method="get" action="<?= site_url('reports/so-status') ?>" class="row g-2 align-items-end">
        <div class="col-md-2">
            <label class="form-label jfn-label"><?= esc(lang('Common.labels.date_from')) ?></label>
            <input type="date" name="start_date" class="form-control" value="<?= esc((string) ($filters['start_date'] ?? '')) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label jfn-label"><?= esc(lang('Common.labels.date_to')) ?></label>
            <input type="date" name="end_date" class="form-control" value="<?= esc((string) ($filters['end_date'] ?? '')) ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label jfn-label"><?= esc(lang('Common.labels.customer')) ?></label>
            <select name="customer_id" class="form-select">
                <option value="0"><?= esc(lang('Sales.reports.filter_all')) ?></option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (int) ($filters['customer_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                        <?= esc((string) $c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label jfn-label"><?= esc(lang('Sales.reports.filter_so_status')) ?></label>
            <select name="status" class="form-select">
                <option value=""><?= esc(lang('Sales.reports.filter_all')) ?></option>
                <?php foreach (['Draft', 'Submitted', 'Pending Approval', 'Approved', 'Partially Delivered', 'Fully Delivered'] as $stOpt): ?>
                    <option value="<?= esc($stOpt) ?>" <?= ($filters['status'] ?? '') === $stOpt ? 'selected' : '' ?>><?= esc(ui_status_label($stOpt)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-1">
            <label class="form-label jfn-label"><?= esc(lang('Sales.reports.filter_so_type')) ?></label>
            <select name="so_type" class="form-select">
                <option value=""><?= esc(lang('Sales.reports.filter_all')) ?></option>
                <option value="REGULER" <?= ($filters['so_type'] ?? '') === 'REGULER' ? 'selected' : '' ?>><?= esc(lang('Sales.so.type_regular')) ?></option>
                <option value="REJECT" <?= ($filters['so_type'] ?? '') === 'REJECT' ? 'selected' : '' ?>><?= esc(lang('Sales.so.type_reject')) ?></option>
            </select>
        </div>
        <div class="col-md-2 d-flex justify-content-end">
            <button type="submit" class="btn-jfn-primary w-100"><?= esc(lang('Sales.reports.filter_btn')) ?></button>
        </div>
    </form>
</div>

<!-- 4 KPI Cards -->
<div class="row g-3 mt-1">
    <div class="col-md-3">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
            <div class="jfn-kpi-label"><?= esc(lang('Sales.reports.kpi_ordered')) ?></div>
            <div class="jfn-kpi-value"><?= number_format((float) ($kpi['ordered_base'] ?? 0), 0, ',', '.') ?> pcs</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="jfn-kpi-card jfn-kpi-card--green">
            <div class="jfn-kpi-label"><?= esc(lang('Sales.reports.kpi_delivered')) ?></div>
            <div class="jfn-kpi-value"><?= number_format((float) ($kpi['delivered_base'] ?? 0), 0, ',', '.') ?> pcs</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="jfn-kpi-card jfn-kpi-card--red">
            <div class="jfn-kpi-label"><?= esc(lang('Sales.reports.kpi_remaining')) ?></div>
            <div class="jfn-kpi-value"><?= number_format((float) ($kpi['remaining_base'] ?? 0), 0, ',', '.') ?> pcs</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="jfn-kpi-card jfn-kpi-card--gold">
            <div class="jfn-kpi-label"><?= esc(lang('Sales.reports.kpi_fulfillment_pct')) ?></div>
            <div class="jfn-kpi-value"><?= number_format((float) ($kpi['fulfillment_pct'] ?? 0), 1, ',', '.') ?>%</div>
        </div>
    </div>
</div>

<!-- Table -->
<div class="jfn-card mt-3">
    <div class="jfn-card-header d-flex justify-content-between align-items-center">
        <div>
            <h2 class="jfn-h2 mb-0"><?= esc(lang('Sales.reports.tbl_so_status_title')) ?> <span class="jfn-chip jfn-chip-gray ms-2"><?= esc(lang('Sales.reports.so_items_count', ['count' => count($rows)])) ?></span></h2>
        </div>
        <span class="jfn-caption"><?= esc(lang('Sales.reports.so_status_source')) ?></span>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Sales.reports.th_so_number')) ?></th>
                    <th><?= esc(lang('Sales.reports.th_so_date')) ?></th>
                    <th><?= esc(lang('Sales.reports.th_type')) ?></th>
                    <th><?= esc(lang('Sales.reports.th_customer')) ?></th>
                    <th><?= esc(lang('Sales.reports.th_item_fg')) ?></th>
                    <th class="text-end"><?= esc(lang('Sales.reports.th_qty_ordered')) ?></th>
                    <th class="text-end"><?= esc(lang('Sales.reports.th_qty_delivered')) ?></th>
                    <th class="text-end"><?= esc(lang('Sales.reports.th_qty_remaining')) ?></th>
                    <th style="min-width:130px;"><?= esc(lang('Sales.reports.th_progress')) ?></th>
                    <th><?= esc(lang('Sales.reports.th_so_status')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted py-4"><?= esc(lang('Sales.reports.so_status_empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php
                        $st = (string) ($r['status'] ?? 'Draft');
                        $stClass = match ($st) {
                            'Approved'            => 'jfn-chip-green',
                            'Fully Delivered'     => 'jfn-chip-green-outline',
                            'Partially Delivered' => 'jfn-chip-blue',
                            'Pending Approval'    => 'jfn-chip-amber',
                            'Submitted'           => 'jfn-chip-bluegray',
                            default               => 'jfn-chip-gray',
                        };
                        $soType = strtoupper((string) ($r['so_type'] ?? 'REGULER'));
                        ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <a href="<?= site_url('sales/orders/' . $r['sales_order_id']) ?>" class="jfn-doc-pill jfn-doc-so"><?= esc((string) $r['so_number']) ?></a>
                            </td>
                            <td class="jfn-mono jfn-nowrap"><?= formatDisplayWib((string) $r['so_date'], 'd/m/Y', '—') ?></td>
                            <td><span class="jfn-chip jfn-chip-gray"><?= esc($soType === 'REJECT' ? lang('Sales.so.type_reject') : lang('Sales.so.type_regular')) ?></span></td>
                            <td><?= esc((string) $r['customer_name']) ?></td>
                            <td class="fw-semibold"><?= esc((string) $r['item_name']) ?></td>
                            <td class="text-end jfn-mono">
                                <div><?= number_format((float) $r['qty_ordered'], 0, ',', '.') ?> <?= esc((string) $r['unit_code']) ?></div>
                                <div class="jfn-caption"><?= number_format((float) $r['qty_ordered_base'], 0, ',', '.') ?> PCS</div>
                            </td>
                            <td class="text-end jfn-mono">
                                <div><?= number_format((float) $r['qty_delivered'], 0, ',', '.') ?> <?= esc((string) $r['unit_code']) ?></div>
                                <div class="jfn-caption"><?= number_format((float) $r['qty_delivered_base_eff'], 0, ',', '.') ?> PCS</div>
                            </td>
                            <td class="text-end jfn-mono">
                                <div><?= number_format((float) $r['qty_remaining_unit'], 0, ',', '.') ?> <?= esc((string) $r['unit_code']) ?></div>
                                <div class="jfn-caption"><?= number_format((float) $r['qty_remaining_base'], 0, ',', '.') ?> PCS</div>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="jfn-progress flex-grow-1">
                                        <div class="jfn-progress-bar" style="width:<?= (float) $r['progress_pct'] ?>%;"></div>
                                    </div>
                                    <span class="jfn-mono fw-semibold" style="font-size: 14px;"><?= number_format((float) $r['progress_pct'], 0) ?>%</span>
                                </div>
                            </td>
                            <td class="jfn-nowrap"><span class="jfn-chip <?= $stClass ?>"><?= esc(ui_status_label($st)) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if ($rows !== []): ?>
                <tfoot>
                    <tr class="fw-bold" style="background-color: var(--jfn-surface-subtle);">
                        <td colspan="5"><?= esc(lang('Sales.reports.total_so_items', ['count' => count($rows)])) ?></td>
                        <td class="text-end jfn-mono"><?= number_format((float) ($kpi['ordered_base'] ?? 0), 0, ',', '.') ?> PCS</td>
                        <td class="text-end jfn-mono text-success"><?= number_format((float) ($kpi['delivered_base'] ?? 0), 0, ',', '.') ?> PCS</td>
                        <td class="text-end jfn-mono text-danger"><?= number_format((float) ($kpi['remaining_base'] ?? 0), 0, ',', '.') ?> PCS</td>
                        <td class="jfn-mono"><?= number_format((float) ($kpi['fulfillment_pct'] ?? 0), 1, ',', '.') ?>%</td>
                        <td></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>
