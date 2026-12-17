<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?= $this->endSection() ?>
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
  <?= view('d3/partials/ui/error_summary', ['errors' => $errors]) ?>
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

<form method="post" action="<?= $isEdit ? site_url('production/bom/' . $detail['id'] . '/update') : site_url('production/bom') ?>" id="bomForm" data-d3-validate data-d3-draft data-draft-scope="<?= esc(substr(hash('sha256', (string) (session()->get('user_id') ?? '') . '|' . (string) (session()->get('username') ?? '')), 0, 16), 'attr') ?>" data-draft-key="<?= $isEdit ? 'bom-edit-' . (int) $detail['id'] : 'bom-create' ?>" data-has-old="<?= ! empty($old) ? '1' : '0' ?>" data-is-edit="<?= $isEdit ? 'true' : 'false' ?>" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit>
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

        <div class="d3-action-bar">
          <a class="btn-jfn-secondary" href="<?= site_url('production/bom') ?>">Batal</a>
          <button type="button" class="btn-jfn-primary" data-step-next>Lanjut ke L1 Penggorengan &rarr;</button>
        </div>
      </section>

      <!-- Tahap 2-4: L1..L3 (L4 WO-QC diisi oleh QC Inspector melalui menu Kebutuhan WO-QC / API-29) -->
      <?php foreach ($levelNames as $levelNo => $levelName): ?>
        <?php if ((int) $levelNo === 4) continue; ?>
        <?php $stepIdx = (int) $levelNo; $isLast = $stepIdx === 3; ?>
        <section class="jfn-card ppic-bom-level ppic-wizard-panel d-none" data-level="<?= $levelNo ?>" data-step-panel="<?= $stepIdx ?>">
          <div class="jfn-card-header">
            <div>
              <h2 class="jfn-h3">Tahap <?= $stepIdx + 1 ?>: L<?= $levelNo ?> <?= esc($levelName) ?></h2>
            </div>
            <span class="jfn-chip jfn-chip-green" data-level-total>Rp 0 / PCS</span>
          </div>

          <input type="hidden" name="levels[<?= $levelNo ?>][overhead_utility_rate]" data-overhead-rate value="0">
          <div class="d-flex justify-content-end align-items-center gap-2 flex-wrap mb-3">
            <div class="input-group input-group-sm d3-reserve-helper" title="Bantu tambah persentase cadangan Rework ke bahan baku (RM) di tahap ini">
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
                  <th scope="col" class="d3-col-min-190">Item &amp; Jenis</th>
                  <th scope="col" class="d3-col-125" data-qty-col-header>Takaran Resep / PCS</th>
                  <th scope="col" class="d3-col-92">Cadangan (%)</th>
                  <th scope="col" class="d3-col-72">Satuan</th>
                  <th scope="col" class="d3-col-125">Subtotal / PCS</th>
                  <th scope="col" class="d3-col-68 text-end">Aksi</th>
                </tr>
              </thead>
              <tbody data-rows>
                <?php foreach ($rowsForLevel($levelNo) as $index => $row): ?>
                  <tr data-row>
                    <td>
                      <select class="form-select form-select-sm" name="items[<?= $levelNo ?>][<?= $index ?>][item_id]" data-item-select required aria-label="Item komponen">
                        <?= $componentOptions($levelNo, $row['item_id'] ?? '') ?>
                      </select>
                    </td>
                    <td>
                      <?php $qtyRaw = (string) ($row['qty_per_unit'] ?? ''); $qtyDisp = ($qtyRaw !== '' && is_numeric($qtyRaw) && str_contains($qtyRaw, '.')) ? rtrim(rtrim($qtyRaw, '0'), '.') : $qtyRaw; ?>
                      <input class="form-control form-control-sm text-end" name="items[<?= $levelNo ?>][<?= $index ?>][qty_per_unit]" data-qty type="number" aria-label="Takaran resep" min="0.0001" step="0.0001" data-d3-decimals="4" inputmode="decimal" required value="<?= esc($qtyDisp) ?>" placeholder="0">
                    </td>
                    <td>
                      <?php $resRaw = (string) ($row['reserve_pct'] ?? '0'); $resDisp = ($resRaw !== '' && is_numeric($resRaw) && str_contains($resRaw, '.')) ? rtrim(rtrim($resRaw, '0'), '.') : $resRaw; ?>
                      <input class="form-control form-control-sm text-end" name="items[<?= $levelNo ?>][<?= $index ?>][reserve_pct]" data-reserve type="number" aria-label="Cadangan persen" min="0" max="100" step="0.01" data-d3-decimals="2" inputmode="decimal" value="<?= esc($resDisp ?: '0') ?>" placeholder="0">
                    </td>
                    <td><input class="form-control form-control-sm text-center px-1" data-unit-display readonly aria-label="Satuan" value=""></td>
                    <td><input class="form-control form-control-sm text-end fw-semibold" data-subtotal readonly aria-label="Subtotal per PCS" value="Rp 0"></td>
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
              <td><select class="form-select form-select-sm" data-item-select required aria-label="Item komponen"><?= $componentOptions($levelNo, '') ?></select></td>
              <td><input class="form-control form-control-sm text-end" data-qty type="number" aria-label="Takaran resep" min="0.0001" step="0.0001" data-d3-decimals="4" inputmode="decimal" required value="" placeholder="0.00"></td>
              <td><input class="form-control form-control-sm text-end" data-reserve type="number" aria-label="Cadangan persen" min="0" max="100" step="0.01" data-d3-decimals="2" inputmode="decimal" value="0" placeholder="0"></td>
              <td><input class="form-control form-control-sm text-center px-1" data-unit-display readonly aria-label="Satuan" value=""></td>
              <td><input class="form-control form-control-sm text-end fw-semibold" data-subtotal readonly aria-label="Subtotal per PCS" value="Rp 0"></td>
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

          <div class="d3-action-bar">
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
                <th scope="col">Item Consumable QC</th>
                <th scope="col" class="jfn-num">Takaran / PCS</th>
                <th scope="col" class="jfn-num">Harga Standar</th>
                <th scope="col" class="jfn-num">Subtotal / PCS</th>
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

        <div class="d3-action-bar">
          <button type="button" class="btn-jfn-secondary" data-step-prev>&larr; Kembali ke L3 Pengemasan</button>
          <button class="btn-jfn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan &amp; Kirim ke QC' : 'Simpan &amp; Kirim ke QC Inspector' ?></button>
        </div>
      </section>
    </div>

    <!-- Kolom Kanan: Ringkasan HPP Live Sticky -->
    <div class="col-12 col-xl-4">
      <?= view('ppic/bom/_hpp_summary', ['l4Items' => $l4Items, 'l4Total' => $l4Total]) ?>
    </div>
  </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-draft.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-bom-form.js') ?>"></script>
<?= $this->endSection() ?>
