<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$isEdit = $detail !== null;
$oldItems = $old['items'] ?? null;
$oldLevels = $old['levels'] ?? null;
$rowsForLevel = static function (int $levelNo) use ($oldItems, $detail): array {
    if (is_array($oldItems) && isset($oldItems[$levelNo]) && is_array($oldItems[$levelNo])) {
        $rows = array_values($oldItems[$levelNo]);
        return $rows === [] ? [['item_id' => '', 'qty_per_unit' => '']] : $rows;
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
    $selectedFound = (int) $selected <= 0;
    foreach ($components as $component) {
        $allowed = $levelNo === 4 ? $component['item_type'] === 'QC_CONSUMABLE' : in_array($component['item_type'], ['RM', 'JASA'], true);
        if (! $allowed) {
            continue;
        }
        if ((int) $selected === (int) $component['id']) {
            $selectedFound = true;
        }
        $cost = $component['active_standard_cost'] === null ? '' : (string) $component['active_standard_cost'];
        $html .= '<option value="' . esc((string) $component['id'], 'attr') . '" data-cost="' . esc($cost, 'attr') . '" data-unit="' . esc($component['unit_code'], 'attr') . '" data-type="' . esc($component['item_type'], 'attr') . '"' . ((int) $selected === (int) $component['id'] ? ' selected' : '') . '>'
            . esc($component['code'] . ' - ' . $component['name'] . ' (' . $component['item_type'] . ', ' . $component['unit_code'] . ')')
            . '</option>';
    }
    if (! $selectedFound) {
        $html .= '<option value="' . esc((string) (int) $selected, 'attr') . '" data-cost="" data-unit="" data-type="" selected>Item terpilih #' . esc((string) (int) $selected) . ' (tidak tersedia)</option>';
    }
    return $html;
};
$l4Items = [];
$l4Total = 0.0;
if ($detail !== null) {
    foreach (($detail['levels'] ?? []) as $level) {
        if ((int) ($level['level_no'] ?? 0) === 4) {
            $l4Items = $level['items'] ?? [];
            $l4Total = (float) ($level['estimated_cost_per_unit'] ?? 0);
        }
    }
}
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/bom') ?>">Kembali ke Daftar Master BOM</a>
    <h1 class="jfn-h1"><?= $isEdit ? 'Ubah Master BOM' : 'Tambah Master BOM' ?></h1>
    <p class="jfn-caption mt-1 mb-0">Susun resep produksi secara bertahap. BOM aktif atau yang sudah dipakai PRO otomatis disimpan sebagai versi baru.</p>
  </div>
  <span class="jfn-chip jfn-chip-amber">Khusus PPIC Manager</span>
</div>

<?php if (! empty($errors)): ?>
  <div class="jfn-alert jfn-alert-danger mb-3">
    <div><strong>Periksa lagi:</strong><ul class="mb-0"><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach; ?></ul></div>
  </div>
<?php endif; ?>

<!-- Wizard Stepper 5 Tahap -->
<div class="ppic-wizard-steps ppic-wizard-steps--5" id="bomWizardNav" role="tablist">
  <button type="button" class="ppic-wizard-step is-active" data-step-target="0">
    <span class="ppic-step-num">1</span>
    <span class="ppic-step-meta"><div class="ppic-step-title">Produk &amp; Batch</div><div class="ppic-step-sub">Info dasar BOM</div></span>
  </button>
  <?php foreach ($levelNames as $levelNo => $levelName): ?>
    <button type="button" class="ppic-wizard-step" data-step-target="<?= (int) $levelNo ?>">
      <span class="ppic-step-num">
        <?php if ((int) $levelNo === 4): ?>
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        <?php else: ?>
          <?= (int) $levelNo + 1 ?>
        <?php endif; ?>
      </span>
      <span class="ppic-step-meta">
        <div class="ppic-step-title">L<?= (int) $levelNo ?> <?= esc($levelName) ?></div>
        <div class="ppic-step-sub"><?= (int) $levelNo === 4 ? 'Read-only • Diisi QC' : ((int) $levelNo === 3 ? 'Bahan, jasa &amp; kirim QC' : 'Bahan fisik &amp; jasa') ?></div>
      </span>
    </button>
  <?php endforeach; ?>
</div>

<form method="post" action="<?= $isEdit ? site_url('production/bom/' . $detail['id'] . '/update') : site_url('production/bom') ?>" id="bomForm" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit>
  <?= csrf_field() ?>
  <input type="hidden" name="levels[4][overhead_utility_rate]" value="0">
  <?php if ($isEdit): ?><input type="hidden" name="preserve_level_4" value="1"><?php endif; ?>
  <div class="row g-3">
    <!-- Kolom Kiri: Panel Tahapan -->
    <div class="col-12 col-xl-8">
      <!-- Tahap 1: Info Produk & Batch -->
      <section class="jfn-card ppic-wizard-panel" data-step-panel="0">
        <div class="jfn-card-header">
          <div>
            <h2 class="jfn-h3">Tahap 1: Informasi Produk Jadi &amp; Mode Takaran Batch</h2>
          </div>
          <span class="jfn-chip jfn-chip-gold">Langkah 1 / 5</span>
        </div>

        <div class="row g-3">
          <div class="col-12 col-md-5">
            <label class="form-label jfn-label" for="item_fg_id">Produk Barang Jadi (FG) <span class="jfn-required">*</span></label>
            <select class="form-select" id="item_fg_id" name="item_fg_id" required>
              <option value="">Pilih produk</option>
              <?php $selectedFgId = (int) ($old['item_fg_id'] ?? ($detail['item_fg_id'] ?? 0)); if ($selectedFgId > 0 && ! in_array($selectedFgId, array_map(static fn (array $product): int => (int) $product['id'], $products), true)): ?><option value="<?= $selectedFgId ?>" selected>Produk terpilih #<?= $selectedFgId ?> (tidak tersedia)</option><?php endif; ?>
              <?php foreach ($products as $product): $selected = (int) ($old['item_fg_id'] ?? ($detail['item_fg_id'] ?? 0)) === (int) $product['id']; ?>
                <option value="<?= esc((string) $product['id']) ?>" <?= $selected ? 'selected' : '' ?>><?= esc($product['code'] . ' - ' . $product['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label jfn-label" for="qty_input_mode">Mode Input Takaran</label>
            <?php $curMode = (string) ($old['qty_input_mode'] ?? 'pcs'); ?>
            <div class="d3-segmented <?= $curMode === 'batch' ? 'is-batch' : '' ?>" data-d3-segmented role="group" aria-label="Mode Input Takaran">
              <button type="button" data-mode="pcs" class="<?= $curMode === 'pcs' ? 'is-active' : '' ?>">Per 1 PCS</button>
              <button type="button" data-mode="batch" class="<?= $curMode === 'batch' ? 'is-active' : '' ?>">Per Batch</button>
            </div>
            <select class="form-select visually-hidden" id="qty_input_mode" name="qty_input_mode" aria-hidden="true" tabindex="-1">
              <option value="pcs" <?= $curMode === 'pcs' ? 'selected' : '' ?>>Per 1 PCS (Satuan Unit)</option>
              <option value="batch" <?= $curMode === 'batch' ? 'selected' : '' ?>>Per Batch (Otomatis dibagi Qty Batch)</option>
            </select>
            <div class="d3-batch-stack" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
          </div>
          <div class="col-12 col-md-3">
            <label class="form-label jfn-label" for="simBatchQty">Qty Batch (PCS)</label>
            <input class="form-control" id="simBatchQty" name="batch_qty" type="number" min="1" step="1" inputmode="numeric" data-jfn-int="1" value="<?= esc((string) ($old['batch_qty'] ?? '1000')) ?>">
          </div>
          <div class="col-12">
            <input type="hidden" name="is_active" value="0">
            <div class="jfn-alert jfn-alert-info mb-0">
              <span><strong>Alur Persetujuan QC:</strong> Setelah disimpan (buat baru maupun ubah BOM), versi BOM ini otomatis berstatus <strong>Menunggu QC</strong> dan notifikasi dikirim ke QC Inspector untuk mengisi/memverifikasi Level 4 (WO-QC).</span>
            </div>
          </div>
          <div class="col-12">
            <label class="form-label jfn-label" for="notes">Catatan Resep / Keterangan Cadangan QC</label>
            <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="500" placeholder="Contoh: Takaran bahan fisik sudah dilebihkan sebagai cadangan perbaikan QC (Rework)."><?= esc((string) ($old['notes'] ?? ($detail['notes'] ?? ''))) ?></textarea>
          </div>
        </div>

        <div class="jfn-card-footer d-flex justify-content-between mt-3">
          <a class="btn-jfn-secondary" href="<?= site_url('production/bom') ?>">Batal</a>
          <button type="button" class="btn-jfn-primary" data-step-next>Lanjut ke L1 Penggorengan &rarr;</button>
        </div>
      </section>

      <!-- Tahap 2-4: L1..L3 (L4 WO-QC diisi oleh QC Inspector melalui menu Kebutuhan WO-QC / API-29) -->
      <?php foreach ($levelNames as $levelNo => $levelName): ?>
        <?php if ((int) $levelNo === 4) continue; ?>
        <?php $stepIdx = (int) $levelNo; $isLast = $stepIdx === 3; ?>
        <section class="jfn-card ppic-bom-level ppic-wizard-panel d3-recipe-lab d-none <?= (int) $levelNo === 1 ? 'is-frying' : '' ?>" data-level="<?= $levelNo ?>" data-step-panel="<?= $stepIdx ?>">
          <div class="jfn-card-header">
            <div>
              <h2 class="jfn-h3">Tahap <?= $stepIdx + 1 ?>: L<?= $levelNo ?> <?= esc($levelName) ?></h2>
            </div>
            <span class="jfn-chip jfn-chip-green" data-level-total>Rp 0 / PCS</span>
          </div>

          <input type="hidden" name="levels[<?= $levelNo ?>][overhead_utility_rate]" data-overhead-rate value="0">
          <div class="d-flex justify-content-end align-items-center gap-2 flex-wrap mb-3">
            <div class="input-group input-group-sm" style="max-width: 245px;" title="Bantu tambah persentase cadangan Rework ke bahan baku (RM) di tahap ini">
              <span class="input-group-text">Cadangan</span>
              <input type="number" class="form-control text-end" min="1" max="100" step="1" value="10" data-reserve-pct>
              <span class="input-group-text">%</span>
              <button type="button" class="btn btn-outline-warning fw-semibold" data-apply-reserve>Tambah ke RM</button>
            </div>
            <button class="btn-jfn-secondary" type="button" data-add-row>+ Tambah Baris Item</button>
          </div>

          <div class="jfn-table-wrap">
            <table class="jfn-table">
              <thead>
                <tr>
                  <th style="min-width: 190px;">Item &amp; Jenis</th>
                  <th style="width: 125px;" data-qty-col-header>Takaran Resep / PCS</th>
                  <th style="width: 92px;">Cadangan (%)</th>
                  <th style="width: 72px;">Satuan</th>
                  <th style="width: 125px;">Subtotal / PCS</th>
                  <th style="width: 68px;" class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody data-rows>
                <?php foreach ($rowsForLevel($levelNo) as $index => $row): ?>
                  <tr data-row>
                    <td>
                      <select class="form-select form-select-sm" name="items[<?= $levelNo ?>][<?= $index ?>][item_id]" data-item-select required>
                        <?= $componentOptions($levelNo, $row['item_id'] ?? '') ?>
                      </select>
                    </td>
                    <td>
                      <?php $qtyRaw = (string) ($row['qty_per_unit'] ?? ''); $qtyDisp = ($qtyRaw !== '' && is_numeric($qtyRaw) && str_contains($qtyRaw, '.')) ? rtrim(rtrim($qtyRaw, '0'), '.') : $qtyRaw; ?>
                      <input class="form-control form-control-sm text-end" name="items[<?= $levelNo ?>][<?= $index ?>][qty_per_unit]" data-qty type="number" min="0.0001" step="0.0001" inputmode="decimal" required value="<?= esc($qtyDisp) ?>" placeholder="0">
                    </td>
                    <td>
                      <?php $resRaw = (string) ($row['reserve_pct'] ?? '0'); $resDisp = ($resRaw !== '' && is_numeric($resRaw) && str_contains($resRaw, '.')) ? rtrim(rtrim($resRaw, '0'), '.') : $resRaw; ?>
                      <input class="form-control form-control-sm text-end" name="items[<?= $levelNo ?>][<?= $index ?>][reserve_pct]" data-reserve type="number" min="0" max="100" step="0.01" inputmode="decimal" value="<?= esc($resDisp ?: '0') ?>" placeholder="0">
                    </td>
                    <td><input class="form-control form-control-sm text-center px-1" data-unit-display readonly value=""></td>
                    <td><input class="form-control form-control-sm text-end fw-semibold" data-subtotal readonly value="Rp 0"></td>
                    <td class="text-end">
                      <button class="btn-jfn-danger-outline btn-jfn-sm" type="button" data-remove-row title="Hapus Baris">Hapus</button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <template data-row-template>
            <tr data-row>
              <td><select class="form-select form-select-sm" data-item-select required><?= $componentOptions($levelNo, '') ?></select></td>
              <td><input class="form-control form-control-sm text-end" data-qty type="number" min="0.0001" step="0.0001" inputmode="decimal" required value="" placeholder="0.00"></td>
              <td><input class="form-control form-control-sm text-end" data-reserve type="number" min="0" max="100" step="0.01" inputmode="decimal" value="0" placeholder="0"></td>
              <td><input class="form-control form-control-sm text-center px-1" data-unit-display readonly value=""></td>
              <td><input class="form-control form-control-sm text-end fw-semibold" data-subtotal readonly value="Rp 0"></td>
              <td class="text-end"><button class="btn-jfn-danger-outline btn-jfn-sm" type="button" data-remove-row title="Hapus Baris">Hapus</button></td>
            </tr>
          </template>

          <?php if ($isLast): ?>
            <div class="p-3 rounded-3 border bg-light mt-3" id="bomPreSubmitSummary">
              <div class="fw-semibold small mb-2">Ringkasan Sebelum Simpan Master BOM</div>
              <div class="row g-2 small">
                <div class="col-12 col-md-5"><span class="jfn-caption">Produk FG:</span><div class="fw-semibold" id="preSubFg">Belum dipilih</div></div>
                <div class="col-12 col-md-4"><span class="jfn-caption">Komponen Terisi:</span><div class="fw-semibold" id="preSubCounts">L1: 0 | L2: 0 | L3: 0 | L4: <?= count($l4Items) ?> item</div></div>
                <div class="col-12 col-md-3"><span class="jfn-caption">Estimasi HPP/PCS:</span><div class="fw-bold text-dark" id="preSubHpp">Rp 0,00</div></div>
              </div>
            </div>
          <?php endif; ?>

          <div class="jfn-card-footer d-flex justify-content-between mt-3">
            <button type="button" class="btn-jfn-secondary" data-step-prev>&larr; Sebelumnya</button>
            <?php if ($isLast): ?>
              <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn-jfn-secondary" data-step-next>Lihat L4 WO-QC</button>
                <button class="btn-jfn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan &amp; Kirim ke QC' : 'Simpan &amp; Kirim ke QC Inspector' ?></button>
              </div>
            <?php else: ?>
              <button type="button" class="btn-jfn-primary" data-step-next>Lanjut ke Tahap Berikutnya &rarr;</button>
            <?php endif; ?>
          </div>
        </section>
      <?php endforeach; ?>

      <!-- Tahap 5: L4 Inspeksi Mutu (WO-QC) — Read-Only Terkunci untuk PPIC -->
      <section class="jfn-card ppic-wizard-panel d-none" data-step-panel="4">
        <div class="jfn-card-header">
          <div>
            <h2 class="jfn-h3 d-flex align-items-center gap-2">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              <span>Tahap 5: L4 Inspeksi Mutu (WO-QC)</span>
            </h2>
          </div>
          <div class="d-flex align-items-center gap-2">
            <span class="jfn-chip jfn-chip-gray">Read-Only • Diisi QC Inspector</span>
            <span class="jfn-chip jfn-chip-gold">Langkah 5 / 5</span>
          </div>
        </div>

        <div class="jfn-alert jfn-alert-info mb-3">
          <span>
            <?= $isEdit
                ? 'Kebutuhan consumable Level 4 (WO-QC) tetap dipertahankan dari versi sebelumnya. Setelah Anda menyimpan perubahan BOM ini, status menjadi <strong>Menunggu QC</strong> dan notifikasi dikirim ke QC Inspector untuk meninjau &amp; mengaktifkan kembali.'
                : 'Kebutuhan consumable pengujian mutu Level 4 (WO-QC) diisi oleh <strong>QC Inspector</strong> setelah Master BOM ini disimpan. Notifikasi otomatis dikirim ke QC Inspector.' ?>
          </span>
        </div>

        <div class="jfn-table-wrap mb-3">
          <table class="jfn-table">
            <thead>
              <tr>
                <th>Item Consumable QC</th>
                <th class="jfn-num">Takaran / PCS</th>
                <th class="jfn-num">Harga Standar</th>
                <th class="jfn-num">Subtotal / PCS</th>
              </tr>
            </thead>
            <tbody>
            <?php if ($l4Items === []): ?>
              <tr>
                <td colspan="4" class="text-center py-3 jfn-caption">Belum ada item L4 (menunggu diisi oleh QC Inspector setelah BOM disimpan).</td>
              </tr>
            <?php else: ?>
              <?php foreach ($l4Items as $l4): ?>
                <tr>
                  <td><strong><?= esc($l4['item_code'] ?? '') ?></strong><br><span class="jfn-caption"><?= esc($l4['item_name'] ?? '') ?></span></td>
                  <td class="jfn-num"><?= esc(rtrim(rtrim(number_format((float) ($l4['qty_per_unit'] ?? 0), 4, ',', '.'), '0'), ',')) ?> <?= esc($l4['unit_code'] ?? '') ?></td>
                  <td class="jfn-num"><?= ($l4['active_standard_cost'] ?? null) === null ? '-' : 'Rp ' . esc(number_format((float) $l4['active_standard_cost'], 2, ',', '.')) ?></td>
                  <td class="jfn-num fw-semibold"><?= ($l4['subtotal_per_unit'] ?? null) === null ? '-' : 'Rp ' . esc(number_format((float) $l4['subtotal_per_unit'], 2, ',', '.')) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
          </table>
        </div>

        <div class="jfn-card-footer d-flex justify-content-between mt-3">
          <button type="button" class="btn-jfn-secondary" data-step-prev>&larr; Kembali ke L3 Pengemasan</button>
          <button class="btn-jfn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan &amp; Kirim ke QC' : 'Simpan &amp; Kirim ke QC Inspector' ?></button>
        </div>
      </section>
    </div>

    <!-- Kolom Kanan: Ringkasan HPP Live Sticky -->
    <div class="col-12 col-xl-4">
      <section class="jfn-card ppic-sticky-summary">
        <div class="jfn-card-header">
          <h2 class="jfn-h3">Ringkasan Estimasi HPP</h2>
          <span class="jfn-chip jfn-chip-gold">Live</span>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">L1 Penggorengan</span>
          <strong class="small" data-summary-level="1">Rp 0 / PCS</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">L2 Pembumbuan</span>
          <strong class="small" data-summary-level="2">Rp 0 / PCS</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">L3 Pengemasan</span>
          <strong class="small" data-summary-level="3">Rp 0 / PCS</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">L4 WO-QC</span>
          <strong class="small" data-summary-level="4" data-l4-total="<?= esc((string) $l4Total, 'attr') ?>" data-l4-count="<?= count($l4Items) ?>"><?= $l4Items === [] ? 'Diisi QC Inspector (API-29)' : 'Rp ' . esc(number_format($l4Total, 2, ',', '.')) . ' / PCS (' . count($l4Items) . ' item, dipertahankan)' ?></strong>
        </div>
        <div class="d-flex justify-content-between align-items-center pt-3 pb-2">
          <span class="fw-semibold">Estimasi HPP / PCS</span>
          <strong class="fs-5 text-dark" id="bomEstimateTotal">Rp 0,00</strong>
        </div>
        <div class="d3-hpp-duel" aria-label="Perbandingan HPP resep murni dan plafon HPP">
          <div class="d3-hpp-duel__row"><span>HPP Resep Murni</span><span class="d3-hpp-duel__track"><span class="d3-hpp-duel__fill d3-hpp-duel__fill--recipe d-block" data-hpp-recipe-bar style="--fill: 0%"></span></span><strong data-hpp-recipe-text>Rp 0,00</strong></div>
          <div class="d3-hpp-duel__row"><span>Plafon HPP</span><span class="d3-hpp-duel__track"><span class="d3-hpp-duel__fill d3-hpp-duel__fill--plafon d-block" data-hpp-plafon-bar style="--fill: 0%"></span></span><strong data-hpp-plafon-text>Rp 0,00</strong></div>
        </div>
        <div class="p-2 rounded-3 bg-light border d-flex justify-content-between align-items-center mt-3">
          <span class="jfn-caption">Total per Batch (<span id="simBatchLabel">1.000</span> pcs)</span>
          <input class="form-control-plaintext text-end fw-bold p-0 w-auto" id="bomBatchEstimateTotal" value="Rp 0,00" readonly>
        </div>
        <p class="jfn-caption mt-3 mb-0">
          Takaran bahan baku fisik di Master BOM sudah dilebihkan sebagai cadangan perbaikan (Rework) agar tidak perlu SPBB lanjutan.
        </p>
      </section>
    </div>
  </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/ppic.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/ppic.js') ?: '1') ?>"></script>
<script>
  (function () {
    const form = document.getElementById('bomForm');
    const stepBtns = Array.from(document.querySelectorAll('[data-step-target]'));
    const panels = Array.from(document.querySelectorAll('[data-step-panel]'));
    let activeStep = 0;
    const isEditMode = <?= $isEdit ? 'true' : 'false' ?>;
    let maxUnlockedStep = isEditMode ? Math.max(0, panels.length - 1) : 0;

    const notifyStepBlocked = (msg, targetEl) => {
      if (targetEl) {
        targetEl.classList.add('is-invalid');
        targetEl.focus({ preventScroll: true });
        targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
      if (window.JfnERP && typeof window.JfnERP.toast === 'function') {
        window.JfnERP.toast(msg, 'warning');
      }
    };

    const validateStep = (stepIdx) => {
      const panel = panels.find((p) => parseInt(p.getAttribute('data-step-panel') || '0', 10) === stepIdx);
      if (!panel) return true;
      if (stepIdx === 0) {
        const fgSel = document.getElementById('item_fg_id');
        if (fgSel && !fgSel.value) {
          notifyStepBlocked('Pilih Produk Barang Jadi (FG) terlebih dahulu sebelum lanjut.', fgSel);
          return false;
        }
        fgSel?.classList.remove('is-invalid');
        return true;
      }
      const rows = Array.from(panel.querySelectorAll('[data-row]'));
      if (rows.length === 0) {
        notifyStepBlocked('Tambahkan minimal 1 komponen item pada tahap ini.', panel.querySelector('[data-add-row]'));
        return false;
      }
      for (const row of rows) {
        const sel = row.querySelector('[data-item-select]');
        const qty = row.querySelector('[data-qty]');
        if (sel && !sel.value) {
          notifyStepBlocked('Pilih item komponen pada setiap baris sebelum lanjut.', sel);
          return false;
        }
        sel?.classList.remove('is-invalid');
        const val = parseFloat(qty?.value || '0');
        if (!qty || !Number.isFinite(val) || val <= 0) {
          notifyStepBlocked('Isi takaran / PCS lebih dari 0 pada setiap baris.', qty);
          return false;
        }
        qty.classList.remove('is-invalid');
      }
      return true;
    };

    const showStep = (idx) => {
      const target = Math.max(0, Math.min(panels.length - 1, idx));
      if (target > activeStep) {
        if (!isEditMode && target > maxUnlockedStep + 1) {
          notifyStepBlocked('Selesaikan tahap sebelumnya terlebih dahulu.');
          return;
        }
        for (let s = activeStep; s < target; s++) {
          if (!validateStep(s)) return;
        }
      }
      activeStep = target;
      maxUnlockedStep = Math.max(maxUnlockedStep, activeStep);
      panels.forEach((p) => {
        const s = parseInt(p.getAttribute('data-step-panel') || '0', 10);
        p.classList.toggle('d-none', s !== activeStep);
      });
      stepBtns.forEach((b) => {
        const s = parseInt(b.getAttribute('data-step-target') || '0', 10);
        b.classList.toggle('is-active', s === activeStep);
        b.classList.toggle('is-done', s < activeStep);
        b.classList.toggle('is-locked', !isEditMode && s > maxUnlockedStep + 1);
      });
    };

    stepBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        showStep(parseInt(btn.getAttribute('data-step-target') || '0', 10));
      });
    });
    showStep(0);

    document.querySelectorAll('[data-step-next]').forEach((btn) => {
      btn.addEventListener('click', () => showStep(activeStep + 1));
    });
    document.querySelectorAll('[data-step-prev]').forEach((btn) => {
      btn.addEventListener('click', () => showStep(activeStep - 1));
    });

    if (form) {
      form.addEventListener('invalid', (e) => {
        const panel = e.target && e.target.closest ? e.target.closest('[data-step-panel]') : null;
        if (panel) {
          const stepIdx = parseInt(panel.getAttribute('data-step-panel') || '0', 10);
          if (stepIdx !== activeStep) showStep(stepIdx);
          if (e.target.classList) e.target.classList.add('is-invalid');
        }
      }, true);
    }

    const unitEl = document.getElementById('bomEstimateTotal');
    const qtyEl  = document.getElementById('simBatchQty');
    const lblEl  = document.getElementById('simBatchLabel');
    const outEl  = document.getElementById('bomBatchEstimateTotal');

    const parseRp = (txt) => {
      const cleaned = String(txt || '').replace(/[^0-9,.-]/g, '').replace(/\./g, '').replace(',', '.');
      const num = parseFloat(cleaned);
      return Number.isFinite(num) ? num : 0;
    };

    const syncSummary = () => {
      document.querySelectorAll('.ppic-bom-level').forEach((sec) => {
        const lvl = sec.getAttribute('data-level');
        const lvlLabel = sec.querySelector('[data-level-total]');
        const sumEl = document.querySelector('[data-summary-level="' + lvl + '"]');
        if (lvlLabel && sumEl) sumEl.textContent = lvlLabel.textContent;
      });
      if (unitEl && qtyEl && outEl) {
        const unitVal = parseRp(unitEl.textContent);
        const qty = Math.max(1, parseFloat(qtyEl.value || '1000') || 1000);
        if (lblEl) lblEl.textContent = qty.toLocaleString('id-ID');
        outEl.value = 'Rp ' + (unitVal * qty).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      }

      const preFg = document.getElementById('preSubFg');
      const preCounts = document.getElementById('preSubCounts');
      const preHpp = document.getElementById('preSubHpp');
      const fgSel = document.getElementById('item_fg_id');
      if (preFg && fgSel) {
        const fgOpt = fgSel.options[fgSel.selectedIndex];
        preFg.textContent = (fgOpt && fgOpt.value) ? fgOpt.textContent : 'Belum dipilih';
      }
      if (preCounts) {
        const countLvl = (n) => {
          let c = 0;
          document.querySelectorAll('.ppic-bom-level[data-level="' + n + '"] [data-item-select]').forEach((s) => {
            if (s.value) c++;
          });
          return c;
        };
        const l4Count = document.querySelector('[data-l4-count]')?.dataset.l4Count || '0';
        preCounts.textContent = 'L1: ' + countLvl(1) + ' | L2: ' + countLvl(2) + ' | L3: ' + countLvl(3) + ' | L4: ' + l4Count + ' item';
      }
      if (preHpp && unitEl) {
        preHpp.textContent = unitEl.textContent;
      }
    };

    const modeEl = document.getElementById('qty_input_mode');
    const getBatchDiv = () => (modeEl && modeEl.value === 'batch') ? Math.max(1, parseFloat(qtyEl?.value || '1000') || 1) : 1;
    const updateQtyHeaders = () => {
      const isBatch = modeEl && modeEl.value === 'batch';
      const bVal = Math.max(1, parseInt(qtyEl?.value || '1000', 10) || 1).toLocaleString('id-ID');
      document.querySelectorAll('[data-qty-col-header]').forEach((th) => {
        th.textContent = isBatch ? ('Takaran Resep / Batch (' + bVal + ' PCS)') : 'Takaran Resep / PCS';
      });
    };
    let prevMode = modeEl?.value || 'pcs';
    modeEl?.addEventListener('change', () => {
      const nextMode = modeEl.value;
      const bVal = Math.max(1, parseFloat(qtyEl?.value || '1000') || 1);
      if (nextMode !== prevMode && bVal > 1) {
        document.querySelectorAll('.ppic-bom-level [data-qty]').forEach((inp) => {
          const cur = parseFloat(inp.value || '0');
          if (!Number.isFinite(cur) || cur <= 0) return;
          const converted = nextMode === 'batch' ? (cur * bVal) : (cur / bVal);
          inp.value = String(parseFloat(converted.toFixed(4)));
        });
      }
      prevMode = nextMode;
      updateQtyHeaders();
      recalcEstimate();
    });
    qtyEl?.addEventListener('input', updateQtyHeaders);
    updateQtyHeaders();

    const recalcEstimate = () => {
      const div = getBatchDiv();
      let grand = parseFloat(document.querySelector('[data-l4-total]')?.dataset.l4Total || '0') || 0;
      document.querySelectorAll('.ppic-bom-level').forEach((sec) => {
        let levelTotal = 0;
        let hasJasa = false;
        sec.querySelectorAll('[data-row]').forEach((row) => {
          const select = row.querySelector('[data-item-select]');
          const qty = row.querySelector('[data-qty]');
          const res = row.querySelector('[data-reserve]');
          const opt = select?.options[select.selectedIndex];
          const isJasa = opt?.value && opt.dataset.type === 'JASA';
          if (isJasa) hasJasa = true;
          const cost = parseFloat(opt?.dataset.cost || '0') || 0;
          const amount = (parseFloat(qty?.value || '0') || 0) / div;
          const resPct = (!isJasa && res) ? (parseFloat(res.value || '0') || 0) : 0;
          levelTotal += cost * amount * (1 + Math.max(0, Math.min(100, resPct)) / 100);
        });
        const overhead = parseFloat(sec.querySelector('[data-overhead-rate]')?.value || '0') || 0;
        if (!hasJasa && overhead > 0) levelTotal += overhead;
        const label = sec.querySelector('[data-level-total]');
        if (label) label.textContent = 'Rp ' + levelTotal.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' / PCS';
        grand += levelTotal;
      });
      if (unitEl) unitEl.textContent = 'Rp ' + grand.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      syncSummary();
    };
    form?.addEventListener('input', recalcEstimate);
    form?.addEventListener('change', recalcEstimate);
    form?.addEventListener('click', () => setTimeout(recalcEstimate, 0));
    qtyEl?.addEventListener('input', syncSummary);
    if (unitEl) {
      new MutationObserver(syncSummary).observe(unitEl, { childList: true, characterData: true, subtree: true });
    }
    form?.addEventListener('input', syncSummary);
    form?.addEventListener('change', syncSummary);
    setTimeout(recalcEstimate, 80);

    // Auto-save draft catatan & info dasar di sessionStorage agar aman saat timeout
    if (form && !<?= $isEdit ? 'true' : 'false' ?>) {
      const draftKey = 'jfn_bom_create_draft';
      try {
        const saved = sessionStorage.getItem(draftKey);
        if (saved) {
          const d = JSON.parse(saved);
          if (d.item_fg_id && document.getElementById('item_fg_id') && !document.getElementById('item_fg_id').value) {
            document.getElementById('item_fg_id').value = d.item_fg_id;
          }
          if (d.notes && document.getElementById('notes') && !document.getElementById('notes').value) {
            document.getElementById('notes').value = d.notes;
            document.getElementById('notes').dispatchEvent(new Event('input'));
          }
        }
      } catch (_) {}

      const saveBomDraft = () => {
        try {
          sessionStorage.setItem(draftKey, JSON.stringify({
            item_fg_id: document.getElementById('item_fg_id')?.value || '',
            notes: document.getElementById('notes')?.value || '',
          }));
        } catch (_) {}
      };
      document.getElementById('item_fg_id')?.addEventListener('change', saveBomDraft);
      document.getElementById('notes')?.addEventListener('input', saveBomDraft);
      form.addEventListener('submit', () => { try { sessionStorage.removeItem(draftKey); } catch (_) {} });
    }

    document.querySelectorAll('[data-apply-reserve]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const sec = btn.closest('.ppic-bom-level');
        if (!sec) return;
        const pct = parseFloat(sec.querySelector('[data-reserve-pct]')?.value || '0');
        if (!Number.isFinite(pct) || pct <= 0 || pct > 100) {
          window.JfnERP?.toast?.('Persentase cadangan harus antara 1% sampai 100%.', 'warning');
          return;
        }
        let updated = 0;
        sec.querySelectorAll('[data-row]').forEach((row) => {
          const sel = row.querySelector('[data-item-select]');
          const qtyEl = row.querySelector('[data-qty]');
          const resEl = row.querySelector('[data-reserve]');
          const opt = sel?.options[sel.selectedIndex];
          const val = parseFloat(qtyEl?.value || '0');
          if (opt?.value && opt.dataset.type !== 'JASA' && Number.isFinite(val) && val > 0 && resEl) {
            resEl.value = String(pct);
            resEl.dispatchEvent(new Event('input', { bubbles: true }));
            updated++;
          }
        });
        if (updated === 0) {
          window.JfnERP?.toast?.('Isi item bahan baku (RM) dan takaran > 0 terlebih dahulu.', 'warning');
          return;
        }
        recalcEstimate();
        window.JfnERP?.toast?.('Cadangan Rework ' + updated + ' bahan RM L' + (sec.dataset.level || '') + ' diset ke ' + pct + '% (terpisah dari takaran resep).', 'success');
      });
    });
  })();
</script>
<?= $this->endSection() ?>
