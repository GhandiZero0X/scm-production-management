<?php
$row       = $row ?? [];
$irr       = is_array($row['return_inspection'] ?? null) ? $row['return_inspection'] : null;
$rr        = is_array($row['return_receipt'] ?? null) ? $row['return_receipt'] : null;
$disp      = is_array($row['reject_disposition'] ?? null) ? $row['reject_disposition'] : null;
$printedBy = $printedBy ?? 'QC Inspector';
$printedAt = $printedAt ?? formatDisplayWib(nowWib(), 'd/m/Y H:i') . ' WIB';
$srId      = (int) ($row['sales_return_id'] ?? $row['id'] ?? 0);
$docNum    = (string) ($irr['ir_return_number'] ?? $row['return_number'] ?? '-');
$status    = (string) ($row['status'] ?? '-');
$inspAt    = formatDisplayWib((string) ($irr['inspected_at'] ?? $row['qc_verified_at'] ?? ''), 'd/m/Y H:i', '-');
if ($inspAt !== '-') {
    $inspAt .= ' WIB';
}
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order-print.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="do-preview-header">
  <div class="do-preview-header-left">
    <a href="<?= site_url('qc/return-inspections') ?>" class="do-preview-back-btn">
      &larr; <?= esc(lang('QualityLogistics.return_inspections.back_to_list')) ?>
    </a>
    <div>
      <div class="do-preview-title-row">
        <h1 class="do-preview-title"><?= esc(lang('QualityLogistics.return_inspections.print_title')) ?></h1>
        <span class="do-preview-status-chip"><?= esc(lang('QualityLogistics.return_inspections.print_ready_chip', ['status' => $status])) ?></span>
      </div>
      <p class="do-preview-subtitle">
        <?= esc(lang('QualityLogistics.return_inspections.print_subtitle', ['doc' => $docNum])) ?>
      </p>
    </div>
  </div>
  <a href="<?= site_url('qc/return-inspections/' . $srId . '/print?format=pdf') ?>" target="_blank" rel="noopener" class="do-preview-print-btn" style="text-decoration:none;">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <polyline points="6 9 6 2 18 2 18 9"/>
      <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
      <rect x="6" y="14" width="12" height="8"/>
    </svg>
    <span><?= esc(lang('QualityLogistics.return_inspections.print_btn')) ?></span>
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
          <?= esc(lang('QualityLogistics.return_inspections.print_division')) ?><br>
          <?= esc(lang('QualityLogistics.return_inspections.print_address')) ?>
        </p>
      </div>
    </div>

    <div class="do-print-meta-right">
      <div class="do-print-official-badge"><?= esc(lang('QualityLogistics.return_inspections.print_badge')) ?></div>
      <div class="do-print-doctype"><?= esc(lang('QualityLogistics.return_inspections.print_doctype')) ?></div>
      <div class="do-print-doc-meta">
        <span><?= esc(lang('QualityLogistics.return_inspections.print_doc_no_label')) ?> <strong class="do-print-mono"><?= esc($docNum) ?></strong></span>
        <span><?= esc(lang('QualityLogistics.return_inspections.print_time_label')) ?> <strong class="do-print-mono"><?= esc($inspAt) ?></strong></span>
      </div>
    </div>
  </div>

  <div class="do-print-grid-2">
    <div class="do-print-box">
      <div class="do-print-box-title"><?= esc(lang('QualityLogistics.return_inspections.print_info_box')) ?></div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.return_inspections.print_ret_no')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($row['return_number'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.return_inspections.print_customer')) ?></span>
        <span class="do-print-v"><?= esc((string) ($row['customer_name'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.return_inspections.print_product')) ?></span>
        <span class="do-print-v"><?= esc((string) ($row['item_name'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.return_inspections.print_qty_return')) ?></span>
        <span class="do-print-v do-print-mono"><?= number_format((float) ($row['qty_return'] ?? $row['qty_return_base'] ?? 0), 0, ',', '.') ?> <?= esc((string) ($row['unit_code'] ?? 'PCS')) ?></span>
      </div>
    </div>

    <div class="do-print-box">
      <div class="do-print-box-title"><?= esc(lang('QualityLogistics.return_inspections.print_rr_box')) ?></div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.return_inspections.print_rr_no')) ?></span>
        <span class="do-print-v do-print-mono"><?= esc((string) ($rr['rr_number'] ?? '-')) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.return_inspections.print_status')) ?></span>
        <span class="do-print-v"><?= esc($status) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.return_inspections.print_inspector')) ?></span>
        <span class="do-print-v"><?= esc((string) ($irr['inspector_name'] ?? $printedBy)) ?></span>
      </div>
      <?php if ($disp !== null): ?>
        <div class="do-print-kv">
          <span class="do-print-k"><?= esc(lang('QualityLogistics.return_inspections.print_disp_reject')) ?></span>
          <span class="do-print-v"><?= esc((string) ($disp['disposition_type'] ?? '-')) ?></span>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="do-print-box" style="margin-bottom: 16px;">
    <div class="do-print-box-title"><?= esc(lang('QualityLogistics.return_inspections.print_defect_box')) ?></div>
    <div class="do-print-kv">
      <span class="do-print-k"><?= esc(lang('QualityLogistics.return_inspections.print_class_label')) ?></span>
      <span class="do-print-v"><strong><?= esc((string) ($irr['defect_classification'] ?? lang('QualityLogistics.return_inspections.print_no_stage2'))) ?></strong></span>
    </div>
    <div style="font-size: 13px; margin-top: 8px;">
      <?= esc((string) ($irr['physical_condition_notes'] ?? $row['qc_verification_notes'] ?? $row['claim_notes'] ?? '-')) ?>
    </div>
  </div>

  <?php if (! empty($row['claim_notes'])): ?>
    <div class="do-print-notes">
      <strong><?= esc(lang('QualityLogistics.return_inspections.print_complaint')) ?></strong> <?= esc((string) $row['claim_notes']) ?>
    </div>
  <?php endif; ?>

  <?php
  $qrIrr = '';
  if ($irr !== null && ! empty($irr['id']) && ! empty($irr['inspector_id'])) {
      $qrIrr = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
          'return_inspections',
          (int) $irr['id'],
          'INSPECTOR',
          (int) $irr['inspector_id'],
          isset($irr['inspected_at']) ? (string) $irr['inspected_at'] : null,
          (string) ($irr['ir_return_number'] ?? ''),
          '',
          72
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
          72
      );
  }
  ?>
  <div class="do-print-signatures" style="grid-template-columns: repeat(2, 1fr);">
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title"><?= esc(lang('QualityLogistics.return_inspections.print_sig_checked')) ?></div>
        <div class="do-print-sig-role"><?= esc(lang('QualityLogistics.return_inspections.print_sig_inspector_role')) ?></div>
      </div>
      <?= $qrIrr ?>
      <div class="do-print-sig-line"><?= esc((string) ($irr['inspector_name'] ?? $printedBy)) ?></div>
    </div>
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title"><?= esc(lang('QualityLogistics.return_inspections.print_sig_ack')) ?></div>
        <div class="do-print-sig-role"><?= esc(lang('QualityLogistics.return_inspections.print_sig_mgr_role')) ?></div>
      </div>
      <?php
      $prodSig = \App\Modules\D4\Services\D4PdfService::resolveProductionSignature(
          'return_inspections',
          (int) ($irr['id'] ?? 0),
          (string) ($irr['ir_return_number'] ?? ''),
          '',
          72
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
                  72
              ),
              'name' => (string) ($row['approved_by_name'] ?? 'Manager Sales'),
          ];
      }
      ?>
      <?php if ($prodSig !== null): ?>
        <?= $prodSig['html'] ?>
        <div class="do-print-sig-line"><?= esc($prodSig['name']) ?></div>
      <?php else: ?>
        <div class="do-print-sig-line"><?= esc(lang('QualityLogistics.return_inspections.print_sig_placeholder')) ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
