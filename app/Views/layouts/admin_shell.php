<?php
$uri         = service('uri')->getPath();
$currentUser = [
    'full_name' => session()->get('full_name') ?? 'Andi Pratama',
    'role_name' => session()->get('role_name') ?? 'Admin Master Data',
];
$parts    = array_filter(explode(' ', trim((string) $currentUser['full_name'])));
$initials = implode('', array_map(static fn($w) => strtoupper($w[0] ?? ''), array_slice($parts, 0, 2)));
$isActive = static fn(string $prefix): string => str_starts_with(trim($uri, '/'), trim($prefix, '/')) ? 'active' : '';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_token() ?>">
    <meta name="csrf-hash" content="<?= csrf_hash() ?>">
    <title><?= esc($pageTitle ?? 'Admin Master Data') ?> — PT Jatim Food Nusantara</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Spline+Sans+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= base_url('assets/css/main.css') ?>" rel="stylesheet">
</head>

<body data-jfn-domain="SYS" data-jfn-login-url="<?= site_url('login') ?>">

    <div class="jfn-shell">
        <div class="jfn-sidebar-backdrop"></div>

        <aside class="jfn-sidebar">
            <a href="<?= site_url('admin') ?>" class="jfn-sidebar-brand">
                <img src="<?= base_url('assets/img/logo-jfn.png') ?>" alt="Logo JFN" onerror="this.style.display='none'">
                <div>
                    <div class="jfn-brand-title">PT Jatim Food Nusantara</div>
                    <div class="jfn-brand-subtitle">Admin Master Data</div>
                </div>
            </a>

            <nav class="jfn-sidebar-nav">
                <div>
                    <div class="jfn-nav-group-label">Utama</div>
                    <ul class="jfn-nav-list">
                        <li>
                            <a href="<?= site_url('admin') ?>" class="jfn-nav-link <?= trim($uri, '/') === 'admin' ? 'active' : '' ?>">
                                <span class="jfn-nav-link-inner"><i class="bi bi-grid"></i> Dashboard Admin</span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div>
                    <div class="jfn-nav-group-label">Akses &amp; Pengguna</div>
                    <ul class="jfn-nav-list">
                        <li>
                            <a href="<?= site_url('admin/users') ?>" class="jfn-nav-link <?= $isActive('admin/users') ?>">
                                <span class="jfn-nav-link-inner"><i class="bi bi-people"></i> Master Pengguna</span>
                            </a>
                        </li>
                        <li>
                            <a href="<?= site_url('admin/roles') ?>" class="jfn-nav-link <?= $isActive('admin/roles') ?>">
                                <span class="jfn-nav-link-inner"><i class="bi bi-shield-lock"></i> Level &amp; Hak Akses</span>
                            </a>
                        </li>
                    </ul>
                </div>

                <div>
                    <div class="jfn-nav-group-label">Master Data Inti</div>
                    <ul class="jfn-nav-list">
                        <li><a href="<?= site_url('admin/units') ?>" class="jfn-nav-link <?= $isActive('admin/units') ?>"><span class="jfn-nav-link-inner"><i class="bi bi-rulers"></i> Master Satuan</span></a></li>
                        <li><a href="<?= site_url('admin/customers') ?>" class="jfn-nav-link <?= $isActive('admin/customers') ?>"><span class="jfn-nav-link-inner"><i class="bi bi-shop"></i> Master Customer</span></a></li>
                        <li><a href="<?= site_url('admin/items') ?>" class="jfn-nav-link <?= $isActive('admin/items') ?>"><span class="jfn-nav-link-inner"><i class="bi bi-box-seam"></i> Master Item</span></a></li>
                        <li><a href="<?= site_url('admin/unit-conversions') ?>" class="jfn-nav-link <?= $isActive('admin/unit-conversions') ?>"><span class="jfn-nav-link-inner"><i class="bi bi-arrow-left-right"></i> Konversi Satuan Jual</span></a></li>
                    </ul>
                </div>

                <div>
                    <div class="jfn-nav-group-label">Master Harga &amp; Diskon</div>
                    <ul class="jfn-nav-list">
                        <li><a href="<?= site_url('admin/selling-prices') ?>" class="jfn-nav-link <?= $isActive('admin/selling-prices') ?>"><span class="jfn-nav-link-inner"><i class="bi bi-graph-up-arrow"></i> Margin Jual Standar</span></a></li>
                        <li><a href="<?= site_url('admin/reject-prices') ?>" class="jfn-nav-link <?= $isActive('admin/reject-prices') ?>"><span class="jfn-nav-link-inner"><i class="bi bi-tag"></i> Harga Khusus Reject</span></a></li>
                        <li><a href="<?= site_url('admin/discount-schemes') ?>" class="jfn-nav-link <?= $isActive('admin/discount-schemes') ?>"><span class="jfn-nav-link-inner"><i class="bi bi-percent"></i> Skema Diskon</span></a></li>
                    </ul>
                </div>

                <div>
                    <div class="jfn-nav-group-label">Master Operasional</div>
                    <ul class="jfn-nav-list">
                        <li><a href="<?= site_url('admin/warehouses') ?>" class="jfn-nav-link <?= $isActive('admin/warehouses') ?>"><span class="jfn-nav-link-inner"><i class="bi bi-building"></i> Gudang &amp; Lokasi</span></a></li>
                        <li><a href="<?= site_url('admin/standard-costs') ?>" class="jfn-nav-link <?= $isActive('admin/standard-costs') ?>"><span class="jfn-nav-link-inner"><i class="bi bi-cash-stack"></i> Harga Standar Item (RM &amp; Jasa)</span></a></li>
                        <li><a href="<?= site_url('admin/qc-parameters') ?>" class="jfn-nav-link <?= $isActive('admin/qc-parameters') ?>"><span class="jfn-nav-link-inner"><i class="bi bi-clipboard2-check"></i> Master Parameter QC</span></a></li>
                    </ul>
                </div>

                <div>
                    <div class="jfn-nav-group-label">Audit &amp; Monitoring</div>
                    <ul class="jfn-nav-list">
                        <li>
                            <a href="<?= site_url('admin/logs') ?>" class="jfn-nav-link <?= $isActive('admin/logs') ?>">
                                <span class="jfn-nav-link-inner"><i class="bi bi-clock-history"></i> Master Log Activity</span>
                                <i class="bi bi-lock text-muted small"></i>
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>
        </aside>

        <div class="jfn-main-wrap">
            <header class="jfn-topbar">
                <div class="d-flex align-items-center gap-3">
                    <button type="button" class="btn-jfn-ghost btn-jfn-sm d-lg-none" data-jfn-sidebar-toggle aria-label="Menu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                    <ol class="jfn-breadcrumb">
                        <?php foreach (($breadcrumbs ?? []) as $idx => $bc): ?>
                            <?php if ($idx > 0): ?><li>/</li><?php endif; ?>
                            <?php if (!empty($bc['url'])): ?>
                                <li><a href="<?= esc($bc['url']) ?>"><?= esc($bc['label']) ?></a></li>
                            <?php else: ?>
                                <li class="current"><?= esc($bc['label']) ?></li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ol>
                </div>

                <div class="jfn-topbar-right">
                    <div class="jfn-user-chip">
                        <div class="jfn-avatar"><?= esc($initials) ?></div>
                        <div class="d-none d-sm-block">
                            <div class="jfn-user-name"><?= esc($currentUser['full_name']) ?></div>
                            <div class="jfn-user-role"><?= esc($currentUser['role_name']) ?></div>
                        </div>
                    </div>
                    <form action="<?= site_url('logout') ?>" method="post" class="m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-jfn-ghost btn-jfn-sm" title="Keluar">
                            <i class="bi bi-box-arrow-right"></i>
                        </button>
                    </form>
                </div>
            </header>

            <main class="jfn-main">
                <?= $this->renderSection('content') ?>

                <footer class="jfn-caption pt-3 border-top mt-2">
                    PT Jatim Food Nusantara &bull; Sistem SCM &amp; Production
                </footer>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?= base_url('assets/js/main.js') ?>"></script>
    <?php
    $flashSuccess = session()->getFlashdata('success');
    $flashError   = session()->getFlashdata('error');
    ?>
    <?php if ($flashSuccess || $flashError): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (!window.JfnERP || typeof window.JfnERP.toast !== 'function') return;
                <?php if ($flashSuccess): ?>
                    window.JfnERP.toast(<?= json_encode((string) $flashSuccess, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, 'success');
                <?php endif; ?>
                <?php if ($flashError): ?>
                    window.JfnERP.toast(<?= json_encode((string) $flashError, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, 'danger');
                <?php endif; ?>
            });
        </script>
    <?php endif; ?>
    <?= $this->renderSection('scripts') ?>
</body>

</html>