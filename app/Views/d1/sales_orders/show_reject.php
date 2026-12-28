<?php
$order    = $order ?? [];
$items    = $order['items'] ?? [];
$related  = $order['related_docs'] ?? ['pros' => [], 'dos' => [], 'rets' => []];
$logs     = $order['audit_logs'] ?? [];
$roleCode = $roleCode ?? 'sales';
$status   = (string) ($order['status'] ?? 'Draft');
$zone     = (string) ($order['hpp_zone_status'] ?? 'ZONA_AMAN');
$backUrl  = $backUrl ?? site_url('sales/orders');

$totalBaseQty = '0.0000';
foreach ($items as $it) {
    $totalBaseQty = bcadd($totalBaseQty, (string) ($it['qty_ordered_base'] ?? '0'), 4);
}
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <a href="<?= esc($backUrl) ?>" class="jfn-back-link"><i class="bi bi-arrow-left"></i> Kembali ke Daftar</a>
        <div class="jfn-so-title-row">
            <h1 class="jfn-h1 jfn-mono text-success"><?= esc((string) $order['so_number']) ?></h1>
            <span class="jfn-chip jfn-chip-gray"><?= esc(ucfirst(strtolower((string) ($order['so_type'] ?? 'Reguler')))) ?></span>
            <span class="jfn-chip <?= $status === 'Approved' || $status === 'Fully Delivered' ? 'jfn-chip-green' : ($status === 'Pending Approval' ? 'jfn-chip-amber' : 'jfn-chip-blue') ?>">
                <?= esc($status) ?>
            </span>
            <span class="jfn-chip <?= $zone === 'ZONA_PERINGATAN' ? 'jfn-chip-amber' : ($zone === 'ZONA_BAHAYA' ? 'jfn-chip-red' : 'jfn-chip-green') ?>">
                <?= esc(str_replace('_', ' ', ucwords(strtolower($zone), '_'))) ?>
            </span>
        </div>
    </div>
    <div class="jfn-page-actions">
        <?php if ($roleCode === 'sales' && in_array($status, ['Draft', 'Draft - Perlu Revisi'], true)): ?>
            <a href="<?= site_url('sales/orders/' . $order['id'] . '/edit') ?>" class="btn-jfn-secondary">
                <i class="bi bi-pencil"></i> Ubah Draft
            </a>
        <?php endif; ?>
        <?php if (! empty($order['id'])): ?>
            <a href="<?= site_url('sales/orders/' . $order['id'] . '/export-pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> Unduh PDF
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($roleCode === 'manager_sales' && $status === 'Pending Approval'): ?>
    <div class="jfn-info-card jfn-info-card--amber">
        <div class="jfn-card-header">
            <h2 class="jfn-h3"><?= esc(lang('Sales.so.decision_title_manager')) ?></h2>
            <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Sales.so.decision_waiting_badge')) ?></span>
        </div>
        <form method="post" action="<?= site_url('manager-so/so-approval/' . $order['id'] . '/decide') ?>" data-jfn-lock-submit class="row g-2 align-items-end">
            <?= csrf_field() ?>
            <div class="col-lg-7">
                <label class="form-label jfn-label"><?= esc(lang('Sales.so.decision_notes_label')) ?></label>
                <input type="text" name="notes" class="form-control" placeholder="<?= esc(lang('Sales.so.decision_notes_ph'), 'attr') ?>">
            </div>
            <div class="col-lg-5 d-flex flex-wrap justify-content-lg-end gap-2">
                <button type="submit" name="decision" value="REVISE" class="btn-jfn-danger-outline">
                    <i class="bi bi-arrow-return-left"></i> <?= esc(lang('Sales.so.decision_btn_revise')) ?>
                </button>
                <button type="submit" name="decision" value="APPROVE" class="btn-jfn-primary">
                    <i class="bi bi-check2-circle"></i> <?= esc(lang('Sales.so.decision_btn_approve')) ?>
                </button>
            </div>
        </form>
    </div>
<?php endif; ?>

<div class="jfn-info-card">
    <div class="jfn-card-header">
        <h2 class="jfn-h3">Informasi Header Sales Order</h2>
    </div>
    <div class="row g-3">
        <div class="col-md-4">
            <div class="jfn-kv-label">Customer</div>
            <div class="jfn-kv-value">
                <span class="jfn-doc-pill jfn-doc-code me-1"><?= esc((string) ($order['customer_code'] ?? '-')) ?></span>
                <?= esc((string) ($order['customer_name'] ?? '-')) ?>
            </div>
        </div>
        <div class="col-md-4">
            <div class="jfn-kv-label">Tanggal SO</div>
            <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib((string) $order['order_date'], 'd/m/Y', '—') ?></div>
        </div>
        <div class="col-md-4">
            <div class="jfn-kv-label">Alamat Pengiriman</div>
            <div class="jfn-kv-value"><?= esc((string) ($order['shipping_address'] ?: '-')) ?></div>
        </div>
        <div class="col-md-4">
            <div class="jfn-kv-label">Dibuat Oleh</div>
            <div class="jfn-kv-value">
                <?= esc((string) ($order['created_by_name'] ?? 'Sales Staff')) ?>
                <?php if (! empty($order['created_at'])): ?>
                    <span class="jfn-caption">(<?= formatDisplayWib((string) $order['created_at'], 'd/m/Y H:i', '—') ?>)</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-md-4">
            <div class="jfn-kv-label">Disetujui Oleh</div>
            <div class="jfn-kv-value"><?= esc((string) ($order['approved_by_name'] ?? '—')) ?></div>
        </div>
        <div class="col-md-4">
            <div class="jfn-kv-label">Disetujui Pada</div>
            <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib(! empty($order['approved_at']) ? (string) $order['approved_at'] : null, 'd/m/Y H:i', '—') ?></div>
        </div>
    </div>
</div>

<div class="jfn-card">
    <div class="jfn-card-header">
        <h2 class="jfn-h3">Detail Item Sales Order (Multi-Satuan)</h2>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Item FG</th>
                    <th>Satuan &amp; Konversi</th>
                    <th class="jfn-num">Qty Pesan</th>
                    <th class="jfn-num">Qty Terkirim</th>
                    <th class="jfn-num">Sisa</th>
                    <th class="jfn-num">Harga Normal</th>
                    <th class="jfn-num">Diskon</th>
                    <th class="jfn-num">Harga Netto</th>
                    <th class="jfn-num">Subtotal Netto</th>
                    <th>Zona</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <?php
                    $factor = (float) ($it['conversion_factor_snapshot'] ?? 1);
                    $qtyOrd = (float) ($it['qty_ordered'] ?? 0);
                    $qtyDel = (float) ($it['qty_delivered'] ?? 0);
                    $qtyRem = max(0, $qtyOrd - $qtyDel);
                    $unitCode = (string) ($it['unit_code'] ?? 'PCS');
                    $normUnit = (float) ($it['normal_price_unit_snapshot'] ?? 0) * $factor;
                    $netBase = $factor > 0 ? ((float) ($it['net_unit_price'] ?? 0) / $factor) : 0;
                    $pct = $qtyOrd > 0 ? min(100, round(($qtyDel / $qtyOrd) * 100)) : 0;
                    ?>
                    <tr>
                        <td>
                            <span class="jfn-doc-pill jfn-doc-code mb-1"><?= esc((string) ($it['item_sku'] ?? '-')) ?></span>
                            <div class="fw-semibold"><?= esc((string) ($it['item_name'] ?? '-')) ?></div>
                        </td>
                        <td class="jfn-nowrap">
                            <span class="jfn-so-unit-pill"><?= esc($unitCode) ?> &bull; @<?= number_format($factor, 0, ',', '.') ?> PCS</span>
                        </td>
                        <td class="jfn-num">
                            <div class="fw-semibold"><?= number_format($qtyOrd, 0, ',', '.') ?> <?= esc($unitCode) ?></div>
                            <span class="jfn-so-submeta"><?= number_format((float) $it['qty_ordered_base'], 0, ',', '.') ?> PCS</span>
                        </td>
                        <td class="jfn-num">
                            <div class="fw-semibold"><?= number_format($qtyDel, 0, ',', '.') ?> <?= esc($unitCode) ?></div>
                            <span class="jfn-so-submeta"><?= number_format((float) $it['qty_delivered_base'], 0, ',', '.') ?> PCS</span>
                            <div class="jfn-progress mt-1">
                                <div class="jfn-progress-bar" style="width:<?= $pct ?>%;"></div>
                            </div>
                        </td>
                        <td class="jfn-num">
                            <div class="fw-semibold"><?= number_format($qtyRem, 0, ',', '.') ?> <?= esc($unitCode) ?></div>
                            <span class="jfn-so-submeta"><?= number_format(max(0, (float) $it['qty_ordered_base'] - (float) $it['qty_delivered_base']), 0, ',', '.') ?> PCS</span>
                        </td>
                        <td class="jfn-num">
                            <div class="jfn-mono">Rp <?= number_format($normUnit, 0, ',', '.') ?>/<?= esc($unitCode) ?></div>
                            <span class="jfn-so-submeta">Rp <?= number_format((float) ($it['normal_price_unit_snapshot'] ?? 0), 0, ',', '.') ?>/PCS</span>
                        </td>
                        <td class="jfn-num jfn-mono text-danger">
                            - Rp <?= number_format((float) ($it['discount_final_amount'] ?? 0), 0, ',', '.') ?>
                        </td>
                        <td class="jfn-num">
                            <div class="fw-semibold jfn-mono">Rp <?= number_format((float) ($it['net_unit_price'] ?? 0), 0, ',', '.') ?>/<?= esc($unitCode) ?></div>
                            <span class="jfn-so-submeta">Rp <?= number_format($netBase, 0, ',', '.') ?>/PCS</span>
                        </td>
                        <td class="jfn-num fw-bold jfn-mono">Rp <?= number_format((float) ($it['line_subtotal_net'] ?? 0), 0, ',', '.') ?></td>
                        <td class="jfn-nowrap">
                            <?php $iz = (string) ($it['item_zone'] ?? 'ZONA_AMAN'); ?>
                            <span class="jfn-chip <?= $iz === 'ZONA_PERINGATAN' ? 'jfn-chip-amber' : ($iz === 'ZONA_BAHAYA' ? 'jfn-chip-red' : 'jfn-chip-green') ?>">
                                <?= esc(str_replace('_', ' ', ucwords(strtolower($iz), '_'))) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="jfn-info-card h-100">
            <div class="jfn-card-header">
                <h2 class="jfn-h3">Dokumen Terkait &amp; Riwayat Status</h2>
            </div>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <?php foreach ($related['pros'] as $pro): ?>
                    <span class="jfn-doc-pill jfn-doc-pro"><?= esc((string) $pro['pro_number']) ?></span>
                <?php endforeach; ?>
                <?php foreach ($related['dos'] as $do): ?>
                    <span class="jfn-doc-pill jfn-doc-do"><?= esc((string) $do['do_number']) ?></span>
                <?php endforeach; ?>
                <?php foreach ($related['rets'] as $ret): ?>
                    <span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) $ret['return_number']) ?></span>
                <?php endforeach; ?>
                <?php if ($related['pros'] === [] && $related['dos'] === [] && $related['rets'] === []): ?>
                    <span class="jfn-caption">Belum ada dokumen hilir (PRO / DO / RET) yang terbit.</span>
                <?php endif; ?>
            </div>

            <ul class="jfn-timeline">
                <?php if ($logs === []): ?>
                    <li class="jfn-timeline-item is-current">
                        <div class="fw-semibold"><?= esc($status) ?></div>
                        <div class="jfn-caption">Status dokumen saat ini</div>
                    </li>
                <?php else: ?>
                    <?php foreach ($logs as $idx => $lg): ?>
                        <li class="jfn-timeline-item <?= $idx === 0 ? 'is-current' : 'is-done' ?>">
                            <div class="fw-semibold"><?= esc((string) $lg['action']) ?></div>
                            <div class="jfn-caption">
                                <?= formatDisplayWib(! empty($lg['created_at']) ? (string) $lg['created_at'] : null, 'd/m/Y H:i', '') ?>
                                &bull; <?= esc((string) ($lg['actor_username'] ?? 'Sistem')) ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="jfn-info-card h-100 d-flex flex-column justify-content-between">
            <div>
                <div class="jfn-card-header">
                    <h2 class="jfn-h3">Ringkasan Nilai Pesanan</h2>
                </div>
                <div class="jfn-so-totals-box">
                    <div class="jfn-so-totals-row">
                        <span class="text-muted">Penjualan Kotor</span>
                        <span class="jfn-mono fw-semibold">Rp <?= number_format((float) ($order['subtotal_amount'] ?? 0), 0, ',', '.') ?></span>
                    </div>
                    <div class="jfn-so-totals-row">
                        <span class="text-muted">Total Diskon</span>
                        <span class="jfn-mono">Rp <?= number_format((float) ($order['discount_amount'] ?? 0), 0, ',', '.') ?></span>
                    </div>
                    <div class="jfn-so-totals-row is-grand">
                        <span>Total Netto</span>
                        <span class="jfn-mono fs-5">Rp <?= number_format((float) ($order['total_amount'] ?? 0), 0, ',', '.') ?></span>
                    </div>
                </div>
            </div>
            <div class="jfn-caption mt-3">
                Target produksi D3 &amp; saldo WH-FG D2 otomatis dikonversi ke <?= number_format((float) $totalBaseQty, 0, ',', '.') ?> PCS.
            </div>
        </div>
    </div>
</div>

<?php $this->endSection(); ?>