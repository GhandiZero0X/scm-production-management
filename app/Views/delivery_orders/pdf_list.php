<?php
$rows        = $rows ?? [];
$kpis        = $kpis ?? [];
$printedBy   = $printedBy ?? 'Admin Logistik';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$logoDataUri = $logoDataUri ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? lang('QualityLogistics.do.pdf_list_title')) ?></title>
  <?php
  $pageSize     = 'A4 landscape';
  $pageMargin   = '10mm 10mm 14mm 10mm';
  $baseFontSize = '8pt';
  $__sharedDir  = defined('APPPATH') ? rtrim((string) APPPATH, '/\\') . '/Views/pdf/' : dirname(__DIR__, 2) . '/pdf/';
  require $__sharedDir . '_official_styles.php';
  ?>
  <style>
    table { width: 100%; border-collapse: collapse; }
    .data-table th, .data-table td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top; }
    .data-table th { background: #1e293b; color: #ffffff; font-weight: bold; font-size: 7.5pt; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 7.5pt; }
    .text-center { text-align: center !important; }
  </style>
</head>
<body>
  <?php
  $divisionName = lang('QualityLogistics.do.pdf_list_division');
  $docTitle     = lang('QualityLogistics.do.pdf_list_doc_title');
  $docNumber    = '';
  $docSubtitle  = lang('QualityLogistics.do.pdf_list_subtitle', ['count' => count($rows), 'at' => $printedAt]);
  require $__sharedDir . '_official_letterhead.php';
  ?>
  <div class="jfn-filter-strip">
    <strong><?= esc(lang('QualityLogistics.do.pdf_printed_by')) ?></strong> <?= esc($printedBy) ?> &bull; <strong><?= esc(lang('QualityLogistics.do.pdf_printed_at')) ?></strong> <?= esc($printedAt) ?> &bull; <strong><?= esc(lang('QualityLogistics.do.pdf_total_docs')) ?></strong> <?= count($rows) ?> DO
  </div>

  <table class="data-table">
    <thead>
      <tr>
        <th style="width: 14%;"><?= esc(lang('QualityLogistics.do.col_do_number')) ?></th>
        <th style="width: 10%;"><?= esc(lang('QualityLogistics.do.col_type')) ?></th>
        <th style="width: 14%;"><?= esc(lang('QualityLogistics.do.col_so_number')) ?></th>
        <th style="width: 22%;"><?= esc(lang('QualityLogistics.do.col_customer')) ?></th>
        <th style="width: 10%;"><?= esc(lang('QualityLogistics.do.col_billing')) ?></th>
        <th style="width: 10%;"><?= esc(lang('QualityLogistics.do.col_status_short')) ?></th>
        <th style="width: 10%;"><?= esc(lang('QualityLogistics.do.col_dispatched_at')) ?></th>
        <th style="width: 10%;"><?= esc(lang('QualityLogistics.do.label_received_at')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)) : ?>
        <tr><td colspan="8" class="text-center" style="padding: 16px; color: #6b7280;"><?= esc(lang('QualityLogistics.do.empty')) ?></td></tr>
      <?php else : ?>
        <?php foreach ($rows as $r) : ?>
          <?php $isBill = ($r['is_billable'] === true || $r['is_billable'] === 't' || $r['is_billable'] === 1 || $r['is_billable'] === '1'); ?>
          <tr>
            <td class="mono"><strong><?= esc((string) ($r['do_number'] ?? '-')) ?></strong></td>
            <td><?= esc((string) ($r['do_type'] ?? '-')) ?></td>
            <td class="mono"><?= esc((string) ($r['so_number'] ?? '-')) ?></td>
            <td><?= esc((string) ($r['customer_name'] ?? '-')) ?></td>
            <td><?= $isBill ? esc(lang('QualityLogistics.do.bill_yes')) : esc(lang('QualityLogistics.do.pdf_free_label')) ?></td>
            <td><strong><?= esc((string) ($r['status'] ?? '-')) ?></strong></td>
            <td class="mono"><?= esc(! empty($r['dispatched_at']) ? substr((string) $r['dispatched_at'], 0, 16) : '-') ?></td>
            <td class="mono"><?= esc(! empty($r['received_at']) ? substr((string) $r['received_at'], 0, 16) : '-') ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</body>
</html>
