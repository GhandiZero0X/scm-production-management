<?php
$do        = $do ?? [];
$items     = is_array($do['items'] ?? null) ? $do['items'] : [];
$printedBy = $printedBy ?? 'Admin Logistik';
$doType    = strtoupper((string) ($do['do_type'] ?? 'REGULER'));
$status    = (string) ($do['status'] ?? 'Siap Kirim');

$whOrigin = $doType === 'REJECT'
    ? lang('QualityLogistics.do.print_wh_defect')
    : lang('QualityLogistics.do.print_wh_fg');

$doTypeLabel = match ($doType) {
    'REGULER'     => lang('QualityLogistics.do.print_type_reguler'),
    'REJECT'      => lang('QualityLogistics.do.print_type_reject'),
    'PENGGANTI'   => lang('QualityLogistics.do.print_type_pengganti'),
    'REPLACEMENT' => lang('QualityLogistics.do.print_type_pengganti'),
    default       => $doType,
};

$statusChipLabel = match ($status) {
    'Kirim'      => lang('QualityLogistics.do.print_chip_kirim'),
    'Diterima'   => lang('QualityLogistics.do.print_chip_diterima'),
    'Siap Kirim' => lang('QualityLogistics.do.print_chip_siap'),
    default      => lang('QualityLogistics.do.print_chip_default', ['status' => $status]),
};

$statusChipClass = $status === 'Siap Kirim'
    ? 'do-preview-status-chip do-preview-status-chip--amber'
    : 'do-preview-status-chip';

$monthNames = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
    9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];

$rawIssuedDate = (string) ($do['created_at'] ?? ($do['dispatched_at'] ?? ''));
if ($rawIssuedDate !== '' && ($ts = strtotime($rawIssuedDate)) !== false) {
    $issuedDateFormatted = date('d', $ts) . ' ' . ($monthNames[(int) date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
} else {
    $nowWib = \App\Libraries\AppClock::nowWib();
    $issuedDateFormatted = $nowWib->format('d') . ' ' . ($monthNames[(int) $nowWib->format('n')] ?? $nowWib->format('M')) . ' ' . $nowWib->format('Y');
}

$dispatchedText = '-';
if (! empty($do['dispatched_at']) && ($dispTs = strtotime((string) $do['dispatched_at'])) !== false) {
    $dispatchedText = date('d/m/Y H:i', $dispTs) . ' WIB';
} elseif (! empty($do['dispatched_at'])) {
    $dispatchedText = substr((string) $do['dispatched_at'], 0, 16);
}

$totalQty = 0.0;
foreach ($items as $it) {
    $totalQty += (float) ($it['qty_delivered'] ?? 0);
}
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order-print.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Action Header (disembunyikan saat cetak) -->
<div class="do-preview-header">
  <div class="do-preview-header-left">
    <a href="<?= site_url('delivery-orders') ?>" class="do-preview-back-btn">
      &larr; <?= esc(lang('QualityLogistics.do.back_to_list')) ?>
    </a>
    <div>
      <div class="do-preview-title-row">
        <h1 class="do-preview-title"><?= esc(lang('QualityLogistics.do.print_title')) ?></h1>
        <span class="<?= esc($statusChipClass) ?>"><?= esc($statusChipLabel) ?></span>
      </div>
      <p class="do-preview-subtitle">
        <?= esc(lang('QualityLogistics.do.print_subtitle', ['do' => (string) ($do['do_number'] ?? '-')])) ?>
      </p>
    </div>
  </div>
  <a href="<?= site_url('delivery-orders/' . (int) ($do['id'] ?? $do['delivery_order_id'] ?? 0) . '/print?format=pdf') ?>" target="_blank" rel="noopener" class="do-preview-print-btn" style="text-decoration:none;">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <polyline points="6 9 6 2 18 2 18 9"/>
      <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
      <rect x="6" y="14" width="12" height="8"/>
    </svg>
    <span><?= esc(lang('QualityLogistics.do.btn_print_do')) ?></span>
  </a>
</div>

<!-- Printable Document Sheet -->
<div class="do-print-sheet">
  <div class="do-print-header">
    <div class="do-print-brand">
      <div class="do-print-logo-box">
        <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo PT Jatim Food Nusantara">
      </div>
      <div>
        <h2 class="do-print-company">PT JATIM FOOD NUSANTARA</h2>
        <p class="do-print-company-sub">
          <?= esc(lang('QualityLogistics.do.print_division')) ?><br>
          <?= esc(lang('QualityLogistics.do.print_address')) ?>
        </p>
      </div>
    </div>

    <div class="do-print-meta-right">
      <div class="do-print-official-badge"><?= esc(lang('QualityLogistics.do.print_badge')) ?></div>
      <div class="do-print-doctype"><?= esc(lang('QualityLogistics.do.print_doctype')) ?></div>
      <div class="do-print-doc-meta">
        <span><?= esc(lang('QualityLogistics.do.print_no_label')) ?> <strong class="do-print-mono"><?= esc($do['do_number'] ?? '-') ?></strong></span>
        <span><?= esc(lang('QualityLogistics.do.print_issued_label')) ?> <strong class="do-print-mono"><?= esc($issuedDateFormatted) ?></strong></span>
      </div>
    </div>
  </div>

  <div class="do-print-grid-2">
    <div class="do-print-box">
      <div class="do-print-box-title"><?= esc(lang('QualityLogistics.do.print_dest_box')) ?></div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.do.col_customer')) ?></span>
        <strong><?= esc($do['customer_name'] ?? '-') ?></strong>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.do.print_pic_label')) ?></span>
        <span><?= esc(! empty($do['customer_contact']) ? $do['customer_contact'] : '-') ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.do.print_addr_label')) ?></span>
        <span><?= esc($do['shipping_address'] ?? '-') ?></span>
      </div>
    </div>

    <div class="do-print-box">
      <div class="do-print-box-title"><?= esc(lang('QualityLogistics.do.print_doc_box')) ?></div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.do.label_do_type')) ?></span>
        <strong><?= esc($doTypeLabel) ?></strong>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.do.print_ref_so')) ?></span>
        <span class="do-print-mono"><?= esc($do['so_number'] ?? '-') ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.do.print_origin_wh')) ?></span>
        <span><?= esc($whOrigin) ?></span>
      </div>
      <div class="do-print-kv">
        <span class="do-print-k"><?= esc(lang('QualityLogistics.do.col_dispatched_at')) ?></span>
        <span class="do-print-mono"><?= esc($dispatchedText) ?></span>
      </div>
    </div>
  </div>

  <div class="do-print-table-wrap">
    <table class="do-print-table">
      <thead>
        <tr>
          <th class="text-center" style="width:48px;"><?= esc(lang('QualityLogistics.do.col_no')) ?></th>
          <th style="width:120px;"><?= esc(lang('QualityLogistics.do.show_col_item_code')) ?></th>
          <th><?= esc(lang('QualityLogistics.do.show_col_item_name')) ?></th>
          <th class="text-right" style="width:120px;"><?= esc(lang('QualityLogistics.do.col_qty_deliver')) ?></th>
          <th style="width:80px;"><?= esc(lang('QualityLogistics.do.col_unit')) ?></th>
          <th style="width:180px;"><?= esc(lang('QualityLogistics.do.print_col_notes')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($items)) : ?>
          <tr><td colspan="6" class="text-center" style="color:#6b7280;"><?= esc(lang('QualityLogistics.do.show_items_empty')) ?></td></tr>
        <?php else : ?>
          <?php foreach ($items as $idx => $it) : ?>
            <tr>
              <td class="text-center"><?= $idx + 1 ?></td>
              <td><span class="do-print-mono"><?= esc($it['item_code'] ?? '-') ?></span></td>
              <td><?= esc($it['item_name'] ?? '-') ?></td>
              <td class="do-print-qty"><?= number_format((float) ($it['qty_delivered'] ?? 0), 2, ',', '.') ?></td>
              <td><?= esc($it['unit_code'] ?? 'PCS') ?></td>
              <td><?= esc(lang('QualityLogistics.do.print_item_note_default')) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="3" class="text-right"><strong><?= esc(lang('QualityLogistics.do.print_total_qty')) ?></strong></td>
          <td class="do-print-qty"><strong><?= number_format($totalQty, 2, ',', '.') ?></strong></td>
          <td colspan="2"><?= esc(lang('QualityLogistics.do.print_total_suffix', ['count' => count($items)])) ?></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <div class="do-print-notes">
    <strong><?= esc(lang('QualityLogistics.do.print_notes_label')) ?></strong>
    <?= esc(! empty($do['delivery_notes']) ? $do['delivery_notes'] : lang('QualityLogistics.do.print_notes_default')) ?>
  </div>

  <?php
  $doId = (int) ($do['id'] ?? $do['delivery_order_id'] ?? 0);
  $doNum = (string) ($do['do_number'] ?? '');
  $senderUserId = ! empty($do['dispatched_by']) ? (int) $do['dispatched_by'] : (! empty($do['created_by']) ? (int) $do['created_by'] : null);
  $senderRole   = ! empty($do['dispatched_by']) ? 'DISPATCHED' : 'CREATED';
  $senderAt     = ! empty($do['dispatched_by']) ? ($do['dispatched_at'] ?? null) : ($do['created_at'] ?? null);
  $qrSender = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
      'delivery_orders',
      $doId,
      $senderRole,
      $senderUserId,
      $senderAt !== null ? (string) $senderAt : null,
      $doNum,
      $status,
      72
  );
  $qrReceived = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
      'delivery_orders',
      $doId,
      'RECEIVED',
      ! empty($do['received_confirmed_by']) ? (int) $do['received_confirmed_by'] : null,
      isset($do['received_at']) ? (string) $do['received_at'] : null,
      $doNum,
      $status,
      72
  );
  ?>
  <div class="do-print-signatures">
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title"><?= esc(lang('QualityLogistics.do.print_sig_sender')) ?></div>
        <div class="do-print-sig-role"><?= esc(lang('QualityLogistics.do.print_sig_sender_role')) ?></div>
      </div>
      <?= $qrSender ?>
      <div class="do-print-sig-line"><?= esc($printedBy) ?></div>
    </div>
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title"><?= esc(lang('QualityLogistics.do.print_sig_driver')) ?></div>
        <div class="do-print-sig-role"><?= esc(lang('QualityLogistics.do.print_sig_driver_role')) ?></div>
      </div>
      <div class="do-print-sig-line"><?= esc(lang('QualityLogistics.do.print_sig_driver_line')) ?></div>
    </div>
    <div class="do-print-sig-box">
      <div>
        <div class="do-print-sig-title"><?= esc(lang('QualityLogistics.do.print_sig_receiver')) ?></div>
        <div class="do-print-sig-role"><?= esc(lang('QualityLogistics.do.print_sig_receiver_role')) ?></div>
      </div>
      <?= $qrReceived ?>
      <div class="do-print-sig-line"><?= esc(lang('QualityLogistics.do.print_sig_receiver_line')) ?></div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
