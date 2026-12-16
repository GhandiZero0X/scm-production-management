<?php

declare(strict_types=1);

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
