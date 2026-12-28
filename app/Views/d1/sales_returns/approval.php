<?php
$returns = $returns ?? [];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Sales.returns.approval_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Sales.returns.approval_sub')) ?></p>
    </div>
</div>

<div class="jfn-card mt-3" data-live-refresh-zone="d1-returns-approval" data-live-domain="D1">
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Sales.returns.col_ret_no')) ?></th>
                    <th><?= esc(lang('Sales.returns.col_do_no')) ?> / <?= esc(lang('Sales.returns.col_so_no')) ?></th>
                    <th><?= esc(lang('Sales.returns.col_customer')) ?></th>
                    <th><?= esc(lang('Common.labels.notes')) ?></th>
                    <th><?= esc(lang('Sales.returns.col_qc')) ?></th>
                    <th class="text-end"><?= esc(lang('Common.labels.action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($returns === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4"><?= esc(lang('Sales.returns.empty_approval')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($returns as $r): ?>
                        <tr>
                            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) $r['return_number']) ?></span></td>
                            <td>
                                <span class="jfn-doc-pill jfn-doc-do"><?= esc((string) ($r['do_number'] ?? '-')) ?></span>
                                <div class="jfn-caption mt-1"><?= esc((string) ($r['so_number'] ?? '-')) ?></div>
                            </td>
                            <td>
                                <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) ($r['customer_code'] ?? '-')) ?></span>
                                <div class="fw-semibold"><?= esc((string) ($r['customer_name'] ?? '-')) ?></div>
                            </td>
                            <td>
                                <?php if (! empty($r['has_exceeds_qty_limit'])): ?>
                                    <span class="jfn-chip jfn-chip-red"><?= esc(lang('Sales.returns.flag_over_20')) ?></span>
                                <?php endif; ?>
                                <?php if (! empty($r['has_below_min_order_qty'])): ?>
                                    <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Sales.returns.flag_under_1000')) ?></span>
                                <?php endif; ?>
                                <?php if (! empty($r['exception_notes'])): ?>
                                    <div class="jfn-caption mt-1"><?= esc((string) $r['exception_notes']) ?></div>
                                <?php elseif (empty($r['has_exceeds_qty_limit']) && empty($r['has_below_min_order_qty'])): ?>
                                    <span class="jfn-caption text-muted"><?= esc(lang('Sales.returns.flag_normal')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= esc((string) ($r['qc_verification_notes'] ?? '-')) ?></td>
                            <td class="text-end jfn-nowrap">
                                <a href="<?= site_url('sales/returns/' . $r['id']) ?>" class="btn-jfn-primary btn-jfn-sm">
                                    <i class="bi bi-eye"></i> <?= esc(lang('Sales.returns.btn_review_acc')) ?>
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