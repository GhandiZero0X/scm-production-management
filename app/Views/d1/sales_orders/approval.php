<?php
$orders   = isset($orders) && is_array($orders) ? $orders : [];
$filters  = isset($filters) && is_array($filters) ? $filters : [];
$roleCode = (string) ($roleCode ?? session('role_code') ?? 'manager_sales');
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Sales.so.approval_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Sales.so.approval_sub')) ?></p>
    </div>
</div>

<form method="get" action="<?= site_url('manager-so/so-approval') ?>" class="jfn-card mt-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label jfn-label"><?= esc(lang('Common.labels.search')) ?></label>
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="<?= esc(lang('Sales.so.search_ph'), 'attr') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label jfn-label"><?= esc(lang('Common.labels.date_from')) ?></label>
            <input type="date" name="start_date" class="form-control" value="<?= esc((string) ($filters['start_date'] ?? '')) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label jfn-label"><?= esc(lang('Common.labels.date_to')) ?></label>
            <input type="date" name="end_date" class="form-control" value="<?= esc((string) ($filters['end_date'] ?? '')) ?>">
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn-jfn-primary w-100"><?= esc(lang('Common.actions.filter')) ?></button>
            <a href="<?= site_url('manager-so/so-approval') ?>" class="btn-jfn-ghost"><?= esc(lang('Common.actions.reset')) ?></a>
        </div>
    </div>
</form>

<div class="jfn-card mt-3" data-live-refresh-zone="d1-so-approval" data-live-domain="D1">
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Sales.so.col_so_number')) ?></th>
                    <th><?= esc(lang('Sales.so.col_date')) ?></th>
                    <th><?= esc(lang('Sales.so.col_customer')) ?></th>
                    <th><?= esc(lang('Sales.so.col_type')) ?></th>
                    <th><?= esc(lang('Sales.so.col_status')) ?></th>
                    <th><?= esc(lang('Sales.so.col_zone')) ?></th>
                    <th><?= esc(lang('Sales.so.col_level')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.so.col_total')) ?></th>
                    <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($orders === []): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4"><?= esc(lang('Sales.so.empty_approval')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orders as $ord): ?>
                        <?php
                        $soType    = strtoupper((string) ($ord['so_type'] ?? 'REGULER'));
                        $soDateVal = (string) ($ord['so_date'] ?? $ord['order_date'] ?? '');
                        $rawZone   = strtoupper((string) ($ord['hpp_zone'] ?? $ord['hpp_zone_status'] ?? 'AMAN'));
                        $zone      = match ($rawZone) {
                            'BAHAYA', 'ZONA_BAHAYA'         => 'BAHAYA',
                            'PERINGATAN', 'ZONA_PERINGATAN' => 'PERINGATAN',
                            default                         => 'AMAN',
                        };
                        $approvalLevel = strtoupper(trim((string) ($ord['approval_level'] ?? 'MANAGER_SO')));
                        $netAmt    = (float) ($ord['net_amount'] ?? $ord['total_amount'] ?? 0);
                        $detailUrl = site_url('manager-so/so-approval/' . $ord['id']);
                        ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <a href="<?= $detailUrl ?>" class="jfn-doc-pill jfn-doc-so"><?= esc((string) ($ord['so_number'] ?? '-')) ?></a>
                            </td>
                            <td class="jfn-mono jfn-nowrap"><?= formatDisplayWib($soDateVal !== '' ? $soDateVal : null, 'd/m/Y', '—') ?></td>
                            <td>
                                <span class="jfn-doc-pill jfn-doc-code mb-1"><?= esc((string) ($ord['customer_code'] ?? '-')) ?></span>
                                <div class="fw-semibold"><?= esc((string) ($ord['customer_name'] ?? '-')) ?></div>
                            </td>
                            <td><span class="jfn-chip jfn-chip-gray"><?= esc($soType === 'REJECT' ? lang('Sales.so.type_reject') : lang('Sales.so.type_regular')) ?></span></td>
                            <td><span class="jfn-chip jfn-chip-amber"><?= esc((string) ($ord['status'] ?? 'Pending Approval')) ?></span></td>
                            <td>
                                <?php if ($soType === 'REJECT'): ?>
                                    <span class="jfn-chip jfn-chip-gray">—</span>
                                <?php else: ?>
                                    <span class="jfn-chip <?= $zone === 'PERINGATAN' ? 'jfn-chip-amber' : ($zone === 'BAHAYA' ? 'jfn-chip-red' : 'jfn-chip-green') ?>">
                                        <?= esc($zone === 'PERINGATAN' ? lang('Sales.so.zone_warning') : ($zone === 'BAHAYA' ? lang('Sales.so.zone_danger') : lang('Sales.so.zone_safe'))) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="jfn-chip <?= $approvalLevel === 'DIREKSI' ? 'jfn-chip-red' : ($approvalLevel === 'MANAGER_SO' ? 'jfn-chip-amber' : 'jfn-chip-green') ?>">
                                    <?= esc($approvalLevel) ?>
                                </span>
                            </td>
                            <td class="jfn-num fw-semibold jfn-mono">Rp <?= number_format($netAmt, 0, ',', '.') ?></td>
                            <td class="text-end jfn-nowrap">
                                <a href="<?= $detailUrl ?>" class="btn-jfn-secondary btn-jfn-sm"><?= esc(lang('Sales.so.btn_review')) ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>