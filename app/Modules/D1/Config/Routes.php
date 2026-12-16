<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('sales', ['namespace' => 'App\Modules\D1\Controllers'], static function (RouteCollection $routes): void {
    $routes->get('orders', 'SalesOrderController::index');
    $routes->get('orders/create', 'SalesOrderController::create');
    $routes->post('orders', 'SalesOrderController::store');
    $routes->get('orders/export-csv', 'SalesOrderController::exportCsv');
    $routes->get('orders/(:num)', 'SalesOrderController::show/$1');
    $routes->get('orders/(:num)/edit', 'SalesOrderController::edit/$1');
    $routes->post('orders/(:num)/update', 'SalesOrderController::update/$1');
    $routes->post('orders/(:num)/submit', 'SalesOrderController::submit/$1');
});

$routes->group('manager-so', ['namespace' => 'App\Modules\D1\Controllers'], static function (RouteCollection $routes): void {
    $routes->get('sales-orders', 'SalesOrderController::index');
    $routes->get('so-approval', 'SoApprovalController::index');
    $routes->get('so-approval/(:num)', 'SalesOrderController::show/$1');
    $routes->post('so-approval/(:num)/decide', 'SoApprovalController::decide/$1');
});

$routes->group('api/v1', ['namespace' => 'App\Modules\D1\Controllers\Api'], static function (RouteCollection $routes): void {
    $routes->get('sales-orders', 'SalesOrderApiController::index');
    $routes->get('sales-orders/(:num)', 'SalesOrderApiController::show/$1');
    $routes->patch('sales-orders/(:num)/delivery-progress', 'SalesOrderApiController::updateDeliveryProgress/$1');
});
