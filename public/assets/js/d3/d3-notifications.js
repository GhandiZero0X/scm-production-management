/* Notifikasi produksi (D3): polling, popup, badge, dan daftar
   tersambung ke tombol notifikasi topbar yang sudah ada, ikut pola D2.
   Interval polling dan lama popup dari env NOTIF_POLL_INTERVAL_SECONDS dan NOTIF_POPUP_DURATION_SECONDS,
   diteruskan layout lewat data attribute di body. */
(function () {
  'use strict';

  var body = document.body;
  if (!body || !body.dataset.d3NotifPollUrl) return;

  var pollUrl = body.dataset.d3NotifPollUrl;
  var pollIntervalMs = Math.max(3, parseInt(body.dataset.d3NotifPollInterval || '10', 10) || 10) * 1000;
  var popupDurationMs = Math.max(3, parseInt(body.dataset.d3NotifPopupDuration || '15', 10) || 15) * 1000;
  var storageKey = 'd3_notif_seen:' + (body.dataset.notifRole || '') + ':' + (body.dataset.notifUserId || '') + ':' + pollUrl;
  var seen = new Set();
  var firstPoll = true;
  try {
    var saved = window.sessionStorage.getItem(storageKey);
    if (saved) {
      var parsed = JSON.parse(saved);
      if (Array.isArray(parsed)) {
        parsed.forEach(function (k) { if (k) seen.add(String(k)); });
        firstPoll = false;
      }
    }
  } catch (e) {
    // Fallback ke in-memory Set jika sessionStorage tidak tersedia.
  }
  function persistSeen() {
    try {
      var arr = Array.from(seen);
      if (arr.length > 300) arr = arr.slice(arr.length - 300);
      window.sessionStorage.setItem(storageKey, JSON.stringify(arr));
    } catch (e) {
      // Abaikan error quota / private mode.
    }
  }
  var timer = null;
  var pollSeq = 0;
  var appliedSeq = 0;

  function csrfHash() {
    var meta = document.querySelector('meta[name="csrf-hash"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  function updateCsrf(hash) {
    if (!hash) return;
    if (window.JfnERP && typeof window.JfnERP.updateCsrfToken === 'function') {
      window.JfnERP.updateCsrfToken(hash);
    }
    var metaHash = document.querySelector('meta[name="csrf-hash"]');
    if (metaHash) metaHash.setAttribute('content', hash);
    document.querySelectorAll('input[name="csrf_test_name"], input[data-jfn-csrf]').forEach(function (el) {
      el.value = hash;
    });
  }

  function getNotifI18n() {
    return (window.JfnERP && window.JfnERP.i18n && window.JfnERP.i18n.notifications) || {};
  }

  function updateBadgeOnly(pendingCount) {
    var ni = getNotifI18n();
    var badge = document.getElementById('jfnNotifBadge');
    var countEl = document.getElementById('jfnNotifHeaderCount');
    var btn = document.getElementById('jfnNotifBtn');
    if (badge) {
      badge.textContent = String(pendingCount);
      badge.classList.toggle('d-none', pendingCount <= 0);
    }
    if (btn) {
      btn.setAttribute('aria-label', pendingCount > 0 ? (ni.title || 'Notifikasi') + ', ' + pendingCount + ' ' + (ni.action_needed || 'perlu ditindaklanjuti') : (ni.title || 'Notifikasi'));
    }
    if (countEl) {
      countEl.textContent = pendingCount > 0 ? pendingCount + ' ' + (ni.action_needed || 'perlu ditindaklanjuti') : (ni.action_needed_none || 'Tidak ada yang perlu ditindaklanjuti');
    }
  }

  function isImportant(event) {
    return !event.is_resolved && (event.type === 'qc_fail' || event.type === 'pending_material' || event.type === 'spbb_lanjutan');
  }

  function updateTopbar(pendingCount, events) {
    var ni = getNotifI18n();
    var badge = document.getElementById('jfnNotifBadge');
    var countEl = document.getElementById('jfnNotifHeaderCount');
    var listEl = document.getElementById('jfnNotifList');
    var btn = document.getElementById('jfnNotifBtn');

    if (badge) {
      badge.textContent = String(pendingCount);
      badge.classList.toggle('d-none', pendingCount <= 0);
    }
    if (btn) {
      btn.setAttribute('aria-label', pendingCount > 0 ? (ni.title || 'Notifikasi') + ', ' + pendingCount + ' ' + (ni.action_needed || 'perlu ditindaklanjuti') : (ni.title || 'Notifikasi'));
    }
    if (countEl) {
      countEl.textContent = pendingCount > 0 ? pendingCount + ' ' + (ni.action_needed || 'perlu ditindaklanjuti') : (ni.action_needed_none || 'Tidak ada yang perlu ditindaklanjuti');
    }
    if (!listEl) return;

    listEl.textContent = '';
    if (!events.length) {
      var empty = document.createElement('div');
      empty.className = 'jfn-caption text-center py-3';
      empty.textContent = ni.empty || 'Tidak ada notifikasi baru.';
      listEl.appendChild(empty);
      return;
    }

    events.slice(0, 10).forEach(function (event) {
      var item = document.createElement('a');
      item.href = event.url;
      item.className = 'd-block p-2 rounded text-decoration-none text-reset mb-1';
      item.style.border = '1px solid var(--jfn-border)';

      var topRow = document.createElement('div');
      topRow.className = 'd-flex align-items-center justify-content-between gap-2';
      var title = document.createElement('span');
      title.className = 'fw-semibold small';
      title.textContent = event.title;
      var chip = document.createElement('span');
      chip.className = 'jfn-chip ' + (event.is_resolved ? 'jfn-chip-green' : (isImportant(event) ? 'jfn-chip-red' : 'jfn-chip-amber'));
      chip.textContent = event.is_resolved ? (ni.resolved || 'Selesai') : (isImportant(event) ? (ni.important || 'Penting') : (ni.action_needed || 'Perlu ditindaklanjuti'));
      topRow.append(title, chip);

      var message = document.createElement('div');
      message.className = 'jfn-caption mt-1';
      message.textContent = event.message;

      var time = document.createElement('div');
      time.className = 'jfn-caption mt-1';
      time.textContent = event.time_label || '';

      item.append(topRow, message, time);
      listEl.appendChild(item);
    });
  }

  function toastVariant(event) {
    if (event.type === 'qc_fail') return 'red';
    if (event.type === 'pending_material' || event.type === 'spbb_lanjutan') return 'orange';
    if (event.type === 'so_approved') return 'blue';
    if (event.type === 'spbb_posted' || event.type === 'qc_pass') return 'green';
    return 'amber';
  }

  function toastBadge(event) {
    var d3t = getNotifI18n().d3_toast || {};
    if (event.type === 'so_approved') return d3t.so_approved || 'SO Baru';
    if (event.type === 'spbb_posted') return d3t.spbb_posted || 'SPBB Diserahkan';
    if (event.type === 'qc_pass') return d3t.qc_pass || 'QC Lulus';
    if (event.type === 'qc_fail') return d3t.qc_fail || 'QC Tidak Lulus';
    if (event.type === 'pending_material') return d3t.pending_material || 'Menunggu Bahan';
    if (event.type === 'spbb_lanjutan') return d3t.spbb_lanjutan || 'SPBB Lanjutan';
    return d3t.default || 'Notifikasi';
  }

  function injectStyles() {
    if (document.getElementById('d3NotifToastStyles')) return;
    var style = document.createElement('style');
    style.id = 'd3NotifToastStyles';
    style.textContent = [
      '#d3NotifToastStack { display: flex; flex-direction: column; gap: 10px; width: 360px; max-width: calc(100vw - 24px); pointer-events: none; }',
      '.d3-notif-toast { pointer-events: auto; background: var(--bg-surface, #ffffff); color: var(--text-primary, #0f172a); border: 1px solid var(--input-border, #94a3b8); border-left: 5px solid #f59e0b; border-radius: 4px; box-shadow: var(--jfn-shadow-popover, 0 12px 28px rgba(17,24,39,.16)); overflow: hidden; animation: d3ToastSlideIn .22s ease-out; }',
      '.d3-notif-toast--amber { border-left-color: #f59e0b; }',
      '.d3-notif-toast--orange { border-left-color: #ea580c; }',
      '.d3-notif-toast--blue { border-left-color: #2563eb; }',
      '.d3-notif-toast--green { border-left-color: #16a34a; }',
      '.d3-notif-toast--red { border-left-color: #dc2626; }',
      '.d3-notif-toast__body { padding: 12px 14px 10px; }',
      '.d3-notif-toast__head { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }',
      '.d3-notif-toast__badge { display: inline-block; font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; padding: 2px 7px; border-radius: 4px; background: var(--badge-warning-bg, #fef3c7); color: var(--badge-warning-text, #92400e); }',
      '.d3-notif-toast--orange .d3-notif-toast__badge { background: var(--badge-warning-bg, #ffedd5); color: var(--badge-warning-text, #9a3412); }',
      '.d3-notif-toast--blue .d3-notif-toast__badge { background: var(--badge-info-bg, #dbeafe); color: var(--badge-info-text, #1e40af); }',
      '.d3-notif-toast--green .d3-notif-toast__badge { background: var(--badge-success-bg, #dcfce7); color: var(--badge-success-text, #166534); }',
      '.d3-notif-toast--red .d3-notif-toast__badge { background: var(--badge-danger-bg, #fee2e2); color: var(--badge-danger-text, #991b1b); }',
      '.d3-notif-toast__time { font-size: 11px; color: var(--text-muted, #475569); font-weight: 600; }',
      '.d3-notif-toast__title { font-size: 13.5px; font-weight: 700; color: var(--text-primary, #0f172a); line-height: 1.3; }',
      '.d3-notif-toast__summary { font-size: 12.5px; color: var(--text-secondary, #334155); margin-top: 4px; line-height: 1.4; word-break: break-word; }',
      '.d3-notif-toast__close { border: 0; background: transparent; color: var(--text-secondary, #334155); font-size: 18px; line-height: 1; cursor: pointer; padding: 0 2px; }',
      '.d3-notif-toast__close:hover { color: var(--text-primary, #0f172a); }',
      '.d3-notif-toast__footer { margin-top: 8px; display: flex; align-items: center; justify-content: space-between; }',
      '.d3-notif-toast__link { font-size: 12px; font-weight: 700; color: var(--accent-primary, #d97706); text-decoration: none; }',
      '.d3-notif-toast__link:hover { text-decoration: underline; }',
      '.d3-notif-toast__progress { height: 3px; width: 100%; background: var(--bg-surface-alt, #f1f5f9); }',
      '.d3-notif-toast__progress > span { display: block; height: 100%; width: 100%; transform-origin: left center; background: #f59e0b; animation-name: d3ToastShrink; animation-timing-function: linear; animation-fill-mode: forwards; }',
      '.d3-notif-toast--orange .d3-notif-toast__progress > span { background: #ea580c; }',
      '.d3-notif-toast--blue .d3-notif-toast__progress > span { background: #2563eb; }',
      '.d3-notif-toast--green .d3-notif-toast__progress > span { background: #16a34a; }',
      '.d3-notif-toast--red .d3-notif-toast__progress > span { background: #dc2626; }',
      '.d3-notif-toast.is-paused .d3-notif-toast__progress > span { animation-play-state: paused; }',
      '@keyframes d3ToastSlideIn { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: translateY(0); } }',
      '@keyframes d3ToastShrink { from { transform: scaleX(1); } to { transform: scaleX(0); } }'
    ].join('\n');
    document.head.appendChild(style);
  }

  function showPopup(event) {
    var stack = document.getElementById('d3NotifToastStack');
    var isQcResult = event && (event.type === 'qc_pass' || event.type === 'qc_fail');
    if (!stack || (event.is_resolved && !isQcResult)) return;
    injectStyles();
    var important = isImportant(event);

    var toast = document.createElement('div');
    toast.className = 'd3-notif-toast d3-notif-toast--' + toastVariant(event);
    toast.setAttribute('role', 'status');

    var toastBody = document.createElement('div');
    toastBody.className = 'd3-notif-toast__body';

    var head = document.createElement('div');
    head.className = 'd3-notif-toast__head';
    var headLeft = document.createElement('div');
    headLeft.className = 'min-w-0';
    var metaRow = document.createElement('div');
    metaRow.className = 'd-flex align-items-center gap-2 flex-wrap mb-1';
    var badge = document.createElement('span');
    badge.className = 'd3-notif-toast__badge';
    badge.textContent = toastBadge(event);
    var time = document.createElement('span');
    time.className = 'd3-notif-toast__time';
    time.textContent = event.time_label || '';
    metaRow.append(badge, time);
    var title = document.createElement('div');
    title.className = 'd3-notif-toast__title';
    title.textContent = event.title;
    headLeft.append(metaRow, title);
    var ni = getNotifI18n();
    var close = document.createElement('button');
    close.type = 'button';
    close.className = 'd3-notif-toast__close';
    close.setAttribute('aria-label', ni.close_label || 'Tutup notifikasi');
    close.textContent = '×';
    head.append(headLeft, close);

    var summary = document.createElement('div');
    summary.className = 'd3-notif-toast__summary';
    summary.textContent = event.message;

    var footer = document.createElement('div');
    footer.className = 'd3-notif-toast__footer';
    var open = document.createElement('a');
    open.className = 'd3-notif-toast__link';
    open.href = event.url;
    open.textContent = ni.view_detail || 'Lihat Detail →';
    var hint = document.createElement('span');
    hint.className = 'jfn-caption';
    hint.textContent = important ? (ni.manual_close || 'Tutup manual') : Math.round(popupDurationMs / 1000) + ' ' + (ni.sec_short || 'dtk');
    footer.append(open, hint);

    toastBody.append(head, summary, footer);
    toast.appendChild(toastBody);

    var timerId = null;
    var remainingMs = popupDurationMs;
    var startedAt = Date.now();
    function removeToast() {
      if (timerId !== null) window.clearTimeout(timerId);
      toast.remove();
    }
    function startTimer() {
      startedAt = Date.now();
      timerId = window.setTimeout(removeToast, remainingMs);
    }
    close.addEventListener('click', removeToast);

    if (!important) {
      var progressWrap = document.createElement('div');
      progressWrap.className = 'd3-notif-toast__progress';
      var progressBar = document.createElement('span');
      progressBar.style.animationDuration = popupDurationMs + 'ms';
      progressWrap.appendChild(progressBar);
      toast.appendChild(progressWrap);
      toast.addEventListener('mouseenter', function () {
        toast.classList.add('is-paused');
        if (timerId !== null) {
          window.clearTimeout(timerId);
          timerId = null;
          remainingMs = Math.max(0, remainingMs - (Date.now() - startedAt));
        }
      });
      toast.addEventListener('mouseleave', function () {
        toast.classList.remove('is-paused');
        if (timerId === null && remainingMs > 0) startTimer();
      });
    }

    stack.prepend(toast);
    while (stack.children.length > 4) {
      stack.lastElementChild.remove();
    }
    if (!important) startTimer();
  }

  function poll() {
    if (document.hidden) return Promise.resolve();
    var seq = ++pollSeq;
    return fetch(pollUrl, {
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Jfn-Background-Poll': '1' },
      credentials: 'same-origin'
    }).then(function (response) {
      if (response.status === 423) {
        if (timer) window.clearInterval(timer);
        timer = null;
        if (window.JfnERP && typeof window.JfnERP.redirectToLockScreen === 'function') {
          window.JfnERP.redirectToLockScreen();
        } else {
          window.location.replace(body.dataset.jfnLockScreenUrl || '/auth/lock-screen');
        }
        throw new Error('screen locked');
      }
      if (response.status === 401 || (response.redirected && response.url && response.url.includes('/login'))) {
        // Sesi berakhir: hentikan polling, beri pesan, jangan redirect
        // mendadak saat user sedang mengisi form.
        if (timer) window.clearInterval(timer);
        timer = null;
        if (window.JfnERP && window.JfnERP.showSessionExpiredModal) {
          window.JfnERP.showSessionExpiredModal('Sesi berakhir. Data form yang belum disimpan tetap ada di halaman ini. Masuk kembali untuk melanjutkan.');
        }
        throw new Error('session expired');
      }
      if (!response.ok) throw new Error('poll failed');
      return response.json();
    }).then(function (data) {
      // Respons poll yang lebih lama tidak boleh menimpa badge yang lebih
      // baru dari poll lain.
      if (seq <= appliedSeq) return;
      appliedSeq = seq;
      updateCsrf(data.csrf_hash);
      var events = data.events || [];
      updateTopbar(Number(data.pending_count || 0), events);
      var addedSeen = false;
      var showedPopup = false;
      events.forEach(function (event) {
        if (!seen.has(event.key)) {
          seen.add(event.key);
          addedSeen = true;
          if (!firstPoll) {
            showPopup(event);
            var isQcResult = event && (event.type === 'qc_pass' || event.type === 'qc_fail');
            if (!event.is_resolved || isQcResult) showedPopup = true;
          }
        }
      });
      if (showedPopup && window.JfnERP && typeof window.JfnERP.playNotificationSound === 'function') {
        window.JfnERP.playNotificationSound();
      }
      if (firstPoll || addedSeen) persistSeen();
      firstPoll = false;
    }).catch(function () {
      // Poll berikutnya mencoba lagi. Halaman tetap bisa dipakai.
    });
  }

  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) poll();
  });

  poll();
  timer = window.setInterval(poll, pollIntervalMs);
  window.addEventListener('pagehide', function () {
    if (timer) window.clearInterval(timer);
  }, { once: true });
})();
