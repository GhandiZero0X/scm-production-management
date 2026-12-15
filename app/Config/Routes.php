<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

$routes->view('preview-ui', 'layouts/main');

$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::login');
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

$routes->get('dashboard', 'Dashboard::index', ['filter' => 'auth']);
$routes->get('dashboard/(:segment)', 'Dashboard::role/$1', ['filter' => 'auth']);

$routes->get('api/v1/auth/me', 'Api\AuthController::me', ['filter' => 'auth']);
