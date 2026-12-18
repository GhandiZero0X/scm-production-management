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
    });
  });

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
  var otpInput = document.getElementById('otpCode');

  var sendBtn = document.getElementById('btnSendOtp');
  var feedbackEl = document.getElementById('otpFeedbackAlert');
  if (!sendBtn || !feedbackEl) return;

  var sendUrl = sendBtn.getAttribute('data-send-otp-url') || '';
  var offlineUrl = sendBtn.getAttribute('data-offline-url') || '';
  var loginUrl = sendBtn.getAttribute('data-login-url') || '';
  var csrfName = sendBtn.getAttribute('data-csrf-name') || 'csrf_test_name';
  var csrfHash = sendBtn.getAttribute('data-csrf-hash') || '';
  var initialCooldown = parseInt(sendBtn.getAttribute('data-initial-cooldown') || '0', 10) || 0;
  var defaultCooldown = parseInt(sendBtn.getAttribute('data-default-cooldown') || '60', 10) || 60;
  var timerId = null;

  function syncCsrfTokens(csrf) {
    if (!csrf || !csrf.hash) return;
    csrfName = csrf.name || csrfName;
    csrfHash = csrf.hash;
    sendBtn.setAttribute('data-csrf-name', csrfName);
    sendBtn.setAttribute('data-csrf-hash', csrfHash);
    document.querySelectorAll('input[name="' + csrfName + '"]').forEach(function (input) {
      input.value = csrfHash;
    });
  }

  function showFeedback(type, message, showOfflineButton) {
    feedbackEl.className = 'auth-alert';
    if (type === 'success') {
      feedbackEl.classList.add('auth-alert-success');
    } else if (type === 'warning') {
      feedbackEl.classList.add('auth-alert-warning');
    } else {
      feedbackEl.classList.add('auth-alert-error');
    }

    feedbackEl.textContent = '';
    var msgNode = document.createElement('div');
    msgNode.textContent = message;
    feedbackEl.appendChild(msgNode);

    if (showOfflineButton && offlineUrl) {
      var wrap = document.createElement('div');
      var link = document.createElement('a');
      link.className = 'auth-switch-offline-btn';
      link.href = offlineUrl;
      link.textContent = 'Beralih ke PIN Sandi (Offline)';
      wrap.appendChild(link);
      feedbackEl.appendChild(wrap);
    }
  }

  function startCountdown(seconds) {
    if (timerId) {
      clearInterval(timerId);
      timerId = null;
    }

    var remaining = parseInt(seconds, 10) || 0;
    if (remaining <= 0) {
      sendBtn.disabled = false;
      sendBtn.textContent = 'Kirim Kode OTP';
      return;
    }

    sendBtn.disabled = true;
    sendBtn.textContent = 'Kirim ulang dalam ' + remaining + ' dtk';

    timerId = setInterval(function () {
      remaining -= 1;
      if (remaining <= 0) {
        clearInterval(timerId);
        timerId = null;
        sendBtn.disabled = false;
        sendBtn.textContent = 'Kirim Ulang Kode OTP';
      } else {
        sendBtn.textContent = 'Kirim ulang dalam ' + remaining + ' dtk';
      }
    }, 1000);
  }

  if (initialCooldown > 0) {
    startCountdown(initialCooldown);
  }

  sendBtn.addEventListener('click', function () {
    if (sendBtn.disabled || !sendUrl) return;

    sendBtn.disabled = true;
    sendBtn.textContent = 'Mengirim kode OTP...';

    var body = encodeURIComponent(csrfName) + '=' + encodeURIComponent(csrfHash);

    fetch(sendUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-CSRF-TOKEN': csrfHash,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: body
    })
      .then(function (response) {
        return response.json().then(function (payload) {
          return { status: response.status, payload: payload };
        });
      })
      .then(function (res) {
        var payload = res.payload || {};
        if (payload.csrf) {
          syncCsrfTokens(payload.csrf);
        }

        if (res.status === 200 && payload.status === 'success' && payload.data && payload.data.sent) {
          showFeedback('success', payload.message || 'Kode OTP telah dikirim ke email Anda.', false);
          startCountdown(payload.data.cooldown_seconds || defaultCooldown);
          if (otpInput) otpInput.focus();
          return;
        }

        if (res.status === 429) {
          var retryAfter = parseInt(payload.retry_after_seconds || defaultCooldown, 10) || defaultCooldown;
          showFeedback('warning', payload.message || ('Mohon tunggu ' + retryAfter + ' detik sebelum meminta kode OTP baru.'), false);
          startCountdown(retryAfter);
          return;
        }

        if (res.status === 503 || payload.smtp_failed) {
          showFeedback(
            'warning',
            payload.message || 'Gagal mengirim kode OTP ke email. Periksa koneksi internet Anda atau gunakan verifikasi PIN Sandi (Offline).',
            true
          );
          sendBtn.disabled = false;
          sendBtn.textContent = 'Coba Kirim Ulang OTP';
          return;
        }

        if (res.status === 401) {
          showFeedback('error', payload.message || 'Sesi verifikasi berakhir. Silakan login kembali.', false);
          if (loginUrl) {
            setTimeout(function () { window.location.href = loginUrl; }, 1200);
          }
          return;
        }

        showFeedback('error', payload.message || 'Gagal memproses permintaan OTP.', true);
        sendBtn.disabled = false;
        sendBtn.textContent = 'Kirim Kode OTP';
      })
      .catch(function () {
        showFeedback(
          'warning',
          'Koneksi jaringan terputus atau gagal menghubungi server. Gunakan verifikasi PIN Sandi (Offline).',
          true
        );
        sendBtn.disabled = false;
        sendBtn.textContent = 'Coba Kirim Ulang OTP';
      });
  });
})();
