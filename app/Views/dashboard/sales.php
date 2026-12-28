<?php
$kpi              = $kpi ?? [];
$recentOrders     = $recentOrders ?? [];
$returnWindows    = $returnWindows ?? [];
$activeReturns    = $activeReturns ?? [];
$alertSummary     = $alertSummary ?? ['revisi_count' => 0, 'revisi_so_number' => '', 'window_do_count' => 0];
$creditHeldDrafts = isset($creditHeldDrafts) && is_array($creditHeldDrafts) ? $creditHeldDrafts : [];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1 mb-1"><?= esc(lang('Sales.dashboard.sales_title')) ?></h1>
        <p class="jfn-caption mb-0"><?= esc(lang('Sales.dashboard.sales_subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('sales/orders/create') ?>" class="btn-jfn-primary">
            <i class="bi bi-plus-lg me-1"></i> <?= esc(lang('Sales.dashboard.create_so_btn')) ?>
        </a>
    </div>
</div>

<?php if (($alertSummary['revisi_count'] ?? 0) > 0 || ($alertSummary['window_do_count'] ?? 0) > 0): ?>
    <div class="jfn-sd-alert mt-3">
        <div>
            <i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>
            <strong><?= esc(lang('Sales.dashboard.alert_attention')) ?></strong>
            <?php if (($alertSummary['revisi_count'] ?? 0) > 0): ?>
                <?= esc(lang('Sales.dashboard.alert_revised', ['count' => (int) $alertSummary['revisi_count']])) ?>
                (<strong><?= esc($alertSummary['revisi_so_number']) ?></strong>)
            <?php endif; ?>
            <?php if (($alertSummary['revisi_count'] ?? 0) > 0 && ($alertSummary['window_do_count'] ?? 0) > 0): ?>
                <?= esc(lang('Sales.dashboard.alert_and')) ?>
            <?php endif; ?>
            <?php if (($alertSummary['window_do_count'] ?? 0) > 0): ?>
                <?= esc(lang('Sales.dashboard.alert_do_window', ['count' => (int) $alertSummary['window_do_count']])) ?>
            <?php endif; ?>
        </div>
        <a href="<?= site_url('sales/orders') ?>" class="fw-semibold text-decoration-none jfn-sd-alert-link">
            <?= esc(lang('Sales.dashboard.alert_view_detail')) ?>
        </a>
    </div>
<?php endif; ?>

<?php if ($creditHeldDrafts !== []): ?>
    <div class="jfn-card mt-3 border-warning">
        <div class="jfn-card-header">
            <h2 class="jfn-h3 mb-0"><i class="bi bi-wallet2 text-warning me-2"></i><?= esc(lang('Sales.dashboard.credit_hold_title')) ?></h2>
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

<div class="row g-3 mt-1" data-live-refresh-zone="d1-sales-dash-kpi" data-live-domain="D1">
    <div class="col-md-6 col-xl-3">
        <div class="jfn-sd-kpi">
            <div class="d-flex justify-content-between align-items-start">
                <span class="jfn-sd-kpi-title"><?= esc(lang('Sales.dashboard.kpi_month_total')) ?></span>
                <span class="jfn-sd-icon-box"><i class="bi bi-receipt"></i></span>
            </div>
            <div class="jfn-sd-kpi-val"><?= (int) ($kpi['so_month_total'] ?? 0) ?></div>
            <div class="jfn-sd-kpi-sub">
                <?= esc(lang('Sales.dashboard.kpi_month_sub', [
                    'reg' => (int) ($kpi['so_month_reguler'] ?? 0),
                    'rej' => (int) ($kpi['so_month_reject'] ?? 0),
                ])) ?>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="jfn-sd-kpi">
            <div class="d-flex justify-content-between align-items-start">
                <span class="jfn-sd-kpi-title"><?= esc(lang('Sales.dashboard.kpi_pending_title')) ?></span>
                <span class="jfn-sd-icon-box"><i class="bi bi-hourglass-split"></i></span>
            </div>
            <div class="jfn-sd-kpi-val"><?= (int) ($kpi['pending_total'] ?? 0) ?></div>
            <div class="jfn-sd-kpi-sub">
                <?= esc(lang('Sales.dashboard.kpi_pending_sub', [
                    'sub'  => (int) ($kpi['pending_submit'] ?? 0),
                    'warn' => (int) ($kpi['pending_warning'] ?? 0),
                ])) ?>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="jfn-sd-kpi jfn-sd-kpi--blue">
            <div class="d-flex justify-content-between align-items-start">
                <span class="jfn-sd-kpi-title"><?= esc(lang('Sales.dashboard.kpi_delivery_title')) ?></span>
                <span class="jfn-sd-icon-box"><i class="bi bi-truck"></i></span>
            </div>
            <div class="jfn-sd-kpi-val"><?= (int) ($kpi['in_delivery'] ?? 0) ?></div>
            <div class="jfn-sd-kpi-sub"><?= esc(lang('Sales.dashboard.kpi_delivery_sub')) ?></div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="jfn-sd-kpi jfn-sd-kpi--red">
            <div class="d-flex justify-content-between align-items-start">
                <span class="jfn-sd-kpi-title"><?= esc(lang('Sales.dashboard.kpi_return_title')) ?></span>
                <span class="jfn-sd-icon-box"><i class="bi bi-arrow-counterclockwise"></i></span>
            </div>
            <div class="jfn-sd-kpi-val"><?= (int) ($kpi['retur_total'] ?? 0) ?></div>
            <div class="jfn-sd-kpi-sub">
                <?= esc(lang('Sales.dashboard.kpi_return_sub', [
                    'qc'  => (int) ($kpi['retur_pending_qc'] ?? 0),
                    'rep' => (int) ($kpi['retur_replace'] ?? 0),
                ])) ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-xl-8">
        <div class="jfn-card h-100" data-live-refresh-zone="d1-sales-dash-so" data-live-domain="D1">
            <div class="jfn-card-header">
                <h2 class="jfn-h3 mb-0"><?= esc(lang('Sales.dashboard.recent_so_title')) ?></h2>
                <a href="<?= site_url('sales/orders') ?>" class="btn-jfn-secondary btn-jfn-sm">
                    <?= esc(lang('Sales.dashboard.view_all_so')) ?>
                </a>
            </div>
            <div class="jfn-table-wrap">
                <table class="jfn-table">
                    <thead>
                        <tr>
                            <th><?= esc(lang('Sales.dashboard.col_so_number')) ?></th>
                            <th><?= esc(lang('Sales.dashboard.col_type')) ?></th>
                            <th><?= esc(lang('Sales.dashboard.col_customer')) ?></th>
                            <th><?= esc(lang('Sales.dashboard.col_date')) ?></th>
                            <th class="jfn-num"><?= esc(lang('Sales.dashboard.col_net_value')) ?></th>
                            <th><?= esc(lang('Sales.dashboard.col_status')) ?></th>
                            <th class="text-end"><?= esc(lang('Sales.dashboard.col_action')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recentOrders === []): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4"><?= esc(lang('Sales.dashboard.recent_so_empty')) ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentOrders as $so): ?>
                                <?php
                                $st = (string) ($so['status'] ?? 'Draft');
                                $chip = match ($st) {
                                    'Approved', 'Fully Delivered', 'Completed' => 'jfn-chip-green',
                                    'Partially Delivered'                      => 'jfn-chip-blue',
                                    'Pending Approval'                         => 'jfn-chip-amber',
                                    default                                    => 'jfn-chip-gray',
                                };
                                $soType = strtoupper((string) ($so['so_type'] ?? 'REGULER'));
                                ?>
                                <tr>
                                    <td class="jfn-mono fw-semibold jfn-nowrap"><?= esc((string) $so['so_number']) ?></td>
                                    <td><span class="jfn-chip jfn-chip-gray"><?= esc($soType === 'REJECT' ? lang('Sales.so.type_reject') : lang('Sales.so.type_regular')) ?></span></td>
                                    <td><?= esc((string) ($so['customer_name'] ?? '-')) ?></td>
                                    <td class="jfn-mono jfn-nowrap"><?= ! empty($so['so_date']) ? date('d/m/Y', strtotime((string) $so['so_date'])) : '—' ?></td>
                                    <td class="jfn-num jfn-mono fw-semibold jfn-nowrap">Rp <?= number_format((float) ($so['net_amount'] ?? 0), 0, ',', '.') ?></td>
                                    <td class="jfn-nowrap">
                                        <span class="jfn-chip <?= $chip ?>"><?= esc($st) ?></span>
                                        <?php if ($st === 'Draft' && ! empty($so['revision_notes'])): ?>
                                            <i class="bi bi-chat-square-text text-warning ms-1" title="<?= esc((string) $so['revision_notes'], 'attr') ?>"></i>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end jfn-nowrap">
                                        <a href="<?= site_url('sales/orders/' . $so['id']) ?>" class="btn-jfn-secondary btn-jfn-sm" title="<?= esc(lang('Sales.dashboard.tip_detail'), 'attr') ?>">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <?php if ($st === 'Draft'): ?>
                                            <a href="<?= site_url('sales/orders/' . $so['id'] . '/edit') ?>" class="btn-jfn-secondary btn-jfn-sm" title="<?= esc(lang('Sales.dashboard.tip_edit_draft'), 'attr') ?>">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="jfn-card h-100" data-live-refresh-zone="d1-sales-dash-do-window" data-live-domain="D1">
            <div class="jfn-card-header flex-column align-items-start gap-1">
                <h2 class="jfn-h3 mb-0"><?= esc(lang('Sales.dashboard.do_window_title')) ?></h2>
                <span class="jfn-caption"><?= esc(lang('Sales.dashboard.do_window_sub')) ?></span>
            </div>

            <div class="d-flex flex-column gap-2 mt-2">
                <?php if ($returnWindows === []): ?>
                    <div class="text-muted small py-3 text-center"><?= esc(lang('Sales.dashboard.do_window_empty')) ?></div>
                <?php else: ?>
                    <?php foreach ($returnWindows as $do): ?>
                        <div class="jfn-sd-do-card">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="jfn-mono fw-bold" style="font-size: 14.5px;"><?= esc((string) $do['do_number']) ?></span>
                                <span class="jfn-sd-badge-timer <?= ! empty($do['is_urgent']) ? 'is-urgent' : '' ?>">
                                    <i class="bi bi-clock me-1"></i><?= esc((string) $do['remaining_text']) ?>
                                </span>
                            </div>
                            <div class="fw-medium mb-2" style="font-size: 14.5px; color: var(--jfn-text-primary);">
                                <?= esc((string) ($do['so_number'] ?? '-')) ?> &middot; <?= esc((string) ($do['customer_name'] ?? '-')) ?>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="jfn-caption"><?= esc(lang('Sales.dashboard.do_received_label', ['time' => (string) $do['received_label']])) ?></span>
                                <a href="<?= site_url('sales/returns/create?do_id=' . $do['id']) ?>" class="btn-jfn-secondary btn-jfn-sm">
                                    <?= esc(lang('Sales.dashboard.request_return_btn')) ?>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="jfn-card mt-3">
    <div class="jfn-card-header">
        <h2 class="jfn-h3 mb-0"><?= esc(lang('Sales.dashboard.active_ret_title')) ?></h2>
        <a href="<?= site_url('sales/returns') ?>" class="btn-jfn-secondary btn-jfn-sm">
            <?= esc(lang('Sales.dashboard.view_all_ret')) ?>
        </a>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Sales.dashboard.col_ret_number')) ?></th>
                    <th><?= esc(lang('Sales.dashboard.col_ret_ref')) ?></th>
                    <th><?= esc(lang('Sales.dashboard.col_ret_date')) ?></th>
                    <th><?= esc(lang('Sales.dashboard.col_status')) ?></th>
                    <th class="text-end"><?= esc(lang('Sales.dashboard.col_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($activeReturns === []): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4"><?= esc(lang('Sales.dashboard.active_ret_empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($activeReturns as $ret): ?>
                        <?php
                        $rSt = (string) ($ret['status'] ?? 'Draft');
                        $rChip = match (true) {
                            stripos($rSt, 'QC') !== false      => 'jfn-chip-amber',
                            stripos($rSt, 'Replace') !== false => 'jfn-chip-blue',
                            $rSt === 'Cancelled'               => 'jfn-chip-gray',
                            $rSt === 'Completed'               => 'jfn-chip-green',
                            default                            => 'jfn-chip-gray',
                        };
                        ?>
                        <tr>
                            <td class="jfn-mono fw-semibold"><?= esc((string) $ret['return_number']) ?></td>
                            <td class="jfn-mono small">
                                <?= esc((string) ($ret['do_number'] ?? '-')) ?> &middot; <?= esc((string) ($ret['so_number'] ?? '-')) ?>
                            </td>
                            <td class="jfn-mono">
                                <?= ! empty($ret['created_at']) ? \CodeIgniter\I18n\Time::parse((string) $ret['created_at'])->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') : '—' ?>
                            </td>
                            <td><span class="jfn-chip <?= $rChip ?>"><?= esc($rSt) ?></span></td>
                            <td class="text-end">
                                <a href="<?= site_url('sales/returns/' . $ret['id']) ?>" class="btn-jfn-secondary btn-jfn-sm">
                                    <?= esc(lang('Sales.dashboard.view_detail_btn')) ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>
