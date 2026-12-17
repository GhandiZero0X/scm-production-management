<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $selWoId = (int) ($old['wo_id'] ?? $selectedWoId ?? 0); ?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/spbb-requests') ?>">Kembali ke Daftar Request SPBB Lanjutan</a>
    <h1 class="jfn-h1">Ajukan Request SPBB Lanjutan</h1>
    <p class="jfn-caption mt-1 mb-0">Hanya bahan fisik (RM) WO produksi L1-L3 yang dapat diajukan Production. WO-QC tidak diajukan lewat form ini, jasa utilitas juga tidak dapat diajukan.</p>
  </div>
  <span class="jfn-chip jfn-chip-amber">Pengecualian Wajib Alasan</span>
</div>

<?php if (! empty($errors)): ?>
  <div class="jfn-alert jfn-alert-danger mb-3"><div><strong>Periksa lagi:</strong><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div></div>
<?php endif; ?>

<?php if ($eligibleWos === []): ?>
  <div class="jfn-alert jfn-alert-warning mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong>Belum ada Work Order aktif.</strong> Request SPBB Lanjutan hanya bisa diajukan untuk WO L1-L3 yang sedang dikerjakan (<em>Sedang Dikerjakan</em> atau <em>Rework</em>) dan sudah memiliki SPBB Awal.</span>
    <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/work-orders') ?>">Buka Daftar Work Order</a>
  </div>
<?php endif; ?>

<?php
$errWo = null;
$errNotes = null;
foreach ($errors ?? [] as $errMsg) {
    $low = strtolower((string) $errMsg);
    if ($errWo === null && str_contains($low, 'work order')) {
        $errWo = (string) $errMsg;
    } elseif ($errNotes === null && (str_contains($low, 'alasan') || str_contains($low, 'catatan'))) {
        $errNotes = (string) $errMsg;
    }
}
?>

<form method="post" action="<?= site_url('production/spbb-requests') ?>" id="spbbLjtForm" class="js-confirm-form" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit data-confirm-title="Kirim Request SPBB Lanjutan?" data-confirm-msg="Permintaan bahan tambahan ini akan dikirim ke Gudang dan memberi notifikasi ke PPIC Manager." data-confirm-ok="Ya, Kirim Request" data-confirm-variant="primary">
  <?= csrf_field() ?>
  <input type="hidden" name="parent_spbb_id" id="parentSpbbIdInput" value="">

  <section class="jfn-info-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">1. Pilih Work Order Aktif &amp; Acuan SPBB Awal</h2></div>
    <div class="row g-3">
      <div class="col-md-8">
        <label class="form-label jfn-label" for="wo_id">Work Order L1-L3 (Status: Sedang Dikerjakan / Rework) <span class="jfn-required">*</span></label>
        <select class="form-select <?= $errWo !== null ? 'is-invalid' : '' ?>" id="wo_id" name="wo_id" required>
          <option value="">Pilih Work Order</option>
          <?php if ($selWoId > 0 && ! in_array($selWoId, array_map(static fn (array $wo): int => (int) $wo['id'], $eligibleWos), true)): ?><option value="<?= $selWoId ?>" data-parent-id="<?= esc((string) ($old['parent_spbb_id'] ?? ''), 'attr') ?>" data-parent-no="" data-items="[]" selected>Work Order terpilih #<?= $selWoId ?> (tidak tersedia)</option><?php endif; ?>
          <?php foreach ($eligibleWos as $wo): ?>
            <option value="<?= esc((string) $wo['id']) ?>"
              data-parent-id="<?= esc((string) ($wo['parent_spbb_id'] ?? '')) ?>"
              data-parent-no="<?= esc((string) ($wo['parent_spbb_number'] ?? 'Belum ada SPBB Awal')) ?>"
              data-items="<?= esc(json_encode($wo['rm_items'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), 'attr') ?>"
              <?= $selWoId === (int) $wo['id'] ? 'selected' : '' ?>>
              <?= esc($wo['wo_number'] . ' (' . $wo['status'] . ') - ' . $wo['pro_number'] . ' - ' . $wo['item_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if ($errWo !== null): ?><div class="invalid-feedback d-block"><?= esc($errWo) ?></div><?php endif; ?>
      </div>
      <div class="col-md-4">
        <label class="form-label jfn-label">Acuan SPBB Awal</label>
        <input class="form-control fw-semibold" id="parentSpbbDisplay" value="-" readonly>
      </div>
    </div>
  </section>

  <section class="jfn-info-card mb-3">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">2. Rincian Bahan Fisik (RM) Tambahan &amp; Alasan</h2>
    </div>
    <div class="jfn-table-wrap mb-3">
      <table class="jfn-table" id="rmItemsTable">
        <thead><tr><th>Bahan Fisik (BOM)</th><th>Satuan</th><th class="jfn-num">Harga Std</th><th class="jfn-num">Qty Tambahan</th><th class="jfn-num">Tambahan HPP</th></tr></thead>
        <tbody id="rmItemsBody">
          <tr><td colspan="5" class="text-center jfn-caption">Pilih Work Order terlebih dahulu untuk memuat daftar bahan fisik (RM).</td></tr>
        </tbody>
      </table>
    </div>

    <div class="mb-3">
      <label class="form-label jfn-label" for="request_notes">Alasan Kenapa Bahan yang Sudah Dilebihkan Habis <span class="jfn-required">*</span></label>
      <textarea class="form-control <?= $errNotes !== null ? 'is-invalid' : '' ?>" id="request_notes" name="request_notes" rows="3" maxlength="500" required placeholder="Contoh: Bahan cadangan bumbu sudah habis terpakai saat perbaikan ke-2 (Rework)."><?= esc((string) ($old['request_notes'] ?? '')) ?></textarea>
      <?php if ($errNotes !== null): ?><div class="invalid-feedback d-block"><?= esc($errNotes) ?></div><?php endif; ?>
    </div>

    <div class="d-flex justify-content-between align-items-center">
      <div>Estimasi Tambahan HPP: <strong id="estAddHpp">Rp 0,00</strong></div>
      <div class="d-flex gap-2">
        <a class="btn-jfn-secondary" href="<?= site_url('production/spbb-requests') ?>">Batal</a>
        <button type="submit" class="btn-jfn-primary" <?= $eligibleWos === [] ? 'disabled' : '' ?>>Kirim Request SPBB Lanjutan ke Gudang</button>
      </div>
    </div>
  </section>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  const woSel = document.getElementById('wo_id');
  const parentIdInp = document.getElementById('parentSpbbIdInput');
  const parentDisp = document.getElementById('parentSpbbDisplay');
  const tbody = document.getElementById('rmItemsBody');
  const estEl = document.getElementById('estAddHpp');
  const oldWoId = <?= (int) ($old['wo_id'] ?? 0) ?>;
  const oldQtyByItem = <?= json_encode(array_reduce(is_array($old['items'] ?? null) ? $old['items'] : [], static function (array $carry, mixed $item): array { if (is_array($item) && ! empty($item['item_id'])) { $carry[(string) (int) $item['item_id']] = (string) ($item['qty_required'] ?? '0'); } return $carry; }, []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

  const recalc = () => {
    let total = 0;
    tbody.querySelectorAll('tr[data-cost]').forEach(tr => {
      const cost = parseFloat(tr.dataset.cost || '0') || 0;
      const qtyEl = tr.querySelector('.rm-qty');
      const qty = parseFloat(qtyEl?.value || '0') || 0;
      const invalid = qty < 0 || qty > 99999999;
      qtyEl?.classList.toggle('is-invalid', invalid);
      const sub = !invalid ? cost * qty : 0;
      total += sub;
      tr.querySelector('.rm-sub').textContent = 'Rp ' + sub.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    });
    estEl.textContent = 'Rp ' + total.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };

  const emptyRow = (text) => {
    const tr = document.createElement('tr');
    const td = document.createElement('td');
    td.colSpan = 5;
    td.className = 'text-center jfn-caption';
    td.textContent = text;
    tr.appendChild(td);
    tbody.replaceChildren(tr);
  };

  const renderRows = () => {
    const opt = woSel.options[woSel.selectedIndex];
    if (!opt || !opt.value) {
      parentIdInp.value = '';
      parentDisp.value = '-';
      emptyRow('Pilih Work Order terlebih dahulu.');
      recalc();
      return;
    }
    parentIdInp.value = opt.dataset.parentId || '';
    parentDisp.value = opt.dataset.parentNo || 'Belum ada SPBB Awal';

    let items = [];
    try { items = JSON.parse(opt.dataset.items || '[]'); } catch (e) {}
    if (!Array.isArray(items) || !items.length) {
      emptyRow('Tidak ada bahan fisik (RM) pada BOM WO ini.');
      recalc();
      return;
    }

    const rows = items.map((it, idx) => {
      const tr = document.createElement('tr');
      tr.dataset.cost = String(parseFloat(it.standard_cost_snapshot || '0') || 0);

      const itemTd = document.createElement('td');
      const strong = document.createElement('strong');
      strong.textContent = String(it.item_code || '');
      const hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = 'items[' + idx + '][item_id]';
      hidden.value = String(it.item_id || '');
      itemTd.append(strong, document.createTextNode(' - ' + String(it.item_name || '')), hidden);

      const unitTd = document.createElement('td');
      unitTd.textContent = String(it.unit_code || '');

      const costTd = document.createElement('td');
      costTd.className = 'jfn-num';
      costTd.textContent = 'Rp ' + (parseFloat(it.standard_cost_snapshot || '0') || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

      const qtyTd = document.createElement('td');
      qtyTd.style.width = '150px';
      const unitCode = String(it.unit_code || '').trim().toUpperCase();
      const isIntUnit = ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'].includes(unitCode);
      const qty = document.createElement('input');
      qty.type = 'number';
      qty.min = '0';
      qty.max = '99999999';
      qty.step = isIntUnit ? '1' : '0.0001';
      qty.inputMode = isIntUnit ? 'numeric' : 'decimal';
      if (isIntUnit) {
        qty.setAttribute('data-jfn-int', '1');
      }
      qty.className = 'form-control form-control-sm text-end rm-qty';
      qty.name = 'items[' + idx + '][qty_required]';
      qty.value = String(opt.value) === String(oldWoId) ? (oldQtyByItem[String(it.item_id || '')] ?? '0') : '0';
      qty.addEventListener('input', recalc);
      qtyTd.appendChild(qty);

      const subTd = document.createElement('td');
      subTd.className = 'jfn-num fw-semibold rm-sub';
      subTd.textContent = 'Rp 0,00';

      tr.append(itemTd, unitTd, costTd, qtyTd, subTd);
      return tr;
    });
    tbody.replaceChildren(...rows);
    recalc();
  };

  woSel.addEventListener('change', renderRows);
  renderRows();

  const notesEl = document.getElementById('request_notes');
  notesEl?.addEventListener('blur', () => {
    notesEl.classList.toggle('is-invalid', notesEl.value.trim() === '');
  });
  notesEl?.addEventListener('input', () => {
    if (notesEl.value.trim() !== '') notesEl.classList.remove('is-invalid');
  });
})();
</script>
<?= $this->endSection() ?>
