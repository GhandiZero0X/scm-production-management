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

<div class="jfn-card mt-3">
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>No. RET</th>
                    <th>DO &amp; SO Asal</th>
                    <th>Customer</th>
                    <th>Hasil Verifikasi QC</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($returns === []): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">Tidak ada pengajuan retur berstatus Verified Defect.</td>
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
                            <td><?= esc((string) ($r['qc_verification_notes'] ?? '-')) ?></td>
                            <td class="text-end jfn-nowrap">
                                <form method="post" action="<?= site_url('manager-so/return-approval/' . $r['id'] . '/approve') ?>" data-jfn-lock-submit class="d-inline">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn-jfn-primary btn-jfn-sm">
                                        <i class="bi bi-check2-circle"></i> ACC Retur
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>