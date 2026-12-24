<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php $selWoId = (int) ($old['wo_id'] ?? $selectedWoId ?? 0); ?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/spbb-requests') ?>">Kembali ke Daftar</a>
    <h1 class="jfn-h1"><?= esc(lang('Production.spbb_requests.create_title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">Bahan baku dan Perlengkapan QC WO L1 sampai L3. Utilitas tidak diajukan di sini.</p>
  </div>
</div>

<?php if ($eligibleWos === []): ?>
  <div class="jfn-alert jfn-alert-warning mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong>Belum ada WO yang bisa diajukan.</strong> WO L1 sampai L3 harus sedang dikerjakan, Rework, atau menunggu inspeksi QC dan sudah punya SPBB awal.</span>
    <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/work-orders') ?>">Lihat Daftar WO</a>
  </div>
<?php endif; ?>

<?php
$errWo = null;
$errNotes = null;
foreach ($errors ?? [] as $errMsg) {
    $low = strtolower((string) $errMsg);
    if ($errWo === null && str_contains($low, 'work order')) {
        $errWo = (string) $errMsg;
    } elseif ($errNotes === null && (str_contains($low, 'alasan') || str_contains($low, 'catatan'))) {
        $errNotes = (string) $errMsg;
    }
}
$summaryErrors = array_values(array_filter($errors ?? [], static fn ($e) => $e !== $errWo && $e !== $errNotes));
?>
<?php if ($summaryErrors !== []): ?>
  <div class="jfn-alert jfn-alert-danger mb-3"><div><strong>Periksa lagi:</strong><ul class="mb-0"><?php foreach ($summaryErrors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div></div>
<?php endif; ?>

<form method="post" action="<?= site_url('production/spbb-requests') ?>" id="spbbLjtForm" class="js-confirm-form" data-d3-validate data-old-wo-id="<?= (int) ($old['wo_id'] ?? 0) ?>" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit data-confirm-title="Kirim pengajuan SPBB lanjutan?" data-confirm-msg="Pengajuan dikirim ke gudang untuk disiapkan." data-confirm-ok="Ya, Kirim" data-confirm-variant="primary">
  <?= csrf_field() ?>
  <input type="hidden" name="parent_spbb_id" id="parentSpbbIdInput" value="">

  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">1. Pilih WO</h2></div>
    <div class="row g-3">
      <div class="col-md-8">
        <label class="form-label jfn-label" for="wo_id">WO L1 sampai L3 yang sedang dikerjakan, Rework, atau menunggu inspeksi QC <span class="jfn-required">*</span></label>
        <select class="form-select <?= $errWo !== null ? 'is-invalid' : '' ?>" id="wo_id" name="wo_id" required>
          <option value="">Pilih WO</option>
          <?php if ($selWoId > 0 && ! in_array($selWoId, array_map(static fn (array $wo): int => (int) $wo['id'], $eligibleWos), true)): ?><option value="<?= $selWoId ?>" data-parent-id="<?= esc((string) ($old['parent_spbb_id'] ?? ''), 'attr') ?>" data-parent-no="" data-items="[]" selected>WO terpilih #<?= $selWoId ?> (tidak tersedia)</option><?php endif; ?>
          <?php foreach ($eligibleWos as $wo): ?>
            <option value="<?= esc((string) $wo['id']) ?>"
              data-parent-id="<?= esc((string) ($wo['parent_spbb_id'] ?? '')) ?>"
              data-parent-no="<?= esc((string) ($wo['parent_spbb_number'] ?? 'Belum ada SPBB Awal')) ?>"
              data-items="<?= esc(json_encode(array_merge($wo['rm_items'] ?? [], $wo['qc_items'] ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), 'attr') ?>"
              <?= $selWoId === (int) $wo['id'] ? 'selected' : '' ?>>
              <?= esc($wo['wo_number'] . ' (' . match ((string) $wo['status']) { 'In Progress' => 'Sedang Dikerjakan', 'Rework' => 'Rework', 'Completed' => 'Menunggu Inspeksi QC', default => (string) $wo['status'] } . ') - ' . $wo['pro_number'] . ' - ' . $wo['item_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if ($errWo !== null): ?><div class="invalid-feedback d-block"><?= esc($errWo) ?></div><?php endif; ?>
      </div>
      <div class="col-md-4">
        <label class="form-label jfn-label">SPBB Awal</label>
        <input class="form-control fw-semibold" id="parentSpbbDisplay" value="-" readonly>
      </div>
    </div>
  </section>

  <section class="jfn-card mb-3">
    <div class="jfn-card-header">
      <h2 class="jfn-h3">2. Item Tambahan dan Alasan</h2>
    </div>
    <div class="jfn-table-wrap mb-3">
      <table class="jfn-table" id="rmItemsTable">
        <thead><tr><th scope="col">Item</th><th scope="col">Jenis</th><th scope="col">Satuan</th><th scope="col" class="jfn-num">Qty Tambahan</th></tr></thead>
        <tbody id="rmItemsBody">
          <tr><td colspan="4" class="text-center jfn-caption">Pilih WO dulu untuk melihat item.</td></tr>
        </tbody>
      </table>
    </div>

    <div class="mb-3">
      <label class="form-label jfn-label" for="request_notes">Alasan Cadangan Habis <span class="jfn-required">*</span></label>
      <textarea class="form-control <?= $errNotes !== null ? 'is-invalid' : '' ?>" id="request_notes" name="request_notes" rows="3" maxlength="500" required placeholder="Contoh: cadangan habis dan pemeriksaan ulang masih membutuhkan item ini."><?= esc((string) ($old['request_notes'] ?? '')) ?></textarea>
      <?php if ($errNotes !== null): ?><div class="invalid-feedback d-block"><?= esc($errNotes) ?></div><?php endif; ?>
    </div>

    <div class="d-flex justify-content-between align-items-center">
      <div class="d-flex gap-2">
        <a class="btn-jfn-secondary" href="<?= site_url('production/spbb-requests') ?>">Batal</a>
        <button type="submit" class="btn-jfn-primary" <?= $eligibleWos === [] ? 'disabled' : '' ?>>Kirim Pengajuan</button>
      </div>
    </div>
  </section>
</form>
<?= $this->endSection() ?>

<script type="application/json" id="spbbOldItems"><?= json_encode(array_reduce(is_array($old['items'] ?? null) ? $old['items'] : [], static function (array $carry, mixed $item): array { if (is_array($item) && ! empty($item['item_id'])) { $carry[(string) (int) $item['item_id']] = (string) ($item['qty_required'] ?? '0'); } return $carry; }, []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-spbb-create.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
