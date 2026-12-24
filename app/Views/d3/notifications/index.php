<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$events = is_array($events ?? null) ? $events : [];
$pendingWos = $notifData['pending_material'] ?? [];
$spbbLanjutan = $notifData['spbb_lanjutan'] ?? [];
$nearExpiry = $notifData['near_expiry'] ?? [];
$totalNotif = count($pendingWos) + count($spbbLanjutan) + count($nearExpiry);
$canViewWo = $canViewWo ?? false;
$isPpic = ($roleCode ?? '') === 'ppic_manager';
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Production.notifications.title')) ?></h1>
  </div>
  <div class="jfn-page-actions">
    <span class="jfn-caption"><?= (int) ($pendingCount ?? 0) ?> perlu ditindaklanjuti</span>
  </div>
</div>

<section class="jfn-card mb-3" data-live-refresh-zone="d3-notifications-events" data-live-domain="D3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Perlu Ditindaklanjuti dan Selesai</h2>
  </div>
  <?php if ($events === []): ?>
    <p class="jfn-caption mb-0">Belum ada notifikasi.</p>
  <?php else: ?>
    <div class="d3-notification-list">
      <?php foreach ($events as $event): ?>
        <article class="d3-notification-row<?= empty($event['is_resolved']) ? ' is-unread' : '' ?>">
          <div>
            <strong><?= esc($event['title']) ?></strong>
            <div><?= esc($event['message']) ?></div>
            <div class="jfn-caption"><?= esc($event['time_label']) ?>, <?= esc($event['status_label'] ?? (empty($event['is_resolved']) ? 'Perlu ditindaklanjuti' : 'Selesai')) ?><?php if (! empty($event['is_resolved']) && ! empty($event['resolved_label'])): ?> - <?= esc($event['resolved_label']) ?><?php endif; ?></div>
          </div>
          <div class="d3-notification-actions">
            <a class="btn-jfn-primary btn-jfn-sm" href="<?= esc($event['url'], 'attr') ?>">Lihat</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($isPpic): ?>
<section class="jfn-card mb-3" data-live-refresh-zone="d3-notifications-pending-wo" data-live-domain="D3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">WO Menunggu Bahan</h2>
    <span class="jfn-caption"><?= count($pendingWos) ?> WO</span>
  </div>
  <?php if ($pendingWos === []): ?>
    <p class="jfn-caption mb-0">Tidak ada WO menunggu bahan.</p>
  <?php else: ?>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col">No. WO</th><th scope="col">Diperbarui</th><th scope="col">No. PRO</th><th scope="col">Tahap</th><th scope="col">Produk</th><th scope="col" class="jfn-num">Target</th><th scope="col" class="no-sort">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($pendingWos as $wo): ?>
        <tr>
          <td><?php if ($canViewWo): ?><a class="jfn-doc-pill jfn-doc-wo" href="<?= site_url('production/work-orders/' . (int) $wo['id']) ?>"><?= esc($wo['wo_number']) ?></a><?php else: ?><span class="jfn-doc-pill jfn-doc-wo"><?= esc($wo['wo_number']) ?></span><?php endif; ?></td>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['updated_at'] ?? null)) ?></td>
          <td><a href="<?= site_url('production/orders/' . $wo['pro_id']) ?>"><?= esc($wo['pro_number']) ?></a></td>
          <td><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></td>
          <td><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></td>
          <td class="jfn-num"><?= esc(number_format((float) $wo['qty_target'], 0, ',', '.')) ?> <?= in_array($wo['wo_type'] ?? '', ['L1', 'L2'], true) ? 'kg' : 'pcs' ?></td>
          <td><?php if ($canViewWo): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/work-orders/' . $wo['id']) ?>">Lihat WO</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<section class="jfn-card mb-3" data-live-refresh-zone="d3-notifications-spbb-lanjutan" data-live-domain="D3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">SPBB Lanjutan</h2>
    <span class="jfn-caption"><?= count($spbbLanjutan) ?> pengajuan</span>
  </div>
  <?php if ($spbbLanjutan === []): ?>
    <p class="jfn-caption mb-0">Tidak ada pengajuan SPBB Lanjutan.</p>
  <?php else: ?>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col">No. SPBB Lanjutan</th><th scope="col">Dibuat</th><th scope="col">No. WO</th><th scope="col">No. PRO</th><th scope="col">SPBB Awal</th><th scope="col">Alasan</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php foreach ($spbbLanjutan as $spbb): ?>
        <?php $st = (string) ($spbb['status'] ?? 'Requested'); ?>
        <tr>
          <td><span class="jfn-doc-pill jfn-doc-code"><?= esc($spbb['spbb_number'] ?? $spbb['doc_number'] ?? '-') ?></span></td>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['created_at'] ?? null)) ?><?php if (! empty($spbb['posted_at'])): ?><div class="jfn-caption">Diserahkan <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['posted_at'])) ?></div><?php endif; ?></td>
          <td><?php if (! empty($spbb['work_order_id'] ?? $spbb['wo_id'] ?? null)): ?><a href="<?= site_url('production/work-orders/' . (int) ($spbb['work_order_id'] ?? $spbb['wo_id'])) ?>"><?= esc($spbb['wo_number'] ?? ('WO #' . ($spbb['work_order_id'] ?? $spbb['wo_id']))) ?></a><?php else: ?>-<?php endif; ?></td>
          <td><?php if (! empty($spbb['pro_id'])): ?><a href="<?= site_url('production/orders/' . (int) $spbb['pro_id']) ?>"><?= esc($spbb['pro_number'] ?? ('PRO #' . $spbb['pro_id'])) ?></a><?php else: ?>-<?php endif; ?></td>
          <td><?= esc($spbb['parent_spbb_number'] ?? ($spbb['parent_spbb_id'] ? 'SPBB #' . $spbb['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($spbb['request_notes'] ?? $spbb['notes'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $st === 'Posted' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($st === 'Posted' ? 'Sudah Diserahkan' : 'Menunggu Gudang') ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<section class="jfn-card mb-3" data-live-refresh-zone="d3-notifications-near-expiry" data-live-domain="D3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Sisa WH-PROD Mendekati Kedaluwarsa</h2>
    <span class="jfn-caption"><?= count($nearExpiry) ?> batch</span>
  </div>
  <?php if ($nearExpiry === []): ?>
    <p class="jfn-caption mb-0">Tidak ada batch mendekati kedaluwarsa.</p>
  <?php else: ?>
  <?php if (count($nearExpiry) >= 25): ?><p class="jfn-caption">Menampilkan 25 batch pertama. Pakai yang kedaluwarsanya paling awal dulu.</p><?php endif; ?>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col">Item</th><th scope="col">Batch</th><th scope="col">Tanggal Kedaluwarsa</th><th scope="col">Status</th><th scope="col" class="jfn-num">Saldo WH-PROD</th></tr></thead>
      <tbody>
      <?php foreach ($nearExpiry as $batch): ?>
        <?php
        $age = (string) ($batch['age_status'] ?? 'NEAR_EXPIRY');
        $ageLabel = match ($age) {
            'EXPIRED' => 'Kedaluwarsa',
            'NEAR_EXPIRY' => 'Mendekati Kedaluwarsa',
            'AKTIF' => 'Aktif',
            default => $age,
        };
        $expiredDate = (string) ($batch['expired_date'] ?? '');
        $expiredLabel = formatDisplayWib($expiredDate !== '' ? $expiredDate : null, 'd/m/Y', '-');
        $qtyFormatted = rtrim(rtrim(number_format((float) ($batch['qty_on_hand'] ?? 0), 4, ',', '.'), '0'), ',');
        ?>
        <tr>
          <td><strong><?= esc($batch['item_code'] ?? '-') ?></strong><br><span class="jfn-caption"><?= esc($batch['item_name'] ?? '-') ?></span></td>
          <td><span class="jfn-doc-pill jfn-doc-batch"><?= esc($batch['batch_number'] ?? '-') ?></span></td>
          <td><?= esc($expiredLabel) ?></td>
          <td><span class="jfn-chip <?= $age === 'EXPIRED' ? 'jfn-chip-red' : 'jfn-chip-amber' ?>"><?= esc($ageLabel) ?></span></td>
          <td class="jfn-num"><?= esc($qtyFormatted) ?> <?= esc($batch['unit_code'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
