<?php

declare(strict_types=1);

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
