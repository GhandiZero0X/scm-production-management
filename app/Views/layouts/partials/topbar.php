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
$userRole    = $userRole ?? session('role_name') ?? ($roleLabels[$roleCode] ?? 'Pengguna Internal');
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
    <button type="button" id="jfnNotifBtn" class="btn-jfn-ghost btn-jfn-sm px-2 position-relative" data-jfn-popover-target="jfnNotifPopover" title="Notifikasi" aria-label="Notifikasi">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      <span id="jfnNotifBadge" class="jfn-nav-badge ms-1 <?= $notifCount > 0 ? '' : 'd-none' ?>"><?= $notifCount ?></span>
    </button>

    <div class="jfn-user-chip">
      <span class="jfn-avatar"><?= esc($initials) ?></span>
      <div class="d-none d-sm-block">
        <div class="jfn-user-name"><?= esc($userName) ?></div>
        <div class="jfn-user-role"><?= esc($userRole) ?></div>
      </div>
    </div>

    <a href="<?= site_url('account/security') ?>" class="btn-jfn-ghost btn-jfn-sm" title="Pengaturan" aria-label="Pengaturan">
      <i class="bi bi-gear"></i>
      <span class="d-none d-md-inline">Pengaturan</span>
    </a>

    <form method="post" action="<?= site_url('logout') ?>" class="d-inline-flex m-0">
      <?= csrf_field() ?>
      <button type="submit" class="btn-jfn-secondary btn-jfn-sm" title="Keluar" aria-label="Keluar">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        <span>Keluar</span>
      </button>
    </form>
  </div>
</header>

<div id="jfnNotifPopover" class="jfn-popover-panel p-0" style="width: 320px;" aria-label="Daftar Notifikasi">
  <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
    <span class="fw-semibold small">Notifikasi</span>
    <span class="jfn-caption" id="jfnNotifHeaderCount">Memuat...</span>
  </div>
  <div id="jfnNotifList" class="p-2" style="max-height: 300px; overflow-y: auto;">
    <div class="jfn-caption text-center py-3">Memuat notifikasi...</div>
  </div>
  <?php if ($notifUrl !== null): ?>
    <div class="border-top px-3 py-2 text-center">
      <a href="<?= esc($notifUrl) ?>" class="small fw-semibold text-decoration-none">Lihat semua notifikasi produksi</a>
    </div>
  <?php endif; ?>
</div>

<div id="jfnNotifPopupStack" class="jfn-notif-popup-stack d-print-none" aria-live="polite" aria-atomic="true"></div>

<style>
  .jfn-notif-popup-stack {
    position: fixed;
    top: 76px;
    right: 20px;
    z-index: 1080;
    width: 350px;
    max-width: calc(100vw - 32px);
    display: flex;
    flex-direction: column;
    gap: 10px;
    pointer-events: none;
  }
  .jfn-notif-popup {
    pointer-events: auto;
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-left: 5px solid #f59e0b;
    border-radius: 12px;
    box-shadow: 0 12px 28px rgba(17, 24, 39, 0.16);
    overflow: hidden;
    animation: jfnPopupSlideIn 0.25s ease-out;
  }
  .jfn-notif-popup--danger { border-left-color: #dc2626; }
  .jfn-notif-popup--info { border-left-color: #2563eb; }
  .jfn-notif-popup--amber { border-left-color: #f59e0b; }
  .jfn-notif-popup-body {
    padding: 12px 14px 10px;
  }
  .jfn-notif-popup-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 8px;
  }
  .jfn-notif-popup-badge {
    display: inline-block;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    padding: 2px 7px;
    border-radius: 999px;
    background: #fef3c7;
    color: #92400e;
    margin-bottom: 4px;
  }
  .jfn-notif-popup--info .jfn-notif-popup-badge { background: #dbeafe; color: #1e40af; }
  .jfn-notif-popup--danger .jfn-notif-popup-badge { background: #fee2e2; color: #991b1b; }
  .jfn-notif-popup-title {
    font-size: 13.5px;
    font-weight: 700;
    color: #111827;
    line-height: 1.3;
  }
  .jfn-notif-popup-msg {
    font-size: 12.5px;
    color: #4b5563;
    margin-top: 4px;
    line-height: 1.4;
  }
  .jfn-notif-popup-close {
    border: 0;
    background: transparent;
    color: #6b7280;
    font-size: 18px;
    line-height: 1;
    cursor: pointer;
    padding: 0 2px;
  }
  .jfn-notif-popup-close:hover { color: #111827; }
  .jfn-notif-popup-actions {
    margin-top: 8px;
    display: flex;
    align-items: center;
    justify-content: space-between;
  }
  .jfn-notif-popup-link {
    font-size: 12px;
    font-weight: 700;
    color: #d97706;
    text-decoration: none;
  }
  .jfn-notif-popup-link:hover { text-decoration: underline; }
  .jfn-notif-popup-progress {
    height: 3px;
    width: 100%;
    background: #f3f4f6;
  }
  .jfn-notif-popup-progress > span {
    display: block;
    height: 100%;
    background: #f59e0b;
    width: 100%;
    transform-origin: left center;
    animation: jfnPopupShrink 12s linear forwards;
  }
  .jfn-notif-popup--info .jfn-notif-popup-progress > span { background: #2563eb; }
  .jfn-notif-popup--danger .jfn-notif-popup-progress > span { background: #dc2626; }
  .jfn-notif-popup:hover .jfn-notif-popup-progress > span {
    animation-play-state: paused;
  }
  @keyframes jfnPopupSlideIn {
    from { opacity: 0; transform: translateX(24px); }
    to { opacity: 1; transform: translateX(0); }
  }
  @keyframes jfnPopupShrink {
    from { transform: scaleX(1); }
    to { transform: scaleX(0); }
  }
</style>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const badge = document.getElementById('jfnNotifBadge');
    const listEl = document.getElementById('jfnNotifList');
    const countEl = document.getElementById('jfnNotifHeaderCount');
    const popupStack = document.getElementById('jfnNotifPopupStack');
    if (!badge || !listEl || !countEl) return;

    const currentRole = <?= json_encode((string) $roleCode) ?>;
    const isD4Role = currentRole === 'qc_inspector' || currentRole === 'logistics';
    const snapshotKey = `jfn_d4_notif_snapshot_${currentRole}`;
    const POPUP_DURATION_MS = 12000;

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

    const showD4Popup = (it, delta) => {
      if (!popupStack) return;
      const type = ['danger', 'info', 'amber'].includes(it.type) ? it.type : 'amber';
      const el = document.createElement('div');
      el.className = `jfn-notif-popup jfn-notif-popup--${type}`;
      const badgeText = delta > 0 ? `Data Baru D4 (+${delta})` : 'Notifikasi D4';
      el.innerHTML = `
        <div class="jfn-notif-popup-body">
          <div class="jfn-notif-popup-head">
            <div class="min-w-0">
              <span class="jfn-notif-popup-badge">${escHtml(badgeText)}</span>
              <div class="jfn-notif-popup-title">${escHtml(it.title)}</div>
            </div>
            <button type="button" class="jfn-notif-popup-close" aria-label="Tutup">&times;</button>
          </div>
          <div class="jfn-notif-popup-msg">${escHtml(it.message)}</div>
          <div class="jfn-notif-popup-actions">
            <a href="${escHtml(it.url)}" class="jfn-notif-popup-link">Buka Halaman &rarr;</a>
            <span class="jfn-caption">12 dtk</span>
          </div>
        </div>
        <div class="jfn-notif-popup-progress"><span></span></div>
      `;

      let timer = null;
      let remaining = POPUP_DURATION_MS;
      let startedAt = Date.now();

      const removePopup = () => {
        if (timer) clearTimeout(timer);
        el.remove();
      };

      const startTimer = () => {
        startedAt = Date.now();
        timer = setTimeout(removePopup, remaining);
      };

      el.querySelector('.jfn-notif-popup-close').addEventListener('click', removePopup);
      el.addEventListener('mouseenter', () => {
        if (timer) {
          clearTimeout(timer);
          timer = null;
          remaining = Math.max(0, remaining - (Date.now() - startedAt));
        }
      });
      el.addEventListener('mouseleave', () => {
        if (!timer && remaining > 0) {
          startTimer();
        }
      });

      popupStack.prepend(el);
      while (popupStack.children.length > 3) {
        popupStack.lastElementChild.remove();
      }
      startTimer();
    };

    const detectAndShowD4Popups = (items) => {
      if (!isD4Role) return;
      let prev = null;
      try {
        const raw = sessionStorage.getItem(snapshotKey);
        if (raw) prev = JSON.parse(raw);
      } catch (e) {
        prev = null;
      }

      const next = {};
      items.forEach((it) => {
        const key = `${it.title}|${it.url}`;
        const curCount = Number(it.count || 0) > 0 ? Number(it.count) : 1;
        next[key] = curCount;

        if (prev !== null) {
          const prevCount = Number(prev[key] || 0);
          if (curCount > prevCount) {
            showD4Popup(it, curCount - prevCount);
          }
        }
      });

      try {
        sessionStorage.setItem(snapshotKey, JSON.stringify(next));
      } catch (e) {
        // abaikan jika sessionStorage dibatasi
      }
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

        if (res.status === 401 || (res.redirected && res.url && res.url.includes('/login'))) {
          stopped = true;
          return;
        }
        if (!res.ok) {
          countEl.textContent = '0 item';
          listEl.innerHTML = '<div class="jfn-caption text-center py-3">Tidak ada notifikasi baru.</div>';
          return;
        }

        const json = await res.json();
        const items = json?.data?.items || [];
        const count = Number(json?.data?.count || 0);
        syncSidebarBadges(json?.data?.badges);
        detectAndShowD4Popups(items);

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
        countEl.textContent = `${count} item`;

        if (items.length === 0) {
          listEl.innerHTML = '<div class="jfn-caption text-center py-3">Tidak ada notifikasi baru.</div>';
          return;
        }

        const chipMap = { danger: 'jfn-chip-red', amber: 'jfn-chip-amber', info: 'jfn-chip-blue' };
        listEl.innerHTML = items.map((it) => `
          <a href="${escHtml(it.url)}" class="d-block p-2 rounded text-decoration-none text-reset mb-1" style="border: 1px solid var(--jfn-border);">
            <div class="d-flex align-items-center justify-content-between gap-2">
              <span class="fw-semibold small">${escHtml(it.title)}</span>
              <span class="jfn-chip ${chipMap[it.type] || 'jfn-chip-gray'}">${it.type === 'danger' ? 'Penting' : 'Info'}</span>
            </div>
            <div class="jfn-caption mt-1">${escHtml(it.message)}</div>
          </a>
        `).join('');
      } catch (e) {
        countEl.textContent = '0 item';
        listEl.innerHTML = '<div class="jfn-caption text-center py-3">Tidak ada notifikasi baru.</div>';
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