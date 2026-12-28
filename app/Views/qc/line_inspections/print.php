<?php
$record    = $record ?? [];
$details   = is_array($record['details'] ?? null) ? $record['details'] : [];
$printedBy = $printedBy ?? 'QC Inspector';
$printedAt = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$qciId     = (int) ($record['id'] ?? 0);
$result    = strtoupper((string) ($record['result_status'] ?? '-'));

$inspDateFormatted = formatDisplayWib((string) ($record['inspected_at'] ?? ''), 'd/m/Y H:i', '-');
if ($inspDateFormatted !== '-') {
    $inspDateFormatted .= ' WIB';
}
$statusChipClass = $result === 'TIDAK_LULUS'
    ? 'do-preview-status-chip do-preview-status-chip--amber'
    : 'do-preview-status-chip';
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order-print.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="do-preview-header">
  <div class="do-preview-header-left">
    <a href="<?= site_url('qc/line-inspections') ?>" class="do-preview-back-btn">
      &larr; <?= esc(lang('QualityLogistics.line_inspections.print_back')) ?>
    </a>
    <div>
      <div class="do-preview-title-row">
        <h1 class="do-preview-title"><?= esc(lang('QualityLogistics.line_inspections.print_title')) ?></h1>
        <span class="<?= esc($statusChipClass) ?>"><?= esc(lang('QualityLogistics.line_inspections.print_ready_chip', ['result' => $result])) ?></span>
      </div>
      <p class="do-preview-subtitle">
        <?= esc(lang('QualityLogistics.line_inspections.print_preview_sub', ['qci' => (string) ($record['inspection_number'] ?? '-')])) ?>
      </p>
    </div>
  </div>
  <a href="<?= site_url('qc/line-inspections/' . $qciId . '/print?format=pdf') ?>" target="_blank" rel="noopener" class="do-preview-print-btn" style="text-decoration:none;">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <polyline points="6 9 6 2 18 2 18 9"/>
      <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
      <rect x="6" y="14" width="12" height="8"/>
    </svg>
    <span><?= esc(lang('QualityLogistics.line_inspections.btn_print_result')) ?></span>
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
          <?= esc(lang('QualityLogistics.line_inspections.print_division')) ?><br>
          <?= esc(lang('QualityLogistics.line_inspections.print_address')) ?>
        </p>
      </div>
    </div>

    <div class="do-print-meta-right">
      <div class="do-print-official-badge"><?= esc(lang('QualityLogistics.line_inspections.print_badge')) ?></div>
      <div class="do-print-doctype"><?= esc(lang('QualityLogistics.line_inspections.print_doctype')) ?></div>
      <div class="do-print-doc-meta">
        <span>No. QCI: <strong class="do-print-mono"><?= esc((string) ($record['inspection_number'] ?? '-')) ?></strong></span>
        <span><?= esc(lang('QualityLogistics.line_inspections.print_date_label')) ?> <strong class="do-print-mono"><?= esc($inspDateFormatted) ?></strong></span>
      </div>
    </div>
  </div>

  <div class="do-print-grid-2">
    <div class="do-print-box">
      <div class="do-print-box-title"><?= esc(lang('QualityLogistics.line_inspections.print_wo_info')) ?></div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.line_inspections.col_wo_no')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($record['wo_number'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.line_inspections.print_stage_line')) ?></span>
        <span class="do-print-v"><?= esc((string) ($record['wo_type'] ?? '-')) ?> (<?= esc(lang('QualityLogistics.line_inspections.print_check_seq', ['seq' => (string) (int) ($record['check_sequence'] ?? 1)])) ?>)</span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.line_inspections.col_pro_no')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($record['pro_number'] ?? '-')) ?></span>
      </div>
      <?php if (! empty($record['batch_number'])): ?>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.line_inspections.modal_detail_batch')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc((string) $record['batch_number']) ?></span>
      </div>
      <?php endif; ?>
    </div>

    <div class="do-print-box">
      <div class="do-print-box-title"><?= esc(lang('QualityLogistics.line_inspections.print_status_inspector')) ?></div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.line_inspections.col_result')) ?></span>
        <span class="do-print-v"><?= esc($result) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.line_inspections.print_inspector')) ?></span>
        <span class="do-print-v"><?= esc((string) ($record['inspector_name'] ?? $printedBy)) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.line_inspections.print_time')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc($inspDateFormatted) ?></span>
      </div>
      <?php if (($record['wo_type'] ?? '') === 'L3' && (($record['sample_weight_min_g'] ?? null) !== null || ($record['sample_weight_avg_g'] ?? null) !== null)): ?>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.line_inspections.sample_weight_title')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc(lang('QualityLogistics.line_inspections.sample_weight_min_short')) ?> <?= esc((string) ($record['sample_weight_min_g'] ?? '-')) ?> g / <?= esc(lang('QualityLogistics.line_inspections.sample_weight_avg_short')) ?> <?= esc((string) ($record['sample_weight_avg_g'] ?? '-')) ?> g</span>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <table class="do-print-table" style="margin-bottom: 16px;">
    <thead>
      <tr>
        <th style="width:40px; text-align:center;">No</th>
        <th><?= esc(lang('QualityLogistics.line_inspections.modal_detail_col_param')) ?></th>
        <th><?= esc(lang('QualityLogistics.line_inspections.modal_detail_col_measured')) ?></th>
        <th style="width:110px; text-align:center;"><?= esc(lang('QualityLogistics.line_inspections.col_status')) ?></th>
        <th><?= esc(lang('QualityLogistics.line_inspections.modal_detail_col_notes')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if ($details === []): ?>
        <tr><td colspan="5" style="text-align:center; color:#64748b;"><?= esc(lang('QualityLogistics.line_inspections.print_detail_empty')) ?></td></tr>
      <?php else: ?>
        <?php foreach ($details as $idx => $d): ?>
          <?php
          $valText = ($d['measured_value'] ?? null) !== null && $d['measured_value'] !== ''
              ? ($d['measured_value'] . (! empty($d['unit_label']) ? ' ' . $d['unit_label'] : ''))
              : (string) ($d['result_label'] ?? '-');
          ?>
          <tr>
            <td style="text-align:center;"><?= $idx + 1 ?></td>
            <td><strong class="do-print-mono"><?= esc((string) ($d['param_code'] ?? '')) ?></strong> <?= esc((string) ($d['param_name'] ?? '')) ?></td>
            <td class="do-print-mono"><?= esc($valText) ?></td>
            <td style="text-align:center; font-weight:700; color:<?= ! empty($d['is_passed']) ? '#166534' : '#991b1b' ?>;"><?= esc(! empty($d['is_passed']) ? lang('QualityLogistics.line_inspections.status_pass') : lang('QualityLogistics.line_inspections.status_fail_short')) ?></td>
            <td><?= esc((string) ($d['notes'] ?? '-')) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="do-print-notes">
    <strong><?= esc(lang('QualityLogistics.line_inspections.modal_detail_findings')) ?>:</strong>
    <?= esc(! empty($record['notes']) ? (string) $record['notes'] : lang('QualityLogistics.line_inspections.empty_notes')) ?>
  </div>

  <?php $qcUsedList = is_array($record['qc_consumables'] ?? null) ? $record['qc_consumables'] : []; ?>
  <?php if ($qcUsedList !== []): ?>
  <table class="do-print-table" style="margin-top: 12px; margin-bottom: 12px;">
    <thead>
      <tr>
        <th style="width:40px; text-align:center;">No</th>
        <th><?= esc(lang('QualityLogistics.line_inspections.modal_detail_qc_used')) ?></th>
        <th style="width:140px; text-align:right;"><?= esc(lang('QualityLogistics.line_inspections.col_qty_used')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($qcUsedList as $qIdx => $qc): ?>
      <tr>
        <td style="text-align:center;"><?= $qIdx + 1 ?></td>
        <td><strong class="do-print-mono"><?= esc((string) ($qc['item_code'] ?? '')) ?></strong> <?= esc((string) ($qc['item_name'] ?? '')) ?></td>
        <td style="text-align:right;" class="do-print-mono"><?= esc(rtrim(rtrim(number_format((float) ($qc['qty_used'] ?? 0), 4, ',', '.'), '0'), ',')) ?> <?= esc((string) ($qc['unit_code'] ?? '')) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <div class="do-print-signatures" style="grid-template-columns: repeat(2, 1fr);">
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title"><?= esc(lang('QualityLogistics.line_inspections.print_sig_checked')) ?></div>
        <div class="do-print-sig-role"><?= esc(lang('QualityLogistics.line_inspections.print_sig_inspector_role')) ?></div>
      </div>
      <?= \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
          'wo_qc_inspections',
          (int) ($record['id'] ?? 0),
          'INSPECTOR',
          ! empty($record['inspector_id']) ? (int) $record['inspector_id'] : null,
          isset($record['inspected_at']) ? (string) $record['inspected_at'] : null,
          (string) ($record['inspection_number'] ?? ''),
          '',
          72
      ) ?>
      <div class="do-print-sig-line"><?= esc((string) ($record['inspector_name'] ?? $printedBy)) ?></div>
    </div>
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title"><?= esc(lang('QualityLogistics.line_inspections.print_sig_ack')) ?></div>
        <div class="do-print-sig-role"><?= esc(lang('QualityLogistics.line_inspections.print_sig_spv_role')) ?></div>
      </div>
      <?php
      $prodSig = \App\Modules\D4\Services\D4PdfService::resolveProductionSignature(
          'wo_qc_inspections',
          (int) ($record['id'] ?? 0),
          (string) ($record['inspection_number'] ?? ''),
          '',
          72
      );
      ?>
      <?php if ($prodSig !== null): ?>
        <?= $prodSig['html'] ?>
        <div class="do-print-sig-line"><?= esc($prodSig['name']) ?></div>
      <?php else: ?>
        <div class="do-print-sig-line"><?= esc(lang('QualityLogistics.line_inspections.print_sig_placeholder')) ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
