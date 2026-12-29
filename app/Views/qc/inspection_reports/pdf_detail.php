<?php
$ir          = $ir ?? [];
$params      = is_array($ir['parameters'] ?? null) ? $ir['parameters'] : [];
$resolutions = is_array($ir['resolutions'] ?? null) ? $ir['resolutions'] : [];
$printedBy   = $printedBy ?? 'QC Inspector';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$logoDataUri = $logoDataUri ?? '';
$status      = (string) ($ir['status'] ?? 'Posted');
$inspAtText  = formatDisplayWib((string) ($ir['inspected_at'] ?? ''), 'd/m/Y H:i', '-');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? lang('QualityLogistics.inspection_reports.index_title')) ?></title>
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
    .kpi-table { margin-bottom: 10px; border-spacing: 6px 0; border-collapse: separate; margin-left: -6px; margin-right: -6px; width: calc(100% + 12px); }
    .kpi-cell { border: 1px solid #cbd5e1; border-radius: 3px; background: #f8fafc; padding: 6px 8px; width: 25%; text-align: center; }
    .kpi-label { font-size: 6.5pt; color: #475569; text-transform: uppercase; font-weight: bold; }
    .kpi-val { font-size: 12pt; font-weight: bold; color: #0f172a; margin-top: 2px; }
    .data-table { margin-bottom: 10px; }
    .data-table th, .data-table td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top; }
    .data-table th { background: #1e293b; color: #ffffff; font-weight: bold; font-size: 7.5pt; }
    .section-title { font-size: 8.5pt; font-weight: bold; color: #0f172a; margin: 10px 0 4px 0; }
    .text-right { text-align: right !important; }
    .text-center { text-align: center !important; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 7.5pt; }
    .pass { color: #166534; font-weight: bold; }
    .fail { color: #991b1b; font-weight: bold; }
    .sign-table { margin-top: 22px; }
    .sign-table td { width: 50%; text-align: center; vertical-align: top; padding: 0 18px; }
    .sign-space { height: 50px; }
    .sign-name { font-weight: bold; border-top: 1px solid #334155; padding-top: 4px; display: inline-block; min-width: 170px; }
  </style>
</head>
<body>
  <?php
  $divisionName = lang('QualityLogistics.inspection_reports.pdf_division');
  $docTitle     = lang('QualityLogistics.inspection_reports.pdf_doc_title');
  $docNumber    = (string) ($ir['ir_number'] ?? '-');
  $docSubtitle  = lang('QualityLogistics.inspection_reports.pdf_status_prefix', ['status' => $status]);
  require $__sharedDir . '_official_letterhead.php';
  ?>

  <div class="jfn-filter-strip">
    <strong><?= esc(lang('QualityLogistics.inspection_reports.pdf_printed_by')) ?></strong> <?= esc($printedBy) ?> &bull; <strong><?= esc(lang('QualityLogistics.inspection_reports.pdf_printed_at')) ?></strong> <?= esc($printedAt) ?>
  </div>

  <table class="meta-grid">
    <tr>
      <td class="meta-box">
        <div class="meta-title"><?= esc(lang('QualityLogistics.inspection_reports.print_pro_info')) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.inspection_reports.col_pro_number')) ?>:</strong> <span class="mono"><?= esc((string) ($ir['pro_number'] ?? '-')) ?></span></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.inspection_reports.print_fg_label')) ?>:</strong> <?= esc((string) ($ir['item_name'] ?? '-')) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.inspection_reports.print_item_code')) ?>:</strong> <span class="mono"><?= esc((string) ($ir['item_code'] ?? '-')) ?></span></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.inspection_reports.print_batch_label')) ?>:</strong> <span class="mono"><?= esc((string) ($ir['batch_number'] ?? '-')) ?></span></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.inspection_reports.print_expiry_label')) ?>:</strong> <span class="mono"><?= ! empty($ir['expired_date']) ? esc(date('d/m/Y', strtotime((string) $ir['expired_date']))) : '-' ?></span></div>
      </td>
      <td class="meta-box">
        <div class="meta-title"><?= esc(lang('QualityLogistics.inspection_reports.print_status_inspector')) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.inspection_reports.print_ir_status')) ?>:</strong> <?= esc($status) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.inspection_reports.print_inspector')) ?>:</strong> <?= esc((string) ($ir['inspector_name'] ?? '-')) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.inspection_reports.print_time')) ?>:</strong> <span class="mono"><?= esc($inspAtText) ?></span></div>
      </td>
    </tr>
  </table>

  <table class="kpi-table">
    <tr>
      <td class="kpi-cell">
        <div class="kpi-label"><?= esc(lang('QualityLogistics.inspection_reports.print_qty_inspected')) ?></div>
        <div class="kpi-val"><?= number_format((float) ($ir['qty_inspected'] ?? 0), 0, ',', '.') ?></div>
      </td>
      <td class="kpi-cell">
        <div class="kpi-label"><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_accepted')) ?></div>
        <div class="kpi-val" style="color:#166534;"><?= number_format((float) ($ir['qty_accepted'] ?? 0), 0, ',', '.') ?></div>
      </td>
      <td class="kpi-cell">
        <div class="kpi-label"><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_hold_rem')) ?></div>
        <div class="kpi-val" style="color:#92400e;"><?= number_format((float) ($ir['qty_hold_remaining'] ?? $ir['qty_hold'] ?? 0), 0, ',', '.') ?></div>
      </td>
      <td class="kpi-cell">
        <div class="kpi-label"><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_rejected')) ?></div>
        <div class="kpi-val" style="color:#991b1b;"><?= number_format((float) ($ir['qty_rejected'] ?? 0), 0, ',', '.') ?></div>
      </td>
    </tr>
  </table>

  <?php if (! empty($ir['hold_notes'])): ?>
    <div style="border:1px solid #fcd34d; background:#fef3c7; padding:6px 8px; border-radius:3px; margin-bottom:10px; font-size:8pt;">
      <strong><?= esc(lang('QualityLogistics.inspection_reports.print_hold_notes')) ?></strong> <?= esc((string) $ir['hold_notes']) ?>
    </div>
  <?php endif; ?>

  <div class="section-title"><?= esc(lang('QualityLogistics.inspection_reports.pdf_section_params')) ?></div>
  <table class="data-table">
    <thead>
      <tr>
        <th style="width:28px;" class="text-center"><?= esc(lang('QualityLogistics.inspection_reports.print_col_no')) ?></th>
        <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_param')) ?></th>
        <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_value')) ?></th>
        <th style="width:70px;" class="text-center"><?= esc(lang('QualityLogistics.inspection_reports.col_status_short')) ?></th>
        <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_note')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if ($params === []): ?>
        <tr><td colspan="5" class="text-center" style="color:#64748b;"><?= esc(lang('QualityLogistics.inspection_reports.print_params_empty')) ?></td></tr>
      <?php else: ?>
        <?php foreach ($params as $idx => $p): ?>
          <tr>
            <td class="text-center"><?= $idx + 1 ?></td>
            <td><strong class="mono"><?= esc((string) ($p['param_code'] ?? '')) ?></strong> <?= esc((string) ($p['param_name'] ?? '')) ?></td>
            <td class="mono"><?= esc((string) ($p['recorded_value_text'] ?? $p['recorded_value_num'] ?? $p['result_label'] ?? '-')) ?></td>
            <td class="text-center <?= ! empty($p['is_passed']) ? 'pass' : 'fail' ?>"><?= ! empty($p['is_passed']) ? esc(lang('QualityLogistics.inspection_reports.print_pass')) : esc(lang('QualityLogistics.inspection_reports.print_fail')) ?></td>
            <td><?= esc((string) ($p['notes'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?php if ($resolutions !== []): ?>
    <div class="section-title"><?= esc(lang('QualityLogistics.inspection_reports.pdf_section_resolutions')) ?></div>
    <table class="data-table">
      <thead>
        <tr>
          <th style="width:28px;" class="text-center"><?= esc(lang('QualityLogistics.inspection_reports.print_col_no')) ?></th>
          <th><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_res_type')) ?></th>
          <th class="text-right"><?= esc(lang('QualityLogistics.inspection_reports.print_col_res_qty')) ?></th>
          <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_res_by')) ?></th>
          <th><?= esc(lang('QualityLogistics.inspection_reports.col_time')) ?></th>
          <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_note')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($resolutions as $idx => $r): ?>
          <tr>
            <td class="text-center"><?= $idx + 1 ?></td>
            <td><?= esc($r['resolution_type'] === 'RELEASE_ACCEPTED' ? lang('QualityLogistics.inspection_reports.js_res_release') : lang('QualityLogistics.inspection_reports.js_res_reject')) ?></td>
            <td class="text-right mono"><?= number_format((float) ($r['qty_resolved'] ?? 0), 0, ',', '.') ?></td>
            <td><?= esc((string) ($r['resolved_by_name'] ?? '-')) ?></td>
            <td class="mono"><?= formatDisplayWib((string) ($r['resolved_at'] ?? ''), 'd/m/Y H:i', '-') ?></td>
            <td><?= esc((string) ($r['notes'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <table class="sign-table">
    <tr>
      <td style="width:100%; text-align:center;">
        <div><?= esc(lang('QualityLogistics.inspection_reports.print_sig_checked')) ?></div>
        <?= \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
            'inspection_reports',
            (int) ($ir['id'] ?? 0),
            'INSPECTOR',
            ! empty($ir['inspector_id']) ? (int) $ir['inspector_id'] : null,
            isset($ir['inspected_at']) ? (string) $ir['inspected_at'] : null,
            (string) ($ir['ir_number'] ?? ''),
            (string) ($ir['status'] ?? ''),
            60
        ) ?>
        <div class="sign-name"><?= esc((string) ($ir['inspector_name'] ?? 'QC Inspector')) ?></div>
        <div style="font-size:7pt; color:#475569; margin-top:2px;"><?= esc(lang('QualityLogistics.inspection_reports.print_sig_inspector_role')) ?></div>
      </td>
    </tr>
  </table>
</body>
</html>

