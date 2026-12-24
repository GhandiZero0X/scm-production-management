<?php
$activeTab       = $activeTab ?? 'list';
$canManageDo       = (bool) ($canManageDo ?? true);
$canConfirmPayment = (bool) ($canConfirmPayment ?? false);
$kpis              = $kpis ?? [];
$doList            = $doList ?? [];
$openSalesOrders   = $openSalesOrders ?? [];
$approvedReturns   = $approvedReturns ?? [];

$bootData = [
    'activeTab'         => $activeTab,
    'canManageDo'       => $canManageDo,
    'canConfirmPayment' => $canConfirmPayment,
    'kpis'              => $kpis,
    'doList'            => $doList,
    'openSalesOrders'   => $openSalesOrders,
    'approvedReturns'   => $approvedReturns,
    'urls'              => [
        'store'              => site_url('delivery-orders'),
        'cancelBase'         => site_url('delivery-orders/__ID__/cancel'),
        'confirmBase'        => site_url('delivery-orders/__ID__/confirm-received'),
        'confirmPaymentBase' => site_url('delivery-orders/__ID__/confirm-payment'),
        'printBase'          => site_url('delivery-orders/__ID__/print'),
        'exportExcel'        => site_url('delivery-orders/export/xlsx'),
        'exportCsv'          => site_url('delivery-orders/export/xlsx'),
        'exportPdf'          => site_url('delivery-orders/export/pdf'),
    ],
];
?>
<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/warehouse-do-dispatch.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/logistics-delivery-order.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Page Header -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('QualityLogistics.do.index_title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('QualityLogistics.dashboard.log_subtitle')) ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <a id="btnDoExportExcel" href="<?= site_url('delivery-orders/export/xlsx') ?>" class="btn-jfn-secondary">
      <i class="bi bi-file-earmark-excel"></i> <?= esc(lang('Common.actions.export_excel')) ?>
    </a>
    <a id="btnDoExportPdf" href="<?= site_url('delivery-orders/export/pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
      <?= esc(lang('Common.actions.export_pdf')) ?>
    </a>
  </div>
</div>

<!-- 4 KPI Cards (selaras warehouse) -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Total DO Aktif</div>
      <div class="jfn-kpi-value" id="kpiDoTotalAll"><?= number_format((int) ($kpis['total_all'] ?? 0), 0, ',', '.') ?> DO</div>
      <div class="jfn-kpi-caption">Seluruh tipe Surat Jalan</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">Siap Kirim</div>
      <div class="jfn-kpi-value" id="kpiDoReadyCount"><?= number_format((int) ($kpis['ready_count'] ?? 0), 0, ',', '.') ?> DO</div>
      <div class="jfn-kpi-caption">Menunggu pengambilan / keluar gudang</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Dalam Pengiriman</div>
      <div class="jfn-kpi-value" id="kpiDoTransitCount"><?= number_format((int) ($kpis['transit_count'] ?? 0), 0, ',', '.') ?> DO</div>
      <div class="jfn-kpi-caption">Menunggu konfirmasi diterima</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Diterima</div>
      <div class="jfn-kpi-value" id="kpiDoReceivedCount"><?= number_format((int) ($kpis['received_count'] ?? 0), 0, ',', '.') ?> DO</div>
      <div class="jfn-kpi-caption">Terkonfirmasi diterima pelanggan</div>
    </div>
  </div>
</div>

<!-- Workspace Card (2 Tab: Antrean & Riwayat, selaras warehouse/do_dispatch/index.php) -->
<div class="jfn-card">
  <div class="jfn-do-tabs" role="tablist" aria-label="Alur Surat Jalan">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <button type="button"
              class="jfn-do-tab <?= in_array($activeTab, ['list', 'create', 'confirm'], true) ? 'is-active' : '' ?>"
              data-do-tab="list"
              role="tab"
              aria-selected="<?= in_array($activeTab, ['list', 'create', 'confirm'], true) ? 'true' : 'false' ?>">
        <span>Antrean DO</span>
        <span id="tabOpenSoBadge" class="jfn-do-tab-count" <?= empty($openSalesOrders) ? 'hidden' : '' ?>><?= count($openSalesOrders) ?></span>
      </button>
      <button type="button"
              class="jfn-do-tab <?= $activeTab === 'history' ? 'is-active' : '' ?>"
              data-do-tab="history"
              role="tab"
              aria-selected="<?= $activeTab === 'history' ? 'true' : 'false' ?>">
        <span>Riwayat DO</span>
        <span id="tabHistoryDoBadge" class="jfn-do-tab-count" <?= empty($doList) ? 'hidden' : '' ?>><?= count($doList) ?></span>
      </button>
    </div>
  </div>

  <!-- TAB 1: ANTREAN DO -->
  <section data-do-panel="list" <?= $activeTab === 'list' ? '' : 'hidden class="d-none"' ?>>
    <!-- Antrean Sales Order Siap Dibuatkan DO -->
    <div class="mb-4" id="doOpenSoSection">
      <div class="d-flex flex-column gap-2 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-tag-gold">Siap Kirim SO</span>
            <h2 class="jfn-h3 mb-0">Antrean Sales Order (SO) Siap Dibuatkan Surat Jalan</h2>
          </div>
          <div class="text-muted small" id="soTableCount">Menampilkan <?= count($openSalesOrders) ?> Sales Order</div>
        </div>

        <div class="do-filter-bar">
          <div class="do-filter-item--search">
            <input id="soFilterSearch" type="search" class="form-control form-control-sm" placeholder="Cari Nomor SO / Pelanggan / Produk..." aria-label="Cari Sales Order">
          </div>
          <div class="do-filter-item--select">
            <select id="soFilterType" class="form-select form-select-sm" aria-label="Filter Tipe SO">
              <option value="ALL">Semua Tipe</option>
              <option value="REGULER">REGULER</option>
              <option value="REJECT">REJECT</option>
              <option value="PENGGANTI">PENGGANTI</option>
            </select>
          </div>
          <div class="do-filter-item--select">
            <select id="soFilterStock" class="form-select form-select-sm" aria-label="Filter Ketersediaan Stok">
              <option value="ALL">Semua Stok</option>
              <option value="AVAILABLE">Stok Tersedia</option>
              <option value="EMPTY">Stok Kosong</option>
            </select>
          </div>
          <div>
            <button type="button" id="btnResetSoFilter" class="btn-jfn-secondary btn-sm">Reset</button>
          </div>
        </div>
      </div>

      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Nomor SO</th>
              <th>Tipe</th>
              <th>Pelanggan</th>
              <th>Produk</th>
              <th class="text-end">Kuantitas SO</th>
              <th class="text-end">Stok Tersedia</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody id="doOpenSoTableBody"></tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- TAB 2: RIWAYAT SURAT JALAN (Daftar & Status DO) -->
  <section data-do-panel="history" <?= $activeTab === 'history' ? '' : 'hidden class="d-none"' ?>>
    <div class="d-flex flex-column gap-2 mb-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h6 fw-bold mb-0">Riwayat Surat Jalan (DO)</h2>
        <div class="text-muted small" id="doTableCount">Menampilkan <?= count($doList) ?> Surat Jalan</div>
      </div>

      <div class="do-filter-bar">
        <div class="do-filter-item--search">
          <input id="doFilterSearch" type="search" class="form-control form-control-sm" placeholder="Cari Nomor DO / SO / Pelanggan..." aria-label="Cari DO">
        </div>
        <div class="do-filter-item--select">
          <select id="doFilterType" class="form-select form-select-sm" aria-label="Filter Tipe DO">
            <option value="ALL">Semua Tipe</option>
            <option value="REGULER">REGULER</option>
            <option value="REJECT">REJECT</option>
            <option value="PENGGANTI">PENGGANTI</option>
          </select>
        </div>
        <div class="do-filter-item--select">
          <select id="doFilterStatus" class="form-select form-select-sm" aria-label="Filter Status DO">
            <option value="ALL">Semua Status</option>
            <option value="Siap Kirim">Siap Kirim</option>
            <option value="Kirim">Kirim</option>
            <option value="Diterima">Diterima</option>
          </select>
        </div>
        <div class="do-filter-item--select">
          <select id="doFilterBillable" class="form-select form-select-sm" aria-label="Filter Penagihan DO">
            <option value="ALL">Semua Tagihan</option>
            <option value="TRUE">Ditagihkan</option>
            <option value="FALSE">Tidak Ditagihkan</option>
          </select>
        </div>
      </div>
    </div>

    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Nomor DO</th>
            <th>Tipe</th>
            <th>Ref SO / Retur</th>
            <th>Pelanggan</th>
            <th>Penagihan</th>
            <th>Dikirim</th>
            <th>Diterima</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody id="doTableBody"></tbody>
      </table>
    </div>
    <div id="doTablePagination" class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"></div>
  </section>

  <!-- PANEL 2: BUAT DO BARU (selaras pola warehouse form bernomor) -->
  <section data-do-panel="create" <?= $activeTab === 'create' ? '' : 'hidden class="d-none"' ?>>
    <div class="jfn-card-header mb-3 pb-2 border-bottom">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">1</span>
        <span>Data Surat Jalan (DO) Baru</span>
      </h2>
      <button type="button" id="btnBackToDoList" class="btn-jfn-secondary btn-sm">&larr; Kembali ke Daftar</button>
    </div>

    <div id="doSelectedSoCard" class="row g-3 pb-3 mb-3 border-bottom" hidden>
      <div class="col-12 col-md-4">
        <div class="jfn-kv-label">Pesanan Penjualan (SO)</div>
        <div class="jfn-kv-value jfn-mono fw-semibold" id="doSelectedSoNumber">-</div>
      </div>
      <div class="col-12 col-md-5">
        <div class="jfn-kv-label">Pelanggan</div>
        <div class="jfn-kv-value fw-semibold" id="doSelectedSoCustomer">-</div>
      </div>
      <div class="col-12 col-md-3">
        <div class="jfn-kv-label">Tipe SO</div>
        <div class="jfn-kv-value"><span id="doSelectedSoTypeChip" class="jfn-chip jfn-chip-blue">-</span></div>
      </div>
    </div>

    <div class="row g-3 mb-3">
      <div class="col-12 col-md-6">
        <label for="doInputTypeDisplay" class="form-label jfn-label">Tipe DO</label>
        <input type="hidden" id="doInputType" value="REGULER">
        <input type="text" id="doInputTypeDisplay" class="form-control bg-light fw-medium" readonly value="REGULER (Gudang Barang Jadi)">
      </div>
      <div class="col-12 col-md-6">
        <label for="doInputCustomerContact" class="form-label jfn-label">PIC / Kontak Pelanggan</label>
        <input type="text" id="doInputCustomerContact" class="form-control bg-light fw-medium" readonly value="-">
      </div>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-12 col-md-7">
        <label for="doInputAddress" class="form-label jfn-label">Alamat Pengiriman</label>
        <input id="doInputAddress" type="text" class="form-control bg-light" readonly placeholder="Otomatis dari alamat Sales Order...">
      </div>
      <div class="col-12 col-md-5">
        <label for="doInputNotes" class="form-label jfn-label">Catatan Pengiriman</label>
        <input id="doInputNotes" type="text" class="form-control" placeholder="Armada / instruksi pengiriman (opsional)...">
      </div>
    </div>

    <div class="jfn-card-header mb-2">
      <h2 class="jfn-section-title">
        <span class="jfn-step-num" aria-hidden="true">2</span>
        <span>Detail Item Pengiriman</span>
      </h2>
    </div>

      <div class="jfn-table-wrap mb-3">
        <table class="jfn-table">
          <thead>
            <tr>
              <th class="text-center">Pilih</th>
              <th>Kode &amp; Nama Barang</th>
              <th class="text-end">Jml Order SO</th>
              <th class="text-end">Sisa Jml SO</th>
              <th class="text-end">Stok Tersedia</th>
              <th class="text-end">Jml Kirim <span class="text-danger">*</span></th>
              <th>Satuan</th>
              <th>Validasi</th>
            </tr>
          </thead>
          <tbody id="doCreateItemsBody"></tbody>
        </table>
      </div>

    <div class="jfn-card-footer">
      <button type="button" id="btnResetDoCreate" class="btn-jfn-secondary">Reset</button>
      <button type="button" id="btnSubmitDoCreate" class="btn-jfn-primary" disabled>Simpan Surat Jalan (Siap Kirim)</button>
    </div>
  </section>

  <!-- TAB 3: KONFIRMASI DITERIMA (Antrean Status Kirim -> Detail Konfirmasi) -->
  <section data-do-panel="confirm" <?= $activeTab === 'confirm' ? '' : 'hidden class="d-none"' ?>>
    <!-- List Antrean Konfirmasi Diterima -->
    <div id="doConfirmListSection">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h2 class="jfn-h3 mb-1">Antrean Konfirmasi Diterima (Status: Kirim)</h2>
        </div>
      </div>

      <div id="doConfirmEmptyState" class="text-center py-5" hidden>
        <div class="fw-bold text-dark mb-1">Tidak Ada DO Dalam Pengiriman (Kirim)</div>
        <div class="text-muted small">Seluruh Surat Jalan yang telah keluar gudang sudah dikonfirmasi Diterima.</div>
      </div>

      <div id="doConfirmTableWrap" class="jfn-table-wrap">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Nomor DO</th>
              <th>Tipe</th>
              <th>Ref SO</th>
              <th>Pelanggan &amp; Alamat</th>
              <th>Waktu Kirim</th>
              <th>Status</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody id="doConfirmTableBody"></tbody>
        </table>
      </div>
    </div>

    <!-- Detail Konfirmasi Diterima (muncul saat klik antrean) -->
    <div id="doConfirmDetailSection" hidden>
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
        <div class="d-flex align-items-center gap-2">
          <span class="jfn-tag-gold">Detail Konfirmasi</span>
          <h2 class="h6 fw-bold mb-0">Detail Konfirmasi Diterima: <span id="doConfirmTargetBadge" class="font-monospace">DO-</span></h2>
        </div>
        <div class="d-flex align-items-center gap-2">
          <a id="btnPrintDoConfirm" href="#" target="_blank" rel="noopener" class="btn-jfn-secondary btn-sm">Cetak Surat Jalan</a>
          <button type="button" id="btnBackToConfirmList" class="btn-jfn-ghost btn-sm">&larr; Kembali ke Daftar</button>
        </div>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-md-8">
          <div class="p-3 rounded border bg-light h-100">
            <div class="text-muted small fw-bold text-uppercase mb-2">Data Utama Surat Jalan (DO)</div>
            <div class="fw-bold text-dark" id="doConfirmTargetCustomer">-</div>
            <div class="small text-muted" id="doConfirmTargetAddress">-</div>
          </div>
        </div>
      </div>

      <div class="mb-4">
        <div class="d-flex align-items-center gap-2 mb-2">
          <span class="jfn-tag-neutral">Rincian</span>
          <h3 class="h6 fw-bold mb-0">Item yang Diterima</h3>
        </div>
        <div class="jfn-table-wrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th class="text-center">No</th>
                <th>Kode &amp; Nama Barang</th>
                <th class="text-end">Kuantitas Kirim</th>
                <th>Satuan</th>
              </tr>
            </thead>
            <tbody id="doConfirmItemsBody"></tbody>
          </table>
        </div>
      </div>

      <div class="mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-tag-gold">Serah Terima</span>
            <h3 class="h6 fw-bold mb-0">Data Serah Terima</h3>
          </div>
          <span class="text-muted small">Wajib mengisi nama penerima dan waktu penerimaan barang</span>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-3">
            <label for="doConfirmDispatcher" class="form-label fw-semibold small">Staf Gudang / Pengirim</label>
            <input id="doConfirmDispatcher" type="text" class="form-control" readonly>
          </div>
          <div class="col-md-3">
            <label for="doConfirmDispatchedAt" class="form-label fw-semibold small">Waktu Kirim</label>
            <input id="doConfirmDispatchedAt" type="text" class="form-control font-monospace" readonly>
          </div>
          <div class="col-md-3">
            <label for="doConfirmReceiverName" class="form-label fw-semibold small">Nama Penerima <span class="text-danger">*</span></label>
            <input id="doConfirmReceiverName" type="text" class="form-control" placeholder="Nama penerima di lokasi...">
          </div>
          <div class="col-md-3">
            <label for="doConfirmReceivedAt" class="form-label fw-semibold small">Waktu Diterima <span class="text-danger">*</span></label>
            <input id="doConfirmReceivedAt" type="datetime-local" class="form-control font-monospace">
          </div>
        </div>

        <div class="mb-3">
          <label for="doConfirmNotes" class="form-label fw-semibold small">Catatan Penerima (Opsional)</label>
          <input id="doConfirmNotes" type="text" class="form-control" placeholder="Kondisi segel &amp; barang saat diterima...">
        </div>
      </div>

      <div class="d-flex justify-content-end gap-2 pt-3 border-top">
        <button type="button" id="btnSubmitDoConfirm" class="btn-jfn-primary">Konfirmasi Diterima</button>
      </div>
    </div>
  </section>
</div>

<!-- Modal Konfirmasi Pembayaran DO (Sales - d1.payment.confirm) -->
<div class="modal fade jfn-modal" id="doPaymentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="doPaymentModalTitle">Konfirmasi Pembayaran DO</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <form id="doPaymentForm">
        <div class="modal-body d-flex flex-column gap-3">
          <div class="jfn-alert-info py-2 mb-0 small">
            Pembayaran yang dikonfirmasi akan menandai DO sebagai <strong>LUNAS</strong> dan mencatat <code>paid_at</code> serta <code>paid_confirmed_by</code>.
          </div>
          <input type="hidden" id="doPaymentTargetId" value="">
          <div>
            <div class="text-muted small">Nomor DO &amp; Pelanggan</div>
            <div class="fw-bold" id="doPaymentTargetLabel">-</div>
          </div>
          <div>
            <label for="doPaymentReference" class="form-label fw-semibold small">Referensi Bukti Bayar <span class="text-danger">*</span></label>
            <input type="text" id="doPaymentReference" class="form-control font-monospace" maxlength="50" required placeholder="Contoh: TRF-BCA-20261221-001">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Batal</button>
          <button type="submit" id="btnSubmitDoPayment" class="btn-jfn-primary">Tandai Lunas</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Detail DO -->
<div class="modal fade jfn-modal" id="doDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="doDetailModalTitle">Detail Surat Jalan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body" id="doDetailModalBody"></div>
      <div class="modal-footer">
        <button type="button" id="doDetailCancelBtn" class="btn-jfn-danger-outline me-auto" hidden>Batalkan DO</button>
        <a id="doDetailPrintBtn" href="#" target="_blank" rel="noopener" class="btn-jfn-secondary">Cetak Surat Jalan</a>
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<script type="application/json" id="doBootData"><?= json_encode($bootData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/logistics-delivery-order.js') ?>"></script>
<?= $this->endSection() ?>
