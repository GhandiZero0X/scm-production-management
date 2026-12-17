<?php if ($qcInspections !== []): ?>
  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3">Riwayat &amp; Catatan Temuan QC In-Process</h2></div>
    <div class="jfn-table-wrap">
      <table class="jfn-table">
        <thead><tr><th scope="col">No. QCI</th><th scope="col">Urutan</th><th scope="col">Hasil</th><th scope="col">Catatan / Temuan QC</th></tr></thead>
        <tbody>
        <?php foreach ($qcInspections as $qci): ?>
          <tr>
            <td><span class="jfn-doc-pill jfn-doc-qc"><?= esc($qci['inspection_number'] ?? $qci['qci_number'] ?? '-') ?></span></td>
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

<!-- Timeline Kronologis WO -->
<section class="jfn-card mt-3">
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
        <div class="jfn-caption"><?= $isQcWo ? 'Pelaksana QC Tercatat' : 'Operator Production' ?></div>
        <div class="fw-semibold"><?= esc((string) ($wo['operator_name'] ?: '-')) ?></div>
      </div>
    </div>
  </div>
</section>
