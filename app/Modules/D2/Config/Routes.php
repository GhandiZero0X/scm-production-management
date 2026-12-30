<?php

declare(strict_types=1);

use App\Modules\D2\Controllers\Api\InventoryQueryController;
use App\Modules\D2\Controllers\Api\ReceiptApiController;
use App\Modules\D2\Controllers\Api\ReceivingApiController;
use App\Modules\D2\Controllers\Api\SpbbApiController;
use App\Modules\D2\Controllers\Api\WarehouseMasterApiController;
use App\Modules\D2\Controllers\BatchBalanceController;
use App\Modules\D2\Controllers\DoDispatchController;
use App\Modules\D2\Controllers\MasterWarehouseController;
use App\Modules\D2\Controllers\ReceiptController;
use App\Modules\D2\Controllers\ReceivingRmController;
use App\Modules\D2\Controllers\SpbbController;
use App\Modules\D2\Controllers\StockCardController;
use App\Modules\D2\Controllers\WarehouseDashboardController;
use App\Modules\D2\Controllers\WarehouseExportController;
use App\Modules\D2\Controllers\WarehouseNotificationController;
use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// -----------------------------------------------------------------------------
// REST API v1 — Domain D2 Read Endpoints (API-08, 09, 10, 11, 12, 13, 14, 15, 16, 17, 18)
// -----------------------------------------------------------------------------
$routes->group('api/v1/inventory', static function (RouteCollection $routes): void {
    $routes->get('warehouses', [InventoryQueryController::class, 'warehouses'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master,warehouse,ppic_manager',
    ]);
    $routes->post('warehouses', [WarehouseMasterApiController::class, 'storeWarehouse'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
    ]);
    $routes->match(['put', 'patch'], 'warehouses/(:num)', [WarehouseMasterApiController::class, 'updateWarehouse/$1'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
    ]);
    $routes->patch('warehouses/(:num)/status', [WarehouseMasterApiController::class, 'updateWarehouseStatus/$1'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
    ]);
    $routes->patch('warehouses/(:num)/toggle-status', [WarehouseMasterApiController::class, 'toggleWarehouseStatus/$1'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
    ]);
    $routes->post('warehouses/locations', [WarehouseMasterApiController::class, 'storeLocation'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
    ]);
    $routes->match(['put', 'patch'], 'warehouses/locations/(:num)', [WarehouseMasterApiController::class, 'updateLocation/$1'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
    ]);
    $routes->patch('warehouses/locations/(:num)/status', [WarehouseMasterApiController::class, 'updateLocationStatus/$1'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
    ]);
    $routes->patch('warehouses/locations/(:num)/toggle-status', [WarehouseMasterApiController::class, 'toggleLocationStatus/$1'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
    ]);
    $routes->delete('warehouses', [WarehouseMasterApiController::class, 'deleteNotAllowed'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
    ]);
    $routes->delete('warehouses/(:any)', [WarehouseMasterApiController::class, 'deleteNotAllowed'], [
        'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
    ]);

    $routes->get('rm-availability', [InventoryQueryController::class, 'rmAvailability'], [
        'filter' => 'warehouse_rbac:admin_master,warehouse,ppic_manager,production',
    ]);
    $routes->get('balances', [InventoryQueryController::class, 'balances'], [
        'filter' => 'warehouse_rbac:admin_master,warehouse,ppic_manager,production,sales,manager_sales,qc_inspector,logistics,manajemen',
    ]);
    $routes->get('batch-recap', [InventoryQueryController::class, 'batchRecap'], [
        'filter' => 'warehouse_rbac:err=VAL-092,warehouse,ppic_manager,production',
    ]);
    $routes->get('stock-ledger', [InventoryQueryController::class, 'stockLedger'], [
        'filter' => 'warehouse_rbac:err=VAL-092,warehouse,ppic_manager,production',
    ]);
    $routes->get('spbb', [InventoryQueryController::class, 'spbbList'], [
        'filter' => 'warehouse_rbac:admin_master,warehouse,ppic_manager,production,qc_inspector',
    ]);
    $routes->get('spbb-documents', [InventoryQueryController::class, 'spbbList'], [
        'filter' => 'warehouse_rbac:admin_master,warehouse,ppic_manager,production,qc_inspector',
    ]);
    $routes->post('spbb-requests', [SpbbApiController::class, 'createRequest'], [
        'filter' => 'warehouse_rbac:admin_master,production,warehouse,qc_inspector',
    ]);
    $routes->post('wh-prod/consume', [SpbbApiController::class, 'consumeWhProd'], [
        'filter' => 'warehouse_rbac:admin_master,production,warehouse',
    ]);
    $routes->post('qc-receipt', [ReceiptApiController::class, 'qcReceipt'], [
        'filter' => 'warehouse_rbac:admin_master,qc_inspector,warehouse',
    ]);
    $routes->patch('batches/(:num)/reject-disposition', [ReceiptApiController::class, 'rejectDisposition'], [
        'filter' => 'warehouse_rbac:admin_master,qc_inspector,warehouse',
    ]);
    $routes->get('return-receipts', [InventoryQueryController::class, 'returnReceipts'], [
        'filter' => 'warehouse_rbac:admin_master,warehouse,qc_inspector,manager_sales,sales',
    ]);
    $routes->get('do-dispatch-allocations', [InventoryQueryController::class, 'dispatchAllocations'], [
        'filter' => 'warehouse_rbac:admin_master,warehouse,qc_inspector,logistics,sales,manager_sales',
    ]);
    $routes->get('exports/(:segment)/(:segment)', [WarehouseExportController::class, 'apiExport'], [
        'filter' => 'warehouse_rbac:err=VAL-123,perm=sys.export.report',
    ]);

    // API Tambahan di luar kontrak 33: Receiving RM, posting SPBB, posting IR Receipt.
    // Service dan payload sama dengan controller web. POST wajib Idempotency-Key,
    // actor dari session. Permission POST warehouse/admin_master, GET mengikuti
    // role baca web ditambah admin_master.
    $routes->get('receiving', [ReceivingApiController::class, 'index'], [
        'filter' => 'warehouse_rbac:err=VAL-092,admin_master,warehouse,ppic_manager',
    ]);
    $routes->post('receiving', [ReceivingApiController::class, 'store'], [
        'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse,admin_master',
    ]);
    $routes->get('receiving/(:num)', [ReceivingApiController::class, 'show'], [
        'filter' => 'warehouse_rbac:err=VAL-092,admin_master,warehouse,ppic_manager',
    ]);
    $routes->get('spbb/(:num)', [SpbbApiController::class, 'show'], [
        'filter' => 'warehouse_rbac:err=VAL-092,admin_master,warehouse,ppic_manager,production,qc_inspector',
    ]);
    $routes->post('spbb/(:num)/post', [SpbbApiController::class, 'postSpbb'], [
        'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse,admin_master',
    ]);
    $routes->get('ir-receipts', [ReceiptApiController::class, 'irReceipts'], [
        'filter' => 'warehouse_rbac:err=VAL-092,admin_master,warehouse,qc_inspector',
    ]);
    $routes->get('ir-receipts/(:num)', [ReceiptApiController::class, 'irReceiptDetail'], [
        'filter' => 'warehouse_rbac:err=VAL-092,admin_master,warehouse,qc_inspector',
    ]);
    $routes->post('ir-receipts/(:num)/post', [ReceiptApiController::class, 'irPost'], [
        'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse,admin_master',
    ]);
    // Return Receipt: {id} adalah sales_return_id, sama seperti web.
    $routes->get('return-receipts/(:num)', [ReceiptApiController::class, 'returnReceiptDetail'], [
        'filter' => 'warehouse_rbac:err=VAL-092,admin_master,warehouse,qc_inspector',
    ]);
    $routes->post('return-receipts/(:num)/post', [ReceiptApiController::class, 'returnPost'], [
        'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse,admin_master',
    ]);
});

// -----------------------------------------------------------------------------
// Web UI — Domain D2 (Dashboard Gudang, Kartu Stok & Master Gudang Read-Only)
// -----------------------------------------------------------------------------
$routes->get('warehouse/dashboard', [WarehouseDashboardController::class, 'index'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,ppic_manager,production',
]);
$routes->get('d2/notifications/poll', [WarehouseNotificationController::class, 'poll'], [
    'filter' => 'auth',
]);
$routes->get('warehouse/dashboard/mutation-trend', [WarehouseDashboardController::class, 'mutationTrend'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,ppic_manager,production',
]);
$routes->get('warehouse/dashboard/export/(:segment)', [WarehouseExportController::class, 'dashboard'], [
    'filter' => 'warehouse_rbac:err=VAL-123,perm=sys.export.report',
]);

$routes->get('warehouse/stock-card', [StockCardController::class, 'index'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,ppic_manager,production',
]);
$routes->get('warehouse/stock-card/export/(:segment)', [WarehouseExportController::class, 'stockCard'], [
    'filter' => 'warehouse_rbac:err=VAL-123,perm=sys.export.report',
]);

$routes->get('warehouse/batch-balances', [BatchBalanceController::class, 'index'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,ppic_manager,production',
]);
$routes->get('warehouse/batch-balances/export/(:segment)', [WarehouseExportController::class, 'batchBalances'], [
    'filter' => 'warehouse_rbac:err=VAL-123,perm=sys.export.report',
]);

$routes->get('warehouse/receiving', [ReceivingRmController::class, 'index'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,ppic_manager',
]);
$routes->get('warehouse/receiving/create', [ReceivingRmController::class, 'create'], [
    'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse',
]);
$routes->post('warehouse/receiving', [ReceivingRmController::class, 'store'], [
    'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse',
]);
$routes->get('warehouse/receiving/(:num)', [ReceivingRmController::class, 'show/$1'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,ppic_manager',
]);

$routes->get('warehouse/spbb', [SpbbController::class, 'index'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,production,qc_inspector,ppic_manager,admin_master',
]);
$routes->get('warehouse/spbb/(:num)', [SpbbController::class, 'show'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,production,qc_inspector,ppic_manager,admin_master',
]);
$routes->get('warehouse/spbb/(:num)/process', [SpbbController::class, 'process'], [
    'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse',
]);
$routes->post('warehouse/spbb/(:num)/post', [SpbbController::class, 'post'], [
    'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse',
]);
$routes->get('warehouse/spbb/(:num)/export/(:segment)', [WarehouseExportController::class, 'spbbSingle'], [
    'filter' => 'warehouse_rbac:err=VAL-123,perm=sys.export.report',
]);
$routes->get('warehouse/spbb/pro/(:num)/export/(:segment)', [WarehouseExportController::class, 'spbbProRecap'], [
    'filter' => 'warehouse_rbac:err=VAL-123,perm=sys.export.report',
]);

$routes->get('warehouse/receipts', [ReceiptController::class, 'index'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,qc_inspector',
]);
$routes->get('warehouse/receipts/ir/(:num)/form', [ReceiptController::class, 'irForm'], [
    'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse',
]);
$routes->post('warehouse/receipts/ir/(:num)/post', [ReceiptController::class, 'irPost'], [
    'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse',
]);
$routes->get('warehouse/receipts/ir/(:num)', [ReceiptController::class, 'irShow'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,qc_inspector',
]);
$routes->get('warehouse/receipts/return/(:num)/form', [ReceiptController::class, 'returnForm'], [
    'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse',
]);
$routes->post('warehouse/receipts/return/(:num)/post', [ReceiptController::class, 'returnPost'], [
    'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse',
]);
$routes->get('warehouse/receipts/return/(:num)', [ReceiptController::class, 'returnShow'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,qc_inspector',
]);
$routes->get('warehouse/ir-receipt', [ReceiptController::class, 'redirectIr'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,qc_inspector',
]);
$routes->get('warehouse/return-receipt', [ReceiptController::class, 'redirectReturn'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,qc_inspector',
]);

$routes->get('warehouse/do-dispatch', [DoDispatchController::class, 'index'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,logistics',
]);
$routes->get('warehouse/do-dispatch/(:num)/process', [DoDispatchController::class, 'process'], [
    'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse',
]);
$routes->post('warehouse/do-dispatch/(:num)/post', [DoDispatchController::class, 'post'], [
    'filter' => 'warehouse_rbac:err=VAL-003,perm=d2.inventory.post,warehouse',
]);
$routes->get('warehouse/do-dispatch/(:num)', [DoDispatchController::class, 'show'], [
    'filter' => 'warehouse_rbac:err=VAL-092,warehouse,logistics',
]);

$routes->get('master/warehouses', [MasterWarehouseController::class, 'index'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master,warehouse,ppic_manager',
]);
$routes->get('master/warehouses/export/(:segment)', [WarehouseExportController::class, 'warehouses'], [
    'filter' => 'warehouse_rbac:err=VAL-123,perm=sys.export.report',
]);
$routes->post('master/warehouses', [MasterWarehouseController::class, 'storeWarehouse'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
]);
$routes->match(['put', 'patch'], 'master/warehouses/(:num)', [MasterWarehouseController::class, 'updateWarehouse/$1'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
]);
$routes->patch('master/warehouses/(:num)/status', [MasterWarehouseController::class, 'updateWarehouseStatus/$1'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
]);
$routes->patch('master/warehouses/(:num)/toggle-status', [MasterWarehouseController::class, 'toggleWarehouseStatus/$1'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
]);
$routes->post('master/warehouses/locations', [MasterWarehouseController::class, 'storeLocation'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
]);
$routes->match(['put', 'patch'], 'master/warehouses/locations/(:num)', [MasterWarehouseController::class, 'updateLocation/$1'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
]);
$routes->patch('master/warehouses/locations/(:num)/status', [MasterWarehouseController::class, 'updateLocationStatus/$1'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
]);
$routes->patch('master/warehouses/locations/(:num)/toggle-status', [MasterWarehouseController::class, 'toggleLocationStatus/$1'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
]);
$routes->delete('master/warehouses', [MasterWarehouseController::class, 'deleteNotAllowed'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
]);
$routes->delete('master/warehouses/(:any)', [MasterWarehouseController::class, 'deleteNotAllowed'], [
    'filter' => 'warehouse_rbac:err=VAL-023,admin_master',
]);