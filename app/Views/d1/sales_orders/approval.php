<?php $this->extend('layouts/admin_shell'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Antrean Approval Sales Order</h1>
        <p class="jfn-caption mt-1 mb-0">Tinjau pengajuan Sales Order (termasuk Zona Peringatan) sebelum diteruskan ke produksi D3 atau pengiriman D4.</p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('manager-so/sales-orders') ?>" class="btn-jfn-secondary">Semua Sales Order</a>
    </div>
</div>

<div class="jfn-card">
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>No. SO</th>
                    <th>Tanggal</th>
                    <th>Customer</th>
                    <th>Zona HPP</th>
                    <th class="jfn-num">Total Netto</th>
                    <th class="text-end">Tindakan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr>
                        <td colspan="6" class="jfn-empty-state">Tidak ada Sales Order menunggu persetujuan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orders as $ord): ?>
                        <?php $zone = (string) ($ord['hpp_zone_status'] ?? 'ZONA_PERINGATAN'); ?>
                        <tr>
                            <td class="jfn-nowrap">
                                <a href="<?= site_url('manager-so/so-approval/' . $ord['id']) ?>" class="jfn-doc-pill jfn-doc-so"><?= esc((string) $ord['so_number']) ?></a>
                            </td>
                            <td class="jfn-mono jfn-nowrap"><?= date('d/m/Y', strtotime((string) $ord['order_date'])) ?></td>
                            <td>
                                <span class="jfn-doc-pill jfn-doc-code me-1"><?= esc((string) ($ord['customer_code'] ?? '-')) ?></span>
                                <?= esc((string) ($ord['customer_name'] ?? '-')) ?>
                            </td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= $zone === 'ZONA_PERINGATAN' ? 'jfn-chip-amber' : 'jfn-chip-green' ?>">
                                    <?= esc(str_replace('_', ' ', ucwords(strtolower($zone), '_'))) ?>
                                </span>
                            </td>
                            <td class="jfn-num fw-bold jfn-mono">Rp <?= number_format((float) ($ord['total_amount'] ?? 0), 0, ',', '.') ?></td>
                            <td class="text-end jfn-nowrap">
                                <a href="<?= site_url('manager-so/so-approval/' . $ord['id']) ?>" class="btn-jfn-primary btn-jfn-sm">
                                    Tinjau &amp; Putuskan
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