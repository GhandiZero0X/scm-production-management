/*!
 * ============================================================================
 * PT JATIM FOOD NUSANTARA — "Snack Kentang"
 * Global ERP JavaScript Utilities (D1, D2, D3, D4 + Core SYS)
 * Stack Baseline: Bootstrap 5.3.9 + CodeIgniter 4 + Vanilla JS
 *
 * Fitur wajib sesuai Panduan Magang & SRS v11:
 *  1. Anti-XSS output escaping (JfnERP.escapeHtml)
 *  2. Wrapper fetch AJAX dengan CSRF CI4 auto-sync + Idempotency-Key (anti double-post)
 *  3. Global HTTP Error Handler aman (400/401/403/404/409/422/500 — tanpa stack trace)
 *  4. Guard double-submit form & validasi angka positif (> 0)
 *  5. Session Idle Timeout 30 menit + modal peringatan baku (VAL-009, NFR-SEC-02)
 *  6. Format Rupiah & Tanggal Indonesia (DD/MM/YYYY & DD/MM/YYYY HH:mm)
 *  7. Toast, Confirm Modal, Sidebar Drawer, Floating Popover, Custom Dropdown,
 *     Confirm Forms, & Role Permission Matrix
 * ============================================================================
 */
(function (window, document) {
  'use strict';

  const DEFAULT_IDLE_MS = 60 * 60 * 1000; // 1 jam (3600 detik) default (override dari env auth.idleLockSeconds)
  const DEFAULT_MAX_SESSION_MS = 24 * 60 * 60 * 1000; // 1 hari (86400 detik)
  const LS_LAST_ACTIVITY_KEY = 'jfn_last_activity_ms';
  const LS_LOCK_SIGNAL_KEY = 'jfn_screen_lock_signal';
  const LS_LOGOUT_SIGNAL_KEY = 'jfn_session_logout_signal';

  const JfnERP = {
    i18n: (typeof window !== 'undefined' && window.__JFN_I18N__) ? window.__JFN_I18N__ : {},
    config: {
      domain: 'SYS',            // Override per halaman: 'D1' | 'D2' | 'D3' | 'D4'
      csrfHeader: 'X-CSRF-TOKEN',
      csrfMetaName: 'csrf-token',
      csrfHashMetaName: 'csrf-hash',
      loginUrl: '/login',
      logoutUrl: '/logout',
      keepAliveUrl: '/auth/session/keep-alive',
      heartbeatUrl: '/auth/session/keep-alive',
      lockScreenUrl: '/auth/lock-screen',
      lockSessionUrl: '/auth/lock-screen/lock',
      sessionExpireUrl: '/auth/session/expire',
      authenticated: false,
      lockScreenEnabled: true,
      idleLockMs: DEFAULT_IDLE_MS,
      maxSessionMs: DEFAULT_MAX_SESSION_MS,
      loginStartedAtMs: 0,
      serverClockOffsetMs: 0,
    },

    /* ------------------------------------------------------------------------
     * 1. ANTI-XSS ESCAPING (Wajib pakai setiap render teks dari server/API)
     * ------------------------------------------------------------------------ */
    escapeHtml(value) {
      if (value === null || value === undefined) return '';
      return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    },

    /* ------------------------------------------------------------------------
     * 2. FORMATTERS INDONESIA (Rupiah, Angka, Tanggal DD/MM/YYYY)
     * ------------------------------------------------------------------------ */
    formatNumber(val, maxFractionDigits = 2) {
      const num = Number(val);
      if (!Number.isFinite(num)) return '0';
      return new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: maxFractionDigits,
      }).format(num);
    },

    formatRupiah(val, withPrefix = true) {
      const num = Number(val);
      if (!Number.isFinite(num)) return withPrefix ? 'Rp 0' : '0';
      const isNegative = num < 0;
      const formatted = new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
      }).format(Math.abs(num));
      const prefix = withPrefix ? 'Rp ' : '';
      return isNegative ? `- ${prefix}${formatted}` : `${prefix}${formatted}`;
    },

    todayWib(input = new Date()) {
      const d = input instanceof Date ? input : new Date(input);
      if (Number.isNaN(d.getTime())) return '';
      return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
      }).format(d);
    },

    nowDateTimeLocalWib(input = new Date()) {
      const d = input instanceof Date ? input : new Date(input);
      if (Number.isNaN(d.getTime())) return '';
      const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
      }).formatToParts(d);
      const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
      const hour = map.hour === '24' ? '00' : map.hour;
      return `${map.year}-${map.month}-${map.day}T${hour}:${map.minute}`;
    },

    formatDateWib(input) {
      if (!input) return '—';
      const raw = String(input).trim();
      const ymdMatch = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
      if (ymdMatch) {
        return `${ymdMatch[3]}/${ymdMatch[2]}/${ymdMatch[1]}`;
      }
      const d = input instanceof Date ? input : new Date(raw);
      if (Number.isNaN(d.getTime())) return raw;
      const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Jakarta',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
      }).formatToParts(d);
      const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
      return `${map.day}/${map.month}/${map.year}`;
    },

    formatDateTimeWib(input, withSeconds = false) {
      if (!input) return '—';
      const d = input instanceof Date ? input : new Date(input);
      if (Number.isNaN(d.getTime())) return String(input);
      const opts = {
        timeZone: 'Asia/Jakarta',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
      };
      if (withSeconds) opts.second = '2-digit';
      const parts = new Intl.DateTimeFormat('en-GB', opts).formatToParts(d);
      const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
      const hour = map.hour === '24' ? '00' : map.hour;
      const base = `${map.day}/${map.month}/${map.year} ${hour}:${map.minute}`;
      return withSeconds ? `${base}:${map.second}` : base;
    },

    formatDate(input, withTime = false) {
      return withTime ? this.formatDateTimeWib(input, false) : this.formatDateWib(input);
    },

    /* ------------------------------------------------------------------------
     * 3. UUID v4 GENERATOR (Idempotency-Key anti double-posting — NFR-INT-02)
     * ------------------------------------------------------------------------ */
    generateIdempotencyKey() {
      if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return window.crypto.randomUUID();
      }
      return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
        const r = (Math.random() * 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
      });
    },

    /* ------------------------------------------------------------------------
     * 4. CODEIGNITER 4 CSRF TOKEN SYNC (Multi-Tab Safe)
     * ------------------------------------------------------------------------ */
    getCsrfTokenName() {
      const metaName = document.querySelector(`meta[name="${this.config.csrfMetaName}"]`);
      if (metaName && metaName.content && /^[a-zA-Z0-9_-]+$/.test(metaName.content) && !/^[a-f0-9]{32}$/i.test(metaName.content)) {
        return metaName.content;
      }
      return 'csrf_test_name';
    },

    getCsrfCookie() {
      try {
        const match = document.cookie.match(/(?:^|; )csrf_cookie_name=([^;]*)/);
        return match ? decodeURIComponent(match[1]) : '';
      } catch (_) {
        return '';
      }
    },

    getCsrfToken() {
      // Pada mode csrfProtection='cookie', cookie adalah sumber kebenaran terbaru
      // (mencegah token basi akibat navigasi notifikasi, bfcache, multi-tab, atau keep-alive).
      const cookieHash = this.getCsrfCookie();
      if (cookieHash) return cookieHash;

      const metaHash = document.querySelector(`meta[name="${this.config.csrfHashMetaName}"]`);
      if (metaHash && metaHash.content) return metaHash.content;
      const tokenName = this.getCsrfTokenName();
      const hidden =
        document.querySelector(`input[name="${CSS.escape(tokenName)}"]`) ||
        document.querySelector('input[name="csrf_test_name"], input[data-jfn-csrf], input[type="hidden"][name^="csrf"]');
      return hidden ? hidden.value : '';
    },

    updateCsrfToken(newToken, fromStorage = false) {
      if (!newToken) return;
      const metaHash = document.querySelector(`meta[name="${this.config.csrfHashMetaName}"]`);
      if (metaHash) metaHash.setAttribute('content', newToken);

      const tokenName = this.getCsrfTokenName();
      const selector = [
        `input[name="${CSS.escape(tokenName)}"]`,
        'input[name="csrf_test_name"]',
        'input[data-jfn-csrf]',
        'input[type="hidden"][name^="csrf"]',
      ].join(', ');
      document.querySelectorAll(selector).forEach((el) => {
        el.value = newToken;
      });
      document.querySelectorAll('[data-csrf-hash]').forEach((el) => {
        el.setAttribute('data-csrf-hash', newToken);
      });

      // Sinkronkan token rotasi ke tab lain pada origin yang sama (tanpa mengubah $regenerate = true).
      if (!fromStorage) {
        try {
          window.localStorage.setItem('jfn_csrf_hash', newToken);
        } catch (_) {
          // Abaikan jika localStorage diblokir browser.
        }
      }
    },

    bindCsrfTabSync() {
      if (window._jfnCsrfStorageBound) return;
      window._jfnCsrfStorageBound = true;
      window.addEventListener('storage', (e) => {
        if (e.key === 'jfn_csrf_hash' && e.newValue) {
          this.updateCsrfToken(e.newValue, true);
        }
      });
      // Pastikan seluruh form non-GET selalu memakai token CSRF terbaru tepat sebelum submit.
      document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!form || !(form instanceof HTMLFormElement)) return;
        const method = (form.getAttribute('method') || form.method || 'GET').toUpperCase();
        if (method === 'GET' || method === 'HEAD') return;
        const latest = this.getCsrfToken();
        if (!latest) return;
        const tokenName = this.getCsrfTokenName();
        form
          .querySelectorAll(`input[name="${CSS.escape(tokenName)}"], input[name="csrf_test_name"], input[data-jfn-csrf], input[type="hidden"][name^="csrf"]`)
          .forEach((el) => {
            el.value = latest;
          });
      }, true);
    },

    /* ------------------------------------------------------------------------
     * 5. UNIFIED AJAX / REST API v1 CLIENT (CSRF + Idempotency + Error Handling)
     * ------------------------------------------------------------------------ */
    async apiFetch(url, options = {}) {
      const method = (options.method || 'GET').toUpperCase();
      const isWrite = ['POST', 'PUT', 'PATCH', 'DELETE'].includes(method);

      const headers = new Headers(options.headers || {});
      headers.set('Accept', 'application/json');
      headers.set('X-Requested-With', 'XMLHttpRequest');
      headers.set('X-Request-Domain', options.domain || this.config.domain);

      if (isWrite) {
        const csrf = this.getCsrfToken();
        if (csrf) headers.set(this.config.csrfHeader, csrf);
        if (!headers.has('Idempotency-Key')) {
          headers.set('Idempotency-Key', options.idempotencyKey || this.generateIdempotencyKey());
        }
        if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
          headers.set('Content-Type', 'application/json');
        }
      }

      const fetchOpts = {
        ...options,
        method,
        headers,
        credentials: 'same-origin',
      };

      if (options.body && typeof options.body === 'object' && !(options.body instanceof FormData)) {
        fetchOpts.body = JSON.stringify(options.body);
      }

      let response;
      try {
        response = await fetch(url, fetchOpts);
      } catch (networkErr) {
        const msg = (this.i18n && this.i18n.network_error) || 'Koneksi ke server terputus. Transaksi tidak diproses, silakan coba kembali.';
        if (!options.silentError) this.toast(msg, 'danger');
        throw { status: 0, message: msg, errors: {} };
      }

      const rotatedHeader = response.headers.get(this.config.csrfHeader);
      if (rotatedHeader) this.updateCsrfToken(rotatedHeader);

      let payload = null;
      const contentType = response.headers.get('content-type') || '';
      if (contentType.includes('application/json')) {
        try {
          payload = await response.json();
        } catch (_) {
          payload = null;
        }
      }

      const rotatedCsrfFromPayload = payload && (
        (payload.csrf && payload.csrf.hash) ||
        payload.csrf_hash ||
        payload.csrf_token
      );
      if (rotatedCsrfFromPayload) {
        this.updateCsrfToken(rotatedCsrfFromPayload);
      }

      if (response.ok && !headers.has('X-Jfn-Background-Poll') && !headers.has('X-Live-Refresh')) {
        if (typeof this._notifyServerActivitySynced === 'function') {
          this._notifyServerActivitySynced();
        }
      }

      if (!response.ok) {
        const httpI18n = (this.i18n && this.i18n.http_errors) || {};
        const fallbackMessages = {
          400: httpI18n[400] || 'Permintaan atau filter tidak valid. Periksa kembali input Anda.',
          401: httpI18n[401] || 'Sesi berakhir karena tidak aktif. Silakan masuk kembali.',
          403: httpI18n[403] || 'Anda tidak memiliki hak akses untuk aksi ini.',
          404: httpI18n[404] || 'Data dokumen atau referensi yang diminta tidak ditemukan.',
          409: httpI18n[409] || 'Dokumen atau transaksi ini sudah diproses sebelumnya.',
          422: httpI18n[422] || 'Validasi data gagal. Periksa kembali kolom yang ditandai merah.',
          423: httpI18n[423] || 'Layar terkunci karena tidak ada aktivitas selama 1 jam. Silakan buka kunci untuk melanjutkan.',
          500: httpI18n[500] || 'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
        };

        const message =
          (payload && payload.message) ||
          fallbackMessages[response.status] ||
          fallbackMessages[500];

        if (response.status === 423) {
          this.redirectToLockScreen((payload && payload.lock_url) || this.config.lockScreenUrl);
        } else if (response.status === 401) {
          this.showSessionExpiredModal(message);
        } else if (!options.silentError) {
          this.toast(message, response.status === 422 ? 'warning' : 'danger');
        }

        const errObj = {
          status: response.status,
          error_code: payload && payload.error_code ? payload.error_code : null,
          message,
          errors: (payload && payload.errors) || {},
          payload,
        };

        if (options.form && errObj.errors) {
          this.renderFieldErrors(options.form, errObj.errors);
        }

        throw errObj;
      }

      return payload;
    },

    /* ------------------------------------------------------------------------
     * 6. FORM VALIDATION FEEDBACK & DOUBLE-SUBMIT GUARD
     * ------------------------------------------------------------------------ */
    clearFieldErrors(formEl) {
      if (!formEl) return;
      formEl.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
      formEl.querySelectorAll('[data-jfn-dynamic-error]').forEach((el) => el.remove());
    },

    renderFieldErrors(formEl, errors) {
      if (!formEl || !errors || typeof errors !== 'object') return;
      this.clearFieldErrors(formEl);

      Object.entries(errors).forEach(([fieldName, messages]) => {
        const msg = Array.isArray(messages) ? messages[0] : String(messages);
        const input =
          formEl.querySelector(`[name="${CSS.escape(fieldName)}"]`) ||
          formEl.querySelector(`[data-field="${CSS.escape(fieldName)}"]`);
        if (!input) return;

        input.classList.add('is-invalid');
        const wrap = input.closest('.jfn-select-wrap');
        if (wrap) wrap.classList.add('is-invalid');

        const feedback = document.createElement('div');
        feedback.className = 'invalid-feedback d-block';
        feedback.setAttribute('data-jfn-dynamic-error', 'true');
        feedback.textContent = msg;
        (wrap || input).insertAdjacentElement('afterend', feedback);
      });
    },

    setButtonLoading(btn, isLoading, loadingText) {
      if (!btn) return;
      const resolvedLoading = loadingText || (this.i18n && this.i18n.processing) || 'Memproses...';
      if (isLoading) {
        if (!btn.dataset.jfnOriginalHtml) {
          btn.dataset.jfnOriginalHtml = btn.innerHTML;
        }
        btn.disabled = true;
        btn.innerHTML =
          `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> ` +
          this.escapeHtml(resolvedLoading);
      } else {
        btn.disabled = false;
        if (btn.dataset.jfnOriginalHtml) {
          btn.innerHTML = btn.dataset.jfnOriginalHtml;
          delete btn.dataset.jfnOriginalHtml;
        }
      }
    },

    initFormGuards() {
      // Reset tombol submit bila halaman dimuat ulang dari bfcache (tombol Back browser)
      window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[data-jfn-lock-submit]').forEach((form) => {
          delete form.dataset.jfnSubmitting;
          delete form.dataset.jfnDirty;
          form.querySelectorAll('button[type="submit"], button[data-original-html]').forEach((btn) => {
            if (btn.dataset.originalHtml) {
              this.setButtonLoading(btn, false);
            }
          });
        });
      });

      // Peringatan keluar halaman bila form panjang punya perubahan belum disimpan
      const markDirty = (e) => {
        const form = e.target && e.target.closest ? e.target.closest('form[data-jfn-dirty-warn]') : null;
        if (form) form.dataset.jfnDirty = 'true';
      };
      document.addEventListener('input', markDirty);
      document.addEventListener('change', markDirty);
      window.addEventListener('beforeunload', (e) => {
        const dirtyForm = document.querySelector('form[data-jfn-dirty-warn][data-jfn-dirty="true"]:not([data-jfn-submitting="true"])');
        if (dirtyForm) {
          e.preventDefault();
          e.returnValue = '';
        }
      });

      // Cegah tombol Enter di kolom input agar tidak men-submit form panjang sebelum selesai
      document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        const inp = e.target;
        if (!inp || inp.tagName !== 'INPUT') return;
        if (['submit', 'button', 'reset'].includes((inp.type || '').toLowerCase())) return;
        const form = inp.closest('form[data-jfn-no-enter-submit]');
        if (form) e.preventDefault();
      });

      // Auto-trim filter pencarian GET sebelum dikirim
      document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!form || !(form instanceof HTMLFormElement)) return;
        if ((form.method || 'get').toLowerCase() === 'get') {
          form.querySelectorAll('input[type="text"], input[type="search"]').forEach((inp) => {
            if (!inp.disabled && inp.value) inp.value = inp.value.trim();
          });
        }
      }, true);

      const isIntegerNumberInput = (inp) => {
        if (!inp || inp.tagName !== 'INPUT' || inp.type !== 'number') return false;
        return inp.hasAttribute('data-jfn-int')
          || inp.getAttribute('step') === '1'
          || inp.getAttribute('inputmode') === 'numeric';
      };

      // Blokir huruf e/E/+/- pada input angka non-negatif & blokir titik/koma pada input bilangan bulat
      document.addEventListener('keydown', (e) => {
        const inp = e.target;
        if (!inp || inp.tagName !== 'INPUT' || inp.type !== 'number') return;
        const minAttr = inp.getAttribute('min');
        const nonNegative = inp.hasAttribute('data-jfn-positive') || (minAttr !== null && Number(minAttr) >= 0);
        if (nonNegative && ['e', 'E', '+', '-'].includes(e.key)) {
          e.preventDefault();
          return;
        }
        if (isIntegerNumberInput(inp) && (e.key === '.' || e.key === ',' || e.key === 'Decimal')) {
          e.preventDefault();
        }
      });

      // Bersihkan paste format "Rp 15.000,50" atau koma desimal pada input angka
      document.addEventListener('paste', (e) => {
        const inp = e.target;
        if (!inp || inp.tagName !== 'INPUT' || inp.type !== 'number') return;
        const raw = (e.clipboardData || window.clipboardData)?.getData('text');
        if (!raw) return;
        const isInt = isIntegerNumberInput(inp);
        if (/rp/i.test(raw) || /\s/.test(raw) || /\.\d{3}/.test(raw) || (isInt && /[.,]/.test(raw))) {
          e.preventDefault();
          let cleaned = raw.replace(/rp/gi, '').replace(/\s+/g, '');
          if (/,\d{1,4}$/.test(cleaned)) {
            cleaned = cleaned.replace(/\./g, '').replace(',', '.');
          } else {
            cleaned = cleaned.replace(/,/g, '');
          }
          cleaned = cleaned.replace(/[^0-9.]/g, '');
          if (isInt && cleaned.includes('.')) {
            cleaned = cleaned.split('.')[0];
          }
          if (cleaned !== '' && Number.isFinite(Number(cleaned))) {
            inp.value = cleaned;
            inp.dispatchEvent(new Event('input', { bubbles: true }));
          }
        }
      });

      // Jaga agar input bilangan bulat tidak menerima pecahan & input desimal mengikuti presisi step (default 2, maks 4 jika step 0.0001)
      document.addEventListener('input', (e) => {
        const inp = e.target;
        if (!inp || inp.tagName !== 'INPUT' || inp.type !== 'number' || !inp.value) return;
        if (isIntegerNumberInput(inp)) {
          if (/[.,]/.test(inp.value)) {
            inp.value = inp.value.split(/[.,]/)[0].replace(/[^0-9]/g, '');
          }
          return;
        }
        const stepAttr = inp.getAttribute('step') || '';
        const decMatch = stepAttr.match(/\.(\d+)$/);
        const maxDec = decMatch ? Math.min(4, decMatch[1].length) : 2;
        if (inp.value.includes('.')) {
          const [whole, frac] = inp.value.split('.');
          if (frac.length > maxDec) {
            inp.value = whole + '.' + frac.slice(0, maxDec);
          }
        }
      });

      // Auto-scroll & sorot merah pada field invalid HTML5
      document.addEventListener('invalid', (e) => {
        const target = e.target;
        if (target && target.classList) {
          target.classList.add('is-invalid');
          if (typeof target.scrollIntoView === 'function') {
            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
          }
        }
      }, true);

      // Live character counter untuk textarea yang punya maxlength
      document.querySelectorAll('textarea[maxlength]').forEach((ta) => {
        if (ta.dataset.jfnCounterBound === 'true') return;
        ta.dataset.jfnCounterBound = 'true';
        const max = parseInt(ta.getAttribute('maxlength') || '0', 10);
        if (max <= 0) return;
        const counter = document.createElement('div');
        counter.className = 'jfn-caption text-end mt-1';
        const updateCounter = () => {
          const len = ta.value.length;
          counter.textContent = `${len} / ${max} karakter`;
          counter.classList.toggle('text-danger', len >= max);
          counter.classList.toggle('text-warning', len >= Math.floor(max * 0.8) && len < max);
        };
        ta.insertAdjacentElement('afterend', counter);
        ta.addEventListener('input', updateCounter);
        updateCounter();
      });

      document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!form || !form.matches('form[data-jfn-lock-submit]')) return;

        if (form.dataset.jfnSubmitting === 'true') {
          e.preventDefault();
          return;
        }

        // Blokir input teks/textarea wajib yang hanya berisi spasi
        let firstEmptyText = null;
        form.querySelectorAll('input[required]:not([type="hidden"]):not([type="number"]):not([type="date"]), textarea[required]').forEach((el) => {
          if (!el.disabled && el.value.trim() === '') {
            el.classList.add('is-invalid');
            if (!firstEmptyText) firstEmptyText = el;
          }
        });
        if (firstEmptyText) {
          e.preventDefault();
          firstEmptyText.scrollIntoView({ behavior: 'smooth', block: 'center' });
          firstEmptyText.focus();
          this.toast('Isian wajib tidak boleh kosong atau hanya berisi spasi.', 'warning');
          return;
        }

        let firstInvalidPositive = null;
        form.querySelectorAll('input[data-jfn-positive]').forEach((inp) => {
          const val = Number(inp.value);
          if (!inp.disabled && (inp.value === '' || !Number.isFinite(val) || val <= 0)) {
            inp.classList.add('is-invalid');
            if (!firstInvalidPositive) firstInvalidPositive = inp;
          }
        });
        if (firstInvalidPositive) {
          e.preventDefault();
          firstInvalidPositive.scrollIntoView({ behavior: 'smooth', block: 'center' });
          firstInvalidPositive.focus();
          this.toast('Qty dan nilai numerik harus berupa angka lebih dari 0.', 'warning');
          return;
        }

        const idemInput = form.querySelector('input[name="idempotency_key"]');
        if (idemInput && !idemInput.value) {
          idemInput.value = this.generateIdempotencyKey();
        }

        form.dataset.jfnSubmitting = 'true';
        const submitBtn = e.submitter || form.querySelector('button[type="submit"]');
        if (submitBtn && submitBtn.name) {
          let hiddenSubmit = form.querySelector(`input[type="hidden"][data-jfn-submit-mirror="${CSS.escape(submitBtn.name)}"]`);
          if (!hiddenSubmit) {
            hiddenSubmit = document.createElement('input');
            hiddenSubmit.type = 'hidden';
            hiddenSubmit.name = submitBtn.name;
            hiddenSubmit.dataset.jfnSubmitMirror = submitBtn.name;
            form.appendChild(hiddenSubmit);
          }
          hiddenSubmit.value = submitBtn.value;
        }
        this.setButtonLoading(submitBtn, true, submitBtn?.dataset.jfnLoadingText || 'Menyimpan...');
      });

      document.addEventListener('input', (e) => {
        const target = e.target;
        if (target && target.classList && target.classList.contains('is-invalid')) {
          target.classList.remove('is-invalid');
          const next = target.nextElementSibling;
          if (next && next.hasAttribute('data-jfn-dynamic-error')) {
            next.remove();
          }
        }
      });
    },

    /* ------------------------------------------------------------------------
     * 6B. NOTIFICATION SOUND (DEFAULT D1-D4)
     * ------------------------------------------------------------------------ */
    _notifAudio: null,
    _notifAudioUnlocked: false,
    _notifSoundPending: false,
    _notifUnlockBound: false,
    _lastNotifSoundAt: 0,
    _getNotifAudio() {
      const soundUrl = document.body?.dataset?.notifSoundUrl || '';
      if (!soundUrl || typeof Audio !== 'function') return null;
      if (!this._notifAudio || this._notifAudioSrc !== soundUrl) {
        this._notifAudio = new Audio(soundUrl);
        this._notifAudio.preload = 'auto';
        this._notifAudio.volume = 1.0;
        this._notifAudioSrc = soundUrl;
      }
      return this._notifAudio;
    },
    initNotificationSound() {
      if (this._notifUnlockBound || !document.body?.dataset?.notifSoundUrl) return;
      this._notifUnlockBound = true;
      this._getNotifAudio();
      const unlock = () => {
        if (this._notifAudioUnlocked) return;
        const audio = this._getNotifAudio();
        if (!audio) return;
        const shouldPlayNow = this._notifSoundPending;
        this._notifSoundPending = false;
        if (shouldPlayNow) {
          audio.currentTime = 0;
          audio.play().then(() => {
            this._notifAudioUnlocked = true;
            this._lastNotifSoundAt = Date.now();
          }).catch(() => {});
          return;
        }
        const prevMuted = audio.muted;
        audio.muted = true;
        audio.play().then(() => {
          audio.pause();
          audio.currentTime = 0;
          audio.muted = prevMuted;
          this._notifAudioUnlocked = true;
        }).catch(() => {
          audio.muted = prevMuted;
        });
      };
      document.addEventListener('pointerdown', unlock, { passive: true, capture: true });
      document.addEventListener('keydown', unlock, { passive: true, capture: true });
    },
    playNotificationSound() {
      const audio = this._getNotifAudio();
      if (!audio) return;
      const now = Date.now();
      if (now - this._lastNotifSoundAt < 800) return;
      this.initNotificationSound();
      try {
        audio.muted = false;
        audio.volume = 1.0;
        audio.currentTime = 0;
        this._lastNotifSoundAt = now;
        const p = audio.play();
        if (p && typeof p.then === 'function') {
          p.then(() => {
            this._notifAudioUnlocked = true;
            this._notifSoundPending = false;
          }).catch(() => {
            this._notifSoundPending = true;
            this._lastNotifSoundAt = 0;
          });
        }
      } catch (_) {
        this._notifSoundPending = true;
      }
    },

    /* ------------------------------------------------------------------------
     * 7. TOAST NOTIFICATIONS (TOP-RIGHT)
     * ------------------------------------------------------------------------ */
    toast(message, type = 'info', durationMs = 4500) {
      let container = document.getElementById('jfnToastContainer');
      if (!container) {
        container = document.createElement('div');
        container.id = 'jfnToastContainer';
        container.className = 'jfn-toast-container';
        container.setAttribute('aria-live', 'polite');
        document.body.appendChild(container);
      }

      const item = document.createElement('div');
      item.className = `jfn-toast jfn-toast--${type}`;
      item.setAttribute('role', 'status');

      const textSpan = document.createElement('span');
      textSpan.textContent = message;

      const closeBtn = document.createElement('button');
      closeBtn.type = 'button';
      closeBtn.className = 'btn-close btn-sm';
      closeBtn.setAttribute('aria-label', (this.i18n && this.i18n.close) || 'Tutup');
      closeBtn.addEventListener('click', () => item.remove());

      item.appendChild(textSpan);
      item.appendChild(closeBtn);
      container.appendChild(item);

      if (durationMs > 0) {
        setTimeout(() => {
          if (item.parentNode) item.remove();
        }, durationMs);
      }
    },

    /* ------------------------------------------------------------------------
     * 8. CONFIRMATION MODAL (Bootstrap 5.3.9 — Approve / Nonaktifkan / Posting)
     * ------------------------------------------------------------------------ */
    confirm({
      title = (JfnERP.i18n && JfnERP.i18n.confirm_title) || 'Konfirmasi Tindakan',
      message = (JfnERP.i18n && JfnERP.i18n.confirm_message) || 'Apakah Anda yakin ingin melanjutkan?',
      confirmText = (JfnERP.i18n && JfnERP.i18n.continue) || 'Lanjutkan',
      cancelText = (JfnERP.i18n && JfnERP.i18n.cancel) || 'Batal',
      variant = 'primary',
    } = {}) {
      return new Promise((resolve) => {
        let modalEl = document.getElementById('jfnGlobalConfirmModal');
        if (!modalEl) {
          modalEl = document.createElement('div');
          modalEl.id = 'jfnGlobalConfirmModal';
          modalEl.className = 'modal fade';
          modalEl.tabIndex = -1;
          modalEl.innerHTML = `
            <div class="modal-dialog modal-dialog-centered">
              <div class="modal-content jfn-modal">
                <div class="modal-header">
                  <h2 class="jfn-h3 modal-title" id="jfnConfirmTitle"></h2>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body" id="jfnConfirmBody"></div>
                <div class="modal-footer">
                  <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal" id="jfnConfirmCancel"></button>
                  <button type="button" id="jfnConfirmOk"></button>
                </div>
              </div>
            </div>`;
          document.body.appendChild(modalEl);
        }

        const titleEl = modalEl.querySelector('#jfnConfirmTitle');
        const bodyEl = modalEl.querySelector('#jfnConfirmBody');
        const cancelBtn = modalEl.querySelector('#jfnConfirmCancel');
        const okBtn = modalEl.querySelector('#jfnConfirmOk');

        titleEl.textContent = title;
        bodyEl.textContent = message;
        cancelBtn.textContent = cancelText;
        okBtn.textContent = confirmText;
        okBtn.className = variant === 'danger' ? 'btn-jfn-danger' : 'btn-jfn-primary';

        const bsModal = window.bootstrap
          ? window.bootstrap.Modal.getOrCreateInstance(modalEl)
          : null;

        let settled = false;
        const cleanup = (result) => {
          if (settled) return;
          settled = true;
          okBtn.removeEventListener('click', onOk);
          modalEl.removeEventListener('hidden.bs.modal', onHidden);
          resolve(result);
        };

        const onOk = () => {
          if (bsModal) bsModal.hide();
          cleanup(true);
        };
        const onHidden = () => cleanup(false);

        okBtn.addEventListener('click', onOk);
        modalEl.addEventListener('hidden.bs.modal', onHidden);

        if (bsModal) {
          bsModal.show();
        } else {
          cleanup(window.confirm(`${title}\n\n${message}`));
        }
      });
    },

    /* ------------------------------------------------------------------------
     * 9. SESSION POLICY: ABSOLUTE 24 JAM + LOCK SCREEN IDLE 1 JAM
     * ------------------------------------------------------------------------ */
    _idleTimerId: null,
    _sessionLogoutTriggered: false,
    _screenLockTriggered: false,

    redirectToLockScreen(lockUrl) {
      if (this._screenLockTriggered) return;
      this._screenLockTriggered = true;
      if (this._idleTimerId) {
        clearInterval(this._idleTimerId);
        this._idleTimerId = null;
      }
      window.location.replace(lockUrl || this.config.lockScreenUrl || '/auth/lock-screen');
    },

    showSessionExpiredModal(
      message = (JfnERP.i18n && JfnERP.i18n.session_expired_24h) || 'Sesi masuk Anda telah mencapai batas maksimal 1 hari. Silakan masuk kembali.'
    ) {
      let modalEl = document.getElementById('jfnSessionExpiredModal');
      if (!modalEl) {
        const expTitle = this.escapeHtml((this.i18n && this.i18n.session_expired_title) || 'Sesi Berakhir');
        const reloginText = this.escapeHtml((this.i18n && this.i18n.session_expired_login_btn) || 'Masuk Kembali');
        modalEl = document.createElement('div');
        modalEl.id = 'jfnSessionExpiredModal';
        modalEl.className = 'modal fade';
        modalEl.setAttribute('data-bs-backdrop', 'static');
        modalEl.setAttribute('data-bs-keyboard', 'false');
        modalEl.innerHTML = `
          <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content jfn-modal">
              <div class="modal-header">
                <h2 class="jfn-h3 modal-title">${expTitle}</h2>
              </div>
              <div class="modal-body" id="jfnSessionExpiredMsg"></div>
              <div class="modal-footer">
                <a class="btn-jfn-primary" id="jfnSessionLoginBtn">${reloginText}</a>
              </div>
            </div>
          </div>`;
        document.body.appendChild(modalEl);
      }

      modalEl.querySelector('#jfnSessionExpiredMsg').textContent = message;
      modalEl.querySelector('#jfnSessionLoginBtn').setAttribute('href', this.config.loginUrl);

      if (window.bootstrap) {
        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
      } else {
        window.location.href = this.config.loginUrl;
      }
    },

    _readLastActivityMs() {
      try {
        const stored = parseInt(localStorage.getItem(LS_LAST_ACTIVITY_KEY) || '0', 10);
        return Number.isFinite(stored) && stored > 0 ? stored : 0;
      } catch (_) {
        return 0;
      }
    },

    _writeLastActivityMs(ts) {
      try {
        localStorage.setItem(LS_LAST_ACTIVITY_KEY, String(ts));
      } catch (_) {
        // Ignore storage errors (private mode / quota)
      }
    },

    _triggerIdleLock() {
      if (this._screenLockTriggered || this._sessionLogoutTriggered) return;
      this._screenLockTriggered = true;
      if (this._idleTimerId) {
        clearInterval(this._idleTimerId);
        this._idleTimerId = null;
      }

      const fallbackLockUrl = this.config.lockScreenUrl || '/auth/lock-screen';

      try {
        localStorage.setItem(LS_LOCK_SIGNAL_KEY, String(Date.now()));
      } catch (_) {
        // ignore
      }

      const csrf = this.getCsrfToken();
      fetch(this.config.lockSessionUrl || '/auth/lock-screen/lock', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          ...(csrf ? { [this.config.csrfHeader]: csrf } : {}),
        },
        body: JSON.stringify({
          return_url: window.location.pathname + window.location.search,
        }),
      })
        .then(async (res) => {
          const ct = res.headers.get('content-type') || '';
          const payload = ct.includes('application/json') ? await res.json().catch(() => null) : null;
          if (res.status === 401 && payload && payload.redirect_url) {
            window.location.replace(payload.redirect_url);
            return;
          }
          window.location.replace((payload && payload.lock_url) || fallbackLockUrl);
        })
        .catch(() => {
          window.location.replace(fallbackLockUrl);
        });
    },

    _triggerAbsoluteSessionExpire() {
      if (this._sessionLogoutTriggered) return;
      this._sessionLogoutTriggered = true;
      if (this._idleTimerId) {
        clearInterval(this._idleTimerId);
        this._idleTimerId = null;
      }

      const fallbackRedirect = `${this.config.loginUrl}${this.config.loginUrl.includes('?') ? '&' : '?'}session_notice=expired_24h`;

      try {
        localStorage.setItem(LS_LOGOUT_SIGNAL_KEY, `SESSION_EXPIRED_24H:${Date.now()}`);
      } catch (_) {
        // ignore
      }

      const csrf = this.getCsrfToken();
      fetch(this.config.sessionExpireUrl || '/auth/session/expire', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          ...(csrf ? { [this.config.csrfHeader]: csrf } : {}),
        },
        body: JSON.stringify({ reason: 'SESSION_EXPIRED_24H' }),
      })
        .then(async (res) => {
          const ct = res.headers.get('content-type') || '';
          const payload = ct.includes('application/json') ? await res.json().catch(() => null) : null;
          this.config.loginUrl = (payload && payload.redirect_url) || fallbackRedirect;
          this.showSessionExpiredModal('Sesi login Anda telah mencapai batas maksimal 1 hari. Silakan login kembali.');
        })
        .catch(() => {
          this.config.loginUrl = fallbackRedirect;
          this.showSessionExpiredModal('Sesi login Anda telah mencapai batas maksimal 1 hari. Silakan login kembali.');
        });
    },

    initIdleTimer() {
      if (!this.config.authenticated) return;

      const DEFAULT_KEEP_ALIVE_THROTTLE_SEC = 180; // 3 menit (dalam rentang 2–5 menit)
      const serverNowMs = () => Date.now() + (this.config.serverClockOffsetMs || 0);
      const idleLockSeconds = Math.max(5, Math.floor((this.config.idleLockMs || DEFAULT_IDLE_MS) / 1000));
      const keepAliveThrottleMs = Math.min(DEFAULT_KEEP_ALIVE_THROTTLE_SEC, Math.max(5, Math.floor(idleLockSeconds / 3))) * 1000;
      const lockEnabled = Boolean(this.config.lockScreenEnabled);

      let lastActivityMs = Math.max(serverNowMs(), this._readLastActivityMs());
      let lastHeartbeatMs = serverNowMs();
      let dirtyActivitySinceHeartbeat = false;
      let keepAliveInFlight = false;
      this._writeLastActivityMs(lastActivityMs);

      this._notifyServerActivitySynced = () => {
        const now = serverNowMs();
        lastActivityMs = now;
        lastHeartbeatMs = now;
        dirtyActivitySinceHeartbeat = false;
        this._writeLastActivityMs(now);
      };

      const sendKeepAlive = () => {
        if (this._sessionLogoutTriggered || this._screenLockTriggered || !dirtyActivitySinceHeartbeat || keepAliveInFlight) return;
        const now = serverNowMs();
        if (now - lastHeartbeatMs < keepAliveThrottleMs) return;

        keepAliveInFlight = true;
        dirtyActivitySinceHeartbeat = false;
        lastHeartbeatMs = now;

        const csrfName = this.getCsrfTokenName();
        const csrf = this.getCsrfToken();
        const url = this.config.keepAliveUrl || this.config.heartbeatUrl || '/auth/session/keep-alive';
        const body = csrf ? `${encodeURIComponent(csrfName)}=${encodeURIComponent(csrf)}` : '';

        fetch(url, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            ...(csrf ? { [this.config.csrfHeader]: csrf } : {}),
          },
          body,
        })
          .then(async (res) => {
            const rotatedHeader = res.headers.get(this.config.csrfHeader);
            if (rotatedHeader) this.updateCsrfToken(rotatedHeader);

            const ct = res.headers.get('content-type') || '';
            const payload = ct.includes('application/json') ? await res.json().catch(() => null) : null;
            const rotatedBody = payload && (
              (payload.csrf && payload.csrf.hash) ||
              payload.csrf_hash ||
              payload.csrf_token
            );
            if (rotatedBody) {
              this.updateCsrfToken(rotatedBody);
            }

            if (res.ok && payload && payload.server_now_unix) {
              this.config.serverClockOffsetMs = payload.server_now_unix * 1000 - Date.now();
            }

            if (res.status === 423) {
              this.redirectToLockScreen((payload && payload.lock_url) || this.config.lockScreenUrl);
              return;
            }

            if (res.status === 401) {
              const serverMsg = (payload && (payload.message || (payload.error && payload.error.message))) || '';
              this._sessionLogoutTriggered = true;
              if (this._idleTimerId) {
                clearInterval(this._idleTimerId);
                this._idleTimerId = null;
              }
              this.showSessionExpiredModal(serverMsg || 'Sesi Anda telah berakhir. Silakan login kembali.');
              return;
            }

            if (res.status === 403) {
              // Coba sinkron ulang token CSRF terbaru dari tab lain dan jadwalkan ulang tanpa mengganggu form.
              try {
                const storedHash = window.localStorage.getItem('jfn_csrf_hash');
                if (storedHash && storedHash !== csrf) {
                  this.updateCsrfToken(storedHash, true);
                }
              } catch (_) {
                // ignore storage errors
              }
              dirtyActivitySinceHeartbeat = true;
            }
          })
          .catch(() => {
            dirtyActivitySinceHeartbeat = true;
            lastHeartbeatMs = 0;
          })
          .finally(() => {
            keepAliveInFlight = false;
          });
      };

      const recordRealActivity = (evt) => {
        if (evt && evt.isTrusted === false) return;
        if (this._sessionLogoutTriggered || this._screenLockTriggered) return;
        const now = serverNowMs();
        lastActivityMs = now;
        dirtyActivitySinceHeartbeat = true;
        this._writeLastActivityMs(now);
        sendKeepAlive();
      };

      const checkSessionExpiry = () => {
        if (this._sessionLogoutTriggered || this._screenLockTriggered) return;
        const now = serverNowMs();

        if (
          this.config.maxSessionMs > 0
          && this.config.loginStartedAtMs > 0
          && now - this.config.loginStartedAtMs > this.config.maxSessionMs
        ) {
          this._triggerAbsoluteSessionExpire();
          return;
        }
        if (
          this.config.maxSessionMs > 300000
          && this.config.loginStartedAtMs > 0
          && now - this.config.loginStartedAtMs >= this.config.maxSessionMs - 300000
          && !this._maxSessionWarned
        ) {
          this._maxSessionWarned = true;
          if (window.JfnERP && window.JfnERP.toast) {
            window.JfnERP.toast('Sesi login berakhir sekitar 5 menit lagi. Simpan pekerjaanmu.', 'warning');
          }
        }

        // Flush aktivitas nyata yang tertahan throttle saat pengguna lanjut membaca/mengisi form.
        if (dirtyActivitySinceHeartbeat && !keepAliveInFlight && (now - lastHeartbeatMs >= keepAliveThrottleMs)) {
          sendKeepAlive();
        }

        if (!lockEnabled) return;

        const stored = this._readLastActivityMs();
        if (stored > lastActivityMs) {
          lastActivityMs = stored;
        }

        const idleMs = now - lastActivityMs;
        if (idleMs >= idleLockSeconds * 1000) {
          this._triggerIdleLock();
        }
      };

      window.addEventListener('storage', (e) => {
        if (e.key === LS_LAST_ACTIVITY_KEY && e.newValue) {
          const synced = parseInt(e.newValue, 10);
          if (Number.isFinite(synced) && synced > lastActivityMs) {
            lastActivityMs = synced;
          }
        }
        if (lockEnabled && e.key === LS_LOCK_SIGNAL_KEY && e.newValue) {
          this.redirectToLockScreen(this.config.lockScreenUrl);
        }
        if (e.key === LS_LOGOUT_SIGNAL_KEY && e.newValue) {
          this.config.loginUrl = `${this.config.loginUrl}${this.config.loginUrl.includes('?') ? '&' : '?'}session_notice=expired_24h`;
          this.showSessionExpiredModal('Sesi berakhir di tab lain. Login kembali untuk melanjutkan.');
        }
      });

      // Aktivitas nyata pengguna (selalu aktif saat login, termasuk jika lock screen dimatikan; SENGAJA tanpa 'mousemove')
      ['input', 'keydown', 'change', 'click', 'submit', 'touchstart'].forEach((evt) => {
        window.addEventListener(evt, recordRealActivity, { passive: true, capture: true });
      });

      document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
          checkSessionExpiry();
        }
      });

      const pollMs = lockEnabled ? Math.min(15000, Math.max(1000, Math.floor((idleLockSeconds * 1000) / 10))) : 15000;
      this._idleTimerId = setInterval(checkSessionExpiry, pollMs);
      checkSessionExpiry();
    },

    /* ------------------------------------------------------------------------
     * 10. SIDEBAR RESPONSIVE DRAWER, FLOATING POPOVER, & CUSTOM DROPDOWN
     * ------------------------------------------------------------------------ */
    initSidebar() {
      const sidebar = document.querySelector('.jfn-sidebar');
      const backdrop = document.querySelector('.jfn-sidebar-backdrop');
      const toggleBtns = document.querySelectorAll('[data-jfn-sidebar-toggle]');
      if (!sidebar) return;

      const STORAGE_KEY = 'jfn_sidebar_collapsed';
      const isDesktop = () => window.innerWidth >= 992;

      const syncAria = () => {
        const expanded = isDesktop()
          ? !document.body.classList.contains('jfn-sidebar-collapsed')
          : sidebar.classList.contains('is-open');
        toggleBtns.forEach((btn) => {
          btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        });
      };

      const closeSidebar = () => {
        sidebar.classList.remove('is-open');
        if (backdrop) backdrop.classList.remove('is-open');
        syncAria();
      };

      // Restore desktop collapsed preference
      try {
        if (isDesktop() && localStorage.getItem(STORAGE_KEY) === '1') {
          document.body.classList.add('jfn-sidebar-collapsed');
        }
      } catch (e) {}
      syncAria();

      toggleBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
          if (isDesktop()) {
            const collapsed = document.body.classList.toggle('jfn-sidebar-collapsed');
            try {
              localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
            } catch (e) {}
          } else {
            sidebar.classList.toggle('is-open');
            if (backdrop) backdrop.classList.toggle('is-open');
          }
          syncAria();
        });
      });

      if (backdrop) {
        backdrop.addEventListener('click', closeSidebar);
      }

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && sidebar.classList.contains('is-open')) {
          closeSidebar();
        }
      });

      window.addEventListener('resize', () => {
        if (isDesktop()) {
          sidebar.classList.remove('is-open');
          if (backdrop) backdrop.classList.remove('is-open');
        }
        syncAria();
      });
    },

    _positionFloating(triggerEl, panelEl, alignRight = false, matchTriggerWidth = false) {
      const rect = triggerEl.getBoundingClientRect();
      const gap = 5;
      const vw = window.innerWidth;
      const vh = window.innerHeight;

      if (matchTriggerWidth) {
        panelEl.style.width = `${rect.width}px`;
      }

      panelEl.style.visibility = 'hidden';
      panelEl.classList.add('is-open');
      const panelRect = panelEl.getBoundingClientRect();

      let left = alignRight ? rect.right - panelRect.width : rect.left;
      left = Math.max(12, Math.min(left, vw - panelRect.width - 12));

      const spaceBelow = vh - rect.bottom - gap;
      const spaceAbove = rect.top - gap;
      let top = rect.bottom + gap;

      if (spaceBelow < panelRect.height && spaceAbove > spaceBelow) {
        top = Math.max(12, rect.top - panelRect.height - gap);
      }

      panelEl.style.left = `${left}px`;
      panelEl.style.top = `${top}px`;
      panelEl.style.visibility = 'visible';
    },

    _closeAllFloating() {
      document.querySelectorAll('.jfn-popover-panel.is-open').forEach((p) => p.classList.remove('is-open'));
      document.querySelectorAll('[data-jfn-popover-target]').forEach((b) => b.setAttribute('aria-expanded', 'false'));
      document.querySelectorAll('.jfn-select-trigger').forEach((b) => b.setAttribute('aria-expanded', 'false'));
      document.querySelectorAll('.jfn-select-menu.is-open').forEach((m) => m.classList.remove('is-open'));
      document.querySelectorAll('.jfn-select-wrap.is-open').forEach((w) => w.classList.remove('is-open'));
    },

    initPopovers(root = document) {
      root.querySelectorAll('[data-jfn-popover-target]').forEach((trigger) => {
        if (trigger.dataset.jfnPopoverBound === 'true') return;
        trigger.dataset.jfnPopoverBound = 'true';

        trigger.setAttribute('aria-haspopup', 'true');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();

          const targetId = trigger.getAttribute('data-jfn-popover-target');
          const panel = document.getElementById(targetId);
          if (!panel) return;

          const wasOpen = panel.classList.contains('is-open');
          JfnERP._closeAllFloating();

          if (!wasOpen) {
            if (panel.parentElement !== document.body) {
              document.body.appendChild(panel);
            }
            JfnERP._positionFloating(trigger, panel, true, false);
            trigger.setAttribute('aria-expanded', 'true');
          }
        });
      });

      if (!window._jfnPopoverOutsideBound) {
        window._jfnPopoverOutsideBound = true;
        document.addEventListener('click', (e) => {
          if (!e.target.closest('.jfn-popover-panel') && !e.target.closest('[data-jfn-popover-target]')) {
            JfnERP._closeAllFloating();
          }
        });
        document.addEventListener('keydown', (e) => {
          if (e.key === 'Escape') JfnERP._closeAllFloating();
        });
      }
    },

    initCustomSelects(root = document) {
      root.querySelectorAll('select.form-select:not([data-jfn-native])').forEach((selectEl) => {
        if (selectEl.dataset.jfnEnhanced === 'true') return;
        selectEl.dataset.jfnEnhanced = 'true';

        const isSmall = selectEl.classList.contains('form-select-sm');
        const isSearchable = selectEl.hasAttribute('data-jfn-searchable') || selectEl.options.length > 7;

        const wrap = document.createElement('div');
        wrap.className = 'jfn-select-wrap' + (isSmall ? ' jfn-select-wrap--sm' : '');
        if (selectEl.classList.contains('is-invalid')) wrap.classList.add('is-invalid');

        selectEl.parentNode.insertBefore(wrap, selectEl);
        selectEl.classList.add('jfn-select-native');
        wrap.appendChild(selectEl);

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'jfn-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        if (selectEl.id) trigger.setAttribute('aria-controls', selectEl.id);
        const nativeLabel = selectEl.id
          ? document.querySelector('label[for="' + selectEl.id + '"]')
          : null;
        if (nativeLabel && nativeLabel.textContent.trim()) {
          trigger.setAttribute('aria-label', nativeLabel.textContent.trim().replace(/\s*\*\s*$/, ''));
        }
        trigger.disabled = selectEl.disabled;

        const labelSpan = document.createElement('span');
        labelSpan.className = 'text-truncate';
        trigger.appendChild(labelSpan);

        const menu = document.createElement('div');
        menu.className = 'jfn-select-menu';
        menu.setAttribute('role', 'listbox');

        const syncDisabled = () => {
          trigger.disabled = selectEl.disabled;
          if (selectEl.disabled) {
            wrap.classList.remove('is-open');
            menu.classList.remove('is-open');
          }
        };

        let searchInput = null;
        if (isSearchable) {
          searchInput = document.createElement('input');
          searchInput.type = 'text';
          searchInput.className = 'jfn-select-search';
          searchInput.placeholder = (this.i18n && this.i18n.search_option) || 'Cari pilihan...';
          searchInput.addEventListener('click', (e) => e.stopPropagation());
          searchInput.addEventListener('input', () => {
            const q = searchInput.value.trim().toLowerCase();
            menu.querySelectorAll('.jfn-select-option').forEach((optBtn) => {
              optBtn.style.display = optBtn.textContent.toLowerCase().includes(q) ? 'flex' : 'none';
            });
          });
          menu.appendChild(searchInput);
        }

        const closeMenu = () => {
          wrap.classList.remove('is-open');
          menu.classList.remove('is-open');
        };

        const syncOptions = () => {
          syncDisabled();
          menu.querySelectorAll('.jfn-select-option').forEach((el) => el.remove());
          const selectedOpt = selectEl.options[selectEl.selectedIndex];
          labelSpan.textContent = selectedOpt ? selectedOpt.textContent : ((this.i18n && this.i18n.select_placeholder) || 'Pilih...');

          Array.from(selectEl.options).forEach((opt, idx) => {
            const itemBtn = document.createElement('button');
            itemBtn.type = 'button';
            itemBtn.className = 'jfn-select-option' + (idx === selectEl.selectedIndex ? ' is-selected' : '');
            itemBtn.setAttribute('role', 'option');
            itemBtn.setAttribute('aria-selected', idx === selectEl.selectedIndex ? 'true' : 'false');
            itemBtn.textContent = opt.textContent;
            itemBtn.disabled = opt.disabled;

            itemBtn.addEventListener('click', (e) => {
              e.stopPropagation();
              selectEl.selectedIndex = idx;
              selectEl.dispatchEvent(new Event('change', { bubbles: true }));
              closeMenu();
              syncOptions();
            });

            menu.appendChild(itemBtn);
          });
        };

        syncOptions();
        selectEl.addEventListener('change', syncOptions);
        if (typeof MutationObserver !== 'undefined') {
          new MutationObserver(syncDisabled).observe(selectEl, {
            attributes: true,
            attributeFilter: ['disabled'],
          });
        }

        trigger.addEventListener('click', (e) => {
          e.stopPropagation();
          if (selectEl.disabled) return;
          const willOpen = !menu.classList.contains('is-open');
          this._closeAllFloating();

          if (willOpen) {
            if (menu.parentElement !== document.body) {
              document.body.appendChild(menu);
            }
            wrap.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            this._positionFloating(trigger, menu, false, true);

            if (searchInput) {
              searchInput.value = '';
              menu.querySelectorAll('.jfn-select-option').forEach((b) => (b.style.display = 'flex'));
              setTimeout(() => searchInput.focus(), 10);
            }
          }
        });

        wrap.appendChild(trigger);
      });

      if (!window._jfnSelectOutsideBound) {
        window._jfnSelectOutsideBound = true;
        document.addEventListener('click', (e) => {
          if (!e.target.closest('.jfn-select-menu')) {
            this._closeAllFloating();
          }
        });
        window.addEventListener('resize', () => this._closeAllFloating());
        window.addEventListener(
          'scroll',
          (e) => {
            if (e.target && e.target.closest && (e.target.closest('.jfn-select-menu') || e.target.closest('.jfn-popover-panel'))) return;
            this._closeAllFloating();
          },
          true
        );
      }
    },

    /* ------------------------------------------------------------------------
     * 11. ADMIN CONFIRM FORMS & ROLE PERMISSION MATRIX HELPERS
     * ------------------------------------------------------------------------ */
    initConfirmForms(root = document) {
      root.querySelectorAll('form.js-confirm-form').forEach((form) => {
        if (form.dataset.jfnConfirmBound === 'true') return;
        form.dataset.jfnConfirmBound = 'true';

        form.addEventListener('submit', async (e) => {
          e.preventDefault();
          const ok = await this.confirm({
            title: form.dataset.confirmTitle || (this.i18n && this.i18n.confirm_title) || 'Konfirmasi Tindakan',
            message: form.dataset.confirmMsg || (this.i18n && this.i18n.confirm_message) || 'Apakah Anda yakin ingin melanjutkan?',
            confirmText: form.dataset.confirmOk || (this.i18n && this.i18n.confirm_ok) || 'Ya, Lanjutkan',
            cancelText: form.dataset.confirmCancel || (this.i18n && this.i18n.cancel) || 'Batal',
            variant: form.dataset.confirmVariant || 'danger',
          });
          if (ok) {
            delete form.dataset.jfnDirty;
            form.dataset.jfnSubmitting = 'true';
            form.submit();
          } else {
            delete form.dataset.jfnSubmitting;
            form.querySelectorAll('button[data-original-html]').forEach((btn) => this.setButtonLoading(btn, false));
          }
        });
      });
    },

    initPermissionMatrix() {
      const root = document.querySelector('[data-jfn-perm-matrix]');
      if (!root) return;

      const totalPerms = Number(root.dataset.totalPerms || 0);
      const globalBadge = root.querySelector('#selectedCountBadge');
      const searchInput = root.querySelector('#permSearchInput');
      const btnSelectAll = root.querySelector('#btnSelectAllPerms');
      const btnClearAll = root.querySelector('#btnClearAllPerms');

      const refreshCounters = () => {
        let totalChecked = 0;

        root.querySelectorAll('.js-perm-group').forEach((group) => {
          const boxes = Array.from(group.querySelectorAll('.js-perm-checkbox'));
          const checkedBoxes = boxes.filter((cb) => cb.checked);
          totalChecked += checkedBoxes.length;

          const counterEl = group.querySelector('.js-group-counter');
          if (counterEl) {
            counterEl.textContent = `${checkedBoxes.length} / ${boxes.length} dipilih`;
          }

          const groupToggle = group.querySelector('.js-group-select-all');
          if (groupToggle) {
            groupToggle.checked = boxes.length > 0 && checkedBoxes.length === boxes.length;
          }

          boxes.forEach((cb) => {
            const card = cb.closest('.js-perm-card');
            if (card) {
              card.classList.toggle('is-checked', cb.checked);
            }
          });
        });

        if (globalBadge) {
          globalBadge.textContent = `${totalChecked} dari ${totalPerms} Hak Akses Dipilih`;
        }
      };

      root.querySelectorAll('.js-perm-checkbox').forEach((cb) => {
        cb.addEventListener('change', refreshCounters);
      });

      root.querySelectorAll('.js-group-select-all').forEach((toggle) => {
        toggle.addEventListener('change', function () {
          const group = this.closest('.js-perm-group');
          if (!group) return;
          group.querySelectorAll('.js-perm-checkbox').forEach((cb) => {
            cb.checked = this.checked;
          });
          refreshCounters();
        });
      });

      if (btnSelectAll) {
        btnSelectAll.addEventListener('click', () => {
          root.querySelectorAll('.js-perm-checkbox').forEach((cb) => {
            cb.checked = true;
          });
          refreshCounters();
        });
      }

      if (btnClearAll) {
        btnClearAll.addEventListener('click', () => {
          root.querySelectorAll('.js-perm-checkbox').forEach((cb) => {
            cb.checked = false;
          });
          refreshCounters();
        });
      }

      if (searchInput) {
        searchInput.addEventListener('input', function () {
          const q = this.value.trim().toLowerCase();
          root.querySelectorAll('.js-perm-card-wrap').forEach((wrap) => {
            const hay = (wrap.dataset.search || '').toLowerCase();
            wrap.style.display = hay.includes(q) ? '' : 'none';
          });
        });
      }

      refreshCounters();
    },

    /* ------------------------------------------------------------------------
     * 11b. CLIENT-SIDE TABLE PAGINATION (Selaras gaya D2)
     * ------------------------------------------------------------------------ */
    renderPagination(containerEl, opts = {}) {
      const total = Math.max(0, Number(opts.total || 0));
      const perPage = Math.max(1, Number(opts.perPage || 10));
      const totalPages = total === 0 ? 0 : Math.ceil(total / perPage);
      const page = totalPages === 0 ? 1 : Math.min(Math.max(1, Number(opts.page || 1)), totalPages);
      const itemLabel = opts.itemLabel || (this.i18n && this.i18n.default_item_label) || 'data';
      const prevLabel = this.escapeHtml((this.i18n && this.i18n.prev_page) || 'Sebelumnya');
      const nextLabel = this.escapeHtml((this.i18n && this.i18n.next_page) || 'Berikutnya');
      const showingTpl = (this.i18n && this.i18n.showing_range) || 'Menampilkan {from}–{to} dari {total} {item}';
      const onPageChange = typeof opts.onPageChange === 'function' ? opts.onPageChange : () => {};

      const startIndex = total === 0 ? 0 : (page - 1) * perPage;
      const endIndex = total === 0 ? 0 : Math.min(startIndex + perPage, total);
      const fromRow = total === 0 ? 0 : startIndex + 1;
      const toRow = endIndex;

      if (containerEl) {
        let buttonsHtml = '';
        if (totalPages > 1) {
          buttonsHtml += `<button type="button" class="btn-jfn-secondary btn-jfn-sm" data-jfn-page="${page - 1}" ${page <= 1 ? 'disabled' : ''}>${prevLabel}</button>`;
          for (let p = 1; p <= totalPages; p += 1) {
            const cls = p === page ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm';
            buttonsHtml += `<button type="button" class="${cls}" data-jfn-page="${p}">${p}</button>`;
          }
          buttonsHtml += `<button type="button" class="btn-jfn-secondary btn-jfn-sm" data-jfn-page="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>${nextLabel}</button>`;
        }

        const showingText = showingTpl
          .replace('{from}', String(fromRow))
          .replace('{to}', String(toRow))
          .replace('{total}', String(total))
          .replace('{item}', itemLabel);

        containerEl.innerHTML = `
          <span class="jfn-caption">${this.escapeHtml(showingText)}</span>
          ${buttonsHtml ? `<div class="d-flex align-items-center gap-1 flex-wrap">${buttonsHtml}</div>` : ''}
        `;

        containerEl.querySelectorAll('[data-jfn-page]:not([disabled])').forEach((btn) => {
          btn.addEventListener('click', () => {
            const nextPage = Number(btn.getAttribute('data-jfn-page'));
            if (nextPage >= 1 && nextPage <= totalPages && nextPage !== page) {
              onPageChange(nextPage);
            }
          });
        });
      }

      return { page, totalPages, startIndex, endIndex };
    },

    /* ------------------------------------------------------------------------
     * 12. REALTIME QUEUE POLLING (AJAX)
     * ------------------------------------------------------------------------ */
    initRealtimeQueue() {
      const root = document.querySelector('[data-jfn-realtime-queue]');
      if (!root) return;

      const intervalMs = Math.max(2000, Number(root.getAttribute('data-jfn-realtime-queue')) || 5000);
      let isFetching = false;
      let stopped = false;
      let timerId = null;

      const getCollapsedKeys = (container) => {
        const keys = new Set();
        container.querySelectorAll('.jfn-pro-group.is-collapsed').forEach((grp, idx) => {
          const btn = grp.querySelector('.js-pro-accordion-toggle');
          const key = grp.getAttribute('data-pro-id') || btn?.getAttribute('aria-controls') || btn?.textContent?.trim() || String(idx);
          keys.add(key);
        });
        return keys;
      };

      const restoreCollapsedKeys = (container, keys) => {
        if (!keys.size) return;
        container.querySelectorAll('.jfn-pro-group').forEach((grp, idx) => {
          const btn = grp.querySelector('.js-pro-accordion-toggle');
          const key = grp.getAttribute('data-pro-id') || btn?.getAttribute('aria-controls') || btn?.textContent?.trim() || String(idx);
          if (keys.has(key)) {
            grp.classList.add('is-collapsed');
            if (btn) btn.setAttribute('aria-expanded', 'false');
          }
        });
      };

      const refreshQueue = async (manual = false) => {
        if (stopped || isFetching) return;
        if (!manual && document.visibilityState === 'hidden') return;
        if (!manual && document.querySelector('.modal.show')) return;

        isFetching = true;
        const refreshBtn = document.querySelector('[data-jfn-realtime-refresh]');
        const svg = refreshBtn ? refreshBtn.querySelector('svg') : null;
        if (manual && refreshBtn) {
          refreshBtn.classList.add('disabled');
          if (svg) svg.style.transition = 'transform 0.5s ease';
          if (svg) svg.style.transform = 'rotate(360deg)';
        }

        try {
          const res = await fetch(window.location.href, {
            method: 'GET',
            headers: {
              'X-Requested-With': 'XMLHttpRequest',
              Accept: 'text/html',
              'X-Jfn-Background-Poll': '1',
            },
            credentials: 'same-origin',
            cache: 'no-store',
          });

          if (res.status === 423) {
            stopped = true;
            this.redirectToLockScreen();
            return;
          }
          if (res.status === 401 || (res.redirected && res.url && res.url.includes('/login'))) {
            stopped = true;
            return;
          }
          if (!res.ok) return;

          const html = await res.text();
          const doc = new DOMParser().parseFromString(html, 'text/html');

          document.querySelectorAll('[data-jfn-realtime-section]').forEach((currentEl) => {
            const sectionName = currentEl.getAttribute('data-jfn-realtime-section');
            if (!sectionName) return;
            const nextEl = doc.querySelector(`[data-jfn-realtime-section="${CSS.escape(sectionName)}"]`);
            if (!nextEl) return;

            if (currentEl.innerHTML !== nextEl.innerHTML) {
              const collapsedKeys = sectionName === 'list' ? getCollapsedKeys(currentEl) : new Set();
              currentEl.innerHTML = nextEl.innerHTML;
              if (sectionName === 'list') {
                restoreCollapsedKeys(currentEl, collapsedKeys);
              }
            }
          });
        } catch (_) {
          // Abaikan error jaringan sementara; polling akan mencoba lagi pada siklus berikutnya.
        } finally {
          isFetching = false;
          if (manual && refreshBtn) {
            refreshBtn.classList.remove('disabled');
            if (svg) svg.style.transform = '';
          }
        }
      };

      const scheduleNext = () => {
        if (timerId) clearInterval(timerId);
        timerId = setInterval(() => refreshQueue(false), intervalMs);
      };

      document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
          refreshQueue(false);
        }
      });

      const refreshBtn = document.querySelector('[data-jfn-realtime-refresh]');
      if (refreshBtn) {
        refreshBtn.addEventListener('click', (e) => {
          e.preventDefault();
          refreshQueue(true);
        });
      }

      scheduleNext();
    },

    /* ------------------------------------------------------------------------
     * 12B. GLOBAL UI THEME MANAGER (light | outdoor | dark)
     * ------------------------------------------------------------------------ */
    THEME_STORAGE_KEY: 'scm_ui_theme',
    THEME_LABELS: {
      outdoor: 'Terang Kontras Tinggi (Lapangan / Outdoor)',
      dark: 'Gelap (Dark Mode Office)',
      light: 'Terang Standar',
    },

    isValidTheme(theme) {
      return theme === 'light' || theme === 'outdoor' || theme === 'dark';
    },

    _readThemeCookie() {
      try {
        const match = document.cookie.match(/(?:^|; )scm_ui_theme=([^;]*)/);
        const val = match ? decodeURIComponent(match[1]) : '';
        return this.isValidTheme(val) ? val : '';
      } catch (_) {
        return '';
      }
    },

    _writeThemeCookie(theme) {
      try {
        document.cookie = `${this.THEME_STORAGE_KEY}=${encodeURIComponent(theme)}; path=/; max-age=31536000; SameSite=Lax`;
      } catch (_) {
        // Abaikan jika browser memblokir cookie
      }
    },

    getRoleDefaultTheme() {
      const def = document.documentElement.getAttribute('data-role-default-theme') || 'light';
      return this.isValidTheme(def) ? def : 'light';
    },

    getSavedTheme() {
      let stored = '';
      try {
        stored = window.localStorage.getItem(this.THEME_STORAGE_KEY) || '';
      } catch (_) {
        stored = '';
      }
      if (this.isValidTheme(stored)) return stored;
      const fromCookie = this._readThemeCookie();
      return this.isValidTheme(fromCookie) ? fromCookie : '';
    },

    getTheme() {
      const attr = document.documentElement.getAttribute('data-theme') || '';
      if (this.isValidTheme(attr)) return attr;
      const saved = this.getSavedTheme();
      return saved || this.getRoleDefaultTheme();
    },

    applyTheme(theme, options = {}) {
      const resolved = this.isValidTheme(theme) ? theme : this.getRoleDefaultTheme();
      const persist = options.persist !== false;
      const notify = Boolean(options.notify);

      document.documentElement.setAttribute('data-theme', resolved);
      document.documentElement.setAttribute('data-bs-theme', resolved === 'dark' ? 'dark' : 'light');

      if (persist) {
        try {
          window.localStorage.setItem(this.THEME_STORAGE_KEY, resolved);
        } catch (_) {
          // Abaikan jika localStorage tidak tersedia
        }
        this._writeThemeCookie(resolved);
      }

      try {
        window.dispatchEvent(new CustomEvent('jfn:theme-change', {
          detail: {
            theme: resolved,
            label: this.THEME_LABELS[resolved] || resolved,
            persisted: persist,
          },
        }));
      } catch (_) {
        // Fallback tanpa CustomEvent
      }

      if (notify && typeof this.toast === 'function') {
        const label = this.THEME_LABELS[resolved] || resolved;
        const msg = options.notifyMessage || `Tema antarmuka berhasil diubah ke ${label}.`;
        this.toast(msg, 'success');
      }

      return resolved;
    },

    bindThemeTabSync() {
      if (window._jfnThemeSyncBound) return;
      window._jfnThemeSyncBound = true;
      window.addEventListener('storage', (e) => {
        if (e.key === this.THEME_STORAGE_KEY && this.isValidTheme(e.newValue)) {
          this.applyTheme(e.newValue, { persist: false, notify: false });
          this._writeThemeCookie(e.newValue);
        }
      });
    },

    /* ------------------------------------------------------------------------
     * 13. AUTO-INIT
     * ------------------------------------------------------------------------ */
    init(userConfig = {}) {
      this.config = { ...this.config, ...userConfig };
      this.bindThemeTabSync();
      this.bindCsrfTabSync();
      this.initSidebar();
      this.initPopovers();
      this.initCustomSelects();
      this.initFormGuards();
      this.initConfirmForms();
      this.initPermissionMatrix();
      this.initIdleTimer();
      this.initRealtimeQueue();
    },
  };

  window.JfnERP = JfnERP;

  document.addEventListener('DOMContentLoaded', () => {
    const ds = document.body?.dataset || {};
    const bodyDomain = ds.jfnDomain || 'SYS';
    const loginUrl = ds.jfnLoginUrl || '/login';
    const authenticated = ds.jfnAuthenticated === '1';
    const lockScreenEnabled = ds.lockScreenEnabled !== '0';
    const idleLockSec = parseInt(ds.idleLockSeconds || ds.jfnIdleLockSeconds || '3600', 10) || 3600;
    const maxSessionSec = parseInt(ds.jfnMaxSessionSeconds || '86400', 10) || 86400;
    const loginStartedAtSec = parseInt(ds.jfnLoginStartedAt || '0', 10) || 0;
    const serverNowSec = parseInt(ds.jfnServerNow || '0', 10) || 0;
    const serverClockOffsetMs = serverNowSec > 0 ? serverNowSec * 1000 - Date.now() : 0;

    JfnERP.initNotificationSound();
    JfnERP.init({
      domain: bodyDomain,
      loginUrl,
      authenticated,
      lockScreenEnabled,
      idleLockMs: idleLockSec * 1000,
      maxSessionMs: maxSessionSec * 1000,
      loginStartedAtMs: loginStartedAtSec > 0 ? loginStartedAtSec * 1000 : 0,
      serverClockOffsetMs,
      keepAliveUrl: ds.jfnKeepAliveUrl || ds.jfnHeartbeatUrl || '/auth/session/keep-alive',
      heartbeatUrl: ds.jfnHeartbeatUrl || ds.jfnKeepAliveUrl || '/auth/session/keep-alive',
      lockScreenUrl: ds.jfnLockScreenUrl || '/auth/lock-screen',
      lockSessionUrl: ds.jfnLockSessionUrl || '/auth/lock-screen/lock',
      sessionExpireUrl: ds.jfnSessionExpireUrl || '/auth/session/expire',
    });
  });
})(window, document);