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
    <span class="jfn-caption"><?= esc(lang('Production.notifications.pending_count', ['count' => $isPpic ? $totalNotif : (int) ($pendingCount ?? 0)])) ?></span>
  </div>
</div>

<?php if (! $isPpic): ?>
<section class="jfn-card mb-3" data-live-refresh-zone="d3-notifications-events" data-live-domain="D3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Production.notifications.section_events')) ?></h2>
  </div>
  <?php if ($events === []): ?>
    <p class="jfn-caption mb-0"><?= esc(lang('Production.notifications.empty')) ?></p>
  <?php else: ?>
    <div class="d3-notification-list">
      <?php foreach ($events as $event): ?>
        <article class="d3-notification-row<?= empty($event['is_resolved']) ? ' is-unread' : '' ?>">
          <div>
            <strong><?= esc($event['title']) ?></strong>
            <div><?= esc($event['message']) ?></div>
            <div class="jfn-caption"><?= esc($event['time_label']) ?>, <?= esc($event['status_label'] ?? (empty($event['is_resolved']) ? lang('Production.notifications.status_pending') : lang('Production.notifications.status_done'))) ?><?php if (! empty($event['is_resolved']) && ! empty($event['resolved_label'])): ?> - <?= esc($event['resolved_label']) ?><?php endif; ?></div>
          </div>
          <div class="d3-notification-actions">
            <a class="btn-jfn-primary btn-jfn-sm" href="<?= esc($event['url'], 'attr') ?>"><?= esc(lang('Production.notifications.view_btn')) ?></a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($isPpic): ?>
<section class="jfn-card mb-3" data-live-refresh-zone="d3-notifications-pending-wo" data-live-domain="D3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Production.notifications.pending_wo_title')) ?></h2>
    <span class="jfn-caption"><?= esc(lang('Production.notifications.pending_wo_count', ['count' => count($pendingWos)])) ?></span>
  </div>
  <?php if ($pendingWos === []): ?>
    <p class="jfn-caption mb-0"><?= esc(lang('Production.notifications.pending_wo_empty')) ?></p>
  <?php else: ?>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col"><?= esc(lang('Production.notifications.col_wo_no')) ?></th><th scope="col"><?= esc(lang('Production.notifications.col_updated')) ?></th><th scope="col"><?= esc(lang('Production.notifications.col_pro_no')) ?></th><th scope="col"><?= esc(lang('Production.notifications.col_stage')) ?></th><th scope="col"><?= esc(lang('Production.notifications.col_product')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.notifications.col_target')) ?></th><th scope="col" class="no-sort"><?= esc(lang('Production.notifications.col_action')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($pendingWos as $wo): ?>
        <tr>
          <td><?php if ($canViewWo): ?><a class="jfn-doc-pill jfn-doc-wo" href="<?= site_url('production/work-orders/' . (int) $wo['id']) ?>"><?= esc($wo['wo_number']) ?></a><?php else: ?><span class="jfn-doc-pill jfn-doc-wo"><?= esc($wo['wo_number']) ?></span><?php endif; ?></td>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['updated_at'] ?? null)) ?></td>
          <td><a href="<?= site_url('production/orders/' . $wo['pro_id']) ?>"><?= esc($wo['pro_number']) ?></a></td>
          <td><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></td>
          <td><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></td>
          <td class="jfn-num"><?= esc(number_format((float) $wo['qty_target'], 0, ',', '.')) ?> <?= in_array($wo['wo_type'] ?? '', ['L1', 'L2'], true) ? 'kg' : 'pcs' ?></td>
          <td><?php if ($canViewWo): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/work-orders/' . $wo['id']) ?>"><?= esc(lang('Production.notifications.view_wo_btn')) ?></a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<section class="jfn-card mb-3" data-live-refresh-zone="d3-notifications-spbb-lanjutan" data-live-domain="D3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Production.notifications.spbb_title')) ?></h2>
    <span class="jfn-caption"><?= esc(lang('Production.notifications.spbb_count', ['count' => count($spbbLanjutan)])) ?></span>
  </div>
  <?php if ($spbbLanjutan === []): ?>
    <p class="jfn-caption mb-0"><?= esc(lang('Production.notifications.spbb_empty')) ?></p>
  <?php else: ?>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col"><?= esc(lang('Production.notifications.spbb_col_no')) ?></th><th scope="col"><?= esc(lang('Production.notifications.spbb_col_created')) ?></th><th scope="col"><?= esc(lang('Production.notifications.col_wo_no')) ?></th><th scope="col"><?= esc(lang('Production.notifications.col_pro_no')) ?></th><th scope="col"><?= esc(lang('Production.notifications.spbb_col_parent')) ?></th><th scope="col"><?= esc(lang('Production.notifications.spbb_col_reason')) ?></th><th scope="col"><?= esc(lang('Production.notifications.spbb_col_status')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($spbbLanjutan as $spbb): ?>
        <?php $st = (string) ($spbb['status'] ?? 'Requested'); ?>
        <tr>
          <td><span class="jfn-doc-pill jfn-doc-code"><?= esc($spbb['spbb_number'] ?? $spbb['doc_number'] ?? '-') ?></span></td>
          <td class="jfn-nowrap"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['created_at'] ?? null)) ?><?php if (! empty($spbb['posted_at'])): ?><div class="jfn-caption"><?= esc(lang('Production.notifications.spbb_posted_at', ['time' => \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['posted_at'])])) ?></div><?php endif; ?></td>
          <td><?php if (! empty($spbb['work_order_id'] ?? $spbb['wo_id'] ?? null)): ?><a href="<?= site_url('production/work-orders/' . (int) ($spbb['work_order_id'] ?? $spbb['wo_id'])) ?>"><?= esc($spbb['wo_number'] ?? ('WO #' . ($spbb['work_order_id'] ?? $spbb['wo_id']))) ?></a><?php else: ?>-<?php endif; ?></td>
          <td><?php if (! empty($spbb['pro_id'])): ?><a href="<?= site_url('production/orders/' . (int) $spbb['pro_id']) ?>"><?= esc($spbb['pro_number'] ?? ('PRO #' . $spbb['pro_id'])) ?></a><?php else: ?>-<?php endif; ?></td>
          <td><?= esc($spbb['parent_spbb_number'] ?? ($spbb['parent_spbb_id'] ? 'SPBB #' . $spbb['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($spbb['request_notes'] ?? $spbb['notes'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $st === 'Posted' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($st === 'Posted' ? lang('Production.notifications.spbb_status_posted') : lang('Production.notifications.spbb_status_waiting')) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<section class="jfn-card mb-3" data-live-refresh-zone="d3-notifications-near-expiry" data-live-domain="D3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Production.notifications.near_expiry_hdr')) ?></h2>
    <span class="jfn-caption"><?= esc(lang('Production.notifications.near_expiry_count', ['count' => count($nearExpiry)])) ?></span>
  </div>
  <?php if ($nearExpiry === []): ?>
    <p class="jfn-caption mb-0"><?= esc(lang('Production.notifications.near_expiry_empty')) ?></p>
  <?php else: ?>
  <?php if (count($nearExpiry) >= 25): ?><p class="jfn-caption"><?= esc(lang('Production.notifications.near_expiry_limit')) ?></p><?php endif; ?>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col"><?= esc(lang('Production.notifications.batch_col_item')) ?></th><th scope="col"><?= esc(lang('Production.notifications.batch_col_batch')) ?></th><th scope="col"><?= esc(lang('Production.notifications.batch_col_expired')) ?></th><th scope="col"><?= esc(lang('Production.notifications.batch_col_status')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.notifications.batch_col_balance')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($nearExpiry as $batch): ?>
        <?php
        $age = (string) ($batch['age_status'] ?? 'NEAR_EXPIRY');
        $ageLabel = match ($age) {
            'EXPIRED' => lang('Production.notifications.age_expired'),
            'NEAR_EXPIRY' => lang('Production.notifications.age_near'),
            'AKTIF' => lang('Production.notifications.age_active'),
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
