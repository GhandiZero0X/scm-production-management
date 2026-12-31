<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$queryStr = http_build_query($filters);
$fmtNum   = static fn (mixed $v): string => number_format((float) ($v ?? 0), 0, ',', '.');
$fmtRp    = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(! empty($canViewFinancials) ? lang('Production.pro_results.index_title_hpp') : lang('Production.pro_results.index_title')) ?></h1>
  </div>
  <div class="jfn-page-actions ppic-actions">

    <?php if ($canManage): ?>
      <?php if (count($readyPros) > 0): ?>
        <a class="btn-jfn-primary" href="<?= site_url('production/results/create') ?>"><?= esc(lang('Production.pro_results.add_btn', ['count' => count($readyPros)])) ?></a>
      <?php else: ?>
        <button type="button" class="btn-jfn-secondary" disabled title="<?= esc(lang('Production.pro_results.add_btn_title'), 'attr') ?>"><?= esc(lang('Production.pro_results.add_btn_disabled')) ?></button>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<section class="jfn-card mb-3">
  <form method="get" class="ppic-filter-grid ppic-filter-grid--fields-4">
    <div><label class="form-label jfn-label" for="q"><?= esc(lang('Production.pro_results.filter_search')) ?></label><input class="form-control" id="q" name="q" type="search" maxlength="100" data-d3-search value="<?= esc($filters['q'] ?? '') ?>" placeholder="<?= esc(lang('Production.pro_results.filter_search_ph'), 'attr') ?>"></div>
    <div><label class="form-label jfn-label" for="status"><?= esc(lang('Production.pro_results.filter_qc_final')) ?></label><select class="form-select" id="status" name="status"><option value=""><?= esc(lang('Production.pro_results.filter_status_all')) ?></option><option value="Pending QC" <?= ($filters['status'] ?? '') === 'Pending QC' ? 'selected' : '' ?>><?= esc(lang('Production.pro_results.status_waiting_qc')) ?></option><option value="Inspected" <?= ($filters['status'] ?? '') === 'Inspected' ? 'selected' : '' ?>><?= esc(lang('Production.pro_results.status_inspected')) ?></option></select></div>
    <div><label class="form-label jfn-label" for="date_from"><?= esc(lang('Production.pro_results.filter_date_from')) ?></label><input class="form-control" id="date_from" name="date_from" type="date" value="<?= esc($filters['date_from'] ?? '', 'attr') ?>"></div>
    <div><label class="form-label jfn-label" for="date_to"><?= esc(lang('Production.pro_results.filter_date_to')) ?></label><input class="form-control" id="date_to" name="date_to" type="date" value="<?= esc($filters['date_to'] ?? '', 'attr') ?>"></div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('production/results'), 'submitLabel' => lang('Production.reports.filter_btn'), 'resetLabel' => lang('Production.reports.reset_btn')]) ?>
  </form>
</section>

<section class="jfn-card" data-live-refresh-zone="d3-pro-results" data-live-domain="D3">
  <div class="jfn-table-wrap">
    <table class="jfn-table d3-table-cards" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col"><?= esc(lang('Production.pro_results.col_recorded')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro_results.col_pro_no')) ?></th>
          <th scope="col" class="ux-minw-185px"><?= esc(lang('Production.pro_results.col_fg')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro_results.col_expired')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro_results.col_target')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro_results.col_good')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro_results.col_reject')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro_results.col_diff')) ?></th>
          <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.pro_results.col_total_hpp')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro_results.col_hpp_unit')) ?></th><?php endif; ?>
          <th scope="col"><?= esc(lang('Production.pro_results.col_qc_final')) ?></th>
          <th scope="col" class="no-sort d3-sticky-action"><?= esc(lang('Production.pro_results.col_action')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php if ($rows === []): ?><?= view('d3/partials/ui/empty_state', ['message' => lang('Production.pro_results.empty_filtered'), 'colspan' => ! empty($canViewFinancials) ? 12 : 10]) ?><?php endif; ?>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($row['created_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null)) ?></td>
          <td class="jfn-nowrap"><?php if (! empty($row['pro_id'])): ?><a class="jfn-doc-pill jfn-doc-pro" href="<?= site_url('production/orders/' . (int) $row['pro_id']) ?>"><?= esc($row['pro_number']) ?></a><?php else: ?><span class="jfn-doc-pill jfn-doc-pro"><?= esc($row['pro_number']) ?></span><?php endif; ?></td>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($row['expired_date'] ?? ''), 'attr') ?>">
            <?php if (! empty($row['expired_date'])): ?>
              <span class="jfn-chip jfn-chip-blue jfn-mono"><i class="bi bi-lock-fill me-1"></i><?= esc(date('d/m/Y', strtotime((string) $row['expired_date']))) ?></span>
              <div class="jfn-caption"><?= esc(lang('Production.pro_results.expired_source_short', ['months' => (int) ($row['shelf_life_months_snapshot'] ?? 6)])) ?></div>
            <?php else: ?>
              <span class="text-muted">-</span>
            <?php endif; ?>
          </td>
          <td class="jfn-num" data-order="<?= esc((string) $row['qty_target'], 'attr') ?>"><?= esc($fmtNum($row['qty_target'])) ?> pcs</td>
          <td class="jfn-num fw-semibold" data-order="<?= esc((string) ($row['qty_good'] ?? $row['qty_produced']), 'attr') ?>"><?= esc($fmtNum($row['qty_good'] ?? $row['qty_produced'])) ?> pcs</td>
          <td class="jfn-num"><?= esc($fmtNum($row['qty_reject'] ?? 0)) ?> pcs</td>
          <?php $varQty = (float) ($row['qty_good'] ?? $row['qty_produced']) - (float) $row['qty_target']; ?>
          <td class="jfn-num"><?= esc(($varQty > 0 ? '+' : '') . $fmtNum($varQty)) ?> pcs<?php if (! empty($row['variance_reason'])): ?><div class="jfn-caption"><?= esc($row['variance_reason']) ?></div><?php endif; ?></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money" data-order="<?= esc((string) $row['total_hpp_snapshot'], 'attr') ?>"><?= esc($fmtRp($row['total_hpp_snapshot'])) ?></td>
          <td class="jfn-num d3-money fw-semibold" data-order="<?= esc((string) $row['hpp_per_unit_snapshot'], 'attr') ?>"><?= esc($fmtRp($row['hpp_per_unit_snapshot'])) ?></td><?php endif; ?>
          <td data-order="<?= esc((string) $row['status'], 'attr') ?>"><span class="jfn-chip <?= $row['status'] === 'Inspected' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc($row['status'] === 'Inspected' ? lang('Production.pro_results.status_inspected') : lang('Production.pro_results.status_waiting_qc')) ?></span></td>
          <td class="d3-sticky-action">
            <?php if ($canView ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/results/' . $row['id']) ?>"><?= esc(lang('Production.pro_results.btn_detail')) ?></a><?php endif; ?>
            <?php if (! empty($canQcInspect) && ($row['status'] ?? '') === 'Pending QC'): ?><a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('qc/inspection-reports/create?pro_result_id=' . (int) $row['id']) ?>"><?= esc(lang('Production.pro_results.fill_final_qc')) ?></a><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
