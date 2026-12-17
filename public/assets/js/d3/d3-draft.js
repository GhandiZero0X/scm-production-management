(function () {
  'use strict';
  var TTL_MS = 24 * 60 * 60 * 1000;

  function storageKey(scope, key) {
    return 'd3-draft:v1:' + scope + ':' + key;
  }
  function read(scope, key) {
    try {
      var raw = window.localStorage.getItem(storageKey(scope, key));
      if (!raw) return null;
      var payload = JSON.parse(raw);
      if (!payload || payload.scope !== scope || !payload.savedAt || Date.now() - payload.savedAt > TTL_MS) {
        window.localStorage.removeItem(storageKey(scope, key));
        return null;
      }
      return payload;
    } catch (_) {
      return null;
    }
  }
  function write(scope, key, data) {
    var payload = { version: 1, scope: scope, savedAt: Date.now(), data: data };
    try {
      window.localStorage.setItem(storageKey(scope, key), JSON.stringify(payload));
      return payload;
    } catch (_) {
      return null;
    }
  }
  function clear(scope, key) {
    try { window.localStorage.removeItem(storageKey(scope, key)); } catch (_) {}
  }
  function timeLabel(timestamp) {
    return new Date(timestamp).toLocaleString('id-ID', {
      day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit'
    });
  }

  function attach(form, options) {
    if (!form || !options || !options.key) return null;
    var scope = form.dataset.draftScope || 'anonymous';
    var key = options.key;
    var status = form.querySelector('[data-d3-draft-status]');
    var timer = null;
    var applying = false;

    function setStatus(text) {
      if (status) status.textContent = text;
    }
    function saveNow() {
      if (applying) return null;
      var payload = write(scope, key, options.collect());
      if (payload) setStatus('Draft lokal tersimpan ' + timeLabel(payload.savedAt) + '. Belum tersimpan ke server.');
      return payload;
    }
    function scheduleSave() {
      window.clearTimeout(timer);
      timer = window.setTimeout(saveNow, 600);
    }

    var existing = read(scope, key);
    if (existing) {
      var banner = document.createElement('div');
      banner.className = 'jfn-alert jfn-alert-warning d3-draft-banner mb-3';
      banner.setAttribute('role', 'status');
      banner.setAttribute('aria-live', 'polite');
      var text = document.createElement('span');
      text.textContent = options.serverDataPresent
        ? 'Data dari server sedang ditampilkan. Draft lokal dari ' + timeLabel(existing.savedAt) +
          ' tidak diterapkan otomatis agar tidak menimpa data server.'
        : 'Draft lokal tersimpan ' + timeLabel(existing.savedAt) +
          ' di perangkat ini. Draft belum tersimpan ke server.';
      banner.appendChild(text);
      var actions = document.createElement('div');
      actions.className = 'd3-action-bar__group';
      if (!options.serverDataPresent) {
        var resume = document.createElement('button');
        resume.type = 'button';
        resume.className = 'btn-jfn-primary btn-jfn-sm';
        resume.textContent = 'Lanjutkan draft';
        resume.addEventListener('click', function () {
          applying = true;
          options.apply(existing.data);
          applying = false;
          banner.remove();
          setStatus('Draft lokal diterapkan. Periksa kembali sebelum menyimpan ke server.');
          form.dispatchEvent(new Event('input', { bubbles: true }));
        });
        actions.appendChild(resume);
      }
      var discard = document.createElement('button');
      discard.type = 'button';
      discard.className = 'btn-jfn-secondary btn-jfn-sm';
      discard.textContent = options.serverDataPresent ? 'Buang draft lokal' : 'Buang';
      discard.addEventListener('click', function () {
        clear(scope, key);
        banner.remove();
        setStatus('Draft lokal dibuang.');
      });
      actions.appendChild(discard);
      banner.appendChild(actions);
      form.parentNode.insertBefore(banner, form);
    }

    form.addEventListener('input', scheduleSave);
    form.addEventListener('change', scheduleSave);
    form.addEventListener('d3:save-draft', function () {
      var payload = saveNow();
      if (payload && window.JfnERP && window.JfnERP.toast) {
        window.JfnERP.toast('Draft lokal tersimpan di perangkat ini.', 'success');
      }
    });

    return {
      saveNow: saveNow,
      clear: function () { clear(scope, key); setStatus(''); }
    };
  }

  window.D3Draft = { attach: attach, read: read, write: write, clear: clear };
})();
