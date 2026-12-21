<?php
$rows        = $rows ?? [];
$kpis        = $kpis ?? [];
$generatedAt = $generatedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i');
$actorName   = (string) ($actor['full_name'] ?? 'QC Inspector');
$logoDataUri = $logoDataUri ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Laporan Daftar Inspeksi Retur (IRR) — PT Jatim Food Nusantara</title>
  <style>
    @page { margin: 16px 20px; }
    body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 9px; color: #1f2937; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .header-table { border-bottom: 2px solid #e07a15; padding-bottom: 8px; margin-bottom: 10px; }
    .header-table td { vertical-align: top; }
    .brand-title { font-size: 13px; font-weight: bold; color: #111827; margin: 0; }
    .brand-sub { font-size: 8.5px; color: #6b7280; margin: 2px 0 0; }
    .meta { text-align: right; font-size: 8.5px; color: #4b5563; line-height: 1.45; }
    .kpi-table { margin-bottom: 10px; border-spacing: 6px 0; border-collapse: separate; margin-left: -6px; margin-right: -6px; width: calc(100% + 12px); }
    .kpi-cell { border: 1px solid #e5e7eb; border-radius: 4px; background: #faf8f5; padding: 6px 8px; width: 25%; }
    .kpi-label { font-size: 7.5px; color: #6b7280; text-transform: uppercase; font-weight: bold; }
    .kpi-val { font-size: 14px; font-weight: bold; color: #111827; margin-top: 2px; }
    .data-table th, .data-table td { border: 1px solid #d1d5db; padding: 5px 6px; text-align: left; vertical-align: top; }
    .data-table th { background: #faf8f5; font-weight: bold; font-size: 8px; color: #374151; text-transform: uppercase; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 8px; }
    .muted { color: #6b7280; font-size: 7.8px; }
    .text-center { text-align: center !important; }
    .footer-note { margin-top: 10px; font-size: 7.5px; color: #6b7280; text-align: right; }
  </style>
</head>
<body>
  <table class="header-table">
    <tr>
      <td style="width: 68%;">
        <table>
          <tr>
            <?php if ($logoDataUri !== '') : ?>
              <td style="width: 44px; padding-right: 8px; vertical-align: middle;">
                <img src="<?= $logoDataUri ?>" alt="Logo" style="width: 38px; height: 38px;">
              </td>
            <?php endif; ?>
            <td style="vertical-align: middle;">
              <div class="brand-title">Daftar &amp; Status Inspeksi Retur (IRR)</div>
              <div class="brand-sub">PT Jatim Food Nusantara &mdash; Domain D4 Quality Control</div>
            </td>
          </tr>
        </table>
      </td>
      <td class="meta" style="width: 32%;">
        <div>Dicetak: <span class="mono"><?= esc($generatedAt) ?> WIB</span></div>
        <div>Oleh: <strong><?= esc($actorName) ?></strong></div>
      </td>
    </tr>
  </table>

  <table class="kpi-table">
    <tr>
      <td class="kpi-cell"><div class="kpi-label">Total Retur</div><div class="kpi-val"><?= (int) ($kpis['total_returns'] ?? 0) ?></div></td>
      <td class="kpi-cell"><div class="kpi-label">Menunggu Tahap 1</div><div class="kpi-val"><?= (int) ($kpis['pending_stage1'] ?? 0) ?></div></td>
      <td class="kpi-cell"><div class="kpi-label">Siap Tahap 2 (IRR)</div><div class="kpi-val"><?= (int) ($kpis['ready_stage2'] ?? 0) ?></div></td>
      <td class="kpi-cell"><div class="kpi-label">IRR Selesai</div><div class="kpi-val"><?= (int) ($kpis['completed_irr'] ?? 0) ?></div></td>
    </tr>
  </table>

  <table class="data-table">
    <thead>
      <tr>
        <th style="width: 15%;">No. Retur / IRR</th>
        <th style="width: 24%;">Pelanggan &amp; Produk</th>
        <th style="width: 13%;">Tanda Terima (RR)</th>
        <th style="width: 22%;">Klasifikasi &amp; Catatan Fisik</th>
        <th style="width: 15%;">Disposisi</th>
        <th style="width: 11%;">Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($rows === []) : ?>
        <tr><td colspan="6" class="text-center" style="padding: 16px; color: #6b7280;">Belum ada data retur.</td></tr>
      <?php else : ?>
        <?php foreach ($rows as $r) : ?>
          <?php
            $rr  = $r['return_receipt'] ?? null;
            $irr = $r['return_inspection'] ?? null;
          ?>
          <tr>
            <td class="mono">
              <strong><?= esc((string) ($r['return_number'] ?? '')) ?></strong><br>
              <span class="muted"><?= $irr ? esc((string) ($irr['ir_return_number'] ?? '')) : 'IRR: Belum terbit' ?></span>
            </td>
            <td>
              <strong><?= esc((string) ($r['customer_name'] ?? '-')) ?></strong><br>
              <span class="muted"><?= esc((string) ($r['item_code'] ?? '')) ?> &bull; <?= esc((string) ($r['item_name'] ?? '')) ?> (<?= number_format((float) ($r['qty_return_total'] ?? 0), 0, ',', '.') ?> <?= esc((string) ($r['unit_code'] ?? 'PCS')) ?>)</span>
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

  <div class="footer-note">PT Jatim Food Nusantara &bull; Sistem SCM &amp; Production &bull; Dicetak otomatis via DomPDF</div>
</body>
</html>
