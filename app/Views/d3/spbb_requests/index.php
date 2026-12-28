<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/css/ppic.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= view('d3/partials/toast_link') ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Production.spbb_requests.index_title')) ?></h1>
  </div>
  <div class="jfn-page-actions">
    <?php if ($canManage ?? false): ?><a class="btn-jfn-primary" href="<?= site_url('production/spbb-requests/create') ?>"><?= esc(lang('Production.spbb_requests.add_btn')) ?></a><?php endif; ?>
  </div>
</div>

<section class="jfn-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Production.spbb_requests.history_title')) ?></h2>
    <span class="jfn-chip jfn-chip-amber"><?= esc(count($rows) >= 100 ? lang('Production.spbb_requests.docs_first_100', ['count' => count($rows)]) : lang('Production.spbb_requests.docs_count', ['count' => count($rows)])) ?></span>
  </div>
  <div class="jfn-table-wrap" data-live-refresh-zone="d3-spbb-requests" data-live-domain="D3">
    <table class="jfn-table" data-jfn-datatable="true" data-dt-order-col="1" data-dt-order-dir="desc">
      <thead>
        <tr>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_spbb_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_created')) ?></th>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_wo_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_pro_no')) ?></th>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_parent')) ?></th>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_reason')) ?></th>
          <th scope="col"><?= esc(lang('Production.spbb_requests.col_status')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php if ($rows === []): ?><?= view('d3/partials/ui/empty_state', ['message' => lang('Production.spbb_requests.empty'), 'colspan' => 7]) ?><?php endif; ?>
      <?php foreach ($rows as $row): ?>
        <?php $st = (string) ($row['status'] ?? 'Requested'); ?>
        <tr>
          <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($row['spbb_number'] ?? $row['doc_number'] ?? '-') ?></span></td>
          <td class="jfn-nowrap" data-order="<?= esc((string) ($row['created_at'] ?? ''), 'attr') ?>"><?= esc(\App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null)) ?><?php if (! empty($row['posted_at'])): ?><div class="jfn-caption"><?= esc(lang('Production.spbb_requests.posted_at', ['time' => \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['posted_at'])])) ?></div><?php endif; ?></td>
          <td class="jfn-nowrap"><?php if (! empty($row['work_order_id'] ?? $row['wo_id'] ?? null)): ?><a class="jfn-doc-pill jfn-doc-wo text-decoration-none" href="<?= site_url('production/work-orders/' . (int) ($row['work_order_id'] ?? $row['wo_id'])) ?>"><?= esc($row['wo_number'] ?? ('WO #' . ($row['work_order_id'] ?? $row['wo_id']))) ?></a><?php else: ?>-<?php endif; ?></td>
          <td class="jfn-nowrap"><?php if (! empty($row['pro_id'])): ?><a class="jfn-doc-pill jfn-doc-pro text-decoration-none" href="<?= site_url('production/orders/' . (int) $row['pro_id']) ?>"><?= esc($row['pro_number'] ?? ('PRO #' . $row['pro_id'])) ?></a><?php else: ?>-<?php endif; ?></td>
          <td><?= esc($row['parent_spbb_number'] ?? ($row['parent_spbb_id'] ? 'SPBB #' . $row['parent_spbb_id'] : '-')) ?></td>
          <td><?= esc($row['request_notes'] ?? $row['notes'] ?? '-') ?></td>
          <td><span class="jfn-chip <?= $st === 'Posted' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc(match ($st) { 'Posted' => lang('Production.spbb_requests.status_posted'), 'Draft' => lang('Production.spbb_requests.status_draft'), default => lang('Production.spbb_requests.status_waiting') }) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-table.js') ?>"></script>
<script src="<?= \App\Modules\D3\Support\D3Presenter::asset('assets/js/d3/d3-ux.js') ?>"></script>
<?= $this->endSection() ?>
