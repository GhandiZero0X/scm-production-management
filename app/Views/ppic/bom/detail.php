<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$typeLabel = static fn (string $t): string => match ($t) {
    'RM'            => 'Bahan Baku',
    'JASA'          => 'Jasa Utilitas',
    'QC_CONSUMABLE' => 'Bahan QC',
    default         => $t,
};
$typeChip = static fn (string $t): string => match ($t) {
    'RM'            => 'jfn-chip-amber',
    'JASA'          => 'jfn-chip-blue',
    'QC_CONSUMABLE' => 'jfn-chip-green',
    default         => 'jfn-chip-gray',
};
$totalItemsCount = count($detail['requirements'] ?? []);
$fmtQty = static fn (mixed $v): string => rtrim(rtrim(number_format((float) ($v ?? 0), 4, ',', '.'), '0'), ',');
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/bom') ?>">Kembali ke Daftar Master BOM</a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1 mb-0"><?= esc($detail['item_code']) ?> - <?= esc($detail['item_name']) ?></h1>
      <span class="jfn-chip jfn-chip-gold">Versi <?= esc((string) $detail['version']) ?></span>
      <span class="jfn-chip <?= $detail['is_active'] ? 'jfn-chip-green' : (! empty($detail['awaiting_qc']) ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>"><?= $detail['is_active'] ? 'Aktif' : (! empty($detail['awaiting_qc']) ? 'Menunggu QC' : 'Nonaktif') ?></span>
    </div>
    <p class="jfn-caption mt-1 mb-0"><?= esc((string) ($detail['notes'] ?: 'Resep terpadu per unit beserta cadangan perbaikan QC.')) ?></p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/bom/' . $detail['id'] . '/edit') ?>">Ubah BOM</a>
      <form method="post" action="<?= site_url('production/bom/' . $detail['id'] . '/toggle') ?>" class="js-confirm-form m-0" data-confirm-title="<?= $detail['is_active'] ? 'Nonaktifkan Master BOM?' : 'Aktifkan Master BOM?' ?>" data-confirm-msg="<?= $detail['is_active'] ? 'BOM nonaktif tidak dapat dipilih saat pembuatan PRO baru.' : 'Versi BOM aktif lain untuk produk ini akan otomatis dinonaktifkan.' ?>" data-confirm-ok="<?= $detail['is_active'] ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan' ?>" data-confirm-variant="<?= $detail['is_active'] ? 'danger' : 'primary' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="is_active" value="<?= $detail['is_active'] ? '0' : '1' ?>">
        <button class="btn-jfn-secondary" type="submit"><?= $detail['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if (! empty($detail['awaiting_qc'])): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span>
      <strong>Menunggu QC Inspector:</strong>
      <?= ! empty($canQcBom)
          ? 'Lengkapi kebutuhan consumable Level 4 (WO-QC) pada form di bagian bawah halaman ini untuk mengaktifkan Master BOM.'
          : 'Master BOM ini belum aktif dan belum dapat dipakai untuk membuat PRO. Hubungi QC Inspector untuk mengisi kebutuhan Level 4 (WO-QC).' ?>
    </span>
  </div>
<?php endif; ?>

<!-- KPI Summary Cards -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">Plafon HPP / PCS</div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format($detail['estimated_hpp_per_unit'], 2, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">
        <?php $recHpp = (float) ($detail['estimated_hpp_recipe_per_unit'] ?? $detail['estimated_hpp_per_unit']); ?>
        <?php if ($recHpp < (float) $detail['estimated_hpp_per_unit']): ?>
          Resep murni: <strong>Rp <?= esc(number_format($recHpp, 2, ',', '.')) ?></strong> / PCS
        <?php else: ?>
          Berdasarkan harga standar aktif
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Estimasi <?= esc(number_format($detail['qty'], 0, ',', '.')) ?> PCS</div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format($detail['estimated_hpp_total'], 2, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">Hasil simulasi kebutuhan</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Komponen Resep</div>
      <div class="jfn-kpi-value"><?= esc((string) $totalItemsCount) ?> Item</div>
      <div class="jfn-kpi-caption">Tersebar di 4 tahap WO (L1-L4)</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">Pemakaian di PRO</div>
      <div class="jfn-kpi-value"><?= esc((string) $detail['used_by_pro']) ?> PRO</div>
      <div class="jfn-kpi-caption">Ubah BOM akan membuat versi baru</div>
    </div>
  </div>
</div>

<?php $plafonHpp = max(0.0, (float) $detail['estimated_hpp_per_unit']); $recipeHpp = max(0.0, (float) ($detail['estimated_hpp_recipe_per_unit'] ?? $plafonHpp)); $recipePct = $plafonHpp > 0 ? min(100, $recipeHpp / $plafonHpp * 100) : 0; ?>
<section class="jfn-card d3-recipe-lab d3-thermal-summary mb-3">
  <div class="jfn-card-header"><h2 class="jfn-h3">Laboratorium Resep dan Plafon HPP</h2><span class="jfn-chip jfn-chip-gold">Per 1 PCS</span></div>
  <div class="d3-hpp-duel">
    <div class="d3-hpp-duel__row"><span>HPP Resep Murni</span><span class="d3-hpp-duel__track"><span class="d3-hpp-duel__fill d3-hpp-duel__fill--recipe d-block" style="--fill: <?= esc((string) round($recipePct, 2), 'attr') ?>%"></span></span><strong>Rp <?= esc(number_format($recipeHpp, 2, ',', '.')) ?></strong></div>
    <div class="d3-hpp-duel__row"><span>Plafon HPP</span><span class="d3-hpp-duel__track"><span class="d3-hpp-duel__fill d3-hpp-duel__fill--plafon d-block" style="--fill: <?= $plafonHpp > 0 ? '100' : '0' ?>%"></span></span><strong>Rp <?= esc(number_format($plafonHpp, 2, ',', '.')) ?></strong></div>
  </div>
  <p class="jfn-caption mt-2 mb-0">Bagian oranye bergaris adalah ruang cadangan Rework di atas resep murni.</p>
</section>

<?= view('d3/partials/bom_fancy', [
    'detail' => $detail,
    'previousDetail' => $previousDetail ?? null,
    'fmtQty' => $fmtQty,
]) ?>

<!-- Simulasi Hitung Kebutuhan -->
<section class="jfn-card mb-3">
  <form method="get" class="ppic-estimate-form">
    <div>
      <label class="form-label jfn-label" for="qty">Simulasi Jumlah Produksi (PCS)</label>
      <input class="form-control" id="qty" name="qty" type="number" min="1" step="1" inputmode="numeric" data-jfn-int="1" value="<?= esc((string) (int) (float) $detail['qty']) ?>">
    </div>
    <button class="btn-jfn-primary" type="submit">Hitung Kebutuhan</button>
    <div class="jfn-caption">Masukkan jumlah rencana produksi untuk melihat proyeksi kebutuhan bahan &amp; biaya per komponen di bawah.</div>
  </form>
</section>

<!-- Tab Interaktif: Ringkasan & Per Tahap L1-L4 -->
<section class="jfn-card">
  <ul class="nav nav-tabs mb-3" id="bomDetailTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active fw-semibold" id="tab-summary-btn" data-bs-toggle="tab" data-bs-target="#tab-summary" type="button" role="tab">Ringkasan Kebutuhan (<?= $totalItemsCount ?>)</button>
    </li>
    <?php foreach ($detail['levels'] as $level): ?>
      <?php $lno = (int) $level['level_no']; ?>
      <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold" id="tab-lvl-<?= $lno ?>-btn" data-bs-toggle="tab" data-bs-target="#tab-lvl-<?= $lno ?>" type="button" role="tab">
          L<?= $lno ?> <?= esc($level['level_name']) ?><?= $lno === 4 ? ' (WO-QC)' : '' ?><?= ($lno === 4 && ! empty($detail['awaiting_qc'])) ? ' <span class="badge bg-warning text-dark ms-1">Menunggu QC</span>' : '' ?>
        </button>
      </li>
    <?php endforeach; ?>
  </ul>

  <div class="tab-content">
    <!-- Tab Ringkasan -->
    <div class="tab-pane fade show active" id="tab-summary" role="tabpanel">
      <div class="jfn-table-wrap ppic-table-wrap">
        <table class="jfn-table ppic-table">
          <thead>
            <tr>
              <th>Item</th>
              <th>Jenis</th>
              <th class="jfn-num">Resep Murni</th>
              <th class="jfn-num">Cadangan Rework</th>
              <th class="jfn-num">Total (<?= esc(number_format($detail['qty'], 0, ',', '.')) ?> PCS)</th>
              <th class="jfn-num">Subtotal Biaya</th>
              <th>Alur Gudang (SPBB)</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($detail['requirements'] as $row): ?>
            <tr data-status-rail="<?= (float) ($row['qty_reserve'] ?? 0) > 0 ? 'waiting' : 'done' ?>">
              <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span><?php $pureQty = max(0.0, (float) ($row['qty_recipe'] ?? $row['qty_required'] ?? 0)); $reserveQty = max(0.0, (float) ($row['qty_reserve'] ?? 0)); $barTotal = max(0.0001, $pureQty + $reserveQty); ?><span class="d3-recipe-bar" title="Resep murni dan cadangan Rework"><span class="d3-recipe-bar__pure" style="width: <?= esc((string) round($pureQty / $barTotal * 100, 2), 'attr') ?>%"></span><span class="d3-recipe-bar__reserve" style="width: <?= esc((string) round($reserveQty / $barTotal * 100, 2), 'attr') ?>%"></span></span></td>
              <td><span class="jfn-chip <?= $typeChip((string) $row['item_type']) ?>"><?= esc($typeLabel((string) $row['item_type'])) ?></span></td>
              <td class="jfn-num"><?= esc($fmtQty($row['qty_recipe'] ?? $row['qty_required'])) ?> <?= esc($row['unit_code']) ?></td>
              <td class="jfn-num"><?= (float) ($row['qty_reserve'] ?? 0) > 0 ? '<span class="text-warning-emphasis fw-semibold">+' . esc($fmtQty($row['qty_reserve'])) . ' ' . esc($row['unit_code']) . '</span>' : '-' ?></td>
              <td class="jfn-num fw-semibold"><?= esc($fmtQty($row['qty_required'])) ?> <?= esc($row['unit_code']) ?></td>
              <td class="jfn-num fw-semibold">Rp <?= esc(number_format($row['subtotal'], 2, ',', '.')) ?></td>
              <td><?= $row['needs_spbb'] ? '<span class="jfn-chip jfn-chip-amber">Ya (SPBB)</span>' : '<span class="jfn-chip jfn-chip-gray">Non-Gudang (Utilitas)</span>' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Tab Per Level L1-L4 -->
    <?php foreach ($detail['levels'] as $level): ?>
      <?php $lno = (int) $level['level_no']; ?>
      <div class="tab-pane fade" id="tab-lvl-<?= $lno ?>" role="tabpanel">
        <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
          <span class="jfn-chip jfn-chip-green">Biaya Tahap: Rp <?= esc(number_format($level['estimated_cost_per_unit'], 2, ',', '.')) ?> / PCS</span>
        </div>
        <div class="jfn-table-wrap ppic-table-wrap">
          <table class="jfn-table ppic-table">
            <thead>
              <tr>
                <th>Item</th>
                <th>Jenis</th>
                <th class="jfn-num">Takaran Resep / PCS</th>
                <th class="jfn-num">Cadangan Rework</th>
                <th class="jfn-num">Kebutuhan Total</th>
                <th class="jfn-num">Harga Standar</th>
                <th class="jfn-num">Subtotal / PCS</th>
                <th>Keterangan</th>
              </tr>
            </thead>
            <tbody>
            <?php if (empty($level['items'])): ?>
              <tr>
                <td colspan="8" class="text-center py-3 jfn-caption">
                  <?php if ($lno === 4 && ! empty($detail['awaiting_qc'])): ?>
                    <strong>Menunggu QC Inspector:</strong> Kebutuhan consumable L4 (WO-QC) sedang menunggu diisi oleh QC Inspector untuk mengaktifkan Master BOM ini.
                  <?php elseif ($lno === 4): ?>
                    Tidak ada consumable L4 (WO-QC) yang dibutuhkan pada versi BOM ini.
                  <?php else: ?>
                    Belum ada item pada tahap ini.
                  <?php endif; ?>
                </td>
              </tr>
            <?php endif; ?>
            <?php foreach ($level['items'] as $item): ?>
              <tr data-status-rail="<?= (float) ($item['reserve_pct'] ?? 0) > 0 ? 'waiting' : 'done' ?>">
                <td><strong><?= esc($item['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($item['item_name']) ?></span><?php $pureQty = max(0.0, (float) ($item['qty_per_unit'] ?? 0)); $reserveQty = max(0.0, (float) ($item['qty_reserve_per_unit'] ?? $item['qty_reserve'] ?? 0)); $barTotal = max(0.0001, $pureQty + $reserveQty); ?><span class="d3-recipe-bar" title="Resep murni dan cadangan Rework"><span class="d3-recipe-bar__pure" style="width: <?= esc((string) round($pureQty / $barTotal * 100, 2), 'attr') ?>%"></span><span class="d3-recipe-bar__reserve" style="width: <?= esc((string) round($reserveQty / $barTotal * 100, 2), 'attr') ?>%"></span></span></td>
                <td><span class="jfn-chip <?= $typeChip((string) $item['item_type']) ?>"><?= esc($typeLabel((string) $item['item_type'])) ?></span></td>
                <td class="jfn-num"><?= esc($fmtQty($item['qty_per_unit'])) ?> <?= esc($item['unit_code']) ?></td>
                <td class="jfn-num"><?= (float) ($item['reserve_pct'] ?? 0) > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtQty($item['reserve_pct'])) . '% (' . esc($fmtQty($item['qty_reserve_per_unit'] ?? $item['qty_reserve'] ?? 0)) . ' ' . esc($item['unit_code']) . ')</span>' : '-' ?></td>
                <td class="jfn-num"><?= esc($fmtQty($item['qty_required'])) ?> <?= esc($item['unit_code']) ?></td>
                <td class="jfn-num"><?= $item['active_standard_cost'] === null ? '<span class="text-danger">Belum ada harga aktif</span>' : 'Rp ' . esc(number_format($item['active_standard_cost'], 2, ',', '.')) ?></td>
                <td class="jfn-num fw-semibold"><?= $item['subtotal_per_unit'] === null ? '-' : 'Rp ' . esc(number_format($item['subtotal_per_unit'], 2, ',', '.')) ?></td>
                <td><?= esc($item['spbb_note']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?php if (! empty($canQcBom)): ?>
  <?php
  $l4Existing = [];
  foreach (($detail['levels'] ?? []) as $lvl) {
      if ((int) ($lvl['level_no'] ?? 0) === 4) {
          $l4Existing = $lvl['items'] ?? [];
          break;
      }
  }
  if ($l4Existing === []) {
      $l4Existing = [['item_id' => '', 'qty_per_unit' => '']];
  }
  ?>
  <section class="jfn-card mt-3" id="qcBomL4Card">
    <div class="jfn-card-header">
      <div>
        <h2 class="jfn-h3">Tahap 2 (QC Inspector): Kebutuhan Consumable L4 (WO-QC)</h2>
        <p class="jfn-caption mb-0">Isi kebutuhan bahan pengujian mutu per 1 PCS lalu simpan untuk mengaktifkan Master BOM ini.</p>
      </div>
      <span class="jfn-chip jfn-chip-blue">Khusus QC Inspector</span>
    </div>
    <?php if (! empty($errors)): ?>
      <div class="jfn-alert jfn-alert-danger mb-3"><div><ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= esc($err) ?></li><?php endforeach; ?></ul></div></div>
    <?php endif; ?>
    <form method="post" action="<?= site_url('production/bom/' . (int) $detail['id'] . '/qc-items') ?>" class="js-confirm-form" data-jfn-lock-submit data-confirm-title="Simpan Kebutuhan QC &amp; Aktifkan BOM?" data-confirm-msg="Kebutuhan Level 4 (WO-QC) akan disimpan dan versi Master BOM ini langsung diaktifkan untuk PRO." data-confirm-ok="Ya, Simpan &amp; Aktifkan" data-confirm-variant="primary">
      <?= csrf_field() ?>
      <div class="jfn-table-wrap mb-3">
        <table class="jfn-table">
          <thead>
            <tr>
              <th>Item Consumable QC</th>
              <th style="width:180px;">Takaran / PCS</th>
              <th style="width:80px;" class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody id="qcL4Rows">
          <?php foreach ($l4Existing as $idx => $l4Row): ?>
            <tr data-qc-l4-row>
              <td>
                <select class="form-select form-select-sm" name="items[<?= $idx ?>][item_id]" required>
                  <option value="">Pilih item QC...</option>
                  <?php foreach (($qcConsumables ?? []) as $qcItem): ?>
                    <option value="<?= (int) $qcItem['id'] ?>" <?= (int) ($l4Row['item_id'] ?? 0) === (int) $qcItem['id'] ? 'selected' : '' ?>>
                      <?= esc($qcItem['code'] . ' - ' . $qcItem['name'] . ' (' . $qcItem['unit_code'] . ')') ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td>
                <input class="form-control form-control-sm text-end" name="items[<?= $idx ?>][qty_per_unit]" type="number" min="0.0001" step="0.0001" required value="<?= esc((string) ($l4Row['qty_per_unit'] ?? ''), 'attr') ?>" placeholder="0.00">
              </td>
              <td class="text-end">
                <button type="button" class="btn-jfn-danger-outline btn-jfn-sm" data-qc-l4-remove>Hapus</button>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <button type="button" class="btn-jfn-secondary btn-jfn-sm" id="btnAddQcL4Row">+ Tambah Baris QC</button>
        <button type="submit" class="btn-jfn-primary">Simpan Kebutuhan QC &amp; Aktifkan BOM</button>
      </div>
    </form>
  </section>
<?php endif; ?>
<?= $this->endSection() ?>
<?php if (! empty($canQcBom)): ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/ppic.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/ppic.js') ?: '1') ?>"></script>
<script>
(function () {
  const tbody = document.getElementById('qcL4Rows');
  const addBtn = document.getElementById('btnAddQcL4Row');
  if (!tbody || !addBtn) return;
  const reindex = () => {
    tbody.querySelectorAll('[data-qc-l4-row]').forEach((tr, i) => {
      const sel = tr.querySelector('select');
      const qty = tr.querySelector('input[type="number"]');
      if (sel) sel.name = 'items[' + i + '][item_id]';
      if (qty) qty.name = 'items[' + i + '][qty_per_unit]';
    });
  };
  addBtn.addEventListener('click', () => {
    const first = tbody.querySelector('[data-qc-l4-row]');
    if (!first) return;
    const clone = first.cloneNode(true);
    const sel = clone.querySelector('select');
    const qty = clone.querySelector('input[type="number"]');
    if (sel) sel.value = '';
    if (qty) qty.value = '';
    tbody.appendChild(clone);
    reindex();
  });
  tbody.addEventListener('click', (e) => {
    const rm = e.target.closest('[data-qc-l4-remove]');
    if (!rm) return;
    if (tbody.querySelectorAll('[data-qc-l4-row]').length <= 1) return;
    rm.closest('[data-qc-l4-row]')?.remove();
    reindex();
  });
})();
</script>
<?= $this->endSection() ?>
<?php endif; ?>
<?php if (empty($canQcBom)): ?><?= $this->section('scripts') ?><script src="<?= base_url('assets/js/ppic.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/ppic.js') ?: '1') ?>"></script><?= $this->endSection() ?><?php endif; ?>
