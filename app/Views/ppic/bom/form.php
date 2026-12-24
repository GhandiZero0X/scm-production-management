<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$isEdit = $detail !== null;
$oldItems = $old['items'] ?? null;
$oldQcItems = $old['qc_items'] ?? null;
$oldLevels = $old['levels'] ?? null;
$rowsForLevel = static function (int $levelNo) use ($oldItems, $detail): array {
    if (is_array($oldItems) && isset($oldItems[$levelNo]) && is_array($oldItems[$levelNo])) {
        $rows = array_values($oldItems[$levelNo]);
        return $rows === [] ? [['item_id' => '', 'qty_per_unit' => '']] : $rows;
    }
    if ($detail !== null) {
        foreach ($detail['levels'] as $level) {
            if ((int) $level['level_no'] === $levelNo) {
                $rows = $level['component_items'] ?? array_values(array_filter($level['items'] ?? [], static fn (array $item): bool => ($item['item_type'] ?? '') !== 'QC_CONSUMABLE'));
                return $rows === [] ? [['item_id' => '', 'qty_per_unit' => '']] : $rows;
            }
        }
    }
    return [['item_id' => '', 'qty_per_unit' => '']];
};
$qcRowsForLevel = static function (int $levelNo) use ($oldQcItems, $detail): array {
    if (is_array($oldQcItems) && isset($oldQcItems[$levelNo]) && is_array($oldQcItems[$levelNo])) {
        $rows = array_values($oldQcItems[$levelNo]);
        return $rows === [] ? [['item_id' => '', 'qty_standard' => '', 'usage_basis' => 'PER_INSPECTION', 'qty_reserve' => '0']] : $rows;
    }
    if ($detail !== null) {
        foreach ($detail['levels'] as $level) {
            if ((int) $level['level_no'] === $levelNo) {
                $rows = $level['qc_items'] ?? array_values(array_filter($level['items'] ?? [], static fn (array $item): bool => ($item['item_type'] ?? '') === 'QC_CONSUMABLE'));
                return $rows === [] ? [['item_id' => '', 'qty_standard' => '', 'usage_basis' => 'PER_INSPECTION', 'qty_reserve' => '0']] : $rows;
            }
        }
    }
    return [['item_id' => '', 'qty_standard' => '', 'usage_basis' => 'PER_INSPECTION', 'qty_reserve' => '0']];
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
    return '';
};
$componentOptions = static function (int $levelNo, mixed $selected) use ($components): string {
    $html = '<option value="">Pilih item</option>';
    $selectedFound = (int) $selected <= 0;
    foreach ($components as $component) {
        $allowed = in_array($component['item_type'], ['RM', 'JASA'], true);
        if (! $allowed) {
            continue;
        }
        if ((int) $selected === (int) $component['id']) {
            $selectedFound = true;
        }
        $cost = $component['active_standard_cost'] === null ? '' : (string) $component['active_standard_cost'];
        $typeText = match ($component['item_type']) { 'RM' => 'Bahan Baku', 'JASA' => 'Jasa Utilitas', default => $component['item_type'] };
        $html .= '<option value="' . esc((string) $component['id'], 'attr') . '" data-cost="' . esc($cost, 'attr') . '" data-unit="' . esc($component['unit_code'], 'attr') . '" data-type="' . esc($component['item_type'], 'attr') . '"' . ((int) $selected === (int) $component['id'] ? ' selected' : '') . '>'
            . esc($component['code'] . ' - ' . $component['name'] . ' (' . $typeText . ', ' . $component['unit_code'] . ')')
            . '</option>';
    }
    if (! $selectedFound) {
        $html .= '<option value="' . esc((string) (int) $selected, 'attr') . '" data-cost="" data-unit="" data-type="" selected>Item terpilih #' . esc((string) (int) $selected) . ' (tidak tersedia)</option>';
    }
    return $html;
};
$qcOptions = static function (mixed $selected) use ($components): string {
    $html = '<option value="">Pilih Perlengkapan QC</option>';
    $selectedFound = (int) $selected <= 0;
    foreach ($components as $component) {
        if (($component['item_type'] ?? '') !== 'QC_CONSUMABLE') {
            continue;
        }
        if ((int) $selected === (int) $component['id']) {
            $selectedFound = true;
        }
        $cost = ($component['active_standard_cost'] ?? null) === null ? '' : (string) $component['active_standard_cost'];
        $html .= '<option value="' . esc((string) $component['id'], 'attr') . '" data-cost="' . esc($cost, 'attr') . '" data-unit="' . esc($component['unit_code'], 'attr') . '" data-type="QC_CONSUMABLE"' . ((int) $selected === (int) $component['id'] ? ' selected' : '') . '>'
            . esc($component['code'] . ' - ' . $component['name'] . ' (' . $component['unit_code'] . ')')
            . '</option>';
    }
    if (! $selectedFound) {
        $html .= '<option value="' . esc((string) (int) $selected, 'attr') . '" data-cost="" data-unit="" data-type="QC_CONSUMABLE" selected>Item terpilih #' . esc((string) (int) $selected) . ' (tidak tersedia)</option>';
    }
    return $html;
};
$fmtInputQty = static function (mixed $value): string {
    $raw = trim((string) ($value ?? ''));
    return ($raw !== '' && is_numeric($raw) && str_contains($raw, '.')) ? rtrim(rtrim($raw, '0'), '.') : $raw;
};
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/bom') ?>"><?= esc(lang('Common.actions.back')) ?></a>
    <h1 class="jfn-h1"><?= esc($isEdit ? (ui_locale() === 'default' ? 'Buat Versi Baru Master BOM' : lang('Production.bom.new_ver_title')) : lang('Production.bom.create_title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">Versi lama tidak diedit. Simpan untuk membuat versi berikutnya yang belum jadi Default.</p>
  </div>
</div>

<?php if (! empty($errors)): ?>
  <?= view('d3/partials/ui/error_summary', ['errors' => $errors]) ?>
<?php endif; ?>

<!-- Wizard Stepper 4 Tahap -->
<div class="ppic-wizard-steps ppic-wizard-steps--4" id="bomWizardNav" role="tablist">
  <button type="button" class="ppic-wizard-step is-active" data-step-target="0">
    <span class="ppic-step-num">1</span>
    <span class="ppic-step-meta"><div class="ppic-step-title">Produk &amp; Batch</div></span>
  </button>
  <?php foreach ($levelNames as $levelNo => $levelName): ?>
    <button type="button" class="ppic-wizard-step" data-step-target="<?= (int) $levelNo ?>">
      <span class="ppic-step-num"><?= (int) $levelNo + 1 ?></span>
      <span class="ppic-step-meta">
        <div class="ppic-step-title">L<?= (int) $levelNo ?> <?= esc($levelName) ?></div>
      </span>
    </button>
  <?php endforeach; ?>
</div>

<form method="post" action="<?= $isEdit ? site_url('production/bom/' . $detail['id'] . '/update') : site_url('production/bom') ?>" id="bomForm" data-d3-validate data-d3-draft data-draft-scope="<?= esc(substr(hash('sha256', (string) (session()->get('user_id') ?? '') . '|' . (string) (session()->get('username') ?? '')), 0, 16), 'attr') ?>" data-draft-key="<?= $isEdit ? 'bom-edit-' . (int) $detail['id'] : 'bom-create' ?>" data-has-old="<?= ! empty($old) ? '1' : '0' ?>" data-is-edit="<?= $isEdit ? 'true' : 'false' ?>" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit>
  <?= csrf_field() ?>
  <div class="row g-3">
    <!-- Kolom Kiri: Panel Tahapan -->
    <div class="col-12 col-xl-8">
      <!-- Tahap 1: Info Produk & Batch -->
      <section class="jfn-card ppic-wizard-panel" data-step-panel="0">
        <div class="jfn-card-header">
          <div>
            <h2 class="jfn-h3">Produk dan Takaran</h2>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-12 col-md-5">
            <label class="form-label jfn-label" for="item_fg_id">Produk Jadi <span class="jfn-required">*</span></label>
            <?php if ($isEdit): ?><input type="hidden" name="item_fg_id" value="<?= (int) $detail['item_fg_id'] ?>"><?php endif; ?>
            <select class="form-select" id="item_fg_id" <?= $isEdit ? 'disabled' : 'name="item_fg_id" required' ?>>
              <option value="">Pilih produk</option>
              <?php $selectedFgId = (int) ($old['item_fg_id'] ?? ($detail['item_fg_id'] ?? 0)); if ($selectedFgId > 0 && ! in_array($selectedFgId, array_map(static fn (array $product): int => (int) $product['id'], $products), true)): ?><option value="<?= $selectedFgId ?>" selected>Produk terpilih #<?= $selectedFgId ?> (tidak tersedia)</option><?php endif; ?>
              <?php foreach ($products as $product): $selected = (int) ($old['item_fg_id'] ?? ($detail['item_fg_id'] ?? 0)) === (int) $product['id']; ?>
                <option value="<?= esc((string) $product['id']) ?>" <?= $selected ? 'selected' : '' ?>><?= esc($product['code'] . ' - ' . $product['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-4">
            <span class="form-label jfn-label" id="qtyInputModeLabel">Mode Takaran</span>
            <?php $curMode = (string) ($old['qty_input_mode'] ?? 'pcs'); ?>
            <div class="d3-segmented <?= $curMode === 'batch' ? 'is-batch' : '' ?>" data-d3-segmented role="group" aria-label="Mode Takaran">
              <button type="button" data-mode="pcs" class="<?= $curMode === 'pcs' ? 'is-active' : '' ?>">Per 1 PCS</button>
              <button type="button" data-mode="batch" class="<?= $curMode === 'batch' ? 'is-active' : '' ?>">Per Batch</button>
            </div>
            <input type="hidden" id="qty_input_mode" name="qty_input_mode" value="<?= esc($curMode, 'attr') ?>">
          </div>
          <div class="col-12 col-md-3" id="batchQtyWrap" <?= $curMode === 'batch' ? '' : 'hidden' ?>>
            <label class="form-label jfn-label" for="simBatchQty">Jumlah Batch (PCS)</label>
            <input class="form-control" id="simBatchQty" name="batch_qty" type="number" min="1" step="1" inputmode="numeric" data-jfn-int="1" value="<?= esc((string) ($old['batch_qty'] ?? '1000')) ?>">
          </div>
          <div class="col-12">
            <input type="hidden" name="is_active" value="0">
            <div class="jfn-alert jfn-alert-info mb-0">
              <span>Setelah disimpan, versi ini berstatus <strong>Belum Jadi Default</strong>. PPIC menjadikannya Default Aktif sebelum dipakai PRO.</span>
            </div>
          </div>
          <div class="col-12">
            <label class="form-label jfn-label" for="notes">Catatan</label>
            <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="500" placeholder="Contoh: Cadangan Rework bahan utama 10 persen dari takaran masak."><?= esc((string) ($old['notes'] ?? ($detail['notes'] ?? ''))) ?></textarea>
          </div>
        </div>

        <div class="d3-action-bar">
          <a class="btn-jfn-secondary" href="<?= site_url('production/bom') ?>">Batal</a>
          <button type="button" class="btn-jfn-primary" data-step-next>Lanjut ke L1 Penggorengan &rarr;</button>
        </div>
      </section>

      <!-- Tahap 2-4: L1 sampai L3 -->
      <?php foreach ($levelNames as $levelNo => $levelName): ?>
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
            <div class="input-group input-group-sm d3-reserve-helper" title="Tambah cadangan Rework ke semua Bahan Baku di tahap ini">
              <span class="input-group-text">Cadangan</span>
              <input type="number" class="form-control text-end" min="1" max="100" step="1" value="10" data-reserve-pct data-d3-skip-validate>
              <span class="input-group-text">%</span>
              <button type="button" class="btn btn-outline-warning fw-semibold text-nowrap" data-apply-reserve>Tambah ke Bahan Baku</button>
            </div>
            <button class="btn-jfn-secondary btn-jfn-sm text-nowrap" type="button" data-add-row>+ Tambah Baris</button>
          </div>

          <div class="jfn-table-wrap">
            <table class="jfn-table">
              <thead>
                <tr>
                  <th scope="col" class="d3-col-min-190">Item</th>
                  <th scope="col" class="d3-col-125" data-qty-col-header>Takaran / PCS</th>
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

          <div class="mt-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
              <div>
                <h3 class="jfn-h3 mb-0">Perlengkapan QC</h3>
                <span class="jfn-caption">Takaran standar dan cadangan tetap untuk tahap ini. Qty terpakai nyata dicatat saat inspeksi.</span>
              </div>
              <button class="btn-jfn-primary btn-jfn-sm" type="button" data-add-qc-row>+ Tambah Perlengkapan QC</button>
            </div>
            <div class="jfn-table-wrap">
              <table class="jfn-table">
                <thead>
                  <tr>
                    <th scope="col" class="d3-col-min-190">Item</th>
                    <th scope="col" class="d3-col-92">Takaran Standar</th>
                    <th scope="col" class="d3-col-125">Dasar Takaran</th>
                    <th scope="col" class="d3-col-92">Cadangan Tetap</th>
                    <th scope="col" class="d3-col-72">Satuan</th>
                    <?php if (! empty($canViewFinancials)): ?><th scope="col" class="d3-col-125">Subtotal</th><?php endif; ?>
                    <th scope="col" class="d3-col-68 text-end">Aksi</th>
                  </tr>
                </thead>
                <tbody data-qc-rows>
                  <?php foreach ($qcRowsForLevel($levelNo) as $qcIndex => $qcRow): ?>
                    <?php $qcBasis = strtoupper((string) ($qcRow['usage_basis'] ?? 'PER_INSPECTION')); ?>
                    <tr data-qc-row>
                      <td>
                        <select class="form-select form-select-sm" name="qc_items[<?= $levelNo ?>][<?= $qcIndex ?>][item_id]" data-qc-item-select aria-label="Item Perlengkapan QC">
                          <?= $qcOptions($qcRow['item_id'] ?? '') ?>
                        </select>
                      </td>
                      <td><input class="form-control form-control-sm text-end" name="qc_items[<?= $levelNo ?>][<?= $qcIndex ?>][qty_standard]" data-qc-qty type="number" aria-label="Takaran standar Perlengkapan QC" min="0.0001" step="0.0001" data-d3-decimals="4" inputmode="decimal" value="<?= esc($fmtInputQty($qcRow['qty_standard'] ?? $qcRow['qty_per_unit'] ?? '')) ?>" placeholder="0"></td>
                      <td>
                        <select class="form-select form-select-sm" name="qc_items[<?= $levelNo ?>][<?= $qcIndex ?>][usage_basis]" data-qc-basis aria-label="Dasar takaran Perlengkapan QC">
                          <option value="PER_INSPECTION" <?= $qcBasis === 'PER_INSPECTION' ? 'selected' : '' ?>>Per pemeriksaan</option>
                          <option value="PER_BATCH" <?= $qcBasis === 'PER_BATCH' ? 'selected' : '' ?>>Per batch</option>
                        </select>
                      </td>
                      <td><input class="form-control form-control-sm text-end" name="qc_items[<?= $levelNo ?>][<?= $qcIndex ?>][qty_reserve]" data-qc-reserve type="number" aria-label="Cadangan qty tetap Perlengkapan QC" min="0" step="0.0001" data-d3-decimals="4" inputmode="decimal" value="<?= esc($fmtInputQty($qcRow['qty_reserve'] ?? $qcRow['qty_reserve_per_unit'] ?? '0') ?: '0') ?>" placeholder="0"></td>
                      <td><input class="form-control form-control-sm text-center px-1" data-qc-unit-display readonly aria-label="Satuan Perlengkapan QC" value=""></td>
                      <?php if (! empty($canViewFinancials)): ?><td><input class="form-control form-control-sm text-end fw-semibold" data-qc-subtotal readonly aria-label="Subtotal Perlengkapan QC" value="Rp 0"></td><?php endif; ?>
                      <td class="text-end"><button class="btn-jfn-danger-outline btn-jfn-sm" type="button" data-remove-qc-row title="Hapus Perlengkapan QC">Hapus</button></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <template data-qc-row-template>
              <tr data-qc-row>
                <td><select class="form-select form-select-sm" data-qc-item-select aria-label="Item Perlengkapan QC"><?= $qcOptions('') ?></select></td>
                <td><input class="form-control form-control-sm text-end" data-qc-qty type="number" aria-label="Takaran standar Perlengkapan QC" min="0.0001" step="0.0001" data-d3-decimals="4" inputmode="decimal" value="" placeholder="0"></td>
                <td><select class="form-select form-select-sm" data-qc-basis aria-label="Dasar takaran Perlengkapan QC"><option value="PER_INSPECTION" selected>Per pemeriksaan</option><option value="PER_BATCH">Per batch</option></select></td>
                <td><input class="form-control form-control-sm text-end" data-qc-reserve type="number" aria-label="Cadangan qty tetap Perlengkapan QC" min="0" step="0.0001" data-d3-decimals="4" inputmode="decimal" value="0" placeholder="0"></td>
                <td><input class="form-control form-control-sm text-center px-1" data-qc-unit-display readonly aria-label="Satuan Perlengkapan QC" value=""></td>
                <?php if (! empty($canViewFinancials)): ?><td><input class="form-control form-control-sm text-end fw-semibold" data-qc-subtotal readonly aria-label="Subtotal Perlengkapan QC" value="Rp 0"></td><?php endif; ?>
                <td class="text-end"><button class="btn-jfn-danger-outline btn-jfn-sm" type="button" data-remove-qc-row title="Hapus Perlengkapan QC">Hapus</button></td>
              </tr>
            </template>
          </div>

          <?php if ($isLast): ?>
            <div class="p-3 rounded-3 border bg-light mt-3" id="bomPreSubmitSummary">
              <div class="fw-semibold small mb-2">Sebelum Simpan</div>
              <div class="row g-2 small">
                <div class="col-12 col-md-5"><span class="jfn-caption">Produk:</span><div class="fw-semibold" id="preSubFg">Belum dipilih</div></div>
                <div class="col-12 col-md-4"><span class="jfn-caption">Komponen:</span><div class="fw-semibold" id="preSubCounts">L1: 0 | L2: 0 | L3: 0</div></div>
                <div class="col-12 col-md-3"><span class="jfn-caption">Estimasi HPP / PCS:</span><div class="fw-bold text-dark" id="preSubHpp">Rp 0,00</div></div>
              </div>
            </div>
          <?php endif; ?>

          <div class="d3-action-bar">
            <button type="button" class="btn-jfn-secondary" data-step-prev>&larr; Sebelumnya</button>
            <?php if ($isLast): ?>
              <button class="btn-jfn-primary" type="submit"><?= $isEdit ? 'Simpan Versi Baru' : 'Simpan Master BOM' ?></button>
            <?php else: ?>
              <button type="button" class="btn-jfn-primary" data-step-next>Lanjut ke Tahap Berikutnya &rarr;</button>
            <?php endif; ?>
          </div>
        </section>
      <?php endforeach; ?>

    </div>

    <!-- Kolom Kanan: Ringkasan HPP Live Sticky -->
    <div class="col-12 col-xl-4">
      <?= view('ppic/bom/_hpp_summary') ?>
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
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
