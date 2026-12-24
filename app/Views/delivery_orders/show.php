<?php
/**
 * Detail Surat Jalan / Delivery Order (DO) — selaras pola warehouse/do_dispatch/show.php
 * Lokasi: app/Views/delivery_orders/show.php
 */

$do                = $do ?? [];
$items             = is_array($do['items'] ?? null) ? $do['items'] : [];
$canManageDo       = ! empty($canManageDo);
$canConfirmPayment = ! empty($canConfirmPayment);
$doId              = (int) ($do['id'] ?? $do['delivery_order_id'] ?? 0);
$doType            = strtoupper((string) ($do['do_type'] ?? 'REGULER'));
$doStatus          = (string) ($do['status'] ?? 'Siap Kirim');
$isBillable        = in_array($do['is_billable'] ?? false, [true, 't', 1, '1'], true);
$payStatus         = strtoupper((string) ($do['payment_status'] ?? ''));
$sourceWh          = $doType === 'REJECT' ? 'WH-DEFECT' : 'WH-FG';

$fmtDateTime = static function (?string $ts): string {
    if ($ts === null || trim($ts) === '') {
        return '-';
    }
    try {
        return (new DateTimeImmutable($ts))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB';
    } catch (Throwable) {
        return $ts;
    }
};

$fmtQty = static function (mixed $raw): string {
    $val = bcadd((string) ($raw ?? '0'), '0', 4);
    if (str_contains($val, '.')) {
        $val = rtrim(rtrim($val, '0'), '.');
    }
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return isset($parts[1]) ? ($int . ',' . $parts[1]) : $int;
};

$typeBadge = match ($doType) {
    'REJECT'    => '<span class="jfn-chip jfn-chip-red">REJECT</span>',
    'PENGGANTI' => '<span class="jfn-chip jfn-chip-amber">PENGGANTI</span>',
    default     => '<span class="jfn-chip jfn-chip-blue">REGULER</span>',
};

$statusBadge = match ($doStatus) {
    'Diterima' => '<span class="jfn-chip jfn-chip-green">Diterima</span>',
    'Kirim'    => '<span class="jfn-chip jfn-chip-amber">Kirim</span>',
    default    => '<span class="jfn-chip jfn-chip-blue">' . esc($doStatus) . '</span>',
};

$billBadge = ! $isBillable
    ? '<span class="jfn-chip jfn-chip-gray">Tidak Ditagihkan</span>'
    : match ($payStatus) {
        'LUNAS' => '<span class="jfn-chip jfn-chip-green">LUNAS</span>',
        'BELUM' => '<span class="jfn-chip jfn-chip-amber">BELUM LUNAS</span>',
        default => '<span class="jfn-chip jfn-chip-blue">Ditagihkan</span>',
    };
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Page Header -->
<div class="jfn-page-header">
  <div class="d-flex flex-wrap align-items-center gap-2">
    <h1 class="jfn-h1"><?= esc(lang('QualityLogistics.do.show_title', ['do' => (string) ($do['do_number'] ?? '')])) ?></h1>
    <?= $typeBadge ?>
    <?= $statusBadge ?>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('delivery-orders/' . $doId . '/print') ?>" target="_blank" rel="noopener" class="btn-jfn-secondary"><?= esc(lang('Common.actions.print')) ?></a>
    <a href="<?= site_url('delivery-orders?tab=history') ?>" class="btn-jfn-secondary">&larr; <?= esc(lang('Common.actions.back')) ?></a>
  </div>
</div>

<!-- 2. Card 1 — Ringkasan Delivery Order -->
<section class="jfn-info-card mb-3" aria-label="Ringkasan Delivery Order">
  <div class="jfn-card-header">
    <h2 class="jfn-section-title">
      <span class="jfn-step-num" aria-hidden="true">1</span>
      <span>Ringkasan Delivery Order</span>
    </h2>
  </div>

  <div class="row g-3 pb-3 mb-3 border-bottom">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">No. Delivery Order</div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc((string) ($do['do_number'] ?? '-')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Ref Sales Order</div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc((string) ($do['so_number'] ?? '-')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Gudang Asal &amp; Tipe DO</div>
      <div class="jfn-kv-value d-flex flex-wrap align-items-center gap-2">
        <span class="jfn-mono fw-semibold"><?= esc($sourceWh) ?></span>
        <?= $typeBadge ?>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Status Penagihan</div>
      <div class="jfn-kv-value d-flex flex-wrap align-items-center gap-2">
        <?= $billBadge ?>
        <?php if (! empty($do['payment_due_date'])): ?>
          <span class="jfn-caption">JT: <?= esc(substr((string) $do['payment_due_date'], 0, 10)) ?></span>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="row g-3 pb-3 mb-3 border-bottom">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Pelanggan</div>
      <div class="jfn-kv-value fw-semibold"><?= esc((string) ($do['customer_name'] ?? '-')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">PIC / Kontak Pelanggan</div>
      <div class="jfn-kv-value fw-medium"><?= esc((string) ($do['customer_contact'] ?? '-')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Alamat Pengiriman</div>
      <div class="jfn-kv-value fw-medium"><?= esc((string) ($do['shipping_address'] ?? '-')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Catatan Pengiriman</div>
      <div class="jfn-kv-value fw-medium"><?= esc((string) ($do['delivery_notes'] ?? '-')) ?></div>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Dibuat Oleh</div>
      <div class="jfn-kv-value fw-semibold"><?= esc((string) ($do['created_by_name'] ?? '-')) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Waktu Kirim</div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($fmtDateTime((string) ($do['dispatched_at'] ?? ''))) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Waktu Diterima</div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc($fmtDateTime((string) ($do['received_at'] ?? ''))) ?></div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kv-label">Ref Retur (Jika Pengganti)</div>
      <div class="jfn-kv-value jfn-mono fw-semibold"><?= esc((string) ($do['return_number'] ?? '-')) ?></div>
    </div>
  </div>
</section>

<!-- 3. Card 2 — Rincian Item Pengiriman -->
<section class="jfn-card mb-3" aria-label="Rincian Item Pengiriman">
  <div class="jfn-card-header">
    <h2 class="jfn-section-title">
      <span class="jfn-step-num" aria-hidden="true">2</span>
      <span>Rincian Item Pengiriman</span>
    </h2>
    <span class="jfn-caption"><?= count($items) ?> baris item</span>
  </div>

  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th class="text-center">No</th>
          <th>Kode Barang</th>
          <th>Nama Barang</th>
          <th class="jfn-num">Kuantitas Kirim</th>
          <th>Satuan</th>
          <th class="jfn-num">Kuantitas Dasar (PCS)</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($items === []): ?>
          <tr><td colspan="6" class="jfn-empty-state">Tidak ada item pengiriman.</td></tr>
        <?php else: ?>
          <?php foreach ($items as $idx => $it): ?>
            <tr>
              <td class="text-center"><?= $idx + 1 ?></td>
              <td class="jfn-mono fw-semibold"><?= esc((string) ($it['item_code'] ?? '-')) ?></td>
              <td class="fw-medium"><?= esc((string) ($it['item_name'] ?? '-')) ?></td>
              <td class="jfn-num jfn-mono fw-semibold"><?= esc($fmtQty($it['qty_delivered'] ?? 0)) ?></td>
              <td><?= esc((string) ($it['unit_code'] ?? 'PCS')) ?></td>
              <td class="jfn-num jfn-mono text-muted"><?= esc($fmtQty($it['qty_delivered_base'] ?? 0)) ?> <?= esc((string) ($it['base_unit_code'] ?? 'PCS')) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php if ($canManageDo && $doStatus === 'Siap Kirim'): ?>
  <section class="jfn-card" aria-label="Aksi Surat Jalan">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div>
        <div class="fw-semibold">Batalkan Surat Jalan</div>
        <div class="jfn-caption">Surat Jalan berstatus <strong>Siap Kirim</strong> masih dapat dibatalkan sebelum barang keluar gudang.</div>
      </div>
      <button type="button" id="btnCancelDoShow" class="btn-jfn-danger-outline" data-url="<?= site_url('delivery-orders/' . $doId . '/cancel') ?>">Batalkan DO</button>
    </div>
  </section>
<?php endif; ?>

<?= $this->endSection() ?>

<?php if ($canManageDo && $doStatus === 'Siap Kirim'): ?>
<?= $this->section('scripts') ?>
<script>
(function () {
  const btn = document.getElementById('btnCancelDoShow');
  if (!btn) return;
  btn.addEventListener('click', async () => {
    const ok = await JfnERP.confirm({
      title: 'Batalkan Surat Jalan',
      message: 'Yakin ingin membatalkan Surat Jalan <?= esc((string) ($do['do_number'] ?? '')) ?>? Tindakan ini dicatat di Master Log Activity.',
      confirmText: 'Ya, Batalkan DO',
      variant: 'danger',
    });
    if (!ok) return;
    try {
      const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'POST', domain: 'D4', body: {} });
      JfnERP.toast(res.message || 'Surat Jalan berhasil dibatalkan.', 'success');
      setTimeout(() => { window.location.href = '<?= site_url('delivery-orders?tab=history') ?>'; }, 400);
    } catch (_) {}
  });
})();
</script>
<?= $this->endSection() ?>
<?php endif; ?>
