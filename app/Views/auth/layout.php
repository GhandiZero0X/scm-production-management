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
  <main class="auth-shell">
    <section class="auth-brand" aria-hidden="true">
      <span class="auth-deco auth-deco-tomato"></span>
      <span class="auth-deco auth-deco-leaf"></span>
      <span class="auth-deco auth-deco-chili"></span>
      <span class="auth-deco auth-deco-star"></span>
      <img class="auth-mascot" src="<?= base_url('assets/img/maskot.png') ?>" alt="">
      <div class="auth-brand-lockup">
        <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="">
        <div>
          <strong>PT JATIM FOOD NUSANTARA</strong>
          <span>Sistem SCM &amp; Production</span>
        </div>
      </div>
    </section>
    <section class="auth-panel">
      <div class="auth-card">
        <img class="auth-logo" src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo Snack Kentang">
        <?= $this->renderSection('content') ?>
      </div>
    </section>
  </main>
  <script src="<?= base_url('assets/js/auth.js') . '?v=' . (@filemtime(FCPATH . 'assets/js/auth.js') ?: '1') ?>"></script>
</body>
</html>
