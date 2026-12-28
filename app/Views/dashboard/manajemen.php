<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$fmtRp = static fn(float|int|string $n): string => 'Rp ' . number_format((float) $n, 0, ',', '.');
$kpi                = $kpi ?? [];
$schemaReady        = (bool) ($schemaReady ?? true);
$direksiQueue       = is_array($direksiQueue ?? null) ? $direksiQueue : [];
$customerCreditRows = is_array($customerCreditRows ?? null) ? $customerCreditRows : [];
?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Sales.dashboard.exec_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0">
            <?= esc(lang('Sales.dashboard.exec_subtitle')) ?>
        </p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('reports/sales') ?>" class="btn-jfn-secondary">
            <i class="bi bi-bar-chart-line"></i> <?= esc(lang('Sales.dashboard.exec_btn_sales_report')) ?>
        </a>
        <a href="<?= site_url('audit/logs') ?>" class="btn-jfn-secondary">
            <i class="bi bi-shield-check"></i> <?= esc(lang('Sales.dashboard.exec_btn_activity_log')) ?>
        </a>
        <a href="<?= site_url('manager-so/so-approval') ?>" class="btn-jfn-primary">
            <i class="bi bi-check2-square"></i> <?= esc(lang('Sales.dashboard.exec_btn_approval_queue', ['count' => (int) ($kpi['direksi_queue_count'] ?? 0)])) ?>
        </a>
    </div>
</div>

<?php if (! $schemaReady): ?>
    <div class="jfn-alert jfn-alert-warning mt-3">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        <span>
            <strong><?= esc(lang('Sales.dashboard.exec_schema_warn_title')) ?></strong>
            <?= esc(lang('Sales.dashboard.exec_schema_warn_body')) ?>
        </span>
    </div>
<?php endif; ?>

<!-- 4 KPI Cards -->
<div class="row g-3 mt-1" data-live-refresh-zone="d1-manajemen-kpi" data-live-domain="D1">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--red">
            <div class="jfn-kpi-title">
                <span><?= esc(lang('Sales.dashboard.exec_kpi_queue')) ?></span>
                <i class="bi bi-shield-exclamation text-danger"></i>
            </div>
            <div class="jfn-kpi-value"><?= esc(lang('Sales.dashboard.exec_kpi_queue_val', ['count' => (int) ($kpi['direksi_queue_count'] ?? 0)])) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Sales.dashboard.exec_kpi_queue_sub')) ?></div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--green">
            <div class="jfn-kpi-title">
                <span><?= esc(lang('Sales.dashboard.exec_kpi_net_sales')) ?></span>
                <i class="bi bi-graph-up-arrow text-success"></i>
            </div>
            <div class="jfn-kpi-value" style="font-size: 22px;"><?= $fmtRp($kpi['net_sales_month'] ?? 0) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Sales.dashboard.exec_kpi_net_sales_sub', ['count' => (int) ($kpi['so_count_month'] ?? 0)])) ?></div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--amber">
            <div class="jfn-kpi-title">
                <span><?= esc(lang('Sales.dashboard.exec_kpi_arrears')) ?></span>
                <i class="bi bi-clock-history text-warning"></i>
            </div>
            <div class="jfn-kpi-value" style="font-size: 22px;"><?= $fmtRp($kpi['total_arrears'] ?? 0) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Sales.dashboard.exec_kpi_arrears_sub', ['count' => (int) ($kpi['overdue_do_count'] ?? 0)])) ?></div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
            <div class="jfn-kpi-title">
                <span><?= esc(lang('Sales.dashboard.exec_kpi_guarantee')) ?></span>
                <i class="bi bi-file-earmark-lock text-primary"></i>
            </div>
            <div class="jfn-kpi-value" style="font-size: 22px;"><?= $fmtRp($kpi['active_guarantee_total'] ?? 0) ?></div>
            <div class="jfn-kpi-caption"><?= esc(lang('Sales.dashboard.exec_kpi_guarantee_sub', ['count' => (int) ($kpi['active_guarantee_count'] ?? 0)])) ?></div>
        </div>
    </div>
</div>

<!-- Antrean Approval SO Direksi -->
<div class="jfn-card mt-3" data-live-refresh-zone="d1-manajemen-queue" data-live-domain="D1">
    <div class="jfn-card-header">
        <div>
            <h2 class="jfn-h3 mb-0"><?= esc(lang('Sales.dashboard.exec_queue_card_title')) ?></h2>
            <p class="jfn-caption mb-0 mt-1"><?= esc(lang('Sales.dashboard.exec_queue_card_sub')) ?></p>
        </div>
        <a href="<?= site_url('manager-so/so-approval') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Sales.dashboard.exec_btn_view_all')) ?></a>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Sales.dashboard.exec_col_so_no')) ?></th>
                    <th><?= esc(lang('Sales.dashboard.exec_col_date')) ?></th>
                    <th><?= esc(lang('Sales.dashboard.exec_col_customer')) ?></th>
                    <th><?= esc(lang('Sales.dashboard.exec_col_zone')) ?></th>
                    <th><?= esc(lang('Sales.dashboard.exec_col_reasons')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.dashboard.exec_col_total_net')) ?></th>
                    <th class="text-end"><?= esc(lang('Sales.dashboard.exec_col_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($direksiQueue === []): ?>
                    <tr>
                        <td colspan="7" class="jfn-empty-state"><?= esc(lang('Sales.dashboard.exec_queue_empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($direksiQueue as $so): ?>
                        <?php
                        $zone = strtoupper((string) ($so['hpp_zone'] ?? 'AMAN'));
                        $zoneLabel = match ($zone) {
                            'BAHAYA'     => lang('Sales.so.zone_danger'),
                            'PERINGATAN' => lang('Sales.so.zone_warning'),
                            default      => lang('Sales.so.zone_safe'),
                        };
                        $reasons = $so['approval_reasons'] ?? [];
                        if (is_string($reasons)) {
                            $decoded = json_decode($reasons, true);
                            $reasons = is_array($decoded) ? $decoded : [];
                        }
                        ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <a href="<?= site_url('manager-so/so-approval/' . $so['id']) ?>" class="jfn-doc-pill jfn-doc-so"><?= esc((string) $so['so_number']) ?></a>
                            </td>
                            <td class="jfn-mono jfn-nowrap"><?= formatDisplayWib(! empty($so['so_date']) ? (string) $so['so_date'] : null, 'd/m/Y', '—') ?></td>
                            <td>
                                <span class="jfn-doc-pill jfn-doc-code me-1"><?= esc((string) ($so['customer_code'] ?? '-')) ?></span>
                                <span class="fw-semibold"><?= esc((string) ($so['customer_name'] ?? '-')) ?></span>
                            </td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= $zone === 'BAHAYA' ? 'jfn-chip-red' : ($zone === 'PERINGATAN' ? 'jfn-chip-amber' : 'jfn-chip-green') ?>">
                                    <?= esc($zoneLabel) ?>
                                </span>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    <?php if (is_array($reasons) && $reasons !== []): ?>
                                        <?php foreach ($reasons as $r): ?>
                                            <span class="jfn-chip jfn-chip-amber"><?= esc((string) $r) ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="jfn-caption text-muted">—</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="jfn-num fw-bold jfn-mono"><?= $fmtRp($so['net_amount'] ?? 0) ?></td>
                            <td class="text-end jfn-nowrap">
                                <a href="<?= site_url('manager-so/so-approval/' . $so['id']) ?>" class="btn-jfn-primary btn-jfn-sm">
                                    <?= esc(lang('Sales.dashboard.exec_btn_review_decide')) ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Ringkasan Kredit & Tunggakan Customer -->
<div class="jfn-card mt-3">
    <div class="jfn-card-header">
        <div>
            <h2 class="jfn-h3 mb-0"><?= esc(lang('Sales.dashboard.exec_credit_card_title')) ?></h2>
            <p class="jfn-caption mb-0 mt-1"><?= esc(lang('Sales.dashboard.exec_credit_card_sub')) ?></p>
        </div>
        <a href="<?= site_url('sales/master/customers') ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Sales.dashboard.exec_btn_customers')) ?></a>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Sales.dashboard.exec_col_code')) ?></th>
                    <th><?= esc(lang('Sales.dashboard.exec_col_cust_name')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.dashboard.exec_col_term')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.dashboard.exec_col_credit_limit')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.dashboard.exec_col_exposure')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.dashboard.exec_col_arrears')) ?></th>
                    <th class="text-end"><?= esc(lang('Sales.dashboard.exec_col_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($customerCreditRows === []): ?>
                    <tr>
                        <td colspan="7" class="jfn-empty-state"><?= esc(lang('Sales.dashboard.exec_credit_empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($customerCreditRows as $c): ?>
                        <?php
                        $limit    = (float) ($c['credit_limit'] ?? 0);
                        $exposure = (float) ($c['credit_exposure'] ?? 0);
                        $arrears  = (float) ($c['arrears_amount'] ?? 0);
                        $isOver   = $exposure > $limit;
                        ?>
                        <tr>
                            <td><span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $c['code']) ?></span></td>
                            <td class="fw-semibold"><?= esc((string) $c['name']) ?></td>
                            <td class="jfn-num jfn-nowrap"><?= esc(lang('Sales.dashboard.exec_days_unit', ['count' => (int) ($c['payment_term_days'] ?? 14)])) ?></td>
                            <td class="jfn-num jfn-mono fw-semibold"><?= $fmtRp($limit) ?></td>
                            <td class="jfn-num jfn-mono <?= $isOver ? 'text-danger fw-bold' : '' ?>">
                                <?= $fmtRp($exposure) ?>
                                <?php if ($isOver): ?>
                                    <div><span class="jfn-chip jfn-chip-red"><?= esc(lang('Sales.dashboard.exec_over_limit_badge')) ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td class="jfn-num jfn-mono <?= $arrears > 0 ? 'text-danger fw-bold' : 'text-muted' ?>">
                                <?= $fmtRp($arrears) ?>
                            </td>
                            <td class="text-end jfn-nowrap">
                                <a href="<?= site_url('master/customers/' . $c['id'] . '/credit') ?>" class="btn-jfn-secondary btn-jfn-sm">
                                    <?= esc(lang('Sales.dashboard.exec_btn_manage_credit')) ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?= $this->endSection() ?>
