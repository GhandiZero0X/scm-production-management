/*!
 * ============================================================================
 * PT JATIM FOOD NUSANTARA — Notifikasi Pop-up Otomatis Gudang (D2)
 * Bootstrap 5.3.9 + Vanilla JS (Anti-XSS via textContent)
 * ============================================================================
 */
(function (window, document) {
  'use strict';

  const SESSION_CURSORS_KEY = 'jfn_d2_notif_cursors_v1';
  const LOCAL_CURSORS_KEY = 'jfn_d2_notif_cursors_sync_v1';
  const MAX_VISIBLE_TOASTS = 4;

  function boot() {
    const body = document.body;
    if (!body) return;

    const pollUrl = body.dataset.d2NotifPollUrl || '';
    if (!pollUrl) return;

    const pollIntervalSec = Math.max(3, parseInt(body.dataset.d2NotifPollInterval || '10', 10) || 10);
    const popupDurationSec = Math.max(3, parseInt(body.dataset.d2NotifPopupDuration || '15', 10) || 15);
    const popupDurationMs = popupDurationSec * 1000;

    const stack = document.getElementById('d2NotifToastStack');
    if (!stack) return;

    injectStyles();

    let pollTimerId = null;
    let isFetching = false;
    let stopped = false;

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

    const normalizeCursors = (obj) => ({
      spbb_last_id: Math.max(0, parseInt(obj.spbb_last_id || 0, 10) || 0),
      ir_last_id: Math.max(0, parseInt(obj.ir_last_id || 0, 10) || 0),
      hold_last_id: Math.max(0, parseInt(obj.hold_last_id || 0, 10) || 0),
      do_last_id: Math.max(0, parseInt(obj.do_last_id || 0, 10) || 0),
      ret_last_id: Math.max(0, parseInt(obj.ret_last_id || 0, 10) || 0),
    });

    const mergeCursors = (a, b) => {
      if (!a && !b) return null;
      if (!a) return normalizeCursors(b);
      if (!b) return normalizeCursors(a);
      return {
        spbb_last_id: Math.max(a.spbb_last_id, b.spbb_last_id),
        ir_last_id: Math.max(a.ir_last_id, b.ir_last_id),
        hold_last_id: Math.max(a.hold_last_id, b.hold_last_id),
        do_last_id: Math.max(a.do_last_id, b.do_last_id),
        ret_last_id: Math.max(a.ret_last_id, b.ret_last_id),
      };
    };

    const writeCursors = (cursors) => {
      const normalized = normalizeCursors(cursors);
      const serialized = JSON.stringify(normalized);
      try {
        window.sessionStorage.setItem(SESSION_CURSORS_KEY, serialized);
      } catch (_) {
        // ignore storage quota / privacy mode errors
      }
      try {
        window.localStorage.setItem(LOCAL_CURSORS_KEY, serialized);
      } catch (_) {
        // ignore storage quota / privacy mode errors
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
      const category = String(ev.category || '');
      const subtype = String(ev.subtype || '').toUpperCase();
      if (category === 'spbb' && subtype === 'LANJUTAN') return 'SPBB Lanjutan';
      if (category === 'spbb' && subtype === 'WO_QC') return 'SPBB WO QC';
      if (category === 'spbb') return 'SPBB Baru';
      if (category === 'ir_receipt' && subtype === 'HOLD_RESOLUTION') return 'Hold QC';
      if (category === 'ir_receipt') return 'IR QC';
      if (category === 'delivery_order') return 'DO Siap Kirim';
      if (category === 'return_receipt') return 'Retur Barang';
      return 'Antrean Gudang';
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
      toast.className = `d2-notif-toast d2-notif-toast--${variant}`;
      toast.setAttribute('role', 'status');

      const bodyEl = document.createElement('div');
      bodyEl.className = 'd2-notif-toast__body';

      const headEl = document.createElement('div');
      headEl.className = 'd2-notif-toast__head';

      const headLeft = document.createElement('div');
      headLeft.className = 'min-w-0';

      const metaRow = document.createElement('div');
      metaRow.className = 'd-flex align-items-center gap-2 flex-wrap mb-1';

      const badge = document.createElement('span');
      badge.className = 'd2-notif-toast__badge';
      badge.textContent = getCategoryLabel(ev);

      const timeEl = document.createElement('span');
      timeEl.className = 'd2-notif-toast__time';
      timeEl.textContent = String(ev.time_label || '');

      metaRow.appendChild(badge);
      if (timeEl.textContent) metaRow.appendChild(timeEl);

      const titleEl = document.createElement('div');
      titleEl.className = 'd2-notif-toast__title';
      titleEl.textContent = String(ev.title || getCategoryLabel(ev));

      headLeft.appendChild(metaRow);
      headLeft.appendChild(titleEl);

      const closeBtn = document.createElement('button');
      closeBtn.type = 'button';
      closeBtn.className = 'd2-notif-toast__close';
      closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
      closeBtn.textContent = '\u00d7';

      headEl.appendChild(headLeft);
      headEl.appendChild(closeBtn);

      const summaryEl = document.createElement('div');
      summaryEl.className = 'd2-notif-toast__summary';
      summaryEl.textContent = String(ev.summary || ev.doc_number || '');

      const footerEl = document.createElement('div');
      footerEl.className = 'd2-notif-toast__footer';

      if (isSafeUrl(ev.url)) {
        const link = document.createElement('a');
        link.href = ev.url;
        link.className = 'd2-notif-toast__link';
        link.textContent = 'Lihat \u2192';
        footerEl.appendChild(link);
      }

      const durationHint = document.createElement('span');
      durationHint.className = 'jfn-caption';
      durationHint.textContent = `${popupDurationSec} dtk`;
      footerEl.appendChild(durationHint);

      bodyEl.appendChild(headEl);
      bodyEl.appendChild(summaryEl);
      bodyEl.appendChild(footerEl);

      const progressWrap = document.createElement('div');
      progressWrap.className = 'd2-notif-toast__progress';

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

      const total = Math.max(0, parseInt((counts && counts.total) || 0, 10) || 0);

      if (badge) {
        badge.textContent = String(total);
        badge.classList.toggle('d-none', total <= 0);
      }
      if (countEl) {
        countEl.textContent = `${total} antrean`;
      }
      if (!listEl) return;

      listEl.textContent = '';

      if (!Array.isArray(recentItems) || recentItems.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'jfn-caption text-center py-3';
        empty.textContent = 'Tidak ada antrean masuk aktif.';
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

        updateTopbarBell(data.counts, data.recent_items);

        if (mode === 'poll' && Array.isArray(data.new_events) && data.new_events.length > 0) {
          // Reverse so the newest ends up at the top of the stack
          data.new_events.slice(0, MAX_VISIBLE_TOASTS).reverse().forEach((ev) => {
            renderToast(ev);
          });
          if (window.JfnERP && typeof window.JfnERP.playNotificationSound === 'function') {
            window.JfnERP.playNotificationSound();
          }
        }
      } catch (_) {
        // Silently ignore transient network blips
      } finally {
        isFetching = false;
      }
    };

    pollOnce();
    pollTimerId = window.setInterval(pollOnce, pollIntervalSec * 1000);

    document.addEventListener('visibilitychange', () => {
      if (stopped) return;
      if (document.visibilityState === 'visible') {
        pollOnce();
      }
    });
  }

  function injectStyles() {
    if (document.getElementById('d2NotifToastStyles')) return;
    const style = document.createElement('style');
    style.id = 'd2NotifToastStyles';
    style.textContent = [
      '#d2NotifToastStack { display: flex; flex-direction: column; gap: 10px; width: 360px; max-width: calc(100vw - 24px); pointer-events: none; }',
      '.d2-notif-toast { pointer-events: auto; background: var(--bg-surface, #ffffff); color: var(--text-primary, #0f172a); border: 1px solid var(--input-border, #94a3b8); border-left: 5px solid #f59e0b; border-radius: 4px; box-shadow: var(--jfn-shadow-popover, 0 12px 28px rgba(17,24,39,.16)); overflow: hidden; animation: d2ToastSlideIn .22s ease-out; }',
      '.d2-notif-toast--amber { border-left-color: #f59e0b; }',
      '.d2-notif-toast--orange { border-left-color: #ea580c; }',
      '.d2-notif-toast--blue { border-left-color: #2563eb; }',
      '.d2-notif-toast--green { border-left-color: #16a34a; }',
      '.d2-notif-toast--red { border-left-color: #dc2626; }',
      '.d2-notif-toast__body { padding: 12px 14px 10px; }',
      '.d2-notif-toast__head { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }',
      '.d2-notif-toast__badge { display: inline-block; font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; padding: 2px 7px; border-radius: 4px; background: var(--badge-warning-bg, #fef3c7); color: var(--badge-warning-text, #92400e); }',
      '.d2-notif-toast--orange .d2-notif-toast__badge { background: var(--badge-warning-bg, #ffedd5); color: var(--badge-warning-text, #9a3412); }',
      '.d2-notif-toast--blue .d2-notif-toast__badge { background: var(--badge-info-bg, #dbeafe); color: var(--badge-info-text, #1e40af); }',
      '.d2-notif-toast--green .d2-notif-toast__badge { background: var(--badge-success-bg, #dcfce7); color: var(--badge-success-text, #166534); }',
      '.d2-notif-toast--red .d2-notif-toast__badge { background: var(--badge-danger-bg, #fee2e2); color: var(--badge-danger-text, #991b1b); }',
      '.d2-notif-toast__time { font-size: 11px; color: var(--text-muted, #475569); font-weight: 600; }',
      '.d2-notif-toast__title { font-size: 13.5px; font-weight: 700; color: var(--text-primary, #0f172a); line-height: 1.3; }',
      '.d2-notif-toast__summary { font-size: 12.5px; color: var(--text-secondary, #334155); margin-top: 4px; line-height: 1.4; word-break: break-word; }',
      '.d2-notif-toast__close { border: 0; background: transparent; color: var(--text-secondary, #334155); font-size: 18px; line-height: 1; cursor: pointer; padding: 0 2px; }',
      '.d2-notif-toast__close:hover { color: var(--text-primary, #0f172a); }',
      '.d2-notif-toast__footer { margin-top: 8px; display: flex; align-items: center; justify-content: space-between; }',
      '.d2-notif-toast__link { font-size: 12px; font-weight: 700; color: var(--accent-primary, #d97706); text-decoration: none; }',
      '.d2-notif-toast__link:hover { text-decoration: underline; }',
      '.d2-notif-toast__progress { height: 3px; width: 100%; background: var(--bg-surface-alt, #f1f5f9); }',
      '.d2-notif-toast__progress > span { display: block; height: 100%; width: 100%; transform-origin: left center; background: #f59e0b; animation-name: d2ToastShrink; animation-timing-function: linear; animation-fill-mode: forwards; }',
      '.d2-notif-toast--orange .d2-notif-toast__progress > span { background: #ea580c; }',
      '.d2-notif-toast--blue .d2-notif-toast__progress > span { background: #2563eb; }',
      '.d2-notif-toast--green .d2-notif-toast__progress > span { background: #16a34a; }',
      '.d2-notif-toast--red .d2-notif-toast__progress > span { background: #dc2626; }',
      '.d2-notif-toast.is-paused .d2-notif-toast__progress > span { animation-play-state: paused; }',
      '@keyframes d2ToastSlideIn { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: translateY(0); } }',
      '@keyframes d2ToastShrink { from { transform: scaleX(1); } to { transform: scaleX(0); } }',
    ].join('\n');
    document.head.appendChild(style);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})(window, document);
