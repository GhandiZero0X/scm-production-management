<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

$routes->view('preview-ui', 'layouts/main');

$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::login');
$routes->get('logout', 'Auth::logoutGet');
$routes->post('logout', 'Auth::logout');
$routes->get('auth/verify', 'Auth::verify');
$routes->post('auth/verify', 'Auth::verify');
$routes->post('auth/resend-otp', 'Auth::resendOtp');
$routes->get('auth/create-pin', 'Auth::createPin');
$routes->post('auth/create-pin', 'Auth::createPin');
$routes->get('auth/recovery-code', 'Auth::recoveryCode');
$routes->get('auth/forgot-password', 'Auth::forgotPassword');
$routes->post('auth/forgot-password', 'Auth::forgotPassword');
$routes->get('auth/reset-password/(:segment)', 'Auth::resetPassword/$1');
$routes->post('auth/reset-password/(:segment)', 'Auth::resetPassword/$1');
$routes->get('auth/google', 'Auth::google');
$routes->get('auth/google/callback', 'Auth::googleCallback');
$routes->get('auth/remember', 'Auth::rememberLogin');

$routes->get('master/standard-costs', 'Ppic\StandardCosts::index', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('master/standard-costs/create', 'Ppic\StandardCosts::create', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('master/standard-costs', 'Ppic\StandardCosts::store', ['filter' => 'auth:d3.ppic.manage']);
$routes->get('master/standard-costs/export.csv', 'Ppic\StandardCosts::exportCsv', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('master/standard-costs/(:num)', 'Ppic\StandardCosts::detail/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('master/standard-costs/(:num)/edit', 'Ppic\StandardCosts::edit/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('master/standard-costs/(:num)/update', 'Ppic\StandardCosts::update/$1', ['filter' => 'auth:d3.ppic.manage']);

$routes->get('production/bom', 'Ppic\Bom::index', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/create', 'Ppic\Bom::create', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('production/bom', 'Ppic\Bom::store', ['filter' => 'auth:d3.ppic.manage']);
$routes->get('production/bom/export.csv', 'Ppic\Bom::exportCsv', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/(:num)', 'Ppic\Bom::detail/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('production/bom/(:num)/edit', 'Ppic\Bom::edit/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('production/bom/(:num)/update', 'Ppic\Bom::update/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->post('production/bom/(:num)/toggle', 'Ppic\Bom::toggle/$1', ['filter' => 'auth:d3.ppic.manage']);

$routes->get('dashboard', 'Dashboard::index', ['filter' => 'auth']);
$routes->get('dashboard/(:segment)', 'Dashboard::role/$1', ['filter' => 'auth']);

$routes->get('api/v1/auth/me', 'Api\AuthController::me', ['filter' => 'auth']);
$routes->get('api/v1/ppic/standard-costs', 'Api\PpicController::standardCosts', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('api/v1/ppic/standard-costs/item/(:num)', 'Api\PpicController::standardCostItem/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->post('api/v1/ppic/standard-costs', 'Api\PpicController::createStandardCost', ['filter' => 'auth:d3.ppic.manage']);
$routes->put('api/v1/ppic/standard-costs/(:num)', 'Api\PpicController::updateStandardCost/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->patch('api/v1/ppic/standard-costs/(:num)', 'Api\PpicController::updateStandardCost/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->get('api/v1/ppic/bom', 'Api\PpicController::bom', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('api/v1/ppic/bom/product/(:num)/estimate', 'Api\PpicController::bomEstimate/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->get('api/v1/ppic/bom/(:num)', 'Api\PpicController::bomDetail/$1', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']);
$routes->post('api/v1/ppic/bom', 'Api\PpicController::createBom', ['filter' => 'auth:d3.ppic.manage']);
$routes->put('api/v1/ppic/bom/(:num)', 'Api\PpicController::updateBom/$1', ['filter' => 'auth:d3.ppic.manage']);
$routes->patch('api/v1/ppic/bom/(:num)', 'Api\PpicController::updateBom/$1', ['filter' => 'auth:d3.ppic.manage']);

// Domain D2 (Warehouse & Inventory) modular API routes
if (is_file(APPPATH . 'Modules/D2/Config/Routes.php')) {
    require APPPATH . 'Modules/D2/Config/Routes.php';
}

// Domain D4 (Quality & Logistics) modular routes
if (is_file(APPPATH . 'Modules/D4/Config/Routes.php')) {
    require APPPATH . 'Modules/D4/Config/Routes.php';
}
