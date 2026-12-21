      <section class="jfn-card ppic-sticky-summary">
        <div class="jfn-card-header">
          <h2 class="jfn-h3">Ringkasan Estimasi HPP</h2>
          <span class="jfn-chip jfn-chip-gold">Live</span>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">Produk Jadi</span>
          <strong class="small text-end" data-presave-bom="product">-</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">Mode Takaran</span>
          <strong class="small text-end" data-presave-bom="mode">Per 1 PCS</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">Status Sesudah Simpan</span>
          <strong class="small text-end">Menunggu QC</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">L1 Penggorengan</span>
          <strong class="small" data-summary-level="1">Rp 0 / PCS</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">L2 Pembumbuan</span>
          <strong class="small" data-summary-level="2">Rp 0 / PCS</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">L3 Pengemasan</span>
          <strong class="small" data-summary-level="3">Rp 0 / PCS</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption">L4 WO-QC</span>
          <strong class="small" data-summary-level="4" data-l4-total="<?= esc((string) $l4Total, 'attr') ?>" data-l4-count="<?= count($l4Items) ?>"><?= $l4Items === [] ? 'Diisi QC Inspector (API-29)' : 'Rp ' . esc(number_format($l4Total, 2, ',', '.')) . ' / PCS (' . count($l4Items) . ' item, dipertahankan)' ?></strong>
        </div>
        <div class="d-flex justify-content-between align-items-center pt-3 pb-2">
          <span class="fw-semibold">Estimasi HPP / PCS</span>
          <strong class="fs-5 text-dark" id="bomEstimateTotal" aria-live="polite">Rp 0,00</strong>
        </div>
        <div class="d3-hpp-compare" aria-label="Perbandingan HPP resep murni dan plafon HPP">
          <div class="d3-hpp-compare__row"><span>HPP resep murni</span><strong data-hpp-recipe-text>Rp 0,00</strong></div>
          <div class="d3-hpp-compare__row"><span>Plafon HPP</span><strong data-hpp-plafon-text>Rp 0,00</strong></div>
        </div>
        <div class="p-2 rounded-3 bg-light border d-flex justify-content-between align-items-center mt-3">
          <span class="jfn-caption">Total per Batch (<span id="simBatchLabel">1.000</span> pcs)</span>
          <input class="form-control-plaintext text-end fw-bold p-0 w-auto" id="bomBatchEstimateTotal" value="Rp 0,00" readonly>
        </div>
        <p class="jfn-caption mt-3 mb-0">
          Takaran masak dan cadangan Rework dipisah. Plafon HPP memasukkan cadangan, HPP resep murni tidak.
        </p>
        <p class="d3-presave-warning" data-presave-bom="warning" hidden></p>
        <p class="d3-draft-status mt-2 mb-0" data-d3-draft-status aria-live="polite"></p>
      </section>
