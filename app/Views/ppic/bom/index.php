<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<?php $queryStr = http_build_query($filters); ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Production.bom.index_title')) ?></h1>
  </div>
  <div class="jfn-page-actions ppic-actions">

    <?php if ($canManage): ?>
      <a class="btn-jfn-primary" href="<?= site_url('production/bom/create') ?>"><?= esc(lang('Production.bom.add_btn')) ?></a>
    <?php endif; ?>
  </div>
</div>
<section class="jfn-card">
  <form method="get" class="ppic-filter-grid ppic-filter-grid--bom">
    <div><label class="form-label jfn-label" for="q"><?= esc(lang('Production.bom.filter_search')) ?></label><input class="form-control" id="q" name="q" type="search" maxlength="100" data-d3-search value="<?= esc($filters['q']) ?>" placeholder="<?= esc(lang('Production.bom.filter_search_ph'), 'attr') ?>"></div>
    <div><label class="form-label jfn-label" for="status"><?= esc(lang('Production.bom.filter_status')) ?></label><select class="form-select" id="status" name="status"><option value=""><?= esc(lang('Production.bom.filter_status_all')) ?></option><option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>><?= esc(lang('Production.bom.default_active')) ?></option><option value="belum_default" <?= $filters['status'] === 'belum_default' ? 'selected' : '' ?>><?= esc(lang('Production.bom.belum_default')) ?></option><option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>><?= esc(lang('Production.bom.inactive')) ?></option></select></div>
    <div><label class="form-label jfn-label" for="version"><?= esc(lang('Production.bom.filter_version')) ?></label><select class="form-select" id="version" name="version"><option value=""><?= esc(lang('Production.bom.all_versions')) ?></option><?php foreach (($versions ?? []) as $versionOption): ?><option value="<?= esc((string) $versionOption) ?>" <?= (string) $filters['version'] === (string) $versionOption ? 'selected' : '' ?>>v<?= esc((string) $versionOption) ?></option><?php endforeach; ?></select></div>
    <?= view('d3/partials/ui/filter_actions', ['resetUrl' => site_url('production/bom'), 'submitLabel' => lang('Production.bom.filter_submit')]) ?>
  </form>
</section>
<section class="jfn-card mt-3">
  <div class="jfn-card-header"><h2 class="jfn-h3"><?= esc(lang('Production.bom.index_title')) ?></h2><span class="jfn-chip jfn-chip-green"><?= esc(lang('Production.bom.rows_badge', ['count' => $result['total']])) ?></span></div>
  <div class="jfn-table-wrap ppic-table-wrap">
    <table class="jfn-table ppic-table d3-table-cards" data-jfn-datatable="true" data-dt-order-col="0" data-dt-order-dir="asc">
      <thead><tr><th scope="col"><?= esc(lang('Production.bom.col_product')) ?></th><th scope="col"><?= esc(lang('Production.bom.col_version')) ?></th><th scope="col"><?= esc(lang('Production.bom.col_status')) ?></th><th scope="col"><?= esc(lang('Production.bom.col_level_item')) ?></th><th scope="col"><?= esc(lang('Production.bom.col_created')) ?></th><?php if (! empty($canViewFinancials)): ?><th scope="col" class="jfn-num"><?= esc(lang('Production.bom.col_hpp_pcs')) ?></th><?php endif; ?><th scope="col" class="no-sort d3-sticky-action"><?= esc(lang('Production.bom.col_action')) ?></th></tr></thead>
      <tbody>
      <?php if ($result['rows'] === []): ?>
        <tr><td colspan="<?= ! empty($canViewFinancials) ? 7 : 6 ?>" class="jfn-empty-state"><?= esc(lang('Production.bom.empty_filtered')) ?></td></tr>
      <?php endif; ?>
      <?php foreach ($result['rows'] as $row): ?>
        <?php
        $rowStatusCode = (string) ($row['status'] ?? '');
        $rowStatusText = match ($rowStatusCode) {
            'ACTIVE' => lang('Production.bom.default_active'),
            'BELUM_DEFAULT' => lang('Production.bom.belum_default'),
            default => lang('Production.bom.inactive'),
        };
        ?>
        <tr>
          <td><strong><?= esc($row['item_code']) ?></strong><br><span class="jfn-caption"><?= esc($row['item_name']) ?></span></td>
          <td data-order="<?= esc((string) $row['version'], 'attr') ?>">v<?= esc((string) $row['version']) ?></td>
          <td data-order="<?= $row['is_active'] ? '2' : (! empty($row['belum_default']) ? '1' : '0') ?>">
            <span class="jfn-chip <?= $rowStatusCode === 'ACTIVE' ? 'jfn-chip-green' : ($rowStatusCode === 'BELUM_DEFAULT' ? 'jfn-chip-amber' : 'jfn-chip-gray') ?>">
              <?= esc($rowStatusText) ?>
            </span>
          </td>
          <td data-order="<?= esc((string) $row['item_count'], 'attr') ?>"><?= esc(lang('Production.bom.level_item_fmt', ['levels' => $row['level_count'], 'items' => $row['item_count']])) ?></td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($row['created_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null)) ?></td>
          <?php if (! empty($canViewFinancials)): ?><td class="jfn-num d3-money" data-order="<?= esc((string) $row['estimated_hpp_per_unit']) ?>">Rp <?= esc(number_format($row['estimated_hpp_per_unit'], 2, ',', '.')) ?></td><?php endif; ?>
          <td class="d3-sticky-action">
            <div class="ppic-row-actions">
              <?php if ($canView ?? false): ?><a class="btn-jfn-secondary btn-jfn-sm" href="<?= site_url('production/bom/' . $row['id']) ?>"><?= esc(lang('Production.bom.detail_btn')) ?></a><?php endif; ?>
            </div>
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
