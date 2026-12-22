<?php
$returns  = $returns ?? [];
$roleCode = $roleCode ?? 'sales';
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/main.css') ?>" rel="stylesheet">
<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Daftar Retur Penjualan (RET)</h1>
        <p class="jfn-caption mt-1 mb-0">Pengajuan klaim retur maksimal 24 jam sejak <code>received_at</code> DO tanpa unggah foto/video (verifikasi berbasis IR historis)[cite: 3].</p>
    </div>
    <?php if ($roleCode === 'sales'): ?>
        <div class="jfn-page-actions">
            <a href="<?= site_url('sales/returns/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> Ajukan Retur (&le; 24 Jam)
            </a>
        </div>
    <?php endif; ?>
</div>

<div class="jfn-card mt-3" data-live-refresh-zone="d1-returns-list" data-live-domain="D1">
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>No. RET</th>
                    <th>DO &amp; SO Asal</th>
                    <th>Customer</th>
                    <th>Waktu Pengajuan</th>
                    <th>Catatan QC</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($returns === []): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Belum ada dokumen Retur Penjualan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($returns as $r): ?>
                        <?php
                        $st = (string) ($r['status'] ?? 'Pending QC');
                        $chipClass = match ($st) {
                            'Approved', 'Completed' => 'jfn-chip-green',
                            'Cancelled'             => 'jfn-chip-red',
                            'Pending QC'            => 'jfn-chip-amber',
                            'Verified Defect'       => 'jfn-chip-bluegray',
                            default                 => 'jfn-chip-blue',
                        };
                        $soUrl = ! empty($r['sales_order_id'])
                            ? site_url(($roleCode === 'manager_so' ? 'manager-so/so-approval/' : 'sales/orders/') . $r['sales_order_id'])
                            : '';
                        ?>
                        <tr>
                            <td class="jfn-nowrap"><a href="<?= site_url('sales/returns/' . $r['id']) ?>" class="jfn-doc-pill jfn-doc-ret"><?= esc((string) $r['return_number']) ?></a></td>
                            <td class="jfn-nowrap">
                                <div class="d-flex flex-column align-items-start gap-1">
                                    <span class="jfn-doc-pill jfn-doc-do"><?= esc((string) ($r['do_number'] ?? '-')) ?></span>
                                    <?php if ($soUrl !== ''): ?>
                                        <a href="<?= $soUrl ?>" class="jfn-doc-pill jfn-doc-so text-decoration-none">
                                            <?= esc((string) ($r['so_number'] ?? '-')) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="jfn-doc-pill jfn-doc-so"><?= esc((string) ($r['so_number'] ?? '-')) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) ($r['customer_code'] ?? '-')) ?></span>
                                <div class="fw-semibold"><?= esc((string) ($r['customer_name'] ?? '-')) ?></div>
                            </td>
                            <td class="jfn-mono jfn-nowrap"><?= formatDisplayWib(! empty($r['submitted_at']) ? (string) $r['submitted_at'] : null, 'd/m/Y H:i', '—') ?></td>
                            <td><?= esc((string) ($r['qc_verification_notes'] ?: $r['claim_notes'] ?: '-')) ?></td>
                            <td><span class="jfn-chip <?= $chipClass ?>"><?= esc($st) ?></span></td>
                            <td class="text-end jfn-nowrap">
                                <a href="<?= site_url('sales/returns/' . $r['id']) ?>" class="btn-jfn-secondary btn-jfn-sm" title="Detail Retur">
                                    <i class="bi bi-eye"></i>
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