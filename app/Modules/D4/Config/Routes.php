<?php

declare(strict_types=1);

use App\Modules\D4\Controllers\Api\DeliveryOrderApiController;
use App\Modules\D4\Controllers\Api\QcApiController;
use App\Modules\D4\Controllers\DeliveryOrderController;
use App\Modules\D4\Controllers\InspectionReportController;
use App\Modules\D4\Controllers\QcLineInspectionController;
use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('qc/line-inspections', static function (RouteCollection $routes): void {
    $routes->get('/', [QcLineInspectionController::class, 'index']);
    $routes->get('inspect/(:num)', [QcLineInspectionController::class, 'inspect/$1']);
    $routes->get('data', [QcLineInspectionController::class, 'data']);
    $routes->post('/', [QcLineInspectionController::class, 'store']);
    $routes->get('export/csv', [QcLineInspectionController::class, 'exportCsv']);
    $routes->get('export/pdf', [QcLineInspectionController::class, 'exportPdf']);
});

$routes->group('qc/inspection-reports', static function (RouteCollection $routes): void {
    $routes->get('/', [InspectionReportController::class, 'index']);
    $routes->get('create', [InspectionReportController::class, 'create']);
    $routes->get('hold', [InspectionReportController::class, 'hold']);
    $routes->get('hold/(:num)', [InspectionReportController::class, 'hold/$1']);
    $routes->get('data', [InspectionReportController::class, 'data']);
    $routes->post('/', [InspectionReportController::class, 'store']);
    $routes->post('(:num)/resolve-hold', [InspectionReportController::class, 'resolveHold/$1']);
    $routes->get('export/csv', [InspectionReportController::class, 'exportCsv']);
    $routes->get('export/pdf', [InspectionReportController::class, 'exportPdf']);
});

// REST API v1 — Domain D4 (QC)
$routes->group('api/v1/qc', static function (RouteCollection $routes): void {
    $routes->get('dashboard', [QcApiController::class, 'dashboard']);
    $routes->post('pro-results', [QcApiController::class, 'registerProResult']);
    $routes->get('wo-requirements', [QcApiController::class, 'woRequirements']);
    $routes->get('wo-inspections', [QcApiController::class, 'woInspections']);
    $routes->post('wo-inspections', [QcApiController::class, 'createWoInspection']);
    $routes->get('inspection-reports', [QcApiController::class, 'inspectionReports']);
    $routes->get('inspection-reports/(:num)', [QcApiController::class, 'inspectionReportDetail/$1']);
    $routes->post('inspection-reports', [QcApiController::class, 'createInspectionReport']);
    $routes->post('inspection-reports/(:num)/resolve-hold', [QcApiController::class, 'resolveInspectionReportHold/$1']);
    $routes->get('return-inspections', [QcApiController::class, 'returnInspections']);
    $routes->get('return-inspections/(:num)', [QcApiController::class, 'returnInspectionDetail/$1']);
});

// Web UI — Logistics Delivery Order (Surat Jalan)
$routes->group('logistics/delivery-orders', static function (RouteCollection $routes): void {
    $routes->get('/', [DeliveryOrderController::class, 'index']);
    $routes->get('create', [DeliveryOrderController::class, 'create']);
    $routes->get('confirm', [DeliveryOrderController::class, 'confirm']);
    $routes->get('data', [DeliveryOrderController::class, 'data']);
    $routes->post('/', [DeliveryOrderController::class, 'store']);
    $routes->post('(:num)/confirm-received', [DeliveryOrderController::class, 'confirmReceived/$1']);
    $routes->get('(:num)/print', [DeliveryOrderController::class, 'printSuratJalan/$1']);
    $routes->get('export/csv', [DeliveryOrderController::class, 'exportCsv']);
    $routes->get('export/pdf', [DeliveryOrderController::class, 'exportPdf']);
});

// REST API v1 — Delivery Orders (API-32 & API-33)
$routes->group('api/v1/delivery-orders', static function (RouteCollection $routes): void {
    $routes->get('/', [DeliveryOrderApiController::class, 'index']);
    $routes->get('(:num)', [DeliveryOrderApiController::class, 'show/$1']);
    $routes->post('/', [DeliveryOrderApiController::class, 'store']);
    $routes->patch('(:num)/status', [DeliveryOrderApiController::class, 'updateStatus/$1']);
    $routes->post('(:num)/confirm-received', [DeliveryOrderApiController::class, 'confirmReceived/$1']);
});
