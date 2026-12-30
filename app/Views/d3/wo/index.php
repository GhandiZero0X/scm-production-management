<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php
$queryStr = http_build_query($filters);
$fmtNum   = static function (mixed $v, int $dec = 0): string {
    $f = number_format((float) ($v ?? 0), $dec, ',', '.');
    return $dec > 0 ? rtrim(rtrim($f, '0'), ',') : $f;
};
$fmtRp    = static fn (mixed $v): string => 'Rp ' . number_format((float) ($v ?? 0), 2, ',', '.');
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Production.wo.index_title')) ?></h1>
  </div>
  <div class="jfn-page-actions ppic-actions">

  </div>
</div>

<section class="jfn-card">
  <form method="get" class="ppic-filter-grid ppic-filter-grid--fields-4">
    <div><label class="form-label jfn-label" for="q"><?= esc(lang('Production.wo.filter_search')) ?></label><input class="form-control" id="q" name="q" type="search" maxlength="100" data-d3-search value="<?= esc($filters['q']) ?>" placeholder="<?= esc(lang('Production.wo.filter_search_ph'), 'attr') ?>"></div>
    <div><label class="form-label jfn-label" for="wo_type"><?= esc(lang('Production.wo.filter_stage')) ?></label><select class="form-select" id="wo_type" name="wo_type"><option value=""><?= esc(lang('Production.wo.filter_stage_all')) ?></option><option value="L1" <?= $filters['wo_type'] === 'L1' ? 'selected' : '' ?>><?= esc(lang('Production.wo.stage_l1')) ?></option><option value="L2" <?= $filters['wo_type'] === 'L2' ? 'selected' : '' ?>><?= esc(lang('Production.wo.stage_l2')) ?></option><option value="L3" <?= $filters['wo_type'] === 'L3' ? 'selected' : '' ?>><?= esc(lang('Production.wo.stage_l3')) ?></option></select></div>
    <div><label class="form-label jfn-label" for="status"><?= esc(lang('Production.wo.filter_status')) ?></label><select class="form-select" id="status" name="status"><option value=""><?= esc(lang('Production.wo.filter_status_all')) ?></option><?php foreach (['Draft' => lang('Production.wo.status_draft'), 'Pending Material' => lang('Production.wo.status_pending_mat'), 'Released' => lang('Production.wo.status_released'), 'In Progress' => lang('Production.wo.status_in_progress'), 'Rework' => lang('Production.wo.status_rework'), 'Completed' => lang('Production.wo.status_completed')] as $stVal => $stText): ?><option value="<?= $stVal ?>" <?= $filters['status'] === $stVal ? 'selected' : '' ?>><?= esc($stText) ?></option><?php endforeach; ?></select></div>
    <div><label class="form-label jfn-label" for="qc_status"><?= esc(lang('Production.wo.filter_qc')) ?></label><select class="form-select" id="qc_status" name="qc_status"><option value=""><?= esc(lang('Production.wo.filter_qc_all')) ?></option><option value="PENDING" <?= $filters['qc_status'] === 'PENDING' ? 'selected' : '' ?>><?= esc(lang('Production.wo.qc_pending_filter')) ?></option><option value="LULUS" <?= $filters['qc_status'] === 'LULUS' ? 'selected' : '' ?>><?= esc(lang('Production.wo.qc_pass')) ?></option><option value="TIDAK_LULUS" <?= $filters['qc_status'] === 'TIDAK_LULUS' ? 'selected' : '' ?>><?= esc(lang('Production.wo.qc_fail')) ?></option></select></div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('production/work-orders'), 'submitLabel' => lang('Production.reports.filter_btn'), 'resetLabel' => lang('Production.reports.reset_btn')]) ?>
  </form>
</section>

<section class="jfn-card mt-3" data-live-refresh-zone="d3-wo-list" data-live-domain="D3">
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table d3-table-cards d3-wo-table" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col"><?= esc(lang('Production.wo.col_created')) ?></th>
          <th scope="col"><?= esc(lang('Production.wo.col_wo_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.wo.col_pro_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.wo.col_stage')) ?></th>
          <th scope="col"><?= esc(lang('Production.wo.col_fg')) ?></th>
          <th scope="col" class="jfn-num"><?= esc(lang('Production.wo.col_target_output')) ?></th>
          <th scope="col"><?= esc(lang('Production.wo.col_status')) ?></th>
          <th scope="col"><?= esc(lang('Production.wo.col_finished')) ?></th>
          <?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num d3-money"><?= esc(lang('Production.wo.col_hpp_stage')) ?></th><?php endif; ?>
          <th scope="col" class="no-sort d3-sticky-action"><?= esc(lang('Production.wo.col_action')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php if ($rows === []): ?><?= view('d3/partials/ui/empty_state', ['message' => lang('Production.wo.empty_filtered'), 'colspan' => ! empty($canViewFinancials) ? 10 : 9]) ?><?php endif; ?>
      <?php foreach ($rows as $row): ?>
        <?php
        $stChip = match ($row['status']) {
            'Completed'        => 'jfn-chip-green',
            'Rework'           => 'jfn-chip-red',
            'Pending Material' => 'jfn-chip-amber',
            'In Progress', 'Released' => 'jfn-chip-blue',
            default            => 'jfn-chip-gray',
        };
        $stLabel = ! empty($row['display_status']) ? (string) $row['display_status'] : match ($row['status']) {
            'Draft'            => lang('Production.wo.status_draft'),
            'Pending Material' => lang('Production.wo.status_pending_mat'),
            'Released'         => lang('Production.wo.status_released'),
            'In Progress'      => lang('Production.wo.status_in_progress'),
            'Rework'           => lang('Production.wo.status_rework'),
            'Completed'        => lang('Production.wo.status_completed'),
            default            => (string) $row['status'],
        };
        $btnLabel = lang('Production.wo.view_wo');
        $btnClass = 'btn-jfn-secondary';
        $btnUrl = site_url('production/work-orders/' . $row['id']);
        $canInspectRow = ! empty($canQcInspect) && ! empty($row['inspection_ready']);
        if ($canInspectRow) {
            $btnLabel = lang('Production.wo.fill_qc');
            $btnClass = 'btn-jfn-primary';
            $btnUrl = site_url('qc/line-inspections/inspect/' . $row['id']);
        } elseif ($canManage) {
            [$btnLabel, $btnClass] = match ($row['status']) {
                'Draft'                     => [lang('Production.wo.open_wo'), 'btn-jfn-primary'],
                'Pending Material'          => [lang('Production.wo.view_wo'), 'btn-jfn-secondary'],
                'Released', 'In Progress'   => [lang('Production.wo.work_btn'), 'btn-jfn-primary'],
                'Rework'                    => [lang('Production.wo.fix_btn'), 'btn-jfn-danger-outline'],
                default                     => [lang('Production.wo.view_wo'), 'btn-jfn-secondary'],
            };
        }
        ?>
        <tr>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($row['created_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null)) ?></td>
          <td data-order="<?= esc((string) $row['wo_number'], 'attr') ?>">
            <?php if ($canView ?? false): ?><a class="jfn-doc-pill jfn-doc-wo" href="<?= site_url('production/work-orders/' . $row['id']) ?>"><?= esc($row['wo_number']) ?></a><?php else: ?><span class="jfn-doc-pill jfn-doc-wo"><?= esc($row['wo_number']) ?></span><?php endif; ?>
          </td>
          <td data-order="<?= esc((string) $row['pro_number'], 'attr') ?>"><?php if ($canView ?? false): ?><a class="jfn-doc-pill jfn-doc-pro" href="<?= site_url('production/orders/' . $row['pro_id']) ?>"><?= esc($row['pro_number']) ?></a><?php else: ?><span class="jfn-doc-pill jfn-doc-pro"><?= esc($row['pro_number']) ?></span><?php endif; ?></td>
          <td><strong><?= esc($row['wo_type']) ?></strong> - <?= esc(\App\Modules\D3\Support\D3Presenter::stageName((string) $row['wo_type'], (string) $row['level_name'])) ?><?php if (! empty($row['output_item_name']) && in_array($row['wo_type'], ['L1', 'L2'], true)): ?><br><span class="jfn-caption"><?= esc($row['output_item_name']) ?></span><?php endif; ?></td>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
          <?php $rowUom = strtolower((string) ($row['output_uom'] ?? 'pcs')); $rowDec = $rowUom === 'kg' ? 2 : 0; ?>
          <td class="jfn-num" data-order="<?= esc((string) ((float) ($row['qty_target'] ?? 0) > 0 ? round(((float) ($row['qty_output'] ?? 0) / (float) $row['qty_target']) * 100, 2) : 0), 'attr') ?>"><?= esc($fmtNum($row['qty_output'], $rowDec)) ?> / <?= esc($fmtNum($row['qty_target'], $rowDec)) ?> <?= esc($rowUom) ?></td>
          <td><span class="jfn-chip <?= $stChip ?>"><?= esc($stLabel) ?></span></td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($row['completed_at'] ?? ''), 'attr') ?>"><?= ! empty($row['completed_at']) ? esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['completed_at'])) : '-' ?></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money" data-order="<?= esc((string) $row['hpp_level_total'], 'attr') ?>"><span class="d3-hpp-level-value"><?= esc($fmtRp($row['hpp_level_total'])) ?></span></td><?php endif; ?>
          <td class="d3-sticky-action"><?php if ($canView ?? false): ?><a class="<?= $btnClass ?> btn-jfn-sm" href="<?= esc($btnUrl, 'attr') ?>"><?= esc($btnLabel) ?></a><?php endif; ?></td>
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
