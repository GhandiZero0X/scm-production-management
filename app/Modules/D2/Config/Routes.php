<?php

declare(strict_types=1);

use App\Modules\D2\Controllers\Api\InventoryQueryController;
use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('api/v1/inventory', [
    'filter' => 'warehouse_rbac:warehouse,admin_master,super_admin,production,qc,sales,director,finance',
], static function (RouteCollection $routes): void {
    $routes->get('warehouses', [InventoryQueryController::class, 'warehouses']);
    $routes->get('balances', [InventoryQueryController::class, 'balances']);
    $routes->get('stock-ledger', [InventoryQueryController::class, 'stockLedger']);
    $routes->get('spbb', [InventoryQueryController::class, 'spbbList']);
    $routes->get('ir-receipts/queue', [InventoryQueryController::class, 'irReceiptQueue']);
    $routes->get('return-receipts', [InventoryQueryController::class, 'returnReceipts']);
    $routes->get('do-dispatch-allocations', [InventoryQueryController::class, 'dispatchAllocations']);
});
