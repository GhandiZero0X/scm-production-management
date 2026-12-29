<?php

declare(strict_types=1);

use App\Modules\D1\Controllers\DiscountSchemeController;
use App\Modules\D1\Controllers\ManajemenDashboardController;
use App\Modules\D1\Controllers\ManagerDashboardController;
use App\Modules\D1\Controllers\RejectPriceController;
use App\Modules\D1\Controllers\SalesDashboardController;
use App\Modules\D1\Controllers\SalesOrderController;
use App\Modules\D1\Controllers\SalesOrderRejectController;
use App\Modules\D1\Controllers\SalesReturnController;
use App\Modules\D1\Controllers\SellingPriceController;
use App\Modules\D1\Controllers\SoApprovalController;
use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// -----------------------------------------------------------------------------
// Dashboard Sales & Manager SO (Domain D1)
// -----------------------------------------------------------------------------
$routes->get('dashboard/sales', [SalesDashboardController::class, 'index'], [
    'filter' => 'd1_pricing_rbac:err=VAL-019,sales,manager_sales,admin_master',
]);
$routes->get('sales/dashboard', static fn() => redirect()->to(site_url('dashboard/sales')), [
    'filter' => 'd1_pricing_rbac:err=VAL-019,sales,manager_sales,admin_master',
]);

$routes->get('dashboard/manajemen', [ManajemenDashboardController::class, 'index'], [
    'filter' => 'd1_pricing_rbac:err=VAL-019,manajemen,admin_master',
]);
$routes->get('manajemen/dashboard', static fn() => redirect()->to(site_url('dashboard/manajemen')), [
    'filter' => 'd1_pricing_rbac:err=VAL-019,manajemen,admin_master',
]);

$routes->get('dashboard/manager-so', [ManagerDashboardController::class, 'index'], [
    'filter' => 'd1_pricing_rbac:err=VAL-019,manager_sales,manajemen,admin_master',
]);
$routes->get('manager-so/dashboard', static fn() => redirect()->to(site_url('dashboard/manager-so')), [
    'filter' => 'd1_pricing_rbac:err=VAL-019,manager_sales,manajemen,admin_master',
]);

// -----------------------------------------------------------------------------
// Master Margin Jual Standar (UC-03 / FR-D1-01)
// RBAC: Tulis hanya manager_sales; admin_master tidak memiliki akses harga/diskon
// -----------------------------------------------------------------------------
$routes->group('master/selling-prices', static function (RouteCollection $routes): void {
    $readFilter  = 'd1_pricing_rbac:err=VAL-019,sales,manager_sales,ppic_manager,production,warehouse,qc_inspector,logistics';
    $writeFilter = 'd1_pricing_rbac:err=VAL-019,manager_sales';

    $routes->get('/', [SellingPriceController::class, 'index'], ['filter' => $readFilter]);
    $routes->get('preview', [SellingPriceController::class, 'preview'], ['filter' => $readFilter]);
    $routes->get('export-excel', [SellingPriceController::class, 'exportExcel'], ['filter' => $readFilter]);
    $routes->get('export-csv', [SellingPriceController::class, 'exportExcel'], ['filter' => $readFilter]);
    $routes->get('create', [SellingPriceController::class, 'create'], ['filter' => $writeFilter]);
    $routes->post('/', [SellingPriceController::class, 'store'], ['filter' => $writeFilter]);
    $routes->get('(:num)/edit', [SellingPriceController::class, 'edit'], ['filter' => $writeFilter]);
    $routes->match(['post', 'put', 'patch'], '(:num)', [SellingPriceController::class, 'update'], ['filter' => $writeFilter]);
    $routes->match(['post', 'put', 'patch'], '(:num)/toggle-status', [SellingPriceController::class, 'toggleStatus'], ['filter' => $writeFilter]);
    $routes->delete('(:num)', [SellingPriceController::class, 'deactivate'], ['filter' => $writeFilter]);
});

// -----------------------------------------------------------------------------
// Master Harga Khusus Reject (UC-05 / FR-D1-04)
// RBAC: manager_sales (CRUD), sales (R); admin_master tidak memiliki akses
// -----------------------------------------------------------------------------
$routes->group('master/reject-prices', static function (RouteCollection $routes): void {
    $readFilter   = 'd1_pricing_rbac:err=VAL-029,manager_sales,sales';
    $writeFilter  = 'd1_pricing_rbac:err=VAL-029,manager_sales';
    $deleteFilter = 'd1_pricing_rbac:err=VAL-029,manager_sales';

    $routes->get('/', [RejectPriceController::class, 'index'], ['filter' => $readFilter]);
    $routes->get('export-excel', [RejectPriceController::class, 'exportExcel'], ['filter' => $readFilter]);
    $routes->get('export-csv', [RejectPriceController::class, 'exportExcel'], ['filter' => $readFilter]);
    $routes->get('create', [RejectPriceController::class, 'create'], ['filter' => $writeFilter]);
    $routes->post('/', [RejectPriceController::class, 'store'], ['filter' => $writeFilter]);
    $routes->get('(:num)/edit', [RejectPriceController::class, 'edit'], ['filter' => $writeFilter]);
    $routes->match(['post', 'put', 'patch'], '(:num)', [RejectPriceController::class, 'update'], ['filter' => $writeFilter]);
    $routes->match(['post', 'put', 'patch'], '(:num)/toggle-status', [RejectPriceController::class, 'toggleStatus'], ['filter' => $deleteFilter]);
    $routes->delete('(:num)', [RejectPriceController::class, 'delete'], ['filter' => $deleteFilter]);
});

// -----------------------------------------------------------------------------
// Master Skema Diskon Bertingkat (UC-05 / FR-D1-02)
// RBAC: manager_sales (CRUD), sales (R); admin_master tidak memiliki akses
// -----------------------------------------------------------------------------
$routes->group('master/discount-schemes', static function (RouteCollection $routes): void {
    $readFilter   = 'd1_pricing_rbac:err=VAL-029,manager_sales,sales';
    $writeFilter  = 'd1_pricing_rbac:err=VAL-029,manager_sales';
    $deleteFilter = 'd1_pricing_rbac:err=VAL-029,manager_sales';

    $routes->get('/', [DiscountSchemeController::class, 'index'], ['filter' => $readFilter]);
    $routes->match(['get', 'post'], 'simulate', [DiscountSchemeController::class, 'simulate'], ['filter' => $readFilter]);
    $routes->get('export-excel', [DiscountSchemeController::class, 'exportExcel'], ['filter' => $readFilter]);
    $routes->get('export-csv', [DiscountSchemeController::class, 'exportExcel'], ['filter' => $readFilter]);
    $routes->get('create', [DiscountSchemeController::class, 'create'], ['filter' => $writeFilter]);
    $routes->post('/', [DiscountSchemeController::class, 'store'], ['filter' => $writeFilter]);
    $routes->get('(:num)', [DiscountSchemeController::class, 'show'], ['filter' => $readFilter]);
    $routes->get('(:num)/edit', [DiscountSchemeController::class, 'edit'], ['filter' => $writeFilter]);
    $routes->match(['post', 'put', 'patch'], '(:num)', [DiscountSchemeController::class, 'update'], ['filter' => $writeFilter]);
    $routes->match(['post', 'put', 'patch'], '(:num)/toggle-status', [DiscountSchemeController::class, 'toggleStatus'], ['filter' => $deleteFilter]);
    $routes->delete('(:num)', [DiscountSchemeController::class, 'delete'], ['filter' => $deleteFilter]);
});

// -----------------------------------------------------------------------------
// Alias Rute Lintas Peran (Sinkronisasi sidebar.php)
// -----------------------------------------------------------------------------
$routes->get('admin/selling-prices', static fn() => redirect()->to(site_url('master/selling-prices')), ['filter' => 'd1_pricing_rbac:err=VAL-019,manager_sales']);
$routes->get('admin/reject-prices', static fn() => redirect()->to(site_url('master/reject-prices')), ['filter' => 'd1_pricing_rbac:err=VAL-029,manager_sales']);
$routes->get('admin/discount-schemes', static fn() => redirect()->to(site_url('master/discount-schemes')), ['filter' => 'd1_pricing_rbac:err=VAL-029,manager_sales']);

$routes->get('manager-so/selling-prices', static fn() => redirect()->to(site_url('master/selling-prices')), ['filter' => 'd1_pricing_rbac:err=VAL-019,manager_sales']);
$routes->get('manager-so/discount-schemes', static fn() => redirect()->to(site_url('master/discount-schemes')), ['filter' => 'd1_pricing_rbac:err=VAL-029,manager_sales']);
$routes->get('manager-so/reject-prices', static fn() => redirect()->to(site_url('master/reject-prices')), ['filter' => 'd1_pricing_rbac:err=VAL-029,manager_sales']);

$routes->get('sales/master/discount-schemes', static fn() => redirect()->to(site_url('master/discount-schemes')), ['filter' => 'd1_pricing_rbac:err=VAL-029,manager_sales,sales']);
$routes->get('sales/master/reject-prices', static fn() => redirect()->to(site_url('master/reject-prices')), ['filter' => 'd1_pricing_rbac:err=VAL-029,manager_sales,sales']);

// Master Data Read-Only untuk Sales Staff (UC-03 / FR-D1-01) — memakai ulang controller Admin
$routes->get('sales/master/customers', '\Modules\Core\Controllers\Admin\CustomerMasterController::index', ['filter' => 'd1_pricing_rbac:err=VAL-019,admin_master,sales,manager_sales,manajemen,ppic_manager,production,warehouse,qc_inspector,logistics']);
$routes->get('sales/master/items-fg', '\Modules\Core\Controllers\Admin\ItemMasterController::index', ['filter' => 'd1_pricing_rbac:err=VAL-019,admin_master,sales,manager_sales,ppic_manager,production,warehouse,qc_inspector,logistics']);
$routes->get('sales/master/unit-conversions', '\Modules\Core\Controllers\Admin\UnitConversionController::index', ['filter' => 'd1_pricing_rbac:err=VAL-019,admin_master,sales,manager_sales,ppic_manager,production,warehouse,qc_inspector,logistics']);

// Laporan Penjualan & Status Pemenuhan SO (UC-26 / FR-D1-10 & FR-D1-13)
$routes->get('reports/sales', 'SalesReportController::sales', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,sales,manager_sales,manajemen,admin_master']);
$routes->get('reports/sales/export-pdf', 'SalesReportController::exportSalesPdf', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,sales,manager_sales,manajemen,admin_master']);
$routes->get('reports/sales/export-excel', 'SalesReportController::exportSalesExcel', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,sales,manager_sales,manajemen,admin_master']);
$routes->get('reports/sales/export-csv', 'SalesReportController::exportSalesExcel', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,sales,manager_sales,manajemen,admin_master']);
$routes->get('reports/so-status', 'SalesReportController::soStatus', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,sales,manager_sales,manajemen,admin_master']);
$routes->get('reports/so-status/export-pdf', 'SalesReportController::exportSoStatusPdf', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,sales,manager_sales,manajemen,admin_master']);
$routes->get('reports/so-status/export-excel', 'SalesReportController::exportSoStatusExcel', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,sales,manager_sales,manajemen,admin_master']);
$routes->get('reports/so-status/export-csv', 'SalesReportController::exportSoStatusExcel', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,sales,manager_sales,manajemen,admin_master']);
$routes->get('reports/profit-loss', 'SalesReportController::profitLoss', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,manager_sales,manajemen,admin_master']);
$routes->get('reports/profit-loss/export-pdf', 'SalesReportController::exportProfitLossPdf', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,manager_sales,manajemen,admin_master']);
$routes->get('reports/profit-loss/export-excel', 'SalesReportController::exportProfitLossExcel', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,manager_sales,manajemen,admin_master']);
$routes->get('reports/profit-loss/export-csv', 'SalesReportController::exportProfitLossExcel', ['namespace' => 'App\Modules\D1\Controllers', 'filter' => 'd1_pricing_rbac:err=VAL-003,manager_sales,manajemen,admin_master']);

// -----------------------------------------------------------------------------
// Sales Order, SO Reject (SO-REJ), Retur (RET) & Approval
// -----------------------------------------------------------------------------
$routes->group('sales', [
    'namespace' => 'App\Modules\D1\Controllers',
    'filter'    => 'd1_pricing_rbac:err=VAL-019,sales,manager_sales,manajemen,admin_master',
], static function (RouteCollection $routes): void {
    $routes->get('orders', 'SalesOrderController::index');
    $routes->get('orders/create', 'SalesOrderController::create');
    $routes->post('orders', 'SalesOrderController::store');
    $routes->get('orders/reject/create', 'SalesOrderRejectController::create');
    $routes->post('orders/reject', 'SalesOrderRejectController::store');
    $routes->get('orders/export-excel', 'SalesOrderController::exportExcel');
    $routes->get('orders/export-csv', 'SalesOrderController::exportExcel');
    $routes->get('orders/export-pdf', 'SalesOrderController::exportPdf');
    $routes->get('orders/(:num)/export-pdf', 'SalesOrderController::exportDetailPdf/$1');
    $routes->get('orders/(:num)', 'SalesOrderController::show/$1');
    $routes->get('orders/(:num)/edit', 'SalesOrderController::edit/$1');
    $routes->post('orders/(:num)/update', 'SalesOrderController::update/$1');
    $routes->post('orders/(:num)/submit', 'SalesOrderController::submit/$1');
    $routes->post('orders/(:num)/confirm-dp', 'PaymentConfirmationController::confirmOrderDp/$1');
    $routes->post('orders/(:num)/refund-dp', 'PaymentConfirmationController::refundOrderDp/$1');
    $routes->post('payments/do/(:num)/confirm', 'PaymentConfirmationController::confirmDoPayment/$1');
    $routes->get('payments/(:num)/proof', 'PaymentConfirmationController::downloadProof/$1');

    $routes->get('returns', 'SalesReturnController::index');
    $routes->get('returns/create', 'SalesReturnController::create');
    $routes->post('returns', 'SalesReturnController::store');
    $routes->get('returns/(:num)/export-pdf', 'SalesReturnController::exportDetailPdf/$1');
    $routes->get('returns/(:num)', 'SalesReturnController::show/$1');
});

$routes->group('manager-so', [
    'namespace' => 'App\Modules\D1\Controllers',
    'filter'    => 'd1_pricing_rbac:err=VAL-019,manager_sales,manajemen,admin_master',
], static function (RouteCollection $routes): void {
    $routes->get('sales-orders', 'SalesOrderController::index');
    $routes->get('so-approval', 'SoApprovalController::index');
    $routes->get('so-approval/(:num)', 'SalesOrderController::show/$1');
    $routes->post('so-approval/(:num)/decide', 'SoApprovalController::decide/$1');

    $routes->get('return-approval', 'SalesReturnController::approvalQueue');
    $routes->get('return-approval/(:num)', 'SalesReturnController::show/$1');
    $routes->post('return-approval/(:num)/approve', 'SalesReturnController::approve/$1');
});

$routes->group('api/v1', ['namespace' => 'App\Modules\D1\Controllers\Api', 'filter' => 'auth'], static function (RouteCollection $routes): void {
    // API-04 & API-05: Sales Orders
    $routes->get('sales-orders', 'SalesOrderApiController::index');
    $routes->get('sales-orders/(:num)', 'SalesOrderApiController::show/$1');
    $routes->patch('sales-orders/(:num)/delivery-progress', 'SalesOrderApiController::updateDeliveryProgress/$1');

    // API-06 & API-07: Sales Returns
    $routes->get('returns', 'SalesOrderApiController::returnsIndex');
    $routes->get('returns/(:num)', 'SalesOrderApiController::returnShow/$1');
    $routes->patch('returns/(:num)/status', 'SalesOrderApiController::updateReturnStatus/$1');
});

// API Tambahan (bukan nomor kontrak): buat dan ajukan Sales Order,
// antrean dan keputusan approval Manager SO. Grup terpisah tanpa
// filter grup agar filter permission per route tidak tertimpa.
$routes->group('api/v1', ['namespace' => 'App\Modules\D1\Controllers\Api'], static function (RouteCollection $routes): void {
    $routes->post('sales-orders', 'SalesOrderApiController::store', ['filter' => 'auth:d1.so.create']);
    $routes->post('sales-orders/(:num)/submit', 'SalesOrderApiController::submit/$1', ['filter' => 'auth:d1.so.create']);
    $routes->get('sales-orders/approval-queue', 'SalesOrderApiController::approvalQueue', ['filter' => 'auth:d1.so.approve']);
    $routes->match(['post', 'patch'], 'sales-orders/(:num)/approve', 'SalesOrderApiController::approve/$1', ['filter' => 'auth:any,d1.so.approve,d1.so.approve_direksi']);
    $routes->match(['post', 'patch'], 'sales-orders/(:num)/decide', 'SalesOrderApiController::decide/$1', ['filter' => 'auth:any,d1.so.approve,d1.so.approve_direksi']);
    // SO Reject dibuat Sales, retur diajukan Sales dan di-ACC Manager SO.
    $routes->post('sales-orders/reject', 'SalesOrderApiController::rejectStore', ['filter' => 'auth:d1.so.create']);
    $routes->post('returns', 'SalesOrderApiController::returnStore', ['filter' => 'auth:d1.so.create']);
    $routes->get('returns/approval-queue', 'SalesOrderApiController::returnApprovalQueue', ['filter' => 'auth:d1.so.approve']);
    $routes->match(['post', 'patch'], 'returns/(:num)/approve', 'SalesOrderApiController::returnApprove/$1', ['filter' => 'auth:d1.so.approve']);
});
