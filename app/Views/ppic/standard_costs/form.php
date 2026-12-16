<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= base_url('assets/css/ppic.css') ?>"><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
$isEdit      = $detail !== null;
$value       = static fn (string $key, mixed $fallback = ''): mixed => $old[$key] ?? $fallback;
$activeCosts = $activeCosts ?? [];
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('master/standard-costs') ?>">Kembali ke daftar</a>
    <h1 class="jfn-h1"><?= $isEdit ? 'Ubah Harga Standar Item' : 'Tambah Harga Standar Item' ?></h1>
    <p class="jfn-caption mt-1 mb-0">Harga aktif lama menjadi riwayat. Data harga tidak dihapus.</p>
  </div>
  <span class="jfn-chip jfn-chip-amber">Khusus PPIC Manager</span>
</div>
<?php if (! empty($errors)): ?><div class="jfn-alert jfn-alert-danger mb-3"><div><strong>Periksa lagi:</strong><ul class="mb-0"><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach; ?></ul></div></div><?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-lg-8">
    <section class="jfn-info-card">
      <form method="post" action="<?= $isEdit ? site_url('master/standard-costs/' . $detail['id'] . '/update') : site_url('master/standard-costs') ?>" class="ppic-form-grid" data-jfn-lock-submit>
        <?= csrf_field() ?>
        <div class="ppic-span-2">
          <label class="form-label jfn-label" for="item_id">Item <span class="jfn-required">*</span></label>
          <select class="form-select" id="item_id" name="item_id" required>
            <option value="">Pilih item</option>
            <?php foreach ($items as $item):
              $itemId = (int) $item['id'];
              $selected = (int) $value('item_id', $detail['item_id'] ?? 0) === $itemId;
              $cur = $activeCosts[$itemId] ?? null;
            ?>
              <option value="<?= esc((string) $itemId) ?>"
                data-unit="<?= esc($item['unit_code']) ?>"
                data-code="<?= esc($item['code']) ?>"
                data-name="<?= esc($item['name']) ?>"
                data-type="<?= esc($item['item_type']) ?>"
                data-active-cost="<?= esc($cur ? number_format((float) $cur['standard_cost'], 2, ',', '.') : '') ?>"
                data-active-date="<?= esc($cur ? date('d/m/Y', strtotime((string) $cur['effective_date'])) : '') ?>"
                <?= $selected ? 'selected' : '' ?>>
                <?= esc($item['code'] . ' - ' . $item['name'] . ' (' . $item['item_type'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label class="form-label jfn-label" for="standard_cost">Harga Standar (Rp) <span class="jfn-required">*</span></label><input class="form-control" id="standard_cost" name="standard_cost" type="number" min="0.01" step="0.01" inputmode="decimal" required value="<?= esc((string) $value('standard_cost', $detail['standard_cost'] ?? '')) ?>"></div>
        <div><label class="form-label jfn-label" for="unit_display">Satuan</label><input class="form-control" id="unit_display" value="<?= esc($detail['unit_code'] ?? '') ?>" readonly placeholder="Mengikuti item"></div>
        <div><label class="form-label jfn-label" for="effective_date">Tanggal Mulai Berlaku <span class="jfn-required">*</span></label><input class="form-control" id="effective_date" name="effective_date" type="date" required value="<?= esc((string) $value('effective_date', $detail['effective_date'] ?? date('Y-m-d'))) ?>"><p class="jfn-caption mt-1">Tanggal sesudah hari ini disimpan sebagai harga terjadwal dan belum aktif.</p></div>
        <div class="ppic-check"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= $value('is_active', $detail['is_active'] ?? true) ? 'checked' : '' ?>><label class="form-check-label" for="is_active">Aktifkan harga ini</label><p class="jfn-caption mb-0">Harga aktif lain untuk item yang sama menjadi riwayat.</p></div>
        <div class="ppic-form-actions ppic-span-2"><a class="btn-jfn-secondary" href="<?= site_url('master/standard-costs') ?>">Batal</a><button class="btn-jfn-primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Tambah Harga' ?></button></div>
      </form>
    </section>
  </div>

  <div class="col-12 col-lg-4">
    <section class="jfn-info-card mb-3">
      <div class="jfn-card-header">
        <h2 class="jfn-h3">Ringkasan Harga Aktif Saat Ini</h2>
        <span class="jfn-chip jfn-chip-green" id="activeSummaryBadge">Referensi</span>
      </div>
      <div id="activeSummaryBody" class="small">
        <p class="jfn-caption mb-0">Pilih item untuk melihat harga standar aktif saat ini.</p>
      </div>
    </section>

    <section class="jfn-info-card">
      <div class="jfn-card-header">
        <h2 class="jfn-h3">Aturan Validasi &amp; Snapshot</h2>
      </div>
      <ul class="jfn-caption ps-3 mb-0">
        <li>Harga standar tidak boleh bernilai negatif atau nol.</li>
        <li>Hanya satu harga aktif yang diperbolehkan per item.</li>
        <li>Harga aktif lama otomatis menjadi riwayat (nonaktif) saat harga baru diaktifkan.</li>
        <li>Snapshot harga dikunci saat PRO dibuat oleh Production Staff, sehingga PRO berjalan tidak terpengaruh.</li>
      </ul>
    </section>
  </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/ppic.js') ?>"></script>
<script>
  (function () {
    const sel = document.getElementById('item_id');
    const body = document.getElementById('activeSummaryBody');
    const badge = document.getElementById('activeSummaryBadge');
    if (!sel || !body || !badge) return;
    const render = () => {
      const opt = sel.options[sel.selectedIndex];
      if (!opt || !opt.value) {
        badge.textContent = 'Referensi';
        body.innerHTML = '<p class="jfn-caption mb-0">Pilih item untuk melihat harga standar aktif saat ini.</p>';
        return;
      }
      const code = opt.dataset.code || '';
      const name = opt.dataset.name || '';
      const type = opt.dataset.type || '';
      const unit = opt.dataset.unit || '';
      const cost = opt.dataset.activeCost || '';
      const dt   = opt.dataset.activeDate || '';
      badge.textContent = cost ? 'Aktif' : 'Belum Ada';
      body.innerHTML =
        '<div class="fw-bold mb-1">' + code + ' - ' + name + '</div>' +
        '<div class="jfn-caption mb-2">Jenis: ' + type + ' | Satuan: ' + unit + '</div>' +
        (cost
          ? '<div class="fs-5 fw-bold text-dark">Rp ' + cost + '</div><div class="jfn-caption">Berlaku mulai: ' + dt + '</div>'
          : '<div class="jfn-caption">Item ini belum memiliki harga standar aktif.</div>');
    };
    sel.addEventListener('change', render);
    render();
  })();
</script>
<?= $this->endSection() ?>
