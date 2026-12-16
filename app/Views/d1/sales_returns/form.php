<?php
$returns  = $returns ?? [];
$roleCode = $roleCode ?? 'sales';
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Daftar Retur Penjualan (RET)</h1>
        <p class="jfn-caption mt-1 mb-0">Pengajuan klaim retur maksimal 24 jam sejak <code>received_at</code> DO tanpa unggah foto/video (verifikasi berbasis IR historis).</p>
    </div>
    <?php if ($roleCode === 'sales'): ?>
        <div class="jfn-page-actions">
            <a href="<?= site_url('sales/returns/create') ?>" class="btn-jfn-primary">
                <i class="bi bi-plus-lg"></i> Ajukan Retur (&le; 24 Jam)
            </a>
        </div>
    <?php endif; ?>
</div>

<div class="jfn-card mt-3">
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
                </tr>
            </thead>
            <tbody>
                <?php if ($returns === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Belum ada dokumen Retur Penjualan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($returns as $r): ?>
                        <?php
                        $st = (string) ($r['status'] ?? 'Pending QC');
                        $chipClass = match ($st) {
                            'Approved', 'Completed'              => 'jfn-chip-green',
                            'Cancelled'                          => 'jfn-chip-red',
                            'Verified Defect', 'Pending QC'      => 'jfn-chip-amber',
                            default                              => 'jfn-chip-blue',
                        };
                        ?>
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
                            <td class="jfn-mono jfn-nowrap"><?= ! empty($r['submitted_at']) ? date('d/m/Y H:i', strtotime((string) $r['submitted_at'])) : '—' ?></td>
                            <td><?= esc((string) ($r['qc_verification_notes'] ?: $r['claim_notes'] ?: '-')) ?></td>
                            <td><span class="jfn-chip <?= $chipClass ?>"><?= esc($st) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>