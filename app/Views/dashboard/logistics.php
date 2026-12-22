<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var array<string, int> $kpis
 * @var list<array<string, mixed>> $openSalesOrders
 * @var list<array<string, mixed>> $inTransitDos
 * @var list<array<string, mixed>> $recentDos
 */
$kpis            = $kpis ?? [];
$openSalesOrders = $openSalesOrders ?? [];
$inTransitDos    = $inTransitDos ?? [];
$recentDos       = $recentDos ?? [];
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<!-- Page Header -->
<div class="jfn-page-header mb-4">
  <div>
    <h1 class="jfn-h1 mb-1">Dashboard Logistik &amp; Pengiriman</h1>
    <p class="jfn-caption mb-0">
      Ringkasan antrean Sales Order siap dibuatkan Surat Jalan (DO), pengiriman aktif, dan konfirmasi penerimaan pelanggan.
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('logistics/delivery-orders?tab=list') ?>" class="btn-jfn-primary">
      + Buat Surat Jalan (DO)
    </a>
    <a href="<?= site_url('logistics/delivery-orders?tab=confirm') ?>" class="btn-jfn-secondary">
      Konfirmasi Diterima
    </a>
  </div>
</div>

<!-- 4 KPI Cards -->
<div class="row g-3 mb-4" data-live-refresh-zone="d4-log-dash-kpi" data-live-domain="D4">
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-label">Total Surat Jalan (DO)</div>
      <div class="jfn-kpi-value"><?= number_format((int) ($kpis['total_all'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Seluruh DO Reguler &amp; Reject</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-label">Siap Kirim</div>
      <div class="jfn-kpi-value"><?= number_format((int) ($kpis['ready_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Menunggu pengeluaran gudang (D2)</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-label">Dalam Pengiriman</div>
      <div class="jfn-kpi-value"><?= number_format((int) ($kpis['transit_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Menunggu konfirmasi diterima</div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-label">Diterima Pelanggan</div>
      <div class="jfn-kpi-value"><?= number_format((int) ($kpis['received_count'] ?? 0), 0, ',', '.') ?></div>
      <div class="jfn-kpi-sub">Selesai dikonfirmasi</div>
    </div>
  </div>
</div>

<div class="row g-4">
  <!-- Left: Antrean SO Siap DO -->
  <div class="col-lg-6">
    <div class="jfn-card h-100" data-live-refresh-zone="d4-log-dash-so-queue" data-live-domain="D4">
      <div class="jfn-card-header">
        <div>
          <h2 class="jfn-h3 mb-0">Antrean Sales Order Siap DO</h2>
          <div class="jfn-caption">SO Approved / Partially Delivered dari D1</div>
        </div>
        <span class="jfn-chip jfn-chip-amber"><?= count($openSalesOrders) ?> SO</span>
      </div>

      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Nomor SO</th>
              <th>Pelanggan</th>
              <th>Status</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($openSalesOrders === []): ?>
              <tr><td colspan="4" class="text-center text-muted py-4">Tidak ada Sales Order yang menunggu dibuatkan DO.</td></tr>
            <?php else: ?>
              <?php foreach (array_slice($openSalesOrders, 0, 6) as $so): ?>
                <tr>
                  <td><span class="jfn-doc-pill"><?= esc((string) ($so['so_number'] ?? '-')) ?></span></td>
                  <td>
                    <div class="fw-semibold text-dark"><?= esc((string) ($so['customer_name'] ?? '-')) ?></div>
                    <div class="small text-muted"><?= esc((string) ($so['so_type'] ?? 'REGULER')) ?></div>
                  </td>
                  <td><span class="jfn-chip jfn-chip-blue"><?= esc((string) ($so['status'] ?? '-')) ?></span></td>
                  <td class="text-end">
                    <a href="<?= site_url('logistics/delivery-orders?tab=list') ?>" class="btn-jfn-primary btn-sm">Buat DO</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Right: Antrean Konfirmasi Diterima -->
  <div class="col-lg-6">
    <div class="jfn-card h-100">
      <div class="jfn-card-header">
        <div>
          <h2 class="jfn-h3 mb-0">Menunggu Konfirmasi Diterima</h2>
          <div class="jfn-caption">Surat Jalan berstatus Kirim (batas retur 24 jam)</div>
        </div>
        <span class="jfn-chip jfn-chip-blue"><?= count($inTransitDos) ?> DO</span>
      </div>

      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Nomor DO</th>
              <th>Pelanggan &amp; Ref SO</th>
              <th>Waktu Kirim</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($inTransitDos === []): ?>
              <tr><td colspan="4" class="text-center text-muted py-4">Tidak ada Surat Jalan dalam pengiriman saat ini.</td></tr>
            <?php else: ?>
              <?php foreach (array_slice($inTransitDos, 0, 6) as $do): ?>
                <tr>
                  <td><span class="jfn-doc-pill"><?= esc((string) ($do['do_number'] ?? '-')) ?></span></td>
                  <td>
                    <div class="fw-semibold text-dark"><?= esc((string) ($do['customer_name'] ?? '-')) ?></div>
                    <div class="small text-muted"><?= esc((string) ($do['so_number'] ?? '-')) ?></div>
                  </td>
                  <td class="small text-muted"><?= esc(! empty($do['dispatched_at']) ? substr((string) $do['dispatched_at'], 0, 16) : '-') ?></td>
                  <td class="text-end">
                    <a href="<?= site_url('logistics/delivery-orders?tab=confirm') ?>" class="btn-jfn-secondary btn-sm">Konfirmasi</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
