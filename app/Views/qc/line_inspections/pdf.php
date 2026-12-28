<?php
$historyList = $historyList ?? [];
$filters     = $filters ?? [];
$printedBy   = $printedBy ?? 'QC Inspector';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$logoDataUri = $logoDataUri ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? 'Laporan Inspeksi QC Lini Work Order') ?></title>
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
    .muted { color: #475569; font-size: 7pt; }
    .status-pass { display: inline-block; padding: 1px 5px; font-size: 7pt; font-weight: bold; border-radius: 3px; background: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .status-fail { display: inline-block; padding: 1px 5px; font-size: 7pt; font-weight: bold; border-radius: 3px; background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    .text-center { text-align: center; }
  </style>
</head>
<body>
  <?php
  $divisionName = lang('QualityLogistics.line_inspections.pdf_division');
  $docTitle     = lang('QualityLogistics.line_inspections.pdf_doc_title');
  $docNumber    = '';
  $docSubtitle  = lang('QualityLogistics.line_inspections.pdf_doc_subtitle');
  require $__sharedDir . '_official_letterhead.php';
  ?>
  <div class="jfn-filter-strip">
    <strong><?= esc(lang('QualityLogistics.line_inspections.pdf_printed_by')) ?></strong> <?= esc($printedBy) ?> &bull; <strong><?= esc(lang('QualityLogistics.line_inspections.pdf_printed_at')) ?></strong> <?= esc($printedAt) ?> &bull; <strong><?= esc(lang('QualityLogistics.line_inspections.pdf_total_docs')) ?></strong> <?= count($historyList) ?> QCI
  </div>

  <table class="data-table">
    <thead>
      <tr>
        <th style="width: 13%;"><?= esc(lang('QualityLogistics.line_inspections.col_qci_full')) ?></th>
        <th style="width: 16%;"><?= esc(lang('QualityLogistics.line_inspections.col_wo_pro')) ?></th>
        <th style="width: 12%;"><?= esc(lang('QualityLogistics.line_inspections.col_stage')) ?></th>
        <th style="width: 6%;" class="text-center"><?= esc(lang('QualityLogistics.line_inspections.pdf_col_check')) ?></th>
        <th style="width: 24%;"><?= esc(lang('QualityLogistics.line_inspections.pdf_col_param_summary')) ?></th>
        <th style="width: 14%;"><?= esc(lang('QualityLogistics.line_inspections.col_findings')) ?></th>
        <th style="width: 15%;"><?= esc(lang('QualityLogistics.line_inspections.pdf_col_inspector_status')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if ($historyList === []) : ?>
        <tr>
          <td colspan="7" class="text-center" style="padding: 16px; color: #6b7280;"><?= esc(lang('QualityLogistics.line_inspections.pdf_empty')) ?></td>
        </tr>
      <?php else : ?>
        <?php foreach ($historyList as $row) : ?>
          <tr>
            <td class="mono"><strong><?= esc((string) ($row['inspection_number'] ?? '-')) ?></strong></td>
            <td>
              <div class="mono"><strong><?= esc((string) ($row['wo_number'] ?? '-')) ?></strong></div>
              <div class="muted mono"><?= esc((string) ($row['pro_number'] ?? '-')) ?></div>
              <div class="muted"><?= esc((string) ($row['fg_name'] ?? '-')) ?></div>
            </td>
            <td><?= esc((string) (($row['wo_type'] ?? '') . ' • ' . ($row['level_name'] ?? ''))) ?></td>
            <td class="text-center mono"><?= esc(lang('QualityLogistics.line_inspections.pdf_check_short', ['seq' => (string) (int) ($row['check_sequence'] ?? 1)])) ?></td>
            <td><?= esc((string) ($row['param_summary'] ?? '-')) ?></td>
            <td><?= esc(($row['notes'] ?? '') !== '' ? (string) $row['notes'] : '-') ?></td>
            <td>
              <div><strong><?= esc((string) ($row['inspector_name'] ?? '-')) ?></strong></div>
              <div class="muted mono" style="margin-bottom: 3px;"><?= esc((string) ($row['inspected_at_fmt'] ?? '-')) ?></div>
              <span class="<?= ($row['result_status'] ?? '') === 'LULUS' ? 'status-pass' : 'status-fail' ?>">
                <?= esc(($row['result_status'] ?? '') === 'LULUS' ? lang('QualityLogistics.line_inspections.status_pass') : lang('QualityLogistics.line_inspections.status_fail')) ?>
              </span>
              <?php if (! empty($row['id']) && ! empty($row['inspector_id'])): ?>
                <?= \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml('wo_qc_inspections', (int) $row['id'], 'INSPECTOR', (int) $row['inspector_id'], (string) ($row['inspected_at'] ?? ''), (string) ($row['inspection_number'] ?? ''), '', 34) ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</body>
</html>
