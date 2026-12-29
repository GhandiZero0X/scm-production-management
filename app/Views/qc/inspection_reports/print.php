<?php
$ir          = $ir ?? [];
$params      = is_array($ir['parameters'] ?? null) ? $ir['parameters'] : [];
$resolutions = is_array($ir['resolutions'] ?? null) ? $ir['resolutions'] : [];
$printedBy   = $printedBy ?? 'QC Inspector';
$printedAt   = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$status      = (string) ($ir['status'] ?? 'Posted');
$irId        = (int) ($ir['id'] ?? 0);

$statusChipLabel = match ($status) {
    'Posted'       => lang('QualityLogistics.inspection_reports.print_chip_posted'),
    'Hold Pending' => lang('QualityLogistics.inspection_reports.print_chip_hold'),
    'Closed'       => lang('QualityLogistics.inspection_reports.print_chip_closed'),
    default        => lang('QualityLogistics.inspection_reports.print_chip_default', ['status' => $status]),
};

$statusChipClass = $status === 'Hold Pending'
    ? 'do-preview-status-chip do-preview-status-chip--amber'
    : 'do-preview-status-chip';

$inspDateFormatted = formatDisplayWib((string) ($ir['inspected_at'] ?? ''), 'd/m/Y H:i', '-');
if ($inspDateFormatted !== '-') {
    $inspDateFormatted .= ' WIB';
}
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order-print.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="do-preview-header">
  <div class="do-preview-header-left">
    <a href="<?= site_url('qc/inspection-reports') ?>" class="do-preview-back-btn">
      &larr; <?= esc(lang('QualityLogistics.inspection_reports.back_to_list')) ?>
    </a>
    <div>
      <div class="do-preview-title-row">
        <h1 class="do-preview-title"><?= esc(lang('QualityLogistics.inspection_reports.print_title')) ?></h1>
        <span class="<?= esc($statusChipClass) ?>"><?= esc($statusChipLabel) ?></span>
      </div>
      <p class="do-preview-subtitle">
        <?= esc(lang('QualityLogistics.inspection_reports.print_subtitle', ['ir' => (string) ($ir['ir_number'] ?? '-')])) ?>
      </p>
    </div>
  </div>
  <a href="<?= site_url('qc/inspection-reports/' . $irId . '/print?format=pdf') ?>" target="_blank" rel="noopener" class="do-preview-print-btn" style="text-decoration:none;">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <polyline points="6 9 6 2 18 2 18 9"/>
      <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
      <rect x="6" y="14" width="12" height="8"/>
    </svg>
    <span><?= esc(lang('QualityLogistics.inspection_reports.print_btn')) ?></span>
  </a>
</div>

<div class="do-print-sheet">
  <div class="do-print-header">
    <div class="do-print-brand">
      <div class="do-print-logo-box">
        <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo PT Jatim Food Nusantara">
      </div>
      <div>
        <h2 class="do-print-company">PT JATIM FOOD NUSANTARA</h2>
        <p class="do-print-company-sub">
          <?= esc(lang('QualityLogistics.inspection_reports.print_division')) ?><br>
          <?= esc(lang('QualityLogistics.inspection_reports.print_address')) ?>
        </p>
      </div>
    </div>

    <div class="do-print-meta-right">
      <div class="do-print-official-badge"><?= esc(lang('QualityLogistics.inspection_reports.print_badge')) ?></div>
      <div class="do-print-doctype"><?= esc(lang('QualityLogistics.inspection_reports.print_doctype')) ?></div>
      <div class="do-print-doc-meta">
        <span><?= esc(lang('QualityLogistics.inspection_reports.col_ir_no')) ?>: <strong class="do-print-mono"><?= esc((string) ($ir['ir_number'] ?? '-')) ?></strong></span>
        <span><?= esc(lang('QualityLogistics.inspection_reports.print_date_label')) ?> <strong class="do-print-mono"><?= esc($inspDateFormatted) ?></strong></span>
      </div>
    </div>
  </div>

  <div class="do-print-grid-2">
    <div class="do-print-box">
      <div class="do-print-box-title"><?= esc(lang('QualityLogistics.inspection_reports.print_pro_info')) ?></div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.inspection_reports.col_pro_number')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($ir['pro_number'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.inspection_reports.print_fg_label')) ?></span>
        <span class="do-print-v"><?= esc((string) ($ir['item_name'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.inspection_reports.print_item_code')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($ir['item_code'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.inspection_reports.print_batch_label')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($ir['batch_number'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.inspection_reports.print_expiry_label')) ?></span>
        <span class="do-print-v do-print-mono"><?= ! empty($ir['expired_date']) ? esc(date('d/m/Y', strtotime((string) $ir['expired_date']))) : '-' ?></span>
      </div>
    </div>

    <div class="do-print-box">
      <div class="do-print-box-title"><?= esc(lang('QualityLogistics.inspection_reports.print_status_inspector')) ?></div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.inspection_reports.print_ir_status')) ?></span>
        <span class="do-print-v"><?= esc($status) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.inspection_reports.print_inspector')) ?></span>
        <span class="do-print-v"><?= esc((string) ($ir['inspector_name'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.inspection_reports.print_time')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc($inspDateFormatted) ?></span>
      </div>
    </div>
  </div>

  <table class="do-print-table" style="margin-bottom: 16px;">
    <thead>
      <tr>
        <th style="text-align:center;"><?= esc(lang('QualityLogistics.inspection_reports.print_qty_inspected')) ?></th>
        <th style="text-align:center;"><?= esc(lang('QualityLogistics.inspection_reports.print_qty_accepted')) ?></th>
        <th style="text-align:center;"><?= esc(lang('QualityLogistics.inspection_reports.print_qty_hold_rem')) ?></th>
        <th style="text-align:center;"><?= esc(lang('QualityLogistics.inspection_reports.print_qty_rejected')) ?></th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td style="text-align:center; font-weight:700;" class="do-print-mono"><?= number_format((float) ($ir['qty_inspected'] ?? 0), 0, ',', '.') ?></td>
        <td style="text-align:center; font-weight:700; color:#166534;" class="do-print-mono"><?= number_format((float) ($ir['qty_accepted'] ?? 0), 0, ',', '.') ?></td>
        <td style="text-align:center; font-weight:700; color:#92400e;" class="do-print-mono"><?= number_format((float) ($ir['qty_hold_remaining'] ?? $ir['qty_hold'] ?? 0), 0, ',', '.') ?></td>
        <td style="text-align:center; font-weight:700; color:#991b1b;" class="do-print-mono"><?= number_format((float) ($ir['qty_rejected'] ?? 0), 0, ',', '.') ?></td>
      </tr>
    </tbody>
  </table>

  <?php if (! empty($ir['hold_notes'])): ?>
    <div class="do-print-notes"><strong><?= esc(lang('QualityLogistics.inspection_reports.print_hold_notes')) ?></strong> <?= esc((string) $ir['hold_notes']) ?></div>
  <?php endif; ?>

  <table class="do-print-table" style="margin-bottom: 16px;">
    <thead>
      <tr>
        <th style="width:40px; text-align:center;"><?= esc(lang('QualityLogistics.inspection_reports.print_col_no')) ?></th>
        <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_param')) ?></th>
        <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_value')) ?></th>
        <th style="width:110px; text-align:center;"><?= esc(lang('QualityLogistics.inspection_reports.col_status_short')) ?></th>
        <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_note')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if ($params === []): ?>
        <tr><td colspan="5" style="text-align:center; color:#64748b;"><?= esc(lang('QualityLogistics.inspection_reports.print_params_empty')) ?></td></tr>
      <?php else: ?>
        <?php foreach ($params as $idx => $p): ?>
          <tr>
            <td style="text-align:center;"><?= $idx + 1 ?></td>
            <td><strong class="do-print-mono"><?= esc((string) ($p['param_code'] ?? '')) ?></strong> <?= esc((string) ($p['param_name'] ?? '')) ?></td>
            <td class="do-print-mono"><?= esc((string) ($p['recorded_value_text'] ?? $p['recorded_value_num'] ?? $p['result_label'] ?? '-')) ?></td>
            <td style="text-align:center; font-weight:700; color:<?= ! empty($p['is_passed']) ? '#166534' : '#991b1b' ?>;"><?= ! empty($p['is_passed']) ? esc(lang('QualityLogistics.inspection_reports.print_pass')) : esc(lang('QualityLogistics.inspection_reports.print_fail')) ?></td>
            <td><?= esc((string) ($p['notes'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?php if ($resolutions !== []): ?>
    <table class="do-print-table" style="margin-bottom: 16px;">
      <thead>
        <tr>
          <th style="width:40px; text-align:center;"><?= esc(lang('QualityLogistics.inspection_reports.print_col_no')) ?></th>
          <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_res_type')) ?></th>
          <th style="text-align:right;"><?= esc(lang('QualityLogistics.inspection_reports.print_col_res_qty')) ?></th>
          <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_res_by')) ?></th>
          <th><?= esc(lang('QualityLogistics.inspection_reports.col_time')) ?></th>
          <th><?= esc(lang('QualityLogistics.inspection_reports.print_col_note')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($resolutions as $idx => $r): ?>
          <tr>
            <td style="text-align:center;"><?= $idx + 1 ?></td>
            <td><?= esc($r['resolution_type'] === 'RELEASE_ACCEPTED' ? lang('QualityLogistics.inspection_reports.js_res_release') : lang('QualityLogistics.inspection_reports.js_res_reject')) ?></td>
            <td style="text-align:right;" class="do-print-mono"><?= number_format((float) ($r['qty_resolved'] ?? 0), 0, ',', '.') ?></td>
            <td><?= esc((string) ($r['resolved_by_name'] ?? '-')) ?></td>
            <td class="do-print-mono"><?= formatDisplayWib((string) ($r['resolved_at'] ?? ''), 'd/m/Y H:i', '-') ?></td>
            <td><?= esc((string) ($r['notes'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <div class="do-print-signatures" style="grid-template-columns: 1fr;">
    <div class="do-print-sig-box" style="max-width: 280px; margin: 0 auto;">
      <div>
        <div class="do-print-sig-title"><?= esc(lang('QualityLogistics.inspection_reports.print_sig_checked')) ?></div>
        <div class="do-print-sig-role"><?= esc(lang('QualityLogistics.inspection_reports.print_sig_inspector_role')) ?></div>
      </div>
      <?= \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
          'inspection_reports',
          (int) ($ir['id'] ?? 0),
          'INSPECTOR',
          ! empty($ir['inspector_id']) ? (int) $ir['inspector_id'] : null,
          isset($ir['inspected_at']) ? (string) $ir['inspected_at'] : null,
          (string) ($ir['ir_number'] ?? ''),
          (string) ($ir['status'] ?? ''),
          72
      ) ?>
      <div class="do-print-sig-line"><?= esc((string) ($ir['inspector_name'] ?? $printedBy)) ?></div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
