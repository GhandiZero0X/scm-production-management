<?php
$ret   = $ret ?? [];
$items = $items ?? [];
$st    = (string) ($ret['status'] ?? 'Pending QC');
$chipClass = match ($st) {
    'Approved', 'Completed' => 'jfn-chip-green',
    'Cancelled'             => 'jfn-chip-red',
    'Pending QC'            => 'jfn-chip-amber',
    'Verified Defect'       => 'jfn-chip-bluegray',
    default                 => 'jfn-chip-blue',
};
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <?php
        $backUrl   = (($roleCode ?? '') === 'manager_so' && $st === 'Verified Defect') ? site_url('manager-so/return-approval') : site_url('sales/returns');
        $backLabel = (($roleCode ?? '') === 'manager_so' && $st === 'Verified Defect') ? 'Kembali ke Antrean Retur' : 'Kembali ke Retur Penjualan';
        ?>
        <a href="<?= $backUrl ?>" class="btn-jfn-ghost btn-jfn-sm mb-2">
            <i class="bi bi-arrow-left"></i> <?= $backLabel ?>
        </a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="jfn-h1 mb-0 jfn-mono"><?= esc((string) ($ret['return_number'] ?? '-')) ?></h1>
            <span class="jfn-chip <?= $chipClass ?>"><?= esc($st) ?></span>
        </div>
    </div>
    <?php if (($roleCode ?? '') === 'manager_so' && $st === 'Verified Defect'): ?>
        <div class="jfn-page-actions">
            <form method="post" action="<?= site_url('manager-so/return-approval/' . $ret['id'] . '/approve') ?>" class="d-inline js-confirm-form"
                data-confirm-title="Konfirmasi ACC Retur Defect"
                data-confirm-msg="Setujui pengajuan retur <?= esc((string) $ret['return_number']) ?>? Status akan menjadi Approved dan diteruskan ke Gudang (WH-DEFECT).">
                <?= csrf_field() ?>
                <button type="submit" class="btn-jfn-primary">
                    <i class="bi bi-check2-circle"></i> ACC Verified Defect
                </button>
            </form>
        </div>
    <?php endif; ?>
</div>

<div class="row g-3 mt-1">
    <div class="col-md-6">
        <div class="jfn-card h-100">
            <div class="jfn-card-header">
                <h2 class="jfn-h2 mb-0">Informasi Header Retur</h2>
            </div>
            <div class="jfn-card-body">
                <div class="row g-3">
                    <div class="col-6">
                        <div class="jfn-kv-label">No. DO Acuan</div>
                        <div class="jfn-kv-value"><span class="jfn-doc-pill jfn-doc-do"><?= esc((string) ($ret['do_number'] ?? '-')) ?></span></div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label">No. SO</div>
                        <div class="jfn-kv-value"><span class="jfn-doc-pill jfn-doc-so"><?= esc((string) ($ret['so_number'] ?? '-')) ?></span></div>
                    </div>
                    <div class="col-12">
                        <div class="jfn-kv-label">Customer</div>
                        <div class="jfn-kv-value">
                            <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) ($ret['customer_code'] ?? '-')) ?></span>
                            <span class="fw-semibold ms-1"><?= esc((string) ($ret['customer_name'] ?? '-')) ?></span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label">DO Diterima</div>
                        <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib(! empty($ret['received_at']) ? (string) $ret['received_at'] : null, 'd/m/Y H:i', '—') ?></div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label">Diajukan Pada</div>
                        <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib(! empty($ret['submitted_at']) ? (string) $ret['submitted_at'] : null, 'd/m/Y H:i', '—') ?></div>
                    </div>
                    <div class="col-12">
                        <div class="jfn-kv-label">Keluhan Customer</div>
                        <div class="jfn-kv-value"><?= esc((string) ($ret['claim_notes'] ?? '—')) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="jfn-card h-100">
            <div class="jfn-card-header">
                <h2 class="jfn-h2 mb-0">Verifikasi QC &amp; Persetujuan</h2>
            </div>
            <div class="jfn-card-body">
                <div class="row g-3">
                    <div class="col-6">
                        <div class="jfn-kv-label">Diverifikasi QC Oleh</div>
                        <div class="jfn-kv-value"><?= esc((string) ($ret['qc_verified_by_name'] ?? '—')) ?></div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label">Waktu Verifikasi QC</div>
                        <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib(! empty($ret['qc_verified_at']) ? (string) $ret['qc_verified_at'] : null, 'd/m/Y H:i', '—') ?></div>
                    </div>
                    <div class="col-12">
                        <div class="jfn-kv-label">Catatan Verifikasi QC</div>
                        <div class="jfn-kv-value"><?= esc((string) ($ret['qc_verification_notes'] ?? '—')) ?></div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label">Disetujui Manager SO</div>
                        <div class="jfn-kv-value"><?= esc((string) ($ret['approved_by_name'] ?? '—')) ?></div>
                    </div>
                    <div class="col-6">
                        <div class="jfn-kv-label">Waktu Persetujuan</div>
                        <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib(! empty($ret['approved_at']) ? (string) $ret['approved_at'] : null, 'd/m/Y H:i', '—') ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="jfn-card mt-3">
    <div class="jfn-card-header">
        <h2 class="jfn-h2 mb-0">Detail Item Retur</h2>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Item FG</th>
                    <th>Satuan Klaim</th>
                    <th class="text-end">Qty Retur</th>
                    <th class="text-end">Qty Diterima Defect (WH-DEFECT)</th>
                    <th class="text-end">Qty Diganti (DO Pengganti)</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($items === []): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">Tidak ada item retur.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td>
                                <span class="jfn-doc-pill jfn-doc-code"><?= esc((string) $it['item_code']) ?></span>
                                <div class="fw-semibold mt-1"><?= esc((string) $it['item_name']) ?></div>
                            </td>
                            <td><span class="jfn-chip jfn-chip-gray"><?= esc((string) $it['unit_code']) ?></span></td>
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
