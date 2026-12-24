<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Nav.topbar.dashboard')) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc($userName ?? '') ?> &bull; <?= esc(ui_role_label((string) (session('role_code') ?? ''), (string) ($userRole ?? ''))) ?>
    </p>
  </div>
</div>

<section class="jfn-info-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Admin.common.account_summary')) ?></h2>
  </div>
  <p class="mb-1"><?= esc(lang('Common.labels.name')) ?>: <strong><?= esc($userName ?? '') ?></strong></p>
  <p class="mb-1"><?= esc(lang('Common.labels.role')) ?>: <strong><?= esc(ui_role_label((string) (session('role_code') ?? ''), (string) ($userRole ?? ''))) ?></strong></p>
  <p class="mb-1"><?= esc(lang('Admin.common.domain_label')) ?>: <strong><?= esc($domainCode ?? 'SYS') ?></strong></p>
</section>
<?= $this->endSection() ?>
