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
        <h1 class="jfn-h1">Antrean Approval Sales Order</h1>
        <p class="jfn-caption mt-1 mb-0">Tinjau Sales Order berstatus Submitted / Pending Approval sesuai level approval (MANAGER_SO atau DIREKSI).</p>
    </div>
</div>

<form method="get" action="<?= site_url('manager-so/so-approval') ?>" class="jfn-card mt-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label jfn-label">Pencarian No. SO / Customer</label>
            <input type="text" name="q" class="form-control" value="<?= esc((string) ($filters['q'] ?? '')) ?>" placeholder="SO-202612-... atau nama customer">
        </div>
        <div class="col-md-3">
            <label class="form-label jfn-label">Dari Tanggal</label>
            <input type="date" name="start_date" class="form-control" value="<?= esc((string) ($filters['start_date'] ?? '')) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label jfn-label">Sampai Tanggal</label>
            <input type="date" name="end_date" class="form-control" value="<?= esc((string) ($filters['end_date'] ?? '')) ?>">
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn-jfn-primary w-100">Filter</button>
            <a href="<?= site_url('manager-so/so-approval') ?>" class="btn-jfn-ghost">Reset</a>
        </div>
    </div>
</form>

<div class="jfn-card mt-3" data-live-refresh-zone="d1-so-approval" data-live-domain="D1">
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>No. SO</th>
                    <th>Tanggal SO</th>
                    <th>Customer</th>
                    <th>Tipe</th>
                    <th>Status</th>
                    <th>Zona HPP</th>
                    <th>Level Approval</th>
                    <th class="jfn-num">Total Netto</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($orders === []): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted py-4">Belum ada data Sales Order pada antrean persetujuan.</td>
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
                            <td><span class="jfn-chip jfn-chip-gray"><?= esc(ucfirst(strtolower($soType))) ?></span></td>
                            <td><span class="jfn-chip jfn-chip-amber"><?= esc((string) ($ord['status'] ?? 'Pending Approval')) ?></span></td>
                            <td>
                                <?php if ($soType === 'REJECT'): ?>
                                    <span class="jfn-chip jfn-chip-gray">—</span>
                                <?php else: ?>
                                    <span class="jfn-chip <?= $zone === 'PERINGATAN' ? 'jfn-chip-amber' : ($zone === 'BAHAYA' ? 'jfn-chip-red' : 'jfn-chip-green') ?>">
                                        Zona <?= esc(ucfirst(strtolower($zone))) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="jfn-chip <?= $approvalLevel === 'DIREKSI' ? 'jfn-chip-red' : ($approvalLevel === 'MANAGER_SO' ? 'jfn-chip-amber' : 'jfn-chip-green') ?>">
                                    <?= esc($approvalLevel) ?>
                                </span>
                            </td>
                            <td class="jfn-num fw-bold jfn-mono">Rp <?= number_format($netAmt, 0, ',', '.') ?></td>
                            <td class="text-end jfn-nowrap">
                                <a href="<?= $detailUrl ?>" class="btn-jfn-secondary btn-jfn-sm">Tinjau</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>