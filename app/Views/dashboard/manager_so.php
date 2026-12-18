<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$fmtRp = static fn(float|int $n): string => 'Rp ' . number_format((float) $n, 0, ',', '.');

$kpi              = $kpi ?? [];
$urgentSoCount    = (int) ($kpi['approval_so'] ?? 0);
$submittedSoCount = (int) ($kpi['submitted_so'] ?? 0);
$warningSoCount   = (int) ($kpi['warning_so'] ?? 0);
$pendingRetCount  = (int) ($kpi['approval_retur'] ?? 0);
$totalQueue       = $urgentSoCount + $pendingRetCount;

$grossProfit      = (float) ($kpi['gross_profit'] ?? 0);
$grossMarginPct   = (float) ($kpi['gross_margin_pct'] ?? 0);
$approvedSoMonth  = (int) ($kpi['approved_so_month'] ?? 0);
$approvedReguler  = (int) ($kpi['approved_reguler'] ?? 0);
$approvedReject   = (int) ($kpi['approved_reject'] ?? 0);

$netSalesMonth    = (float) ($summary['net_sales'] ?? 0);
$hppMonth         = (float) ($summary['total_hpp'] ?? 0);
$urgentSos        = is_array($urgentSos ?? null) ? $urgentSos : [];
$pendingReturns   = is_array($pendingReturns ?? null) ? $pendingReturns : [];
?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1">Dashboard Manager SO</h1>
        <p class="jfn-caption mb-0">
            Pusat keputusan persetujuan SO, pengendalian margin 3 Zona, ACC retur defect, dan performa laba kotor.
        </p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= site_url('reports/sales') ?>" class="btn-jfn-secondary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 21h18" />
                <path d="M5 21V7l8-4v18" />
                <path d="M19 21V11l-6-4" />
            </svg>
            Laporan Laba Rugi
        </a>
        <a href="<?= site_url('manager-so/so-approval') ?>" class="btn-jfn-primary">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="9 11 12 14 22 4" />
                <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" />
            </svg>
            Buka Antrean Approval (<?= $totalQueue ?>)
        </a>
    </div>
</div>

<?php if ($warningSoCount > 0 || $pendingRetCount > 0): ?>
    <div class="jfn-alert jfn-alert-warning">
        <div class="d-flex align-items-center gap-2">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0">
                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z" />
                <line x1="12" y1="9" x2="12" y2="13" />
                <line x1="12" y1="17" x2="12.01" y2="17" />
            </svg>
            <span>
                <strong>Perlu Keputusan Segera:</strong>
                <?= $warningSoCount ?> Sales Order tertahan di Zona Peringatan (harga netto di bawah Floor Price) dan
                <?= $pendingRetCount ?> Retur Verified Defect menunggu ACC.
            </span>
        </div>
        <a href="<?= site_url('manager-so/so-approval') ?>" class="jfn-nowrap fw-semibold text-decoration-none" style="color: var(--jfn-amber-text);">
            Tinjau Antrean →
        </a>
    </div>
<?php endif; ?>

<!-- 4 KPI Cards -->
<div class="row g-3">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--gold">
            <div class="jfn-kpi-title">
                <span>Antrean Approval SO</span>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#E07A15" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="9 11 12 14 22 4" />
                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" />
                </svg>
            </div>
            <div class="jfn-kpi-value"><?= $urgentSoCount ?></div>
            <div class="jfn-kpi-caption"><?= $submittedSoCount ?> Submitted • <?= $warningSoCount ?> Zona Peringatan</div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--red">
            <div class="jfn-kpi-title">
                <span>Antrean ACC Retur</span>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#DC2626" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="16" rx="2" />
                    <line x1="12" y1="9" x2="12" y2="15" />
                    <line x1="9" y1="12" x2="15" y2="12" />
                </svg>
            </div>
            <div class="jfn-kpi-value"><?= $pendingRetCount ?></div>
            <div class="jfn-kpi-caption">Verified Defect dari QC</div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--green">
            <div class="jfn-kpi-title">
                <span>Laba Kotor Bulan Ini</span>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#16A34A" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="22 7 13.5 15.5 8.5 10.5 2 17" />
                    <polyline points="16 7 22 7 22 13" />
                </svg>
            </div>
            <div class="jfn-kpi-value" style="font-size: 24px;"><?= $fmtRp($grossProfit) ?></div>
            <div class="jfn-kpi-caption">Margin Kotor <?= number_format($grossMarginPct, 1, ',', '.') ?>% (Net vs HPP)</div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
            <div class="jfn-kpi-title">
                <span>SO Disetujui Bulan Ini</span>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2563EB" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9" />
                    <path d="m9 12 2 2 4-4" />
                </svg>
            </div>
            <div class="jfn-kpi-value"><?= $approvedSoMonth ?></div>
            <div class="jfn-kpi-caption"><?= $approvedReguler ?> Reguler • <?= $approvedReject ?> Reject</div>
        </div>
    </div>
</div>

<!-- Main 2-Column Content -->
<div class="row g-3">
    <!-- Left: Antrean Approval SO Mendesak -->
    <div class="col-12 col-lg-8">
        <div class="jfn-card h-100">
            <div class="jfn-card-header">
                <div class="d-flex align-items-center gap-2">
                    <h2 class="jfn-h3">Antrean Approval SO Mendesak</h2>
                    <span class="jfn-chip jfn-chip-gray"><?= count($urgentSos) ?></span>
                </div>
                <a href="<?= site_url('manager-so/so-approval') ?>" class="jfn-caption fw-semibold text-decoration-none" style="color: var(--jfn-text-primary);">
                    Lihat Semua →
                </a>
            </div>

            <div class="jfn-table-wrap">
                <table class="jfn-table">
                    <thead>
                        <tr>
                            <th>Nomor SO</th>
                            <th>Tipe</th>
                            <th>Customer</th>
                            <th class="jfn-num">Nilai Netto</th>
                            <th>Zona HPP</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($urgentSos === []): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-secondary">
                                    Tidak ada antrean approval SO saat ini.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($urgentSos as $so): ?>
                                <?php
                                $soType    = strtoupper((string) ($so['so_type'] ?? 'REGULER'));
                                $zone      = (string) ($so['zone_label'] ?? 'Zona Aman');
                                $zoneChip  = $zone === 'Zona Peringatan' ? 'jfn-chip-amber' : 'jfn-chip-green';
                                $status    = (string) ($so['status_label'] ?? 'Submitted');
                                $statusCls = $status === 'Pending Approval' ? 'jfn-chip-amber' : 'jfn-chip-bluegray';
                                ?>
                                <tr>
                                    <td class="jfn-nowrap">
                                        <span class="jfn-mono fw-semibold"><?= esc((string) $so['so_number']) ?></span>
                                    </td>
                                    <td class="jfn-nowrap">
                                        <span class="jfn-caption fw-semibold"><?= esc($soType) ?></span>
                                    </td>
                                    <td><?= esc((string) $so['customer_name']) ?></td>
                                    <td class="jfn-num fw-semibold"><?= $fmtRp((float) $so['net_amount']) ?></td>
                                    <td class="jfn-nowrap">
                                        <span class="jfn-chip <?= $zoneChip ?>"><?= esc($zone) ?></span>
                                    </td>
                                    <td class="jfn-nowrap">
                                        <span class="jfn-chip <?= $statusCls ?>"><?= esc($status) ?></span>
                                    </td>
                                    <td class="jfn-nowrap text-end">
                                        <a href="<?= site_url('manager-so/so-approval/' . ($so['id'] ?? '')) ?>" class="btn-jfn-primary btn-jfn-sm">
                                            Tinjau
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Right: Antrean ACC Retur Verified Defect -->
    <div class="col-12 col-lg-4">
        <div class="jfn-card h-100">
            <div class="jfn-card-header">
                <div class="d-flex align-items-center gap-2">
                    <h2 class="jfn-h3">Antrean ACC Retur Verified Defect</h2>
                    <span class="jfn-chip jfn-chip-red"><?= count($pendingReturns) ?></span>
                </div>
                <a href="<?= site_url('manager-so/return-approval') ?>" class="jfn-caption fw-semibold text-decoration-none jfn-nowrap" style="color: var(--jfn-text-primary);">
                    Lihat Semua →
                </a>
            </div>

            <div class="d-flex flex-column gap-3">
                <?php if ($pendingReturns === []): ?>
                    <div class="jfn-empty-state py-4">
                        Tidak ada retur defect yang menunggu ACC.
                    </div>
                <?php else: ?>
                    <?php foreach ($pendingReturns as $ret): ?>
                        <div class="p-3 rounded-3" style="border: 1px solid var(--jfn-border); background: var(--jfn-surface);">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                <span class="jfn-mono fw-bold"><?= esc((string) $ret['ret_number']) ?></span>
                                <span class="jfn-chip jfn-chip-blue">Verified Defect</span>
                            </div>
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <div class="jfn-kv-value" style="font-size: 13px;">
                                    <?= esc((string) $ret['do_number']) ?> • <?= esc((string) $ret['customer_name']) ?>
                                </div>
                                <span class="fw-bold jfn-nowrap" style="color: var(--jfn-red-soft-text); font-size: 13px;">
                                    <?= (int) $ret['defect_qty'] ?> pcs Defect
                                </span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between gap-2 pt-2" style="border-top: 1px solid var(--jfn-border);">
                                <span class="jfn-caption"><?= esc((string) $ret['qc_note']) ?></span>
                                <a href="<?= site_url('manager-so/return-approval/' . ($ret['id'] ?? '')) ?>" class="btn-jfn-primary btn-jfn-sm">
                                    Tinjau &amp; ACC
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Bottom Card: Ringkasan Penjualan vs HPP Produksi -->
<div class="jfn-card">
    <div class="jfn-card-header mb-2">
        <div>
            <h2 class="jfn-h3">Ringkasan Penjualan vs HPP Produksi (Bulan Berjalan)</h2>
            <p class="jfn-caption mb-0">Termasuk SPBB Lanjutan &amp; PRO Tambahan Retur</p>
        </div>
        <a href="<?= site_url('admin/activity-logs') ?>" class="jfn-caption fw-semibold text-decoration-none" style="color: var(--jfn-text-primary);">
            Buka Master Log Activity →
        </a>
    </div>

    <div class="p-3 rounded-3 d-flex flex-wrap align-items-center justify-content-between gap-3" style="border: 1px solid var(--jfn-border); background: var(--jfn-surface-subtle);">
        <div>
            <div class="jfn-caption">Net Sales (Bulan Berjalan)</div>
            <div class="fw-bold" style="font-size: 20px; color: var(--jfn-text-primary);"><?= $fmtRp($netSalesMonth) ?></div>
        </div>
        <div class="fw-bold text-secondary" style="font-size: 22px;">−</div>
        <div>
            <div class="jfn-caption">Total HPP Produksi D3</div>
            <div class="fw-bold" style="font-size: 20px; color: var(--jfn-text-primary);"><?= $fmtRp($hppMonth) ?></div>
        </div>
        <div class="fw-bold text-secondary" style="font-size: 22px;">=</div>
        <div>
            <div class="jfn-caption">Laba Kotor (Margin <?= number_format($grossMarginPct, 1, ',', '.') ?>%)</div>
            <div class="fw-bold" style="font-size: 20px; color: #15803D;"><?= $fmtRp($grossProfit) ?></div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>