<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

<<<<<<< Updated upstream
$routes->view('preview-ui', 'layouts/main');
=======
$routes->view('preview-ui', 'layouts/main');



/** @var RouteCollection $routes */
$routes->get('/', static fn() => redirect()->to('/admin'));

if (is_file(APPPATH . 'Modules/Core/Config/Routes.php')) {
    require APPPATH . 'Modules/Core/Config/Routes.php';
}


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

// Domain D3 (Production) modular routes
if (is_file(APPPATH . 'Modules/D3/Config/Routes.php')) {
    require APPPATH . 'Modules/D3/Config/Routes.php';
}

$routes->get('dashboard', 'Dashboard::index', ['filter' => 'auth']);
$routes->get('dashboard/(:segment)', 'Dashboard::role/$1', ['filter' => 'auth']);

$routes->get('api/v1/auth/me', 'Api\AuthController::me', ['filter' => 'auth']);

// Domain D2 (Warehouse & Inventory) modular API routes
if (is_file(APPPATH . 'Modules/D2/Config/Routes.php')) {
    require APPPATH . 'Modules/D2/Config/Routes.php';
}

// Domain D4 (Quality & Logistics) modular routes
if (is_file(APPPATH . 'Modules/D4/Config/Routes.php')) {
    require APPPATH . 'Modules/D4/Config/Routes.php';
}


// Domain D1 (Sales and Procurement) 
if (is_file(APPPATH . 'Modules/D1/Config/Routes.php')) {
    require APPPATH . 'Modules/D1/Config/Routes.php';
}
>>>>>>> Stashed changes
