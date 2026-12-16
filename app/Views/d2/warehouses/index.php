<?php
/**
 * Master Gudang & Lokasi (Read-Only View untuk Warehouse & PPIC Manager)
 * Lokasi: app/Views/d2/warehouses/index.php
 */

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
        <line x1="19" y1="12" x2="5" y2="12" /><polyline points="12 19 5 12 12 5" />
      </svg>
      <span>Kembali ke Dashboard</span>
    </a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1">Master Gudang &amp; Lokasi</h1>
      <span class="jfn-chip jfn-chip-bluegray">Baca Saja</span>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      Daftar gudang resmi (WH-RM, WH-PROD, WH-FG, WH-DEFECT), lokasi rak penyimpanan, dan status ketersediaan saldo aktif.
    </p>
  </div>
  <div class="jfn-page-actions">
    <?php if (in_array($roleCode ?? '', ['admin_master', 'warehouse', 'ppic_manager'], true)): ?>
      <a href="<?= site_url('master/warehouses/export/csv') ?>" class="btn-jfn-secondary">Export CSV</a>
    <?php endif; ?>
    <?php if (in_array($roleCode ?? '', ['warehouse', 'ppic_manager'], true)): ?>
      <a href="<?= site_url('master/warehouses/export/pdf') ?>" class="btn-jfn-danger-outline">Export PDF</a>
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

<!-- 4 Warehouse Selector Cards -->
<div class="row g-3">
  <?php foreach ($warehouses as $wh): ?>
    <?php
    $isSelected = $selectedWarehouse !== null && $wh['code'] === $selectedWarehouse['code'];
    $locCount   = count($wh['locations'] ?? []);
    $hasStock   = ! empty($wh['has_active_stock']);
    ?>
    <div class="col-12 col-md-6 col-xl-3">
      <a href="<?= site_url('master/warehouses?warehouse_code=' . urlencode((string) $wh['code'])) ?>"
         class="text-decoration-none d-block h-100">
        <div class="jfn-kpi-card <?= $isSelected ? 'jfn-kpi-card--gold' : 'jfn-kpi-card--slate' ?> h-100"
             style="<?= $isSelected ? 'background-color: var(--jfn-row-selected); border-color: var(--jfn-gold-solid);' : '' ?>">
          <div class="d-flex align-items-center justify-content-between gap-2">
            <span class="jfn-doc-pill jfn-doc-pro"><?= esc($wh['code']) ?></span>
            <?php if (! empty($wh['is_active'])): ?>
              <span class="jfn-chip jfn-chip-green">Aktif</span>
            <?php else: ?>
              <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
            <?php endif; ?>
          </div>
          <div class="fw-bold fs-6 mt-2" style="color: var(--jfn-text-primary);"><?= esc($wh['name']) ?></div>
          <div class="d-flex align-items-center justify-content-between gap-2 mt-2">
            <span class="jfn-caption"><?= $locCount ?> Lokasi Rak</span>
            <?php if ($hasStock): ?>
              <span class="jfn-chip jfn-chip-amber">Ada Saldo Aktif</span>
            <?php else: ?>
              <span class="jfn-chip jfn-chip-gray">Kosong</span>
            <?php endif; ?>
          </div>
        </div>
      </a>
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
      <input type="text" id="locSearchInput" class="form-control form-control-sm" style="width: 220px;" placeholder="Cari kode/nama lokasi...">
      <select id="locStockFilter" class="form-select form-select-sm" style="width: 170px;" data-jfn-native>
        <option value="all" selected>Semua Status Saldo</option>
        <option value="stocked">Ada Saldo Aktif</option>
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
            <th>Gudang</th>
            <th class="jfn-num">Batch Aktif</th>
            <th>Status Saldo</th>
            <th>Status Lokasi</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($locations as $loc): ?>
            <?php $locHasStock = ! empty($loc['has_active_stock']); ?>
            <tr data-search="<?= esc(strtolower($loc['code'] . ' ' . $loc['name'])) ?>"
                data-stock="<?= $locHasStock ? 'stocked' : 'empty' ?>">
              <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($loc['code']) ?></span></td>
              <td class="fw-medium"><?= esc($loc['name']) ?></td>
              <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($selectedWarehouse['code']) ?></span></td>
              <td class="jfn-num fw-semibold"><?= (int) ($loc['active_batch_count'] ?? 0) ?></td>
              <td class="jfn-nowrap">
                <?php if ($locHasStock): ?>
                  <span class="jfn-chip jfn-chip-amber">Ada Saldo Aktif</span>
                <?php else: ?>
                  <span class="jfn-chip jfn-chip-gray">Kosong</span>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap">
                <?php if (! empty($loc['is_active'])): ?>
                  <span class="jfn-chip jfn-chip-green">Aktif</span>
                <?php else: ?>
                  <span class="jfn-chip jfn-chip-gray">Nonaktif</span>
                <?php endif; ?>
              </td>
              <td class="jfn-nowrap text-end">
                <button type="button"
                        class="btn-jfn-secondary btn-jfn-sm js-view-location-balance"
                        data-location-id="<?= (int) $loc['location_id'] ?>"
                        data-location-code="<?= esc($loc['code']) ?>"
                        data-location-name="<?= esc($loc['name']) ?>"
                        data-warehouse-code="<?= esc($selectedWarehouse['code']) ?>">
                  Lihat Saldo
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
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
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('locSearchInput');
    const stockFilter = document.getElementById('locStockFilter');
    const tableRows   = document.querySelectorAll('#warehouseLocationTable tbody tr');

    const applyTableFilter = () => {
      const q     = (searchInput?.value || '').trim().toLowerCase();
      const state = stockFilter?.value || 'all';
      tableRows.forEach((tr) => {
        const hay = tr.dataset.search || '';
        const st  = tr.dataset.stock || 'empty';
        const matchQ     = q === '' || hay.includes(q);
        const matchState = state === 'all' || st === state;
        tr.style.display = (matchQ && matchState) ? '' : 'none';
      });
    };

    searchInput?.addEventListener('input', applyTableFilter);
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

    const modalEl   = document.getElementById('modalLocationBalance');
    const bsModal   = modalEl && window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(modalEl) : null;
    const titleEl   = document.getElementById('modalLocationBalanceTitle');
    const subEl     = document.getElementById('modalLocationBalanceSub');
    const loadingEl = document.getElementById('modalLocationLoading');
    const emptyEl   = document.getElementById('modalLocationEmpty');
    const wrapEl    = document.getElementById('modalLocationTableWrap');
    const tbodyEl   = document.getElementById('modalLocationTbody');
    const cardBtn   = document.getElementById('modalOpenStockCardBtn');

    document.querySelectorAll('.js-view-location-balance').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const locId   = btn.dataset.locationId;
        const locCode = btn.dataset.locationCode;
        const locName = btn.dataset.locationName;
        const whCode  = btn.dataset.warehouseCode;

        titleEl.textContent = `Detail Saldo Lokasi — ${locCode}`;
        subEl.textContent   = `${locName} • ${whCode}`;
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
            const allocHtml = row.so_number
              ? `<span class="jfn-doc-pill jfn-doc-so">${JfnERP.escapeHtml(row.so_number)}</span>`
              : (row.warehouse_code === 'WH-DEFECT'
                  ? (row.reject_disposition === 'SIAP_JUAL_REJECT'
                      ? '<span class="jfn-chip jfn-chip-amber">Siap Jual Reject</span>'
                      : '<span class="jfn-chip jfn-chip-bluegray">Belum Disposisi</span>')
                  : '<span class="jfn-caption">-</span>');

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
  });
</script>
<?= $this->endSection() ?>
