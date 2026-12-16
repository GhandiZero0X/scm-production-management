<?php
/**
 * Global Topbar Partial — PT Jatim Food Nusantara ("Snack Kentang")
 * Lokasi: app/Views/layouts/partials/topbar.php
 */

$roleLabels = [
    'admin_master' => 'Admin Master Data',
    'sales'        => 'Sales Staff',
    'manager_so'   => 'Manager SO',
    'ppic_manager' => 'PPIC Manager',
    'production'   => 'Production Staff',
    'warehouse'    => 'Warehouse Staff',
    'qc_inspector' => 'QC Inspector',
    'logistics'    => 'Logistics Staff',
    'manajemen'    => 'Manajemen / Pimpinan',
];

$roleCode    = $roleCode ?? session('role_code') ?? 'admin_master';
$userName    = $userName ?? session('full_name') ?? 'Andi Pratama';
$userRole    = $userRole ?? ($roleLabels[$roleCode] ?? 'Pengguna Internal');
$domainCode  = strtoupper((string) ($domainCode ?? 'SYS'));
$notifCount  = (int) ($notifCount ?? 0);
$breadcrumbs = $breadcrumbs ?? [
    ['label' => $breadcrumbParent ?? 'Utama', 'url' => site_url('dashboard')],
    ['label' => $breadcrumbCurrent ?? 'Dashboard', 'url' => null],
];

$words    = preg_split('/\s+/', trim($userName)) ?: ['JF'];
$initials = mb_strtoupper(
    mb_substr($words[0], 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : mb_substr($words[0], 1, 1))
);
?>

<header class="jfn-topbar">
  <div class="d-flex align-items-center gap-3 min-w-0">
    <button type="button" class="btn-jfn-ghost btn-jfn-sm d-lg-none px-2" data-jfn-sidebar-toggle aria-label="Buka Menu">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
    </button>

    <ol class="jfn-breadcrumb">
      <?php foreach ($breadcrumbs as $idx => $crumb): ?>
        <?php $isLast = ($idx === array_key_last($breadcrumbs)); ?>
        <?php if ($idx > 0): ?>
          <li aria-hidden="true">›</li>
        <?php endif; ?>
        <?php if (! $isLast && ! empty($crumb['url'])): ?>
          <li><a href="<?= esc($crumb['url']) ?>"><?= esc($crumb['label']) ?></a></li>
        <?php else: ?>
          <li class="current"><?= esc($crumb['label']) ?></li>
        <?php endif; ?>
      <?php endforeach; ?>
    </ol>
  </div>

  <div class="jfn-topbar-right">
    <span class="jfn-doc-pill jfn-doc-code d-none d-md-inline-flex"><?= esc($domainCode) ?></span>

    <?php
    $notifUrl = $notifUrl ?? (in_array($roleCode, ['ppic_manager', 'production'], true) ? site_url('production/notifications') : null);
    ?>
    <?php if ($notifUrl !== null): ?>
      <a href="<?= esc($notifUrl) ?>" class="btn-jfn-ghost btn-jfn-sm px-2 position-relative text-decoration-none" title="Notifikasi Produksi" aria-label="Notifikasi Produksi">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        <?php if ($notifCount > 0): ?>
          <span class="jfn-nav-badge ms-1"><?= $notifCount ?></span>
        <?php endif; ?>
      </a>
    <?php else: ?>
      <button type="button" class="btn-jfn-ghost btn-jfn-sm px-2 position-relative" title="Notifikasi" aria-label="Notifikasi" onclick="if (window.JfnERP?.toast) window.JfnERP.toast(<?= $notifCount > 0 ? json_encode('Anda memiliki ' . $notifCount . ' notifikasi aktif.') : json_encode('Tidak ada notifikasi baru saat ini.') ?>, 'info');">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        <?php if ($notifCount > 0): ?>
          <span class="jfn-nav-badge ms-1"><?= $notifCount ?></span>
        <?php endif; ?>
      </button>
    <?php endif; ?>

    <div class="jfn-user-chip">
      <span class="jfn-avatar"><?= esc($initials) ?></span>
      <div class="d-none d-sm-block">
        <div class="jfn-user-name"><?= esc($userName) ?></div>
        <div class="jfn-user-role"><?= esc($userRole) ?></div>
      </div>
    </div>

    <form method="post" action="<?= site_url('logout') ?>" class="d-inline-flex m-0">
      <?= csrf_field() ?>
      <button type="submit" class="btn-jfn-secondary btn-jfn-sm" title="Keluar" aria-label="Keluar">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        <span>Keluar</span>
      </button>
    </form>
  </div>
</header>