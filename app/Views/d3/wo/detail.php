<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') ?>">
<style>
  .wo-stepper { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
  @media (max-width: 991.98px) { .wo-stepper { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
  .wo-step-card { border: 1px solid var(--jfn-border); border-radius: var(--jfn-radius-control); padding: 10px 12px; background: #fff; display: block; text-decoration: none; color: inherit; }
  .wo-step-card.is-current { border-color: #E07A15; background: #FFF9F0; }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$wo            = $detail['wo'];
$siblings      = $detail['siblings'] ?? [];
$rmItems       = $detail['rm_items'] ?? [];
$jasaItems     = $detail['jasa_items'] ?? [];
$spbbDocs      = $detail['spbb_documents'] ?? [];
$whProdBatches = $detail['wh_prod_batches'] ?? [];
$qcInspections = $detail['qc_inspections'] ?? [];
$qcReqs        = $detail['qc_requirements'] ?? [];
$canRelease    = ! empty($detail['can_release']);
$canExecute    = $canManage && in_array($wo['status'], ['Released', 'In Progress', 'Rework'], true);
$canDoRelease  = $canManage && in_array($wo['status'], ['Draft', 'Pending Material'], true);

$fmtNum = static fn (mixed $v, int $dec = 0): string => number_format((float) ($v ?? 0), $dec, ',', '.');
$fmtRp  = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/work-orders') ?>">Kembali ke Daftar Work Order</a>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <h1 class="jfn-h1 mb-0"><?= esc($wo['wo_number']) ?></h1>
      <span class="jfn-chip jfn-chip-blue"><?= esc($wo['wo_type'] . ' - ' . $wo['level_name']) ?></span>
      <span class="jfn-chip <?= $wo['status'] === 'Completed' ? 'jfn-chip-green' : ($wo['status'] === 'Rework' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>"><?= esc($wo['status']) ?></span>
      <span class="jfn-chip <?= $wo['qc_status'] === 'LULUS' ? 'jfn-chip-green' : ($wo['qc_status'] === 'TIDAK_LULUS' ? 'jfn-chip-red' : 'jfn-chip-gray') ?>">QC: <?= esc($wo['qc_status']) ?></span>
    </div>
    <p class="jfn-caption mt-1 mb-0">
      PRO: <a href="<?= site_url('production/orders/' . $wo['pro_id']) ?>"><?= esc($wo['pro_number']) ?></a> |
      Produk: <strong><?= esc($wo['item_code'] . ' - ' . $wo['item_name']) ?></strong> |
      Target: <strong><?= esc($fmtNum($wo['qty_target'])) ?> pcs</strong>
    </p>
  </div>
  <div class="jfn-page-actions">
    <?php if ($canDoRelease): ?>
      <form method="post" action="<?= site_url('production/work-orders/' . $wo['id'] . '/release') ?>" class="js-confirm-form" data-jfn-lock-submit data-confirm-title="Rilis Work Order?" data-confirm-msg="Sistem akan mengecek ketersediaan stok bahan baku di gudang dan menerbitkan SPBB bila mencukupi." data-confirm-ok="Ya, Rilis WO" data-confirm-variant="primary">
        <?= csrf_field() ?>
        <button type="submit" class="btn-jfn-primary" <?= $canRelease ? '' : 'disabled title="WO tahap sebelumnya harus Completed & Lulus QC"' ?>>
          Rilis WO &amp; Cek Stok
        </button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if (! empty($errors)): ?><div class="jfn-alert jfn-alert-danger mb-3"><div><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div></div><?php endif; ?>

<!-- Stepper 4 Tahap WO -->
<div class="wo-stepper mb-3">
  <?php foreach ($siblings as $sib): ?>
    <a href="<?= site_url('production/work-orders/' . $sib['id']) ?>" class="wo-step-card <?= (int) $sib['id'] === (int) $wo['id'] ? 'is-current' : '' ?>">
      <div class="fw-bold small"><?= esc($sib['wo_type'] . ' - ' . $sib['level_name']) ?></div>
      <div class="jfn-caption"><?= esc($sib['status']) ?> | QC: <?= esc($sib['qc_status']) ?></div>
    </a>
  <?php endforeach; ?>
</div>

<?php if ($wo['status'] === 'Rework'): ?>
  <div class="jfn-alert jfn-alert-danger mb-3">
    <span><strong>Status Rework (QC Tidak Lulus):</strong> Perbaiki menggunakan bahan cadangan dari SPBB Awal di Gudang Produksi tanpa SPBB baru (kecuali cadangan habis). Setelah selesai, klik <em>Selesaikan WO (Kirim ke QC)</em> untuk inspeksi ulang.</span>
  </div>
<?php elseif ($canDoRelease && ! $canRelease): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Terkunci Gatekeeper QC:</strong> WO ini baru dapat dirilis setelah WO tahap sebelumnya berstatus <strong>Selesai</strong> dan <strong>Lulus QC</strong>.</span>
  </div>
<?php elseif ($wo['status'] === 'Pending Material'): ?>
  <div class="jfn-alert jfn-alert-warning mb-3">
    <span><strong>Menunggu Gudang (D2):</strong> WO sudah dirilis dan menunggu pemenuhan SPBB bahan baku oleh Warehouse Staff. Anda belum bisa mengeksekusi sebelum SPBB diposting.</span>
  </div>
<?php elseif ($wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'PENDING'): ?>
  <div class="jfn-alert jfn-alert-info mb-3">
    <span><strong>Menunggu QC Inspector (D4):</strong> Eksekusi WO sudah selesai. Saat ini tidak ada tindakan yang perlu dilakukan Produksi sampai hasil inspeksi QC keluar.</span>
  </div>
<?php elseif ($wo['status'] === 'Completed' && ($wo['qc_status'] ?? '') === 'LULUS'): ?>
  <div class="jfn-alert jfn-alert-success mb-3">
    <span><strong>WO Selesai &amp; Lulus QC:</strong> Tahap ini sudah tuntas dan membuka kunci untuk tahap Work Order berikutnya.</span>
  </div>
<?php endif; ?>

<?php if ($qcInspections !== []): ?>
  <section class="jfn-info-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Riwayat &amp; Catatan Temuan QC In-Process</h2></div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead><tr><th>No. QCI</th><th>Urutan</th><th>Hasil</th><th>Catatan / Temuan QC</th></tr></thead>
        <tbody>
        <?php foreach ($qcInspections as $qci): ?>
          <tr>
            <td><span class="jfn-doc-pill jfn-doc-qc"><?= esc($qci['qci_number'] ?? '-') ?></span></td>
            <td>#<?= esc((string) ($qci['check_sequence'] ?? 1)) ?></td>
            <td><span class="jfn-chip <?= ($qci['result_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : 'jfn-chip-red' ?>"><?= esc($qci['result_status'] ?? '-') ?></span></td>
            <td><?= esc($qci['notes'] ?? $qci['findings'] ?? '-') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>

<form method="post" action="<?= site_url('production/work-orders/' . $wo['id'] . '/execute') ?>" id="woExecuteForm" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit>
  <?= csrf_field() ?>
  <input type="hidden" name="submit_action" id="woSubmitAction" value="save_progress">

  <div class="row g-3 mb-3">
    <!-- Realisasi Output & Operator -->
    <div class="col-12 col-lg-5">
      <section class="jfn-info-card h-100">
        <div class="jfn-card-header"><h2 class="jfn-h3">Realisasi Eksekusi &amp; Operator</h2></div>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label jfn-label">Qty Target</label>
            <div class="input-group">
              <input class="form-control" value="<?= esc($fmtNum($wo['qty_target'])) ?>" readonly>
              <span class="input-group-text">pcs</span>
            </div>
          </div>
          <div class="col-6">
            <label class="form-label jfn-label" for="qty_output">Qty Output Aktual</label>
            <div class="input-group">
              <input class="form-control" id="qty_output" name="qty_output" type="number" min="0" step="1" value="<?= esc((string) (int) (float) ($wo['qty_output'] ?: $wo['qty_target'])) ?>" <?= $canExecute ? '' : 'readonly' ?>>
              <span class="input-group-text">pcs</span>
            </div>
          </div>
          <div class="col-6">
            <label class="form-label jfn-label" for="started_at">Waktu Mulai</label>
            <input class="form-control" id="started_at" name="started_at" type="datetime-local" value="<?= esc($wo['started_at'] ? date('Y-m-d\TH:i', strtotime((string) $wo['started_at'])) : date('Y-m-d\TH:i')) ?>" <?= $canExecute ? '' : 'readonly' ?>>
          </div>
          <div class="col-6">
            <label class="form-label jfn-label" for="completed_at">Waktu Selesai</label>
            <input class="form-control" id="completed_at" name="completed_at" type="datetime-local" value="<?= esc($wo['completed_at'] ? date('Y-m-d\TH:i', strtotime((string) $wo['completed_at'])) : date('Y-m-d\TH:i')) ?>" <?= $canExecute ? '' : 'readonly' ?>>
          </div>
          <div class="col-12">
            <label class="form-label jfn-label" for="operator_name">Operator Pelaksana</label>
            <input class="form-control" id="operator_name" name="operator_name" value="<?= esc((string) ($wo['operator_name'] ?: ($userName ?? ''))) ?>" <?= $canExecute ? '' : 'readonly' ?>>
          </div>
          <div class="col-12">
            <label class="form-label jfn-label" for="execution_notes">Catatan Eksekusi / Perbaikan</label>
            <textarea class="form-control" id="execution_notes" name="execution_notes" rows="2" maxlength="500" <?= $canExecute ? '' : 'readonly' ?>><?= esc((string) ($wo['execution_notes'] ?? '')) ?></textarea>
          </div>
        </div>
      </section>
    </div>

    <!-- Pemakaian Jasa Utilitas (meter_start & meter_end) -->
    <div class="col-12 col-lg-7">
      <section class="jfn-info-card h-100">
        <div class="jfn-card-header">
          <h2 class="jfn-h3">Pemakaian Jasa Utilitas (Meter Awal &amp; Akhir)</h2>
          <span class="jfn-caption">Non-gudang &amp; non-SPBB</span>
        </div>
        <div class="jfn-table-wrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th>Utilitas</th>
                <th>Meter Awal</th>
                <th>Meter Akhir</th>
                <th class="jfn-num">Pemakaian</th>
                <th class="jfn-num">Harga Std</th>
                <th class="jfn-num">Subtotal</th>
              </tr>
            </thead>
            <tbody>
            <?php if ($jasaItems === []): ?>
              <tr><td colspan="6" class="text-center jfn-caption">Tidak ada komponen jasa utilitas pada tahap ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($jasaItems as $j): ?>
              <tr data-jasa-row data-std-cost="<?= esc((string) $j['standard_cost_snapshot']) ?>">
                <td><strong><?= esc($j['item_name']) ?></strong><br><span class="jfn-caption"><?= esc($j['item_code']) ?> (<?= esc($j['unit_code']) ?>)</span></td>
                <td style="width:110px;"><input class="form-control form-control-sm meter-start" name="jasa[<?= (int) $j['id'] ?>][meter_start]" type="number" min="0" step="0.0001" value="<?= esc((string) ($j['meter_start'] ?? '')) ?>" <?= $canExecute ? '' : 'readonly' ?>></td>
                <td style="width:110px;"><input class="form-control form-control-sm meter-end" name="jasa[<?= (int) $j['id'] ?>][meter_end]" type="number" min="0" step="0.0001" value="<?= esc((string) ($j['meter_end'] ?? '')) ?>" <?= $canExecute ? '' : 'readonly' ?>></td>
                <td class="jfn-num jasa-used"><?= esc($fmtNum($j['qty_consumed'], 2)) ?> <?= esc($j['unit_code']) ?></td>
                <td class="jfn-num"><?= esc($fmtRp($j['standard_cost_snapshot'])) ?></td>
                <td class="jfn-num fw-semibold jasa-sub"><?= esc($fmtRp($j['subtotal_cost'])) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </div>

  <!-- Bahan Baku Fisik & Sisa Layak Pakai WH-PROD -->
  <section class="jfn-info-card mb-3">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">Bahan Baku Fisik &amp; Sisa Layak Pakai (WH-PROD)</h2>
      <span class="jfn-caption">Sisa layak pakai tetap di WH-PROD sebagai saldo FEFO dan mengurangi HPP</span>
    </div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead>
          <tr>
            <th>Bahan Baku</th>
            <th class="jfn-num">Kebutuhan (Resep)</th>
            <th class="jfn-num">Dari Sisa WH-PROD</th>
            <th class="jfn-num">Sisa Akhir Layak Pakai</th>
            <th class="jfn-num">Terpakai</th>
            <th class="jfn-num">Subtotal Biaya</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($rmItems === []): ?>
          <tr><td colspan="6" class="text-center jfn-caption"><?= $wo['wo_type'] === 'QC' ? 'Lihat daftar Kebutuhan Consumable WO-QC di bawah.' : 'Tidak ada bahan fisik pada tahap ini.' ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rmItems as $rm): ?>
          <tr>
            <td><strong><?= esc($rm['item_code']) ?></strong> - <?= esc($rm['item_name']) ?> (<?= esc($rm['unit_code']) ?>)</td>
            <td class="jfn-num"><?= esc($fmtNum($rm['qty_required'], 4)) ?></td>
            <td class="jfn-num"><?= esc($fmtNum($rm['qty_from_wh_prod'], 4)) ?></td>
            <td style="width:150px;"><input class="form-control form-control-sm text-end wo-leftover-input" name="rm[<?= (int) $rm['id'] ?>][qty_leftover]" type="number" min="0" step="0.0001" data-max-leftover="<?= esc((string) ((float) ($rm['qty_required'] ?? 0) + (float) ($rm['qty_from_wh_prod'] ?? 0))) ?>" value="<?= esc((string) $rm['qty_leftover']) ?>" <?= $canExecute ? '' : 'readonly' ?>></td>
            <td class="jfn-num"><?= esc($fmtNum($rm['qty_consumed'], 4)) ?></td>
            <td class="jfn-num fw-semibold"><?= esc($fmtRp($rm['subtotal_cost'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($canExecute): ?>
      <div class="jfn-card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
        <?php if ($wo['wo_type'] !== 'QC'): ?>
          <a href="<?= site_url('production/spbb-requests/create?wo_id=' . (int) $wo['id']) ?>" class="btn-jfn-danger-outline btn-jfn-sm">+ Ajukan SPBB Lanjutan</a>
        <?php else: ?>
          <span></span>
        <?php endif; ?>
        <div class="d-flex gap-2">
          <button type="submit" name="submit_action" value="save_progress" class="btn-jfn-secondary" onclick="document.getElementById('woSubmitAction').value='save_progress'">Simpan Progres</button>
          <button type="button" id="btnCompleteWo" class="btn-jfn-primary">Selesaikan WO (Kirim ke QC)</button>
        </div>
      </div>
    <?php endif; ?>
  </section>
</form>

<?php if ($qcReqs !== []): ?>
  <section class="jfn-info-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Kebutuhan Consumable WO-QC (API-29)</h2></div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead><tr><th>Item</th><th class="jfn-num">Qty Dibutuhkan</th></tr></thead>
        <tbody>
        <?php foreach ($qcReqs as $qr): ?>
          <tr><td><?= esc(($qr['item_code'] ?? '') . ' - ' . ($qr['item_name'] ?? '')) ?></td><td class="jfn-num"><?= esc($fmtNum($qr['qty_required'] ?? 0, 4)) ?> <?= esc($qr['unit_code'] ?? '') ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>

<!-- Info Batch Sisa WH-PROD (Tampilkan Expired Date & Blokir Expired) -->
<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Saldo Batch di WH-PROD (Informasi Tanggal Kedaluwarsa FEFO)</h2>
    <span class="jfn-caption">Bahan berstatus EXPIRED diblokir otomatis dari pemakaian produksi</span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead><tr><th>Item</th><th>Batch</th><th>Tgl Kedaluwarsa</th><th>Status Umur</th><th class="jfn-num">Saldo</th></tr></thead>
      <tbody>
      <?php if ($whProdBatches === []): ?>
        <tr><td colspan="5" class="text-center jfn-caption">Belum ada saldo batch di WH-PROD.</td></tr>
      <?php endif; ?>
      <?php foreach ($whProdBatches as $b): ?>
        <?php $age = (string) ($b['age_status'] ?? 'AKTIF'); ?>
        <tr>
          <td><?= esc(($b['item_code'] ?? '') . ' - ' . ($b['item_name'] ?? '')) ?></td>
          <td><span class="jfn-doc-pill jfn-doc-code"><?= esc($b['batch_number'] ?? '-') ?></span></td>
          <td><?= esc($b['expired_date'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $age === 'EXPIRED' ? 'jfn-chip-red' : ($age === 'NEAR_EXPIRY' ? 'jfn-chip-amber' : 'jfn-chip-green') ?>"><?= esc($age) ?></span></td>
          <td class="jfn-num"><?= esc($fmtNum($b['qty_on_hand'] ?? 0, 4)) ?> <?= esc($b['unit_code'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Timeline Kronologis WO -->
<section class="jfn-info-card mt-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Kronologi Work Order</h2>
    <span class="jfn-caption">Jejak waktu eksekusi &amp; pemeriksaan QC</span>
  </div>
  <div class="row g-2 small">
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Dirilis</div>
        <div class="fw-semibold"><?= ! empty($wo['released_at']) ? esc(date('d/m/Y H:i', strtotime((string) $wo['released_at']))) : 'Belum dirilis' ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Mulai Dikerjakan</div>
        <div class="fw-semibold"><?= ! empty($wo['started_at']) ? esc(date('d/m/Y H:i', strtotime((string) $wo['started_at']))) : '-' ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Selesai Dikerjakan</div>
        <div class="fw-semibold"><?= ! empty($wo['completed_at']) ? esc(date('d/m/Y H:i', strtotime((string) $wo['completed_at']))) : '-' ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Pelaksana</div>
        <div class="fw-semibold"><?= esc((string) ($wo['operator_name'] ?: '-')) ?></div>
      </div>
    </div>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  document.querySelectorAll('tr[data-jasa-row]').forEach(tr => {
    const startEl = tr.querySelector('.meter-start');
    const endEl = tr.querySelector('.meter-end');
    const usedEl = tr.querySelector('.jasa-used');
    const subEl = tr.querySelector('.jasa-sub');
    const stdCost = parseFloat(tr.dataset.stdCost || '0') || 0;
    const recalc = () => {
      const s = parseFloat(startEl?.value || '');
      const e = parseFloat(endEl?.value || '');
      const hasBoth = Number.isFinite(s) && Number.isFinite(e);
      if (hasBoth && e < s) {
        endEl?.classList.add('is-invalid');
        if (usedEl) usedEl.innerHTML = '<span class="text-danger small fw-semibold">Meter akhir &lt; awal</span>';
        if (subEl) subEl.textContent = '-';
      } else {
        endEl?.classList.remove('is-invalid');
        if (hasBoth && e >= s) {
          const used = e - s;
          const sub = used * stdCost;
          if (usedEl) usedEl.textContent = used.toLocaleString('id-ID', { maximumFractionDigits: 2 });
          if (subEl) subEl.textContent = 'Rp ' + sub.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
      }
    };
    startEl?.addEventListener('input', recalc);
    endEl?.addEventListener('input', recalc);
    recalc();
  });

  const completeBtn = document.getElementById('btnCompleteWo');
  const execForm = document.getElementById('woExecuteForm');
  const actionInput = document.getElementById('woSubmitAction');

  const hasInvalidMeters = () => {
    let invalidEl = null;
    let errToast = 'Meter akhir tidak boleh lebih kecil dari meter awal.';

    document.querySelectorAll('tr[data-jasa-row]').forEach(tr => {
      const s = parseFloat(tr.querySelector('.meter-start')?.value || '');
      const eEl = tr.querySelector('.meter-end');
      const e = parseFloat(eEl?.value || '');
      if (Number.isFinite(s) && Number.isFinite(e) && e < s) {
        eEl?.classList.add('is-invalid');
        if (!invalidEl) invalidEl = eEl;
      }
    });

    const startTimeEl = document.getElementById('started_at');
    const endTimeEl = document.getElementById('completed_at');
    if (startTimeEl?.value && endTimeEl?.value && endTimeEl.value < startTimeEl.value) {
      endTimeEl.classList.add('is-invalid');
      if (!invalidEl) {
        invalidEl = endTimeEl;
        errToast = 'Waktu selesai tidak boleh lebih awal dari waktu mulai.';
      }
    }

    document.querySelectorAll('.wo-leftover-input').forEach(inp => {
      const maxVal = parseFloat(inp.getAttribute('data-max-leftover') || '0');
      const curVal = parseFloat(inp.value || '0');
      if (Number.isFinite(maxVal) && maxVal > 0 && Number.isFinite(curVal) && curVal > maxVal) {
        inp.classList.add('is-invalid');
        if (!invalidEl) {
          invalidEl = inp;
          errToast = 'Sisa akhir layak pakai tidak boleh melebihi total bahan keluar.';
        }
      }
    });

    if (invalidEl) {
      invalidEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
      invalidEl.focus();
      window.JfnERP?.toast?.(errToast, 'warning');
      return true;
    }
    return false;
  };

  document.getElementById('started_at')?.addEventListener('change', () => document.getElementById('completed_at')?.classList.remove('is-invalid'));
  document.getElementById('completed_at')?.addEventListener('change', () => {
    const s = document.getElementById('started_at')?.value;
    const eEl = document.getElementById('completed_at');
    if (s && eEl?.value && eEl.value < s) eEl.classList.add('is-invalid');
    else eEl?.classList.remove('is-invalid');
  });
  document.querySelectorAll('.wo-leftover-input').forEach(inp => {
    inp.addEventListener('input', () => {
      const maxVal = parseFloat(inp.getAttribute('data-max-leftover') || '0');
      const curVal = parseFloat(inp.value || '0');
      if (Number.isFinite(maxVal) && maxVal > 0 && Number.isFinite(curVal) && curVal > maxVal) inp.classList.add('is-invalid');
      else inp.classList.remove('is-invalid');
    });
  });

  if (execForm) {
    const draftKey = 'jfn_wo_draft_<?= (int) $wo['id'] ?>';
    if (<?= $canExecute ? 'true' : 'false' ?>) {
      try {
        const saved = sessionStorage.getItem(draftKey);
        if (saved) {
          const data = JSON.parse(saved);
          Object.entries(data).forEach(([k, v]) => {
            const el = execForm.querySelector(`[name="${CSS.escape(k)}"]`);
            if (el && !el.readOnly && !el.disabled && el.type !== 'hidden') el.value = v;
          });
        }
      } catch (_) {}

      execForm.addEventListener('input', () => {
        try {
          const payload = {};
          execForm.querySelectorAll('input[name], textarea[name]').forEach(el => {
            if (!el.readOnly && !el.disabled && el.type !== 'hidden' && el.name !== '<?= esc(csrf_token()) ?>') {
              payload[el.name] = el.value;
            }
          });
          sessionStorage.setItem(draftKey, JSON.stringify(payload));
        } catch (_) {}
      });
    }

    execForm.addEventListener('submit', (e) => {
      if (hasInvalidMeters()) {
        e.preventDefault();
        execForm.dataset.jfnSubmitting = 'false';
        return;
      }
      try { sessionStorage.removeItem(draftKey); } catch (_) {}
    });
  }

  if (completeBtn && execForm && actionInput) {
    completeBtn.addEventListener('click', async () => {
      if (hasInvalidMeters() || !execForm.reportValidity()) return;
      const ok = window.JfnERP?.confirm
        ? await window.JfnERP.confirm({
            title: 'Selesaikan Work Order?',
            message: 'WO akan ditandai selesai dan dikirim ke QC Inspector untuk pemeriksaan mutu.',
            confirmText: 'Ya, Selesaikan WO',
            cancelText: 'Periksa Lagi',
            variant: 'primary',
          })
        : window.confirm('Selesaikan Work Order dan kirim ke QC Inspector?');
      if (!ok) return;
      actionInput.value = 'complete';
      delete execForm.dataset.jfnDirty;
      execForm.dataset.jfnSubmitting = 'true';
      try { sessionStorage.removeItem('jfn_wo_draft_<?= (int) $wo['id'] ?>'); } catch (_) {}
      execForm.submit();
    });
  }
})();
</script>
<?= $this->endSection() ?>
