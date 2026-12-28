<?php

/**
 * Global Sidebar Partial — PT Jatim Food Nusantara ("Snack Kentang")
 * Lokasi: app/Views/layouts/partials/sidebar.php
 */

$roleCode      = (string) ($roleCode ?? session('role_code') ?? 'admin_master');
$activeMenu    = (string) ($activeMenu ?? '');
$badges        = is_array($badges ?? null) ? $badges : [];
$sidebarBadges = is_array($sidebarBadges ?? null) ? $sidebarBadges : [];

$request    = service('request');
$rawUri     = trim((string) uri_string(), '/');
$currentUri = preg_replace('#^index\.php/?#i', '', $rawUri) ?? $rawUri;
$currentUri = trim($currentUri, '/');
$currentTab = (string) ($request->getGet('tab') ?? '');

$dashboardSlugs = [
    'admin_master' => 'admin',
    'sales'        => 'sales',
    'manager_sales'   => 'manager-so',
    'ppic_manager' => 'ppic',
    'production'   => 'production',
    'warehouse'    => 'warehouse',
    'qc_inspector' => 'qc',
    'logistics'    => 'logistics',
    'manajemen'    => 'manajemen',
];

$isBuiltInRole       = isset($dashboardSlugs[$roleCode]);
$defaultDashboardUrl = $isBuiltInRole ? ('dashboard/' . $dashboardSlugs[$roleCode]) : 'dashboard';
$dashboardUrl        = trim((string) ($dashboardUrl ?? $defaultDashboardUrl));
if ($dashboardUrl === '') {
    $dashboardUrl = $defaultDashboardUrl;
}
$dashboardHref = preg_match('#^https?://#i', $dashboardUrl) === 1
    ? $dashboardUrl
    : site_url($dashboardUrl);

$userPermissions = session('permissions');
if (! is_array($userPermissions)) {
    $sessRoleId = (int) (session('role_id') ?? 0);
    if (! $isBuiltInRole && $sessRoleId > 0) {
        try {
            $userPermissions = (new \App\Models\Core\PermissionModel())->codesForRole($sessRoleId);
        } catch (\Throwable) {
            $userPermissions = [];
        }
    } else {
        $userPermissions = [];
    }
}

$roleSubtitles = [
    'sales'         => lang('Nav.subtitles.sales'),
    'manajemen'     => lang('Nav.subtitles.manajemen'),
    'manager_sales' => lang('Nav.subtitles.manager_sales'),
    'warehouse'     => lang('Nav.subtitles.warehouse'),
    'ppic_manager'  => lang('Nav.subtitles.ppic_manager'),
    'admin_master'  => lang('Nav.subtitles.admin_master'),
    'qc_inspector'  => lang('Nav.subtitles.qc_inspector'),
    'logistics'     => lang('Nav.subtitles.logistics'),
    'production'    => lang('Nav.subtitles.production'),
];
$sidebarSubtitle = $roleSubtitles[$roleCode] ?? lang('Nav.subtitles.default');

$embeddedLogoDataUri = 'data:image/png;base64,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';
$externalLogoPath    = defined('FCPATH') ? FCPATH . 'assets/img/logo-snack-kentang.png' : '';
$logoSrc             = ($externalLogoPath !== '' && is_file($externalLogoPath))
    ? base_url('assets/img/logo-snack-kentang.png')
    : $embeddedLogoDataUri;

$svgIcons = [
    'dashboard'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>',
    'users'        => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
    'shield'       => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>',
    'units'        => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 6H3"/><path d="M21 12H3"/><path d="M21 18H3"/><path d="M7 6v4"/><path d="M12 12v4"/><path d="M17 6v4"/></svg>',
    'exchange'     => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/></svg>',
    'customer'     => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/><path d="M9 9h.01"/><path d="M9 13h.01"/><path d="M9 17h.01"/></svg>',
    'box'          => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>',
    'warehouse'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>',
    'percent'      => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>',
    'tag'          => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2H2v10l9.29 9.29c.94.94 2.48.94 3.42 0l6.58-6.58c.94-.94.94-2.48 0-3.42L12 2Z"/><path d="M7 7h.01"/></svg>',
    'bom'          => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="6" height="6" rx="1"/><rect x="15" y="3" width="6" height="6" rx="1"/><rect x="9" y="15" width="6" height="6" rx="1"/><path d="M6 9v3a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1V9"/><path d="M12 13v2"/></svg>',
    'sliders'      => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="2" y1="14" x2="6" y2="14"/><line x1="10" y1="8" x2="14" y2="8"/><line x1="18" y1="16" x2="22" y2="16"/></svg>',
    'so'           => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>',
    'approve'      => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>',
    'retur'        => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/></svg>',
    'receiving'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m8 11 4 4 4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>',
    'spbb'         => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="m9 15 2 2 4-4"/></svg>',
    'receipt'      => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/></svg>',
    'stock'        => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
    'dispatch'     => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>',
    'gear'         => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg>',
    'wrench'       => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>',
    'plus_doc'     => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>',
    'award'        => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>',
    'qc_search'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
    'truck'        => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17h4V5H2v12h3"/><path d="M20 17h2v-3.34a4 4 0 0 0-1.17-2.83L19 9h-5v8h1"/><circle cx="7.5" cy="17.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>',
    'chart_bar'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
    'chart_pie'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/></svg>',
    'chart_line'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/></svg>',
    'history'      => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></svg>',
];

$menuGroups = [
    [
        'label' => lang('Nav.groups.main'),
        'items' => [
            ['key' => 'dash_sales',         'icon' => 'dashboard', 'label' => lang('Nav.items.dash_sales'),         'url' => 'dashboard/sales',      'available' => true, 'roles' => ['sales']],
            ['key' => 'dash_manajemen',     'icon' => 'dashboard', 'label' => lang('Nav.items.dash_manajemen'),     'url' => 'dashboard/manajemen',  'available' => true, 'roles' => ['manajemen']],
            ['key' => 'dash_manager_sales', 'icon' => 'dashboard', 'label' => lang('Nav.items.dash_manager_sales'), 'url' => 'dashboard/manager-so', 'available' => true, 'roles' => ['manager_sales']],
            ['key' => 'dash_warehouse',     'icon' => 'dashboard', 'label' => lang('Nav.items.dash_warehouse'),     'url' => 'dashboard/warehouse',  'available' => true, 'roles' => ['warehouse']],
            ['key' => 'dash_ppic',          'icon' => 'dashboard', 'label' => lang('Nav.items.dash_ppic'),          'url' => 'dashboard/ppic',       'available' => true, 'roles' => ['ppic_manager']],
            ['key' => 'dash_production',    'icon' => 'dashboard', 'label' => lang('Nav.items.dash_production'),    'url' => 'dashboard/production', 'available' => true, 'roles' => ['production']],
            ['key' => 'dash_qc',            'icon' => 'dashboard', 'label' => lang('Nav.items.dash_qc'),            'url' => 'dashboard/qc',         'available' => true, 'roles' => ['qc_inspector']],
            ['key' => 'dash_logistics',     'icon' => 'dashboard', 'label' => lang('Nav.items.dash_logistics'),     'url' => 'dashboard/logistics',  'available' => true, 'roles' => ['logistics']],
            ['key' => 'dash_admin',         'icon' => 'dashboard', 'label' => lang('Nav.items.dash_admin'),         'url' => 'dashboard/admin',      'available' => true, 'roles' => ['admin_master']],
        ],
    ],
    [
        'label' => lang('Nav.groups.access_users'),
        'items' => [
            ['key' => 'admin_users', 'icon' => 'users',  'label' => lang('Nav.items.admin_users'), 'url' => 'admin/users', 'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
            ['key' => 'admin_roles', 'icon' => 'shield', 'label' => lang('Nav.items.admin_roles'), 'url' => 'admin/roles', 'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
        ],
    ],
    [
        'label' => lang('Nav.groups.core_master'),
        'items' => [
            ['key' => 'admin_units',       'icon' => 'units',    'label' => lang('Nav.items.admin_units'),       'url' => 'admin/units',            'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
            ['key' => 'admin_customers',   'icon' => 'customer', 'label' => lang('Nav.items.admin_customers'),   'url' => 'admin/customers',        'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
            ['key' => 'admin_items',       'icon' => 'box',      'label' => lang('Nav.items.admin_items'),       'url' => 'admin/items',            'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
            ['key' => 'admin_conversions', 'icon' => 'exchange', 'label' => lang('Nav.items.admin_conversions'), 'url' => 'admin/unit-conversions', 'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
        ],
    ],
    [
        'label' => lang('Nav.groups.pricing_discount'),
        'items' => [
            ['key' => 'admin_margin',    'icon' => 'chart_line', 'label' => lang('Nav.items.admin_margin'),    'url' => 'master/selling-prices',   'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
            ['key' => 'admin_rej_price', 'icon' => 'tag',        'label' => lang('Nav.items.admin_rej_price'), 'url' => 'master/reject-prices',    'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
            ['key' => 'admin_discounts', 'icon' => 'percent',    'label' => lang('Nav.items.admin_discounts'), 'url' => 'master/discount-schemes', 'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
        ],
    ],
    [
        'label' => lang('Nav.groups.operational_master'),
        'items' => [
            ['key' => 'admin_warehouses',    'icon' => 'warehouse', 'label' => lang('Nav.items.admin_warehouses'),    'url' => 'master/warehouses',     'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
            ['key' => 'admin_standard_cost', 'icon' => 'tag',       'label' => lang('Nav.items.admin_standard_cost'), 'url' => 'master/standard-costs', 'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
            ['key' => 'admin_qc_params',     'icon' => 'sliders',   'label' => lang('Nav.items.admin_qc_params'),     'url' => 'qc/parameters',         'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
        ],
    ],
    [
        'label' => lang('Nav.groups.master_data'),
        'items' => [
            ['key' => 'sales_customer',  'icon' => 'users',   'label' => lang('Nav.items.sales_customer'),  'url' => 'sales/master/customers',        'available' => true, 'roles' => ['sales'], 'permissions' => ['d1.so.create']],
            ['key' => 'sales_item_fg',   'icon' => 'box',     'label' => lang('Nav.items.sales_item_fg'),   'url' => 'sales/master/items-fg',         'available' => true, 'roles' => ['sales'], 'permissions' => ['d1.so.create']],
            ['key' => 'sales_unit_conv', 'icon' => 'units',   'label' => lang('Nav.items.sales_unit_conv'), 'url' => 'sales/master/unit-conversions', 'available' => true, 'roles' => ['sales'], 'permissions' => ['d1.so.create']],
            ['key' => 'sales_discount',  'icon' => 'percent', 'label' => lang('Nav.items.sales_discount'),  'url' => 'master/discount-schemes',       'available' => true, 'roles' => ['sales'], 'permissions' => ['d1.so.create']],
            ['key' => 'sales_rej_price', 'icon' => 'tag',     'label' => lang('Nav.items.sales_rej_price'), 'url' => 'master/reject-prices',          'available' => true, 'roles' => ['sales'], 'permissions' => ['d1.so.create']],
        ],
    ],
    [
        'label' => lang('Nav.groups.sales'),
        'items' => [
            ['key' => 'sales_so',      'icon' => 'so',    'label' => lang('Nav.items.sales_so'),      'url' => 'sales/orders',  'sidebar_badge_key' => 'd1.so_revision',  'badge_type' => 'danger', 'available' => true, 'roles' => ['sales'], 'permissions' => ['d1.so.create']],
            ['key' => 'sales_returns', 'icon' => 'retur', 'label' => lang('Nav.items.sales_returns'), 'url' => 'sales/returns', 'sidebar_badge_key' => 'd1.return_active', 'badge_type' => 'amber',  'available' => true, 'roles' => ['sales'], 'permissions' => ['d1.so.create']],
        ],
    ],
    [
        'label' => lang('Nav.groups.approval_sales'),
        'items' => [
            ['key' => 'mso_so_approval',  'icon' => 'approve', 'label' => lang('Nav.items.mso_so_approval'),  'url' => 'manager-so/so-approval',     'badge_key' => 'approval_so',    'sidebar_badge_key' => 'd1.so_approval',     'badge_type' => 'amber',  'available' => true, 'roles' => ['manager_sales', 'manajemen'], 'permissions' => ['d1.so.approve', 'd1.so.approve_direksi']],
            ['key' => 'mso_so_list',      'icon' => 'so',      'label' => lang('Nav.items.mso_so_list'),      'url' => 'manager-so/sales-orders',    'available' => true, 'roles' => ['manager_sales', 'manajemen'], 'permissions' => ['d1.so.approve', 'd1.so.approve_direksi']],
            ['key' => 'mso_ret_approval', 'icon' => 'retur',   'label' => lang('Nav.items.mso_ret_approval'), 'url' => 'manager-so/return-approval', 'badge_key' => 'approval_retur', 'sidebar_badge_key' => 'd1.return_approval', 'badge_type' => 'danger', 'available' => true, 'roles' => ['manager_sales'], 'permissions' => ['d1.so.approve']],
            ['key' => 'mso_ret_list',     'icon' => 'receipt', 'label' => lang('Nav.items.mso_ret_list'),     'url' => 'sales/returns',                'available' => true, 'roles' => ['manager_sales'], 'permissions' => ['d1.so.approve']],
        ],
    ],
    [
        'label' => lang('Nav.groups.pricing_settings'),
        'items' => [
            ['key' => 'mso_discount_3zona', 'icon' => 'sliders', 'label' => lang('Nav.items.mso_discount_3zona'), 'url' => 'master/discount-schemes', 'available' => true, 'roles' => ['manager_sales'], 'permissions' => ['d1.so.approve']],
            ['key' => 'mso_rej_price',      'icon' => 'tag',     'label' => lang('Nav.items.mso_rej_price'),      'url' => 'master/reject-prices',    'available' => true, 'roles' => ['manager_sales'], 'permissions' => ['d1.so.approve']],
        ],
    ],
    [
        'label' => lang('Nav.groups.data_reference'),
        'items' => [
            ['key' => 'mso_customer', 'icon' => 'users', 'label' => lang('Nav.items.mso_customer'), 'url' => 'sales/master/customers', 'available' => true, 'roles' => ['manager_sales', 'manajemen'], 'permissions' => ['d1.so.approve', 'd1.so.approve_direksi']],
            ['key' => 'mso_item_fg',  'icon' => 'box',   'label' => lang('Nav.items.mso_item_fg'),  'url' => 'sales/master/items-fg',  'available' => true, 'roles' => ['manager_sales'], 'permissions' => ['d1.so.approve']],
        ],
    ],
    [
        'label' => lang('Nav.groups.receiving_production'),
        'items' => [
            ['key' => 'd2_receiving', 'icon' => 'receiving', 'label' => lang('Nav.items.d2_receiving'), 'url' => 'warehouse/receiving',             'available' => true, 'roles' => ['warehouse'], 'permissions' => ['d2.inventory.post']],
            ['key' => 'd2_spbb',      'icon' => 'spbb',      'label' => lang('Nav.items.d2_spbb'),      'url' => 'warehouse/spbb',                  'badge_key' => 'pending_spbb',   'sidebar_badge_key' => 'd2.spbb',       'badge_type' => 'amber', 'available' => true, 'roles' => ['warehouse'], 'permissions' => ['d2.inventory.post']],
            ['key' => 'd2_receipts',  'icon' => 'receipt',   'label' => lang('Nav.items.d2_receipts'),  'url' => 'warehouse/receipts?tab=ir_queue', 'badge_key' => 'pending_ir_rcv', 'sidebar_badge_key' => 'd2.ir_receipt', 'badge_type' => 'blue',  'available' => true, 'roles' => ['warehouse'], 'permissions' => ['d2.inventory.post']],
        ],
    ],
    [
        'label' => lang('Nav.groups.dispatch_return'),
        'items' => [
            ['key' => 'd2_do_out',         'icon' => 'truck', 'label' => lang('Nav.items.d2_do_out'),         'url' => 'warehouse/do-dispatch',               'badge_key' => 'ready_dispatch', 'sidebar_badge_key' => 'd2.do_dispatch',    'badge_type' => 'green', 'available' => true, 'roles' => ['warehouse'], 'permissions' => ['d2.inventory.post']],
            ['key' => 'wh_return_receipt', 'icon' => 'retur', 'label' => lang('Nav.items.wh_return_receipt'), 'url' => 'warehouse/receipts?tab=return_queue', 'badge_key' => 'pending_rr',     'sidebar_badge_key' => 'd2.return_receipt', 'badge_type' => 'blue',  'available' => true, 'roles' => ['warehouse'], 'permissions' => ['d2.inventory.post']],
        ],
    ],
    [
        'label' => lang('Nav.groups.stock_reference'),
        'items' => [
            ['key' => 'wh_stock_card',    'icon' => 'plus_doc',  'label' => lang('Nav.items.wh_stock_card'),    'url' => 'warehouse/stock-card',     'available' => true, 'roles' => ['warehouse'], 'permissions' => ['d2.inventory.post']],
            ['key' => 'wh_batch_balance', 'icon' => 'stock',     'label' => lang('Nav.items.wh_batch_balance'), 'url' => 'warehouse/batch-balances', 'badge_key' => 'near_expiry', 'available' => true, 'roles' => ['warehouse'], 'permissions' => ['d2.inventory.post']],
            ['key' => 'wh_master_ref',    'icon' => 'warehouse', 'label' => lang('Nav.items.wh_master_ref'),    'url' => 'master/warehouses',        'available' => true, 'locked' => true, 'roles' => ['warehouse'], 'permissions' => ['d2.inventory.post']],
        ],
    ],
    [
        'label' => lang('Nav.groups.master_bom'),
        'items' => [
            ['key' => 'ppic_bom',   'icon' => 'bom', 'label' => lang('Nav.items.ppic_bom'),   'url' => 'production/bom',        'available' => true, 'roles' => ['ppic_manager', 'production'], 'permissions' => ['d3.ppic.manage', 'd3.production.manage']],
            ['key' => 'ppic_costs', 'icon' => 'tag', 'label' => lang('Nav.items.ppic_costs'), 'url' => 'master/standard-costs', 'available' => true, 'roles' => ['ppic_manager'], 'permissions' => ['d3.ppic.manage']],
        ],
    ],
    [
        'label' => lang('Nav.groups.production_stock'),
        'items' => [
            ['key' => 'd3_pro',           'icon' => 'gear',     'label' => lang('Nav.items.d3_pro'),             'url' => 'production/orders',        'sidebar_badge_key' => 'd3.pro_queue',     'badge_type' => 'blue',   'available' => true, 'roles' => ['production'], 'permissions' => ['d3.production.manage']],
            ['key' => 'ppic_pro_wo',      'icon' => 'receipt',  'label' => lang('Nav.items.ppic_pro_wo'),        'url' => 'production/orders',        'available' => true, 'roles' => ['ppic_manager'], 'permissions' => ['d3.ppic.manage']],
            ['key' => 'd3_wo',            'icon' => 'wrench',   'label' => lang('Nav.items.d3_wo'),              'url' => 'production/work-orders',   'sidebar_badge_key' => 'd3.wo_action',     'badge_type' => 'amber',  'available' => true, 'roles' => ['production'], 'permissions' => ['d3.production.manage']],
            ['key' => 'd3_wo',            'icon' => 'wrench',   'label' => lang('Nav.items.d3_wo'),              'url' => 'production/work-orders',   'sidebar_badge_key' => 'd3.wo_rework',     'badge_type' => 'danger', 'available' => true, 'roles' => ['ppic_manager'], 'permissions' => ['d3.ppic.manage']],
            ['key' => 'd3_spbb_lanjutan', 'icon' => 'plus_doc', 'label' => lang('Nav.items.d3_spbb_req_prod'),   'url' => 'production/spbb-requests', 'available' => true, 'roles' => ['production'], 'permissions' => ['d3.production.manage']],
            ['key' => 'd3_spbb_lanjutan', 'icon' => 'plus_doc', 'label' => lang('Nav.items.d3_spbb_req_ppic'),   'url' => 'production/notifications', 'sidebar_badge_key' => 'd3.spbb_lanjutan', 'badge_type' => 'danger', 'available' => true, 'roles' => ['ppic_manager'], 'permissions' => ['d3.ppic.manage']],
            ['key' => 'd3_pro_result',    'icon' => 'award',    'label' => lang('Nav.items.d3_pro_result_prod'), 'url' => 'production/results',       'available' => true, 'roles' => ['production'], 'permissions' => ['d3.production.manage']],
            ['key' => 'd3_pro_result',    'icon' => 'award',    'label' => lang('Nav.items.d3_pro_result_ppic'), 'url' => 'production/results',       'available' => true, 'roles' => ['ppic_manager'], 'permissions' => ['d3.ppic.manage']],
            ['key' => 'd3_stock_card',    'icon' => 'stock',    'label' => lang('Nav.items.d3_stock_card'),      'url' => 'warehouse/stock-card',     'available' => true, 'roles' => ['production', 'ppic_manager'], 'permissions' => ['d3.production.manage', 'd3.ppic.manage']],
        ],
    ],
    [
        'label' => lang('Nav.groups.quality_control'),
        'items' => [
            ['key' => 'qc_line',      'icon' => 'qc_search', 'label' => lang('Nav.items.qc_line'),      'url' => 'qc/line-inspections',   'sidebar_badge_key' => 'd4.wo_qc_line', 'badge_type' => 'amber',  'available' => true, 'roles' => ['qc_inspector'], 'permissions' => ['d4.qc.inspect']],
            ['key' => 'qc_ir',        'icon' => 'receipt',   'label' => lang('Nav.items.qc_ir'),        'url' => 'qc/inspection-reports', 'sidebar_badge_key' => 'd4.ir_pending', 'badge_type' => 'blue',   'available' => true, 'roles' => ['qc_inspector'], 'permissions' => ['d4.qc.inspect']],
            ['key' => 'qc_irr',       'icon' => 'retur',     'label' => lang('Nav.items.qc_irr'),       'url' => 'qc/return-inspections', 'sidebar_badge_key' => 'd4.return_qc',  'badge_type' => 'danger', 'available' => true, 'roles' => ['qc_inspector'], 'permissions' => ['d4.qc.inspect']],
            ['key' => 'd4_qc_params', 'icon' => 'sliders',   'label' => lang('Nav.items.d4_qc_params'), 'url' => 'qc/parameters',         'available' => true, 'roles' => ['qc_inspector'], 'permissions' => ['d4.qc.inspect']],
        ],
    ],
    [
        'label' => lang('Nav.groups.logistics'),
        'items' => [
            ['key' => 'logistics_do',         'icon' => 'truck',   'label' => lang('Nav.items.logistics_do'),         'url' => 'delivery-orders',         'sidebar_badge_key' => 'd4.do_ready',      'badge_type' => 'green', 'available' => true, 'roles' => ['logistics'], 'permissions' => ['d4.do.manage']],
            ['key' => 'logistics_do_confirm', 'icon' => 'approve', 'label' => lang('Nav.items.logistics_do_confirm'), 'url' => 'delivery-orders/confirm', 'sidebar_badge_key' => 'd4.do_in_transit', 'badge_type' => 'blue',  'available' => true, 'roles' => ['logistics'], 'permissions' => ['d4.do.manage']],
        ],
    ],
    [
        'label' => lang('Nav.groups.reports_audit'),
        'items' => [
            ['key' => 'mso_rep_sales',     'icon' => 'chart_bar',  'label' => lang('Nav.items.mso_rep_sales'),     'url' => 'reports/sales',          'available' => true, 'roles' => ['sales', 'manager_sales', 'manajemen'], 'permissions' => ['d1.so.create', 'd1.so.approve', 'd1.so.approve_direksi', 'd1.report.laba_rugi']],
            ['key' => 'mso_rep_so_status', 'icon' => 'chart_pie',  'label' => lang('Nav.items.mso_rep_so_status'), 'url' => 'reports/so-status',      'available' => true, 'roles' => ['sales', 'manager_sales', 'manajemen'], 'permissions' => ['d1.so.create', 'd1.so.approve', 'd1.so.approve_direksi', 'd1.report.laba_rugi']],
            ['key' => 'mso_rep_pnl',       'icon' => 'chart_line', 'label' => lang('Nav.items.mso_rep_pnl'),       'url' => 'reports/profit-loss',    'available' => true, 'roles' => ['manager_sales', 'manajemen'], 'permissions' => ['d1.report.laba_rugi']],
            ['key' => 'mso_rep_hpp',       'icon' => 'gear',       'label' => lang('Nav.items.mso_rep_hpp'),       'url' => 'reports/production-hpp', 'available' => true, 'roles' => ['manager_sales', 'manajemen', 'ppic_manager'], 'permissions' => ['d1.report.laba_rugi', 'd3.ppic.manage']],
            ['key' => 'd3_rep_material',   'icon' => 'chart_bar',  'label' => lang('Nav.items.d3_rep_material'),   'url' => 'reports/material-usage', 'available' => true, 'roles' => ['ppic_manager'], 'permissions' => ['d3.ppic.manage']],
            ['key' => 'mso_audit_logs',    'icon' => 'history',    'label' => lang('Nav.items.mso_audit_logs'),    'url' => 'audit/logs',             'available' => true, 'roles' => ['manager_sales', 'manajemen'], 'permissions' => ['d1.so.approve', 'd1.so.approve_direksi', 'd1.report.laba_rugi']],
            ['key' => 'verify_documents',  'icon' => 'shield',     'label' => lang('Nav.items.verify_documents'),  'url' => 'verify-documents',       'available' => true, 'roles' => ['manager_sales', 'manajemen'], 'permissions' => ['d1.so.approve', 'd1.so.approve_direksi']],
            ['key' => 'audit_log_admin',   'icon' => 'history',    'label' => lang('Nav.items.audit_log_admin'),   'url' => 'admin/logs',             'available' => true, 'roles' => ['admin_master'], 'permissions' => ['sys.master.manage']],
        ],
    ],
];

$isItemActive = static function (array $item, string $activeMenu, string $currentUri, string $currentTab): bool {
    $key = (string) ($item['key'] ?? '');

    if ($activeMenu !== '' && $activeMenu === $key) {
        return true;
    }

    if ($key === 'dash_sales' && in_array($currentUri, ['dashboard/sales', 'sales/dashboard'], true)) {
        return true;
    }

    $rawUrl   = trim((string) ($item['url'] ?? ''), '/');
    $pathOnly = trim((string) parse_url($rawUrl, PHP_URL_PATH), '/');
    $pathOnly = preg_replace('#^index\.php/?#i', '', $pathOnly) ?? $pathOnly;
    $pathOnly = trim($pathOnly, '/');

    if ($pathOnly === '' || $currentUri !== $pathOnly) {
        return false;
    }

    $queryStr = (string) parse_url($rawUrl, PHP_URL_QUERY);
    if ($queryStr !== '') {
        parse_str($queryStr, $queryParams);
        $itemTab = (string) ($queryParams['tab'] ?? '');
        if ($itemTab !== '') {
            return $currentTab === $itemTab;
        }
    }

    return true;
};
?>

<aside class="jfn-sidebar" id="jfnSidebar" aria-label="<?= esc(lang('Nav.sidebar_aria'), 'attr') ?>">
    <a href="<?= esc($dashboardHref) ?>" class="jfn-sidebar-brand" title="Snack Kentang">
        <img src="<?= esc($logoSrc) ?>" alt="Snack Kentang" width="44" height="44" class="ux-bd-0 ux-box-shadow-none ux-bg-transparent">
        <div class="jfn-brand-text">
            <div class="jfn-brand-title">Snack Kentang</div>
            <div class="jfn-brand-subtitle"><?= esc($sidebarSubtitle) ?></div>
        </div>
    </a>

    <nav class="jfn-sidebar-nav">
        <?php $seenCustomUrls = []; ?>
        <?php foreach ($menuGroups as $group): ?>
            <?php
            $visibleItems = [];
            foreach ($group['items'] ?? [] as $item) {
                if ($isBuiltInRole) {
                    if (in_array($roleCode, $item['roles'] ?? [], true)) {
                        $visibleItems[] = $item;
                    }
                } else {
                    $allowedForCustom = ! empty($item['custom_default'])
                        || (! empty($item['permissions']) && array_intersect($userPermissions, (array) $item['permissions']) !== []);
                    if (! $allowedForCustom) {
                        continue;
                    }
                    $itemUrl = (string) ($item['url'] ?? '');
                    if ($itemUrl !== '' && isset($seenCustomUrls[$itemUrl])) {
                        continue;
                    }
                    if ($itemUrl !== '') {
                        $seenCustomUrls[$itemUrl] = true;
                    }
                    $visibleItems[] = $item;
                }
            }
            if ($visibleItems === []) {
                continue;
            }
            ?>
            <div class="jfn-nav-group">
                <div class="jfn-nav-group-label"><?= esc((string) $group['label']) ?></div>
                <ul class="jfn-nav-list">
                    <?php foreach ($visibleItems as $item): ?>
                        <?php
                        $isActive   = $isItemActive($item, $activeMenu, $currentUri, $currentTab);
                        $iconKey    = (string) ($item['icon'] ?? 'dashboard');
                        $iconSvg    = $svgIcons[$iconKey] ?? $svgIcons['dashboard'];
                        $badgeKey        = (string) ($item['badge_key'] ?? '');
                        $sidebarBadgeKey = (string) ($item['sidebar_badge_key'] ?? '');
                        $badgeCount      = 0;
                        if ($sidebarBadgeKey !== '' && array_key_exists($sidebarBadgeKey, $sidebarBadges)) {
                            $badgeCount = max(0, (int) $sidebarBadges[$sidebarBadgeKey]);
                        } elseif ($badgeKey !== '' && isset($badges[$badgeKey])) {
                            $badgeCount = max(0, (int) $badges[$badgeKey]);
                        }
                        $badgeType       = (string) ($item['badge_type'] ?? 'amber');
                        $badgeModClass   = match ($badgeType) {
                            'danger' => 'jfn-nav-badge--danger',
                            'blue'   => 'jfn-nav-badge--blue',
                            'green'  => 'jfn-nav-badge--green',
                            default  => '',
                        };
                        $isLocked        = ! empty($item['locked']);
                        $href            = site_url((string) $item['url']);
                        ?>
                        <li class="jfn-nav-item">
                            <a
                                href="<?= esc($href) ?>"
                                class="jfn-nav-link <?= $isActive ? 'active' : '' ?> <?= $isLocked ? 'is-locked' : '' ?>"
                                title="<?= esc((string) $item['label']) ?>"
                                aria-label="<?= esc((string) $item['label'], 'attr') ?>"
                                <?= $isActive ? 'aria-current="page"' : '' ?>>
                                <span class="jfn-nav-link-inner">
                                    <span class="jfn-nav-icon"><?= $iconSvg ?></span>
                                    <span class="jfn-nav-label"><?= esc((string) $item['label']) ?></span>
                                </span>
                                <?php if ($sidebarBadgeKey !== ''): ?>
                                    <span
                                        class="jfn-nav-badge <?= $badgeModClass ?> <?= $badgeCount > 0 ? 'd-inline-flex' : 'd-none' ?>"
                                        data-sidebar-badge="<?= esc($sidebarBadgeKey, 'attr') ?>"
                                        data-badge-value="<?= $badgeCount ?>"
                                        aria-live="polite">
                                        <?= $badgeCount ?>
                                    </span>
                                <?php elseif ($badgeCount > 0): ?>
                                    <span class="jfn-nav-badge <?= $badgeModClass ?> d-inline-flex">
                                        <?= $badgeCount ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </nav>
</aside>