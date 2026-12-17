<?php

/**
 * Master Gudang & Lokasi (CRUD untuk Admin Master Data; Read-Only untuk Warehouse & PPIC Manager)
 * Lokasi: app/Views/d2/warehouses/index.php
 */

$canManage        = ! empty($canManage);
$isReadOnly       = ! $canManage;
$activeWarehouses = is_array($activeWarehouses ?? null) ? $activeWarehouses : [];

$selectedWarehouse = null;
foreach ($warehouses as $wh) {
  if ($wh['code'] === $selectedCode) {
    $selectedWarehouse = $wh;
    break;
  }
}
if ($selectedWarehouse === null && $warehouses !== []) {
  $selectedWarehouse = $warehouses[0];
}
$locations = $selectedWarehouse['locations'] ?? [];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="jfn-page-header">
  <div>
    <a href="<?= esc($dashboardUrl) ?>" class="jfn-back-link">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <line x1="19" y1="12" x2="5" y2="12" />
        <polyline points="12 19 5 12 12 5" />
      </svg>
      <span>Kembali ke Dashboard</span>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1">Master Gudang &amp; Lokasi</h1>
      <?php if ($isReadOnly): ?>
        <span class="jfn-chip jfn-chip-bluegray">Baca Saja</span>
      <?php endif; ?>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      <?= $canManage
        ? 'Kelola daftar zona gudang penyimpanan beserta kode rak lokasi aktif dan pantau status saldo stok.'
        : 'Daftar gudang resmi, lokasi rak penyimpanan, dan status ketersediaan saldo aktif.' ?>
    </p>
  </div>
  <div class="jfn-page-actions">
    <?php if (in_array($roleCode ?? '', ['admin_master', 'warehouse', 'ppic_manager'], true)): ?>
      <?php $whCsvUrl = ($roleCode ?? '') === 'admin_master' ? site_url('admin/export/warehouses') : site_url('master/warehouses/export/csv'); ?>
      <a href="<?= $whCsvUrl ?>" class="btn-jfn-secondary">
        <i class="bi bi-download"></i> Export CSV
      </a>
    <?php endif; ?>
    <?php if (in_array($roleCode ?? '', ['warehouse', 'ppic_manager'], true)): ?>
      <a href="<?= site_url('master/warehouses/export/pdf') ?>" class="btn-jfn-danger-outline">
        <i class="bi bi-file-earmark-pdf"></i> Export PDF
      </a>
    <?php endif; ?>
    <?php if ($canManage): ?>
      <button type="button" class="btn-jfn-secondary" id="btnAddWarehouse">
        <i class="bi bi-plus-lg"></i> Tambah Gudang
      </button>
      <button type="button" class="btn-jfn-primary" id="btnAddLocation">
        <i class="bi bi-plus-lg"></i> Tambah Lokasi
      </button>
    <?php endif; ?>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-danger" role="alert">
    <span><?= esc($error) ?></span>
  </div>
<?php endif; ?>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<!-- Warehouse Selector Cards -->
<div class="row g-3">
  <?php foreach ($warehouses as $wh): ?>
    <?php
    $isSelected  = $selectedWarehouse !== null && $wh['code'] === $selectedWarehouse['code'];
    $locCount    = count($wh['locations'] ?? []);
    $hasStock    = ! empty($wh['has_active_stock']);
    $whActive    = ! empty($wh['is_active']);
    $activeLocs  = (int) ($wh['active_location_count'] ?? 0);
    $canDeactWh  = ! $hasStock && $activeLocs === 0;
    ?>
    <div class="col-12 col-md-6 col-xl-3">
      <div class="jfn-kpi-card <?= $isSelected ? 'jfn-kpi-card--gold' : 'jfn-kpi-card--slate' ?> position-relative h-100 d-flex flex-column justify-content-between"
        style="cursor: pointer; <?= $isSelected ? 'background-color: var(--jfn-row-selected); border-color: var(--jfn-gold-solid);' : '' ?>">
        <div>
          <div class="d-flex align-items-center justify-content-between gap-2">
            <a href="<?= site_url('master/warehouses') . '?warehouse_code=' . urlencode((string) $wh['code']) ?>"
              class="text-decoration-none stretched-link"
              aria-label="Pilih Gudang <?= esc($wh['code']) ?> — <?= esc($wh['name']) ?>">
              <span class="jfn-doc-pill jfn-doc-pro"><?= esc($wh['code']) ?></span>
            </a>
            <div class="d-flex align-items-center gap-1 position-relative" style="z-index: 2;">
              <?php if ($whActive): ?>
                <span class="jfn-chip jfn-chip-green">Aktif</span>
              <?php else: ?>
                <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
              <?php endif; ?>
              <?php if ($canManage): ?>
                <button type="button"
                  class="btn-jfn-secondary btn-jfn-sm px-2 js-edit-warehouse"
                  title="Ubah Gudang <?= esc($wh['code']) ?>"
                  aria-label="Ubah Gudang <?= esc($wh['code']) ?>"
                  data-id="<?= (int) $wh['warehouse_id'] ?>"
                  data-code="<?= esc($wh['code']) ?>"
                  data-name="<?= esc($wh['name']) ?>"
                  data-active="<?= $whActive ? '1' : '0' ?>">
                  <i class="bi bi-pencil"></i>
                </button>
              <?php endif; ?>
            </div>
          </div>

          <div class="fw-bold fs-6 mt-2" style="color: var(--jfn-text-primary);"><?= esc($wh['name']) ?></div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top">
          <span class="jfn-caption text-nowrap"><?= $locCount ?> Lokasi</span>
          <div class="d-flex flex-wrap align-items-center justify-content-end gap-1 ms-auto">
            <?php if ($hasStock): ?>
              <span class="jfn-chip jfn-chip-amber">Memiliki Saldo</span>
            <?php else: ?>
              <span class="jfn-chip jfn-chip-gray">Kosong</span>
            <?php endif; ?>
            <?php if ($canManage): ?>
              <?php if ($whActive): ?>
                <span class="d-inline-block position-relative" style="z-index: 2;"
                  <?= $canDeactWh ? '' : 'title="Gudang dengan lokasi aktif atau saldo stok &gt; 0 tidak dapat dinonaktifkan"' ?>>
                  <button type="button"
                    class="<?= $canDeactWh ? 'btn-jfn-danger-outline' : 'btn-jfn-secondary' ?> btn-jfn-sm js-toggle-warehouse"
                    <?= $canDeactWh ? '' : 'disabled aria-disabled="true"' ?>
                    data-id="<?= (int) $wh['warehouse_id'] ?>"
                    data-code="<?= esc($wh['code']) ?>"
                    data-next-active="0">
                    Nonaktifkan
                  </button>
                </span>
              <?php else: ?>
                <button type="button"
                  class="btn-jfn-secondary btn-jfn-sm position-relative js-toggle-warehouse"
                  style="z-index: 2;"
                  data-id="<?= (int) $wh['warehouse_id'] ?>"
                  data-code="<?= esc($wh['code']) ?>"
                  data-next-active="1">
                  Aktifkan
                </button>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Location List Card -->
<section class="jfn-info-card">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">
        Daftar Lokasi — <?= esc($selectedWarehouse['code'] ?? '-') ?> (<?= esc($selectedWarehouse['name'] ?? '-') ?>)
      </h2>
      <div class="jfn-caption">Klik "Lihat Saldo" pada lokasi rak untuk meninjau rincian batch dan saldo aktif secara real-time.</div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <input type="text" id="locSearchInput" class="form-control form-control-sm" style="width: 220px;" placeholder="Cari kode atau nama lokasi...">
      <select id="locStatusFilter" class="form-select form-select-sm" style="width: 150px;" data-jfn-native aria-label="Filter Status Lokasi">
        <option value="all" selected>Semua Status</option>
        <option value="active">Aktif</option>
        <option value="inactive">Nonaktif</option>
      </select>
      <select id="locStockFilter" class="form-select form-select-sm" style="width: 175px;" data-jfn-native aria-label="Filter Status Saldo">
        <option value="all" selected>Semua Status Saldo</option>
        <option value="stocked">Memiliki Saldo</option>
        <option value="empty">Kosong</option>
      </select>
    </div>
  </div>

  <?php if ($locations === []): ?>
    <div class="jfn-empty-state">
      <p class="mb-0 fw-semibold">Belum ada lokasi rak terdaftar pada gudang ini.</p>
    </div>
  <?php else: ?>
    <div class="jfn-table-wrap">
      <table class="jfn-table" id="warehouseLocationTable">
        <thead>
          <tr>
            <th>Kode Lokasi</th>
            <th>Nama Lokasi</th>
            <th>Gudang Induk</th>
            <th class="jfn-num">Batch Aktif</th>
            <th>Status Saldo</th>
            <th>Status Lokasi</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($locations as $loc): ?>
            <?php
            $locHasStock = ! empty($loc['has_active_stock']);
            $locActive   = ! empty($loc['is_active']);
            ?>
            <tr data-search="<?= esc(strtolower($loc['code'] . ' ' . $loc['name'])) ?>"
              data-stock="<?= $locHasStock ? 'stocked' : 'empty' ?>"
              data-status="<?= $locActive ? 'active' : 'inactive' ?>">
              <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($loc['code']) ?></span></td>
              <td class="fw-medium"><?= esc($loc['name']) ?></td>
              <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($selectedWarehouse['code']) ?></span></td>
              <td class="jfn-num fw-semibold"><?= (int) ($loc['active_batch_count'] ?? 0) ?></td>
              <td class="jfn-nowrap">
                <?php if ($locHasStock): ?>
                  <span class="jfn-chip jfn-chip-amber">Memiliki Saldo</span>
                <?php else: ?>
                  <span class="jfn-chip jfn-chip-gray">Kosong</span>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap">
                <?php if ($locActive): ?>
                  <span class="jfn-chip jfn-chip-green">Aktif</span>
                <?php else: ?>
                  <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap text-end">
                <div class="d-inline-flex align-items-center justify-content-end gap-1">
                  <button type="button"
                    class="btn-jfn-secondary btn-jfn-sm js-view-location-balance"
                    data-location-id="<?= (int) $loc['location_id'] ?>"
                    data-location-code="<?= esc($loc['code']) ?>"
                    data-location-name="<?= esc($loc['name']) ?>"
                    data-warehouse-code="<?= esc($selectedWarehouse['code']) ?>">
                    Lihat Saldo
                  </button>
                  <?php if ($canManage): ?>
                    <button type="button"
                      class="btn-jfn-secondary btn-jfn-sm js-edit-location"
                      data-id="<?= (int) $loc['location_id'] ?>"
                      data-warehouse-id="<?= (int) ($loc['warehouse_id'] ?? $selectedWarehouse['warehouse_id']) ?>"
                      data-code="<?= esc($loc['code']) ?>"
                      data-name="<?= esc($loc['name']) ?>"
                      data-active="<?= $locActive ? '1' : '0' ?>">
                      Ubah
                    </button>
                    <?php if ($locActive): ?>
                      <button type="button"
                        class="<?= $locHasStock ? 'btn-jfn-secondary' : 'btn-jfn-danger-outline' ?> btn-jfn-sm js-toggle-location"
                        <?= $locHasStock ? 'disabled aria-disabled="true" title="Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok."' : '' ?>
                        data-id="<?= (int) $loc['location_id'] ?>"
                        data-code="<?= esc($loc['code']) ?>"
                        data-next-active="0">
                        Nonaktifkan
                      </button>
                    <?php else: ?>
                      <button type="button"
                        class="btn-jfn-secondary btn-jfn-sm js-toggle-location"
                        data-id="<?= (int) $loc['location_id'] ?>"
                        data-code="<?= esc($loc['code']) ?>"
                        data-next-active="1">
                        Aktifkan
                      </button>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <p class="jfn-caption mt-3 mb-0">
    Lokasi yang masih memiliki saldo stok tidak dapat dinonaktifkan.
  </p>
</section>

<!-- Modal Detail Saldo Lokasi -->
<div class="modal fade" id="modalLocationBalance" tabindex="-1" aria-labelledby="modalLocationBalanceTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content jfn-modal">
      <div class="modal-header">
        <div>
          <h2 class="jfn-h3 modal-title" id="modalLocationBalanceTitle">Detail Saldo Lokasi</h2>
          <div class="jfn-caption" id="modalLocationBalanceSub">-</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div id="modalLocationLoading" class="py-4 text-center jfn-caption">Memuat saldo batch lokasi...</div>
        <div id="modalLocationEmpty" class="jfn-empty-state d-none">
          <p class="mb-0 fw-semibold">Tidak ada saldo aktif di lokasi ini.</p>
        </div>
        <div class="jfn-table-wrap d-none" id="modalLocationTableWrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th>Batch/Lot</th>
                <th>Barang</th>
                <th>Tgl Kedaluwarsa</th>
                <th>Status Umur</th>
                <th>Alokasi SO / Disposisi</th>
                <th class="jfn-num">Masuk (IN)</th>
                <th class="jfn-num">Keluar (OUT)</th>
                <th class="jfn-num">Saldo Akhir</th>
                <th>Satuan</th>
              </tr>
            </thead>
            <tbody id="modalLocationTbody"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Tutup</button>
        <?php if (! empty($canViewStockCard)): ?>
          <a href="#" id="modalOpenStockCardBtn" class="btn-jfn-primary">Buka Kartu Stok</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if ($canManage): ?>
  <!-- Modal Tambah / Ubah Gudang -->
  <div class="modal fade" id="modalWarehouseForm" tabindex="-1" aria-labelledby="modalWarehouseTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content jfn-modal">
        <form id="warehouseCrudForm">
          <?= csrf_field() ?>
          <input type="hidden" id="whFormId" value="">
          <div class="modal-header">
            <h2 class="jfn-h3 modal-title" id="modalWarehouseTitle">Tambah Master Gudang</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body d-flex flex-column gap-3">
            <div>
              <label for="whFormCode" class="form-label jfn-label jfn-required">Kode Gudang</label>
              <input type="text" id="whFormCode" name="code" maxlength="20" class="form-control jfn-mono" placeholder="Contoh: WH-COLD" required>
              <div class="jfn-caption mt-1">Kode unik zona gudang (huruf kapital, angka, atau tanda hubung).</div>
            </div>
            <div>
              <label for="whFormName" class="form-label jfn-label jfn-required">Nama Gudang</label>
              <input type="text" id="whFormName" name="name" maxlength="100" class="form-control" placeholder="Contoh: Gudang Pendingin Bahan" required>
            </div>
            <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
              <div>
                <div class="fw-semibold">Status Gudang Aktif</div>
                <div class="jfn-caption">Zona gudang aktif dapat menampung lokasi rak dan mutasi stok.</div>
              </div>
              <div class="d-inline-flex align-items-center gap-2 shrink-0">
                <div class="form-check form-switch m-0">
                  <input class="form-check-input" type="checkbox" role="switch" id="whFormActive" name="is_active" value="1" checked>
                </div>
                <span id="whFormStatusLabel" class="jfn-toggle-status is-active">Aktif</span>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn-jfn-primary" id="btnSaveWarehouse">Simpan Gudang</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Modal Tambah / Ubah Lokasi Rak -->
  <div class="modal fade" id="modalLocationForm" tabindex="-1" aria-labelledby="modalLocationTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content jfn-modal">
        <form id="locationCrudForm">
          <?= csrf_field() ?>
          <input type="hidden" id="locFormId" value="">
          <div class="modal-header">
            <h2 class="jfn-h3 modal-title" id="modalLocationTitle">Tambah Lokasi Rak Baru</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body d-flex flex-column gap-3">
            <div>
              <label for="locFormWarehouseId" class="form-label jfn-label jfn-required">Gudang Induk</label>
              <select id="locFormWarehouseId" name="warehouse_id" class="form-select" required data-jfn-native>
                <option value="">-- Pilih Gudang Aktif --</option>
                <?php foreach ($activeWarehouses as $aw): ?>
                  <option value="<?= (int) $aw['warehouse_id'] ?>">
                    <?= esc($aw['code']) ?> &mdash; <?= esc($aw['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label for="locFormCode" class="form-label jfn-label jfn-required">Kode Lokasi</label>
              <input type="text" id="locFormCode" name="code" maxlength="30" class="form-control jfn-mono" placeholder="Contoh: LOC-RM-B1" required>
              <div class="jfn-caption mt-1">Harus unik di seluruh gudang.</div>
            </div>
            <div>
              <label for="locFormName" class="form-label jfn-label jfn-required">Nama Lokasi</label>
              <input type="text" id="locFormName" name="name" maxlength="100" class="form-control" placeholder="Contoh: Rak Bahan Baku B1" required>
            </div>
            <div class="p-3 jfn-switch-box d-flex align-items-center justify-content-between gap-3">
              <div>
                <div class="fw-semibold">Status Lokasi Aktif</div>
                <div class="jfn-caption">Lokasi aktif tersedia sebagai tujuan penerimaan dan penyimpanan stok.</div>
              </div>
              <div class="d-inline-flex align-items-center gap-2 shrink-0">
                <div class="form-check form-switch m-0">
                  <input class="form-check-input" type="checkbox" role="switch" id="locFormActive" name="is_active" value="1" checked>
                </div>
                <span id="locFormStatusLabel" class="jfn-toggle-status is-active">Aktif</span>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn-jfn-primary" id="btnSaveLocation">Simpan Lokasi</button>
          </div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('locSearchInput');
    const statusFilter = document.getElementById('locStatusFilter');
    const stockFilter = document.getElementById('locStockFilter');
    const tableRows = document.querySelectorAll('#warehouseLocationTable tbody tr');

    const applyTableFilter = () => {
      const q = (searchInput?.value || '').trim().toLowerCase();
      const status = statusFilter?.value || 'all';
      const stock = stockFilter?.value || 'all';
      tableRows.forEach((tr) => {
        const hay = tr.dataset.search || '';
        const st = tr.dataset.stock || 'empty';
        const rowStatus = tr.dataset.status || 'active';
        const matchQ = q === '' || hay.includes(q);
        const matchStat = status === 'all' || rowStatus === status;
        const matchStock = stock === 'all' || st === stock;
        tr.style.display = (matchQ && matchStat && matchStock) ? '' : 'none';
      });
    };

    searchInput?.addEventListener('input', applyTableFilter);
    statusFilter?.addEventListener('change', applyTableFilter);
    stockFilter?.addEventListener('change', applyTableFilter);

    const fmtQty = (raw) => {
      const num = Number(raw || 0);
      if (!Number.isFinite(num) || num === 0) return '0';
      return JfnERP.formatNumber(num, 4);
    };

    const ageBadge = (status) => {
      if (status === 'EXPIRED') return '<span class="jfn-chip jfn-chip-red">Expired</span>';
      if (status === 'NEAR_EXPIRY') return '<span class="jfn-chip jfn-chip-amber">Near-Expiry</span>';
      return '<span class="jfn-chip jfn-chip-green">Aktif</span>';
    };

    const modalEl = document.getElementById('modalLocationBalance');
    const bsModal = modalEl && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(modalEl) : null;
    const titleEl = document.getElementById('modalLocationBalanceTitle');
    const subEl = document.getElementById('modalLocationBalanceSub');
    const loadingEl = document.getElementById('modalLocationLoading');
    const emptyEl = document.getElementById('modalLocationEmpty');
    const wrapEl = document.getElementById('modalLocationTableWrap');
    const tbodyEl = document.getElementById('modalLocationTbody');
    const cardBtn = document.getElementById('modalOpenStockCardBtn');

    document.querySelectorAll('.js-view-location-balance').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const locId = btn.dataset.locationId;
        const locCode = btn.dataset.locationCode;
        const locName = btn.dataset.locationName;
        const whCode = btn.dataset.warehouseCode;

        titleEl.textContent = `Detail Saldo Lokasi — ${locCode}`;
        subEl.textContent = `${locName} • ${whCode}`;
        if (cardBtn) {
          cardBtn.href = `<?= site_url('warehouse/stock-card') ?>?tab=balances&location_id=${encodeURIComponent(locId)}`;
        }

        loadingEl.classList.remove('d-none');
        emptyEl.classList.add('d-none');
        wrapEl.classList.add('d-none');
        tbodyEl.innerHTML = '';
        bsModal?.show();

        try {
          const res = await JfnERP.apiFetch(
            `<?= site_url('api/v1/inventory/balances') ?>?location_id=${encodeURIComponent(locId)}&include_expiry_status=true&per_page=100`
          );
          const details = res?.data?.details || [];
          loadingEl.classList.add('d-none');

          if (details.length === 0) {
            emptyEl.classList.remove('d-none');
            return;
          }

          tbodyEl.innerHTML = details.map((row) => {
            const allocHtml = row.so_number ?
              `<span class="jfn-doc-pill jfn-doc-so">${JfnERP.escapeHtml(row.so_number)}</span>` :
              (row.warehouse_code === 'WH-DEFECT' ?
                (row.reject_disposition === 'SIAP_JUAL_REJECT' ?
                  '<span class="jfn-chip jfn-chip-amber">Siap Jual Reject</span>' :
                  '<span class="jfn-chip jfn-chip-bluegray">Belum Disposisi</span>') :
                '<span class="jfn-caption">-</span>');

            const rowClass = row.age_status === 'EXPIRED' ? 'is-danger-row' : '';
            return `
              <tr class="${rowClass}">
                <td class="jfn-nowrap jfn-mono fw-semibold">${JfnERP.escapeHtml(row.batch_number)}</td>
                <td>
                  <div class="fw-semibold">${JfnERP.escapeHtml(row.item_name)}</div>
                  <div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(row.item_code)}</div>
                </td>
                <td class="jfn-nowrap">${JfnERP.escapeHtml(JfnERP.formatDate(row.expired_date))}</td>
                <td class="jfn-nowrap">${ageBadge(row.age_status)}</td>
                <td class="jfn-nowrap">${allocHtml}</td>
                <td class="jfn-num fw-semibold text-success">${JfnERP.escapeHtml(fmtQty(row.qty_in))}</td>
                <td class="jfn-num fw-semibold text-danger">${JfnERP.escapeHtml(fmtQty(row.qty_out))}</td>
                <td class="jfn-num fw-bold">${JfnERP.escapeHtml(fmtQty(row.qty_on_hand))}</td>
                <td class="jfn-nowrap jfn-mono fw-semibold">${JfnERP.escapeHtml(row.unit_code)}</td>
              </tr>`;
          }).join('');

          wrapEl.classList.remove('d-none');
        } catch (err) {
          loadingEl.classList.add('d-none');
          emptyEl.classList.remove('d-none');
        }
      });
    });

    <?php if ($canManage): ?>
      const syncSwitchLabel = (checkboxEl, labelEl) => {
        if (!checkboxEl || !labelEl) return;
        const active = checkboxEl.checked;
        labelEl.textContent = active ? 'Aktif' : 'Nonaktif';
        labelEl.className = 'jfn-toggle-status ' + (active ? 'is-active' : 'is-inactive');
      };

      const whModalEl = document.getElementById('modalWarehouseForm');
      const whModal = whModalEl && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(whModalEl) : null;
      const whForm = document.getElementById('warehouseCrudForm');
      const whIdInput = document.getElementById('whFormId');
      const whTitle = document.getElementById('modalWarehouseTitle');
      const whCodeInput = document.getElementById('whFormCode');
      const whNameInput = document.getElementById('whFormName');
      const whActiveInp = document.getElementById('whFormActive');
      const whStatusLbl = document.getElementById('whFormStatusLabel');
      const whSaveBtn = document.getElementById('btnSaveWarehouse');

      whActiveInp?.addEventListener('change', () => syncSwitchLabel(whActiveInp, whStatusLbl));

      document.getElementById('btnAddWarehouse')?.addEventListener('click', () => {
        JfnERP.clearFieldErrors(whForm);
        whIdInput.value = '';
        whTitle.textContent = 'Tambah Master Gudang';
        whCodeInput.value = '';
        whNameInput.value = '';
        whActiveInp.checked = true;
        syncSwitchLabel(whActiveInp, whStatusLbl);
        whModal?.show();
      });

      document.querySelectorAll('.js-edit-warehouse').forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          JfnERP.clearFieldErrors(whForm);
          whIdInput.value = btn.dataset.id || '';
          whTitle.textContent = `Ubah Master Gudang — ${btn.dataset.code || ''}`;
          whCodeInput.value = btn.dataset.code || '';
          whNameInput.value = btn.dataset.name || '';
          whActiveInp.checked = btn.dataset.active === '1';
          syncSwitchLabel(whActiveInp, whStatusLbl);
          whModal?.show();
        });
      });

      whForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        JfnERP.clearFieldErrors(whForm);
        JfnERP.setButtonLoading(whSaveBtn, true, 'Menyimpan...');

        const id = whIdInput.value.trim();
        const isEdit = id !== '';
        const url = isEdit ?
          `<?= site_url('master/warehouses') ?>/${encodeURIComponent(id)}` :
          `<?= site_url('master/warehouses') ?>`;
        const payload = {
          code: whCodeInput.value.trim().toUpperCase(),
          name: whNameInput.value.trim(),
          is_active: whActiveInp.checked ? 1 : 0,
        };

        try {
          const res = await JfnERP.apiFetch(url, {
            method: isEdit ? 'PUT' : 'POST',
            domain: 'D2',
            body: payload,
            form: whForm,
          });
          whModal?.hide();
          JfnERP.toast(res?.message || 'Data gudang berhasil disimpan.', 'success');
          const targetCode = encodeURIComponent(res?.data?.code || payload.code);
          setTimeout(() => {
            window.location.href = `<?= site_url('master/warehouses') ?>?warehouse_code=${targetCode}`;
          }, 350);
        } catch (_) {
          JfnERP.setButtonLoading(whSaveBtn, false);
        }
      });

      document.querySelectorAll('.js-toggle-warehouse').forEach((btn) => {
        btn.addEventListener('click', async (e) => {
          e.preventDefault();
          e.stopPropagation();
          const id = btn.dataset.id;
          const code = btn.dataset.code || '';
          const nextActive = btn.dataset.nextActive === '1';
          const ok = await JfnERP.confirm({
            title: nextActive ? 'Aktifkan Gudang' : 'Nonaktifkan Gudang',
            message: `Yakin ingin ${nextActive ? 'mengaktifkan' : 'menonaktifkan'} gudang ${code}?`,
            confirmText: 'Ya, Lanjutkan',
            variant: nextActive ? 'primary' : 'danger',
          });
          if (!ok) return;

          try {
            const res = await JfnERP.apiFetch(
              `<?= site_url('master/warehouses') ?>/${encodeURIComponent(id)}/status`, {
                method: 'PATCH',
                domain: 'D2',
                body: {
                  is_active: nextActive ? 1 : 0
                },
              }
            );
            JfnERP.toast(res?.message || 'Status gudang berhasil diperbarui.', 'success');
            setTimeout(() => window.location.reload(), 350);
          } catch (_) {}
        });
      });

      const locModalEl = document.getElementById('modalLocationForm');
      const locModal = locModalEl && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(locModalEl) : null;
      const locForm = document.getElementById('locationCrudForm');
      const locIdInput = document.getElementById('locFormId');
      const locTitle = document.getElementById('modalLocationTitle');
      const locWhSelect = document.getElementById('locFormWarehouseId');
      const locCodeInput = document.getElementById('locFormCode');
      const locNameInput = document.getElementById('locFormName');
      const locActiveInp = document.getElementById('locFormActive');
      const locStatusLbl = document.getElementById('locFormStatusLabel');
      const locSaveBtn = document.getElementById('btnSaveLocation');
      const selectedWhId = '<?= (int) ($selectedWarehouse['warehouse_id'] ?? 0) ?>';

      locActiveInp?.addEventListener('change', () => syncSwitchLabel(locActiveInp, locStatusLbl));

      document.getElementById('btnAddLocation')?.addEventListener('click', () => {
        JfnERP.clearFieldErrors(locForm);
        locIdInput.value = '';
        locTitle.textContent = 'Tambah Lokasi Rak Baru';
        locWhSelect.value = selectedWhId !== '0' ? selectedWhId : '';
        locCodeInput.value = '';
        locNameInput.value = '';
        locActiveInp.checked = true;
        syncSwitchLabel(locActiveInp, locStatusLbl);
        locModal?.show();
      });

      document.querySelectorAll('.js-edit-location').forEach((btn) => {
        btn.addEventListener('click', () => {
          JfnERP.clearFieldErrors(locForm);
          locIdInput.value = btn.dataset.id || '';
          locTitle.textContent = `Ubah Lokasi Rak — ${btn.dataset.code || ''}`;
          locWhSelect.value = btn.dataset.warehouseId || '';
          locCodeInput.value = btn.dataset.code || '';
          locNameInput.value = btn.dataset.name || '';
          locActiveInp.checked = btn.dataset.active === '1';
          syncSwitchLabel(locActiveInp, locStatusLbl);
          locModal?.show();
        });
      });

      locForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        JfnERP.clearFieldErrors(locForm);
        JfnERP.setButtonLoading(locSaveBtn, true, 'Menyimpan...');

        const id = locIdInput.value.trim();
        const isEdit = id !== '';
        const url = isEdit ?
          `<?= site_url('master/warehouses/locations') ?>/${encodeURIComponent(id)}` :
          `<?= site_url('master/warehouses/locations') ?>`;
        const payload = {
          warehouse_id: Number(locWhSelect.value || 0),
          code: locCodeInput.value.trim().toUpperCase(),
          name: locNameInput.value.trim(),
          is_active: locActiveInp.checked ? 1 : 0,
        };

        try {
          const res = await JfnERP.apiFetch(url, {
            method: isEdit ? 'PUT' : 'POST',
            domain: 'D2',
            body: payload,
            form: locForm,
          });
          locModal?.hide();
          JfnERP.toast(res?.message || 'Data lokasi berhasil disimpan.', 'success');
          setTimeout(() => window.location.reload(), 350);
        } catch (_) {
          JfnERP.setButtonLoading(locSaveBtn, false);
        }
      });

      document.querySelectorAll('.js-toggle-location').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const id = btn.dataset.id;
          const code = btn.dataset.code || '';
          const nextActive = btn.dataset.nextActive === '1';
          const ok = await JfnERP.confirm({
            title: nextActive ? 'Aktifkan Lokasi Rak' : 'Nonaktifkan Lokasi Rak',
            message: `Yakin ingin ${nextActive ? 'mengaktifkan' : 'menonaktifkan'} lokasi ${code}?`,
            confirmText: 'Ya, Lanjutkan',
            variant: nextActive ? 'primary' : 'danger',
          });
          if (!ok) return;

          try {
            const res = await JfnERP.apiFetch(
              `<?= site_url('master/warehouses/locations') ?>/${encodeURIComponent(id)}/status`, {
                method: 'PATCH',
                domain: 'D2',
                body: {
                  is_active: nextActive ? 1 : 0
                },
              }
            );
            JfnERP.toast(res?.message || 'Status lokasi berhasil diperbarui.', 'success');
            setTimeout(() => window.location.reload(), 350);
          } catch (_) {}
        });
      });
    <?php endif; ?>
  });
</script>
<?= $this->endSection() ?>