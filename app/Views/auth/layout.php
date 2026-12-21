<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= esc($title ?? 'Masuk - PT Jatim Food Nusantara') ?></title>
  <link rel="icon" type="image/png" href="<?= base_url('assets/img/maskot.png') ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= base_url('assets/css/auth.css') . '?v=' . (@filemtime(FCPATH . 'assets/css/auth.css') ?: '1') ?>" rel="stylesheet">
</head>

<body>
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
      <aside class="auth-showcase" aria-label="PT Jatim Food Nusantara">
        <div class="brand-header">
          <img class="auth-logo" src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo Snack Kentang">
          <div>
            <div class="brand-title">PT Jatim Food Nusantara</div>
            <div class="brand-sub">SCM &amp; Production Management</div>
          </div>
        </div>

        <div class="mascot-stage" aria-hidden="true">
          <span class="mascot-ring mascot-ring-outer"></span>
          <span class="mascot-ring mascot-ring-inner"></span>
          <div id="mascot" class="mascot-peeker state-idle">
            <img src="<?= base_url('assets/img/maskot.png') . '?v=' . (@filemtime(FCPATH . 'assets/img/maskot.png') ?: '1') ?>" alt="" width="2048" height="2048">
          </div>
          <span class="mascot-floor-shadow"></span>
        </div>
      </aside>

      <section class="auth-card">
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
