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
    <h1 class="jfn-h1">Notifikasi</h1>
  </div>
  <div class="jfn-page-actions">
    <span class="jfn-caption"><?= (int) ($unreadCount ?? 0) ?> belum dibaca</span>
    <?php if (($unreadCount ?? 0) > 0 && ! empty($storageAvailable)): ?>
      <button type="button" class="btn-jfn-secondary" data-d3-mark-all-read>Tandai Semua Dibaca</button>
    <?php endif; ?>
  </div>
</div>

<?php if (empty($storageAvailable)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">Notifikasi tetap tampil, tetapi tanda dibaca belum bisa disimpan. Jalankan migration terbaru.</div>
<?php endif; ?>

<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Terbaru</h2>
  </div>
  <?php if ($events === []): ?>
    <p class="jfn-caption mb-0">Belum ada notifikasi.</p>
  <?php else: ?>
    <div class="d3-notification-list">
      <?php foreach ($events as $event): ?>
        <article class="d3-notification-row<?= empty($event['is_read']) ? ' is-unread' : '' ?>">
          <div>
            <strong><?= esc($event['title']) ?></strong>
            <div><?= esc($event['message']) ?></div>
            <div class="jfn-caption"><?= esc($event['time_label']) ?>, <?= esc($event['status_label'] ?? (empty($event['is_read']) ? 'Belum dibaca' : 'Sudah dibaca')) ?><?php if (! empty($event['is_resolved']) && ! empty($event['resolved_label'])): ?> - <?= esc($event['resolved_label']) ?><?php endif; ?></div>
          </div>
          <div class="d3-notification-actions">
            <a class="btn-jfn-primary btn-jfn-sm" href="<?= esc($event['url'], 'attr') ?>" data-d3-read-event="<?= esc($event['key'], 'attr') ?>">Lihat</a>
            <?php if (empty($event['is_read']) && ! empty($storageAvailable)): ?>
              <button type="button" class="btn-jfn-secondary btn-jfn-sm" data-d3-mark-read="<?= esc($event['key'], 'attr') ?>">Tandai Dibaca</button>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($isPpic): ?>
<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">WO Menunggu Bahan</h2>
    <span class="jfn-caption"><?= count($pendingWos) ?> WO</span>
  </div>
  <?php if ($pendingWos === []): ?>
    <p class="jfn-caption mb-0">Tidak ada WO menunggu bahan.</p>
  <?php else: ?>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col">No. WO</th><th scope="col">No. PRO</th><th scope="col">Tahap</th><th scope="col">Produk</th><th scope="col" class="jfn-num">Target</th><th scope="col" class="no-sort">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($pendingWos as $wo): ?>
        <tr>
          <td><?php if ($canViewWo): ?><a class="jfn-doc-pill jfn-doc-pro" href="<?= site_url('production/work-orders/' . (int) $wo['id']) ?>"><?= esc($wo['wo_number']) ?></a><?php else: ?><span class="jfn-doc-pill jfn-doc-pro"><?= esc($wo['wo_number']) ?></span><?php endif; ?><?php if (! empty($wo['updated_at'])): ?><div class="jfn-caption">Diperbarui <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['updated_at'])) ?></div><?php endif; ?></td>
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

<section class="jfn-card mb-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">SPBB Lanjutan</h2>
    <span class="jfn-caption"><?= count($spbbLanjutan) ?> pengajuan</span>
  </div>
  <?php if ($spbbLanjutan === []): ?>
    <p class="jfn-caption mb-0">Tidak ada pengajuan SPBB Lanjutan.</p>
  <?php else: ?>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th scope="col">No. SPBB Lanjutan</th><th scope="col">No. WO</th><th scope="col">No. PRO</th><th scope="col">SPBB Awal</th><th scope="col">Alasan</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php foreach ($spbbLanjutan as $spbb): ?>
        <?php $st = (string) ($spbb['status'] ?? 'Requested'); ?>
        <tr>
          <td><span class="jfn-doc-pill jfn-doc-code"><?= esc($spbb['spbb_number'] ?? $spbb['doc_number'] ?? '-') ?></span><?php if (! empty($spbb['created_at'])): ?><div class="jfn-caption">Dibuat <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['created_at'])) ?></div><?php endif; ?><?php if (! empty($spbb['posted_at'])): ?><div class="jfn-caption">Diserahkan <?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($spbb['posted_at'])) ?></div><?php endif; ?></td>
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

<section class="jfn-card mb-3">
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
          <td><span class="jfn-doc-pill jfn-doc-code"><?= esc($batch['batch_number'] ?? '-') ?></span></td>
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
<script>
(function () {
  function csrf() {
    var meta = document.querySelector('meta[name="csrf-hash"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }
  function post(url, key) {
    var body = new FormData();
    if (key) body.append('event_key', key);
    return fetch(url, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      body: body,
      credentials: 'same-origin'
    }).then(function (r) { return r.json().catch(function () { return {}; }); })
      .then(function (data) {
        var meta = document.querySelector('meta[name="csrf-hash"]');
        if (meta && data.csrf_hash) meta.setAttribute('content', data.csrf_hash);
        return data;
      });
  }
  document.querySelectorAll('[data-d3-mark-read]').forEach(function (button) {
    button.addEventListener('click', function () {
      post('<?= site_url('production/notifications/read') ?>', button.dataset.d3MarkRead).then(function () { window.location.reload(); });
    });
  });
  document.querySelectorAll('[data-d3-read-event]').forEach(function (link) {
    link.addEventListener('click', function () {
      post('<?= site_url('production/notifications/read') ?>', link.dataset.d3ReadEvent);
    });
  });
  var all = document.querySelector('[data-d3-mark-all-read]');
  if (all) {
    all.addEventListener('click', function () {
      post('<?= site_url('production/notifications/read-all') ?>').then(function () { window.location.reload(); });
    });
  }
})();
</script>
<?= $this->endSection() ?>
