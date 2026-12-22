<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->endSection() ?>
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
    <a class="jfn-back-link" href="<?= site_url('qc/bom') ?>">Kembali ke Daftar Master BOM</a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1 mb-0"><?= esc($detail['item_code']) ?> - <?= esc($detail['item_name']) ?></h1>
      <span class="jfn-chip jfn-chip-gold">Versi <?= esc((string) $detail['version']) ?></span>
      <span class="jfn-chip <?= $detail['is_active'] ? 'jfn-chip-green' : (! empty($detail['awaiting_qc']) ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>">
        <?= $detail['is_active'] ? 'Aktif' : (! empty($detail['awaiting_qc']) ? 'Menunggu QC' : 'Nonaktif') ?>
      </span>
    </div>
    <p class="jfn-caption mt-1 mb-0"><?= esc((string) ($detail['notes'] ?: 'Resep terpadu per unit beserta cadangan perbaikan QC.')) ?></p>
    <p class="jfn-caption mt-1 mb-0">Dibuat: <strong><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($detail['created_at'] ?? null)) ?></strong> | Diperbarui: <strong><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($detail['updated_at'] ?? null)) ?></strong></p>
  </div>
</div>

<?php if (session()->getFlashdata('success')): ?>
  <div class="jfn-alert jfn-alert-success mb-3"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
  <div class="jfn-alert jfn-alert-danger mb-3"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php if (! empty($detail['awaiting_qc'])): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span>
      <strong>Menunggu QC Inspector:</strong>
      Lengkapi kebutuhan consumable Level 4 (WO-QC) pada form di bagian bawah halaman ini untuk mengaktifkan Master BOM.
    </span>
  </div>
<?php endif; ?>

<!-- KPI Summary Cards -->
<div class="row g-3 mb-3">
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--gold">
      <div class="jfn-kpi-title">Plafon HPP / PCS</div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format((float) $detail['estimated_hpp_per_unit'], 2, ',', '.')) ?></div>
      <div class="jfn-kpi-caption">Berdasarkan harga standar aktif</div>
    </div>
  </div>
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="jfn-kpi-card jfn-kpi-card--blue">
      <div class="jfn-kpi-title">Estimasi <?= esc(number_format((float) $detail['qty'], 0, ',', '.')) ?> PCS</div>
      <div class="jfn-kpi-value">Rp <?= esc(number_format((float) $detail['estimated_hpp_total'], 2, ',', '.')) ?></div>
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
      <div class="jfn-kpi-caption">Resep L1–L3 dikelola oleh PPIC</div>
    </div>
  </div>
</div>

<!-- Rincian Resep per Tahap L1-L4 (Baca Saja untuk L1-L3) -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Rincian Resep Master BOM (Tahap L1–L4)</h2>
      <p class="jfn-caption mb-0">Bagian L1–L3 diisi oleh PPIC (hanya baca). QC Inspector hanya mengisi bagian L4 (Inspeksi Mutu / WO-QC).</p>
    </div>
    <span class="jfn-chip jfn-chip-gray">L1–L3 Read-Only</span>
  </div>
  <div class="d-flex flex-column gap-3">
    <?php foreach (($detail['levels'] ?? []) as $level): ?>
      <?php $lno = (int) ($level['level_no'] ?? 0); ?>
      <div class="border rounded-3 p-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div>
            <strong>Tahap <?= $lno ?>: <?= esc((string) ($level['level_name'] ?? '-')) ?></strong>
          </div>
          <span class="jfn-chip <?= $lno === 4 ? 'jfn-chip-blue' : 'jfn-chip-gray' ?>">
            <?= $lno === 4 ? 'Diisi QC Inspector' : 'Diisi PPIC (Read-Only)' ?>
          </span>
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
              </tr>
            </thead>
            <tbody>
            <?php if (empty($level['items'])): ?>
              <tr>
                <td colspan="7" class="text-center py-3 jfn-caption">
                  <?php if ($lno === 4): ?>
                    <strong>Menunggu QC Inspector:</strong> Kebutuhan consumable L4 (WO-QC) belum diisi. Silakan isi pada form di bawah.
                  <?php else: ?>
                    Belum ada item pada tahap ini.
                  <?php endif; ?>
                </td>
              </tr>
            <?php endif; ?>
            <?php foreach (($level['items'] ?? []) as $item): ?>
              <tr>
                <td><strong><?= esc($item['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($item['item_name']) ?></span></td>
                <td><span class="jfn-chip <?= $typeChip((string) $item['item_type']) ?>"><?= esc($typeLabel((string) $item['item_type'])) ?></span></td>
                <td class="jfn-num"><?= esc($fmtQty($item['qty_per_unit'])) ?> <?= esc($item['unit_code']) ?></td>
                <td class="jfn-num"><?= (float) ($item['reserve_pct'] ?? 0) > 0 ? '<span class="jfn-chip jfn-chip-amber">+' . esc($fmtQty($item['reserve_pct'])) . '%</span>' : '-' ?></td>
                <td class="jfn-num"><?= esc($fmtQty($item['qty_required'])) ?> <?= esc($item['unit_code']) ?></td>
                <td class="jfn-num"><?= $item['active_standard_cost'] === null ? '<span class="text-danger">Belum ada harga</span>' : 'Rp ' . esc(number_format((float) $item['active_standard_cost'], 2, ',', '.')) ?></td>
                <td class="jfn-num fw-semibold"><?= $item['subtotal_per_unit'] === null ? '-' : 'Rp ' . esc(number_format((float) $item['subtotal_per_unit'], 2, ',', '.')) ?></td>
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
      <div class="jfn-alert jfn-alert-danger mb-3">
        <div><ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= esc($err) ?></li><?php endforeach; ?></ul></div>
      </div>
    <?php endif; ?>
    <form method="post" action="<?= site_url('qc/bom/' . (int) $detail['id'] . '/qc-items') ?>" class="js-confirm-form" data-jfn-lock-submit data-confirm-title="Simpan Kebutuhan QC &amp; Aktifkan BOM?" data-confirm-msg="Kebutuhan Level 4 (WO-QC) akan disimpan dan versi Master BOM ini langsung diaktifkan untuk PRO." data-confirm-ok="Ya, Simpan &amp; Aktifkan" data-confirm-variant="primary">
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
