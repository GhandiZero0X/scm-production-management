<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

$routes->view('preview-ui', 'layouts/main');

if (is_file(APPPATH . 'Modules/Core/Config/Routes.php')) {
    require APPPATH . 'Modules/Core/Config/Routes.php';
}


$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::login');
$routes->get('logout', 'Auth::logoutGet');
$routes->post('logout', 'Auth::logout');
$routes->get('auth/verify', 'Auth::verify');
$routes->post('auth/verify', 'Auth::verify');
$routes->post('auth/otp/send', 'Auth::sendOtp');
$routes->post('auth/verify-otp', 'Auth::verifyOtp');
$routes->post('auth/verify-totp', 'Auth::verifyTotp');
$routes->post('auth/verify-recovery', 'Auth::verifyRecovery');
$routes->post('auth/resend-otp', 'Auth::resendOtp');
$routes->post('auth/session/keep-alive', 'Auth::sessionKeepAlive', ['filter' => 'auth']);
$routes->post('auth/session/heartbeat', 'Auth::sessionHeartbeat', ['filter' => 'auth']);
$routes->post('auth/session/expire', 'Auth::expireSession');
$routes->get('auth/lock-screen', 'Auth::lockScreen', ['as' => 'auth.lock_screen']);
$routes->post('auth/lock-screen/unlock', 'Auth::unlockScreen', ['as' => 'auth.unlock_screen']);
$routes->post('auth/lock-screen/lock', 'Auth::lockSession', ['as' => 'auth.lock_session']);
$routes->get('auth/create-pin', 'Auth::createPin');
$routes->post('auth/create-pin', 'Auth::createPin');
$routes->get('auth/recovery-code', 'Auth::recoveryCode');
$routes->post('auth/recovery-code', 'Auth::recoveryCode');
$routes->post('auth/cancel', 'Auth::cancelPending');
$routes->get('auth/forgot-password', 'Auth::forgotPassword');
$routes->post('auth/forgot-password', 'Auth::forgotPassword');
$routes->get('auth/reset-password/(:segment)', 'Auth::resetPassword/$1');
$routes->post('auth/reset-password/(:segment)', 'Auth::resetPassword/$1');
$routes->get('auth/google', 'Auth::google');
$routes->get('auth/google/callback', 'Auth::googleCallback');
$routes->get('auth/remember', 'Auth::rememberLogin');

// Domain D1 (Sales & Procurement — Master Harga & Diskon) modular routes
if (is_file(APPPATH . 'Modules/D1/Config/Routes.php')) {
    require APPPATH . 'Modules/D1/Config/Routes.php';
}

// Domain D3 (Production) modular routes
if (is_file(APPPATH . 'Modules/D3/Config/Routes.php')) {
    require APPPATH . 'Modules/D3/Config/Routes.php';
}

$routes->get('verify/doc/(:segment)/(:num)/(:segment)', '\Modules\Core\Controllers\DocumentVerifyController::verify/$1/$2/$3', ['as' => 'verify.document']);

$routes->get('dashboard', 'Dashboard::index', ['filter' => 'auth']);
$routes->get('dashboard/(:segment)', 'Dashboard::role/$1', ['filter' => 'auth']);

$routes->group('account', ['filter' => 'auth'], static function ($routes) {
    $routes->get('security', '\Modules\Core\Controllers\AccountSecurityController::index', ['as' => 'account.security']);
    $routes->post('security/totp/start', '\Modules\Core\Controllers\AccountSecurityController::startTotp', ['as' => 'account.security.totp.start']);
    $routes->post('security/totp/confirm', '\Modules\Core\Controllers\AccountSecurityController::confirmTotp', ['as' => 'account.security.totp.confirm']);
    $routes->post('security/totp/cancel', '\Modules\Core\Controllers\AccountSecurityController::cancelTotp', ['as' => 'account.security.totp.cancel']);
    $routes->post('security/totp/disable', '\Modules\Core\Controllers\AccountSecurityController::disableTotp', ['as' => 'account.security.totp.disable']);
    $routes->post('security/recovery-codes/regenerate', '\Modules\Core\Controllers\AccountSecurityController::regenerateRecoveryCodes', ['as' => 'account.security.recovery.regenerate']);
    $routes->post('security/lock-screen', '\Modules\Core\Controllers\AccountSecurityController::updateLockScreen', ['as' => 'account.security.lock_screen']);
    $routes->post('security/pin', '\Modules\Core\Controllers\AccountSecurityController::updatePin', ['as' => 'account.security.pin']);
    $routes->post('security/locale', '\Modules\Core\Controllers\AccountSecurityController::updateLocale', ['as' => 'account.security.locale']);
});

$routes->post('api/v1/auth/login', 'Api\AuthController::login');
$routes->post('api/v1/auth/setup-pin', 'Api\AuthController::setupPin');
$routes->post('api/v1/auth/verify', 'Api\AuthController::verify');
$routes->post('api/v1/auth/otp/send', 'Api\AuthController::sendOtp');
$routes->post('api/v1/auth/verify-otp', 'Api\AuthController::verifyOtp');
$routes->post('api/v1/auth/verify-totp', 'Api\AuthController::verifyTotp');
$routes->post('api/v1/auth/verify-recovery', 'Api\AuthController::verifyRecovery');
$routes->post('api/v1/auth/logout', 'Api\AuthController::logout', ['filter' => 'auth']);
$routes->get('api/v1/auth/me', 'Api\AuthController::me', ['filter' => 'auth']);

// Domain D2 (Warehouse & Inventory) modular API routes
if (is_file(APPPATH . 'Modules/D2/Config/Routes.php')) {
    require APPPATH . 'Modules/D2/Config/Routes.php';
}

// Domain D1 (Sales)
if (is_file(APPPATH . 'Modules/D1/Config/Routes.php')) {
    require APPPATH . 'Modules/D1/Config/Routes.php';
}

// Domain D4 (Quality & Logistics) modular routes
if (is_file(APPPATH . 'Modules/D4/Config/Routes.php')) {
    require APPPATH . 'Modules/D4/Config/Routes.php';
}
