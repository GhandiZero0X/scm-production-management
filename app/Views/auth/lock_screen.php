<?= $this->extend('auth/layout') ?>
<?= $this->section('content') ?>
<?php
$fullName          = (string) ($fullName ?? '');
$username          = (string) ($username ?? '');
$roleName          = (string) ($roleName ?? '');
$idleDurationLabel = (string) ($idleDurationLabel ?? '1 jam');
$unlockUrl         = (string) ($unlockUrl ?? site_url('auth/lock-screen/unlock'));
$logoutUrl         = (string) ($logoutUrl ?? site_url('logout'));
$words             = preg_split('/\s+/', trim($fullName !== '' ? $fullName : ($username !== '' ? $username : 'JF'))) ?: ['JF'];
$initials          = mb_strtoupper(
    mb_substr($words[0], 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : mb_substr($words[0], 1, 1))
);
?>
<style>
  .lock-user-card {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border: 1px solid var(--border-color, #CBD5E1);
    border-radius: 6px;
    background: var(--bg-surface-alt, #F1F5F9);
    margin-bottom: 16px;
  }
  .lock-user-avatar {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: linear-gradient(135deg, #f9b115, #e07a15);
    color: #ffffff;
    font-weight: 800;
    font-size: 0.95rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  .lock-user-name {
    font-weight: 700;
    font-size: 0.98rem;
    color: var(--text-primary, #0F172A);
    line-height: 1.25;
  }
  .lock-user-meta {
    font-size: 0.84rem;
    color: var(--text-secondary, #334155);
    margin-top: 2px;
  }
  .lock-secondary-btn {
    width: 100%;
    min-height: 44px;
    border: 1px solid var(--input-border, #94A3B8);
    border-radius: 4px;
    background: var(--bg-surface, #FFFFFF);
    color: var(--text-primary, #0F172A);
    font: inherit;
    font-weight: 700;
    font-size: 0.94rem;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: background-color 140ms ease, border-color 140ms ease, color 140ms ease;
  }
  .lock-secondary-btn:hover {
    background: var(--bg-surface-alt, #F1F5F9);
    border-color: var(--accent-primary, #E07A15);
    color: var(--text-primary, #0F172A);
  }
</style>

<div class="auth-pill"><i class="bi bi-lock-fill me-1" aria-hidden="true"></i> <?= esc(lang('Auth.lock_screen.pill')) ?></div>
<h1><?= esc(lang('Auth.lock_screen.heading')) ?></h1>
<p class="auth-subtitle">
  <?= esc(lang('Auth.lock_screen.subtitle', ['duration' => $idleDurationLabel])) ?>
</p>

<div class="lock-user-card">
  <span class="lock-user-avatar" aria-hidden="true"><?= esc($initials) ?></span>
  <div class="min-w-0">
    <div class="lock-user-name text-truncate"><?= esc($fullName !== '' ? $fullName : $username) ?></div>
    <div class="lock-user-meta text-truncate">
      @<?= esc($username) ?><?= $roleName !== '' ? ' &bull; ' . esc($roleName) : '' ?>
    </div>
  </div>
</div>

<div id="lockErrorAlert" class="auth-alert auth-alert-error<?= empty($error) ? ' d-none' : '' ?>" role="alert" aria-live="polite"><?= esc($error ?? '') ?></div>

<form id="formUnlockScreen" method="post" action="<?= esc($unlockUrl) ?>" autocomplete="off">
  <?= csrf_field() ?>
  <label><?= esc(lang('Auth.lock_screen.pin_label')) ?></label>
  <div class="auth-digits-wrap">
    <div class="auth-digits" data-digits aria-label="<?= esc(lang('Auth.lock_screen.pin_label'), 'attr') ?>">
      <input type="hidden" id="unlockPinValue" name="pin" data-digits-value>
      <?php for ($i = 1; $i <= 6; $i++): ?>
        <input
          type="password"
          inputmode="numeric"
          pattern="[0-9]*"
          maxlength="1"
          autocomplete="one-time-code"
          aria-label="<?= esc(lang('Auth.lock_screen.pin_digit_aria', ['num' => $i]), 'attr') ?>"
          <?= $i === 1 ? 'autofocus' : '' ?>
        >
      <?php endfor ?>
    </div>
    <button type="button" class="auth-digits-eye" data-toggle-digits aria-pressed="false" aria-label="<?= esc(lang('Auth.lock_screen.toggle_pin_aria'), 'attr') ?>">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
    </button>
  </div>

  <button id="btnUnlockScreen" class="auth-primary" type="submit"><?= esc(lang('Auth.lock_screen.unlock_btn')) ?></button>
</form>

<form id="formLockLogout" method="post" action="<?= esc($logoutUrl) ?>" class="mt-3">
  <?= csrf_field() ?>
  <button type="submit" class="lock-secondary-btn">
    <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
    <span><?= esc(lang('Auth.lock_screen.logout_switch_btn')) ?></span>
  </button>
</form>

<script>
(function () {
  var form = document.getElementById('formUnlockScreen');
  var logoutForm = document.getElementById('formLockLogout');
  var btn = document.getElementById('btnUnlockScreen');
  var hiddenPin = document.getElementById('unlockPinValue');
  var alertEl = document.getElementById('lockErrorAlert');
  var card = document.querySelector('.auth-card');
  if (!form || !btn || !hiddenPin) return;

  var boxes = Array.prototype.slice.call(form.querySelectorAll('.auth-digits input[maxlength="1"]'));

  function syncPin() {
    hiddenPin.value = boxes.map(function (b) { return b.value; }).join('');
  }

  function clearPinAndFocus() {
    boxes.forEach(function (b) { b.value = ''; });
    hiddenPin.value = '';
    if (boxes[0]) boxes[0].focus();
  }

  function syncCsrf(csrfData, headerToken) {
    var name = '<?= esc(csrf_token(), 'js') ?>';
    var hash = '';
    if (typeof csrfData === 'string' && csrfData) {
      hash = csrfData;
    } else if (csrfData && typeof csrfData === 'object') {
      if (csrfData.name) name = csrfData.name;
      hash = csrfData.hash || csrfData.token || '';
    }
    if (!hash && headerToken) hash = headerToken;
    if (!hash) return;

    var metaHash = document.querySelector('meta[name="csrf-hash"]');
    if (metaHash) metaHash.setAttribute('content', hash);

    [form, logoutForm].forEach(function (targetForm) {
      if (!targetForm) return;
      targetForm.querySelectorAll('input[name="' + name + '"], input[type="hidden"][name^="csrf"]').forEach(function (inp) {
        inp.value = hash;
      });
    });

    try {
      window.localStorage.setItem('jfn_csrf_hash', hash);
    } catch (_) {}
  }

  function showError(msg) {
    if (!alertEl) return;
    alertEl.textContent = msg;
    alertEl.classList.remove('d-none');
    if (card) {
      card.classList.remove('is-error');
      void card.offsetWidth;
      card.classList.add('is-error');
      window.setTimeout(function () { card.classList.remove('is-error'); }, 500);
    }
  }

  var submitting = false;
  var originalText = btn.textContent;

  function submitUnlock() {
    if (submitting) return;
    syncPin();

    if (!/^\d{6}$/.test(hiddenPin.value)) {
      showError(<?= json_encode(lang('Auth.lock_screen.pin_6_digits_err'), JSON_UNESCAPED_UNICODE) ?>);
      var firstEmpty = boxes.find(function (b) { return !b.value; }) || boxes[0];
      if (firstEmpty) firstEmpty.focus();
      return;
    }

    submitting = true;
    btn.disabled = true;
    btn.textContent = <?= json_encode(lang('Auth.lock_screen.verifying'), JSON_UNESCAPED_UNICODE) ?>;
    if (alertEl) alertEl.classList.add('d-none');

    var csrfInput = form.querySelector('input[type="hidden"][name^="csrf"]');
    var csrfMeta = document.querySelector('meta[name="csrf-hash"]');
    var csrfHash = (csrfInput && csrfInput.value) || (csrfMeta && csrfMeta.content) || '';
    var formData = new FormData(form);

    fetch(form.action, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrfHash
      },
      body: formData
    })
      .then(function (res) {
        var headerCsrf = res.headers.get('X-CSRF-TOKEN') || '';
        return res.json().catch(function () { return {}; }).then(function (payload) {
          syncCsrf(payload.csrf || payload.csrf_hash || payload.csrf_token, headerCsrf);
          return { ok: res.ok, status: res.status, payload: payload || {} };
        });
      })
      .then(function (res) {
        var payload = res.payload;
        if (res.ok && payload.status === 'success' && payload.redirect_url) {
          try {
            window.localStorage.setItem('jfn_last_activity_ms', String(Date.now()));
          } catch (_) {}
          window.location.replace(payload.redirect_url);
          return;
        }

        if (res.status === 401 && payload.redirect_url) {
          showError(payload.message || <?= json_encode(lang('Auth.lock_screen.session_ended'), JSON_UNESCAPED_UNICODE) ?>);
          window.setTimeout(function () {
            window.location.replace(payload.redirect_url);
          }, 900);
          return;
        }

        showError(payload.message || <?= json_encode(lang('Auth.lock_screen.wrong_pin'), JSON_UNESCAPED_UNICODE) ?>);
        clearPinAndFocus();
      })
      .catch(function () {
        showError(<?= json_encode(lang('Auth.lock_screen.network_error'), JSON_UNESCAPED_UNICODE) ?>);
      })
      .finally(function () {
        submitting = false;
        btn.disabled = false;
        btn.textContent = originalText;
      });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    submitUnlock();
  });

  // Auto-submit saat digit ke-6 terisi agar buka kunci lebih cepat
  boxes.forEach(function (box, index) {
    box.addEventListener('input', function () {
      window.setTimeout(function () {
        syncPin();
        if (index === boxes.length - 1 && /^\d{6}$/.test(hiddenPin.value)) {
          submitUnlock();
        }
      }, 0);
    });
    box.addEventListener('paste', function () {
      window.setTimeout(function () {
        syncPin();
        if (/^\d{6}$/.test(hiddenPin.value)) {
          submitUnlock();
        }
      }, 0);
    });
  });
})();
</script>
<?= $this->endSection() ?>
