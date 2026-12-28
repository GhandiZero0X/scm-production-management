<?php
$stats            = $stats ?? ['draft_revisi' => 0, 'pending_approval' => 0, 'in_progress' => 0, 'total_active_amount' => '0.00'];
$filters          = $filters ?? ['q' => '', 'so_type' => '', 'status' => '', 'customer_id' => '', 'start_date' => '', 'end_date' => ''];
$orders           = $orders ?? [];
$customers        = $customers ?? [];
$roleCode         = $roleCode ?? 'sales';
$creditHeldDrafts = isset($creditHeldDrafts) && is_array($creditHeldDrafts) ? $creditHeldDrafts : [];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Sales.so.index_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Sales.so.index_subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $soQs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '')); ?>
        <a href="<?= site_url('sales/orders/export-excel') . ($soQs !== '' ? '?' . $soQs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-file-earmark-excel"></i> <?= esc(ui_locale() === 'default' ? 'Export Excel' : lang('Common.actions.export_excel')) ?>
        </a>
        <a href="<?= site_url('sales/orders/export-pdf') . ($soQs !== '' ? '?' . $soQs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
            <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
        </a>
        <?php if ($roleCode === 'sales'): ?>
            <a href="<?= site_url('sales/orders/reject/create') ?>" class="btn-jfn-secondary">
                <i class="bi bi-plus-lg"></i> <?= esc(lang('Sales.so.add_reject_btn')) ?>
            </a>
            <a href="<?= site_url('sales/orders/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> <?= esc(lang('Sales.so.add_regular_btn')) ?>
            </a>
        <?php elseif ($roleCode === 'manager_sales'): ?>
            <a href="<?= site_url('manager-so/so-approval') ?>" class="btn-jfn-primary">
                <i class="bi bi-check2-square"></i> <?= esc(lang('Sales.so.approval_title')) ?> (<?= esc((string) $stats['pending_approval']) ?>)
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($creditHeldDrafts !== []): ?>
    <div class="jfn-card mt-3 border-warning">
        <div class="jfn-card-header">
            <h2 class="jfn-h3 mb-0"><i class="bi bi-wallet2 text-warning me-2"></i><?= esc(lang('Sales.so.credit_hold_title')) ?></h2>
            <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Sales.dashboard.credit_hold_count', ['count' => count($creditHeldDrafts)])) ?></span>
        </div>
        <div class="d-flex flex-column gap-2">
            <?php foreach ($creditHeldDrafts as $ch): ?>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 border rounded" style="background: var(--badge-warning-bg);">
                    <div>
                        <span class="jfn-doc-pill jfn-doc-so me-2"><?= esc($ch['so_number']) ?></span>
                        <strong><?= esc($ch['customer_name']) ?></strong>
                        <span class="jfn-chip ms-2 <?= $ch['state'] === 'READY' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>">
                            <?= esc($ch['label']) ?>
                        </span>
                        <?php if ((float) $ch['shortage_amount'] > 0): ?>
                            <span class="jfn-caption ms-2"><?= esc(lang('Sales.dashboard.credit_hold_short')) ?> <strong class="jfn-mono">Rp <?= number_format((float) $ch['shortage_amount'], 0, ',', '.') ?></strong></span>
                        <?php endif; ?>
                    </div>
                    <a href="<?= site_url('sales/orders/' . $ch['id']) ?>" class="btn-jfn-primary btn-jfn-sm">
                        <?= esc(lang('Sales.dashboard.open_so_btn')) ?>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-md-3">
        <div class="jfn-kpi-card jfn-kpi-card--slate">
            <div class="jfn-kpi-title"><?= esc(lang('Sales.so.kpi_draft_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc((string) $stats['draft_revisi']) ?> SO</div>
            <div class="jfn-kpi-caption"><?= esc(lang('Sales.so.kpi_draft_sub')) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
            <div class="jfn-kpi-title"><?= esc(lang('Sales.so.kpi_pending_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc((string) $stats['pending_approval']) ?> SO</div>
            <div class="jfn-kpi-caption"><?= esc(lang('Sales.so.kpi_pending_sub')) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
            <div class="jfn-kpi-title"><?= esc(lang('Sales.so.kpi_progress_title')) ?></div>
            <div class="jfn-kpi-value"><?= esc((string) $stats['in_progress']) ?> SO</div>
            <div class="jfn-kpi-caption"><?= esc(lang('Sales.so.kpi_progress_sub')) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="jfn-kpi-card jfn-kpi-card--gold">
            <div class="jfn-kpi-title"><?= esc(lang('Sales.so.kpi_active_val_title')) ?></div>
            <div class="jfn-kpi-value">Rp <?= number_format((float) $stats['total_active_amount'], 0, ',', '.') ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Sales.so.kpi_active_val_sub')) ?></div>
        </div>
    </div>
</div>

<div class="jfn-card">
    <form method="get" action="<?= site_url($roleCode === 'manager_sales' ? 'manager-so/sales-orders' : 'sales/orders') ?>" class="row g-2 mb-3">
        <div class="col-lg-3">
            <input type="text" name="q" class="form-control" value="<?= esc($filters['q']) ?>" placeholder="<?= esc(lang('Sales.so.search_ph'), 'attr') ?>">
        </div>
        <div class="col-lg-2">
            <select name="so_type" class="form-select">
                <option value=""><?= esc(lang('Sales.so.filter_all_type')) ?></option>
                <option value="REGULER" <?= $filters['so_type'] === 'REGULER' ? 'selected' : '' ?>><?= esc(lang('Sales.so.type_regular')) ?></option>
                <option value="REJECT" <?= $filters['so_type'] === 'REJECT' ? 'selected' : '' ?>><?= esc(lang('Sales.so.type_reject')) ?></option>
            </select>
        </div>
        <div class="col-lg-2">
            <select name="status" class="form-select">
                <option value=""><?= esc(lang('Sales.so.filter_all_status')) ?></option>
                <option value="DRAFT_REVISI" <?= $filters['status'] === 'DRAFT_REVISI' ? 'selected' : '' ?>><?= esc(lang('Sales.so.filter_draft_revisi')) ?></option>
                <option value="Pending Approval" <?= $filters['status'] === 'Pending Approval' ? 'selected' : '' ?>>Pending Approval</option>
                <option value="Approved" <?= $filters['status'] === 'Approved' ? 'selected' : '' ?>>Approved</option>
                <option value="Partially Delivered" <?= $filters['status'] === 'Partially Delivered' ? 'selected' : '' ?>>Partially Delivered</option>
                <option value="Fully Delivered" <?= $filters['status'] === 'Fully Delivered' ? 'selected' : '' ?>>Fully Delivered</option>
            </select>
        </div>
        <div class="col-lg-2">
            <select name="customer_id" class="form-select">
                <option value=""><?= esc(lang('Sales.so.filter_all_customer')) ?></option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?= esc((string) $c['id']) ?>" <?= (string) $c['id'] === $filters['customer_id'] ? 'selected' : '' ?>>
                        <?= esc((string) $c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2">
            <input type="date" name="start_date" class="form-control" value="<?= esc($filters['start_date']) ?>">
        </div>
        <div class="col-lg-1 d-grid">
            <button type="submit" class="btn-jfn-primary"><?= esc(lang('Sales.so.filter_btn')) ?></button>
        </div>
    </form>

    <div class="jfn-table-wrap" data-live-refresh-zone="d1-so-list" data-live-domain="D1">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Sales.so.col_so_number')) ?></th>
                    <th><?= esc(lang('Sales.so.col_date_short')) ?></th>
                    <th><?= esc(lang('Sales.so.col_customer')) ?></th>
                    <th><?= esc(lang('Sales.so.col_type_short')) ?></th>
                    <th><?= esc(lang('Sales.so.col_qty_unit')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.so.col_total')) ?></th>
                    <th><?= esc(lang('Sales.so.col_zone')) ?></th>
                    <th><?= esc(lang('Sales.so.col_status')) ?></th>
                    <th><?= esc(lang('Sales.so.col_delivery_progress')) ?></th>
                    <th class="text-end"><?= esc(lang('Sales.so.col_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($orders === []): ?>
                    <tr>
                        <td colspan="10" class="jfn-empty-state"><?= esc(lang('Sales.so.empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orders as $ord): ?>
                        <?php
                        $qs = $ord['qty_summary'] ?? [];
                        $ordBase = (float) ($qs['ordered_base'] ?? 0);
                        $delUnit = (float) ($qs['delivered_unit'] ?? 0);
                        $delBase = $delUnit <= 0 ? 0.0 : (float) ($qs['delivered_base'] ?? 0);
                        $pct = $ordBase > 0 ? min(100, round(($delBase / $ordBase) * 100)) : 0;
                        $zone = strtoupper((string) ($ord['hpp_zone'] ?? 'AMAN'));
                        $status = (string) ($ord['status'] ?? 'Draft');
                        $canEdit = ($roleCode === 'sales') && in_array($status, ['Draft', 'Draft - Perlu Revisi'], true);
                        $detailUrl = site_url(($roleCode === 'manager_sales' ? 'manager-so/so-approval/' : 'sales/orders/') . $ord['id']);
                        $soType = strtoupper((string) ($ord['so_type'] ?? 'REGULER'));
                        ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <a href="<?= $detailUrl ?>" class="jfn-doc-pill jfn-doc-so"><?= esc((string) $ord['so_number']) ?></a>
                            </td>
                            <td class="jfn-mono jfn-nowrap"><?= formatDisplayWib(! empty($ord['so_date']) ? (string) $ord['so_date'] : null, 'd/m/Y', '—') ?></td>
                            <td>
                                <span class="jfn-doc-pill jfn-doc-code mb-1"><?= esc((string) ($ord['customer_code'] ?? '-')) ?></span>
                                <div class="fw-semibold"><?= esc((string) ($ord['customer_name'] ?? '-')) ?></div>
                            </td>
                            <td><span class="jfn-chip jfn-chip-gray"><?= esc($soType === 'REJECT' ? lang('Sales.so.type_reject') : lang('Sales.so.type_regular')) ?></span></td>
                            <td class="jfn-nowrap">
                                <div class="fw-semibold"><?= number_format((float) ($qs['ordered_unit'] ?? 0), 0, ',', '.') ?> <?= esc((string) ($qs['unit_code'] ?? 'PCS')) ?></div>
                                <span class="jfn-so-submeta"><?= number_format($ordBase, 0, ',', '.') ?> PCS</span>
                            </td>
                            <td class="jfn-num fw-bold jfn-mono">Rp <?= number_format((float) ($ord['net_amount'] ?? $ord['total_amount'] ?? 0), 0, ',', '.') ?></td>
                            <td class="jfn-nowrap">
                                <?php if ($soType === 'REJECT'): ?>
                                    <span class="text-muted">—</span>
                                <?php elseif ($zone === 'BAHAYA' || $zone === 'ZONA_BAHAYA'): ?>
                                    <span class="jfn-chip jfn-chip-red"><?= esc(lang('Sales.so.zone_danger')) ?></span>
                                <?php elseif ($zone === 'PERINGATAN' || $zone === 'ZONA_PERINGATAN'): ?>
                                    <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Sales.so.zone_warning')) ?></span>
                                <?php else: ?>
                                    <span class="jfn-chip jfn-chip-green"><?= esc(lang('Sales.so.zone_safe')) ?></span>
                                <?php endif; ?>
                                <?php if (! empty($ord['approval_level'])): ?>
                                    <div class="jfn-so-submeta mt-1"><?= esc((string) $ord['approval_level']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="jfn-nowrap">
                                <?php
                                $stClass = match ($status) {
                                    'Approved' => 'jfn-chip-green',
                                    'Fully Delivered' => 'jfn-chip-green-outline',
                                    'Pending Approval', 'Draft - Perlu Revisi' => 'jfn-chip-amber',
                                    'Submitted' => 'jfn-chip-bluegray',
                                    'Partially Delivered' => 'jfn-chip-blue',
                                    'Cancelled' => 'jfn-chip-red',
                                    default => 'jfn-chip-gray',
                                };
                                ?>
                                <span class="jfn-chip <?= $stClass ?>"><?= esc($status) ?></span>
                            </td>
                            <td style="min-width:130px;">
                                <div class="fw-semibold jfn-mono" style="font-size: 14px;">
                                    <?= number_format((float) ($qs['delivered_unit'] ?? 0), 0, ',', '.') ?> / <?= number_format((float) ($qs['ordered_unit'] ?? 0), 0, ',', '.') ?> <?= esc((string) ($qs['unit_code'] ?? 'PCS')) ?>
                                </div>
                                <div class="jfn-so-submeta mb-1"><?= number_format($delBase, 0, ',', '.') ?> / <?= number_format($ordBase, 0, ',', '.') ?> PCS</div>
                                <div class="jfn-progress">
                                    <div class="jfn-progress-bar" style="width:<?= $pct ?>%;"></div>
                                </div>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="<?= $detailUrl ?>" class="btn-jfn-secondary btn-jfn-sm" title="<?= esc(lang('Sales.so.tip_detail'), 'attr') ?>"><i class="bi bi-eye"></i></a>
                                    <?php if ($canEdit): ?>
                                        <a href="<?= site_url('sales/orders/' . $ord['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm" title="<?= esc(lang('Sales.so.tip_edit_draft'), 'attr') ?>"><i class="bi bi-pencil"></i></a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>
