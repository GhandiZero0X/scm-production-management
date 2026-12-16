<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$isEdit = $detail !== null;
$oldItems = $old['items'] ?? null;
$oldLevels = $old['levels'] ?? null;
$rowsForLevel = static function (int $levelNo) use ($oldItems, $detail): array {
    if (is_array($oldItems) && isset($oldItems[$levelNo]) && is_array($oldItems[$levelNo])) {
        return array_values($oldItems[$levelNo]);
    }
    if ($detail !== null) {
        foreach ($detail['levels'] as $level) {
            if ((int) $level['level_no'] === $levelNo) {
                return $level['items'];
            }
        }
    }
    return [['item_id' => '', 'qty_per_unit' => '']];
};
$overheadForLevel = static function (int $levelNo) use ($oldLevels, $detail): mixed {
    if (is_array($oldLevels) && isset($oldLevels[$levelNo]['overhead_utility_rate'])) {
        return $oldLevels[$levelNo]['overhead_utility_rate'];
    }
    if ($detail !== null) {
        foreach ($detail['levels'] as $level) {
            if ((int) $level['level_no'] === $levelNo) {
                return $level['overhead_utility_rate'];
            }
        }
    }
    return $levelNo === 4 ? 0 : '';
};
$componentOptions = static function (int $levelNo, mixed $selected) use ($components): string {
    $html = '<option value="">Pilih item</option>';
    foreach ($components as $component) {
        $allowed = $levelNo === 4 ? $component['item_type'] === 'QC_CONSUMABLE' : in_array($component['item_type'], ['RM', 'JASA'], true);
        if (! $allowed) {
            continue;
        }
        $cost = $component['active_standard_cost'] === null ? '' : (string) $component['active_standard_cost'];
        $html .= '<option value="' . esc((string) $component['id'], 'attr') . '" data-cost="' . esc($cost, 'attr') . '" data-unit="' . esc($component['unit_code'], 'attr') . '" data-type="' . esc($component['item_type'], 'attr') . '"' . ((int) $selected === (int) $component['id'] ? ' selected' : '') . '>'
            . esc($component['code'] . ' - ' . $component['name'] . ' (' . $component['item_type'] . ', ' . $component['unit_code'] . ')')
            . '</option>';
    }
    return $html;
};
?>
<div class="jfn-page-header"><div><a class="jfn-back-link" href="<?= site_url('production/bom') ?>">Kembali ke daftar</a><h1 class="jfn-h1"><?= $isEdit ? 'Ubah Master BOM' : 'Tambah Master BOM' ?></h1><p class="jfn-caption mt-1 mb-0">Versi dibuat otomatis. BOM aktif atau yang sudah dipakai PRO disimpan sebagai versi baru, snapshot lama tidak berubah.</p></div><div class="ppic-estimate-total"><span>Estimasi HPP per PCS</span><strong id="bomEstimateTotal">Rp 0</strong></div></div>
<?php if (! empty($errors)): ?><div class="jfn-alert jfn-alert-danger mb-3"><div><strong>Periksa lagi:</strong><ul class="mb-0"><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach; ?></ul></div></div><?php endif; ?>
<form method="post" action="<?= $isEdit ? site_url('production/bom/' . $detail['id'] . '/update') : site_url('production/bom') ?>" id="bomForm" data-jfn-lock-submit>
<?= csrf_field() ?>
<section class="jfn-info-card"><div class="ppic-form-grid">
<div class="ppic-span-2"><label class="form-label jfn-label" for="item_fg_id">Produk Barang Jadi <span class="jfn-required">*</span></label><select class="form-select" id="item_fg_id" name="item_fg_id" required><option value="">Pilih produk</option><?php foreach ($products as $product): $selected = (int) ($old['item_fg_id'] ?? ($detail['item_fg_id'] ?? 0)) === (int) $product['id']; ?><option value="<?= esc((string) $product['id']) ?>" <?= $selected ? 'selected' : '' ?>><?= esc($product['code'] . ' - ' . $product['name']) ?></option><?php endforeach; ?></select></div>
<div class="ppic-check"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= ($old['is_active'] ?? ($detail['is_active'] ?? true)) ? 'checked' : '' ?>><label class="form-check-label" for="is_active">Aktifkan versi BOM ini</label><p class="jfn-caption mb-0">Satu BOM aktif per produk. Versi aktif lain menjadi nonaktif.</p></div>
<div class="ppic-span-2"><label class="form-label jfn-label" for="notes">Keterangan</label><textarea class="form-control" id="notes" name="notes" rows="3" placeholder="Takaran bahan fisik sudah dilebihkan sebagai cadangan perbaikan QC."><?= esc((string) ($old['notes'] ?? ($detail['notes'] ?? ''))) ?></textarea></div>
<div>
  <label class="form-label jfn-label" for="simBatchQty">Simulasi Qty Batch (PCS)</label>
  <input class="form-control" id="simBatchQty" type="number" min="1" step="1" value="1000">
  <p class="jfn-caption mt-1 mb-0">Hanya simulasi tampilan; takaran tetap disimpan per 1 PCS.</p>
</div>
<div>
  <label class="form-label jfn-label">Estimasi HPP per Batch</label>
  <input class="form-control fw-bold" id="bomBatchEstimateTotal" value="Rp 0" readonly>
</div>
</div></section>
<?php foreach ($levelNames as $levelNo => $levelName): ?>
<section class="jfn-info-card mt-3 ppic-bom-level" data-level="<?= $levelNo ?>">
  <div class="jfn-card-header"><h2 class="jfn-h3">L<?= $levelNo ?> <?= esc($levelName) ?><?= $levelNo === 4 ? ' (WO-QC)' : '' ?></h2><span class="jfn-chip jfn-chip-green" data-level-total>Rp 0 / PCS</span></div>
  <p class="jfn-caption"><?= $levelNo === 4 ? 'Hanya bahan QC untuk kebutuhan inspeksi WO-QC.' : 'Bahan baku masuk kebutuhan SPBB. Jasa utilitas listrik, air, dan gas masuk HPP tanpa SPBB.' ?></p>
  <div class="ppic-overhead"><label class="form-label jfn-label" for="overhead_<?= $levelNo ?>">Tarif Overhead Utilitas Preset (Rp)</label><input class="form-control" id="overhead_<?= $levelNo ?>" name="levels[<?= $levelNo ?>][overhead_utility_rate]" type="number" min="0" step="0.01" value="<?= esc((string) $overheadForLevel($levelNo)) ?>" <?= $levelNo === 4 ? 'readonly' : '' ?>></div>
  <div class="ppic-bom-rows" data-rows>
  <?php foreach ($rowsForLevel($levelNo) as $index => $row): ?>
    <div class="ppic-bom-row" data-row>
      <div><label class="form-label jfn-label">Item</label><select class="form-select" name="items[<?= $levelNo ?>][<?= $index ?>][item_id]" data-item-select required><?= $componentOptions($levelNo, $row['item_id'] ?? '') ?></select></div>
      <div><label class="form-label jfn-label">Takaran per PCS</label><input class="form-control" name="items[<?= $levelNo ?>][<?= $index ?>][qty_per_unit]" data-qty type="number" min="0.0001" step="0.0001" inputmode="decimal" required value="<?= esc((string) ($row['qty_per_unit'] ?? '')) ?>"></div>
      <div><label class="form-label jfn-label">Satuan</label><input class="form-control" data-unit-display readonly value=""></div>
      <div><label class="form-label jfn-label">Subtotal</label><input class="form-control" data-subtotal readonly value="Rp 0"></div>
      <button class="btn-jfn-danger-outline" type="button" data-remove-row>Hapus Baris</button>
    </div>
  <?php endforeach; ?>
  </div>
  <button class="btn-jfn-secondary mt-2" type="button" data-add-row>Tambah Baris Item</button>
  <template data-row-template>
    <div class="ppic-bom-row" data-row>
      <div><label class="form-label jfn-label">Item</label><select class="form-select" data-item-select required><?= $componentOptions($levelNo, '') ?></select></div>
      <div><label class="form-label jfn-label">Takaran per PCS</label><input class="form-control" data-qty type="number" min="0.0001" step="0.0001" inputmode="decimal" required value=""></div>
      <div><label class="form-label jfn-label">Satuan</label><input class="form-control" data-unit-display readonly value=""></div>
      <div><label class="form-label jfn-label">Subtotal</label><input class="form-control" data-subtotal readonly value="Rp 0"></div>
      <button class="btn-jfn-danger-outline" type="button" data-remove-row>Hapus Baris</button>
    </div>
  </template>
</section>
<?php endforeach; ?>
<div class="ppic-form-actions mt-3"><a class="btn-jfn-secondary" href="<?= site_url('production/bom') ?>">Batal</a><button class="btn-jfn-primary" type="submit"><?= $isEdit ? 'Simpan Master BOM' : 'Buat Master BOM' ?></button></div>
</form>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/ppic.js') ?>"></script>
<script>
  (function () {
    const unitEl = document.getElementById('bomEstimateTotal');
    const qtyEl  = document.getElementById('simBatchQty');
    const outEl  = document.getElementById('bomBatchEstimateTotal');
    if (!unitEl || !qtyEl || !outEl) return;
    const parseRp = (txt) => {
      const cleaned = String(txt || '').replace(/[^0-9,.-]/g, '').replace(/\./g, '').replace(',', '.');
      const num = parseFloat(cleaned);
      return Number.isFinite(num) ? num : 0;
    };
    const updateBatch = () => {
      const unitVal = parseRp(unitEl.textContent);
      const qty = Math.max(1, parseFloat(qtyEl.value || '1000') || 1000);
      const total = unitVal * qty;
      outEl.value = 'Rp ' + total.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };
    qtyEl.addEventListener('input', updateBatch);
    new MutationObserver(updateBatch).observe(unitEl, { childList: true, characterData: true, subtree: true });
    setTimeout(updateBatch, 60);
  })();
</script>
<?= $this->endSection() ?>
