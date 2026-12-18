<?php
/**
 * @var list<array<string, mixed>> $rows
 * @var array<string, int> $kpis
 * @var string $generatedAt
 * @var array<string, mixed> $actor
 */
$rows        = $rows ?? [];
$kpis        = $kpis ?? [];
$generatedAt = $generatedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i');
$actorName   = (string) ($actor['full_name'] ?? 'QC Inspector');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Laporan Daftar Inspeksi Retur (IRR) — PT Jatim Food Nusantara</title>
  <style>
    body { font-family: 'Segoe UI', Arial, sans-serif; color: #2B2622; font-size: 12px; margin: 24px; }
    .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #E07A15; padding-bottom: 12px; margin-bottom: 16px; }
    .title { font-size: 18px; font-weight: 700; margin: 0 0 4px; }
    .subtitle { color: #6B645C; margin: 0; }
    .meta { text-align: right; font-size: 11px; color: #6B645C; }
    .kpi-row { display: flex; gap: 12px; margin-bottom: 16px; }
    .kpi { flex: 1; border: 1px solid #E9E6E0; border-radius: 8px; padding: 10px 12px; }
    .kpi-label { font-size: 11px; color: #6B645C; }
    .kpi-val { font-size: 18px; font-weight: 700; margin-top: 2px; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: 1px solid #E9E6E0; padding: 7px 8px; text-align: left; vertical-align: top; }
    th { background: #FAF8F5; font-weight: 700; font-size: 11px; text-transform: uppercase; }
    .mono { font-family: Consolas, monospace; font-size: 11px; }
    @media print {
      .no-print { display: none; }
      body { margin: 10px; }
    }
  </style>
</head>
<body>
  <div class="no-print" style="margin-bottom: 14px; text-align: right;">
    <button onclick="window.print()" style="padding: 8px 14px; font-weight: 600; cursor: pointer;">Cetak / Simpan PDF</button>
  </div>

  <div class="header">
    <div>
      <h1 class="title">Daftar &amp; Status Inspeksi Retur (IRR)</h1>
      <p class="subtitle">PT Jatim Food Nusantara — Domain D4 Quality Control</p>
    </div>
    <div class="meta">
      <div>Dicetak: <?= esc($generatedAt) ?> WIB</div>
      <div>Oleh: <?= esc($actorName) ?></div>
    </div>
  </div>

  <div class="kpi-row">
    <div class="kpi"><div class="kpi-label">Total Retur</div><div class="kpi-val"><?= (int) ($kpis['total_returns'] ?? 0) ?></div></div>
    <div class="kpi"><div class="kpi-label">Menunggu Tahap 1</div><div class="kpi-val"><?= (int) ($kpis['pending_stage1'] ?? 0) ?></div></div>
    <div class="kpi"><div class="kpi-label">Siap Tahap 2 (IRR)</div><div class="kpi-val"><?= (int) ($kpis['ready_stage2'] ?? 0) ?></div></div>
    <div class="kpi"><div class="kpi-label">IRR Selesai</div><div class="kpi-val"><?= (int) ($kpis['completed_irr'] ?? 0) ?></div></div>
  </div>

  <table>
    <thead>
      <tr>
        <th>No. Retur / IRR</th>
        <th>Pelanggan &amp; Produk</th>
        <th>Tanda Terima (RR)</th>
        <th>Klasifikasi &amp; Catatan Fisik</th>
        <th>Disposisi</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($rows === []) : ?>
        <tr><td colspan="6" style="text-align: center; color: #6B645C;">Belum ada data retur.</td></tr>
      <?php else : ?>
        <?php foreach ($rows as $r) : ?>
          <?php
            $rr  = $r['return_receipt'] ?? null;
            $irr = $r['return_inspection'] ?? null;
          ?>
          <tr>
            <td class="mono">
              <strong><?= esc((string) ($r['return_number'] ?? '')) ?></strong><br>
              <?= $irr ? esc((string) ($irr['ir_return_number'] ?? '')) : 'IRR: Belum terbit' ?>
            </td>
            <td>
              <strong><?= esc((string) ($r['customer_name'] ?? '-')) ?></strong><br>
              <?= esc((string) ($r['item_code'] ?? '')) ?> · <?= esc((string) ($r['item_name'] ?? '')) ?> (<?= number_format((float) ($r['qty_return_total'] ?? 0), 0, ',', '.') ?> <?= esc((string) ($r['unit_code'] ?? 'PCS')) ?>)
            </td>
            <td class="mono"><?= $rr ? esc((string) ($rr['rr_number'] ?? '-')) : 'Belum tiba di gudang' ?></td>
            <td>
              <?php if ($irr) : ?>
                <strong><?= esc((string) ($irr['defect_classification'] ?? '-')) ?></strong><br>
                <?= esc((string) ($irr['physical_condition_notes'] ?? '-')) ?>
              <?php else : ?>
                -
              <?php endif; ?>
            </td>
            <td><?= esc((string) ($r['disposition_label'] ?? 'Belum Ada Disposisi')) ?></td>
            <td><?= esc((string) ($r['status'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</body>
</html>
