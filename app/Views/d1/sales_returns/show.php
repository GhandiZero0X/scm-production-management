<?php
$ret       = $ret ?? [];
$items     = $items ?? [];
$st        = (string) ($ret['status'] ?? 'Pending QC');
$chipClass = match ($st) {
    'Approved', 'Completed' => 'jfn-chip-green',
    'Cancelled'             => 'jfn-chip-red',
    'Pending QC'            => 'jfn-chip-amber',
    'Verified Defect'       => 'jfn-chip-bluegray',
    default                 => 'jfn-chip-blue',
};

$elapsedText = '—';
$rcvSnap = (string) ($ret['do_received_at_snapshot'] ?? $ret['received_at'] ?? '');
$subAt   = (string) ($ret['submitted_at'] ?? '');
if ($rcvSnap !== '' && $subAt !== '') {
    $rcvDt = \App\Libraries\AppClock::parseWib($rcvSnap);
    $subDt = \App\Libraries\AppClock::parseWib($subAt);
    if ($rcvDt !== null && $subDt !== null && $subDt->getTimestamp() >= $rcvDt->getTimestamp()) {
        $totalMins   = (int) floor(($subDt->getTimestamp() - $rcvDt->getTimestamp()) / 60);
        $days        = intdiv($totalMins, 1440);
        $hrs         = intdiv($totalMins % 1440, 60);
        $mins        = $totalMins % 60;
        $unitDays    = lang('Sales.returns.unit_days');
        $unitHours   = lang('Sales.returns.unit_hours');
        $unitMinutes = lang('Sales.returns.unit_minutes');
        $elapsedText = ($days > 0 ? "{$days} {$unitDays} " : '') . "{$hrs} {$unitHours} {$mins} {$unitMinutes}";
    }
}
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <?php
        $backUrl   = (($roleCode ?? '') === 'manager_sales' && $st === 'Verified Defect') ? site_url('manager-so/return-approval') : site_url('sales/returns');
        $backLabel = (($roleCode ?? '') === 'manager_sales' && $st === 'Verified Defect') ? lang('Sales.returns.back_to_queue') : lang('Sales.returns.back_to_list');
        ?>
        <a href="<?= $backUrl ?>" class="btn-jfn-ghost btn-jfn-sm mb-2">
            <i class="bi bi-arrow-left"></i> <?= esc($backLabel) ?>
        </a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="jfn-doc-pill jfn-doc-ret jfn-mono" style="font-size: 1.35rem; font-weight: 700; padding: 6px 14px; border-radius: 4px;"><?= esc((string) ($ret['return_number'] ?? '-')) ?></span>
            <span class="jfn-chip <?= $chipClass ?>"><?= esc(ui_status_label($st)) ?></span>
        </div>
    </div>
    <div class="jfn-page-actions">
        <?php if (! empty($ret['id'])): ?>
            <a href="<?= site_url('sales/returns/' . $ret['id'] . '/export-pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Sales.returns.btn_download_pdf')) ?>
            </a>
        <?php endif; ?>
        <?php if (($roleCode ?? '') === 'manager_sales' && $st === 'Verified Defect'): ?>
            <form method="post" action="<?= site_url('manager-so/return-approval/' . $ret['id'] . '/approve') ?>" class="d-inline js-confirm-form"
                data-confirm-title="<?= esc(lang('Sales.returns.confirm_acc_title'), 'attr') ?>"
                data-confirm-msg="<?= esc(lang('Sales.returns.confirm_acc_msg', ['ret' => (string) $ret['return_number']]), 'attr') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn-jfn-primary">
                    <i class="bi bi-check2-circle"></i> <?= esc(lang('Sales.returns.btn_acc_defect')) ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-md-6">
        <div class="jfn-card h-100">
            <div class="jfn-card-header">
                <h2 class="jfn-h2 mb-0"><?= esc(lang('Sales.returns.show_header_title')) ?></h2>
            </div>
            <div class="jfn-card-body">
                <div class="row g-3">
                    <div class="col-6">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.show_do_ref')) ?></div>
                        <div class="jfn-kv-value"><span class="jfn-doc-pill jfn-doc-do"><?= esc((string) ($ret['do_number'] ?? '-')) ?></span></div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.col_so_no')) ?></div>
                        <div class="jfn-kv-value"><span class="jfn-doc-pill jfn-doc-so"><?= esc((string) ($ret['so_number'] ?? '-')) ?></span></div>
                    </div>
                    <div class="col-12">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.col_customer')) ?></div>
                        <div class="jfn-kv-value">
                            <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) ($ret['customer_code'] ?? '-')) ?></span>
                            <span class="fw-semibold ms-1"><?= esc((string) ($ret['customer_name'] ?? '-')) ?></span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.show_do_received_snap')) ?></div>
                        <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib($rcvSnap !== '' ? $rcvSnap : null, 'd/m/Y H:i', '—') ?></div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.show_submitted_at')) ?></div>
                        <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib(! empty($ret['submitted_at']) ? (string) $ret['submitted_at'] : null, 'd/m/Y H:i', '—') ?></div>
                    </div>
                    <div class="col-12">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.show_elapsed')) ?></div>
                        <div class="jfn-kv-value"><span class="jfn-chip jfn-chip-gray"><i class="bi bi-clock"></i> <?= esc($elapsedText) ?></span></div>
                    </div>
                    <div class="col-12">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.show_complaint')) ?></div>
                        <div class="jfn-kv-value"><?= esc((string) ($ret['claim_notes'] ?? '—')) ?></div>
                    </div>
                    <?php if (! empty($ret['exception_notes'])): ?>
                        <div class="col-12">
                            <div class="jfn-kv-label text-warning"><?= esc(lang('Sales.returns.show_exception_notes')) ?></div>
                            <div class="jfn-kv-value p-2 rounded border border-warning bg-warning-subtle"><?= esc((string) $ret['exception_notes']) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="jfn-card h-100">
            <div class="jfn-card-header">
                <h2 class="jfn-h2 mb-0"><?= esc(lang('Sales.returns.show_qc_section')) ?></h2>
            </div>
            <div class="jfn-card-body">
                <div class="row g-3">
                    <div class="col-6">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.show_qc_by')) ?></div>
                        <div class="jfn-kv-value"><?= esc((string) ($ret['qc_verified_by_name'] ?? '—')) ?></div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.show_qc_at')) ?></div>
                        <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib(! empty($ret['qc_verified_at']) ? (string) $ret['qc_verified_at'] : null, 'd/m/Y H:i', '—') ?></div>
                    </div>
                    <div class="col-12">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.show_qc_notes')) ?></div>
                        <div class="jfn-kv-value"><?= esc((string) ($ret['qc_verification_notes'] ?? '—')) ?></div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.show_approved_by')) ?></div>
                        <div class="jfn-kv-value"><?= esc((string) ($ret['approved_by_name'] ?? '—')) ?></div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label"><?= esc(lang('Sales.returns.show_approved_at')) ?></div>
                        <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib(! empty($ret['approved_at']) ? (string) $ret['approved_at'] : null, 'd/m/Y H:i', '—') ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="jfn-card mt-3">
    <div class="jfn-card-header">
        <h2 class="jfn-h2 mb-0"><?= esc(lang('Sales.returns.show_items_title')) ?></h2>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Sales.returns.show_col_item')) ?></th>
                    <th><?= esc(lang('Sales.returns.show_col_unit_claim')) ?></th>
                    <th><?= esc(lang('Sales.returns.show_col_flag')) ?></th>
                    <th class="text-end"><?= esc(lang('Sales.returns.show_col_qty_ret')) ?></th>
                    <th class="text-end"><?= esc(lang('Sales.returns.show_col_qty_defect')) ?></th>
                    <th class="text-end"><?= esc(lang('Sales.returns.show_col_qty_replaced')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($items === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4"><?= esc(lang('Sales.returns.show_items_empty')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td>
                                <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $it['item_code']) ?></span>
                                <div class="fw-semibold mt-1"><?= esc((string) $it['item_name']) ?></div>
                            </td>
                            <?php
                            $excQty  = ! empty($it['exceeds_qty_limit']) && $it['exceeds_qty_limit'] !== 'f';
                            $belowMo = ! empty($it['below_min_order_qty']) && $it['below_min_order_qty'] !== 'f';
                            ?>
                            <td><span class="jfn-chip jfn-chip-gray"><?= esc((string) $it['unit_code']) ?></span></td>
                            <td>
                                <?php if ($excQty): ?>
                                    <span class="jfn-chip jfn-chip-red"><?= esc(lang('Sales.returns.flag_over_20')) ?></span>
                                <?php endif; ?>
                                <?php if ($belowMo): ?>
                                    <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Sales.returns.flag_under_1000')) ?></span>
                                <?php endif; ?>
                                <?php if (! $excQty && ! $belowMo): ?>
                                    <span class="jfn-caption text-muted"><?= esc(lang('Sales.returns.flag_normal')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end jfn-mono">
                                <div class="fw-semibold"><?= number_format((float) $it['qty_return'], 0, ',', '.') ?> <?= esc((string) $it['unit_code']) ?></div>
                                <div class="jfn-caption"><?= number_format((float) $it['qty_return_base'], 0, ',', '.') ?> PCS</div>
                            </td>
                            <td class="text-end jfn-mono">
                                <div><?= number_format((float) ($it['qty_received_defect'] ?? 0), 0, ',', '.') ?> <?= esc((string) $it['unit_code']) ?></div>
                                <div class="jfn-caption"><?= number_format((float) ($it['qty_received_defect_base'] ?? 0), 0, ',', '.') ?> PCS</div>
                            </td>
                            <td class="text-end jfn-mono">
                                <div><?= number_format((float) ($it['qty_replaced'] ?? 0), 0, ',', '.') ?> <?= esc((string) $it['unit_code']) ?></div>
                                <div class="jfn-caption"><?= number_format((float) ($it['qty_replaced_base'] ?? 0), 0, ',', '.') ?> PCS</div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>
