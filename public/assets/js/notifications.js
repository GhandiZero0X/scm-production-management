/*!
 * ============================================================================
 * PT JATIM FOOD NUSANTARA — Notifikasi Pop-up Real-Time Terpusat (8 Peran)
 * warehouse, logistics, qc_inspector, sales, manager_sales, manajemen,
 * production, ppic_manager
 * Anti-XSS via textContent, cursor terisolasi per role_code + user_id.
 * ============================================================================
 */
(function (window, document) {
  'use strict';

  const MAX_VISIBLE_TOASTS = 4;

  function boot() {
    const body = document.body;
    if (!body) return;

    const pollUrl = body.dataset.notifPollUrl || '';
    // Production dan PPIC punya poller D3 sendiri yang memegang badge dan
    // daftar lonceng dari hitungan pekerjaan belum selesai backend D3. Poller terpusat
    // ini hanya boleh mengirim toast kategori yang tidak dicakup D3, supaya
    // badge tidak ditimpa dua sumber hitungan yang berbeda.
    const d3OwnsBell = Boolean(body.dataset.d3NotifPollUrl);
    const d3CoveredCategories = ['so_open_pro', 'spbb_posted', 'wo_qc_result', 'spbb_lanjutan'];
    const roleCode = (body.dataset.notifRole || '').trim().toLowerCase();
    const userId = Math.max(0, parseInt(body.dataset.notifUserId || '0', 10) || 0);
    if (!pollUrl || !roleCode) return;

    const SESSION_CURSORS_KEY = `jfn_notif_cursors_${roleCode}_${userId}`;
    const LOCAL_CURSORS_KEY = `jfn_notif_cursors_sync_${roleCode}_${userId}`;

    const pollIntervalSec = Math.max(3, parseInt(body.dataset.notifIntervalSeconds || '10', 10) || 10);
    const popupDurationSec = Math.max(3, parseInt(body.dataset.notifPopupDurationSeconds || '15', 10) || 15);
    const popupDurationMs = popupDurationSec * 1000;

    const stack = document.getElementById('jfnNotifToastStack');
    if (!stack) return;

    injectStyles();

    let pollTimerId = null;
    let isFetching = false;
    let isRefreshingDom = false;
    let stopped = false;
    const knownBadgeCounts = {};
    const knownDomainSignatures = {};
    const pendingRefreshDomains = new Set();
    const seenEventKeys = new Set();
    let hasSeededSeenEvents = false;
    let liveStatusEl = null;

    const getZonesOnPage = () => Array.from(document.querySelectorAll('[data-live-refresh-zone]'));

    const ensureLiveStatusIndicator = () => null;

    const formatWibTime = () => {
      try {
        return new Intl.DateTimeFormat('id-ID', {
          timeZone: 'Asia/Jakarta',
          hour: '2-digit',
          minute: '2-digit',
          second: '2-digit',
          hour12: false,
        }).format(new Date()).replace(/\./g, ':');
      } catch (_) {
        const now = new Date();
        return `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}:${String(now.getSeconds()).padStart(2, '0')}`;
      }
    };

    const updateLiveStatusText = () => {};

    const updateSidebarBadges = (sidebarBadges) => {
      if (!sidebarBadges || typeof sidebarBadges !== 'object') return;
      document.querySelectorAll('[data-sidebar-badge]').forEach((el) => {
        const key = el.getAttribute('data-sidebar-badge') || '';
        if (!key || !Object.prototype.hasOwnProperty.call(sidebarBadges, key)) return;

        const nextCount = Math.max(0, parseInt(sidebarBadges[key], 10) || 0);
        const attrPrev = el.getAttribute('data-badge-value');
        const prevCount = Object.prototype.hasOwnProperty.call(knownBadgeCounts, key)
          ? knownBadgeCounts[key]
          : (attrPrev !== null ? Math.max(0, parseInt(attrPrev, 10) || 0) : nextCount);

        el.textContent = String(nextCount);
        el.setAttribute('data-badge-value', String(nextCount));
        el.classList.toggle('d-none', nextCount <= 0);
        el.classList.toggle('d-inline-flex', nextCount > 0);

        if (nextCount > prevCount) {
          el.classList.remove('jfn-badge-updated');
          void el.offsetWidth;
          el.classList.add('jfn-badge-updated');
          window.setTimeout(() => el.classList.remove('jfn-badge-updated'), 1000);
        }

        knownBadgeCounts[key] = nextCount;
      });
    };

    const isSmartPaused = (domains) => {
      if (document.visibilityState === 'hidden') return true;
      if (document.querySelector('.modal.show')) return true;

      const active = document.activeElement;
      if (active && ['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName)) {
        const zone = active.closest('[data-live-refresh-zone]');
        if (zone) {
          const zoneDomain = (zone.getAttribute('data-live-domain') || '').toUpperCase();
          if (domains.size === 0 || domains.has(zoneDomain)) {
            return true;
          }
        }
      }

      return false;
    };

    const executePendingRefresh = async () => {
      if (stopped || isRefreshingDom || pendingRefreshDomains.size === 0) return;
      if (isSmartPaused(pendingRefreshDomains)) return;

      const targetDomains = new Set(pendingRefreshDomains);
      pendingRefreshDomains.clear();

      const zones = getZonesOnPage().filter((el) => {
        const d = (el.getAttribute('data-live-domain') || '').toUpperCase();
        return d && targetDomains.has(d);
      });
      if (zones.length === 0) return;

      isRefreshingDom = true;
      try {
        const res = await fetch(window.location.href, {
          method: 'GET',
          credentials: 'same-origin',
          cache: 'no-store',
          headers: {
            Accept: 'text/html',
            'X-Requested-With': 'XMLHttpRequest',
            'X-Live-Refresh': '1',
          },
        });

        if (res.status === 423) {
          stopPolling();
          if (window.JfnERP && typeof window.JfnERP.redirectToLockScreen === 'function') {
            window.JfnERP.redirectToLockScreen();
          } else {
            window.location.replace(body.dataset.jfnLockScreenUrl || '/auth/lock-screen');
          }
          return;
        }

        if (res.status === 401 || res.status === 403 || (res.redirected && res.url && res.url.includes('/login'))) {
          stopPolling();
          return;
        }
        if (!res.ok) return;

        const html = await res.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        let swappedCount = 0;

        zones.forEach((zoneEl) => {
          const zoneId = zoneEl.getAttribute('data-live-refresh-zone') || '';
          if (!zoneId) return;

          const incoming = doc.querySelector(`[data-live-refresh-zone="${CSS.escape(zoneId)}"]`);
          if (!incoming) return;

          const openCollapseIds = Array.from(zoneEl.querySelectorAll('.collapse.show[id]')).map((el) => el.id);
          const scrollLefts = Array.from(zoneEl.querySelectorAll('.table-responsive, .jfn-table-wrap')).map((el) => el.scrollLeft);

          zoneEl.innerHTML = incoming.innerHTML;

          openCollapseIds.forEach((id) => {
            const colEl = zoneEl.querySelector(`#${CSS.escape(id)}`);
            if (colEl) {
              colEl.classList.add('show');
              const togglers = zoneEl.querySelectorAll(
                `[data-bs-target="#${CSS.escape(id)}"], [href="#${CSS.escape(id)}"], [aria-controls="${CSS.escape(id)}"]`
              );
              togglers.forEach((btn) => {
                btn.classList.remove('collapsed');
                btn.setAttribute('aria-expanded', 'true');
              });
            }
          });

          const newScrollables = zoneEl.querySelectorAll('.table-responsive, .jfn-table-wrap');
          scrollLefts.forEach((left, idx) => {
            if (newScrollables[idx] && left > 0) {
              newScrollables[idx].scrollLeft = left;
            }
          });

          if (window.bootstrap && typeof window.bootstrap.Tooltip === 'function') {
            zoneEl.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((tipEl) => {
              try {
                new window.bootstrap.Tooltip(tipEl);
              } catch (_) {
                // ignore tooltip init error
              }
            });
          }

          zoneEl.classList.remove('jfn-live-refresh-updated');
          void zoneEl.offsetWidth;
          zoneEl.classList.add('jfn-live-refresh-updated');
          window.setTimeout(() => zoneEl.classList.remove('jfn-live-refresh-updated'), 1500);
          swappedCount += 1;
        });

        if (swappedCount > 0) {
          updateLiveStatusText(`Live \u2022 Diperbarui ${formatWibTime()} WIB`);
        }
      } catch (_) {
        // Silently ignore transient refresh blips
      } finally {
        isRefreshingDom = false;
      }
    };

    const handleDomainSignatures = (domainSignatures) => {
      if (!domainSignatures || typeof domainSignatures !== 'object') return;
      const zones = getZonesOnPage();
      if (zones.length === 0) return;

      ensureLiveStatusIndicator();

      const activeDomains = new Set();
      zones.forEach((el) => {
        const d = (el.getAttribute('data-live-domain') || '').toUpperCase();
        if (d) activeDomains.add(d);
      });

      const changedDomains = [];
      activeDomains.forEach((domain) => {
        if (!Object.prototype.hasOwnProperty.call(domainSignatures, domain)) return;
        const nextSig = String(domainSignatures[domain] || '');
        if (!nextSig) return;

        if (!Object.prototype.hasOwnProperty.call(knownDomainSignatures, domain)) {
          knownDomainSignatures[domain] = nextSig;
          return;
        }

        if (knownDomainSignatures[domain] !== nextSig) {
          knownDomainSignatures[domain] = nextSig;
          changedDomains.push(domain);
        }
      });

      if (changedDomains.length > 0) {
        changedDomains.forEach((d) => pendingRefreshDomains.add(d));
        executePendingRefresh();
      }
    };

    const normalizeCursors = (obj) => {
      const out = {};
      if (!obj || typeof obj !== 'object') return out;
      Object.keys(obj).forEach((k) => {
        out[k] = Math.max(0, parseInt(obj[k] || 0, 10) || 0);
      });
      return out;
    };

    const readStoredCursors = (storage, key) => {
      try {
        const raw = storage.getItem(key);
        if (!raw) return null;
        const parsed = JSON.parse(raw);
        if (!parsed || typeof parsed !== 'object') return null;
        return normalizeCursors(parsed);
      } catch (_) {
        return null;
      }
    };

    const mergeCursors = (a, b) => {
      if (!a && !b) return null;
      if (!a) return normalizeCursors(b);
      if (!b) return normalizeCursors(a);
      const merged = {};
      const keys = new Set([...Object.keys(a), ...Object.keys(b)]);
      keys.forEach((k) => {
        merged[k] = Math.max(
          Math.max(0, parseInt(a[k] || 0, 10) || 0),
          Math.max(0, parseInt(b[k] || 0, 10) || 0)
        );
      });
      return merged;
    };

    const writeCursors = (cursors) => {
      const normalized = normalizeCursors(cursors);
      const serialized = JSON.stringify(normalized);
      try {
        window.sessionStorage.setItem(SESSION_CURSORS_KEY, serialized);
      } catch (_) {
        // ignore storage errors
      }
      try {
        window.localStorage.setItem(LOCAL_CURSORS_KEY, serialized);
      } catch (_) {
        // ignore storage errors
      }
      return normalized;
    };

    const loadCurrentCursors = () => {
      const fromSession = readStoredCursors(window.sessionStorage, SESSION_CURSORS_KEY);
      const fromLocal = readStoredCursors(window.localStorage, LOCAL_CURSORS_KEY);
      return mergeCursors(fromSession, fromLocal);
    };

    let knownCursors = loadCurrentCursors();

    window.addEventListener('storage', (e) => {
      if (e.key !== LOCAL_CURSORS_KEY || !e.newValue) return;
      try {
        const incoming = normalizeCursors(JSON.parse(e.newValue));
        knownCursors = mergeCursors(knownCursors, incoming);
        window.sessionStorage.setItem(SESSION_CURSORS_KEY, JSON.stringify(knownCursors));
      } catch (_) {
        // ignore invalid payload
      }
    });

    const stopPolling = () => {
      stopped = true;
      if (pollTimerId !== null) {
        window.clearInterval(pollTimerId);
        pollTimerId = null;
      }
    };

    const getAccentVariant = (ev) => {
      if (ev.variant) {
        const v = String(ev.variant).toLowerCase();
        if (['amber', 'orange', 'blue', 'green', 'red'].includes(v)) return v;
      }
      const category = String(ev.category || '');
      const subtype = String(ev.subtype || '').toUpperCase();
      if (category === 'spbb' && subtype === 'LANJUTAN') return 'orange';
      if (category === 'spbb') return 'amber';
      if (category === 'ir_receipt') return 'blue';
      if (category === 'delivery_order') return 'green';
      if (category === 'return_receipt') return 'red';
      return 'amber';
    };

    const getCategoryLabel = (ev) => {
      if (ev.badge_label) return String(ev.badge_label);
      const category = String(ev.category || '');
      const subtype = String(ev.subtype || '').toUpperCase();
      if (category === 'spbb' && subtype === 'LANJUTAN') return 'SPBB Lanjutan';
      if (category === 'spbb' && subtype === 'WO_QC') return 'SPBB WO QC';
      if (category === 'spbb') return 'SPBB Baru';
      if (category === 'ir_receipt' && subtype === 'HOLD_RESOLUTION') return 'Hold QC';
      if (category === 'ir_receipt') return 'IR QC';
      if (category === 'delivery_order') return 'DO Siap Kirim';
      if (category === 'return_receipt') return 'Retur Barang';
      return 'Antrean Baru';
    };

    const isSafeUrl = (url) => {
      if (typeof url !== 'string' || url.trim() === '') return false;
      try {
        const parsed = new URL(url, window.location.origin);
        return parsed.protocol === 'http:' || parsed.protocol === 'https:';
      } catch (_) {
        return false;
      }
    };

    const renderToast = (ev) => {
      const variant = getAccentVariant(ev);

      const toast = document.createElement('div');
      toast.className = `jfn-rt-toast jfn-rt-toast--${variant}`;
      toast.setAttribute('role', 'status');

      const bodyEl = document.createElement('div');
      bodyEl.className = 'jfn-rt-toast__body';

      const headEl = document.createElement('div');
      headEl.className = 'jfn-rt-toast__head';

      const headLeft = document.createElement('div');
      headLeft.className = 'min-w-0';

      const metaRow = document.createElement('div');
      metaRow.className = 'd-flex align-items-center gap-2 flex-wrap mb-1';

      const badge = document.createElement('span');
      badge.className = 'jfn-rt-toast__badge';
      badge.textContent = getCategoryLabel(ev);

      const timeEl = document.createElement('span');
      timeEl.className = 'jfn-rt-toast__time';
      timeEl.textContent = String(ev.time_label || '');

      metaRow.appendChild(badge);
      if (timeEl.textContent) metaRow.appendChild(timeEl);

      const titleEl = document.createElement('div');
      titleEl.className = 'jfn-rt-toast__title';
      titleEl.textContent = String(ev.title || getCategoryLabel(ev));

      headLeft.appendChild(metaRow);
      headLeft.appendChild(titleEl);

      const closeBtn = document.createElement('button');
      closeBtn.type = 'button';
      closeBtn.className = 'jfn-rt-toast__close';
      const notifI18n = (window.JfnERP && window.JfnERP.i18n && window.JfnERP.i18n.notifications) || {};
      closeBtn.setAttribute('aria-label', notifI18n.close_label || 'Tutup notifikasi');
      closeBtn.textContent = '\u00d7';

      headEl.appendChild(headLeft);
      headEl.appendChild(closeBtn);

      const summaryEl = document.createElement('div');
      summaryEl.className = 'jfn-rt-toast__summary';
      summaryEl.textContent = String(ev.summary || ev.doc_number || '');

      const footerEl = document.createElement('div');
      footerEl.className = 'jfn-rt-toast__footer';

      if (isSafeUrl(ev.url)) {
        const link = document.createElement('a');
        link.href = ev.url;
        link.className = 'jfn-rt-toast__link';
        link.textContent = notifI18n.view_detail || 'Lihat Detail \u2192';
        footerEl.appendChild(link);
      }

      const durationHint = document.createElement('span');
      durationHint.className = 'jfn-caption';
      durationHint.textContent = `${popupDurationSec} ${notifI18n.sec_short || 'dtk'}`;
      footerEl.appendChild(durationHint);

      bodyEl.appendChild(headEl);
      bodyEl.appendChild(summaryEl);
      bodyEl.appendChild(footerEl);

      const progressWrap = document.createElement('div');
      progressWrap.className = 'jfn-rt-toast__progress';

      const progressBar = document.createElement('span');
      progressBar.style.animationDuration = `${popupDurationMs}ms`;
      progressWrap.appendChild(progressBar);

      toast.appendChild(bodyEl);
      toast.appendChild(progressWrap);

      let timerId = null;
      let remainingMs = popupDurationMs;
      let startedAt = Date.now();
      let isRemoved = false;

      const removeToast = () => {
        if (isRemoved) return;
        isRemoved = true;
        if (timerId !== null) window.clearTimeout(timerId);
        toast.remove();
      };

      const startTimer = () => {
        if (isRemoved) return;
        startedAt = Date.now();
        timerId = window.setTimeout(removeToast, remainingMs);
      };

      closeBtn.addEventListener('click', removeToast);

      toast.addEventListener('mouseenter', () => {
        toast.classList.add('is-paused');
        if (timerId !== null) {
          window.clearTimeout(timerId);
          timerId = null;
          remainingMs = Math.max(0, remainingMs - (Date.now() - startedAt));
        }
      });

      toast.addEventListener('mouseleave', () => {
        toast.classList.remove('is-paused');
        if (timerId === null && remainingMs > 0) {
          startTimer();
        }
      });

      stack.prepend(toast);
      while (stack.children.length > MAX_VISIBLE_TOASTS) {
        stack.lastElementChild.remove();
      }
      startTimer();
    };

    const updateTopbarBell = (counts, recentItems) => {
      const badge = document.getElementById('jfnNotifBadge');
      const countEl = document.getElementById('jfnNotifHeaderCount');
      const listEl = document.getElementById('jfnNotifList');

      const notifI18n = (window.JfnERP && window.JfnERP.i18n && window.JfnERP.i18n.notifications) || {};
      const total = Math.max(0, parseInt((counts && counts.total) || 0, 10) || 0);

      if (badge) {
        badge.textContent = String(total);
        badge.classList.toggle('d-none', total <= 0);
      }
      if (countEl) {
        countEl.textContent = `${total} ${notifI18n.queue_suffix || 'antrean'}`;
      }
      if (!listEl) return;

      const listSig = JSON.stringify(
        Array.isArray(recentItems)
          ? recentItems.map((it) => [it.doc_number || '', it.title || '', it.summary || '', it.time_label || '', it.url || ''])
          : []
      );
      if (listEl.dataset.jfnNotifSig === listSig) {
        return;
      }
      const prevScrollTop = listEl.scrollTop;
      listEl.dataset.jfnNotifSig = listSig;

      listEl.textContent = '';

      if (!Array.isArray(recentItems) || recentItems.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'jfn-caption text-center py-3';
        empty.textContent = notifI18n.empty || 'Tidak ada notifikasi baru.';
        listEl.appendChild(empty);
        return;
      }

      const chipMap = {
        amber: 'jfn-chip-amber',
        orange: 'jfn-chip-amber',
        blue: 'jfn-chip-blue',
        green: 'jfn-chip-green',
        red: 'jfn-chip-red',
      };

      recentItems.forEach((it) => {
        const variant = getAccentVariant(it);
        const itemEl = document.createElement(isSafeUrl(it.url) ? 'a' : 'div');
        if (itemEl.tagName === 'A') {
          itemEl.href = it.url;
        }
        itemEl.className = 'd-block p-2 rounded text-decoration-none text-reset mb-1';
        itemEl.style.border = '1px solid var(--jfn-border)';

        const topRow = document.createElement('div');
        topRow.className = 'd-flex align-items-center justify-content-between gap-2';

        const title = document.createElement('span');
        title.className = 'fw-semibold small';
        title.textContent = String(it.doc_number || it.title || 'Dokumen');

        const chip = document.createElement('span');
        chip.className = `jfn-chip ${chipMap[variant] || 'jfn-chip-gray'}`;
        chip.textContent = getCategoryLabel(it);

        topRow.appendChild(title);
        topRow.appendChild(chip);

        const desc = document.createElement('div');
        desc.className = 'jfn-caption mt-1';
        desc.textContent = String(it.summary || '');

        const timeRow = document.createElement('div');
        timeRow.className = 'jfn-caption text-muted mt-1';
        timeRow.textContent = String(it.time_label || '');

        itemEl.appendChild(topRow);
        itemEl.appendChild(desc);
        if (timeRow.textContent) itemEl.appendChild(timeRow);
        listEl.appendChild(itemEl);
      });
      listEl.scrollTop = prevScrollTop;
    };

    const buildRequestUrl = (mode, cursors) => {
      const url = new URL(pollUrl, window.location.origin);
      url.searchParams.set('mode', mode);
      if (mode === 'poll' && cursors) {
        url.searchParams.set('since_cursors', JSON.stringify(cursors));
      }
      return url.toString();
    };

    const pollOnce = async () => {
      if (stopped || isFetching) return;
      if (document.visibilityState === 'hidden') return;

      isFetching = true;
      const synced = loadCurrentCursors();
      if (synced) knownCursors = mergeCursors(knownCursors, synced);
      const mode = knownCursors === null ? 'init' : 'poll';

      try {
        const res = await fetch(buildRequestUrl(mode, knownCursors), {
          method: 'GET',
          credentials: 'same-origin',
          cache: 'no-store',
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-Jfn-Background-Poll': '1',
          },
        });

        if (res.status === 423) {
          stopPolling();
          if (window.JfnERP && typeof window.JfnERP.redirectToLockScreen === 'function') {
            window.JfnERP.redirectToLockScreen();
          } else {
            window.location.replace(body.dataset.jfnLockScreenUrl || '/auth/lock-screen');
          }
          return;
        }

        if (res.status === 401 || res.status === 403 || (res.redirected && res.url && res.url.includes('/login'))) {
          stopPolling();
          return;
        }
        if (!res.ok) return;

        const payload = await res.json();
        const data = payload && payload.data ? payload.data : null;
        if (!data) return;

        if (data.cursors && typeof data.cursors === 'object') {
          knownCursors = writeCursors(mergeCursors(knownCursors, normalizeCursors(data.cursors)));
        }

        if (!d3OwnsBell) {
          updateTopbarBell(data.counts, data.recent_items);
        }

        if (data.sidebar_badges && typeof data.sidebar_badges === 'object') {
          updateSidebarBadges(data.sidebar_badges);
        }

        if (data.domain_signatures && typeof data.domain_signatures === 'object') {
          handleDomainSignatures(data.domain_signatures);
        }

        const toToast = [];
        const queuedKeys = new Set();
        const pushToastCandidate = (ev) => {
          if (!ev || typeof ev !== 'object') return;
          const key = String(ev.event_key || `${ev.category || 'ev'}:${ev.id || ''}`);
          if (!key || queuedKeys.has(key) || seenEventKeys.has(key)) return;
          if (d3OwnsBell && d3CoveredCategories.includes(String(ev.category || ''))) return;
          queuedKeys.add(key);
          seenEventKeys.add(key);
          toToast.push(ev);
        };

        if (!hasSeededSeenEvents) {
          if (Array.isArray(data.recent_items)) {
            data.recent_items.forEach((ev) => {
              if (!ev || typeof ev !== 'object') return;
              const key = String(ev.event_key || `${ev.category || 'ev'}:${ev.id || ''}`);
              if (key) seenEventKeys.add(key);
            });
          }
          if (Array.isArray(data.new_events)) {
            data.new_events.forEach((ev) => {
              if (!ev || typeof ev !== 'object') return;
              const key = String(ev.event_key || `${ev.category || 'ev'}:${ev.id || ''}`);
              if (key) seenEventKeys.add(key);
            });
          }
          hasSeededSeenEvents = true;
        } else {
          if (Array.isArray(data.new_events)) {
            data.new_events.forEach(pushToastCandidate);
          }
          // Tangkap juga dokumen dengan ID lebih kecil yang baru berubah status masuk antrean aktif
          // (mis. Retur lama baru Approved, DO lama baru Siap Kirim, SPBB lama baru Requested).
          if (Array.isArray(data.recent_items)) {
            data.recent_items.forEach(pushToastCandidate);
          }
        }

        if (toToast.length > 0) {
          let renderedAny = false;
          toToast.slice(0, MAX_VISIBLE_TOASTS).reverse().forEach((ev) => {
            try {
              renderToast(ev);
              renderedAny = true;
            } catch (_) {
              // skip malformed event without blocking other toasts
            }
          });
          if (renderedAny && window.JfnERP && typeof window.JfnERP.playNotificationSound === 'function') {
            window.JfnERP.playNotificationSound();
          }
        }
      } catch (_) {
        // Silently ignore transient network blips
      } finally {
        isFetching = false;
      }
    };

    ensureLiveStatusIndicator();
    pollOnce();
    pollTimerId = window.setInterval(pollOnce, pollIntervalSec * 1000);

    document.addEventListener('visibilitychange', () => {
      if (stopped) return;
      if (document.visibilityState === 'visible') {
        executePendingRefresh();
        pollOnce();
      }
    });

    document.addEventListener('hidden.bs.modal', () => {
      if (!stopped) executePendingRefresh();
    });

    document.addEventListener('focusout', () => {
      if (!stopped && pendingRefreshDomains.size > 0) {
        window.setTimeout(executePendingRefresh, 150);
      }
    });
  }

  function injectStyles() {
    if (document.getElementById('jfnRtNotifToastStyles')) return;
    const style = document.createElement('style');
    style.id = 'jfnRtNotifToastStyles';
    style.textContent = [
      '#jfnNotifToastStack { display: flex; flex-direction: column; gap: 10px; width: 360px; max-width: calc(100vw - 24px); pointer-events: none; }',
      '.jfn-rt-toast { pointer-events: auto; background: var(--bg-surface, #ffffff); color: var(--text-primary, #0f172a); border: 1px solid var(--input-border, #94a3b8); border-left: 5px solid #f59e0b; border-radius: 4px; box-shadow: var(--jfn-shadow-popover, 0 12px 28px rgba(17,24,39,.16)); overflow: hidden; animation: jfnRtSlideIn .22s ease-out; }',
      '.jfn-rt-toast--amber { border-left-color: #f59e0b; }',
      '.jfn-rt-toast--orange { border-left-color: #ea580c; }',
      '.jfn-rt-toast--blue { border-left-color: #2563eb; }',
      '.jfn-rt-toast--green { border-left-color: #16a34a; }',
      '.jfn-rt-toast--red { border-left-color: #dc2626; }',
      '.jfn-rt-toast__body { padding: 12px 14px 10px; }',
      '.jfn-rt-toast__head { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }',
      '.jfn-rt-toast__badge { display: inline-block; font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; padding: 2px 7px; border-radius: 4px; background: var(--badge-warning-bg, #fef3c7); color: var(--badge-warning-text, #92400e); }',
      '.jfn-rt-toast--orange .jfn-rt-toast__badge { background: var(--badge-warning-bg, #ffedd5); color: var(--badge-warning-text, #9a3412); }',
      '.jfn-rt-toast--blue .jfn-rt-toast__badge { background: var(--badge-info-bg, #dbeafe); color: var(--badge-info-text, #1e40af); }',
      '.jfn-rt-toast--green .jfn-rt-toast__badge { background: var(--badge-success-bg, #dcfce7); color: var(--badge-success-text, #166534); }',
      '.jfn-rt-toast--red .jfn-rt-toast__badge { background: var(--badge-danger-bg, #fee2e2); color: var(--badge-danger-text, #991b1b); }',
      '.jfn-rt-toast__time { font-size: 11px; color: var(--text-muted, #475569); font-weight: 600; }',
      '.jfn-rt-toast__title { font-size: 13.5px; font-weight: 700; color: var(--text-primary, #0f172a); line-height: 1.3; }',
      '.jfn-rt-toast__summary { font-size: 12.5px; color: var(--text-secondary, #334155); margin-top: 4px; line-height: 1.4; word-break: break-word; }',
      '.jfn-rt-toast__close { border: 0; background: transparent; color: var(--text-secondary, #334155); font-size: 18px; line-height: 1; cursor: pointer; padding: 0 2px; }',
      '.jfn-rt-toast__close:hover { color: var(--text-primary, #0f172a); }',
      '.jfn-rt-toast__footer { margin-top: 8px; display: flex; align-items: center; justify-content: space-between; }',
      '.jfn-rt-toast__link { font-size: 12px; font-weight: 700; color: var(--accent-primary, #b45309); text-decoration: none; }',
      '.jfn-rt-toast__link:hover { text-decoration: underline; }',
      '.jfn-rt-toast__progress { height: 3px; width: 100%; background: var(--bg-surface-alt, #f1f5f9); }',
      '.jfn-rt-toast__progress > span { display: block; height: 100%; width: 100%; transform-origin: left center; background: #f59e0b; animation-name: jfnRtShrink; animation-timing-function: linear; animation-fill-mode: forwards; }',
      '.jfn-rt-toast--orange .jfn-rt-toast__progress > span { background: #ea580c; }',
      '.jfn-rt-toast--blue .jfn-rt-toast__progress > span { background: #2563eb; }',
      '.jfn-rt-toast--green .jfn-rt-toast__progress > span { background: #16a34a; }',
      '.jfn-rt-toast--red .jfn-rt-toast__progress > span { background: #dc2626; }',
      '.jfn-rt-toast.is-paused .jfn-rt-toast__progress > span { animation-play-state: paused; }',
      '@keyframes jfnRtSlideIn { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: translateY(0); } }',
      '@keyframes jfnRtShrink { from { transform: scaleX(1); } to { transform: scaleX(0); } }',
    ].join('\n');
    document.head.appendChild(style);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})(window, document);
