<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('admin', ['filter' => 'admin_master'], static function (RouteCollection $routes) {
    $routes->get('/', '\Modules\Core\Controllers\Admin\UserMasterController::index', ['as' => 'admin.home']);

    // UC-02: Master Pengguna
    $routes->get('users', '\Modules\Core\Controllers\Admin\UserMasterController::index', ['as' => 'admin.users.index']);
    $routes->get('users/create', '\Modules\Core\Controllers\Admin\UserMasterController::create', ['as' => 'admin.users.create']);
    $routes->post('users', '\Modules\Core\Controllers\Admin\UserMasterController::store', ['as' => 'admin.users.store']);
    $routes->get('users/(:num)/edit', '\Modules\Core\Controllers\Admin\UserMasterController::edit/$1', ['as' => 'admin.users.edit']);
    $routes->post('users/(:num)', '\Modules\Core\Controllers\Admin\UserMasterController::update/$1', ['as' => 'admin.users.update']);
    $routes->post('users/(:num)/toggle-status', '\Modules\Core\Controllers\Admin\UserMasterController::toggleStatus/$1', ['as' => 'admin.users.toggle']);
    $routes->post('users/(:num)/unlock', '\Modules\Core\Controllers\Admin\UserMasterController::unlock/$1', ['as' => 'admin.users.unlock']);
    $routes->get('users/export-csv', '\Modules\Core\Controllers\Admin\UserMasterController::exportCsv', ['as' => 'admin.users.export']);

    // UC-02: Level & Hak Akses
    $routes->get('roles', '\Modules\Core\Controllers\Admin\RolePermissionController::index', ['as' => 'admin.roles.index']);
    $routes->get('roles/(:num)/permissions', '\Modules\Core\Controllers\Admin\RolePermissionController::editPermissions/$1', ['as' => 'admin.roles.permissions']);
    $routes->post('roles/(:num)/permissions', '\Modules\Core\Controllers\Admin\RolePermissionController::updatePermissions/$1', ['as' => 'admin.roles.permissions.save']);
    $routes->get('roles/export-csv', '\Modules\Core\Controllers\Admin\RolePermissionController::exportCsv', ['as' => 'admin.roles.export']);

    // UC-28/UC-29: Master Log Activity
    $routes->get('logs', '\Modules\Core\Controllers\Admin\AuditLogController::index', ['as' => 'admin.logs.index']);
    $routes->get('logs/export-csv', '\Modules\Core\Controllers\Admin\AuditLogController::exportCsv', ['as' => 'admin.logs.export']);
});

$routes->group('audit', ['filter' => 'auth'], static function (RouteCollection $routes) {
    $routes->get('logs', '\Modules\Core\Controllers\Admin\AuditLogController::index', ['as' => 'audit.logs.index']);
    $routes->get('logs/export-csv', '\Modules\Core\Controllers\Admin\AuditLogController::exportCsv', ['as' => 'audit.logs.export']);
});

$routes->group('api/v1', ['filter' => 'admin_master'], static function (RouteCollection $routes) {
    $routes->get('roles/(:num)/permissions', '\Modules\Core\Controllers\Api\V1\RbacApiController::rolePermissions/$1');
    $routes->put('roles/(:num)/permissions', '\Modules\Core\Controllers\Api\V1\RbacApiController::syncRolePermissions/$1');
});

$routes->group('api/v1', ['filter' => 'auth'], static function (RouteCollection $routes) {
    // API-01 & API-02: Master Log Activity
    $routes->get('logs/activities', '\Modules\Core\Controllers\Api\V1\AuditLogApiController::index');
    $routes->get('logs/activities/(:num)', '\Modules\Core\Controllers\Api\V1\AuditLogApiController::show/$1');
    $routes->post('logs/activities', '\Modules\Core\Controllers\Api\V1\AuditLogApiController::store');
});
