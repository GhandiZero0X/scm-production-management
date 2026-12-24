<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('admin', ['filter' => 'admin_master'], static function (RouteCollection $routes) {
    $routes->get('/', '\Modules\Core\Controllers\Admin\UserMasterController::index', ['as' => 'admin.home']);

    // UC-02: Master Pengguna
    $routes->get('users', '\Modules\Core\Controllers\Admin\UserMasterController::index', ['as' => 'admin.users.index']);
    $routes->get('users/create', '\Modules\Core\Controllers\Admin\UserMasterController::create', ['as' => 'admin.users.create']);
    $routes->post('users', '\Modules\Core\Controllers\Admin\UserMasterController::store', ['as' => 'admin.users.store']);
    $routes->get('users/(:num)/edit', '\Modules\Core\Controllers\Admin\UserMasterController::edit/$1', ['as' => 'admin.users.edit']);
    $routes->post('users/(:num)', '\Modules\Core\Controllers\Admin\UserMasterController::update/$1', ['as' => 'admin.users.update']);
    $routes->post('users/(:num)/toggle-status', '\Modules\Core\Controllers\Admin\UserMasterController::toggleStatus/$1', ['as' => 'admin.users.toggle']);
    $routes->post('users/(:num)/unlock', '\Modules\Core\Controllers\Admin\UserMasterController::unlock/$1', ['as' => 'admin.users.unlock']);
    $routes->post('users/(:num)/reset-totp', '\Modules\Core\Controllers\Admin\UserMasterController::resetTotp/$1', ['as' => 'admin.users.reset_totp']);
    $routes->post('users/(:num)/regenerate-recovery-codes', '\Modules\Core\Controllers\Admin\UserMasterController::regenerateRecoveryCodes/$1', ['as' => 'admin.users.regenerate_recovery']);
    $routes->get('users/export-csv', '\Modules\Core\Controllers\Admin\UserMasterController::exportCsv', ['as' => 'admin.users.export']);
    $routes->get('users/export-excel', '\Modules\Core\Controllers\Admin\UserMasterController::exportCsv', ['as' => 'admin.users.export_excel']);

    // UC-02: Level & Hak Akses (Master Role CRUD)
    $routes->get('roles', '\Modules\Core\Controllers\Admin\RolePermissionController::index', ['as' => 'admin.roles.index']);
    $routes->get('roles/create', '\Modules\Core\Controllers\Admin\RolePermissionController::create', ['as' => 'admin.roles.create']);
    $routes->post('roles', '\Modules\Core\Controllers\Admin\RolePermissionController::store', ['as' => 'admin.roles.store']);
    $routes->get('roles/(:num)/edit', '\Modules\Core\Controllers\Admin\RolePermissionController::edit/$1', ['as' => 'admin.roles.edit']);
    $routes->post('roles/(:num)', '\Modules\Core\Controllers\Admin\RolePermissionController::update/$1', ['as' => 'admin.roles.update']);
    $routes->post('roles/(:num)/delete', '\Modules\Core\Controllers\Admin\RolePermissionController::delete/$1', ['as' => 'admin.roles.delete']);
    $routes->get('roles/(:num)/permissions', '\Modules\Core\Controllers\Admin\RolePermissionController::editPermissions/$1', ['as' => 'admin.roles.permissions']);
    $routes->post('roles/(:num)/permissions', '\Modules\Core\Controllers\Admin\RolePermissionController::updatePermissions/$1', ['as' => 'admin.roles.permissions.save']);
    $routes->get('roles/export-csv', '\Modules\Core\Controllers\Admin\RolePermissionController::exportCsv', ['as' => 'admin.roles.export']);
    $routes->get('roles/export-excel', '\Modules\Core\Controllers\Admin\RolePermissionController::exportCsv', ['as' => 'admin.roles.export_excel']);

    // UC-28/UC-29: Master Log Activity
    $routes->get('logs', '\Modules\Core\Controllers\Admin\AuditLogController::index', ['as' => 'admin.logs.index']);
    $routes->get('logs/export-csv', '\Modules\Core\Controllers\Admin\AuditLogController::exportExcel', ['as' => 'admin.logs.export']);
    $routes->get('logs/export-excel', '\Modules\Core\Controllers\Admin\AuditLogController::exportExcel', ['as' => 'admin.logs.export_excel']);
    $routes->get('logs/export-pdf', '\Modules\Core\Controllers\Admin\AuditLogController::exportPdf', ['as' => 'admin.logs.export_pdf']);
    $routes->get('logs/export/csv', '\Modules\Core\Controllers\Admin\AuditLogController::exportExcel', ['as' => 'admin.logs.export.csv']);
    $routes->get('logs/export/xlsx', '\Modules\Core\Controllers\Admin\AuditLogController::exportExcel', ['as' => 'admin.logs.export.xlsx']);
    $routes->get('logs/export/pdf', '\Modules\Core\Controllers\Admin\AuditLogController::exportPdf', ['as' => 'admin.logs.export.pdf']);
    $routes->get('logs/export', '\Modules\Core\Controllers\Admin\AuditLogController::export', ['as' => 'admin.logs.export.auto']);

    // UC-03: Master Satuan
    $routes->get('units', '\Modules\Core\Controllers\Admin\UnitMasterController::index', ['as' => 'admin.units.index']);
    $routes->get('units/create', '\Modules\Core\Controllers\Admin\UnitMasterController::create', ['as' => 'admin.units.create']);
    $routes->post('units', '\Modules\Core\Controllers\Admin\UnitMasterController::store', ['as' => 'admin.units.store']);
    $routes->get('units/(:num)/edit', '\Modules\Core\Controllers\Admin\UnitMasterController::edit/$1', ['as' => 'admin.units.edit']);
    $routes->post('units/(:num)', '\Modules\Core\Controllers\Admin\UnitMasterController::update/$1', ['as' => 'admin.units.update']);
    $routes->post('units/(:num)/toggle-status', '\Modules\Core\Controllers\Admin\UnitMasterController::toggleStatus/$1', ['as' => 'admin.units.toggle']);
    $routes->get('units/export-csv', '\Modules\Core\Controllers\Admin\UnitMasterController::exportCsv', ['as' => 'admin.units.export']);
    $routes->get('units/export-excel', '\Modules\Core\Controllers\Admin\UnitMasterController::exportCsv', ['as' => 'admin.units.export_excel']);

    // UC-03: Master Customer
    $routes->get('customers', '\Modules\Core\Controllers\Admin\CustomerMasterController::index', ['as' => 'admin.customers.index']);
    $routes->get('customers/create', '\Modules\Core\Controllers\Admin\CustomerMasterController::create', ['as' => 'admin.customers.create']);
    $routes->post('customers', '\Modules\Core\Controllers\Admin\CustomerMasterController::store', ['as' => 'admin.customers.store']);
    $routes->get('customers/(:num)/edit', '\Modules\Core\Controllers\Admin\CustomerMasterController::edit/$1', ['as' => 'admin.customers.edit']);
    $routes->post('customers/(:num)', '\Modules\Core\Controllers\Admin\CustomerMasterController::update/$1', ['as' => 'admin.customers.update']);
    $routes->post('customers/(:num)/toggle-status', '\Modules\Core\Controllers\Admin\CustomerMasterController::toggleStatus/$1', ['as' => 'admin.customers.toggle']);
    $routes->get('customers/export-csv', '\Modules\Core\Controllers\Admin\CustomerMasterController::exportCsv', ['as' => 'admin.customers.export']);
    $routes->get('customers/export-excel', '\Modules\Core\Controllers\Admin\CustomerMasterController::exportCsv', ['as' => 'admin.customers.export_excel']);

    // UC-03: Master Item
    $routes->get('items', '\Modules\Core\Controllers\Admin\ItemMasterController::index', ['as' => 'admin.items.index']);
    $routes->get('items/create', '\Modules\Core\Controllers\Admin\ItemMasterController::create', ['as' => 'admin.items.create']);
    $routes->post('items', '\Modules\Core\Controllers\Admin\ItemMasterController::store', ['as' => 'admin.items.store']);
    $routes->get('items/(:num)/edit', '\Modules\Core\Controllers\Admin\ItemMasterController::edit/$1', ['as' => 'admin.items.edit']);
    $routes->post('items/(:num)', '\Modules\Core\Controllers\Admin\ItemMasterController::update/$1', ['as' => 'admin.items.update']);
    $routes->post('items/(:num)/toggle-status', '\Modules\Core\Controllers\Admin\ItemMasterController::toggleStatus/$1', ['as' => 'admin.items.toggle']);
    $routes->get('items/export-csv', '\Modules\Core\Controllers\Admin\ItemMasterController::exportCsv', ['as' => 'admin.items.export']);
    $routes->get('items/export-excel', '\Modules\Core\Controllers\Admin\ItemMasterController::exportCsv', ['as' => 'admin.items.export_excel']);

    // UC-03: Konversi Satuan Jual
    $routes->get('unit-conversions', '\Modules\Core\Controllers\Admin\UnitConversionController::index', ['as' => 'admin.unit_conversions.index']);
    $routes->get('unit-conversions/create', '\Modules\Core\Controllers\Admin\UnitConversionController::create', ['as' => 'admin.unit_conversions.create']);
    $routes->post('unit-conversions', '\Modules\Core\Controllers\Admin\UnitConversionController::store', ['as' => 'admin.unit_conversions.store']);
    $routes->get('unit-conversions/(:num)/edit', '\Modules\Core\Controllers\Admin\UnitConversionController::edit/$1', ['as' => 'admin.unit_conversions.edit']);
    $routes->post('unit-conversions/(:num)', '\Modules\Core\Controllers\Admin\UnitConversionController::update/$1', ['as' => 'admin.unit_conversions.update']);
    $routes->post('unit-conversions/(:num)/toggle-status', '\Modules\Core\Controllers\Admin\UnitConversionController::toggleStatus/$1', ['as' => 'admin.unit_conversions.toggle']);
    $routes->get('unit-conversions/export-csv', '\Modules\Core\Controllers\Admin\UnitConversionController::exportCsv', ['as' => 'admin.unit_conversions.export']);
    $routes->get('unit-conversions/export-excel', '\Modules\Core\Controllers\Admin\UnitConversionController::exportCsv', ['as' => 'admin.unit_conversions.export_excel']);
    $routes->get('conversions', static fn() => redirect()->to(site_url('admin/unit-conversions')));

    // UC-29: Layanan Export CSV Master Data Terpadu (Admin Master Data)
    $routes->get('export/(:segment)', '\Modules\Core\Controllers\Admin\MasterDataExportController::export/$1', ['as' => 'admin.master.export']);
    $routes->get('export/(:segment)/(:segment)', '\Modules\Core\Controllers\Admin\MasterDataExportController::exportWithFormat/$1/$2', ['as' => 'admin.master.export.format']);
});

$routes->post('master/users/(:num)/reset-totp', '\Modules\Core\Controllers\Admin\UserMasterController::resetTotp/$1', ['filter' => 'admin_master', 'as' => 'master.users.reset_totp']);

// Detail Kredit Customer, Ubah credit_limit permanen (Direksi/Manajemen Pimpinan), & Limit Sementara (Manager Sales & Direksi)
$routes->get('master/customers/(:num)/credit', '\Modules\Core\Controllers\Admin\CustomerMasterController::edit/$1', ['filter' => 'd1_pricing_rbac:err=VAL-029,manager_sales,manajemen', 'as' => 'master.customers.credit']);
$routes->post('master/customers/(:num)/credit-limit', '\Modules\Core\Controllers\Admin\CustomerMasterController::updateCreditLimit/$1', ['filter' => 'd1_pricing_rbac:err=VAL-029,manajemen', 'as' => 'master.customers.credit_limit']);
$routes->post('master/customers/(:num)/temp-credit-limit', '\Modules\Core\Controllers\Admin\CustomerMasterController::updateTempCreditLimit/$1', ['filter' => 'd1_pricing_rbac:err=VAL-029,manager_sales,manajemen', 'as' => 'master.customers.temp_credit_limit']);
$routes->post('master/customers/(:num)/temp-credit-limit/end', '\Modules\Core\Controllers\Admin\CustomerMasterController::endTempCreditLimit/$1', ['filter' => 'd1_pricing_rbac:err=VAL-029,manager_sales,manajemen', 'as' => 'master.customers.temp_credit_limit.end']);

$routes->group('master/export', ['filter' => 'auth'], static function (RouteCollection $routes) {
    $routes->get('(:segment)', '\Modules\Core\Controllers\Admin\MasterDataExportController::export/$1', ['as' => 'master.export']);
    $routes->get('(:segment)/(:segment)', '\Modules\Core\Controllers\Admin\MasterDataExportController::exportWithFormat/$1/$2', ['as' => 'master.export.format']);
});

$routes->group('audit', ['filter' => 'auth'], static function (RouteCollection $routes) {
    $routes->get('logs', '\Modules\Core\Controllers\Admin\AuditLogController::index', ['as' => 'audit.logs.index']);
    $routes->get('logs/export-csv', '\Modules\Core\Controllers\Admin\AuditLogController::exportExcel', ['as' => 'audit.logs.export']);
    $routes->get('logs/export-excel', '\Modules\Core\Controllers\Admin\AuditLogController::exportExcel', ['as' => 'audit.logs.export_excel']);
    $routes->get('logs/export-pdf', '\Modules\Core\Controllers\Admin\AuditLogController::exportPdf', ['as' => 'audit.logs.export_pdf']);
    $routes->get('logs/export/csv', '\Modules\Core\Controllers\Admin\AuditLogController::exportExcel', ['as' => 'audit.logs.export.csv']);
    $routes->get('logs/export/xlsx', '\Modules\Core\Controllers\Admin\AuditLogController::exportExcel', ['as' => 'audit.logs.export.xlsx']);
    $routes->get('logs/export/pdf', '\Modules\Core\Controllers\Admin\AuditLogController::exportPdf', ['as' => 'audit.logs.export.pdf']);
    $routes->get('logs/export', '\Modules\Core\Controllers\Admin\AuditLogController::export', ['as' => 'audit.logs.export.auto']);
});

// Verifikasi Dokumen (khusus Manager Sales & Direksi/Manajemen)
$routes->group('verify-documents', ['filter' => 'd1_pricing_rbac:err=VAL-029,manager_sales,manajemen'], static function (RouteCollection $routes) {
    $routes->get('/', '\Modules\Core\Controllers\DocumentVerificationPageController::index', ['as' => 'verify.documents.index']);
    $routes->post('check', '\Modules\Core\Controllers\DocumentVerificationPageController::checkUpload', ['as' => 'verify.documents.check']);
    $routes->get('pdf/(:segment)/(:num)', '\Modules\Core\Controllers\DocumentVerificationPageController::officialPdf/$1/$2', ['as' => 'verify.documents.pdf']);
});

$routes->group('api/v1', ['filter' => 'admin_master'], static function (RouteCollection $routes) {
    $routes->get('roles/(:num)/permissions', '\Modules\Core\Controllers\Api\V1\RbacApiController::rolePermissions/$1');
    $routes->put('roles/(:num)/permissions', '\Modules\Core\Controllers\Api\V1\RbacApiController::syncRolePermissions/$1');
});

$routes->group('api/v1', ['filter' => 'auth'], static function (RouteCollection $routes) {
    // API-01 & API-02: Master Log Activity (Append-Only)
    $routes->get('logs/activities', '\Modules\Core\Controllers\Api\V1\AuditLogApiController::index');
    $routes->get('logs/activities/(:num)', '\Modules\Core\Controllers\Api\V1\AuditLogApiController::show/$1');
    $routes->post('logs/activities', '\Modules\Core\Controllers\Api\V1\AuditLogApiController::store');
    $routes->match(['put', 'patch', 'delete'], 'logs/activities', '\Modules\Core\Controllers\Api\V1\AuditLogApiController::mutationForbidden');
    $routes->match(['put', 'patch', 'delete'], 'logs/activities/(:num)', '\Modules\Core\Controllers\Api\V1\AuditLogApiController::mutationForbidden/$1');

    // API-03: Document Sequences
    $routes->post('system/document-sequences/next', '\Modules\Core\Controllers\Api\V1\DocumentSequenceApiController::next');

    // Notifikasi real lintas peran
    $routes->get('notifications', '\Modules\Core\Controllers\Api\V1\NotificationApiController::index');
});

// Unified real-time pop-up notifications (8 operational roles, backward compatible with /d2/notifications/poll)
$routes->get('notifications/poll', '\Modules\Core\Controllers\RoleNotificationController::poll', [
    'filter' => 'auth',
]);

// API Tambahan (bukan nomor kontrak): master data baca dan buat customer
// untuk alur customer -> Sales Order -> approval. Menurut rules.md,
// Master Data adalah cakupan SYS/Core, sama seperti controller web
// Admin CustomerMaster, ItemMaster, dan UnitConversion di module ini,
// jadi route API-nya juga didaftarkan di Core, bukan di D1. D1 hanya
// membaca customer untuk Sales Order. Baca memakai filter peran
// operasional yang sama dengan route web sales/master/*, buat customer
// untuk Sales (d1.so.create) dan Admin Master (sys.master.manage,
// pengelola master customer di web).
$routes->group('api/v1', static function (RouteCollection $routes) {
    $masterReadFilter = 'd1_pricing_rbac:err=VAL-019,admin_master,sales,manager_sales,ppic_manager,production,warehouse,qc_inspector,logistics';

    $routes->get('customers', '\Modules\Core\Controllers\Api\V1\MasterDataApiController::customersIndex', ['filter' => $masterReadFilter]);
    $routes->get('customers/(:num)', '\Modules\Core\Controllers\Api\V1\MasterDataApiController::customerShow/$1', ['filter' => $masterReadFilter]);
    $routes->post('customers', '\Modules\Core\Controllers\Api\V1\MasterDataApiController::customerStore', ['filter' => 'auth:any,d1.so.create,sys.master.manage']);
    $routes->get('master/items-fg', '\Modules\Core\Controllers\Api\V1\MasterDataApiController::itemsFgIndex', ['filter' => $masterReadFilter]);
    $routes->get('master/unit-conversions', '\Modules\Core\Controllers\Api\V1\MasterDataApiController::unitConversionsIndex', ['filter' => $masterReadFilter]);
});
