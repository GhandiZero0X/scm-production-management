<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

$routes->view('preview-ui', 'layouts/main');

// D4 · Quality Control — Inspeksi QC Lini Work Order (L1, L2, L3)
$routes->group('qc/line-inspections', static function ($routes) {
    $routes->get('/', 'QcLineInspectionController::index');
    $routes->get('data', 'QcLineInspectionController::data');
    $routes->post('/', 'QcLineInspectionController::store');
    $routes->get('export/csv', 'QcLineInspectionController::exportCsv');
    $routes->get('export/pdf', 'QcLineInspectionController::exportPdf');
});