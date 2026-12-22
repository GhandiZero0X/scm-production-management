<?php
$returns = $returns ?? [];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Antrean Approval Retur Verified Defect</h1>
        <p class="jfn-caption mt-1 mb-0">ACC dokumen retur yang telah diverifikasi cacat oleh QC Inspector untuk diproses Return Receipt di Gudang (WH-DEFECT).</p>
    </div>
</div>

<div class="jfn-card mt-3" data-live-refresh-zone="d1-returns-approval" data-live-domain="D1">
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>No. RET</th>
                    <th>DO &amp; SO Asal</th>
                    <th>Customer</th>
                    <th>Flag &amp; Pengecualian</th>
                    <th>Hasil Verifikasi QC</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($returns === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Tidak ada pengajuan retur berstatus Verified Defect.</td>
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
                                    <span class="jfn-chip jfn-chip-red">&gt; 20% Kumulatif</span>
                                <?php endif; ?>
                                <?php if (! empty($r['has_below_min_order_qty'])): ?>
                                    <span class="jfn-chip jfn-chip-amber">&lt; 1.000 PCS</span>
                                <?php endif; ?>
                                <?php if (! empty($r['exception_notes'])): ?>
                                    <div class="jfn-caption mt-1"><?= esc((string) $r['exception_notes']) ?></div>
                                <?php elseif (empty($r['has_exceeds_qty_limit']) && empty($r['has_below_min_order_qty'])): ?>
                                    <span class="jfn-caption text-muted">Normal</span>
                                <?php endif; ?>
                            </td>
                            <td><?= esc((string) ($r['qc_verification_notes'] ?? '-')) ?></td>
                            <td class="text-end jfn-nowrap">
                                <a href="<?= site_url('sales/returns/' . $r['id']) ?>" class="btn-jfn-primary btn-jfn-sm">
                                    <i class="bi bi-eye"></i> Tinjau &amp; ACC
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