<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('dashboard/ppic', 'Dashboard::role/ppic', ['filter' => 'auth']);
$routes->get('dashboard/production', 'Dashboard::role/production', ['filter' => 'auth']);

$routes->get('master/standard-costs', '\App\Modules\D3\Controllers\StandardCosts::index', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('master/standard-costs/create', '\App\Modules\D3\Controllers\StandardCosts::create', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('master/standard-costs', '\App\Modules\D3\Controllers\StandardCosts::store', ['filter' => 'auth:d3.ppic.manage']);
$routes->get('master/standard-costs/export.csv', '\App\Modules\D3\Controllers\StandardCosts::exportCsv', ['filter' => 'auth:d3.ppic.manage']);
$routes->get('master/standard-costs/export.pdf', '\App\Modules\D3\Controllers\StandardCosts::exportPdf', ['filter' => 'auth:d3.ppic.manage']);
$routes->get('master/standard-costs/(:num)', '\App\Modules\D3\Controllers\StandardCosts::detail/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('master/standard-costs/(:num)/edit', '\App\Modules\D3\Controllers\StandardCosts::edit/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('master/standard-costs/(:num)/update', '\App\Modules\D3\Controllers\StandardCosts::update/$1', ['filter' => 'auth:d3.ppic.manage']);

$routes->get('production/bom', '\App\Modules\D3\Controllers\Bom::index', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/create', '\App\Modules\D3\Controllers\Bom::create', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('production/bom', '\App\Modules\D3\Controllers\Bom::store', ['filter' => 'auth:d3.ppic.manage']);
$routes->get('production/bom/export.csv', '\App\Modules\D3\Controllers\Bom::exportCsv', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/export.pdf', '\App\Modules\D3\Controllers\Bom::exportPdf', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/(:num)', '\App\Modules\D3\Controllers\Bom::detail/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/(:num)/edit', '\App\Modules\D3\Controllers\Bom::edit/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('production/bom/(:num)/update', '\App\Modules\D3\Controllers\Bom::update/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('production/bom/(:num)/toggle', '\App\Modules\D3\Controllers\Bom::toggle/$1', ['filter' => 'auth:d3.ppic.manage']);

$routes->get('api/v1/ppic/standard-costs', '\App\Modules\D3\Controllers\Api\PpicController::standardCosts', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('api/v1/ppic/standard-costs/item/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::standardCostItem/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->post('api/v1/ppic/standard-costs', '\App\Modules\D3\Controllers\Api\PpicController::createStandardCost', ['filter' => 'auth:d3.ppic.manage']);
$routes->put('api/v1/ppic/standard-costs/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::updateStandardCost/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->patch('api/v1/ppic/standard-costs/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::updateStandardCost/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->get('api/v1/ppic/bom', '\App\Modules\D3\Controllers\Api\PpicController::bom', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('api/v1/ppic/bom/product/(:num)/estimate', '\App\Modules\D3\Controllers\Api\PpicController::bomEstimate/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('api/v1/ppic/bom/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::bomDetail/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->post('api/v1/ppic/bom', '\App\Modules\D3\Controllers\Api\PpicController::createBom', ['filter' => 'auth:d3.ppic.manage']);
$routes->put('api/v1/ppic/bom/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::updateBom/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->patch('api/v1/ppic/bom/(:num)', '\App\Modules\D3\Controllers\Api\PpicController::updateBom/$1', ['filter' => 'auth:d3.ppic.manage']);
