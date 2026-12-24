<?php
/**
 * Global Topbar Partial — PT Jatim Food Nusantara ("Snack Kentang")
 * Lokasi: app/Views/layouts/partials/topbar.php
 */

$roleCode    = $roleCode ?? session('role_code') ?? 'admin_master';
$userName    = $userName ?? session('full_name') ?? 'Andi Pratama';
$userRole    = ui_role_label((string) $roleCode, (string) ($userRole ?? session('role_name') ?? ''));
$domainCode  = strtoupper((string) ($domainCode ?? 'SYS'));
$notifCount  = (int) ($notifCount ?? 0);
// Badge awal Production dan PPIC selalu dari hitungan pekerjaan belum selesai backend
// D3 yang sama dengan polling, bukan angka antrean dari controller halaman.
// Tanpa ini badge berubah setiap pindah halaman atau refresh.
if (in_array($roleCode, ['ppic_manager', 'production'], true) && (int) session('user_id') > 0) {
    try {
        $d3Notif = (new \App\Modules\D3\Services\D3NotificationService())
            ->listForUser((int) session('user_id'), $roleCode, 1);
        $notifCount = (int) $d3Notif['pending_count'];
    } catch (\Throwable) {
        // Tetap pakai angka dari controller bila layanan notifikasi gagal.
    }
}
$breadcrumbs = $breadcrumbs ?? [
    ['label' => $breadcrumbParent ?? lang('Nav.topbar.home'), 'url' => site_url('dashboard')],
    ['label' => $breadcrumbCurrent ?? lang('Nav.topbar.dashboard'), 'url' => null],
];

$words    = preg_split('/\s+/', trim($userName)) ?: ['JF'];
$initials = mb_strtoupper(
    mb_substr($words[0], 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : mb_substr($words[0], 1, 1))
);
?>

<header class="jfn-topbar">
  <div class="d-flex align-items-center gap-3 min-w-0">
    <button type="button" class="btn-jfn-ghost btn-jfn-sm px-2" data-jfn-sidebar-toggle aria-label="<?= esc(lang('Nav.toggle_sidebar'), 'attr') ?>" title="<?= esc(lang('Nav.toggle_sidebar'), 'attr') ?>">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
    </button>

    <ol class="jfn-breadcrumb">
      <?php foreach ($breadcrumbs as $idx => $crumb): ?>
        <?php $isLast = ($idx === array_key_last($breadcrumbs)); ?>
        <?php if ($idx > 0): ?>
          <li aria-hidden="true">›</li>
        <?php endif; ?>
        <?php if ($isLast): ?>
          <li class="current"><?= esc($crumb['label']) ?></li>
        <?php elseif (! empty($crumb['url'])): ?>
          <li><a href="<?= esc($crumb['url']) ?>"><?= esc($crumb['label']) ?></a></li>
        <?php else: ?>
          <li><?= esc($crumb['label']) ?></li>
        <?php endif; ?>
      <?php endforeach; ?>
    </ol>
  </div>

  <div class="jfn-topbar-right">
    <span class="jfn-doc-pill jfn-doc-code d-none d-md-inline-flex"><?= esc($domainCode) ?></span>

    <?php
    $notifUrl = $notifUrl ?? (in_array($roleCode, ['ppic_manager', 'production'], true) ? site_url('production/notifications') : null);
    ?>
    <button type="button" id="jfnNotifBtn" class="btn-jfn-ghost btn-jfn-sm px-2 position-relative" data-jfn-popover-target="jfnNotifPopover" title="<?= esc(lang('Nav.topbar.notifications'), 'attr') ?>" aria-label="<?= esc(lang('Nav.topbar.notifications'), 'attr') ?>" style="min-height: 44px; min-width: 44px;">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      <span id="jfnNotifBadge" class="jfn-nav-badge ms-1 <?= $notifCount > 0 ? '' : 'd-none' ?>"><?= $notifCount ?></span>
    </button>

    <div class="jfn-user-chip">
      <span class="jfn-avatar"><?= esc($initials) ?></span>
      <div class="d-none d-sm-block">
        <div class="jfn-user-name"><?= esc($userName) ?></div>
        <div class="jfn-user-role"><?= esc($userRole) ?></div>
      </div>
    </div>

    <a href="<?= site_url('account/security') ?>" class="btn-jfn-ghost btn-jfn-sm" title="<?= esc(lang('Nav.topbar.settings'), 'attr') ?>" aria-label="<?= esc(lang('Nav.topbar.settings'), 'attr') ?>">
      <i class="bi bi-gear"></i>
      <span class="d-none d-md-inline"><?= esc(lang('Nav.topbar.settings')) ?></span>
    </a>

    <form method="post" action="<?= site_url('logout') ?>" class="d-inline-flex m-0">
      <?= csrf_field() ?>
      <button type="submit" class="btn-jfn-secondary btn-jfn-sm" title="<?= esc(lang('Nav.topbar.logout'), 'attr') ?>" aria-label="<?= esc(lang('Nav.topbar.logout'), 'attr') ?>">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        <span><?= esc(lang('Nav.topbar.logout')) ?></span>
      </button>
    </form>
  </div>
</header>

<div id="jfnNotifPopover" class="jfn-popover-panel p-0" style="width: 340px;" aria-label="<?= esc(lang('Common.notifications.list_aria'), 'attr') ?>">
  <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
    <span class="fw-bold" style="font-size: 15px;"><?= esc(lang('Common.notifications.title')) ?></span>
    <span class="jfn-caption" id="jfnNotifHeaderCount"><?= esc(lang('Common.notifications.loading')) ?></span>
  </div>
  <div id="jfnNotifList" class="p-2" style="max-height: min(360px, calc(100vh - 140px)); overflow-y: auto; overscroll-behavior: contain; -webkit-overflow-scrolling: touch;">
    <div class="jfn-caption text-center py-3"><?= esc(lang('Common.notifications.loading_list')) ?></div>
  </div>
  <?php if ($notifUrl !== null): ?>
    <div class="border-top px-3 py-2 text-center">
      <a href="<?= esc($notifUrl) ?>" class="fw-bold text-decoration-none" style="font-size: 14px; color: var(--jfn-primary);"><?= esc(lang('Common.notifications.view_all_prod')) ?></a>
    </div>
  <?php endif; ?>
</div>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const badge = document.getElementById('jfnNotifBadge');
    const listEl = document.getElementById('jfnNotifList');
    const countEl = document.getElementById('jfnNotifHeaderCount');
    if (!badge || !listEl || !countEl) return;

    // Jika halaman memakai unified cursor-based toast poller (notifications.js / D2 legacy),
    // biarkan poller tersebut yang mengelola lonceng & pop-up kanan bawah agar tidak duplikat.
    if (document.body.dataset.notifPollUrl || document.body.dataset.d2NotifPollUrl) {
      return;
    }

    const escHtml = (val) => {
      if (window.JfnERP && typeof window.JfnERP.escapeHtml === 'function') {
        return window.JfnERP.escapeHtml(val);
      }
      return String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    };

    const syncSidebarBadges = (badges) => {
      if (!badges || typeof badges !== 'object') return;
      document.querySelectorAll('[data-jfn-badge-key]').forEach((el) => {
        const key = el.getAttribute('data-jfn-badge-key');
        if (!key || !Object.prototype.hasOwnProperty.call(badges, key)) return;
        const val = Number(badges[key] || 0);
        el.textContent = String(val);
        el.classList.toggle('d-none', val <= 0);
      });
    };

    let isFetching = false;
    let stopped = false;

    const loadNotifications = async () => {
      if (stopped || isFetching) return;
      if (document.visibilityState === 'hidden') return;

      isFetching = true;
      try {
        const res = await fetch('<?= site_url('api/v1/notifications') ?>', {
          headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-Jfn-Background-Poll': '1'
          },
          credentials: 'same-origin',
          cache: 'no-store'
        });

        if (res.status === 423) {
          stopped = true;
          if (window.JfnERP && typeof window.JfnERP.redirectToLockScreen === 'function') {
            window.JfnERP.redirectToLockScreen();
          } else {
            window.location.replace(document.body?.dataset?.jfnLockScreenUrl || '/auth/lock-screen');
          }
          return;
        }
        if (res.status === 401 || (res.redirected && res.url && res.url.includes('/login'))) {
          stopped = true;
          return;
        }
        const notifI18n = (window.JfnERP && window.JfnERP.i18n && window.JfnERP.i18n.notifications) || {};
        const emptyText = notifI18n.empty || 'Tidak ada notifikasi baru.';
        const itemsSuffix = notifI18n.items_suffix || 'item';
        const importantLabel = notifI18n.important || 'Penting';
        const infoLabel = notifI18n.info || 'Info';

        if (!res.ok) {
          countEl.textContent = `0 ${itemsSuffix}`;
          listEl.innerHTML = `<div class="jfn-caption text-center py-3">${escHtml(emptyText)}</div>`;
          return;
        }

        const json = await res.json();
        const items = json?.data?.items || [];
        const count = Number(json?.data?.count || 0);
        syncSidebarBadges(json?.data?.badges);

        // Badge dan daftar topbar dipegang polling domain (D2 gudang, D3 produksi).
        if (document.body.dataset.d2NotifPollUrl || document.body.dataset.d3NotifPollUrl) {
          return;
        }

        if (count > 0) {
          badge.textContent = String(count);
          badge.classList.remove('d-none');
        } else {
          badge.classList.add('d-none');
        }
        countEl.textContent = `${count} ${itemsSuffix}`;

        if (items.length === 0) {
          listEl.innerHTML = `<div class="jfn-caption text-center py-3">${escHtml(emptyText)}</div>`;
          return;
        }

        const chipMap = { danger: 'jfn-chip-red', amber: 'jfn-chip-amber', info: 'jfn-chip-blue' };
        listEl.innerHTML = items.map((it) => `
          <a href="${escHtml(it.url)}" class="d-block p-2 rounded text-decoration-none text-reset mb-1" style="border: 1px solid var(--jfn-border);">
            <div class="d-flex align-items-center justify-content-between gap-2">
              <span class="fw-semibold small">${escHtml(it.title)}</span>
              <span class="jfn-chip ${chipMap[it.type] || 'jfn-chip-gray'}">${it.type === 'danger' ? escHtml(importantLabel) : escHtml(infoLabel)}</span>
            </div>
            <div class="jfn-caption mt-1">${escHtml(it.message)}</div>
          </a>
        `).join('');
      } catch (e) {
        const notifI18n = (window.JfnERP && window.JfnERP.i18n && window.JfnERP.i18n.notifications) || {};
        countEl.textContent = `0 ${notifI18n.items_suffix || 'item'}`;
        listEl.innerHTML = `<div class="jfn-caption text-center py-3">${escHtml(notifI18n.empty || 'Tidak ada notifikasi baru.')}</div>`;
      } finally {
        isFetching = false;
      }
    };

    loadNotifications();
    setInterval(loadNotifications, 5000);
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') {
        loadNotifications();
      }
    });
  });
</script>
