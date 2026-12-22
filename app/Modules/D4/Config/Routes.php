<?php

declare(strict_types=1);

use App\Modules\D4\Controllers\Api\DeliveryOrderApiController;
use App\Modules\D4\Controllers\Api\QcApiController;
use App\Modules\D4\Controllers\DeliveryOrderController;
use App\Modules\D4\Controllers\InspectionReportController;
use App\Modules\D4\Controllers\QcBomController;
use App\Modules\D4\Controllers\QcLineInspectionController;
use App\Modules\D4\Controllers\QcParameters;
use App\Modules\D4\Controllers\ReturnInspectionController;
use App\Modules\D4\Controllers\WoQcRequirementController;
use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
// Master BOM (Isi Level 4 QC Inspector)
$routes->group('qc/bom', static function (RouteCollection $routes): void {
    $routes->get('/', [QcBomController::class, 'index'], ['filter' => 'auth:any,d4.qc.inspect']);
    $routes->get('(:num)', [QcBomController::class, 'detail/$1'], ['filter' => 'auth:any,d4.qc.inspect']);
    $routes->post('(:num)/qc-items', [QcBomController::class, 'saveQcItems/$1'], ['filter' => 'auth:d4.qc.inspect']);
});

// Kebutuhan Consumable WO-QC (API-29 / VAL-096..098): baca D2/D3/D4, tulis QC Inspector saat Draft.
$routes->group('qc/wo-requirements', static function (RouteCollection $routes): void {
    $routes->get('/', [WoQcRequirementController::class, 'index'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d3.production.manage,d2.inventory.post']);
    $routes->post('/', [WoQcRequirementController::class, 'store'], ['filter' => 'auth:d4.qc.inspect']);
});

// Inspeksi QC In-Process (UC-32): PPIC dan Production hanya membaca
// kebutuhan, status, dan hasil; hanya QC Inspector yang menulis hasil.
$routes->get('qc/inspections', static fn() => redirect()->to(site_url('qc/line-inspections')), ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d3.production.manage']);

$routes->group('qc/line-inspections', static function (RouteCollection $routes): void {
    $routes->get('/', [QcLineInspectionController::class, 'index'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d3.production.manage']);
    $routes->get('inspect/(:num)', [QcLineInspectionController::class, 'inspect/$1'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d3.production.manage']);
    $routes->get('data', [QcLineInspectionController::class, 'data'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d3.production.manage']);
    $routes->post('/', [QcLineInspectionController::class, 'store'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->get('export/csv', [QcLineInspectionController::class, 'exportCsv'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d3.production.manage']);
    $routes->get('export/pdf', [QcLineInspectionController::class, 'exportPdf'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d3.production.manage']);
    $routes->get('(:num)/print', [QcLineInspectionController::class, 'printReport/$1'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d3.production.manage']);
});

// Inspection Report akhir (UC-21/UC-22): baca PPIC/Warehouse/QC, tulis QC saja.
$routes->group('qc/inspection-reports', static function (RouteCollection $routes): void {
    $routes->get('/', [InspectionReportController::class, 'index'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d2.inventory.post']);
    $routes->get('create', [InspectionReportController::class, 'create'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->get('hold', [InspectionReportController::class, 'hold'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d2.inventory.post']);
    $routes->get('hold/(:num)', [InspectionReportController::class, 'hold/$1'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d2.inventory.post']);
    $routes->get('data', [InspectionReportController::class, 'data'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d2.inventory.post']);
    $routes->post('/', [InspectionReportController::class, 'store'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->post('(:num)/resolve-hold', [InspectionReportController::class, 'resolveHold/$1'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->get('(:num)/print', [InspectionReportController::class, 'printReport/$1'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d2.inventory.post']);
    $routes->get('export/csv', [InspectionReportController::class, 'exportCsv'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d2.inventory.post']);
    $routes->get('export/pdf', [InspectionReportController::class, 'exportPdf'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d2.inventory.post']);
});

// Inspeksi Retur (UC-23): baca Sales/Warehouse/QC, tulis QC Inspector.
$routes->group('qc/return-inspections', static function (RouteCollection $routes): void {
    $routes->get('/', [ReturnInspectionController::class, 'index'], ['filter' => 'auth:any,d4.qc.inspect,d1.so.create,d2.inventory.post']);
    $routes->get('data', [ReturnInspectionController::class, 'data'], ['filter' => 'auth:any,d4.qc.inspect,d1.so.create,d2.inventory.post']);
    $routes->post('stage-1/(:num)', [ReturnInspectionController::class, 'verifyStage1/$1'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->post('/', [ReturnInspectionController::class, 'store'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->get('export/csv', [ReturnInspectionController::class, 'exportCsv'], ['filter' => 'auth:any,d4.qc.inspect,d1.so.create,d2.inventory.post']);
    $routes->get('export/pdf', [ReturnInspectionController::class, 'exportPdf'], ['filter' => 'auth:any,d4.qc.inspect,d1.so.create,d2.inventory.post']);
    $routes->get('(:num)/print', [ReturnInspectionController::class, 'printReport/$1'], ['filter' => 'auth:any,d4.qc.inspect,d1.so.create,d2.inventory.post']);
});

// REST API v1 — Domain D4 (QC)
$routes->group('api/v1/qc', static function (RouteCollection $routes): void {
    $routes->get('dashboard', [QcApiController::class, 'dashboard'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d3.production.manage']);
    $routes->post('pro-results', [QcApiController::class, 'registerProResult'], ['filter' => 'auth:any,d3.production.manage,d4.qc.inspect']);
    $routes->get('wo-requirements', [QcApiController::class, 'woRequirements'], ['filter' => 'auth:any,d4.qc.inspect,d3.production.manage,d3.ppic.manage,d2.inventory.post']);
    $routes->post('wo-requirements', [QcApiController::class, 'saveWoRequirements'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->get('wo-inspections', [QcApiController::class, 'woInspections'], ['filter' => 'auth:any,d4.qc.inspect,d3.production.manage,d3.ppic.manage']);
    $routes->post('wo-inspections', [QcApiController::class, 'createWoInspection'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->get('inspection-reports', [QcApiController::class, 'inspectionReports'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d2.inventory.post']);
    $routes->get('inspection-reports/(:num)', [QcApiController::class, 'inspectionReportDetail/$1'], ['filter' => 'auth:any,d4.qc.inspect,d3.ppic.manage,d2.inventory.post']);
    $routes->post('inspection-reports', [QcApiController::class, 'createInspectionReport'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->post('inspection-reports/(:num)/resolve-hold', [QcApiController::class, 'resolveInspectionReportHold/$1'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->get('return-inspections', [QcApiController::class, 'returnInspections'], ['filter' => 'auth:any,d4.qc.inspect,d1.so.create']);
    $routes->get('return-inspections/(:num)', [QcApiController::class, 'returnInspectionDetail/$1'], ['filter' => 'auth:any,d4.qc.inspect,d1.so.create']);
    $routes->post('return-inspections/stage-1/(:num)', [QcApiController::class, 'verifyReturnStage1/$1'], ['filter' => 'auth:d4.qc.inspect']);
    $routes->post('return-inspections', [QcApiController::class, 'createReturnInspection'], ['filter' => 'auth:d4.qc.inspect']);
});

// Web UI — Logistics Delivery Order (Surat Jalan)
$routes->get('logistics/deliveries', static fn() => redirect()->to(site_url('logistics/delivery-orders')), ['filter' => 'auth']);

$routes->group('logistics/delivery-orders', ['filter' => 'auth'], static function (RouteCollection $routes): void {
    $routes->get('/', [DeliveryOrderController::class, 'index']);
    $routes->get('create', [DeliveryOrderController::class, 'create']);
    $routes->get('confirm', [DeliveryOrderController::class, 'confirm']);
    $routes->get('data', [DeliveryOrderController::class, 'data']);
    $routes->post('/', [DeliveryOrderController::class, 'store']);
    $routes->post('(:num)/cancel', [DeliveryOrderController::class, 'cancel/$1']);
    $routes->post('(:num)/confirm-received', [DeliveryOrderController::class, 'confirmReceived/$1']);
    $routes->post('(:num)/confirm-payment', [DeliveryOrderController::class, 'confirmPayment/$1'], ['filter' => 'auth:d1.payment.confirm']);
    $routes->get('(:num)/print', [DeliveryOrderController::class, 'printSuratJalan/$1']);
    $routes->get('export/csv', [DeliveryOrderController::class, 'exportCsv']);
    $routes->get('export/pdf', [DeliveryOrderController::class, 'exportPdf']);
});

// REST API v1 — Delivery Orders (API-32 & API-33)
// RBAC mengikuti web Logistics: DeliveryOrderController::canManageDo()
// mengizinkan logistics, qc_inspector, dan admin_master membuat dan
// mengonfirmasi DO, dipetakan ke permission d4.do.manage, d4.qc.inspect,
// dan sys.master.manage. Baca juga untuk konsumen API-32, yaitu Sales
// (d1.so.create, DO Diterima untuk retur) dan Warehouse
// (d2.inventory.post, antrean Barang Keluar). Kirim (API-33) adalah aksi
// Warehouse sesudah picking, jadi d2.inventory.post ikut diizinkan
// selain pemegang d4.do.manage.
$routes->group('api/v1/delivery-orders', static function (RouteCollection $routes): void {
    $routes->get('/', [DeliveryOrderApiController::class, 'index'], ['filter' => 'auth:any,d4.do.manage,d4.qc.inspect,sys.master.manage,d1.so.create,d2.inventory.post']);
    $routes->get('(:num)', [DeliveryOrderApiController::class, 'show/$1'], ['filter' => 'auth:any,d4.do.manage,d4.qc.inspect,sys.master.manage,d1.so.create,d2.inventory.post']);
    $routes->post('/', [DeliveryOrderApiController::class, 'store'], ['filter' => 'auth:any,d4.do.manage,d4.qc.inspect,sys.master.manage']);
    $routes->patch('(:num)/status', [DeliveryOrderApiController::class, 'updateStatus/$1'], ['filter' => 'auth:any,d4.do.manage,d2.inventory.post']);
    $routes->post('(:num)/confirm-received', [DeliveryOrderApiController::class, 'confirmReceived/$1'], ['filter' => 'auth:any,d4.do.manage,d4.qc.inspect,sys.master.manage']);
});

// Master Parameter QC (UC-31 / FR-D4-14* / VAL-135)
$qcpReadFilter       = 'd4_qc_parameter_rbac:err=VAL-135,admin_master,qc_inspector,ppic_manager,production';
$qcpWriteFilter      = 'd4_qc_parameter_rbac:err=VAL-135,admin_master,qc_inspector';
$qcpDeactivateFilter = 'd4_qc_parameter_rbac:err=VAL-135,admin_master';
$qcpCsvFilter        = 'd4_qc_parameter_rbac:err=VAL-135,admin_master,qc_inspector';
$qcpPdfFilter        = 'd4_qc_parameter_rbac:err=VAL-135,qc_inspector';

$routes->get('admin/qc-parameters', static fn() => redirect()->to(site_url('qc/parameters')), ['filter' => $qcpReadFilter]);

$routes->group('qc/parameters', static function (RouteCollection $routes) use (
    $qcpReadFilter,
    $qcpWriteFilter,
    $qcpDeactivateFilter,
    $qcpCsvFilter,
    $qcpPdfFilter
): void {
    $routes->get('/', [QcParameters::class, 'index'], ['filter' => $qcpReadFilter]);
    $routes->get('create', [QcParameters::class, 'create'], ['filter' => $qcpWriteFilter]);
    $routes->post('/', [QcParameters::class, 'store'], ['filter' => $qcpWriteFilter]);
    $routes->get('export.csv', [QcParameters::class, 'exportCsv'], ['filter' => $qcpCsvFilter]);
    $routes->get('export-csv', [QcParameters::class, 'exportCsv'], ['filter' => $qcpCsvFilter]);
    $routes->get('export.pdf', [QcParameters::class, 'exportPdf'], ['filter' => $qcpPdfFilter]);
    $routes->get('(:num)/edit', [QcParameters::class, 'edit/$1'], ['filter' => $qcpWriteFilter]);
    $routes->post('(:num)/update', [QcParameters::class, 'update/$1'], ['filter' => $qcpWriteFilter]);
    $routes->match(['post', 'put', 'patch'], '(:num)', [QcParameters::class, 'update/$1'], ['filter' => $qcpWriteFilter]);
    $routes->match(['post', 'put', 'patch'], '(:num)/toggle-status', [QcParameters::class, 'toggleStatus/$1'], ['filter' => $qcpDeactivateFilter]);
    $routes->match(['post', 'put', 'patch', 'delete'], '(:num)/deactivate', [QcParameters::class, 'deactivate/$1'], ['filter' => $qcpDeactivateFilter]);
    $routes->delete('(:num)', [QcParameters::class, 'deactivate/$1'], ['filter' => $qcpDeactivateFilter]);
});

$routes->group('api/v1/qc/parameters', static function (RouteCollection $routes) use (
    $qcpReadFilter,
    $qcpWriteFilter,
    $qcpDeactivateFilter
): void {
    $routes->get('/', [QcParameters::class, 'index'], ['filter' => $qcpReadFilter]);
    $routes->get('(:num)', [QcParameters::class, 'show/$1'], ['filter' => $qcpReadFilter]);
    $routes->post('/', [QcParameters::class, 'store'], ['filter' => $qcpWriteFilter]);
    $routes->put('(:num)', [QcParameters::class, 'update/$1'], ['filter' => $qcpWriteFilter]);
    $routes->patch('(:num)', [QcParameters::class, 'update/$1'], ['filter' => $qcpWriteFilter]);
    $routes->patch('(:num)/toggle-status', [QcParameters::class, 'toggleStatus/$1'], ['filter' => $qcpDeactivateFilter]);
    $routes->delete('(:num)', [QcParameters::class, 'deactivate/$1'], ['filter' => $qcpDeactivateFilter]);
});
