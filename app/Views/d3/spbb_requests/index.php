<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Request SPBB Lanjutan</h1>
    <p class="jfn-caption mt-1 mb-0">
      SPBB adalah surat permintaan bahan baku ke gudang. Halaman ini untuk pengecualian permintaan bahan tambahan bila cadangan dari Master BOM (resep produksi) habis di Gudang Produksi. Wajib mencantumkan alasan &amp; otomatis mengirim notifikasi penanggung jawab perencanaan.
    </p>
  </div>
  <div class="jfn-page-actions">
    <?php if ($canManage ?? false): ?><a class="btn-jfn-primary" href="<?= site_url('production/spbb-requests/create') ?>">+ Ajukan SPBB Lanjutan</a><?php endif; ?>
  </div>
</div>

<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Riwayat Pengajuan SPBB Lanjutan</h2>
    <span class="jfn-chip jfn-chip-amber"><?= count($rows) ?> dokumen<?= count($rows) >= 100 ? ' (100 pertama)' : '' ?></span>
  </div>
  <div class="jfn-table-wrap">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col">No. SPBB Lanjutan</th>
          <th scope="col">Work Order</th>
          <th scope="col">Acuan SPBB Awal</th>
          <th scope="col">Alasan Bahan Habis</th>
          <th scope="col">Status Gudang</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <?php $st = (string) ($row['status'] ?? 'Requested'); ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($row['spbb_number'] ?? $row['doc_number'] ?? '-') ?></span></td>
          <td><?= esc($row['wo_number'] ?? ('WO #' . ($row['work_order_id'] ?? '-'))) ?></td>
          <td><?= esc($row['parent_spbb_number'] ?? ($row['parent_spbb_id'] ? 'SPBB #' . $row['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($row['request_notes'] ?? $row['notes'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $st === 'Posted' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($st === 'Posted' ? 'Sudah Diserahkan' : 'Menunggu Gudang') ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
