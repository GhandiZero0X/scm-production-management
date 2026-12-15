<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

$routes->view('preview-ui', 'layouts/main');

// Domain D2 (Warehouse & Inventory) modular API routes
if (is_file(APPPATH . 'Modules/D2/Config/Routes.php')) {
    require APPPATH . 'Modules/D2/Config/Routes.php';
}

// Domain D4 (Quality & Logistics) modular routes
if (is_file(APPPATH . 'Modules/D4/Config/Routes.php')) {
    require APPPATH . 'Modules/D4/Config/Routes.php';
}
