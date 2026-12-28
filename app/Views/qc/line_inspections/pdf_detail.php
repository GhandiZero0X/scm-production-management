<?php
$record      = $record ?? [];
$details     = is_array($record['details'] ?? null) ? $record['details'] : [];
$printedBy   = $printedBy ?? 'QC Inspector';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$logoDataUri = $logoDataUri ?? '';
$result      = strtoupper((string) ($record['result_status'] ?? '-'));
$inspAtText  = formatDisplayWib((string) ($record['inspected_at'] ?? ''), 'd/m/Y H:i', '-');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? 'Hasil Inspeksi Lini WO') ?></title>
  <?php
  $pageSize     = 'A4 portrait';
  $pageMargin   = '12mm 12mm 16mm 12mm';
  $baseFontSize = '8.5pt';
  $__sharedDir  = defined('APPPATH') ? rtrim((string) APPPATH, '/\\') . '/Views/pdf/' : dirname(__DIR__, 2) . '/pdf/';
  require $__sharedDir . '_official_styles.php';
  ?>
  <style>
    table { width: 100%; border-collapse: collapse; }
    .meta-grid { margin-bottom: 10px; border-spacing: 8px 0; border-collapse: separate; margin-left: -8px; margin-right: -8px; width: calc(100% + 16px); }
    .meta-box { width: 50%; border: 1px solid #cbd5e1; border-radius: 3px; background: #f8fafc; padding: 7px 9px; vertical-align: top; }
    .meta-title { font-size: 7pt; font-weight: bold; color: #475569; text-transform: uppercase; margin-bottom: 4px; border-bottom: 1px solid #e2e8f0; padding-bottom: 3px; }
    .meta-row { font-size: 8pt; margin-bottom: 2px; }
    .data-table th, .data-table td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top; }
    .data-table th { background: #1e293b; color: #ffffff; font-weight: bold; font-size: 7.5pt; }
    .text-center { text-align: center !important; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 7.5pt; }
    .pass { color: #166534; font-weight: bold; }
    .fail { color: #991b1b; font-weight: bold; }
    .notes-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 6px 8px; border-radius: 3px; margin-top: 10px; font-size: 8pt; }
    .sign-table { margin-top: 24px; }
    .sign-table td { width: 50%; text-align: center; vertical-align: top; padding: 0 18px; }
    .sign-space { height: 50px; }
    .sign-name { font-weight: bold; border-top: 1px solid #334155; padding-top: 4px; display: inline-block; min-width: 170px; }
  </style>
</head>
<body>
  <?php
  $divisionName = lang('QualityLogistics.line_inspections.pdf_division');
  $docTitle     = lang('QualityLogistics.line_inspections.pdf_detail_doc_title');
  $docNumber    = (string) ($record['inspection_number'] ?? '-');
  $docSubtitle  = lang('QualityLogistics.line_inspections.pdf_detail_subtitle', ['result' => $result]);
  require $__sharedDir . '_official_letterhead.php';
  ?>

  <div class="jfn-filter-strip">
    <strong><?= esc(lang('QualityLogistics.line_inspections.pdf_printed_by')) ?></strong> <?= esc($printedBy) ?> &bull; <strong><?= esc(lang('QualityLogistics.line_inspections.pdf_printed_at')) ?></strong> <?= esc($printedAt) ?>
  </div>

  <table class="meta-grid">
    <tr>
      <td class="meta-box">
        <div class="meta-title"><?= esc(lang('QualityLogistics.line_inspections.print_wo_info')) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.line_inspections.col_wo_no')) ?>:</strong> <span class="mono"><?= esc((string) ($record['wo_number'] ?? '-')) ?></span></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.line_inspections.print_stage_line')) ?>:</strong> <?= esc((string) ($record['wo_type'] ?? '-')) ?> (<?= esc(lang('QualityLogistics.line_inspections.print_check_seq', ['seq' => (string) (int) ($record['check_sequence'] ?? 1)])) ?>)</div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.line_inspections.col_pro_no')) ?>:</strong> <span class="mono"><?= esc((string) ($record['pro_number'] ?? '-')) ?></span></div>
        <?php if (! empty($record['batch_number'])): ?>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.line_inspections.modal_detail_batch')) ?>:</strong> <span class="mono"><?= esc((string) $record['batch_number']) ?></span></div>
        <?php endif; ?>
      </td>
      <td class="meta-box">
        <div class="meta-title"><?= esc(lang('QualityLogistics.line_inspections.print_status_inspector')) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.line_inspections.col_result')) ?>:</strong> <?= esc($result) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.line_inspections.print_inspector')) ?>:</strong> <?= esc((string) ($record['inspector_name'] ?? $printedBy)) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.line_inspections.print_time')) ?>:</strong> <span class="mono"><?= esc($inspAtText) ?></span></div>
        <?php if (($record['wo_type'] ?? '') === 'L3' && (($record['sample_weight_min_g'] ?? null) !== null || ($record['sample_weight_avg_g'] ?? null) !== null)): ?>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.line_inspections.sample_weight_title')) ?>:</strong> <span class="mono"><?= esc(lang('QualityLogistics.line_inspections.sample_weight_min_short')) ?> <?= esc((string) ($record['sample_weight_min_g'] ?? '-')) ?> g / <?= esc(lang('QualityLogistics.line_inspections.sample_weight_avg_short')) ?> <?= esc((string) ($record['sample_weight_avg_g'] ?? '-')) ?> g</span></div>
        <?php endif; ?>
      </td>
    </tr>
  </table>

  <table class="data-table">
    <thead>
      <tr>
        <th style="width:28px;" class="text-center">No</th>
        <th><?= esc(lang('QualityLogistics.line_inspections.modal_detail_col_param')) ?></th>
        <th><?= esc(lang('QualityLogistics.line_inspections.modal_detail_col_measured')) ?></th>
        <th style="width:65px;" class="text-center"><?= esc(lang('QualityLogistics.line_inspections.col_status')) ?></th>
        <th><?= esc(lang('QualityLogistics.line_inspections.modal_detail_col_notes')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if ($details === []): ?>
        <tr><td colspan="5" class="text-center" style="color:#64748b;"><?= esc(lang('QualityLogistics.line_inspections.print_detail_empty')) ?></td></tr>
      <?php else: ?>
        <?php foreach ($details as $idx => $d): ?>
          <?php
          $valText = ($d['measured_value'] ?? null) !== null && $d['measured_value'] !== ''
              ? ($d['measured_value'] . (! empty($d['unit_label']) ? ' ' . $d['unit_label'] : ''))
              : (string) ($d['result_label'] ?? '-');
          ?>
          <tr>
            <td class="text-center"><?= $idx + 1 ?></td>
            <td><strong class="mono"><?= esc((string) ($d['param_code'] ?? '')) ?></strong> <?= esc((string) ($d['param_name'] ?? '')) ?></td>
            <td class="mono"><?= esc($valText) ?></td>
            <td class="text-center <?= ! empty($d['is_passed']) ? 'pass' : 'fail' ?>"><?= esc(! empty($d['is_passed']) ? lang('QualityLogistics.line_inspections.status_pass') : lang('QualityLogistics.line_inspections.status_fail_short')) ?></td>
            <td><?= esc((string) ($d['notes'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="notes-box">
    <strong><?= esc(lang('QualityLogistics.line_inspections.modal_detail_findings')) ?>:</strong>
    <?= esc(! empty($record['notes']) ? (string) $record['notes'] : lang('QualityLogistics.line_inspections.empty_notes')) ?>
  </div>

  <?php $qcUsedList = is_array($record['qc_consumables'] ?? null) ? $record['qc_consumables'] : []; ?>
  <?php if ($qcUsedList !== []): ?>
  <table class="data-table" style="margin-top: 10px;">
    <thead>
      <tr>
        <th style="width:28px;" class="text-center">No</th>
        <th><?= esc(lang('QualityLogistics.line_inspections.modal_detail_qc_used')) ?></th>
        <th style="width:120px;" class="text-center"><?= esc(lang('QualityLogistics.line_inspections.col_qty_used')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($qcUsedList as $qIdx => $qc): ?>
      <tr>
        <td class="text-center"><?= $qIdx + 1 ?></td>
        <td><strong class="mono"><?= esc((string) ($qc['item_code'] ?? '')) ?></strong> <?= esc((string) ($qc['item_name'] ?? '')) ?></td>
        <td class="text-center mono"><?= esc(rtrim(rtrim(number_format((float) ($qc['qty_used'] ?? 0), 4, ',', '.'), '0'), ',')) ?> <?= esc((string) ($qc['unit_code'] ?? '')) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <table class="sign-table">
    <tr>
      <td>
        <div><?= esc(lang('QualityLogistics.line_inspections.print_sig_checked')) ?></div>
        <?= \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
            'wo_qc_inspections',
            (int) ($record['id'] ?? 0),
            'INSPECTOR',
            ! empty($record['inspector_id']) ? (int) $record['inspector_id'] : null,
            isset($record['inspected_at']) ? (string) $record['inspected_at'] : null,
            (string) ($record['inspection_number'] ?? ''),
            '',
            60
        ) ?>
        <div class="sign-name"><?= esc((string) ($record['inspector_name'] ?? $printedBy)) ?></div>
        <div style="font-size:7pt; color:#475569; margin-top:2px;"><?= esc(lang('QualityLogistics.line_inspections.print_sig_inspector_role')) ?></div>
      </td>
      <td>
        <div><?= esc(lang('QualityLogistics.line_inspections.print_sig_ack')) ?></div>
        <?php
        $prodSig = \App\Modules\D4\Services\D4PdfService::resolveProductionSignature(
            'wo_qc_inspections',
            (int) ($record['id'] ?? 0),
            (string) ($record['inspection_number'] ?? ''),
            '',
            60
        );
        ?>
        <?php if ($prodSig !== null): ?>
          <?= $prodSig['html'] ?>
          <div class="sign-name"><?= esc($prodSig['name']) ?></div>
        <?php else: ?>
          <div class="sign-space"></div>
          <div class="sign-name">( _____________________ )</div>
        <?php endif; ?>
        <div style="font-size:7pt; color:#475569; margin-top:2px;"><?= esc(lang('QualityLogistics.line_inspections.print_sig_spv_role')) ?></div>
      </td>
    </tr>
  </table>
</body>
</html>
