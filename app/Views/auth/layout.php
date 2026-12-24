<?php
$authRoleCode     = strtolower(trim((string) (session()->get('role_code') ?? '')));
$outdoorRoles     = ['production', 'warehouse', 'qc_inspector', 'logistics'];
$roleDefaultTheme = in_array($authRoleCode, $outdoorRoles, true) ? 'outdoor' : 'light';
$cookieTheme      = strtolower(trim((string) ($_COOKIE['scm_ui_theme'] ?? '')));
$initialTheme     = in_array($cookieTheme, ['light', 'outdoor', 'dark'], true) ? $cookieTheme : $roleDefaultTheme;
$initialBsTheme   = $initialTheme === 'dark' ? 'dark' : 'light';
$activeUiLocale   = ui_locale();
$activeHtmlLang   = ui_html_lang();
?>
<!DOCTYPE html>
<html lang="<?= esc($activeHtmlLang, 'attr') ?>" data-ui-locale="<?= esc($activeUiLocale, 'attr') ?>" data-theme="<?= esc($initialTheme, 'attr') ?>" data-bs-theme="<?= esc($initialBsTheme, 'attr') ?>" data-role-default-theme="<?= esc($roleDefaultTheme, 'attr') ?>">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <script>
    (function () {
      var VALID = { light: true, outdoor: true, dark: true };
      var KEY = 'scm_ui_theme';
      var roleDefault = <?= json_encode($roleDefaultTheme, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
      var readCookie = function (name) {
        try {
          var match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
          return match ? decodeURIComponent(match[1]) : '';
        } catch (e) { return ''; }
      };
      var stored = '';
      try { stored = window.localStorage.getItem(KEY) || ''; } catch (e) {}
      var fromCookie = readCookie(KEY);
      var chosen = VALID[stored] ? stored : (VALID[fromCookie] ? fromCookie : roleDefault);
      if (!VALID[chosen]) chosen = 'light';
      var root = document.documentElement;
      root.setAttribute('data-theme', chosen);
      root.setAttribute('data-bs-theme', chosen === 'dark' ? 'dark' : 'light');
      if (VALID[stored] && fromCookie !== stored) {
        try { document.cookie = KEY + '=' + encodeURIComponent(stored) + '; path=/; max-age=31536000; SameSite=Lax'; } catch (e) {}
      } else if (!VALID[stored] && VALID[fromCookie]) {
        try { window.localStorage.setItem(KEY, fromCookie); } catch (e) {}
      }
    })();
  </script>
  <meta name="csrf-token" content="<?= esc(csrf_token()) ?>">
  <meta name="csrf-hash" content="<?= esc(csrf_hash()) ?>">
  <title><?= esc($title ?? lang('Auth.meta.login_title')) ?></title>
  <link rel="icon" type="image/png" href="<?= base_url('assets/img/maskot.png') ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= base_url('assets/css/auth.css') . '?v=' . (is_file(FCPATH . 'assets/css/auth.css') ? substr(md5_file(FCPATH . 'assets/css/auth.css'), 0, 12) : '1') ?>" rel="stylesheet">
</head>

<body>
  <!-- Subtle Floating Organic Potato & Chip Silhouettes -->
  <div class="bg-silhouettes" aria-hidden="true">
    <svg class="silhouette sil-1" viewBox="0 0 200 200">
      <path d="M46,-62C61,-50,74,-34,79,-16C84,2,81,22,71,39C61,56,44,70,24,75C4,80,-18,76,-37,65C-56,54,-72,36,-76,15C-80,-6,-72,-30,-57,-46C-42,-62,-21,-70,-1,-69C19,-68,31,-74,46,-62Z" transform="translate(100 100)" />
    </svg>
    <svg class="silhouette sil-2" viewBox="0 0 200 200">
      <path d="M52,-65C66,-51,76,-32,79,-12C82,8,78,29,66,46C54,63,34,76,13,79C-8,82,-30,75,-47,61C-64,47,-76,26,-78,4C-80,-18,-72,-41,-56,-56C-40,-71,-16,-78,4,-83C24,-88,38,-79,52,-65Z" transform="translate(100 100)" />
    </svg>
    <svg class="silhouette sil-3" viewBox="0 0 120 120">
      <rect x="22" y="14" width="76" height="92" rx="38" transform="rotate(24 60 60)" />
    </svg>
    <svg class="silhouette sil-4" viewBox="0 0 120 120">
      <rect x="20" y="18" width="80" height="84" rx="40" transform="rotate(-18 60 60)" />
    </svg>
  </div>

  <main class="page-stage" data-auth-shell>
    <div class="login-scene">
      <!-- Peeking Mascot (Behind Card) -->
      <div id="mascot" class="mascot-peeker state-idle" aria-hidden="true">
        <img src="<?= base_url('assets/img/maskot.png') . '?v=' . (@filemtime(FCPATH . 'assets/img/maskot.png') ?: '1') ?>" alt="">
      </div>

      <!-- Clean White Auth Card -->
      <section class="auth-card">
        <div class="brand-header">
          <img class="auth-logo" src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo Snack Kentang">
          <div>
            <div class="brand-title"><?= esc(lang('Common.app.company')) ?></div>
            <div class="brand-sub"><?= esc(lang('Common.app.system_title')) ?></div>
          </div>
        </div>

        <?= $this->renderSection('content') ?>

        <div class="card-footer">
          &copy; <?= date('Y') ?> PT Jatim Food Nusantara &bull; Snack Kentang
        </div>
      </section>
    </div>
  </main>

  <script src="<?= base_url('assets/js/auth.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/auth.js') ?: '1') ?>"></script>
</body>

</html>