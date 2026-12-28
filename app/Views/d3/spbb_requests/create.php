<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php $selWoId = (int) ($old['wo_id'] ?? $selectedWoId ?? 0); ?>
<div class="jfn-page-header">
  <div>
    <a class="jfn-back-link" href="<?= site_url('production/spbb-requests') ?>"><?= esc(lang('Production.spbb_requests.back_to_list')) ?></a>
    <h1 class="jfn-h1"><?= esc(lang('Production.spbb_requests.create_title')) ?></h1>
    <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Production.spbb_requests.create_subtitle')) ?></p>
  </div>
</div>

<?php if ($eligibleWos === []): ?>
  <div class="jfn-alert jfn-alert-warning mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><strong><?= esc(lang('Production.spbb_requests.no_wo_title')) ?></strong> <?= esc(lang('Production.spbb_requests.no_wo_sub')) ?></span>
    <a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/work-orders') ?>"><?= esc(lang('Production.spbb_requests.btn_view_wos')) ?></a>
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
  <div class="jfn-alert jfn-alert-danger mb-3"><div><strong><?= esc(lang('Production.spbb_requests.check_again')) ?></strong><ul class="mb-0"><?php foreach ($summaryErrors as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul></div></div>
<?php endif; ?>

<form method="post" action="<?= site_url('production/spbb-requests') ?>" id="spbbLjtForm" class="js-confirm-form" data-d3-validate data-old-wo-id="<?= (int) ($old['wo_id'] ?? 0) ?>" data-jfn-lock-submit data-jfn-dirty-warn data-jfn-no-enter-submit data-confirm-title="<?= esc(lang('Production.spbb_requests.confirm_t'), 'attr') ?>" data-confirm-msg="<?= esc(lang('Production.spbb_requests.confirm_m'), 'attr') ?>" data-confirm-ok="<?= esc(lang('Production.spbb_requests.confirm_ok'), 'attr') ?>" data-confirm-variant="primary">
  <?= csrf_field() ?>
  <input type="hidden" name="parent_spbb_id" id="parentSpbbIdInput" value="">

  <section class="jfn-card mb-3">
    <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.spbb_requests.sec1_title')) ?></h2></div>
    <div class="row g-3">
      <div class="col-md-8">
        <label class="form-label jfn-label" for="wo_id"><?= esc(lang('Production.spbb_requests.lbl_wo_select')) ?> <span class="jfn-required">*</span></label>
        <select class="form-select <?= $errWo !== null ? 'is-invalid' : '' ?>" id="wo_id" name="wo_id" required>
          <option value=""><?= esc(lang('Production.spbb_requests.ph_pick_wo')) ?></option>
          <?php if ($selWoId > 0 && ! in_array($selWoId, array_map(static fn (array $wo): int => (int) $wo['id'], $eligibleWos), true)): ?><option value="<?= $selWoId ?>" data-parent-id="<?= esc((string) ($old['parent_spbb_id'] ?? ''), 'attr') ?>" data-parent-no="" data-items="[]" selected><?= esc(lang('Production.spbb_requests.wo_unavailable', ['id' => $selWoId])) ?></option><?php endif; ?>
          <?php foreach ($eligibleWos as $wo): ?>
            <option value="<?= esc((string) $wo['id']) ?>"
              data-parent-id="<?= esc((string) ($wo['parent_spbb_id'] ?? '')) ?>"
              data-parent-no="<?= esc((string) ($wo['parent_spbb_number'] ?? lang('Production.spbb_requests.no_parent_spbb'))) ?>"
              data-items="<?= esc(json_encode(array_merge($wo['rm_items'] ?? [], $wo['qc_items'] ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), 'attr') ?>"
              <?= $selWoId === (int) $wo['id'] ? 'selected' : '' ?>>
              <?= esc($wo['wo_number'] . ' (' . match ((string) $wo['status']) { 'In Progress' => lang('Production.wo.status_in_progress'), 'Rework' => lang('Production.wo.status_rework'), 'Completed' => lang('Production.wo.qc_waiting_insp'), default => (string) $wo['status'] } . ') - ' . $wo['pro_number'] . ' - ' . $wo['item_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if ($errWo !== null): ?><div class="invalid-feedback d-block"><?= esc($errWo) ?></div><?php endif; ?>
      </div>
      <div class="col-md-4">
        <label class="form-label jfn-label"><?= esc(lang('Production.spbb_requests.col_parent')) ?></label>
        <input class="form-control fw-semibold" id="parentSpbbDisplay" value="-" readonly>
      </div>
    </div>
  </section>

  <section class="jfn-card mb-3">
    <div class="jfn-card-header">
      <h2 class="jfn-h3"><?= esc(lang('Production.spbb_requests.sec2_title')) ?></h2>
    </div>
    <div class="jfn-table-wrap mb-3">
      <table class="jfn-table" id="rmItemsTable">
        <thead><tr><th scope="col"><?= esc(lang('Production.spbb_requests.col_item')) ?></th><th scope="col"><?= esc(lang('Production.spbb_requests.col_type')) ?></th><th scope="col"><?= esc(lang('Production.spbb_requests.col_unit')) ?></th><th scope="col" class="jfn-num"><?= esc(lang('Production.spbb_requests.col_qty_extra')) ?></th></tr></thead>
        <tbody id="rmItemsBody">
          <tr><td colspan="4" class="text-center jfn-caption"><?= esc(lang('Production.spbb_requests.pick_wo_hint')) ?></td></tr>
        </tbody>
      </table>
    </div>

    <div class="mb-3">
      <label class="form-label jfn-label" for="request_notes"><?= esc(lang('Production.spbb_requests.lbl_reason')) ?> <span class="jfn-required">*</span></label>
      <textarea class="form-control <?= $errNotes !== null ? 'is-invalid' : '' ?>" id="request_notes" name="request_notes" rows="3" maxlength="500" required placeholder="<?= esc(lang('Production.spbb_requests.ph_reason'), 'attr') ?>"><?= esc((string) ($old['request_notes'] ?? '')) ?></textarea>
      <?php if ($errNotes !== null): ?><div class="invalid-feedback d-block"><?= esc($errNotes) ?></div><?php endif; ?>
    </div>

    <div class="d-flex justify-content-between align-items-center">
      <div class="d-flex gap-2">
        <a class="btn-jfn-secondary" href="<?= site_url('production/spbb-requests') ?>"><?= esc(lang('Production.spbb_requests.btn_cancel')) ?></a>
        <button type="submit" class="btn-jfn-primary" <?= $eligibleWos === [] ? 'disabled' : '' ?>><?= esc(lang('Production.spbb_requests.btn_submit')) ?></button>
      </div>
    </div>
  </section>
</form>
<?= $this->endSection() ?>

<script type="application/json" id="spbbOldItems"><?= json_encode(array_reduce(is_array($old['items'] ?? null) ? $old['items'] : [], static function (array $carry, mixed $item): array { if (is_array($item) && ! empty($item['item_id'])) { $carry[(string) (int) $item['item_id']] = (string) ($item['qty_required'] ?? '0'); } return $carry; }, []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?= $this->section('scripts') ?>
<script>
window.D3_SPBB_I18N = <?= json_encode([
    'pick_wo'        => lang('Production.spbb_requests.js_pick_wo'),
    'no_parent'      => lang('Production.spbb_requests.js_no_parent'),
    'no_bom_items'   => lang('Production.spbb_requests.js_no_bom_items'),
    'std_prefix'     => lang('Production.spbb_requests.js_std_prefix'),
    'res_left'       => lang('Production.spbb_requests.js_res_left'),
    'qc_type'        => lang('Production.spbb_requests.js_qc_type'),
    'rm_type'        => lang('Production.spbb_requests.js_rm_type'),
    'qty_extra_aria' => lang('Production.spbb_requests.js_qty_extra_aria'),
    'res_remain_ttl' => lang('Production.spbb_requests.js_res_remain_ttl'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-format.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-forms.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-spbb-create.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
