<?php
/**
 * Tab navigasi lintas 3 modul Master Harga & Diskon.
 *
 * @var string $activeTab ('selling_prices' | 'reject_prices' | 'discount_schemes')
 */
$activeTab = $activeTab ?? 'selling_prices';
$roleCode  = (string) session('role_code');
$canSeeSelling = in_array($roleCode, ['admin_master', 'sales', 'manager_sales', 'ppic_manager', 'production', 'warehouse', 'qc_inspector', 'logistics'], true);
$canSeeRejectAndDiscount = in_array($roleCode, ['admin_master', 'manager_sales', 'sales'], true);
?>
<ul class="nav nav-pills gap-2 mb-3">
    <?php if ($canSeeSelling): ?>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'selling_prices' ? 'active bg-warning text-dark fw-semibold' : 'bg-light text-dark border' ?>"
               href="<?= site_url('master/selling-prices') ?>">
                <i class="bi bi-graph-up-arrow me-1"></i> <?= esc(lang('Admin.pricing.tab_selling')) ?>
            </a>
        </li>
    <?php endif; ?>
    <?php if ($canSeeRejectAndDiscount): ?>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'reject_prices' ? 'active bg-warning text-dark fw-semibold' : 'bg-light text-dark border' ?>"
               href="<?= site_url('master/reject-prices') ?>">
                <i class="bi bi-tag me-1"></i> <?= esc(lang('Admin.pricing.tab_reject')) ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $activeTab === 'discount_schemes' ? 'active bg-warning text-dark fw-semibold' : 'bg-light text-dark border' ?>"
               href="<?= site_url('master/discount-schemes') ?>">
                <i class="bi bi-percent me-1"></i> <?= esc(lang('Admin.pricing.tab_discount')) ?>
            </a>
        </li>
    <?php endif; ?>
</ul>
