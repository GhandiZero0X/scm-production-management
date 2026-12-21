<?php if ($qcInspections !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Riwayat QC</h2></div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead><tr><th scope="col">Waktu</th><th scope="col">Kejadian</th><th scope="col">Hasil</th><th scope="col">Catatan QC</th></tr></thead>
        <tbody>
        <?php foreach ($qcInspections as $qci): ?>
          <tr>
            <td><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($qci['inspected_at'] ?? null)) ?></td>
            <td>Pemeriksaan QC ke-<?= esc((string) ($qci['check_sequence'] ?? 1)) ?> <span class="jfn-doc-pill jfn-doc-qc"><?= esc($qci['inspection_number'] ?? $qci['qci_number'] ?? '-') ?></span></td>
            <td><span class="jfn-chip <?= ($qci['result_status'] ?? '') === 'LULUS' ? 'jfn-chip-green' : 'jfn-chip-red' ?>"><?= esc(match ((string) ($qci['result_status'] ?? '')) { 'LULUS' => 'Lulus QC', 'TIDAK_LULUS' => 'Tidak Lulus QC', default => (string) ($qci['result_status'] ?? '-') }) ?></span></td>
            <td><?= esc($qci['notes'] ?? $qci['findings'] ?? '-') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>


<section class="jfn-card mt-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3">Kronologi WO</h2>
  </div>
  <div class="d3-stat-grid">
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Dirilis</div>
        <div class="fw-semibold"><?= ! empty($wo['released_at']) ? esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['released_at'])) : 'Belum dirilis' ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Mulai</div>
        <div class="fw-semibold"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['started_at'] ?? null)) ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Selesai</div>
        <div class="fw-semibold"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($wo['completed_at'] ?? null)) ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="p-2 rounded-3 bg-light border">
        <div class="jfn-caption">Operator</div>
        <div class="fw-semibold"><?= esc((string) ($wo['operator_name'] ?: '-')) ?></div>
      </div>
    </div>
  </div>
</section>
