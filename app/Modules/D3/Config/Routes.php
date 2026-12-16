<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('dashboard/ppic', 'Dashboard::role/ppic', ['filter' => 'auth']);
$routes->get('dashboard/production', 'Dashboard::role/production', ['filter' => 'auth']);

$routes->get('master/standard-costs', '\App\Modules\D3\Controllers\StandardCosts::index', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage,sys.master.manage']);
$routes->get('master/standard-costs/create', '\App\Modules\D3\Controllers\StandardCosts::create', ['filter' => 'auth:any,d3.ppic.manage,sys.master.manage']);
$routes->post('master/standard-costs', '\App\Modules\D3\Controllers\StandardCosts::store', ['filter' => 'auth:any,d3.ppic.manage,sys.master.manage']);
$routes->get('master/standard-costs/export.csv', '\App\Modules\D3\Controllers\StandardCosts::exportCsv', ['filter' => 'auth:any,d3.ppic.manage,sys.master.manage']);
$routes->get('master/standard-costs/export.pdf', '\App\Modules\D3\Controllers\StandardCosts::exportPdf', ['filter' => 'auth:d3.ppic.manage']);
$routes->get('master/standard-costs/(:num)', '\App\Modules\D3\Controllers\StandardCosts::detail/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage,sys.master.manage']);
$routes->get('master/standard-costs/(:num)/edit', '\App\Modules\D3\Controllers\StandardCosts::edit/$1', ['filter' => 'auth:any,d3.ppic.manage,sys.master.manage']);
$routes->post('master/standard-costs/(:num)/update', '\App\Modules\D3\Controllers\StandardCosts::update/$1', ['filter' => 'auth:any,d3.ppic.manage,sys.master.manage']);

$routes->get('production/bom', '\App\Modules\D3\Controllers\Bom::index', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/create', '\App\Modules\D3\Controllers\Bom::create', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('production/bom', '\App\Modules\D3\Controllers\Bom::store', ['filter' => 'auth:d3.ppic.manage']);
$routes->get('production/bom/export.csv', '\App\Modules\D3\Controllers\Bom::exportCsv', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/export.pdf', '\App\Modules\D3\Controllers\Bom::exportPdf', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/(:num)', '\App\Modules\D3\Controllers\Bom::detail/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/(:num)/edit', '\App\Modules\D3\Controllers\Bom::edit/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('production/bom/(:num)/update', '\App\Modules\D3\Controllers\Bom::update/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('production/bom/(:num)/toggle', '\App\Modules\D3\Controllers\Bom::toggle/$1', ['filter' => 'auth:d3.ppic.manage']);

$routes->get('api/v1/ppic/standard-costs', '\App\Modules\D3\Controllers\Api\PpicController::standardCosts', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage,sys.master.manage']);
$routes->get('api/v1/ppic/standard-costs/item/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::standardCostItem/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage,sys.master.manage']);
$routes->post('api/v1/ppic/standard-costs', '\App\Modules\D3\Controllers\Api\PpicController::createStandardCost', ['filter' => 'auth:any,d3.ppic.manage,sys.master.manage']);
$routes->put('api/v1/ppic/standard-costs/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::updateStandardCost/$1', ['filter' => 'auth:any,d3.ppic.manage,sys.master.manage']);
$routes->patch('api/v1/ppic/standard-costs/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::updateStandardCost/$1', ['filter' => 'auth:any,d3.ppic.manage,sys.master.manage']);
$routes->get('api/v1/ppic/bom', '\App\Modules\D3\Controllers\Api\PpicController::bom', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('api/v1/ppic/bom/product/(:num)/estimate', '\App\Modules\D3\Controllers\Api\PpicController::bomEstimate/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('api/v1/ppic/bom/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::bomDetail/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->post('api/v1/ppic/bom', '\App\Modules\D3\Controllers\Api\PpicController::createBom', ['filter' => 'auth:d3.ppic.manage']);
$routes->put('api/v1/ppic/bom/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::updateBom/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->patch('api/v1/ppic/bom/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::updateBom/$1', ['filter' => 'auth:d3.ppic.manage']);

// Production Order (PRO) Web & API Routes
$routes->get('production/orders', '\App\Modules\D3\Controllers\ProductionOrders::index', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage,d2.inventory.post']);
$routes->get('production/orders/create', '\App\Modules\D3\Controllers\ProductionOrders::create', ['filter' => 'auth:d3.production.manage']);
$routes->post('production/orders', '\App\Modules\D3\Controllers\ProductionOrders::store', ['filter' => 'auth:d3.production.manage']);
$routes->get('production/orders/export.csv', '\App\Modules\D3\Controllers\ProductionOrders::exportCsv', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage']);
$routes->get('production/orders/export.pdf', '\App\Modules\D3\Controllers\ProductionOrders::exportPdf', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage']);
$routes->get('production/orders/(:num)', '\App\Modules\D3\Controllers\ProductionOrders::detail/$1', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage,d2.inventory.post']);

$routes->get('api/v1/production/orders', '\App\Modules\D3\Controllers\Api\ProController::index', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage,d2.inventory.post']);
$routes->get('api/v1/production/orders/(:num)', '\App\Modules\D3\Controllers\Api\ProController::show/$1', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage,d2.inventory.post']);
$routes->post('api/v1/production/orders', '\App\Modules\D3\Controllers\Api\ProController::store', ['filter' => 'auth:d3.production.manage']);
$routes->get('api/v1/production/pro/(:num)/so-allocations', '\App\Modules\D3\Controllers\Api\ProController::allocations/$1', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage,d2.inventory.post']);
$routes->patch('api/v1/production/pro/(:num)/so-allocations/fulfillment', '\App\Modules\D3\Controllers\Api\ProController::recordFulfillment/$1', ['filter' => 'auth:any,d3.production.manage,d2.inventory.post']);

// Work Order (WO) Web Routes
$routes->get('production/work-orders', '\App\Modules\D3\Controllers\WorkOrders::index', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage,d4.qc.inspect,d2.inventory.post']);
$routes->get('production/work-orders/export.csv', '\App\Modules\D3\Controllers\WorkOrders::exportCsv', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage']);
$routes->get('production/work-orders/export.pdf', '\App\Modules\D3\Controllers\WorkOrders::exportPdf', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage']);
$routes->get('production/work-orders/(:num)', '\App\Modules\D3\Controllers\WorkOrders::detail/$1', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage,d4.qc.inspect,d2.inventory.post']);
$routes->post('production/work-orders/(:num)/release', '\App\Modules\D3\Controllers\WorkOrders::release/$1', ['filter' => 'auth:d3.production.manage']);
$routes->post('production/work-orders/(:num)/execute', '\App\Modules\D3\Controllers\WorkOrders::execute/$1', ['filter' => 'auth:d3.production.manage']);

// Request SPBB Lanjutan (Production) & Notifikasi Produksi (PPIC)
$routes->get('production/spbb-requests', '\App\Modules\D3\Controllers\SpbbRequests::index', ['filter' => 'auth:any,d3.production.manage,d2.inventory.post']);
$routes->get('production/spbb-requests/create', '\App\Modules\D3\Controllers\SpbbRequests::create', ['filter' => 'auth:d3.production.manage']);
$routes->post('production/spbb-requests', '\App\Modules\D3\Controllers\SpbbRequests::store', ['filter' => 'auth:d3.production.manage']);
$routes->get('production/notifications', '\App\Modules\D3\Controllers\SpbbRequests::notifications', ['filter' => 'auth:d3.ppic.manage']);

// PRO Result & HPP Web Routes
$routes->get('production/results', '\App\Modules\D3\Controllers\ProResults::index', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage,d4.qc.inspect']);
$routes->get('production/results/create', '\App\Modules\D3\Controllers\ProResults::create', ['filter' => 'auth:d3.production.manage']);
$routes->post('production/results', '\App\Modules\D3\Controllers\ProResults::store', ['filter' => 'auth:d3.production.manage']);
$routes->get('production/results/export.csv', '\App\Modules\D3\Controllers\ProResults::exportCsv', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage']);
$routes->get('production/results/export.pdf', '\App\Modules\D3\Controllers\ProResults::exportPdf', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage']);
$routes->get('production/results/(:num)', '\App\Modules\D3\Controllers\ProResults::detail/$1', ['filter' => 'auth:any,d3.production.manage,d3.ppic.manage,d4.qc.inspect']);

// Laporan Produksi, Pemakaian Bahan & Rekap HPP (UC-27, UC-29, API-20)
$routes->get('reports/production-hpp', '\App\Modules\D3\Controllers\ProductionReports::productionHpp', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage,d1.so.approve,d1.report.laba_rugi']);
$routes->get('reports/production-hpp/export.csv', '\App\Modules\D3\Controllers\ProductionReports::exportProductionHppCsv', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage,d1.so.approve,d1.report.laba_rugi']);
$routes->get('reports/production-hpp/export.pdf', '\App\Modules\D3\Controllers\ProductionReports::exportProductionHppPdf', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage,d1.so.approve,d1.report.laba_rugi']);
$routes->get('reports/material-usage', '\App\Modules\D3\Controllers\ProductionReports::materialUsage', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('reports/material-usage/export.csv', '\App\Modules\D3\Controllers\ProductionReports::exportMaterialUsageCsv', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('reports/material-usage/export.pdf', '\App\Modules\D3\Controllers\ProductionReports::exportMaterialUsagePdf', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('api/v1/production/hpp-summary', '\App\Modules\D3\Controllers\Api\ProController::hppSummary', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage,d1.so.approve,d1.report.laba_rugi']);
