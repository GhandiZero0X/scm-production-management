<?php
$sess = session();
$currentRoleCode    = strtolower(trim((string) ($sess->get('role_code') ?? '')));
$outdoorRoles       = ['production', 'warehouse', 'qc_inspector', 'logistics'];
$roleDefaultTheme   = in_array($currentRoleCode, $outdoorRoles, true) ? 'outdoor' : 'light';
$cookieTheme        = strtolower(trim((string) ($_COOKIE['scm_ui_theme'] ?? '')));
$initialTheme       = in_array($cookieTheme, ['light', 'outdoor', 'dark'], true) ? $cookieTheme : $roleDefaultTheme;
$initialBsTheme     = $initialTheme === 'dark' ? 'dark' : 'light';
$activeUiLocale     = ui_locale();
$activeHtmlLang     = ui_html_lang();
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

  <!-- CodeIgniter 4 CSRF Meta Tags -->
  <meta name="csrf-token" content="<?= esc(csrf_token()) ?>">
  <meta name="csrf-hash" content="<?= esc(csrf_hash()) ?>">

  <?php
  $resolvedTitle = $title
      ?? (isset($pageTitle) && $pageTitle !== ''
          ? $pageTitle . ' — ' . lang('Common.app.company')
          : lang('Common.app.default_title'));
  ?>
  <title><?= esc($resolvedTitle) ?></title>
  <link rel="icon" type="image/png" href="<?= base_url('assets/img/maskot.png') ?>">
  <link rel="apple-touch-icon" href="<?= base_url('assets/img/maskot.png') ?>">

  <!-- Fonts: Plus Jakarta Sans + Spline Sans Mono -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Spline+Sans+Mono:wght@500;600&display=swap" rel="stylesheet">

  <!-- Bootstrap 5.3.9 CSS & Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

  <!-- Global Stylesheet Kolaborasi D1–D4 -->
  <link href="<?= base_url('assets/css/main.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/main.css') ?: '1') ?>" rel="stylesheet">
  <link href="<?= base_url('assets/css/admin.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/admin.css') ?: '1') ?>" rel="stylesheet">

  <?= $this->renderSection('styles') ?>
</head>

<?php
$isAuthenticated = (int) ($sess->get('user_id') ?? 0) > 0
    && $sess->get('is_logged_in') === true
    && $sess->get('mfa_verified') === true;
$authSvc = \Config\Services::authService();
$idleLockSeconds    = $authSvc->getIdleLockSeconds();
$maxSessionSeconds  = $authSvc->getSessionMaxLifetimeSeconds();
$loginStartedAt     = (int) ($sess->get('login_started_at') ?? time());
$lockScreenEnabled  = $sess->get('lock_screen_enabled') !== false;
$serverNowUnix      = time();
$currentUserId      = (int) ($sess->get('user_id') ?? 0);
$isWarehouseUser    = $isAuthenticated && $currentRoleCode === 'warehouse';
$d2PollInterval     = max(3, (int) (env('D2_NOTIF_POLL_INTERVAL_SECONDS', 10) ?: 10));
$d2PopupDuration    = max(3, (int) (env('D2_NOTIF_POPUP_DURATION_SECONDS', 15) ?: 15));
$isProductionUser   = $isAuthenticated && in_array($currentRoleCode, ['ppic_manager', 'production'], true);
$d3PollInterval     = max(3, (int) (env('NOTIF_POLL_INTERVAL_SECONDS', 10) ?: 10));
$d3PopupDuration    = max(3, (int) (env('NOTIF_POPUP_DURATION_SECONDS', 15) ?: 15));
$isNotifRole        = $isAuthenticated && in_array($currentRoleCode, ['warehouse', 'logistics', 'qc_inspector', 'sales', 'manager_sales', 'manajemen', 'production', 'ppic_manager'], true);
$notifPollInterval  = max(3, (int) (env('NOTIF_POLL_INTERVAL_SECONDS', env('D2_NOTIF_POLL_INTERVAL_SECONDS', 10)) ?: 10));
$notifPopupDuration = max(3, (int) (env('NOTIF_POPUP_DURATION_SECONDS', env('D2_NOTIF_POPUP_DURATION_SECONDS', 15)) ?: 15));
$initialSidebarBadges = [];
if ($isAuthenticated && $currentRoleCode !== '') {
    try {
        $initialSidebarBadges = (new \Modules\Core\Services\LiveSyncService())->getSidebarBadges($currentRoleCode);
    } catch (\Throwable) {
        $initialSidebarBadges = [];
    }
}
?>
<body
  data-jfn-domain="<?= esc($domainCode ?? 'SYS') ?>"
  data-role-code="<?= esc($currentRoleCode, 'attr') ?>"
  data-jfn-login-url="<?= esc(site_url('login')) ?>"
  data-jfn-authenticated="<?= $isAuthenticated ? '1' : '0' ?>"
  data-lock-screen-enabled="<?= $lockScreenEnabled ? '1' : '0' ?>"
  data-idle-lock-seconds="<?= esc((string) $idleLockSeconds, 'attr') ?>"
  data-jfn-idle-lock-seconds="<?= esc((string) $idleLockSeconds, 'attr') ?>"
  data-jfn-max-session-seconds="<?= esc((string) $maxSessionSeconds, 'attr') ?>"
  data-jfn-login-started-at="<?= esc((string) $loginStartedAt, 'attr') ?>"
  data-jfn-server-now="<?= esc((string) $serverNowUnix, 'attr') ?>"
  data-jfn-keep-alive-url="<?= esc(site_url('auth/session/keep-alive'), 'attr') ?>"
  data-jfn-heartbeat-url="<?= esc(site_url('auth/session/keep-alive'), 'attr') ?>"
  data-jfn-lock-screen-url="<?= esc(site_url('auth/lock-screen'), 'attr') ?>"
  data-jfn-lock-session-url="<?= esc(site_url('auth/lock-screen/lock'), 'attr') ?>"
  data-jfn-session-expire-url="<?= esc(site_url('auth/session/expire'), 'attr') ?>"
  data-notif-sound-url="<?= esc(base_url('assets/notif/notifikasi.mp3'), 'attr') ?>"
  <?php if ($isNotifRole): ?>
  data-notif-poll-url="<?= esc(site_url('notifications/poll'), 'attr') ?>"
  data-notif-role="<?= esc($currentRoleCode, 'attr') ?>"
  data-notif-user-id="<?= esc((string) $currentUserId, 'attr') ?>"
  data-notif-interval-seconds="<?= esc((string) $notifPollInterval, 'attr') ?>"
  data-notif-popup-duration-seconds="<?= esc((string) $notifPopupDuration, 'attr') ?>"
  <?php endif; ?>
  <?php if ($isProductionUser): ?>
  data-d3-notif-poll-url="<?= esc(site_url('production/notifications/poll'), 'attr') ?>"
  data-d3-notif-poll-interval="<?= esc((string) $d3PollInterval, 'attr') ?>"
  data-d3-notif-popup-duration="<?= esc((string) $d3PopupDuration, 'attr') ?>"
  <?php endif; ?>
>
  <script>
    try {
      if (window.innerWidth >= 992 && localStorage.getItem('jfn_sidebar_collapsed') === '1') {
        document.body.classList.add('jfn-sidebar-collapsed');
      }
    } catch (e) {}
  </script>
  <div class="jfn-shell">
    <!-- Backdrop Mobile Drawer -->
    <div class="jfn-sidebar-backdrop"></div>

    <!-- SIDEBAR GLOBAL (LOGO + IKON SVG + RBAC 9 AKTOR) -->
    <?= view('layouts/partials/sidebar', [
        'domainCode'    => $domainCode ?? 'SYS',
        'activeMenu'    => $activeMenu ?? '',
        'roleCode'      => $currentRoleCode !== '' ? $currentRoleCode : null,
        'badges'        => $badges ?? [],
        'sidebarBadges' => $initialSidebarBadges,
        'dashboardUrl'  => $dashboardUrl ?? null,
    ]) ?>

    <!-- TOP HEADER BAR GLOBAL -->
    <?= $this->include('layouts/partials/topbar') ?>

    <!-- MAIN WORKSPACE -->
    <div class="jfn-main-wrap">
      <main class="jfn-main">
        <?php $pageContent = trim((string) $this->renderSection('content')); ?>

        <?php if ($pageContent !== ''): ?>
          <?= $pageContent ?>
          <footer class="jfn-caption pt-3 border-top mt-2">
            <?= esc(lang('Common.app.footer')) ?>
          </footer>
        <?php else: ?>
          <!-- ===============================================================
               UI STYLE GUIDE & COMPONENT SHOWCASE (Tampil saat preview-ui)
               Otomatis tidak tampil saat di-extend oleh halaman modul D1–D4
               =============================================================== -->
          <div class="jfn-page-header">
            <div>
              <a href="<?= site_url('dashboard') ?>" class="jfn-back-link">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <line x1="19" y1="12" x2="5" y2="12" />
                  <polyline points="12 19 5 12 12 5" />
                </svg>
                <span>Kembali ke Dashboard</span>
              </a>
              <div class="d-flex flex-wrap align-items-center gap-2">
                <h1 class="jfn-h1">UI Style Guide &amp; Komponen Global (D1–D4)</h1>
                <span class="jfn-doc-pill jfn-doc-so">SO-202612-0001</span>
                <span class="jfn-chip jfn-chip-green">Zona Aman</span>
              </div>
              <p class="jfn-caption mt-1 mb-0">
                Referensi lengkap tombol, chip status, pill dokumen, form input, KPI card, info card beraksen emas, dan tabel anti-potong.
              </p>
            </div>
            <div class="jfn-page-actions">
              <button type="button" class="btn-jfn-secondary" id="demoToastBtn">Uji Notifikasi</button>
              <button type="button" class="btn-jfn-primary" id="demoConfirmBtn">Uji Modal Konfirmasi</button>
            </div>
          </div>

          <!-- 1. KPI Summary Cards -->
          <div class="row g-3">
            <div class="col-12 col-sm-6 col-xl-3">
              <div class="jfn-kpi-card jfn-kpi-card--blue">
                <div class="jfn-kpi-title">Net Sales (D1)</div>
                <div class="jfn-kpi-value">Rp 47.475.000</div>
                <div class="jfn-kpi-caption">Kotor − Diskon − Retur + Reject</div>
              </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
              <div class="jfn-kpi-card jfn-kpi-card--amber">
                <div class="jfn-kpi-title">Batch Near-Expiry (D2)</div>
                <div class="jfn-kpi-value">3 Batch</div>
                <div class="jfn-kpi-caption">Sisa umur ≤ 14 hari (prioritas FEFO)</div>
              </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
              <div class="jfn-kpi-card jfn-kpi-card--gold">
                <div class="jfn-kpi-title">Total HPP Bersih (D3)</div>
                <div class="jfn-kpi-value">Rp 33.255.000</div>
                <div class="jfn-kpi-caption">RM + Jasa + SPBB − Sisa WH-PROD</div>
              </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
              <div class="jfn-kpi-card jfn-kpi-card--green">
                <div class="jfn-kpi-title">QC Lini Lulus (D4)</div>
                <div class="jfn-kpi-value">11 / 12 WO</div>
                <div class="jfn-kpi-caption">1 WO dalam status Rework</div>
              </div>
            </div>
          </div>

          <!-- 2. Showcase Tombol, Pill Dokumen, & Status Chips -->
          <section class="jfn-info-card">
            <div class="jfn-card-header">
              <h2 class="jfn-h3">1. Tombol, Label Dokumen, &amp; Status</h2>
            </div>

            <div class="row g-4">
              <!-- Varian Tombol -->
              <div class="col-lg-6">
                <div class="jfn-kv-label mb-2">Varian Tombol (Standar 38px &amp; Kecil 32px)</div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                  <button type="button" class="btn-jfn-primary">+ Utama (Emas)</button>
                  <button type="button" class="btn-jfn-secondary">Sekunder</button>
                  <button type="button" class="btn-jfn-ghost">Ringan</button>
                  <button type="button" class="btn-jfn-danger-outline">Nonaktifkan</button>
                  <button type="button" class="btn-jfn-danger">Bahaya</button>
                  <button type="button" class="btn-jfn-primary" disabled>Nonaktif</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                  <button type="button" class="btn-jfn-primary btn-jfn-sm">Utama Kecil</button>
                  <button type="button" class="btn-jfn-secondary btn-jfn-sm">Tinjau</button>
                  <button type="button" class="btn-jfn-ghost btn-jfn-sm">Detail</button>
                  <button type="button" class="btn-jfn-danger-outline btn-jfn-sm">Nonaktifkan</button>
                </div>
              </div>

              <!-- Pill Nomor Dokumen & Status Chips -->
              <div class="col-lg-6">
                <div class="jfn-kv-label mb-2">Pill Nomor Dokumen Monospace (D1–D4)</div>
                <div class="d-flex flex-wrap gap-2 mb-3">
                  <span class="jfn-doc-pill jfn-doc-so">SO-202612-0001</span>
                  <span class="jfn-doc-pill jfn-doc-do">DO-202612-0001</span>
                  <span class="jfn-doc-pill jfn-doc-pro">PRO-202612-0001</span>
                  <span class="jfn-doc-pill jfn-doc-qc">QCI-202612-0001</span>
                  <span class="jfn-doc-pill jfn-doc-ret">RET-202612-0001</span>
                  <span class="jfn-doc-pill jfn-doc-code">CUST-001</span>
                  <span class="jfn-doc-pill jfn-doc-code">FG-KTG-ORI</span>
                </div>

                <div class="jfn-kv-label mb-2">Status &amp; Label 3 Zona</div>
                <div class="d-flex flex-wrap gap-2">
                  <span class="jfn-chip jfn-chip-green">Approved / Zona Aman</span>
                  <span class="jfn-chip jfn-chip-green-outline">Fully Delivered</span>
                  <span class="jfn-chip jfn-chip-amber">Pending / Zona Peringatan</span>
                  <span class="jfn-chip jfn-chip-red">Zona Bahaya / Rework</span>
                  <span class="jfn-chip jfn-chip-blue">Partially Delivered</span>
                  <span class="jfn-chip jfn-chip-bluegray">Submitted / Verified Defect</span>
                  <span class="jfn-chip jfn-chip-gray">Draft / Nonaktif</span>
                </div>
              </div>
            </div>
          </section>

          <!-- 3. Showcase Alert Banners & Form Inputs -->
          <section class="jfn-info-card">
            <div class="jfn-card-header">
              <h2 class="jfn-h3">2. Banner Peringatan &amp; Input Form Standar</h2>
            </div>

            <div class="d-flex flex-column gap-2 mb-4">
              <div class="jfn-alert jfn-alert-warning">
                <span><strong>Zona Peringatan:</strong> Harga netto di bawah batas margin minimum (Floor Price). Memerlukan keputusan Manager Sales.</span>
              </div>
              <div class="jfn-alert jfn-alert-danger">
                <span><strong>Zona Bahaya:</strong> Harga netto di bawah HPP. Transaksi ditolak, sesuaikan diskon.</span>
              </div>
              <div class="jfn-alert jfn-alert-info">
                <span><strong>Info Sistem:</strong> Hasil rekalkulasi Estimasi HPP terbaru dari modul Produksi (D3) ditampilkan sebelum keputusan.</span>
              </div>
            </div>

            <div class="row g-3">
              <div class="col-md-3">
                <label class="form-label jfn-label jfn-required">Input Standar</label>
                <input type="text" class="form-control" value="PT Sumber Makmur Jaya">
              </div>
              <div class="col-md-3">
                <label class="form-label jfn-label jfn-required">Dropdown Satuan</label>
                <select class="form-select">
                  <option selected>DUS</option>
                  <option>PALLET</option>
                  <option>KARTON</option>
                  <option>PACK</option>
                  <option>PCS</option>
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label jfn-label">Input Terkunci (Hanya Baca)</label>
                <input type="text" class="form-control" value="SO-202612-0001" readonly>
              </div>
              <div class="col-md-3">
                <label class="form-label jfn-label jfn-required">Kesalahan Input (Validasi)</label>
                <input type="number" class="form-control is-invalid" value="0">
                <div class="invalid-feedback d-block">Qty harus berupa angka lebih dari 0.</div>
              </div>
            </div>
          </section>

          <!-- 4. Tabel Master-Detail (Kolom Terpisah & Tanpa Terpotong) -->
          <section class="jfn-card">
            <div class="jfn-card-header">
              <div>
                <h2 class="jfn-h3">3. Tabel Standar &amp; Popover Rincian Diskon</h2>
                <div class="jfn-caption">Kode Item, Nama Item, Qty, dan Satuan dipisah per kolom dan membungkus rapi ke bawah tanpa terpotong.</div>
              </div>
            </div>

            <div class="jfn-table-wrap">
              <table class="jfn-table">
                <thead>
                  <tr>
                    <th>Kode Item</th>
                    <th>Nama Item</th>
                    <th class="jfn-num">Qty</th>
                    <th>Satuan</th>
                    <th class="jfn-num">Harga Satuan</th>
                    <th class="jfn-num">Diskon</th>
                    <th class="jfn-num">Subtotal</th>
                    <th>Zona HPP</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code">FG-KTG-ORI</span></td>
                    <td>Keripik Kentang Original 100g Kemasan Nitrogen Premium</td>
                    <td class="jfn-num">3</td>
                    <td>PALLET</td>
                    <td class="jfn-num">Rp 7.840.000</td>
                    <td class="jfn-num">
                      <div class="jfn-popover-anchor">
                        <button type="button" class="jfn-chip jfn-chip-amber" data-jfn-popover-target="demoDiscPop">
                          -Rp 490.000 ▾
                        </button>
                        <div id="demoDiscPop" class="jfn-popover-panel">
                          <div class="fw-semibold mb-2">Rincian Diskon Progresif</div>
                          <div class="d-flex justify-content-between jfn-caption mb-1">
                            <span>Tier 1 (0%)</span><span class="jfn-num">Rp 0</span>
                          </div>
                          <div class="d-flex justify-content-between jfn-caption mb-1">
                            <span>Tier 2 (3%)</span><span class="jfn-num">-Rp 294.000</span>
                          </div>
                          <div class="d-flex justify-content-between jfn-caption mb-2">
                            <span>Tier 3 (5%)</span><span class="jfn-num">-Rp 196.000</span>
                          </div>
                          <div class="d-flex justify-content-between fw-bold border-top pt-2">
                            <span>Total Diskon</span><span class="jfn-num">-Rp 490.000</span>
                          </div>
                        </div>
                      </div>
                    </td>
                    <td class="jfn-num fw-semibold">Rp 23.030.000</td>
                    <td class="jfn-nowrap"><span class="jfn-chip jfn-chip-green">Zona Aman</span></td>
                  </tr>
                  <tr>
                    <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code">FG-KTG-ORI</span></td>
                    <td>Keripik Kentang Original 100g</td>
                    <td class="jfn-num">25</td>
                    <td>DUS</td>
                    <td class="jfn-num">Rp 392.000</td>
                    <td class="jfn-num">Rp 0</td>
                    <td class="jfn-num fw-semibold">Rp 9.800.000</td>
                    <td class="jfn-nowrap"><span class="jfn-chip jfn-chip-green">Zona Aman</span></td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Inline Card Footer -->
            <div class="jfn-card-footer">
              <button type="button" class="btn-jfn-ghost">Batal</button>
              <button type="button" class="btn-jfn-secondary">Simpan Draft</button>
              <button type="button" class="btn-jfn-primary">Simpan &amp; Ajukan</button>
            </div>
          </section>
        <?php endif; ?>
      </main>
    </div>
  </div>

  <!-- Bootstrap 5.3.9 JS Bundle -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>

  <!-- Localized UI Strings for JS -->
  <script>
    window.__JFN_I18N__ = <?= json_encode(ui_js_i18n(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>

  <!-- Global JS Kolaborasi D1–D4 -->
  <script src="<?= base_url('assets/js/main.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/main.js') ?: '1') ?>"></script>

  <?php if ($isNotifRole): ?>
    <div id="jfnNotifToastStack" class="position-fixed bottom-0 end-0 p-3 d-print-none" style="z-index: 1080;" aria-live="polite" aria-atomic="true"></div>
    <script src="<?= base_url('assets/js/notifications.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/notifications.js') ?: '1') ?>"></script>
  <?php endif; ?>

  <?php if ($isProductionUser): ?>
    <div id="d3NotifToastStack" class="position-fixed bottom-0 end-0 p-3 d-print-none" style="z-index: 1080;" aria-live="polite" aria-atomic="true"></div>
    <script src="<?= base_url('assets/js/d3/d3-notifications.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/d3/d3-notifications.js') ?: '1') ?>"></script>
  <?php endif; ?>

  <?php
  $flashSuccess = session()->getFlashdata('success');
  $flashError   = session()->getFlashdata('error');
  $flashWarning = session()->getFlashdata('warning');
  $flashInfo    = session()->getFlashdata('info');
  ?>
  <?php if ($flashSuccess || $flashError || $flashWarning || $flashInfo): ?>
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        if (!window.JfnERP || typeof window.JfnERP.toast !== 'function') return;
        <?php if ($flashSuccess): ?>
          window.JfnERP.toast(<?= json_encode((string) $flashSuccess, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, 'success');
        <?php endif; ?>
        <?php if ($flashError): ?>
          window.JfnERP.toast(<?= json_encode((string) $flashError, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, 'danger');
        <?php endif; ?>
        <?php if ($flashWarning): ?>
          window.JfnERP.toast(<?= json_encode((string) $flashWarning, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, 'warning');
        <?php endif; ?>
        <?php if ($flashInfo): ?>
          window.JfnERP.toast(<?= json_encode((string) $flashInfo, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, 'info');
        <?php endif; ?>
      });
    </script>
  <?php endif; ?>

  <?php if ($pageContent === ''): ?>
    <script>
      document.getElementById('demoToastBtn')?.addEventListener('click', () => {
        JfnERP.toast('Contoh notifikasi berhasil untuk modul D1–D4.', 'success');
      });

      document.getElementById('demoConfirmBtn')?.addEventListener('click', async () => {
        const ok = await JfnERP.confirm({
          title: 'Setujui Dokumen?',
          message: 'Dokumen yang disetujui bersifat final dan tercatat di Master Log Activity.',
          confirmText: 'Ya, Setujui',
          variant: 'primary',
        });
        if (ok) JfnERP.toast('Tindakan dikonfirmasi.', 'success');
      });
    </script>
  <?php endif; ?>

  <?= $this->renderSection('scripts') ?>
</body>

</html>