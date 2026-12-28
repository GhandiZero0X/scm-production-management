      <section class="jfn-card ppic-sticky-summary">
        <div class="jfn-card-header">
          <h2 class="jfn-h3"><?= esc(lang('Production.bom.summary_title')) ?></h2>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption"><?= esc(lang('Production.bom.fg_label')) ?></span>
          <strong class="small text-end" data-presave-bom="product">-</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption"><?= esc(lang('Production.bom.mode_label')) ?></span>
          <strong class="small text-end" data-presave-bom="mode"><?= esc(lang('Production.bom.mode_pcs')) ?></strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption"><?= esc(lang('Production.bom.col_status')) ?></span>
          <strong class="small text-end"><?= esc(lang('Production.bom.belum_default')) ?></strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption"><?= esc(lang('Production.bom.summary_l1')) ?></span>
          <strong class="small" data-summary-level="1">Rp 0 / PCS</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption"><?= esc(lang('Production.bom.summary_l2')) ?></span>
          <strong class="small" data-summary-level="2">Rp 0 / PCS</strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="jfn-caption"><?= esc(lang('Production.bom.summary_l3')) ?></span>
          <strong class="small" data-summary-level="3">Rp 0 / PCS</strong>
        </div>
        <div class="d-flex justify-content-between align-items-center pt-3 pb-2">
          <span class="fw-semibold"><?= esc(lang('Production.bom.summary_est_hpp')) ?></span>
          <strong class="fs-5 text-dark" id="bomEstimateTotal" aria-live="polite">Rp 0,00</strong>
        </div>
        <div class="d3-hpp-compare" aria-label="<?= esc(lang('Production.bom.summary_compare_aria'), 'attr') ?>">
          <div class="d3-hpp-compare__row"><span><?= esc(lang('Production.bom.summary_recipe_hpp')) ?></span><strong data-hpp-recipe-text>Rp 0,00</strong></div>
          <div class="d3-hpp-compare__row"><span><?= esc(lang('Production.bom.summary_plafon_hpp')) ?></span><strong data-hpp-plafon-text>Rp 0,00</strong></div>
          <?php if (! empty($canViewFinancials)): ?><div class="d3-hpp-compare__row"><span><?= esc(lang('Production.bom.summary_qc_total')) ?></span><strong id="bomQcEstimateTotal" aria-live="polite">Rp 0,00</strong></div><?php endif; ?>
        </div>
        <div class="p-2 rounded-3 bg-light border d-flex justify-content-between align-items-center mt-3">
          <span class="jfn-caption"><?= str_replace('{qty}', '<span id="simBatchLabel">1.000</span>', esc(lang('Production.bom.summary_batch_total'))) ?></span>
          <input class="form-control-plaintext text-end fw-semibold p-0 w-auto" id="bomBatchEstimateTotal" value="Rp 0,00" readonly>
        </div>
        <p class="jfn-caption mt-3 mb-0">
          <?= esc(lang('Production.bom.summary_footnote')) ?>
        </p>
        <p class="d3-presave-warning" data-presave-bom="warning" hidden></p>
        <p class="d3-draft-status mt-2 mb-0" data-d3-draft-status aria-live="polite"></p>
      </section>
