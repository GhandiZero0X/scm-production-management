<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<style>
  .pro-type-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
  @media (max-width: 767.98px) { .pro-type-grid { grid-template-columns: 1fr; } }
  .pro-type-card {
    border: 1px solid var(--jfn-border); border-radius: var(--jfn-radius-control);
    padding: 14px; background: #fff; cursor: pointer; transition: all .15s ease;
  }
  .pro-type-card.is-selected { border-color: #E07A15; background: #FFF9F0; box-shadow: 0 0 0 2px rgba(224,122,21,.15); }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$selectedType = strtoupper((string) ($old['pro_type'] ?? 'TUNGGAL'));
if (! in_array($selectedType, ['TUNGGAL', 'KONSOLIDASI', 'TAMBAHAN_RETUR'], true)) {
    $selectedType = 'TUNGGAL';
}
$preselectedSoItemId = (int) ($preselectedSoItemId ?? 0);
$preselectedReturnId = (int) ($preselectedReturnId ?? 0);
$preselectedSo = null;
foreach ($openOrders as $openOrder) {
    if ((int) $openOrder['sales_order_item_id'] === $preselectedSoItemId) {
        $preselectedSo = $openOrder;
        break;
    }
}
$preselectedReturn = null;
foreach ($returns as $retItem) {
    if ((int) ($retItem['sales_return_id'] ?? 0) === $preselectedReturnId) {
        $preselectedReturn = $retItem;
        break;
    }
}
if (empty($old['pro_type']) && $preselectedReturn !== null) {
    $selectedType = 'TAMBAHAN_RETUR';
}
$selectedFgId = (int) ($old['item_fg_id'] ?? ($preselectedReturn['item_fg_id'] ?? ($preselectedSo['item_fg_id'] ?? 0)));
$oldAllocations = [];
foreach ((is_array($old['allocations'] ?? null) ? $old['allocations'] : []) as $allocation) {
    if (is_array($allocation)) {
        $oldAllocations[(int) ($allocation['sales_order_item_id'] ?? 0)] = $allocation;
    }
}
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/orders') ?>">Kembali ke Daftar PRO</a>
    <h1 class="jfn-h1">Buat Production Order (PRO) Baru</h1>
    <p class="jfn-caption mt-1 mb-0">Pilih tipe PRO dan Produk Jadi (FG), lalu centang Sales Order atau Retur yang akan diproduksi.</p>
  </div>
  <span class="jfn-chip jfn-chip-amber">Khusus Production Staff</span>
</div>

<?php if ($preselectedSo !== null): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>SO Terpilih:</strong> <?= esc($preselectedSo['so_number']) ?> (<?= esc($preselectedSo['customer_name']) ?>) &bull; Produk Jadi dan Qty Target sudah diisi otomatis.</span>
  </div>
<?php elseif ($preselectedReturn !== null): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>Retur Terpilih:</strong> <?= esc($preselectedReturn['return_number']) ?> (<?= esc($preselectedReturn['customer_name']) ?>) &bull; Tipe PRO Retur, Produk Jadi, dan Qty Target sudah diisi otomatis.</span>
  </div>
<?php endif; ?>

<?php if (! empty($errors)): ?>
  <div class="jfn-alert jfn-alert-danger mb-3"><div><strong>Periksa lagi:</strong><ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= esc($err) ?></li><?php endforeach; ?></ul></div></div>
<?php endif; ?>

<?php if ($activeBoms === []): ?>
  <div class="jfn-alert jfn-alert-warning mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong>Belum ada Master BOM aktif.</strong> Hubungi PPIC Manager untuk mengaktifkan resep Master BOM sebelum membuat PRO.</span>
    <?php if ($canViewBom ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/bom') ?>">Lihat Master BOM</a><?php endif; ?>
  </div>
<?php endif; ?>

<form method="post" action="<?= site_url('production/orders') ?>" id="createProForm" class="js-confirm-form" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit data-confirm-title="Buat Production Order?" data-confirm-msg="Sistem akan membuat PRO dan 4 Work Order (L1-L3 &amp; WO-QC) otomatis. Setelah PRO dibuat, klik Rilis Semua SPBB (L1-L4) untuk mengirim permintaan bahan ke Gudang." data-confirm-ok="Ya, Buat PRO" data-confirm-variant="primary">
  <?= csrf_field() ?>
  <input type="hidden" name="pro_type" id="proTypeInput" value="<?= esc($selectedType) ?>">

  <?php $isFocusedCreate = ($preselectedSo !== null || $preselectedReturn !== null) && $old === []; ?>
  <section class="jfn-info-card mb-3">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">1. Tipe PRO &amp; Produk Jadi (FG)</h2>
      <?php if ($isFocusedCreate): ?>
        <button type="button" class="btn-jfn-ghost btn-jfn-sm" id="btnToggleProType">Ubah Tipe PRO</button>
      <?php endif; ?>
    </div>
    <div class="pro-type-grid mb-3 <?= $isFocusedCreate ? 'd-none' : '' ?>" id="proTypeGrid">
      <label class="pro-type-card <?= $selectedType === 'TUNGGAL' ? 'is-selected' : '' ?>" data-type-card="TUNGGAL">
        <div class="fw-bold">PRO Tunggal</div>
        <div class="jfn-caption">Produksi untuk 1 Sales Order.</div>
      </label>
      <label class="pro-type-card <?= $selectedType === 'KONSOLIDASI' ? 'is-selected' : '' ?>" data-type-card="KONSOLIDASI">
        <div class="fw-bold">PRO Konsolidasi</div>
        <div class="jfn-caption">Gabungkan 2+ SO dengan produk sama sesuai urutan prioritas.</div>
      </label>
      <label class="pro-type-card <?= $selectedType === 'TAMBAHAN_RETUR' ? 'is-selected' : '' ?>" data-type-card="TAMBAHAN_RETUR">
        <div class="fw-bold">PRO Tambahan (Retur)</div>
        <div class="jfn-caption">Produksi pengganti untuk 1 dokumen Retur barang rusak.</div>
      </label>
    </div>

    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label jfn-label" for="item_fg_id">Produk Jadi (FG) dengan BOM Aktif <span class="jfn-required">*</span></label>
        <select class="form-select" id="item_fg_id" name="item_fg_id" required>
          <option value="">Pilih Produk Jadi</option>
          <?php if ($selectedFgId > 0 && ! in_array($selectedFgId, array_map(static fn (array $bom): int => (int) $bom['item_fg_id'], $activeBoms), true)): ?><option value="<?= $selectedFgId ?>" data-hpp="0" data-bom="" selected>Produk terpilih #<?= $selectedFgId ?> (BOM aktif tidak tersedia)</option><?php endif; ?>
          <?php foreach ($activeBoms as $bom): ?>
            <option value="<?= esc((string) $bom['item_fg_id']) ?>"
              data-hpp="<?= esc((string) ($bom['estimated_hpp_per_unit'] ?? '0')) ?>"
              data-bom="v<?= esc((string) $bom['version']) ?>"
              <?= $selectedFgId === (int) $bom['item_fg_id'] ? 'selected' : '' ?>>
              <?= esc($bom['item_code'] . ' - ' . $bom['item_name'] . ' (BOM v' . $bom['version'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-6 d-flex align-items-end">
        <div class="jfn-alert jfn-alert-info w-100 mb-0">
          <span><strong>Estimasi HPP BOM Aktif:</strong> <span id="fgUnitHppLabel">Rp 0 / pcs</span> - Total target: <strong id="totalTargetLabel">0 pcs</strong> (<span id="totalHppLabel">Rp 0</span>)</span>
        </div>
      </div>
    </div>
  </section>

  <!-- Sales Order Selection (TUNGGAL / KONSOLIDASI) -->
  <section class="jfn-info-card mb-3" id="soSection">
    <div class="jfn-card-header">
      <h2 class="jfn-h3" id="soSectionTitle">2. Pilih Sales Order (Status: Approved / Partially Delivered)</h2>
      <span class="jfn-caption" id="soSectionHint">SO terbaru di atas. Pilih 1 Sales Order untuk dibuatkan PRO.<?= count($openOrders) >= 100 ? ' | Menampilkan 100 SO terbaru' : '' ?></span>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table" id="soTable">
        <thead>
          <tr>
            <th>Pilih</th>
            <th>No. SO</th>
            <th>Tanggal SO</th>
            <th>Customer</th>
            <th>Produk FG</th>
            <th>Status SO</th>
            <th class="jfn-num">Sisa Belum Terpenuhi (PCS)</th>
            <th class="so-prio-col">Prioritas</th>
            <th class="jfn-num">Qty Alokasi (PCS)</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($openOrders === []): ?>
          <tr><td colspan="9" class="text-center jfn-caption py-3">Belum ada Sales Order berstatus Approved atau Partially Delivered. Pastikan Sales/Manager SO sudah menyetujui SO terlebih dahulu.</td></tr>
        <?php endif; ?>
        <?php foreach ($openOrders as $idx => $so): ?>
          <?php
          $oldAllocation = $oldAllocations[(int) $so['sales_order_item_id']] ?? null;
          $soDate = ! empty($so['so_date']) ? date('d/m/Y', strtotime((string) $so['so_date'])) : '-';
          ?>
          <tr data-fg-id="<?= esc((string) $so['item_fg_id']) ?>" data-so-item-id="<?= esc((string) $so['sales_order_item_id']) ?>">
            <td>
              <input type="checkbox" class="form-check-input so-check" data-row-idx="<?= $idx ?>" <?= ($oldAllocation !== null && empty($oldAllocation['sales_return_id'])) || ($old === [] && $preselectedSoItemId === (int) $so['sales_order_item_id']) ? 'checked' : '' ?>>
              <input type="hidden" class="so-id" value="<?= esc((string) $so['sales_order_id']) ?>">
              <input type="hidden" class="so-item-id" value="<?= esc((string) $so['sales_order_item_id']) ?>">
            </td>
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc($so['so_number']) ?></span></td>
            <td class="jfn-nowrap"><?= esc($soDate) ?></td>
            <td><?= esc($so['customer_name']) ?></td>
            <td><strong><?= esc($so['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($so['item_name']) ?></span></td>
            <td><span class="jfn-chip jfn-chip-green"><?= esc($so['status']) ?></span></td>
            <td class="jfn-num"><?= esc(number_format((float) $so['qty_unallocated_base'], 0, ',', '.')) ?> pcs<?php if (! empty($so['unit_code']) && strtoupper((string) $so['unit_code']) !== 'PCS'): ?><br><span class="jfn-caption">sisa <?= esc(number_format((float) ($so['qty_remaining'] ?? 0), 0, ',', '.')) ?> <?= esc($so['unit_code']) ?></span><?php endif; ?></td>
            <td class="so-prio-col" style="width:90px;"><input type="number" class="form-control form-control-sm so-prio" min="1" step="1" inputmode="numeric" data-jfn-int="1" value="<?= esc((string) ($oldAllocation['priority_order'] ?? ($idx + 1)), 'attr') ?>" disabled></td>
            <td style="width:140px;"><input type="number" class="form-control form-control-sm text-end so-qty" min="1" step="1" inputmode="numeric" data-jfn-int="1" max="<?= esc((string) (int) floor((float) $so['qty_unallocated_base'])) ?>" value="<?= esc((string) ($oldAllocation['qty_allocated'] ?? (int) floor((float) $so['qty_unallocated_base'])), 'attr') ?>" disabled></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Return Selection (TAMBAHAN_RETUR) -->
  <section class="jfn-info-card mb-3 d-none" id="returnSection">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">2. Pilih Referensi Retur Defect (Approved)</h2>
      <span class="jfn-caption">HPP PRO Tambahan mengalir ke Laporan Laba Rugi D1<?= count($returns) >= 50 ? ' | Menampilkan 50 retur pertama dari service' : '' ?></span>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table" id="retTable">
        <thead>
          <tr>
            <th>Pilih</th>
            <th>No. Retur</th>
            <th>No. SO</th>
            <th>Customer</th>
            <th>Produk FG</th>
            <th class="jfn-num">Qty Retur (PCS)</th>
            <th class="jfn-num">Target PRO (PCS)</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($returns === []): ?>
          <tr><td colspan="7" class="text-center jfn-caption">Tidak ada dokumen Retur Approved yang tersedia.</td></tr>
        <?php endif; ?>
        <?php foreach ($returns as $idx => $ret): ?>
          <?php $oldAllocation = $oldAllocations[(int) $ret['sales_order_item_id']] ?? null; $isOldReturn = ($oldAllocation !== null && (int) ($oldAllocation['sales_return_id'] ?? 0) === (int) $ret['sales_return_id']) || ($old === [] && $preselectedReturnId === (int) $ret['sales_return_id']); ?>
          <tr data-fg-id="<?= esc((string) $ret['item_fg_id']) ?>">
            <td>
              <input type="radio" name="ret_pick" class="form-check-input ret-check" data-row-idx="<?= $idx ?>" <?= $isOldReturn ? 'checked' : '' ?>>
              <input type="hidden" class="ret-id" value="<?= esc((string) $ret['sales_return_id']) ?>">
              <input type="hidden" class="ret-so-id" value="<?= esc((string) $ret['sales_order_id']) ?>">
              <input type="hidden" class="ret-so-item-id" value="<?= esc((string) $ret['sales_order_item_id']) ?>">
            </td>
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-ret"><?= esc($ret['return_number']) ?></span></td>
            <td><?= esc($ret['so_number']) ?></td>
            <td><?= esc($ret['customer_name']) ?></td>
            <td><strong><?= esc($ret['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($ret['item_name']) ?></span></td>
            <td class="jfn-num"><?= esc(number_format((float) $ret['qty_returned_base'], 0, ',', '.')) ?> pcs</td>
            <td style="width:140px;"><input type="number" class="form-control form-control-sm text-end ret-qty" min="1" max="99999999" step="1" inputmode="numeric" data-jfn-int="1" value="<?= esc((string) ($isOldReturn ? ($oldAllocation['qty_allocated'] ?? 1) : max(1, (int) floor((float) $ret['qty_returned_base']))), 'attr') ?>" disabled></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <div id="allocHiddenContainer"></div>

  <div class="ppic-form-actions">
    <a class="btn-jfn-secondary" href="<?= site_url('production/orders') ?>">Batal</a>
    <button type="submit" class="btn-jfn-primary">Simpan PRO &amp; Generate 4 Work Order</button>
  </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  const typeInput = document.getElementById('proTypeInput');
  const fgSelect = document.getElementById('item_fg_id');
  const soSection = document.getElementById('soSection');
  const retSection = document.getElementById('returnSection');
  const form = document.getElementById('createProForm');
  const hiddenBox = document.getElementById('allocHiddenContainer');

  const syncMode = () => {
    const mode = typeInput.value;
    document.querySelectorAll('[data-type-card]').forEach(el => {
      el.classList.toggle('is-selected', el.dataset.typeCard === mode);
    });
    const isRetur = mode === 'TAMBAHAN_RETUR';
    const isKonsolidasi = mode === 'KONSOLIDASI';
    soSection.classList.toggle('d-none', isRetur);
    retSection.classList.toggle('d-none', !isRetur);
    document.querySelectorAll('.so-prio-col').forEach(el => {
      el.classList.toggle('d-none', !isKonsolidasi);
    });
    const hintEl = document.getElementById('soSectionHint');
    if (hintEl) {
      hintEl.textContent = isKonsolidasi
        ? 'SO terbaru di atas. Urutan prioritas (1 = pertama) menentukan jatah stok FG bila hasil produksi kurang dari target.'
        : 'SO terbaru di atas. Pilih 1 Sales Order untuk dibuatkan PRO.';
    }
    filterRowsByFg();
    recalc();
  };

  const filterRowsByFg = () => {
    const fgId = fgSelect.value;
    document.querySelectorAll('#soTable tbody tr[data-fg-id], #retTable tbody tr[data-fg-id]').forEach(tr => {
      const match = !fgId || tr.dataset.fgId === fgId;
      tr.classList.toggle('d-none', !match);
      const chk = tr.querySelector('.so-check, .ret-check');
      if (chk && chk.dataset.oldChecked === undefined) chk.dataset.oldChecked = chk.checked ? '1' : '0';
      if (!match && chk) chk.checked = false;
      if (match && chk) chk.checked = chk.dataset.oldChecked === '1';
    });
  };

  const recalc = () => {
    const opt = fgSelect.options[fgSelect.selectedIndex];
    const unitHpp = parseFloat(opt?.dataset?.hpp || '0') || 0;
    document.getElementById('fgUnitHppLabel').textContent = 'Rp ' + unitHpp.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' / pcs';

    let totalQty = 0;
    if (typeInput.value === 'TAMBAHAN_RETUR') {
      document.querySelectorAll('#retTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.ret-check');
        const qtyEl = tr.querySelector('.ret-qty');
        if (!chk || !qtyEl) return;
        qtyEl.disabled = !chk.checked;
        if (chk.checked) totalQty += parseFloat(qtyEl.value || '0') || 0;
      });
    } else {
      document.querySelectorAll('#soTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.so-check');
        const prioEl = tr.querySelector('.so-prio');
        const qtyEl = tr.querySelector('.so-qty');
        if (!chk || !prioEl || !qtyEl) return;
        prioEl.disabled = !chk.checked;
        qtyEl.disabled = !chk.checked;
        if (chk.checked) totalQty += parseFloat(qtyEl.value || '0') || 0;
      });
    }

    document.getElementById('totalTargetLabel').textContent = totalQty.toLocaleString('id-ID') + ' pcs';
    document.getElementById('totalHppLabel').textContent = 'Rp ' + (totalQty * unitHpp).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };

  document.getElementById('btnToggleProType')?.addEventListener('click', (e) => {
    const grid = document.getElementById('proTypeGrid');
    if (grid) {
      grid.classList.toggle('d-none');
      e.currentTarget.textContent = grid.classList.contains('d-none') ? 'Ubah Tipe PRO' : 'Sembunyikan Tipe PRO';
    }
  });

  document.querySelectorAll('[data-type-card]').forEach(card => {
    card.addEventListener('click', () => {
      typeInput.value = card.dataset.typeCard;
      syncMode();
    });
  });

  document.querySelectorAll('.so-check, .ret-check').forEach(chk => chk.addEventListener('change', () => { chk.dataset.oldChecked = chk.checked ? '1' : '0'; }));
  const selectSoRow = (row, replaceSelection) => {
    if (!row) return;
    const chk = row.querySelector('.so-check');
    if (replaceSelection || typeInput.value === 'TUNGGAL') {
      document.querySelectorAll('.so-check').forEach(other => { other.checked = false; other.dataset.oldChecked = '0'; });
    }
    fgSelect.value = row.dataset.fgId || '';
    chk.checked = true;
    chk.dataset.oldChecked = '1';
    filterRowsByFg();
    recalc();
  };

  const resequencePriorities = () => {
    let nextPrio = 1;
    document.querySelectorAll('#soTable tbody tr').forEach(tr => {
      const chk = tr.querySelector('.so-check');
      const prioEl = tr.querySelector('.so-prio');
      if (!chk || !prioEl) return;
      if (chk.checked) {
        if (!prioEl.dataset.manualEdited) {
          prioEl.value = String(nextPrio);
        }
        nextPrio++;
      } else {
        delete prioEl.dataset.manualEdited;
      }
    });
  };

  document.querySelectorAll('.so-check').forEach(chk => {
    chk.addEventListener('change', () => {
      const row = chk.closest('tr');
      if (chk.checked) {
        selectSoRow(row, false);
        resequencePriorities();
      } else {
        chk.dataset.oldChecked = '0';
        const prioEl = row?.querySelector('.so-prio');
        if (prioEl) delete prioEl.dataset.manualEdited;
        resequencePriorities();
        recalc();
      }
    });
  });

  document.querySelectorAll('.so-prio').forEach(el => {
    el.addEventListener('input', () => {
      el.dataset.manualEdited = '1';
      validatePriorities();
    });
  });

  const validatePriorities = () => {
    const prioMap = new Map();
    let dupInput = null;
    document.querySelectorAll('#soTable tbody tr').forEach(tr => {
      const chk = tr.querySelector('.so-check');
      const pEl = tr.querySelector('.so-prio');
      if (!pEl) return;
      pEl.classList.remove('is-invalid');
      if (chk && chk.checked && typeInput.value !== 'TAMBAHAN_RETUR') {
        const val = parseInt(pEl.value || '0', 10);
        if (val < 1 || prioMap.has(val)) {
          pEl.classList.add('is-invalid');
          if (!dupInput) dupInput = pEl;
          if (prioMap.has(val)) prioMap.get(val).classList.add('is-invalid');
        } else {
          prioMap.set(val, pEl);
        }
      }
    });
    return dupInput;
  };

  const validateAllocQty = () => {
    let invalidEl = null;
    if (typeInput.value === 'TAMBAHAN_RETUR') {
      document.querySelectorAll('#retTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.ret-check');
        const qEl = tr.querySelector('.ret-qty');
        if (!qEl) return;
        const val = parseFloat(qEl.value || '0');
        const bad = chk && chk.checked && (!Number.isFinite(val) || val < 1 || val > 99999999);
        qEl.classList.toggle('is-invalid', bad);
        if (bad && !invalidEl) invalidEl = qEl;
      });
    } else {
      document.querySelectorAll('#soTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.so-check');
        const qEl = tr.querySelector('.so-qty');
        if (!qEl) return;
        const maxVal = parseFloat(qEl.getAttribute('max') || '99999999');
        const val = parseFloat(qEl.value || '0');
        const bad = chk && chk.checked && (!Number.isFinite(val) || val < 1 || (Number.isFinite(maxVal) && maxVal > 0 && val > maxVal));
        qEl.classList.toggle('is-invalid', bad);
        if (bad && !invalidEl) invalidEl = qEl;
      });
    }
    return invalidEl;
  };

  document.querySelectorAll('.ret-check, .so-qty, .ret-qty').forEach(el => {
    el.addEventListener('change', () => { validateAllocQty(); recalc(); });
    el.addEventListener('input', () => { validateAllocQty(); recalc(); });
  });
  fgSelect.addEventListener('change', () => { filterRowsByFg(); recalc(); });

  form.addEventListener('submit', (e) => {
    const dupPrio = typeInput.value === 'KONSOLIDASI' ? validatePriorities() : null;
    if (dupPrio) {
      e.preventDefault();
      e.stopImmediatePropagation();
      dupPrio.scrollIntoView({ behavior: 'smooth', block: 'center' });
      dupPrio.focus();
      window.JfnERP?.toast?.('Urutan prioritas alokasi SO tidak boleh sama (duplikat).', 'warning');
      return;
    }
    const badQty = validateAllocQty();
    if (badQty) {
      e.preventDefault();
      e.stopImmediatePropagation();
      badQty.scrollIntoView({ behavior: 'smooth', block: 'center' });
      badQty.focus();
      window.JfnERP?.toast?.('Qty alokasi harus >= 1 dan tidak boleh melebihi sisa SO.', 'warning');
      return;
    }
    hiddenBox.innerHTML = '';
    let idx = 0;
    const addHidden = (name, val) => {
      const inp = document.createElement('input');
      inp.type = 'hidden';
      inp.name = name;
      inp.value = val;
      hiddenBox.appendChild(inp);
    };

    if (typeInput.value === 'TAMBAHAN_RETUR') {
      document.querySelectorAll('#retTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.ret-check');
        if (chk && chk.checked) {
          addHidden(`allocations[${idx}][sales_order_id]`, tr.querySelector('.ret-so-id').value);
          addHidden(`allocations[${idx}][sales_order_item_id]`, tr.querySelector('.ret-so-item-id').value);
          addHidden(`allocations[${idx}][sales_return_id]`, tr.querySelector('.ret-id').value);
          addHidden(`allocations[${idx}][priority_order]`, '1');
          addHidden(`allocations[${idx}][qty_allocated]`, tr.querySelector('.ret-qty').value);
          idx++;
        }
      });
    } else {
      document.querySelectorAll('#soTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.so-check');
        if (chk && chk.checked) {
          addHidden(`allocations[${idx}][sales_order_id]`, tr.querySelector('.so-id').value);
          addHidden(`allocations[${idx}][sales_order_item_id]`, tr.querySelector('.so-item-id').value);
          addHidden(`allocations[${idx}][priority_order]`, typeInput.value === 'TUNGGAL' ? '1' : tr.querySelector('.so-prio').value);
          addHidden(`allocations[${idx}][qty_allocated]`, tr.querySelector('.so-qty').value);
          idx++;
        }
      });
    }
  });

  syncMode();
})();
</script>
<?= $this->endSection() ?>
