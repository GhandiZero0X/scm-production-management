<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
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
$summaryErrors = array_values(array_filter($errors ?? [], static fn ($e) => $e !== $errPro && $e !== $errQty));
?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/results') ?>"><?= esc(lang('Common.actions.back')) ?></a>
    <h1 class="jfn-h1"><?= esc(lang('Production.pro_results.create_title')) ?></h1>
  </div>
</div>

<?php if ($summaryErrors !== []): ?>
  <div class="jfn-alert jfn-alert-danger mb-3"><div><strong><?= esc(lang('Production.pro_results.check_again')) ?></strong><ul class="mb-0"><?php foreach ($summaryErrors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div></div>
<?php endif; ?>

<?php if ($readyPros === []): ?>
  <div class="jfn-alert jfn-alert-warning mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong><?= esc(lang('Production.pro_results.no_ready_title')) ?></strong> <?= esc(lang('Production.pro_results.no_ready_sub')) ?></span>
    <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders') ?>"><?= esc(lang('Production.pro_results.btn_view_pros')) ?></a>
  </div>
<?php endif; ?>

<form method="post" action="<?= site_url('production/results') ?>" class="js-confirm-form" data-d3-validate data-jfn-lock-submit data-confirm-title="<?= esc(lang('Production.pro_results.confirm_t'), 'attr') ?>" data-confirm-msg="<?= esc(lang('Production.pro_results.confirm_m'), 'attr') ?>" data-confirm-ok="<?= esc(lang('Production.pro_results.confirm_ok'), 'attr') ?>" data-confirm-variant="primary">
  <?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-12">
      <section class="jfn-card">
        <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.pro_results.sec_final')) ?></h2></div>
        <div class="mb-3">
          <label class="form-label jfn-label" for="pro_id"><?= esc(lang('Production.pro_results.lbl_pick_pro')) ?> <span class="jfn-required">*</span></label>
          <select class="form-select <?= $errPro !== null ? 'is-invalid' : '' ?>" id="pro_id" name="pro_id" required>
            <option value=""><?= esc(lang('Production.pro_results.ph_pick_pro')) ?></option>
            <?php if ($selProId > 0 && ! in_array($selProId, array_map(static fn (array $pro): int => (int) $pro['id'], $readyPros), true)): ?><option value="<?= $selProId ?>" data-target="0" selected><?= esc(lang('Production.pro_results.pro_not_ready', ['id' => $selProId])) ?></option><?php endif; ?>
            <?php foreach ($readyPros as $p): ?>
              <option value="<?= esc((string) $p['id']) ?>"
                data-target="<?= esc((string) (int) (float) $p['qty_target']) ?>"
                data-qty-good="<?= esc((string) (int) (float) ($p['qty_good'] ?? 0)) ?>"
                data-batch="<?= esc((string) ($p['batch_number'] ?? ''), 'attr') ?>"
                data-expired-date="<?= esc((string) ($p['expired_date'] ?? ''), 'attr') ?>"
                data-packaging-date="<?= esc((string) ($p['packaging_date'] ?? ''), 'attr') ?>"
                data-shelf-life="<?= esc((string) ($p['shelf_life_months_snapshot'] ?? 6), 'attr') ?>"
                data-variance-reason="<?= esc((string) ($p['variance_reason'] ?? ''), 'attr') ?>"
                <?= $selProId === (int) $p['id'] ? 'selected' : '' ?>>
                <?= esc($p['pro_number'] . ' - ' . $p['item_code'] . ' (' . $p['item_name'] . ') | Batch ' . ($p['batch_number'] ?? '-') . ' | ' . lang('Production.pro_results.col_target') . ' ' . number_format((float) $p['qty_target'], 0, ',', '.') . ' pcs | ' . lang('Production.pro_results.col_good') . ' ' . number_format((float) ($p['qty_good'] ?? 0), 0, ',', '.') . ' pcs') ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php if ($errPro !== null): ?><div class="invalid-feedback d-block"><?= esc($errPro) ?></div><?php endif; ?>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label jfn-label"><?= esc(lang('Production.pro_results.col_target')) ?></label>
            <div class="input-group">
              <input class="form-control" id="qtyTargetDisp" value="0" readonly>
              <span class="input-group-text">pcs</span>
            </div>
          </div>
          <div class="col-md-4">
            <label class="form-label jfn-label" for="qty_produced"><?= esc(lang('Production.pro_results.lbl_qty_good')) ?></label>
            <div class="input-group">
              <input class="form-control d3-locked-control" id="qty_produced" name="qty_produced" type="number" min="1" step="1" readonly aria-readonly="true" value="<?= esc((string) ($old['qty_produced'] ?? '')) ?>">
              <span class="input-group-text">pcs</span>
            </div>
            <div class="form-text fw-semibold d-none" id="qtyDiffInfo"></div>
            <div class="invalid-feedback d-block d-none" id="qtyProducedErr"></div>
            <?php if ($errQty !== null): ?><div class="invalid-feedback d-block"><?= esc($errQty) ?></div><?php endif; ?>
          </div>
          <div class="col-md-4">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <label class="form-label jfn-label mb-0" for="expiredDateDisp"><?= esc(lang('Production.pro_results.lbl_expired_locked')) ?></label>
              <span class="jfn-chip jfn-chip-blue"><i class="bi bi-lock-fill me-1"></i><?= esc(lang('Production.pro_results.badge_locked')) ?></span>
            </div>
            <input class="form-control d3-locked-control jfn-mono fw-semibold" id="expiredDateDisp" type="text" readonly aria-readonly="true" value="-">
            <div class="form-text" id="expiredDateSource"
              data-source-template="<?= esc(lang('Production.pro_results.expired_source_hint'), 'attr') ?>"
              data-empty-hint="<?= esc(lang('Production.pro_results.expired_select_pro_hint'), 'attr') ?>">
              <?= esc(lang('Production.pro_results.expired_select_pro_hint')) ?>
            </div>
          </div>
        </div>

        <div class="jfn-alert jfn-alert-warning mb-3 d-none" id="qtyVarianceWarn">
          <span><strong><?= esc(lang('Production.pro_results.var_warn_title')) ?></strong> <?= esc(lang('Production.pro_results.var_warn_body')) ?> (<span id="qtyVarianceText"></span>). <?= esc(lang('Production.pro_results.var_warn_tail')) ?></span>
        </div>

        <div class="mb-3">
          <label class="form-label jfn-label"><?= esc(lang('Production.pro_results.wo_l3_notes')) ?></label>
          <div class="form-control d3-locked-control" id="varianceReasonDisp" aria-readonly="true">-</div>
          <div class="form-text"><?= esc(lang('Production.pro_results.wo_l3_notes_hint')) ?></div>
        </div>
        <div class="jfn-alert jfn-alert-info mb-3">
          <span><?= esc(lang('Production.pro_results.auto_good_note')) ?></span>
        </div>

        <div class="d-flex justify-content-end gap-2">
          <a class="btn-jfn-secondary" href="<?= site_url('production/results') ?>"><?= esc(lang('Production.pro_results.btn_cancel')) ?></a>
          <button type="submit" class="btn-jfn-primary" <?= $readyPros === [] ? 'disabled' : '' ?>><?= esc(lang('Production.pro_results.btn_save')) ?></button>
        </div>
      </section>
    </div>

  </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-pro-result-create.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
