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
    <p class="jfn-caption mt-1 mb-0">Hanya bahan fisik (RM) sesuai BOM tahap WO terpilih yang dapat diajukan. Jasa utilitas tidak dapat diajukan.</p>
  </div>
  <span class="jfn-chip jfn-chip-amber">Pengecualian Wajib Alasan</span>
</div>

<?php if (! empty($errors)): ?>
  <div class="jfn-alert jfn-alert-danger mb-3"><div><strong>Periksa lagi:</strong><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div></div>
<?php endif; ?>

<?php if ($eligibleWos === []): ?>
  <div class="jfn-alert jfn-alert-warning mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong>Belum ada Work Order aktif.</strong> Request SPBB Lanjutan hanya bisa diajukan untuk WO yang berstatus Siap Dikerjakan, Sedang Dikerjakan, atau Rework.</span>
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
        <label class="form-label jfn-label" for="wo_id">Work Order (Status: Released / In Progress / Rework) <span class="jfn-required">*</span></label>
        <select class="form-select <?= $errWo !== null ? 'is-invalid' : '' ?>" id="wo_id" name="wo_id" required>
          <option value="">Pilih Work Order</option>
          <?php foreach ($eligibleWos as $wo): ?>
            <option value="<?= esc((string) $wo['id']) ?>"
              data-parent-id="<?= esc((string) ($wo['parent_spbb_id'] ?? '')) ?>"
              data-parent-no="<?= esc((string) ($wo['parent_spbb_number'] ?? 'Belum ada SPBB Awal')) ?>"
              data-items="<?= esc(json_encode($wo['rm_items'], JSON_HEX_APOS | JSON_HEX_QUOT)) ?>"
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
        <button type="submit" class="btn-jfn-primary">Kirim Request SPBB Lanjutan ke Gudang</button>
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

  const recalc = () => {
    let total = 0;
    tbody.querySelectorAll('tr[data-cost]').forEach(tr => {
      const cost = parseFloat(tr.dataset.cost || '0') || 0;
      const qty = parseFloat(tr.querySelector('.rm-qty')?.value || '0') || 0;
      const sub = cost * qty;
      total += sub;
      tr.querySelector('.rm-sub').textContent = 'Rp ' + sub.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    });
    estEl.textContent = 'Rp ' + total.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };

  const renderRows = () => {
    const opt = woSel.options[woSel.selectedIndex];
    if (!opt || !opt.value) {
      parentIdInp.value = '';
      parentDisp.value = '-';
      tbody.innerHTML = '<tr><td colspan="5" class="text-center jfn-caption">Pilih Work Order terlebih dahulu.</td></tr>';
      recalc();
      return;
    }
    parentIdInp.value = opt.dataset.parentId || '';
    parentDisp.value = opt.dataset.parentNo || 'Belum ada SPBB Awal';

    let items = [];
    try { items = JSON.parse(opt.dataset.items || '[]'); } catch (e) {}
    if (!items.length) {
      tbody.innerHTML = '<tr><td colspan="5" class="text-center jfn-caption">Tidak ada bahan fisik (RM) pada BOM WO ini.</td></tr>';
      recalc();
      return;
    }

    tbody.innerHTML = items.map((it, idx) => `
      <tr data-cost="${it.standard_cost_snapshot}">
        <td>
          <strong>${it.item_code}</strong> - ${it.item_name}
          <input type="hidden" name="items[${idx}][item_id]" value="${it.item_id}">
        </td>
        <td>${it.unit_code}</td>
        <td class="jfn-num">Rp ${parseFloat(it.standard_cost_snapshot).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
        <td style="width:150px;"><input type="number" min="0" step="0.0001" class="form-control form-control-sm text-end rm-qty" name="items[${idx}][qty_required]" value="0"></td>
        <td class="jfn-num fw-semibold rm-sub">Rp 0,00</td>
      </tr>
    `).join('');

    tbody.querySelectorAll('.rm-qty').forEach(inp => inp.addEventListener('input', recalc));
    recalc();
  };

  woSel.addEventListener('change', renderRows);
  renderRows();
})();
</script>
<?= $this->endSection() ?>
