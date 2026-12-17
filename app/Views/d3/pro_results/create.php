<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$selProId = (int) ($old['pro_id'] ?? $selectedProId ?? 0);
$fmtRp    = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
$errPro   = null;
$errQty   = null;
foreach ($errors ?? [] as $errMsg) {
    $low = strtolower((string) $errMsg);
    if ($errPro === null && (str_contains($low, 'pro') || str_contains($low, 'work order'))) {
        $errPro = (string) $errMsg;
    } elseif ($errQty === null && (str_contains($low, 'qty') || str_contains($low, 'hasil') || str_contains($low, 'jumlah'))) {
        $errQty = (string) $errMsg;
    }
}
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/results') ?>">Kembali ke Daftar PRO Result</a>
    <h1 class="jfn-h1">Input PRO Result &amp; Kunci Snapshot HPP</h1>
    <p class="jfn-caption mt-1 mb-0">Production menginput hasil akhir hanya untuk PRO yang seluruh Work Order-nya (L1-L3 &amp; WO-QC) sudah Completed &amp; Lulus QC oleh QC Inspector.</p>
  </div>
  <span class="jfn-chip jfn-chip-green">Semua WO Lulus QC</span>
</div>

<?php if (! empty($errors)): ?>
  <div class="jfn-alert jfn-alert-danger mb-3"><div><strong>Periksa lagi:</strong><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div></div>
<?php endif; ?>

<?php if ($readyPros === []): ?>
  <div class="jfn-alert jfn-alert-warning mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong>Belum ada PRO yang siap diinput hasilnya.</strong> Semua Work Order (L1-L3 &amp; WO-QC) harus berstatus Selesai &amp; Lulus QC terlebih dahulu.</span>
    <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders') ?>">Pantau Status PRO &amp; WO</a>
  </div>
<?php endif; ?>

<form method="post" action="<?= site_url('production/results') ?>" class="js-confirm-form" data-jfn-lock-submit data-confirm-title="Simpan Hasil Produksi?" data-confirm-msg="Hasil produksi aktual dan biaya HPP bersih akan dikunci permanen lalu diteruskan ke QC Inspector." data-confirm-ok="Ya, Simpan &amp; Finalisasi" data-confirm-variant="primary">
  <?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-12 col-lg-7">
      <section class="jfn-info-card">
        <div class="jfn-card-header"><h2 class="jfn-h3">Form Pencatatan Hasil Akhir Produksi</h2></div>
        <div class="mb-3">
          <label class="form-label jfn-label" for="pro_id">Pilih PRO Siap Input Result <span class="jfn-required">*</span></label>
          <select class="form-select <?= $errPro !== null ? 'is-invalid' : '' ?>" id="pro_id" name="pro_id" required>
            <option value="">Pilih Production Order</option>
            <?php if ($selProId > 0 && ! in_array($selProId, array_map(static fn (array $pro): int => (int) $pro['id'], $readyPros), true)): ?><option value="<?= $selProId ?>" data-target="0" data-mat="0" data-ovh="0" data-spbb="0" data-left="0" data-net="0" selected>PRO terpilih #<?= $selProId ?> (tidak siap / tidak tersedia)</option><?php endif; ?>
            <?php foreach ($readyPros as $p): ?>
              <?php
              $net = max(0.0, (float) $p['total_hpp_material'] + (float) $p['total_hpp_overhead'] + (float) $p['total_hpp_spbb_lanjutan'] - (float) $p['total_hpp_leftover_deduction']);
              ?>
              <option value="<?= esc((string) $p['id']) ?>"
                data-target="<?= esc((string) (int) (float) $p['qty_target']) ?>"
                data-mat="<?= esc((string) $p['total_hpp_material']) ?>"
                data-ovh="<?= esc((string) $p['total_hpp_overhead']) ?>"
                data-spbb="<?= esc((string) $p['total_hpp_spbb_lanjutan']) ?>"
                data-left="<?= esc((string) $p['total_hpp_leftover_deduction']) ?>"
                data-net="<?= esc((string) $net) ?>"
                <?= $selProId === (int) $p['id'] ? 'selected' : '' ?>>
                <?= esc($p['pro_number'] . ' - ' . $p['item_code'] . ' (' . $p['item_name'] . ') | Target ' . number_format((float) $p['qty_target'], 0, ',', '.') . ' pcs') ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php if ($errPro !== null): ?><div class="invalid-feedback d-block"><?= esc($errPro) ?></div><?php endif; ?>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label jfn-label">Qty Target PRO</label>
            <div class="input-group">
              <input class="form-control" id="qtyTargetDisp" value="0" readonly>
              <span class="input-group-text">pcs</span>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label jfn-label" for="qty_produced">Qty Hasil Produksi Aktual <span class="jfn-required">*</span></label>
            <div class="input-group">
              <input class="form-control <?= $errQty !== null ? 'is-invalid' : '' ?>" id="qty_produced" name="qty_produced" type="number" min="1" max="99999999" step="1" inputmode="numeric" data-jfn-int="1" data-jfn-positive required value="<?= esc((string) ($old['qty_produced'] ?? '')) ?>">
              <span class="input-group-text">pcs</span>
            </div>
            <div class="form-text fw-semibold d-none" id="qtyDiffInfo"></div>
            <div class="invalid-feedback d-block d-none" id="qtyProducedErr"></div>
            <?php if ($errQty !== null): ?><div class="invalid-feedback d-block"><?= esc($errQty) ?></div><?php endif; ?>
          </div>
        </div>

        <div class="jfn-alert jfn-alert-warning mb-3 d-none" id="qtyVarianceWarn">
          <span><strong>Periksa kembali jumlah hasil:</strong> Qty hasil produksi aktual berbeda jauh dari target PRO (<span id="qtyVarianceText"></span>). Pastikan tidak salah ketik angka.</span>
        </div>

        <div class="jfn-alert jfn-alert-info mb-3">
          <span>Nilai HPP Bersih dikunci permanen setelah disimpan, status PRO Result menjadi <strong>Pending QC</strong> dan diteruskan ke QC Inspector untuk Inspection Report (IR).</span>
        </div>

        <div class="d-flex justify-content-end gap-2">
          <a class="btn-jfn-secondary" href="<?= site_url('production/results') ?>">Batal</a>
          <button type="submit" class="btn-jfn-primary" <?= $readyPros === [] ? 'disabled' : '' ?>>Simpan Hasil Produksi &amp; Finalisasi Biaya</button>
        </div>
      </section>
    </div>

    <div class="col-12 col-lg-5">
      <section class="jfn-info-card">
        <div class="jfn-card-header"><h2 class="jfn-h3">Preview Rekap HPP Bersih</h2><span class="jfn-chip jfn-chip-gold">Snapshot</span></div>
        <div class="d-flex justify-content-between py-2 border-bottom"><span>Bahan Fisik (RM)</span><strong id="pvMat">Rp 0,00</strong></div>
        <div class="d-flex justify-content-between py-2 border-bottom"><span>Jasa Utilitas (L1-L3)</span><strong id="pvOvh">Rp 0,00</strong></div>
        <div class="d-flex justify-content-between py-2 border-bottom"><span>SPBB Lanjutan</span><strong id="pvSpbb">Rp 0,00</strong></div>
        <div class="d-flex justify-content-between py-2 border-bottom text-success"><span>Pengurang Sisa WH-PROD</span><strong id="pvLeft">- Rp 0,00</strong></div>
        <div class="d-flex justify-content-between py-2 mt-2 fs-5"><strong>Total HPP Bersih</strong><strong id="pvNet">Rp 0,00</strong></div>
        <div class="d-flex justify-content-between py-1 text-muted"><span>Estimasi HPP / Unit Aktual</span><strong id="pvUnit">Rp 0,00 / pcs</strong></div>
      </section>
    </div>
  </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  const proSel = document.getElementById('pro_id');
  const qtyInp = document.getElementById('qty_produced');
  const fmt = (n) => 'Rp ' + (parseFloat(n || 0) || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const update = () => {
    const opt = proSel.options[proSel.selectedIndex];
    if (!opt || !opt.value) return;
    const target = opt.dataset.target || '0';
    document.getElementById('qtyTargetDisp').value = parseInt(target, 10).toLocaleString('id-ID');
    if (!qtyInp.value) qtyInp.value = target;
    const net = parseFloat(opt.dataset.net || '0') || 0;
    const rawQty = qtyInp.value.trim();
    const rawNum = parseFloat(rawQty);
    const qtyErrEl = document.getElementById('qtyProducedErr');
    let qtyErr = '';
    if (rawQty !== '' && (!Number.isFinite(rawNum) || rawNum < 1)) {
      qtyErr = 'Qty hasil produksi minimal 1 pcs.';
    } else if (Number.isFinite(rawNum) && rawNum > 99999999) {
      qtyErr = 'Qty hasil produksi maksimal 99.999.999 pcs.';
    }
    qtyInp.classList.toggle('is-invalid', qtyErr !== '');
    if (qtyErrEl) { qtyErrEl.textContent = qtyErr; qtyErrEl.classList.toggle('d-none', qtyErr === ''); }

    const produced = Math.max(1, Number.isFinite(rawNum) ? rawNum : 1);
    document.getElementById('pvMat').textContent = fmt(opt.dataset.mat);
    document.getElementById('pvOvh').textContent = fmt(opt.dataset.ovh);
    document.getElementById('pvSpbb').textContent = fmt(opt.dataset.spbb);
    document.getElementById('pvLeft').textContent = '- ' + fmt(opt.dataset.left);
    document.getElementById('pvNet').textContent = fmt(net);
    document.getElementById('pvUnit').textContent = fmt(net / produced) + ' / pcs';

    const targetNum = parseFloat(target || '0') || 0;
    const diffEl = document.getElementById('qtyDiffInfo');
    if (diffEl) {
      if (targetNum > 0 && rawQty !== '' && qtyErr === '' && Number.isFinite(rawNum)) {
        const diff = rawNum - targetNum;
        diffEl.classList.remove('d-none', 'text-success', 'text-warning', 'text-primary');
        if (diff === 0) {
          diffEl.textContent = 'Sesuai target PRO.';
          diffEl.classList.add('text-success');
        } else if (diff < 0) {
          diffEl.textContent = 'Selisih: -' + Math.abs(diff).toLocaleString('id-ID') + ' pcs dari target.';
          diffEl.classList.add('text-warning');
        } else {
          diffEl.textContent = 'Selisih: +' + diff.toLocaleString('id-ID') + ' pcs di atas target.';
          diffEl.classList.add('text-primary');
        }
      } else {
        diffEl.classList.add('d-none');
      }
    }
    const warnEl = document.getElementById('qtyVarianceWarn');
    const warnTxt = document.getElementById('qtyVarianceText');
    if (warnEl && warnTxt && targetNum > 0 && qtyInp.value !== '') {
      const ratio = Math.abs(produced - targetNum) / targetNum;
      if (ratio >= 0.2) {
        warnTxt.textContent = produced.toLocaleString('id-ID') + ' vs target ' + targetNum.toLocaleString('id-ID') + ' pcs';
        warnEl.classList.remove('d-none');
      } else {
        warnEl.classList.add('d-none');
      }
    } else if (warnEl) {
      warnEl.classList.add('d-none');
    }
  };
  proSel.addEventListener('change', () => { qtyInp.value = ''; update(); });
  qtyInp.addEventListener('input', update);
  update();
})();
</script>
<?= $this->endSection() ?>
