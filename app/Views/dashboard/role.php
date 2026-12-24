<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$permissions = is_array($permissions ?? null) ? $permissions : [];
$menus       = is_array($definition['menus'] ?? null) ? $definition['menus'] : [];
?>
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1"><?= esc(lang('Admin.common.dashboard_role_title', ['role' => (string) ($definition['label'] ?? lang('Nav.roles.internal_user'))])) ?></h1>
    <p class="jfn-caption mt-1 mb-0">
      <?= esc(lang('Admin.common.dashboard_role_welcome', ['name' => (string) ($userName ?? ''), 'desc' => (string) ($definition['description'] ?? '')])) ?>
    </p>
  </div>
  <span class="jfn-chip jfn-chip-green"><?= esc((string) ($definition['domain'] ?? 'SYS')) ?></span>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-warning mb-3" role="alert"><?= esc((string) $error) ?></div>
<?php endif; ?>

<?php if (! empty($metrics)): ?>
  <div class="row g-3 mb-3">
    <?php foreach ($metrics as $metric): ?>
      <div class="col-12 col-sm-6 col-xl-3">
        <div class="jfn-kpi-card jfn-kpi-card--<?= esc((string) $metric['tone']) ?>">
          <div class="jfn-kpi-title"><?= esc((string) $metric['label']) ?></div>
          <div class="jfn-kpi-value"><?= esc((string) $metric['value']) ?></div>
          <div class="jfn-kpi-caption"><?= esc((string) $metric['caption']) ?></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<section class="jfn-info-card">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Admin.common.dashboard_role_menu_title', ['role' => (string) ($definition['label'] ?? '')])) ?></h2>
  </div>
  <p class="jfn-caption">
    <?= esc(lang('Admin.common.dashboard_role_menu_note')) ?>
  </p>
  <?php if ($menus === []): ?>
    <div class="jfn-alert jfn-alert-info mb-0">
      <span><?= esc(lang('Admin.roles.custom_dashboard_empty')) ?></span>
    </div>
  <?php else: ?>
    <div class="row g-3">
      <?php foreach ($menus as $menu): ?>
        <div class="col-12 col-md-6 col-xl-4">
          <article class="h-100 border p-3" style="border-radius: 4px; background: var(--jfn-surface); border-color: var(--jfn-border) !important;">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <h3 class="h6 mb-2"><?= esc((string) $menu[0]) ?></h3>
              <?php if (! empty($menu[3])): ?><span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.common.available')) ?></span><?php else: ?><span class="jfn-chip jfn-chip-amber"><?= esc(lang('Admin.common.coming_soon')) ?></span><?php endif; ?>
            </div>
            <p class="jfn-caption mb-2"><?= esc((string) $menu[1]) ?></p>
            <span class="jfn-chip jfn-chip-green-outline"><?= esc((string) $menu[2]) ?></span>
            <?php if (! empty($menu[3])): ?><div class="mt-3"><a class="btn-jfn-primary btn-jfn-sm" href="<?= site_url((string) $menu[3]) ?>"><?= esc(lang('Admin.common.open_page')) ?></a></div><?php endif; ?>
          </article>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="jfn-info-card mt-3">
  <div class="jfn-card-header">
    <h2 class="jfn-h3"><?= esc(lang('Admin.common.account_summary')) ?></h2>
  </div>
  <p class="mb-1"><?= esc(lang('Common.labels.name')) ?>: <strong><?= esc((string) ($userName ?? '')) ?></strong></p>
  <p class="mb-1"><?= esc(lang('Common.labels.role')) ?>: <strong><?= esc(ui_role_label((string) ($roleCode ?? ''), (string) ($userRole ?? ''))) ?></strong></p>
  <p class="mb-1"><?= esc(lang('Admin.common.domain_label')) ?>: <strong><?= esc((string) ($domainCode ?? 'SYS')) ?></strong></p>
</section>
<?= $this->endSection() ?>
