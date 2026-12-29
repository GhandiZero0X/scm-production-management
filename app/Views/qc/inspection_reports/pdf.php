<?php
$rows        = $rows ?? [];
$kpis        = $kpis ?? [];
$filters     = $filters ?? [];
$printedBy   = $printedBy ?? 'QC Inspector';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$logoDataUri = $logoDataUri ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? lang('QualityLogistics.inspection_reports.pdf_list_title')) ?></title>
  <?php
  $pageSize     = 'A4 landscape';
  $pageMargin   = '10mm 10mm 14mm 10mm';
  $baseFontSize = '8pt';
  $__sharedDir  = defined('APPPATH') ? rtrim((string) APPPATH, '/\\') . '/Views/pdf/' : dirname(__DIR__, 2) . '/pdf/';
  require $__sharedDir . '_official_styles.php';
  ?>
  <style>
    table { width: 100%; border-collapse: collapse; }
    .kpi-table { margin-bottom: 10px; border-spacing: 6px 0; border-collapse: separate; margin-left: -6px; margin-right: -6px; width: calc(100% + 12px); }
    .kpi-cell { border: 1px solid #cbd5e1; border-radius: 3px; background: #f8fafc; padding: 6px 8px; width: 25%; }
    .kpi-label { font-size: 7pt; color: #475569; text-transform: uppercase; font-weight: bold; }
    .kpi-val { font-size: 13pt; font-weight: bold; color: #0f172a; margin-top: 2px; }
    .data-table th, .data-table td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top; }
    .data-table th { background: #1e293b; color: #ffffff; font-weight: bold; font-size: 7.5pt; }
    .text-right { text-align: right !important; }
    .text-center { text-align: center !important; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 7.5pt; }
    .muted { color: #475569; font-size: 7pt; }
    .status-posted { display: inline-block; padding: 1px 5px; font-size: 7pt; font-weight: bold; border-radius: 3px; background: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .status-hold { display: inline-block; padding: 1px 5px; font-size: 7pt; font-weight: bold; border-radius: 3px; background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
    .status-closed { display: inline-block; padding: 1px 5px; font-size: 7pt; font-weight: bold; border-radius: 3px; background: #e5e7eb; color: #374151; border: 1px solid #d1d5db; }
  </style>
</head>
<body>
  <?php
  $statusFilterText = ($filters['status'] ?? '') !== '' ? (string) $filters['status'] : lang('QualityLogistics.inspection_reports.filter_all_status');
  $divisionName = lang('QualityLogistics.inspection_reports.pdf_division');
  $docTitle     = lang('QualityLogistics.inspection_reports.pdf_doc_title');
  $docNumber    = '';
  $docSubtitle  = lang('QualityLogistics.inspection_reports.pdf_status_prefix', ['status' => $statusFilterText]);
  require $__sharedDir . '_official_letterhead.php';
  ?>
  <div class="jfn-filter-strip">
    <strong><?= esc(lang('QualityLogistics.inspection_reports.pdf_printed_by')) ?></strong> <?= esc($printedBy) ?> &bull; <strong><?= esc(lang('QualityLogistics.inspection_reports.pdf_printed_at')) ?></strong> <?= esc($printedAt) ?> &bull; <strong><?= esc(lang('QualityLogistics.inspection_reports.pdf_filter_status')) ?></strong> <?= esc($statusFilterText) ?>
  </div>

  <table class="kpi-table">
    <tr>
      <td class="kpi-cell">
        <div class="kpi-label"><?= esc(lang('QualityLogistics.inspection_reports.kpi_total_month')) ?></div>
        <div class="kpi-val"><?= number_format((int) ($kpis['total_month'] ?? 0), 0, ',', '.') ?></div>
      </td>
      <td class="kpi-cell">
        <div class="kpi-label"><?= esc(lang('QualityLogistics.inspection_reports.pdf_kpi_posted')) ?></div>
        <div class="kpi-val"><?= number_format((int) ($kpis['posted_count'] ?? 0), 0, ',', '.') ?></div>
      </td>
      <td class="kpi-cell">
        <div class="kpi-label"><?= esc(lang('QualityLogistics.inspection_reports.kpi_hold_pending')) ?></div>
        <div class="kpi-val"><?= number_format((int) ($kpis['hold_pending_count'] ?? 0), 0, ',', '.') ?></div>
      </td>
      <td class="kpi-cell">
        <div class="kpi-label"><?= esc(lang('QualityLogistics.inspection_reports.pdf_kpi_closed')) ?></div>
        <div class="kpi-val"><?= number_format((int) ($kpis['closed_count'] ?? 0), 0, ',', '.') ?></div>
      </td>
    </tr>
  </table>

  <table class="data-table">
    <thead>
      <tr>
        <th style="width: 12%;"><?= esc(lang('QualityLogistics.inspection_reports.col_ir_number')) ?></th>
        <th style="width: 16%;"><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_pro_product')) ?></th>
        <th style="width: 22%;"><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_params')) ?></th>
        <th style="width: 7%;" class="text-right"><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_qty_insp')) ?></th>
        <th style="width: 7%;" class="text-right"><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_accepted')) ?></th>
        <th style="width: 7%;" class="text-right"><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_hold_rem')) ?></th>
        <th style="width: 7%;" class="text-right"><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_rejected')) ?></th>
        <th style="width: 9%;"><?= esc(lang('QualityLogistics.inspection_reports.col_status_short')) ?></th>
        <th style="width: 13%;"><?= esc(lang('QualityLogistics.inspection_reports.pdf_col_insp_time')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)) : ?>
        <tr>
          <td colspan="9" class="text-center" style="padding: 16px; color: #6b7280;"><?= esc(lang('QualityLogistics.inspection_reports.pdf_empty')) ?></td>
        </tr>
      <?php else : ?>
        <?php foreach ($rows as $r) : ?>
          <?php
            $status = (string) ($r['status'] ?? '');
            $badgeClass = $status === 'Posted'
              ? 'status-posted'
              : ($status === 'Hold Pending' ? 'status-hold' : 'status-closed');
          ?>
          <tr>
            <td class="mono"><strong><?= esc((string) ($r['ir_number'] ?? '-')) ?></strong></td>
            <td>
              <div class="mono"><strong><?= esc((string) ($r['pro_number'] ?? '-')) ?></strong></div>
              <div class="muted"><?= esc((string) ($r['item_name'] ?? '-')) ?></div>
              <?php if (! empty($r['batch_number']) || ! empty($r['expired_date'])): ?>
                <div class="muted mono">
                  <?= ! empty($r['batch_number']) ? esc((string) $r['batch_number']) : '-' ?>
                  <?= ! empty($r['expired_date']) ? ' · Exp: ' . esc(date('d/m/Y', strtotime((string) $r['expired_date']))) : '' ?>
                </div>
              <?php endif; ?>
            </td>
            <td>
              <?php if (! empty($r['parameters'])) : ?>
                <?php foreach ($r['parameters'] as $p) : ?>
                  <div><?= esc((string) ($p['param_name'] ?? '-')) ?>: <strong><?= esc((string) ($p['recorded_value_text'] ?: '-')) ?></strong></div>
                <?php endforeach; ?>
              <?php else : ?>
                <span class="muted">-</span>
              <?php endif; ?>
            </td>
            <td class="text-right mono"><?= number_format((float) ($r['qty_inspected'] ?? 0), 0, ',', '.') ?></td>
            <td class="text-right mono"><?= number_format((float) ($r['qty_accepted'] ?? 0), 0, ',', '.') ?></td>
            <td class="text-right mono"><?= number_format((float) ($r['qty_hold_remaining'] ?? 0), 0, ',', '.') ?></td>
            <td class="text-right mono"><?= number_format((float) ($r['qty_rejected'] ?? 0), 0, ',', '.') ?></td>
            <td><span class="<?= $badgeClass ?>"><?= esc($status) ?></span></td>
            <td>
              <div><strong><?= esc((string) ($r['inspector_name'] ?? '-')) ?></strong></div>
              <div class="muted mono"><?= esc(substr((string) ($r['inspected_at'] ?? ''), 0, 16)) ?></div>
              <?php if (! empty($r['id']) && ! empty($r['inspector_id'])): ?>
                <?= \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml('inspection_reports', (int) $r['id'], 'INSPECTOR', (int) $r['inspector_id'], (string) ($r['inspected_at'] ?? ''), (string) ($r['ir_number'] ?? ''), (string) ($r['status'] ?? ''), 34) ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</body>
</html>
