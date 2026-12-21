<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?= $this->endSection() ?>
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
      <span class="jfn-chip <?= ($detail['status'] ?? '') === 'ACTIVE' ? 'jfn-chip-green' : (($detail['status'] ?? '') === 'WAITING_QC' ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>"><?= esc($detail['status_label'] ?? 'Nonaktif') ?></span>
    </div>
    <p class="jfn-caption mt-1 mb-0"><?= esc((string) ($detail['notes'] ?: 'Resep terpadu per unit beserta cadangan perbaikan QC.')) ?></p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/bom/' . $detail['id'] . '/edit') ?>">Ubah BOM</a>
      <?php if (! empty($detail['eligible_for_default'])): ?>
        <?php $confirmDefault = ! empty($detail['active_version'])
            ? 'BOM v' . $detail['active_version'] . ' yang sekarang Default Aktif akan menjadi Nonaktif. PRO lama tidak berubah. PRO baru akan memakai BOM v' . $detail['version'] . '.'
            : 'Belum ada BOM Default Aktif untuk produk ini. PRO lama tidak berubah. PRO baru akan memakai BOM v' . $detail['version'] . '.'; ?>
        <form method="post" action="<?= site_url('production/bom/' . $detail['id'] . '/toggle') ?>" class="js-confirm-form m-0" data-confirm-title="Jadikan BOM v<?= esc((string) $detail['version']) ?> Default Aktif?" data-confirm-msg="<?= esc($confirmDefault, 'attr') ?>" data-confirm-ok="Ya, Jadikan Default" data-confirm-variant="primary">
          <?= csrf_field() ?>
          <input type="hidden" name="is_active" value="1">
          <button class="btn-jfn-secondary" type="submit">Jadikan Default</button>
        </form>
      <?php endif; ?>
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

<?php if (($detail['status'] ?? '') === 'INACTIVE' && empty($detail['eligible_for_default'])): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Belum layak menjadi Default Aktif:</strong> <?= esc(implode(' ', $detail['eligibility_errors'] ?? [])) ?></span>
  </div>
<?php elseif (($detail['status'] ?? '') === 'ACTIVE'): ?>
  <p class="jfn-caption mb-3">Versi ini adalah Default Aktif. Default hanya bisa diganti dengan menjadikan versi Nonaktif lain sebagai Default Aktif, agar produk tidak pernah kehilangan resep untuk PRO baru.</p>
<?php endif; ?>

<!-- KPI Summary Cards -->
<div class="d3-bom-kpi-grid">
    <?php if (! empty($canViewFinancials)): ?>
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
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Estimasi <?= esc(number_format($detail['qty'], 0, ',', '.')) ?> PCS</div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format($detail['estimated_hpp_total'], 2, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">Hasil simulasi kebutuhan</div>
    </div>
    <?php endif; ?>
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Komponen Resep</div>
      <div class="jfn-kpi-value"><?= esc((string) $totalItemsCount) ?> Item</div>
      <div class="jfn-kpi-caption">Tersebar di 4 tahap WO (L1-L4)</div>
    </div>
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">Pemakaian di PRO</div>
      <div class="jfn-kpi-value"><?= esc((string) $detail['used_by_pro']) ?> PRO</div>
      <div class="jfn-kpi-caption">Ubah BOM akan membuat versi baru</div>
    </div>
</div>

<!-- Simulasi Hitung Kebutuhan -->
<section class="jfn-card mb-3">
  <form method="get" class="ppic-estimate-form">
    <div>
      <label class="form-label jfn-label" for="qty">Simulasi Jumlah Produksi (PCS)</label>
      <input class="form-control" id="qty" name="qty" type="number" min="1" step="1" inputmode="numeric" data-jfn-int="1" value="<?= esc((string) (int) (float) $detail['qty']) ?>">
    </div>
    <button class="btn-jfn-primary" type="submit">Hitung Kebutuhan</button>
    <div class="jfn-caption"><?= ! empty($canViewFinancials) ? 'Masukkan jumlah rencana produksi untuk melihat proyeksi kebutuhan bahan dan biaya per komponen di bawah.' : 'Masukkan jumlah rencana produksi untuk melihat proyeksi kebutuhan bahan per komponen di bawah.' ?></div>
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
              <th scope="col">Item</th>
              <th scope="col">Jenis</th>
              <th scope="col" class="jfn-num">Resep Murni</th>
              <th scope="col" class="jfn-num">Cadangan Rework</th>
              <th scope="col" class="jfn-num">Total (<?= esc(number_format($detail['qty'], 0, ',', '.')) ?> PCS)</th>
              <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Subtotal Biaya</th><?php endif; ?>
              <th scope="col">Alur Gudang (SPBB)</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($detail['requirements'] as $row): ?>
            <tr>
              <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
              <td><span class="jfn-chip <?= $typeChip((string) $row['item_type']) ?>"><?= esc($typeLabel((string) $row['item_type'])) ?></span></td>
              <td class="jfn-num"><?= esc($fmtQty($row['qty_recipe'] ?? $row['qty_required'])) ?> <?= esc($row['unit_code']) ?></td>
              <td class="jfn-num"><?= (float) ($row['qty_reserve'] ?? 0) > 0 ? '<span class="text-warning-emphasis fw-semibold">+' . esc($fmtQty($row['qty_reserve'])) . ' ' . esc($row['unit_code']) . '</span>' : '-' ?></td>
              <td class="jfn-num fw-semibold"><?= esc($fmtQty($row['qty_required'])) ?> <?= esc($row['unit_code']) ?></td>
              <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold">Rp <?= esc(number_format($row['subtotal'], 2, ',', '.')) ?></td><?php endif; ?>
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
        <?php if (! empty($canViewFinancials)): ?><div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
          <span class="jfn-chip jfn-chip-green">Biaya Tahap: Rp <?= esc(number_format($level['estimated_cost_per_unit'], 2, ',', '.')) ?> / PCS</span>
        </div><?php endif; ?>
        <div class="jfn-table-wrap ppic-table-wrap">
          <table class="jfn-table ppic-table">
            <thead>
              <tr>
                <th scope="col">Item</th>
                <th scope="col">Jenis</th>
                <th scope="col" class="jfn-num">Takaran Resep / PCS</th>
                <th scope="col" class="jfn-num">Cadangan Rework</th>
                <th scope="col" class="jfn-num">Kebutuhan Total</th>
                <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Harga Standar</th>
                <th scope="col" class="jfn-num">Subtotal / PCS</th><?php endif; ?>
                <th scope="col">Keterangan</th>
              </tr>
            </thead>
            <tbody>
            <?php if (empty($level['items'])): ?>
              <tr>
                <td colspan="<?= ! empty($canViewFinancials) ? 8 : 6 ?>" class="text-center py-3 jfn-caption">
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
              <tr>
                <td><strong><?= esc($item['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($item['item_name']) ?></span></td>
                <td><span class="jfn-chip <?= $typeChip((string) $item['item_type']) ?>"><?= esc($typeLabel((string) $item['item_type'])) ?></span></td>
                <td class="jfn-num"><?= esc($fmtQty($item['qty_per_unit'])) ?> <?= esc($item['unit_code']) ?></td>
                <td class="jfn-num"><?= (float) ($item['reserve_pct'] ?? 0) > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtQty($item['reserve_pct'])) . '% (' . esc($fmtQty($item['qty_reserve_per_unit'] ?? $item['qty_reserve'] ?? 0)) . ' ' . esc($item['unit_code']) . ')</span>' : '-' ?></td>
                <td class="jfn-num"><?= esc($fmtQty($item['qty_required'])) ?> <?= esc($item['unit_code']) ?></td>
                <?php if (! empty($canViewFinancials)): ?><td class="jfn-num"><?= $item['active_standard_cost'] === null ? '<span class="text-danger">Belum ada harga aktif</span>' : 'Rp ' . esc(number_format($item['active_standard_cost'], 2, ',', '.')) ?></td>
                <td class="jfn-num fw-semibold"><?= $item['subtotal_per_unit'] === null ? '-' : 'Rp ' . esc(number_format($item['subtotal_per_unit'], 2, ',', '.')) ?></td><?php endif; ?>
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
              <th scope="col">Item Consumable QC</th>
              <th scope="col" class="d3-col-180">Takaran / PCS</th>
              <th scope="col" class="d3-col-80 text-end">Aksi</th>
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
                <input class="form-control form-control-sm text-end" name="items[<?= $idx ?>][qty_per_unit]" type="number" min="0.0001" step="0.0001" data-d3-decimals="4" required value="<?= esc((string) ($l4Row['qty_per_unit'] ?? ''), 'attr') ?>" placeholder="0.00">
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
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-bom-detail.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
<?php endif; ?>
