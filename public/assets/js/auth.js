document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
  button.addEventListener('click', function () {
    var input = document.getElementById(button.getAttribute('data-toggle-password'));
    if (!input) return;
    input.type = input.type === 'password' ? 'text' : 'password';
    input.focus();
  });
});

document.querySelectorAll('[data-digits]').forEach(function (group) {
  var boxes = Array.prototype.slice.call(group.querySelectorAll('input[maxlength="1"]'));
  var hidden = group.querySelector('[data-digits-value]');

  function sync() {
    if (hidden) hidden.value = boxes.map(function (box) { return box.value; }).join('');
  }

  boxes.forEach(function (box, index) {
    box.addEventListener('input', function () {
      box.value = box.value.replace(/\D/g, '').slice(-1);
      sync();
      if (box.value && index < boxes.length - 1) boxes[index + 1].focus();
    });
    box.addEventListener('keydown', function (event) {
      if (event.key === 'Backspace' && !box.value && index > 0) {
        boxes[index - 1].focus();
        boxes[index - 1].value = '';
        sync();
      }
    });
    box.addEventListener('paste', function (event) {
      event.preventDefault();
      var text = (event.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6);
      text.split('').forEach(function (digit, i) { if (boxes[i]) boxes[i].value = digit; });
      sync();
      var next = boxes[Math.min(text.length, boxes.length - 1)];
      if (next) next.focus();
    });
  });

  var form = group.closest('form');
  if (form) form.addEventListener('submit', sync);
  sync();
});

var copyBtn = document.querySelector('[data-copy-recovery-codes]');
if (copyBtn) {
  copyBtn.addEventListener('click', function () {
    var codes = Array.prototype.slice.call(document.querySelectorAll('#recoveryCodesList code'))
      .map(function (el) { return el.textContent.trim(); })
      .join('\n');
    if (!codes) return;

    var markCopied = function () {
      var label = copyBtn.querySelector('span');
      if (label) label.textContent = 'Berhasil Disalin';
      setTimeout(function () { if (label) label.textContent = 'Salin Semua Kode'; }, 2000);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(codes).then(markCopied).catch(function () { });
    } else {
      var ta = document.createElement('textarea');
      ta.value = codes;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); markCopied(); } catch (e) { }
      document.body.removeChild(ta);
    }
  });
}

var confirmCheckbox = document.querySelector('[data-confirm-recovery-checkbox]');
var continueLinks = document.querySelectorAll('[data-recovery-continue]');
if (confirmCheckbox && continueLinks.length > 0) {
  var toggleContinue = function () {
    var checked = confirmCheckbox.checked;
    continueLinks.forEach(function (link) {
      link.classList.toggle('is-disabled', !checked);
      link.setAttribute('aria-disabled', checked ? 'false' : 'true');
      if (checked) {
        link.removeAttribute('tabindex');
      } else {
        link.setAttribute('tabindex', '-1');
      }
    });
  };
  confirmCheckbox.addEventListener('change', toggleContinue);
  toggleContinue();
}

(function () {
  var shell = document.querySelector('[data-auth-shell]') || document.querySelector('.page-stage') || document.querySelector('.auth-shell');
  var card = document.querySelector('.auth-card');
  var mascot = document.getElementById('mascot') || document.querySelector('.mascot-peeker');
  if (!shell) return;

  function setStillWhileEditing(active) {
    shell.classList.toggle('is-typing', active);
    shell.classList.remove('is-shy');
    if (mascot) {
      mascot.classList.toggle('is-still', active);
      mascot.classList.remove('state-curious', 'state-shy');
      if (active) {
        mascot.classList.remove('state-idle');
      } else if (!mascot.classList.contains('state-hover')) {
        mascot.classList.add('state-idle');
      }
    }
  }

  document.querySelectorAll('.auth-card input').forEach(function (input) {
    input.addEventListener('focus', function () {
      setStillWhileEditing(true);
    });

    input.addEventListener('input', function () {
      setStillWhileEditing(true);
    });

    input.addEventListener('blur', function () {
      setTimeout(function () {
        if (!document.activeElement || !document.activeElement.closest('.auth-card input')) {
          setStillWhileEditing(false);
        }
      }, 60);
    });
  });

  document.querySelectorAll('.auth-card form').forEach(function (form) {
    form.addEventListener('submit', function () {
      shell.classList.remove('is-typing', 'is-shy');
      if (mascot) mascot.classList.remove('is-still');
      shell.classList.add('is-submitting');
      form.setAttribute('aria-busy', 'true');
    });
  });

  var scene = document.querySelector('.login-scene');
  var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  var finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');
  var parallaxFrame = null;

  function resetParallax() {
    shell.style.setProperty('--mascot-x', '0px');
    shell.style.setProperty('--mascot-y', '0px');
  }

  if (scene && !reducedMotion.matches && finePointer.matches) {
    scene.addEventListener('pointermove', function (event) {
      if (shell.classList.contains('is-typing') || shell.classList.contains('is-submitting')) return;
      if (parallaxFrame !== null) return;

      parallaxFrame = window.requestAnimationFrame(function () {
        var rect = scene.getBoundingClientRect();
        var x = ((event.clientX - rect.left) / rect.width - 0.5) * 8;
        var y = ((event.clientY - rect.top) / rect.height - 0.5) * 6;
        shell.style.setProperty('--mascot-x', x.toFixed(2) + 'px');
        shell.style.setProperty('--mascot-y', y.toFixed(2) + 'px');
        parallaxFrame = null;
      });
    });

    scene.addEventListener('pointerleave', resetParallax);
  }

  var errorAlert = document.querySelector('.auth-alert-error');
  if (errorAlert) {
    shell.classList.add('is-error');
    if (card) card.classList.add('is-error');
    setTimeout(function () {
      shell.classList.remove('is-error');
      if (card) card.classList.remove('is-error');
    }, 650);
  }
})();

(function () {
  ['otpCode', 'totpCode'].forEach(function (inputId) {
    var codeInput = document.getElementById(inputId);
    if (codeInput) {
      codeInput.addEventListener('input', function () {
        codeInput.value = codeInput.value.replace(/\D/g, '').slice(0, 6);
      });
      codeInput.addEventListener('paste', function (event) {
        event.preventDefault();
        var pasted = (event.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6);
        codeInput.value = pasted;
      });
    }
  });

  function formatSecondsMmSs(totalSeconds) {
    var s = Math.max(0, Math.floor(totalSeconds));
    var m = String(Math.floor(s / 60)).padStart(2, '0');
    var r = String(s % 60).padStart(2, '0');
    return m + ':' + r;
  }

  function formatElapsedId(ms) {
    return (Math.max(0, ms) / 1000).toFixed(1).replace('.', ',') + ' dtk';
  }

  function syncCsrfTokens(csrf) {
    if (!csrf || !csrf.hash) return;
    var name = csrf.name || 'csrf_test_name';
    var hash = csrf.hash;
    var sendBtn = document.getElementById('btnSendOtp');
    if (sendBtn) {
      sendBtn.setAttribute('data-csrf-name', name);
      sendBtn.setAttribute('data-csrf-hash', hash);
    }
    document.querySelectorAll('input[name="' + name + '"]').forEach(function (input) {
      input.value = hash;
    });
  }

  function showAlert(el, type, message, offlineUrl) {
    if (!el) return;
    el.className = 'auth-alert';
    if (type === 'success') {
      el.classList.add('auth-alert-success');
    } else if (type === 'warning') {
      el.classList.add('auth-alert-warning');
    } else {
      el.classList.add('auth-alert-error');
    }

    el.textContent = '';
    var msgNode = document.createElement('div');
    msgNode.textContent = message;
    el.appendChild(msgNode);

    if (offlineUrl) {
      var wrap = document.createElement('div');
      var link = document.createElement('a');
      link.className = 'auth-switch-offline-btn';
      link.href = offlineUrl;
      link.textContent = 'Beralih ke PIN (Offline)';
      wrap.appendChild(link);
      el.appendChild(wrap);
    }
  }

  function fetchWithProgress(url, options, statusEl, timeoutMs) {
    var effectiveTimeout = timeoutMs || 15000;
    var startMs = Date.now();
    var controller = new AbortController();
    var timeoutId = setTimeout(function () {
      controller.abort();
    }, effectiveTimeout);

    if (statusEl) {
      statusEl.className = 'auth-conn-status';
      statusEl.textContent = 'Menyambungkan ke server... 0,0 dtk';
    }

    var progressId = setInterval(function () {
      if (!statusEl) return;
      statusEl.textContent = 'Menyambungkan ke server... ' + formatElapsedId(Date.now() - startMs);
    }, 100);

    var fetchOpts = Object.assign({}, options || {}, {
      credentials: 'same-origin',
      signal: controller.signal
    });

    return fetch(url, fetchOpts)
      .then(function (response) {
        var contentType = response.headers.get('content-type') || '';
        if (contentType.indexOf('application/json') !== -1) {
          return response.json().then(function (payload) {
            return {
              status: response.status,
              payload: payload || {},
              elapsedMs: Date.now() - startMs
            };
          }).catch(function () {
            return {
              status: response.status,
              payload: {},
              elapsedMs: Date.now() - startMs
            };
          });
        }

        return {
          status: response.status,
          payload: {},
          elapsedMs: Date.now() - startMs
        };
      })
      .finally(function () {
        clearTimeout(timeoutId);
        clearInterval(progressId);
      });
  }

  function bindAjaxVerifyForm(formId, btnId, alertId, statusId, loginUrlFallback) {
    var form = document.getElementById(formId);
    var btn = document.getElementById(btnId);
    var alertEl = document.getElementById(alertId);
    var statusEl = document.getElementById(statusId);
    if (!form || !btn) return;

    var submitting = false;
    var originalText = btn.textContent;
    var loginUrl = form.getAttribute('data-login-url') || loginUrlFallback || '';

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (submitting || btn.disabled) return;

      submitting = true;
      btn.disabled = true;
      btn.textContent = 'Memverifikasi...';
      if (alertEl) alertEl.className = 'auth-alert d-none';

      var formData = new FormData(form);
      var csrfInput = form.querySelector('input[type="hidden"][name^="csrf"]');
      var csrfHash = csrfInput ? csrfInput.value : '';

      fetchWithProgress(form.action, {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrfHash
        },
        body: formData
      }, statusEl, 15000)
        .then(function (res) {
          var payload = res.payload || {};
          if (payload.csrf) {
            syncCsrfTokens(payload.csrf);
          }

          if (res.status === 200 && payload.status === 'success') {
            if (statusEl) {
              statusEl.className = 'auth-conn-status is-done';
              statusEl.textContent = 'Terverifikasi dalam ' + formatElapsedId(res.elapsedMs) + '. Mengalihkan...';
            }
            window.location.href = payload.redirect_url || '/';
            return;
          }

          if (res.status === 401 && payload.redirect_url) {
            showAlert(alertEl, 'error', payload.message || 'Sesi verifikasi berakhir. Silakan login kembali.');
            setTimeout(function () { window.location.href = payload.redirect_url; }, 1200);
            return;
          }

          if (res.status === 401 && loginUrl) {
            showAlert(alertEl, 'error', payload.message || 'Sesi verifikasi berakhir. Silakan login kembali.');
            setTimeout(function () { window.location.href = loginUrl; }, 1200);
            return;
          }

          var fallbackMsg = res.status >= 500
            ? 'Server sedang mengalami kendala. Silakan coba kembali beberapa saat lagi.'
            : 'Kode tidak valid atau sudah kedaluwarsa. Silakan periksa kembali.';
          showAlert(alertEl, 'error', payload.message || fallbackMsg);
          if (statusEl) {
            statusEl.className = 'auth-conn-status';
            statusEl.textContent = 'Selesai dalam ' + formatElapsedId(res.elapsedMs) + '.';
          }
          submitting = false;
          btn.disabled = false;
          btn.textContent = originalText;
        })
        .catch(function (err) {
          var isTimeout = err && err.name === 'AbortError';
          showAlert(
            alertEl,
            'warning',
            isTimeout
              ? 'Koneksi ke server melebihi batas waktu (15 detik). Silakan coba lagi atau periksa jaringan Anda.'
              : 'Koneksi ke server terputus. Silakan periksa jaringan Anda dan coba kembali.'
          );
          if (statusEl) statusEl.className = 'auth-conn-status d-none';
          submitting = false;
          btn.disabled = false;
          btn.textContent = originalText;
        });
    });
  }

  // ---- TOTP 30s server-synced countdown & 60s cycle timer ----
  var totpBox = document.getElementById('totpPeriodBox');
  if (totpBox) {
    var totpRemEl = document.getElementById('totpPeriodRemaining');
    var totpBarEl = document.getElementById('totpPeriodBar');
    var totpCycleEl = document.getElementById('totpCycleRemaining');
    var totpVerifyBtn = document.getElementById('btnVerifyTotp');
    var totpAlertEl = document.getElementById('totpFeedbackAlert');

    var tServerNow = parseInt(totpBox.getAttribute('data-server-now') || '0', 10) || Math.floor(Date.now() / 1000);
    var tPeriod = Math.max(1, parseInt(totpBox.getAttribute('data-period') || '30', 10) || 30);
    var tCycleExp = parseInt(totpBox.getAttribute('data-cycle-expires-at') || '0', 10) || 0;
    var tOffsetMs = tServerNow * 1000 - Date.now();

    var tickTotp = function () {
      var nowSec = Math.floor((Date.now() + tOffsetMs) / 1000);
      var remPeriod = tPeriod - (nowSec % tPeriod);
      if (totpRemEl) totpRemEl.textContent = String(remPeriod).padStart(2, '0') + ' dtk';
      if (totpBarEl) totpBarEl.style.width = Math.round((remPeriod / tPeriod) * 100) + '%';

      if (tCycleExp > 0 && totpCycleEl) {
        var remCycle = tCycleExp - nowSec;
        if (remCycle <= 0) {
          totpBox.classList.add('is-expired');
          totpCycleEl.textContent = 'Siklus 00:00';
          if (totpVerifyBtn) totpVerifyBtn.disabled = true;
          showAlert(totpAlertEl, 'warning', 'Siklus verifikasi Authenticator (60 detik) telah habis. Muat ulang halaman ini untuk melanjutkan.');
        } else {
          totpCycleEl.textContent = 'Siklus ' + formatSecondsMmSs(remCycle);
        }
      }
    };

    tickTotp();
    setInterval(tickTotp, 1000);
    bindAjaxVerifyForm('formVerifyTotp', 'btnVerifyTotp', 'totpFeedbackAlert', 'totpConnStatus');
  }

  // ---- Email OTP send + separate validity countdown (01:00 -> 00:00) + verify ----
  var otpInput = document.getElementById('otpCode');
  var sendBtn = document.getElementById('btnSendOtp');
  var feedbackEl = document.getElementById('otpFeedbackAlert');
  var connStatusEl = document.getElementById('otpConnStatus');
  var validityBox = document.getElementById('otpValidityBox');
  var validityLabel = document.getElementById('otpValidityLabel');
  var validityTimerEl = document.getElementById('otpValidityTimer');
  var verifyOtpBtn = document.getElementById('btnVerifyOtp');

  if (!sendBtn || !feedbackEl) return;

  var sendUrl = sendBtn.getAttribute('data-send-otp-url') || '';
  var offlineUrl = sendBtn.getAttribute('data-offline-url') || '';
  var loginUrl = sendBtn.getAttribute('data-login-url') || '';
  var csrfName = sendBtn.getAttribute('data-csrf-name') || 'csrf_test_name';
  var csrfHash = sendBtn.getAttribute('data-csrf-hash') || '';
  var initialCooldown = parseInt(sendBtn.getAttribute('data-initial-cooldown') || '0', 10) || 0;
  var defaultCooldown = parseInt(sendBtn.getAttribute('data-default-cooldown') || '60', 10) || 60;
  var cooldownTimerId = null;
  var validityTimerId = null;
  var isSendingOtp = false;

  function stopValidityTimer() {
    if (validityTimerId) {
      clearInterval(validityTimerId);
      validityTimerId = null;
    }
  }

  function startValidityCountdown(serverNowUnix, expiresAtIso, fallbackSeconds) {
    stopValidityTimer();
    if (!validityBox || !validityTimerEl) return;

    var offsetMs = (parseInt(serverNowUnix, 10) || Math.floor(Date.now() / 1000)) * 1000 - Date.now();
    var targetMs = expiresAtIso ? Date.parse(expiresAtIso) : NaN;
    if (Number.isNaN(targetMs)) {
      var secs = Math.min(60, Math.max(1, parseInt(fallbackSeconds, 10) || 60));
      targetMs = Date.now() + offsetMs + secs * 1000;
    }

    validityBox.className = 'auth-otp-timer mb-3';
    if (validityLabel) validityLabel.textContent = 'Sisa masa berlaku kode OTP';
    if (verifyOtpBtn) verifyOtpBtn.disabled = false;

    var tickValidity = function () {
      var remainingSec = Math.ceil((targetMs - (Date.now() + offsetMs)) / 1000);
      if (remainingSec <= 0) {
        stopValidityTimer();
        validityTimerEl.textContent = '00:00';
        validityBox.classList.add('is-expired');
        if (validityLabel) {
          validityLabel.textContent = 'Kode OTP telah kedaluwarsa (batas 1 menit). Silakan kirim ulang kode.';
        }
        if (verifyOtpBtn) verifyOtpBtn.disabled = true;
        return;
      }
      validityTimerEl.textContent = formatSecondsMmSs(remainingSec);
    };

    tickValidity();
    validityTimerId = setInterval(tickValidity, 1000);
  }

  function startCooldownCountdown(seconds) {
    if (cooldownTimerId) {
      clearInterval(cooldownTimerId);
      cooldownTimerId = null;
    }

    var remaining = parseInt(seconds, 10) || 0;
    if (remaining <= 0) {
      sendBtn.disabled = false;
      sendBtn.textContent = 'Kirim Kode OTP';
      return;
    }

    sendBtn.disabled = true;
    sendBtn.textContent = 'Kirim ulang dalam ' + remaining + ' dtk';

    cooldownTimerId = setInterval(function () {
      remaining -= 1;
      if (remaining <= 0) {
        clearInterval(cooldownTimerId);
        cooldownTimerId = null;
        sendBtn.disabled = false;
        sendBtn.textContent = 'Kirim Ulang Kode OTP';
      } else {
        sendBtn.textContent = 'Kirim ulang dalam ' + remaining + ' dtk';
      }
    }, 1000);
  }

  if (initialCooldown > 0) {
    startCooldownCountdown(initialCooldown);
  }

  if (validityBox) {
    var initExpiresAt = validityBox.getAttribute('data-expires-at') || '';
    var initServerNow = validityBox.getAttribute('data-server-now') || '';
    var initTtl = validityBox.getAttribute('data-ttl-seconds') || '60';
    if (initExpiresAt) {
      startValidityCountdown(initServerNow, initExpiresAt, initTtl);
    }
  }

  sendBtn.addEventListener('click', function () {
    if (isSendingOtp || sendBtn.disabled || !sendUrl) return;

    isSendingOtp = true;
    sendBtn.disabled = true;
    sendBtn.textContent = 'Mengirim kode OTP...';
    csrfName = sendBtn.getAttribute('data-csrf-name') || csrfName;
    csrfHash = sendBtn.getAttribute('data-csrf-hash') || csrfHash;

    var body = encodeURIComponent(csrfName) + '=' + encodeURIComponent(csrfHash);

    fetchWithProgress(sendUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-TOKEN': csrfHash,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: body
    }, connStatusEl, 15000)
      .then(function (res) {
        var payload = res.payload || {};
        if (payload.csrf) {
          syncCsrfTokens(payload.csrf);
          csrfName = payload.csrf.name || csrfName;
          csrfHash = payload.csrf.hash || csrfHash;
        }

        if (res.status === 200 && payload.status === 'success' && payload.data && payload.data.sent) {
          showAlert(feedbackEl, 'success', payload.message || 'Kode OTP telah dikirim ke email Anda.');
          if (connStatusEl) {
            connStatusEl.className = 'auth-conn-status is-done';
            connStatusEl.textContent = 'Terkirim dalam ' + formatElapsedId(res.elapsedMs) + '.';
          }
          startCooldownCountdown(payload.cooldown_seconds || payload.data.cooldown_seconds || defaultCooldown);
          startValidityCountdown(
            payload.server_now_unix || payload.data.server_now_unix,
            payload.expires_at || payload.data.expires_at,
            payload.expires_in_seconds || payload.data.expires_in_seconds || 60
          );
          if (otpInput) otpInput.focus();
          return;
        }

        if (res.status === 429) {
          var retryAfter = parseInt(payload.retry_after_seconds || defaultCooldown, 10) || defaultCooldown;
          showAlert(feedbackEl, 'warning', payload.message || ('Mohon tunggu ' + retryAfter + ' detik sebelum meminta kode OTP baru.'));
          if (connStatusEl) connStatusEl.className = 'auth-conn-status d-none';
          startCooldownCountdown(retryAfter);
          return;
        }

        if (res.status === 503 || payload.smtp_failed) {
          showAlert(
            feedbackEl,
            'warning',
            payload.message || 'Gagal mengirim kode OTP ke email. Periksa koneksi internet Anda atau gunakan verifikasi PIN (Offline).',
            offlineUrl
          );
          if (connStatusEl) {
            connStatusEl.className = 'auth-conn-status';
            connStatusEl.textContent = 'Gagal terhubung (' + formatElapsedId(res.elapsedMs) + ').';
          }
          sendBtn.disabled = false;
          sendBtn.textContent = 'Coba Kirim Ulang OTP';
          return;
        }

        if (res.status === 401) {
          showAlert(feedbackEl, 'error', payload.message || 'Sesi verifikasi berakhir. Silakan login kembali.');
          if (connStatusEl) connStatusEl.className = 'auth-conn-status d-none';
          if (loginUrl) {
            setTimeout(function () { window.location.href = loginUrl; }, 1200);
          }
          return;
        }

        showAlert(feedbackEl, 'error', payload.message || 'Gagal memproses permintaan OTP.', offlineUrl);
        if (connStatusEl) connStatusEl.className = 'auth-conn-status d-none';
        sendBtn.disabled = false;
        sendBtn.textContent = 'Kirim Kode OTP';
      })
      .catch(function (err) {
        var isTimeout = err && err.name === 'AbortError';
        showAlert(
          feedbackEl,
          'warning',
          isTimeout
            ? 'Koneksi ke server melebihi batas waktu (15 detik). Gunakan verifikasi PIN (Offline) atau coba kirim ulang.'
            : 'Koneksi jaringan terputus atau gagal menghubungi server. Gunakan verifikasi PIN (Offline).',
          offlineUrl
        );
        if (connStatusEl) connStatusEl.className = 'auth-conn-status d-none';
        sendBtn.disabled = false;
        sendBtn.textContent = 'Coba Kirim Ulang OTP';
      })
      .finally(function () {
        isSendingOtp = false;
      });
  });

  bindAjaxVerifyForm('formVerifyEmailOtp', 'btnVerifyOtp', 'otpFeedbackAlert', 'otpConnStatus', loginUrl);
})();
