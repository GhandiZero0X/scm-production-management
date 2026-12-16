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
    <link rel="icon" type="image/png" href="<?= base_url('assets/img/maskot.png') ?>">
    <link rel="apple-touch-icon" href="<?= base_url('assets/img/maskot.png') ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Spline+Sans+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= base_url('assets/css/main.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/admin.css') ?>" rel="stylesheet">
</head>

<body data-jfn-domain="SYS" data-jfn-login-url="<?= site_url('login') ?>">

    <div class="jfn-shell">
        <div class="jfn-sidebar-backdrop"></div>

        <aside class="jfn-sidebar">
            <a href="<?= site_url('admin') ?>" class="jfn-sidebar-brand">
                <img src="<?= base_url('assets/img/logo-snack-kentang.png') ?>" alt="Logo Snack Kentang" width="44" height="44" style="width:44px;height:44px;object-fit:contain;flex-shrink:0;">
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
                    <button type="button" id="jfnNotifBtn" class="btn-jfn-ghost btn-jfn-sm px-2 position-relative" data-jfn-popover-target="jfnNotifPopover" title="Notifikasi" aria-label="Notifikasi">
                        <i class="bi bi-bell"></i>
                        <span id="jfnNotifBadge" class="jfn-nav-badge ms-1 d-none">0</span>
                    </button>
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
                <?php if (session()->getFlashdata('success')): ?>
                    <div class="jfn-alert jfn-alert-success">
                        <div><i class="bi bi-check-circle-fill me-2"></i><?= esc(session()->getFlashdata('success')) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (session()->getFlashdata('error')): ?>
                    <div class="jfn-alert jfn-alert-danger">
                        <div><i class="bi bi-exclamation-triangle-fill me-2"></i><?= esc(session()->getFlashdata('error')) ?></div>
                    </div>
                <?php endif; ?>

                <?= $this->renderSection('content') ?>

                <footer class="jfn-caption pt-3 border-top mt-2">
                    PT Jatim Food Nusantara &bull; Sistem SCM &amp; Production
                </footer>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?= base_url('assets/js/main.js') ?>"></script>
    <div id="jfnNotifPopover" class="jfn-popover-panel p-0" style="width: 320px;" aria-label="Daftar Notifikasi">
        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
            <span class="fw-semibold small">Notifikasi</span>
            <span class="jfn-caption" id="jfnNotifHeaderCount">Memuat...</span>
        </div>
        <div id="jfnNotifList" class="p-2" style="max-height: 300px; overflow-y: auto;">
            <div class="jfn-caption text-center py-3">Memuat notifikasi...</div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', async () => {
            const badge = document.getElementById('jfnNotifBadge');
            const listEl = document.getElementById('jfnNotifList');
            const countEl = document.getElementById('jfnNotifHeaderCount');
            if (!badge || !listEl || !countEl) return;

            try {
                const res = await fetch('<?= site_url('api/v1/notifications') ?>', {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) return;
                const json = await res.json();
                const items = json?.data?.items || [];
                const count = Number(json?.data?.count || 0);

                if (count > 0) {
                    badge.textContent = String(count);
                    badge.classList.remove('d-none');
                } else {
                    badge.classList.add('d-none');
                }
                countEl.textContent = `${count} item`;

                if (items.length === 0) {
                    listEl.innerHTML = '<div class="jfn-caption text-center py-3">Tidak ada notifikasi baru.</div>';
                    return;
                }

                const chipMap = { danger: 'jfn-chip-red', amber: 'jfn-chip-amber', info: 'jfn-chip-blue' };
                listEl.innerHTML = items.map((it) => `
                    <a href="${it.url}" class="d-block p-2 rounded text-decoration-none text-reset mb-1" style="border: 1px solid var(--jfn-border);">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <span class="fw-semibold small">${it.title}</span>
                            <span class="jfn-chip ${chipMap[it.type] || 'jfn-chip-gray'}">${it.type === 'danger' ? 'Penting' : 'Info'}</span>
                        </div>
                        <div class="jfn-caption mt-1">${it.message}</div>
                    </a>
                `).join('');
            } catch (e) {
                countEl.textContent = '0 item';
            }
        });
    </script>
    <?php if ($flashSuccess = session()->getFlashdata('success')): ?>
        <script>
            document.addEventListener('DOMContentLoaded', () => JfnERP.toast(<?= json_encode((string) $flashSuccess) ?>, 'success'));
        </script>
    <?php endif; ?>
    <?php if ($flashError = session()->getFlashdata('error')): ?>
        <script>
            document.addEventListener('DOMContentLoaded', () => JfnERP.toast(<?= json_encode((string) $flashError) ?>, 'danger'));
        </script>
    <?php endif; ?>
    <?= $this->renderSection('scripts') ?>
</body>

</html>