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
$openOrders = $openOrders ?? [];
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Production.pro.index_title')) ?></h1>
  </div>
  <div class="jfn-page-actions ppic-actions">

    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/orders/create') ?>"><?= esc(lang('Production.pro.add_btn')) ?></a>
    <?php endif; ?>
  </div>
</div>

<section class="jfn-card">
  <form method="get" class="ppic-filter-grid ppic-filter-grid--bom">
    <div>
      <label class="form-label jfn-label" for="q"><?= esc(lang('Production.pro.filter_search')) ?></label>
      <input class="form-control" id="q" name="q" type="search" maxlength="100" data-d3-search value="<?= esc($filters['q']) ?>" placeholder="<?= esc(lang('Production.pro.filter_search_ph'), 'attr') ?>">
    </div>
    <div>
      <label class="form-label jfn-label" for="pro_type"><?= esc(lang('Production.pro.filter_type')) ?></label>
      <select class="form-select" id="pro_type" name="pro_type">
        <option value=""><?= esc(lang('Production.pro.filter_type_all')) ?></option>
        <option value="TUNGGAL" <?= $filters['pro_type'] === 'TUNGGAL' ? 'selected' : '' ?>><?= esc(lang('Production.pro.type_single_short')) ?></option>
        <option value="KONSOLIDASI" <?= $filters['pro_type'] === 'KONSOLIDASI' ? 'selected' : '' ?>><?= esc(lang('Production.pro.type_cons_short')) ?></option>
        <option value="TAMBAHAN_RETUR" <?= $filters['pro_type'] === 'TAMBAHAN_RETUR' ? 'selected' : '' ?>><?= esc(lang('Production.pro.type_return')) ?></option>
      </select>
    </div>
    <div>
      <label class="form-label jfn-label" for="status"><?= esc(lang('Production.pro.filter_status')) ?></label>
      <select class="form-select" id="status" name="status">
        <option value=""><?= esc(lang('Production.pro.filter_status_all')) ?></option>
        <option value="Draft" <?= $filters['status'] === 'Draft' ? 'selected' : '' ?>><?= esc(lang('Production.pro.status_draft')) ?></option>
        <option value="In Progress" <?= $filters['status'] === 'In Progress' ? 'selected' : '' ?>><?= esc(lang('Production.pro.status_progress')) ?></option>
        <option value="Completed" <?= $filters['status'] === 'Completed' ? 'selected' : '' ?>><?= esc(lang('Production.pro.status_completed')) ?></option>
      </select>
    </div>
    <div>
      <label class="form-label jfn-label" for="date_from"><?= esc(lang('Production.pro.filter_date_from')) ?></label>
      <input class="form-control" id="date_from" name="date_from" type="date" value="<?= esc($filters['date_from'] ?? '', 'attr') ?>">
    </div>
    <div>
      <label class="form-label jfn-label" for="date_to"><?= esc(lang('Production.pro.filter_date_to')) ?></label>
      <input class="form-control" id="date_to" name="date_to" type="date" value="<?= esc($filters['date_to'] ?? '', 'attr') ?>">
    </div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('production/orders'), 'submitLabel' => lang('Production.reports.filter_btn'), 'resetLabel' => lang('Production.reports.reset_btn')]) ?>
  </form>
</section>

<ul class="nav nav-tabs mt-3" id="proIndexTabs" role="tablist">
  <li class="nav-item" role="presentation">
    <button class="nav-link active fw-semibold" id="tab-pro-list-btn" data-bs-toggle="tab" data-bs-target="#tab-pro-list" type="button" role="tab">
      <?= esc(lang('Production.pro.tab_pro', ['count' => count($rows)])) ?>
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link fw-semibold" id="tab-so-open-btn" data-bs-toggle="tab" data-bs-target="#tab-so-open" type="button" role="tab">
      <?= esc(lang('Production.pro.tab_so', ['count' => count($openOrders)])) ?>
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link fw-semibold" id="tab-ret-open-btn" data-bs-toggle="tab" data-bs-target="#tab-ret-open" type="button" role="tab">
      <?= esc(lang('Production.pro.tab_ret', ['count' => count($openReturns ?? [])])) ?>
    </button>
  </li>
</ul>

<div class="tab-content">
<div class="tab-pane fade show active" id="tab-pro-list" role="tabpanel">
<section class="jfn-card mt-3" data-live-refresh-zone="d3-pro-list" data-live-domain="D3">
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table d3-table-cards" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col"><?= esc(lang('Production.pro.col_created')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_pro_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_type')) ?></th>
          <th scope="col" class="ux-minw-185px"><?= esc(lang('Production.pro.col_fg')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_target_pcs')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_wo_progress')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_status')) ?></th>
          <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_est_hpp')) ?></th><?php endif; ?>
          <th scope="col" class="no-sort d3-sticky-action"><?= esc(lang('Production.pro.col_action')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php if ($rows === []): ?><?= view('d3/partials/ui/empty_state', ['message' => lang('Production.pro.empty_filtered'), 'colspan' => ! empty($canViewFinancials) ? 9 : 8]) ?><?php endif; ?>
      <?php foreach ($rows as $row): ?>
        <?php
        $typeChip = match ($row['pro_type']) {
            'TAMBAHAN_RETUR' => 'jfn-chip-red',
            'KONSOLIDASI'    => 'jfn-chip-blue',
            default          => 'jfn-chip-gray',
        };
        $typeLabel = match ($row['pro_type']) {
            'TAMBAHAN_RETUR' => lang('Production.pro.type_return'),
            'KONSOLIDASI'    => lang('Production.pro.type_cons'),
            'TUNGGAL'        => lang('Production.pro.type_single'),
            default          => (string) $row['pro_type'],
        };
        $displayStatus = \App\Modules\D3\Support\D3Presenter::proDisplayStatus((string) $row['status'], $row['has_rework'] ?? 0, $row['has_pending_material'] ?? 0);
        ?>
        <tr>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($row['created_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null)) ?></td>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro"><?= esc($row['pro_number']) ?></span></td>
          <td><span class="jfn-chip <?= $typeChip ?>"><?= esc($typeLabel) ?></span></td>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?> (BOM v<?= esc((string) $row['bom_version']) ?>)</span></td>
          <td class="jfn-num" data-order="<?= esc((string) $row['qty_target']) ?>"><?= esc($fmtNum($row['qty_target'])) ?></td>
          <td data-order="<?= esc((string) ((int) ($row['wo_total_count'] ?? 0) > 0 ? round(((int) ($row['wo_passed_count'] ?? 0) / (int) $row['wo_total_count']) * 100, 2) : 0), 'attr') ?>">
            <?php
            $woPassed = (int) ($row['wo_passed_count'] ?? 0);
            $woTotal  = max(1, (int) ($row['wo_total_count'] ?? 4));
            $woPct    = (int) round(($woPassed / $woTotal) * 100);
            $barCls   = ($row['has_rework'] ?? 0) > 0
                ? 'bg-danger'
                : (($row['has_pending_material'] ?? 0) > 0
                    ? 'bg-warning'
                    : ($woPassed >= $woTotal ? 'bg-success' : 'bg-primary'));
            ?>
            <div class="d-flex justify-content-between small mb-1">
              <span class="fw-semibold"><?= esc(lang('Production.pro.wo_passed_fmt', ['passed' => (string) $woPassed, 'total' => (string) $woTotal])) ?></span>
              <span class="jfn-caption"><?= $woPct ?>%</span>
            </div>
            <div class="progress d3-progress--sm">
              <div class="progress-bar <?= $barCls ?>" role="progressbar" style="--d3-progress: <?= $woPct ?>%" aria-valuenow="<?= $woPct ?>" aria-valuemin="0" aria-valuemax="100"></div>
            </div>
          </td>
          <td><span class="jfn-chip <?= esc($displayStatus['chip'], 'attr') ?>"><?= esc($displayStatus['label']) ?></span></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money" data-order="<?= esc((string) $row['hpp_per_unit']) ?>"><?= esc($fmtRp($row['hpp_per_unit'])) ?></td><?php endif; ?>
          <td class="d3-sticky-action"><?php if ($canView ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/orders/' . $row['id']) ?>"><?= esc(lang('Production.pro.detail_btn')) ?></a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
</div>

<div class="tab-pane fade" id="tab-so-open" role="tabpanel">
<section class="jfn-card mt-3" data-live-refresh-zone="d3-pro-so-queue" data-live-domain="D3">
  <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.pro.so_ready')) ?></h2></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col"><?= esc(lang('Production.pro.col_created')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_so_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_customer')) ?></th>
          <th scope="col" class="ux-minw-185px"><?= esc(lang('Production.pro.col_fg')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_so_status')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_remaining_pcs')) ?></th>
          <th scope="col" class="no-sort d3-sticky-action"><?= esc(lang('Production.pro.col_action')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php if ($openOrders === []): ?>
        <tr><td colspan="7" class="text-center jfn-caption py-3"><?= esc(lang('Production.pro.empty_so')) ?></td></tr>
      <?php endif; ?>
      <?php foreach ($openOrders as $so): ?>
        <?php $soCreated = ! empty($so['created_at']) ? \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($so['created_at']) : formatDisplayWib(! empty($so['so_date']) ? (string) $so['so_date'] : null, 'd/m/Y', '-'); ?>
        <tr>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($so['created_at'] ?? $so['so_date'] ?? ''), 'attr') ?>"><?= esc($soCreated) ?></td>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc($so['so_number']) ?></span></td>
          <td><?= esc($so['customer_name']) ?></td>
          <td><?= esc($so['item_name']) ?></td>
          <td><span class="jfn-chip jfn-chip-green"><?= esc(match ((string) $so['status']) { 'Approved' => lang('Production.pro.status_approved'), 'Partially Delivered' => lang('Production.pro.status_partial'), default => (string) $so['status'] }) ?></span></td>
          <td class="jfn-num fw-semibold"><?= esc($fmtNum($so['qty_unallocated_base'])) ?> pcs</td>
          <td>
            <?php if ($canManage): ?>
              <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/orders/create?sales_order_item_id=' . (int) $so['sales_order_item_id']) ?>"><?= esc(lang('Production.pro.create_btn')) ?></a>
            <?php else: ?>
              <span class="jfn-caption">-</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
</div>

<div class="tab-pane fade" id="tab-ret-open" role="tabpanel">
<section class="jfn-card mt-3" data-live-refresh-zone="d3-pro-retur-queue" data-live-domain="D3">
  <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.pro.ret_ready')) ?></h2></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col"><?= esc(lang('Production.pro.col_created')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_approved')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_ret_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_so_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.pro.col_customer')) ?></th>
          <th scope="col" class="ux-minw-185px"><?= esc(lang('Production.pro.col_fg')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.pro.col_ret_qty_pcs')) ?></th>
          <th scope="col" class="no-sort d3-sticky-action"><?= esc(lang('Production.pro.col_action')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($openReturns)): ?>
        <tr><td colspan="8" class="text-center jfn-caption py-3"><?= esc(lang('Production.pro.empty_ret')) ?></td></tr>
      <?php endif; ?>
      <?php foreach (($openReturns ?? []) as $ret): ?>
        <tr>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($ret['created_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($ret['created_at'] ?? null)) ?></td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($ret['approved_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($ret['approved_at'] ?? null)) ?></td>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-ret"><?= esc($ret['return_number']) ?></span></td>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-so"><?= esc($ret['so_number']) ?></span></td>
          <td><?= esc($ret['customer_name']) ?></td>
          <td><?= esc(($ret['item_code'] ?? '') . ' - ' . ($ret['item_name'] ?? '')) ?></td>
          <td class="jfn-num fw-semibold"><?= esc($fmtNum($ret['qty_returned_base'] ?? 0)) ?> pcs</td>
          <td>
            <?php if ($canManage): ?>
              <a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url('production/orders/create?sales_return_id=' . (int) $ret['sales_return_id']) ?>"><?= esc(lang('Production.pro.create_btn')) ?></a>
            <?php else: ?>
              <span class="jfn-caption">-</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
</div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-shortcuts.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-pro-index.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
