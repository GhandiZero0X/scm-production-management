<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$typeLabel = static fn (string $t): string => match ($t) {
    'RM'            => 'Bahan Baku',
    'JASA'          => 'Jasa Utilitas',
    default         => $t,
};
$typeChip = static fn (string $t): string => match ($t) {
    'RM'            => 'jfn-chip-amber',
    'JASA'          => 'jfn-chip-blue',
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
    <?php if (! empty($detail['notes'])): ?><p class="jfn-caption mt-1 mb-0"><?= esc((string) $detail['notes']) ?></p><?php endif; ?>
    <p class="jfn-caption mt-1 mb-0">Dibuat: <strong><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($detail['created_at'] ?? null)) ?></strong></p>
  </div>
  <div class="jfn-page-actions ppic-actions">
    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/bom/' . $detail['id'] . '/edit') ?>">Buat Versi Baru</a>
      <?php if (! empty($detail['eligible_for_default'])): ?>
        <?php $confirmDefault = ! empty($detail['active_version'])
            ? 'BOM v' . $detail['active_version'] . ' menjadi Nonaktif. PRO baru memakai BOM v' . $detail['version'] . '. PRO lama tidak berubah.'
            : 'PRO baru memakai BOM v' . $detail['version'] . '. PRO lama tidak berubah.'; ?>
        <form method="post" action="<?= site_url('production/bom/' . $detail['id'] . '/toggle') ?>" class="js-confirm-form m-0" data-confirm-title="Jadikan BOM v<?= esc((string) $detail['version']) ?> Default Aktif?" data-confirm-msg="<?= esc($confirmDefault, 'attr') ?>" data-confirm-ok="Ya, Jadikan Default" data-confirm-variant="primary">
          <?= csrf_field() ?>
          <input type="hidden" name="is_active" value="1">
          <button class="btn-jfn-secondary" type="submit">Jadikan Default</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php if (! empty($detail['awaiting_activation'])): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Menunggu Aktivasi:</strong> BOM ini belum aktif dan belum bisa dipakai untuk PRO. PPIC dapat menjadikannya Default Aktif bila Level 1-3 lengkap dan layak.</span>
  </div>
<?php endif; ?>

<?php if (in_array(($detail['status'] ?? ''), ['INACTIVE', 'WAITING_QC'], true) && empty($detail['eligible_for_default'])): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Belum layak menjadi Default Aktif:</strong> <?= esc(implode(' ', $detail['eligibility_errors'] ?? [])) ?></span>
  </div>
<?php endif; ?>

<!-- KPI Summary Cards -->
<div class="d3-bom-kpi-grid">
    <?php if (! empty($canViewFinancials)): ?>
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">Plafon HPP / PCS</div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format($detail['estimated_hpp_per_unit'], 2, ',', '.')) ?></div>
      <?php $recHpp = (float) ($detail['estimated_hpp_recipe_per_unit'] ?? $detail['estimated_hpp_per_unit']); ?>
      <?php if ($recHpp < (float) $detail['estimated_hpp_per_unit']): ?>
      <div class="jfn-kpi-caption">Resep murni: <strong>Rp <?= esc(number_format($recHpp, 2, ',', '.')) ?></strong> / PCS</div>
      <?php endif; ?>
    </div>
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Estimasi <?= esc(number_format($detail['qty'], 0, ',', '.')) ?> PCS</div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format($detail['estimated_hpp_total'], 2, ',', '.')) ?></div>
    </div>
    <?php endif; ?>
    <div class="jfn-kpi-card jfn-kpi-card--green">
      <div class="jfn-kpi-title">Komponen Resep</div>
      <div class="jfn-kpi-value"><?= esc((string) $totalItemsCount) ?> Item</div>
    </div>
    <div class="jfn-kpi-card jfn-kpi-card--amber">
      <div class="jfn-kpi-title">Pemakaian di PRO</div>
      <div class="jfn-kpi-value"><?= esc((string) $detail['used_by_pro']) ?> PRO</div>
      <div class="jfn-kpi-caption">Versi ini tidak diedit, pembaruan membuat versi baru</div>
    </div>
</div>

<!-- Simulasi Hitung Kebutuhan -->
<section class="jfn-card mb-3">
  <form method="get" class="ppic-estimate-form">
    <div>
      <label class="form-label jfn-label" for="qty">Simulasi Produksi (PCS)</label>
      <input class="form-control" id="qty" name="qty" type="number" min="1" step="1" inputmode="numeric" data-jfn-int="1" value="<?= esc((string) (int) (float) $detail['qty']) ?>">
    </div>
    <button class="btn-jfn-primary" type="submit">Hitung Kebutuhan</button>
  </form>
</section>

<!-- Tab Interaktif: Ringkasan & Per Tahap L1-L3 -->
<section class="jfn-card">
  <ul class="nav nav-tabs mb-3" id="bomDetailTabs" role="tablist">
    <li class="nav-item" role="presentation">
      <button class="nav-link active fw-semibold" id="tab-summary-btn" data-bs-toggle="tab" data-bs-target="#tab-summary" type="button" role="tab">Ringkasan (<?= $totalItemsCount ?>)</button>
    </li>
    <?php foreach ($detail['levels'] as $level): ?>
      <?php $lno = (int) $level['level_no']; ?>
      <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold" id="tab-lvl-<?= $lno ?>-btn" data-bs-toggle="tab" data-bs-target="#tab-lvl-<?= $lno ?>" type="button" role="tab">
          L<?= $lno ?> <?= esc($level['level_name']) ?>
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
              <th scope="col" class="jfn-num">Cadangan</th>
              <th scope="col" class="jfn-num">Total (<?= esc(number_format($detail['qty'], 0, ',', '.')) ?> PCS)</th>
              <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Subtotal Biaya</th><?php endif; ?>
              <th scope="col">SPBB</th>
            </tr>
          </thead>
          <tbody>
          <?php if (($detail['requirements'] ?? []) === []): ?>
            <tr><td colspan="<?= ! empty($canViewFinancials) ? 7 : 6 ?>" class="jfn-empty-state">Belum ada komponen pada BOM ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($detail['requirements'] as $row): ?>
            <tr>
              <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
              <td><span class="jfn-chip <?= $typeChip((string) $row['item_type']) ?>"><?= esc($typeLabel((string) $row['item_type'])) ?></span></td>
              <td class="jfn-num"><?= esc($fmtQty($row['qty_recipe'] ?? $row['qty_required'])) ?> <?= esc($row['unit_code']) ?></td>
              <td class="jfn-num"><?= (float) ($row['qty_reserve'] ?? 0) > 0 ? '<span class="text-warning-emphasis fw-semibold">+' . esc($fmtQty($row['qty_reserve'])) . ' ' . esc($row['unit_code']) . '</span>' : '-' ?></td>
              <td class="jfn-num fw-semibold"><?= esc($fmtQty($row['qty_required'])) ?> <?= esc($row['unit_code']) ?></td>
              <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money fw-semibold">Rp <?= esc(number_format($row['subtotal'], 2, ',', '.')) ?></td><?php endif; ?>
              <td><?= $row['needs_spbb'] ? '<span class="jfn-chip jfn-chip-amber">Ya</span>' : '<span class="jfn-chip jfn-chip-gray">Tidak</span>' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Tab Per Level L1-L3 -->
    <?php foreach ($detail['levels'] as $level): ?>
      <?php $lno = (int) $level['level_no']; ?>
      <div class="tab-pane fade" id="tab-lvl-<?= $lno ?>" role="tabpanel">
        <?php if (! empty($canViewFinancials)): ?><div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
          <span class="jfn-chip jfn-chip-green">Biaya tahap Rp <?= esc(number_format($level['estimated_cost_per_unit'], 2, ',', '.')) ?> / PCS</span>
        </div><?php endif; ?>
        <div class="jfn-table-wrap ppic-table-wrap">
          <table class="jfn-table ppic-table">
            <thead>
              <tr>
                <th scope="col">Item</th>
                <th scope="col">Jenis</th>
                <th scope="col" class="jfn-num">Takaran / PCS</th>
                <th scope="col" class="jfn-num">Cadangan</th>
                <th scope="col" class="jfn-num">Total</th>
                <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num">Harga Standar</th>
                <th scope="col" class="jfn-num">Subtotal / PCS</th><?php endif; ?>
                <th scope="col">Keterangan</th>
              </tr>
            </thead>
            <tbody>
            <?php if (empty($level['items'])): ?>
              <tr>
                <td colspan="<?= ! empty($canViewFinancials) ? 8 : 6 ?>" class="text-center py-3 jfn-caption">
Belum ada item pada tahap ini.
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

<?= $this->endSection() ?>
