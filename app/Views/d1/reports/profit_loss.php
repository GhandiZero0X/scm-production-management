<?php
$filters   = $filters ?? [];
$kpi       = $kpi ?? [];
$rows      = $rows ?? [];
$customers = $customers ?? [];
$items     = $items ?? [];

$grossProfit    = (float) ($kpi['gross_profit'] ?? 0);
$grossMarginPct = (float) ($kpi['gross_margin_pct'] ?? 0);
$lossCount      = (int) ($kpi['loss_count'] ?? 0);
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= esc(lang('Sales.reports.pnl_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Sales.reports.pnl_subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <?php $repQs = http_build_query(array_filter($filters, static fn($v): bool => $v !== '' && $v !== 0 && $v !== '0')); ?>
        <a href="<?= site_url('reports/profit-loss/export-excel') . ($repQs !== '' ? '?' . $repQs : '') ?>" class="btn-jfn-secondary">
            <i class="bi bi-file-earmark-excel"></i> <?= esc(ui_locale() === 'default' ? 'Export Excel' : lang('Common.actions.export_excel')) ?>
        </a>
        <a href="<?= site_url('reports/profit-loss/export-pdf') . ($repQs !== '' ? '?' . $repQs : '') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
            <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Common.actions.export_pdf')) ?>
        </a>
        <button type="button" onclick="window.print()" class="btn-jfn-secondary">
            <i class="bi bi-printer"></i> <?= esc(lang('Common.actions.print')) ?>
        </button>
    </div>
</div>

<!-- Filter Bar -->
<div class="jfn-card mt-3">
    <form method="get" action="<?= site_url('reports/profit-loss') ?>" class="row g-2 align-items-end">
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1"><?= esc(lang('Common.labels.date_from')) ?> *</label>
            <input type="date" name="start_date" class="form-control" value="<?= esc((string) ($filters['start_date'] ?? '')) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1"><?= esc(lang('Common.labels.date_to')) ?> *</label>
            <input type="date" name="end_date" class="form-control" value="<?= esc((string) ($filters['end_date'] ?? '')) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Customer</label>
            <select name="customer_id" class="form-select">
                <option value="0">Semua</option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (int) ($filters['customer_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                        <?= esc((string) $c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Item FG</label>
            <select name="item_id" class="form-select">
                <option value="0">Semua</option>
                <?php foreach ($items as $it): ?>
                    <option value="<?= (int) $it['id'] ?>" <?= (int) ($filters['item_id'] ?? 0) === (int) $it['id'] ? 'selected' : '' ?>>
                        <?= esc((string) $it['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-1">
            <label class="form-label small fw-semibold mb-1">Tipe SO</label>
            <select name="so_type" class="form-select">
                <option value="">Semua</option>
                <option value="REGULER" <?= ($filters['so_type'] ?? '') === 'REGULER' ? 'selected' : '' ?>>Reguler</option>
                <option value="REJECT" <?= ($filters['so_type'] ?? '') === 'REJECT' ? 'selected' : '' ?>>Reject</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Status SO</label>
            <select name="status" class="form-select">
                <option value="">Semua Aktif</option>
                <?php foreach (['Approved', 'Partially Delivered', 'Fully Delivered'] as $stOpt): ?>
                    <option value="<?= esc($stOpt) ?>" <?= ($filters['status'] ?? '') === $stOpt ? 'selected' : '' ?>><?= esc($stOpt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-1 d-flex justify-content-end">
            <button type="submit" class="btn-jfn-primary w-100">Filter</button>
        </div>
    </form>
</div>

<!-- 5 KPI Cards -->
<div class="row g-3 mt-1">
    <div class="col-md">
        <div class="jfn-kpi-card jfn-kpi-card--blue">
            <div class="jfn-kpi-label">Net Sales</div>
            <div class="jfn-kpi-value">Rp <?= number_format((float) ($kpi['net_sales'] ?? 0), 0, ',', '.') ?></div>
            <div class="jfn-kpi-sub">Diskon: -Rp <?= number_format((float) ($kpi['total_discount'] ?? 0), 0, ',', '.') ?></div>
        </div>
    </div>
    <div class="col-md">
        <div class="jfn-kpi-card jfn-kpi-card--slate">
            <div class="jfn-kpi-label">Total Estimasi HPP</div>
            <div class="jfn-kpi-value">Rp <?= number_format((float) ($kpi['total_hpp'] ?? 0), 0, ',', '.') ?></div>
            <div class="jfn-kpi-sub">Berdasarkan snapshot HPP SO</div>
        </div>
    </div>
    <div class="col-md">
        <div class="jfn-kpi-card <?= $grossProfit < 0 ? 'jfn-kpi-card--red' : 'jfn-kpi-card--green' ?>">
            <div class="jfn-kpi-label">Laba / Rugi Kotor</div>
            <div class="jfn-kpi-value"><?= $grossProfit < 0 ? '-Rp ' : 'Rp ' ?><?= number_format(abs($grossProfit), 0, ',', '.') ?></div>
            <div class="jfn-kpi-sub">Net Sales − Total HPP</div>
        </div>
    </div>
    <div class="col-md">
        <div class="jfn-kpi-card jfn-kpi-card--gold">
            <div class="jfn-kpi-label">Margin Kotor (%)</div>
            <div class="jfn-kpi-value"><?= number_format($grossMarginPct, 1, ',', '.') ?>%</div>
            <div class="jfn-kpi-sub">Rasio terhadap Net Sales</div>
        </div>
    </div>
    <div class="col-md">
        <div class="jfn-kpi-card <?= $lossCount > 0 ? 'jfn-kpi-card--red' : 'jfn-kpi-card--green' ?>">
            <div class="jfn-kpi-label">Baris Di Bawah HPP</div>
            <div class="jfn-kpi-value"><?= number_format($lossCount, 0, ',', '.') ?></div>
            <div class="jfn-kpi-sub">Transaksi rugi kotor</div>
        </div>
    </div>
</div>

<!-- Table -->
<div class="jfn-card mt-3">
    <div class="jfn-card-header d-flex justify-content-between align-items-center">
        <div>
            <h2 class="jfn-h2 mb-0">Rincian Laba Rugi per Item SO</h2>
            <span class="jfn-caption">Periode: <?= esc((string) ($filters['start_date'] ?? '-')) ?> s/d <?= esc((string) ($filters['end_date'] ?? '-')) ?></span>
        </div>
        <span class="jfn-caption">Angka dalam Rupiah (IDR), rata kanan</span>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th>Tanggal SO</th>
                    <th>Nomor SO</th>
                    <th>Tipe</th>
                    <th>Customer</th>
                    <th>Item FG</th>
                    <th class="text-end">Qty</th>
                    <th class="text-end">Net Sales (Rp)</th>
                    <th class="text-end">HPP Total (Rp)</th>
                    <th class="text-end">Laba / Rugi (Rp)</th>
                    <th class="text-end">Margin</th>
                    <th>Zona</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr>
                        <td colspan="11" class="text-center text-muted py-4">Tidak ada transaksi penjualan aktif pada periode ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php
                        $profit = (float) ($r['profit_line'] ?? 0);
                        $margin = (float) ($r['margin_pct'] ?? 0);
                        $zone   = strtoupper((string) ($r['hpp_zone'] ?? 'AMAN'));
                        $zoneClass = match ($zone) {
                            'BAHAYA'     => 'jfn-chip-red',
                            'PERINGATAN' => 'jfn-chip-amber',
                            default      => 'jfn-chip-green',
                        };
                        ?>
                        <tr>
                            <td class="jfn-mono jfn-nowrap"><?= formatDisplayWib((string) $r['so_date'], 'd/m/Y', '—') ?></td>
                            <td class="jfn-nowrap">
                                <a href="<?= site_url('sales/orders/' . $r['sales_order_id']) ?>" class="jfn-doc-pill jfn-doc-so"><?= esc((string) $r['so_number']) ?></a>
                            </td>
                            <td><span class="jfn-chip jfn-chip-gray"><?= esc((string) $r['so_type']) ?></span></td>
                            <td><?= esc((string) $r['customer_name']) ?></td>
                            <td class="fw-semibold"><?= esc((string) $r['item_name']) ?></td>
                            <td class="text-end jfn-mono">
                                <div><?= number_format((float) $r['qty_ordered'], 0, ',', '.') ?> <?= esc((string) $r['unit_code']) ?></div>
                                <div class="jfn-caption"><?= number_format((float) $r['qty_ordered_base'], 0, ',', '.') ?> PCS</div>
                            </td>
                            <td class="text-end jfn-mono"><?= number_format((float) $r['net_line'], 0, ',', '.') ?></td>
                            <td class="text-end jfn-mono">
                                <div><?= number_format((float) $r['hpp_line'], 0, ',', '.') ?></div>
                                <div class="jfn-caption">Rp <?= number_format((float) $r['hpp_unit'], 0, ',', '.') ?>/<?= esc((string) $r['unit_code']) ?></div>
                            </td>
                            <td class="text-end jfn-mono fw-bold <?= $profit < 0 ? 'text-danger' : 'text-success' ?>">
                                <?= $profit < 0 ? '-' : '' ?><?= number_format(abs($profit), 0, ',', '.') ?>
                            </td>
                            <td class="text-end jfn-mono <?= $margin < 0 ? 'text-danger fw-bold' : '' ?>">
                                <?= number_format($margin, 1, ',', '.') ?>%
                            </td>
                            <td class="jfn-nowrap">
                                <span class="jfn-chip <?= $zoneClass ?>"><?= esc(ucfirst(strtolower($zone))) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if ($rows !== []): ?>
                <tfoot>
                    <tr class="fw-bold" style="background-color: var(--jfn-surface-subtle);">
                        <td colspan="5">TOTAL (<?= count($rows) ?> Baris Item)</td>
                        <td class="text-end jfn-mono"><?= number_format((float) ($kpi['total_qty_base'] ?? 0), 0, ',', '.') ?> PCS</td>
                        <td class="text-end jfn-mono">Rp <?= number_format((float) ($kpi['net_sales'] ?? 0), 0, ',', '.') ?></td>
                        <td class="text-end jfn-mono">Rp <?= number_format((float) ($kpi['total_hpp'] ?? 0), 0, ',', '.') ?></td>
                        <td class="text-end jfn-mono <?= $grossProfit < 0 ? 'text-danger' : 'text-success' ?>">
                            <?= $grossProfit < 0 ? '-Rp ' : 'Rp ' ?><?= number_format(abs($grossProfit), 0, ',', '.') ?>
                        </td>
                        <td class="text-end jfn-mono"><?= number_format($grossMarginPct, 1, ',', '.') ?>%</td>
                        <td></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php $this->endSection(); ?>
