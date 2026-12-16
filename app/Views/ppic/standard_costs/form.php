<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/ppic.css') ?: '1') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$isEdit      = $detail !== null;
$value       = static fn (string $key, mixed $fallback = ''): mixed => $old[$key] ?? $fallback;
$activeCosts = $activeCosts ?? [];
$errItem     = null;
$errCost     = null;
$errDate     = null;
foreach ($errors ?? [] as $errMsg) {
    $low = strtolower((string) $errMsg);
    if ($errItem === null && str_contains($low, 'item')) {
        $errItem = (string) $errMsg;
    } elseif ($errCost === null && (str_contains($low, 'harga') || str_contains($low, 'cost'))) {
        $errCost = (string) $errMsg;
    } elseif ($errDate === null && (str_contains($low, 'tanggal') || str_contains($low, 'date'))) {
        $errDate = (string) $errMsg;
    }
}
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('master/standard-costs') ?>">Kembali ke Daftar Harga Standar</a>
    <h1 class="jfn-h1"><?= $isEdit ? 'Ubah Harga Standar Item' : 'Tambah Harga Standar Item' ?></h1>
    <p class="jfn-caption mt-1 mb-0">Atur harga acuan HPP per item secara bertahap. Harga aktif sebelumnya otomatis tersimpan sebagai riwayat.</p>
  </div>
  <span class="jfn-chip jfn-chip-amber">Khusus PPIC Manager</span>
</div>

<?php if (! empty($errors)): ?>
  <div class="jfn-alert jfn-alert-danger mb-3">
    <div><strong>Periksa lagi:</strong><ul class="mb-0"><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach; ?></ul></div>
  </div>
<?php endif; ?>

<form method="post" action="<?= $isEdit ? site_url('master/standard-costs/' . $detail['id'] . '/update') : site_url('master/standard-costs') ?>" id="standardCostForm" data-jfn-lock-submit>
  <?= csrf_field() ?>
  <div class="row g-3">
    <!-- Kolom Kiri: 3 Langkah Terstruktur -->
    <div class="col-12 col-lg-8">
      <!-- Langkah 1: Pilih Item -->
      <section class="ppic-step-section">
        <div class="ppic-step-badge"><span>1</span> Pilih Item (Bahan Baku / Jasa / QC)</div>
        <div class="row g-3 align-items-end">
          <div class="col-12 col-md-9">
            <label class="form-label jfn-label" for="item_id">Item <span class="jfn-required">*</span></label>
            <select class="form-select <?= $errItem !== null ? 'is-invalid' : '' ?>" id="item_id" name="item_id" required>
              <option value="">Pilih item...</option>
              <?php $selectedItemId = (int) $value('item_id', $detail['item_id'] ?? 0); if ($selectedItemId > 0 && ! in_array($selectedItemId, array_map(static fn (array $item): int => (int) $item['id'], $items), true)): ?><option value="<?= $selectedItemId ?>" data-unit="" data-code="" data-name="Item terpilih #<?= $selectedItemId ?>" data-type="" data-active-raw="" data-active-cost="" data-active-date="" selected>Item terpilih #<?= $selectedItemId ?> (tidak tersedia)</option><?php endif; ?>
              <?php foreach ($items as $item):
                $itemId = (int) $item['id'];
                $selected = (int) $value('item_id', $detail['item_id'] ?? 0) === $itemId;
                $cur = $activeCosts[$itemId] ?? null;
              ?>
                <option value="<?= esc((string) $itemId) ?>"
                  data-unit="<?= esc($item['unit_code'], 'attr') ?>"
                  data-code="<?= esc($item['code'], 'attr') ?>"
                  data-name="<?= esc($item['name'], 'attr') ?>"
                  data-type="<?= esc($item['item_type'], 'attr') ?>"
                  data-active-raw="<?= esc($cur ? (string) (float) $cur['standard_cost'] : '') ?>"
                  data-active-cost="<?= esc($cur ? number_format((float) $cur['standard_cost'], 2, ',', '.') : '') ?>"
                  data-active-date="<?= esc($cur ? date('d/m/Y', strtotime((string) $cur['effective_date'])) : '') ?>"
                  <?= $selected ? 'selected' : '' ?>>
                  <?= esc($item['code'] . ' - ' . $item['name'] . ' (' . $item['item_type'] . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if ($errItem !== null): ?><div class="invalid-feedback d-block"><?= esc($errItem) ?></div><?php endif; ?>
          </div>
          <div class="col-12 col-md-3">
            <label class="form-label jfn-label" for="unit_display">Satuan Dasar</label>
            <input class="form-control text-center fw-semibold" id="unit_display" value="<?= esc($detail['unit_code'] ?? '') ?>" readonly placeholder="-">
          </div>
        </div>
      </section>

      <!-- Langkah 2: Tetapkan Harga Baru -->
      <section class="ppic-step-section">
        <div class="ppic-step-badge"><span>2</span> Tetapkan Harga Standar Baru</div>
        <div class="row g-3 align-items-end">
          <div class="col-12 col-md-8">
            <label class="form-label jfn-label" for="standard_cost">Nominal Harga Standar <span class="jfn-required">*</span></label>
            <div class="input-group">
              <span class="input-group-text fw-semibold">Rp</span>
              <input class="form-control <?= $errCost !== null ? 'is-invalid' : '' ?>" id="standard_cost" name="standard_cost" type="number" min="0.01" step="0.01" inputmode="decimal" data-jfn-positive required value="<?= esc((string) $value('standard_cost', $detail['standard_cost'] ?? '')) ?>" placeholder="0.00">
              <span class="input-group-text" id="costUnitSuffix">/ satuan</span>
            </div>
            <?php if ($errCost !== null): ?><div class="invalid-feedback d-block"><?= esc($errCost) ?></div><?php endif; ?>
            <p class="jfn-caption mt-1 mb-0">Masukkan harga per 1 satuan dasar item (wajib lebih besar dari 0).</p>
          </div>
          <div class="col-12 col-md-4">
            <div class="p-2 rounded-3 border bg-light text-center">
              <div class="jfn-caption">Perubahan Harga</div>
              <div class="fw-bold" id="priceDeltaPill">-</div>
            </div>
          </div>
        </div>
      </section>

      <!-- Langkah 3: Jadwal Berlaku & Aktivasi -->
      <section class="ppic-step-section">
        <div class="ppic-step-badge"><span>3</span> Jadwal Berlaku &amp; Aktivasi</div>
        <div class="row g-3">
          <div class="col-12 col-md-6">
            <label class="form-label jfn-label" for="effective_date">Tanggal Mulai Berlaku <span class="jfn-required">*</span></label>
            <input class="form-control <?= $errDate !== null ? 'is-invalid' : '' ?>" id="effective_date" name="effective_date" type="date" required value="<?= esc((string) $value('effective_date', $detail['effective_date'] ?? date('Y-m-d'))) ?>">
            <?php if ($errDate !== null): ?><div class="invalid-feedback d-block"><?= esc($errDate) ?></div><?php endif; ?>
            <p class="jfn-caption mt-1 mb-0">Tanggal sesudah hari ini disimpan sebagai harga terjadwal (belum aktif).</p>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label jfn-label">Status Pengaktifan</label>
            <div class="p-3 rounded-3 border bg-light-subtle d-flex align-items-start gap-2">
              <input type="hidden" name="is_active" value="0"><input class="form-check-input mt-1" type="checkbox" id="is_active" name="is_active" value="1" <?= $value('is_active', $detail['is_active'] ?? true) ? 'checked' : '' ?>>
              <div>
                <label class="form-check-label fw-semibold" for="is_active">Aktifkan harga ini</label>
                <p class="jfn-caption mb-0">Harga aktif sebelumnya otomatis masuk riwayat.</p>
              </div>
            </div>
          </div>
        </div>

        <div class="jfn-card-footer d-flex justify-content-between mt-3">
          <a class="btn-jfn-secondary" href="<?= site_url('master/standard-costs') ?>">Batal</a>
          <button class="btn-jfn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan Harga' : 'Simpan Harga Standar' ?></button>
        </div>
      </section>
    </div>

    <!-- Kolom Kanan: Perbandingan Harga Live -->
    <div class="col-12 col-lg-4">
      <section class="jfn-info-card ppic-sticky-summary mb-3">
        <div class="jfn-card-header">
          <h2 class="jfn-h3">Perbandingan Harga Item</h2>
          <span class="jfn-chip jfn-chip-green" id="activeSummaryBadge">Referensi</span>
        </div>
        <div id="activeSummaryBody" class="small">
          <p class="jfn-caption mb-0">Pilih item di Langkah 1 untuk melihat perbandingan harga aktif vs harga baru.</p>
        </div>
        <div class="mt-3 pt-3 border-top">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <span class="jfn-caption">Harga Baru Diajukan</span>
            <strong class="fs-6 text-dark" id="previewNewCost">Rp 0,00</strong>
          </div>
          <div class="d-flex justify-content-between align-items-center">
            <span class="jfn-caption">Status Berlaku</span>
            <span class="jfn-chip jfn-chip-blue" id="previewScheduleChip">Langsung Aktif</span>
          </div>
        </div>
      </section>

      <section class="jfn-info-card">
        <div class="jfn-card-header">
          <h2 class="jfn-h3">Aturan Validasi &amp; Snapshot</h2>
        </div>
        <ul class="jfn-caption ps-3 mb-0">
          <li>Harga standar wajib lebih besar dari Rp 0.</li>
          <li>Satu item hanya memiliki satu harga aktif pada satu waktu.</li>
          <li>PRO yang sudah berjalan memakai snapshot harga saat PRO dibuat dan tidak berubah.</li>
        </ul>
      </section>
    </div>
  </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/ppic.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/ppic.js') ?: '1') ?>"></script>
<script>
  (function () {
    const sel = document.getElementById('item_id');
    const costInput = document.getElementById('standard_cost');
    const dateInput = document.getElementById('effective_date');
    const activeCheck = document.getElementById('is_active');
    const unitSuffix = document.getElementById('costUnitSuffix');
    const deltaPill = document.getElementById('priceDeltaPill');
    const previewNew = document.getElementById('previewNewCost');
    const previewSched = document.getElementById('previewScheduleChip');
    const body = document.getElementById('activeSummaryBody');
    const badge = document.getElementById('activeSummaryBadge');
    if (!sel || !body || !badge) return;

    const fmtRp = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const render = () => {
      const opt = sel.options[sel.selectedIndex];
      const newVal = parseFloat(costInput?.value || '');
      const hasNew = Number.isFinite(newVal) && newVal > 0;
      if (previewNew) previewNew.textContent = hasNew ? fmtRp(newVal) : 'Rp 0,00';

      const todayStr = new Date().toISOString().slice(0, 10);
      const effDate = dateInput?.value || todayStr;
      if (previewSched) {
        if (!activeCheck?.checked) {
          previewSched.className = 'jfn-chip jfn-chip-gray';
          previewSched.textContent = 'Nonaktif (Arsip)';
        } else if (effDate > todayStr) {
          previewSched.className = 'jfn-chip jfn-chip-amber';
          previewSched.textContent = 'Terjadwal (' + effDate + ')';
        } else {
          previewSched.className = 'jfn-chip jfn-chip-green';
          previewSched.textContent = 'Langsung Aktif';
        }
      }

      const setDelta = (text, cls) => {
        if (!deltaPill) return;
        const span = document.createElement('span');
        span.className = cls;
        span.textContent = text;
        deltaPill.replaceChildren(span);
      };

      if (!opt || !opt.value) {
        badge.textContent = 'Referensi';
        if (unitSuffix) unitSuffix.textContent = '/ satuan';
        setDelta('-', 'jfn-caption');
        const empty = document.createElement('p');
        empty.className = 'jfn-caption mb-0';
        empty.textContent = 'Pilih item di Langkah 1 untuk melihat perbandingan harga aktif vs harga baru.';
        body.replaceChildren(empty);
        return;
      }

      const code = opt.dataset.code || '';
      const name = opt.dataset.name || '';
      const type = opt.dataset.type || '';
      const unit = opt.dataset.unit || '';
      const rawOld = parseFloat(opt.dataset.activeRaw || '');
      const cost = opt.dataset.activeCost || '';
      const dt   = opt.dataset.activeDate || '';

      if (unitSuffix) unitSuffix.textContent = unit ? '/ ' + unit : '/ satuan';
      badge.textContent = cost ? 'Ada Harga Aktif' : 'Belum Ada';

      if (hasNew && Number.isFinite(rawOld) && rawOld > 0) {
        const diff = newVal - rawOld;
        const pct = (diff / rawOld) * 100;
        const sign = diff > 0 ? '+' : '';
        const cls = diff > 0 ? 'text-danger' : (diff < 0 ? 'text-success' : 'text-muted');
        setDelta(sign + fmtRp(diff) + ' (' + sign + pct.toFixed(1) + '%)', cls);
      } else if (hasNew) {
        setDelta('Harga Baru', 'text-primary');
      } else {
        setDelta('-', 'jfn-caption');
      }

      const title = document.createElement('div');
      title.className = 'fw-bold mb-1';
      title.textContent = code + ' - ' + name;
      const meta = document.createElement('div');
      meta.className = 'jfn-caption mb-2';
      meta.textContent = 'Jenis: ' + type + ' | Satuan: ' + unit;
      const children = [title, meta];
      if (cost) {
        const box = document.createElement('div');
        box.className = 'p-2 rounded-3 bg-light border';
        const label = document.createElement('div');
        label.className = 'jfn-caption';
        label.textContent = 'Harga Aktif Saat Ini';
        const amount = document.createElement('div');
        amount.className = 'fs-5 fw-bold text-dark';
        amount.textContent = 'Rp ' + cost;
        const date = document.createElement('div');
        date.className = 'jfn-caption';
        date.textContent = 'Berlaku mulai: ' + dt;
        box.append(label, amount, date);
        children.push(box);
      } else {
        const none = document.createElement('div');
        none.className = 'jfn-caption';
        none.textContent = 'Item ini belum memiliki harga standar aktif.';
        children.push(none);
      }
      body.replaceChildren(...children);
    };

    sel.addEventListener('change', render);
    costInput?.addEventListener('input', render);
    dateInput?.addEventListener('change', render);
    activeCheck?.addEventListener('change', render);
    render();
  })();
</script>
<?= $this->endSection() ?>
