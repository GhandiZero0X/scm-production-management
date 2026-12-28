<?php
$row         = $row ?? [];
$irr         = is_array($row['return_inspection'] ?? null) ? $row['return_inspection'] : null;
$rr          = is_array($row['return_receipt'] ?? null) ? $row['return_receipt'] : null;
$disp        = is_array($row['reject_disposition'] ?? null) ? $row['reject_disposition'] : null;
$printedBy   = $printedBy ?? 'QC Inspector';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$logoDataUri = $logoDataUri ?? '';
$docNum      = (string) ($irr['ir_return_number'] ?? $row['return_number'] ?? '-');
$status      = (string) ($row['status'] ?? '-');
$inspAt      = formatDisplayWib((string) ($irr['inspected_at'] ?? $row['qc_verified_at'] ?? ''), 'd/m/Y H:i', '-');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= esc($title ?? lang('QualityLogistics.return_inspections.breadcrumb_list')) ?></title>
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
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 7.5pt; }
    .notes-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 7px 9px; border-radius: 3px; margin-bottom: 10px; font-size: 8pt; }
    .sign-table { margin-top: 28px; }
    .sign-table td { width: 50%; text-align: center; vertical-align: top; padding: 0 18px; }
    .sign-space { height: 52px; }
    .sign-name { font-weight: bold; border-top: 1px solid #334155; padding-top: 4px; display: inline-block; min-width: 170px; }
  </style>
</head>
<body>
  <?php
  $divisionName = lang('QualityLogistics.return_inspections.pdf_division');
  $docTitle     = lang('QualityLogistics.return_inspections.pdf_detail_doc_title');
  $docNumber    = $docNum;
  $docSubtitle  = lang('QualityLogistics.return_inspections.pdf_status_prefix', ['status' => $status]);
  require $__sharedDir . '_official_letterhead.php';
  ?>

  <div class="jfn-filter-strip">
    <strong><?= esc(lang('QualityLogistics.return_inspections.pdf_printed_by')) ?></strong> <?= esc($printedBy) ?> &bull; <strong><?= esc(lang('QualityLogistics.return_inspections.pdf_printed_at')) ?></strong> <?= esc($printedAt) ?>
  </div>

  <table class="meta-grid">
    <tr>
      <td class="meta-box">
        <div class="meta-title"><?= esc(lang('QualityLogistics.return_inspections.print_info_box')) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.return_inspections.print_ret_no')) ?>:</strong> <span class="mono"><?= esc((string) ($row['return_number'] ?? '-')) ?></span></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.return_inspections.print_customer')) ?>:</strong> <?= esc((string) ($row['customer_name'] ?? '-')) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.return_inspections.print_product')) ?>:</strong> <?= esc((string) ($row['item_name'] ?? '-')) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.return_inspections.print_qty_return')) ?>:</strong> <span class="mono"><?= number_format((float) ($row['qty_return'] ?? $row['qty_return_base'] ?? 0), 0, ',', '.') ?> <?= esc((string) ($row['unit_code'] ?? 'PCS')) ?></span></div>
      </td>
      <td class="meta-box">
        <div class="meta-title"><?= esc(lang('QualityLogistics.return_inspections.print_rr_box')) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.return_inspections.print_rr_no')) ?>:</strong> <span class="mono"><?= esc((string) ($rr['rr_number'] ?? '-')) ?></span></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.return_inspections.print_status')) ?>:</strong> <?= esc($status) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.return_inspections.print_inspector')) ?>:</strong> <?= esc((string) ($irr['inspector_name'] ?? $printedBy)) ?></div>
        <div class="meta-row"><strong><?= esc(lang('QualityLogistics.return_inspections.print_time_label')) ?></strong> <span class="mono"><?= esc($inspAt) ?></span></div>
        <?php if ($disp !== null): ?>
          <div class="meta-row"><strong><?= esc(lang('QualityLogistics.return_inspections.print_disp_reject')) ?>:</strong> <?= esc((string) ($disp['disposition_type'] ?? '-')) ?></div>
        <?php endif; ?>
      </td>
    </tr>
  </table>

  <div class="notes-box">
    <div style="font-size:7pt; font-weight:bold; color:#475569; text-transform:uppercase; margin-bottom:3px;"><?= esc(lang('QualityLogistics.return_inspections.print_defect_box')) ?></div>
    <div><strong><?= esc((string) ($irr['defect_classification'] ?? lang('QualityLogistics.return_inspections.print_no_stage2'))) ?></strong></div>
    <div style="margin-top:4px;"><?= esc((string) ($irr['physical_condition_notes'] ?? $row['qc_verification_notes'] ?? $row['claim_notes'] ?? '-')) ?></div>
  </div>

  <?php if (! empty($row['claim_notes'])): ?>
    <div class="notes-box">
      <strong><?= esc(lang('QualityLogistics.return_inspections.print_complaint')) ?></strong> <?= esc((string) $row['claim_notes']) ?>
    </div>
  <?php endif; ?>

  <?php
  $srId = (int) ($row['sales_return_id'] ?? $row['id'] ?? 0);
  $qrIrr = '<div class="sign-space"></div>';
  if ($irr !== null && ! empty($irr['id']) && ! empty($irr['inspector_id'])) {
      $qrIrr = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
          'return_inspections',
          (int) $irr['id'],
          'INSPECTOR',
          (int) $irr['inspector_id'],
          isset($irr['inspected_at']) ? (string) $irr['inspected_at'] : null,
          (string) ($irr['ir_return_number'] ?? ''),
          '',
          60
      );
  } elseif (! empty($row['qc_verified_by']) && $srId > 0) {
      $qrIrr = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
          'sales_returns',
          $srId,
          'QC',
          (int) $row['qc_verified_by'],
          isset($row['qc_verified_at']) ? (string) $row['qc_verified_at'] : null,
          (string) ($row['return_number'] ?? ''),
          $status,
          60
      );
  }
  ?>
  <table class="sign-table">
    <tr>
      <td>
        <div><?= esc(lang('QualityLogistics.return_inspections.print_sig_checked')) ?></div>
        <?= $qrIrr ?>
        <div class="sign-name"><?= esc((string) ($irr['inspector_name'] ?? $printedBy)) ?></div>
        <div style="font-size:7pt; color:#475569; margin-top:2px;"><?= esc(lang('QualityLogistics.return_inspections.print_sig_inspector_role')) ?></div>
      </td>
      <td>
        <div><?= esc(lang('QualityLogistics.return_inspections.print_sig_ack')) ?></div>
        <?php
        $prodSig = \App\Modules\D4\Services\D4PdfService::resolveProductionSignature(
            'return_inspections',
            (int) ($irr['id'] ?? 0),
            (string) ($irr['ir_return_number'] ?? ''),
            '',
            60
        );
        if ($prodSig === null && ! empty($row['approved_by']) && $srId > 0) {
            $prodSig = [
                'html' => \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
                    'sales_returns',
                    $srId,
                    'APPROVED',
                    (int) $row['approved_by'],
                    isset($row['approved_at']) ? (string) $row['approved_at'] : null,
                    (string) ($row['return_number'] ?? ''),
                    $status,
                    60
                ),
                'name' => (string) ($row['approved_by_name'] ?? 'Manager Sales'),
            ];
        }
        ?>
        <?php if ($prodSig !== null): ?>
          <?= $prodSig['html'] ?>
          <div class="sign-name"><?= esc($prodSig['name']) ?></div>
        <?php else: ?>
          <div class="sign-space"></div>
          <div class="sign-name">( _____________________ )</div>
        <?php endif; ?>
        <div style="font-size:7pt; color:#475569; margin-top:2px;"><?= esc(lang('QualityLogistics.return_inspections.print_sig_mgr_role')) ?></div>
      </td>
    </tr>
  </table>
</body>
</html>
