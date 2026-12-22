<?php
// Cek kelengkapan kontrak API. API-29 nomor cadangan, endpoint tidak tersedia, tidak dicek. Taruh di root proyek (sejajar file "spark"), lalu: php cek_api.php
$api = [
    ['API-01', 'POST', 'api/v1/logs/activities', 'AuditLogService', 'record'],
    ['API-02', 'GET', 'api/v1/logs/activities', 'AuditLogService', 'search'],
    ['API-03', 'POST', 'api/v1/system/document-sequences/next', 'DocumentSequenceService', 'generateNext'],
    ['API-04', 'GET', 'api/v1/sales-orders', 'SalesOrderQueryService', 'getOpenOrders'],
    ['API-05', 'PATCH', 'api/v1/sales-orders/{id}/delivery-progress', 'SalesOrderProgressService', 'adjustProgress'],
    ['API-06', 'GET', 'api/v1/returns', 'SalesReturnQueryService', 'listByStatus'],
    ['API-07', 'PATCH', 'api/v1/returns/{id}/status', 'SalesReturnStateService', 'updateStatus'],
    ['API-08', 'GET', 'api/v1/inventory/warehouses', 'WarehouseQueryService', 'listWithLocations'],
    ['API-09', 'GET', 'api/v1/inventory/rm-availability', 'InventoryAvailabilityService', 'checkRmStock'],
    ['API-10', 'POST', 'api/v1/inventory/spbb-requests', 'SpbbRequestService', 'createRequest'],
    ['API-11', 'GET', 'api/v1/inventory/spbb-documents', 'SpbbQueryService', 'listByWorkOrder'],
    ['API-12', 'POST', 'api/v1/inventory/wh-prod/consume', 'WhProdConsumptionService', 'consumeNet'],
    ['API-13', 'POST', 'api/v1/inventory/qc-receipt', 'IrReceiptQueueService', 'enqueueOrPost'],
    ['API-14', 'PATCH', 'api/v1/inventory/batches/{id}/reject-disposition', 'BatchDispositionService', 'markSellableReject'],
    ['API-15', 'GET', 'api/v1/inventory/balances', 'StockBalanceQueryService', 'getAvailableBalances'],
    ['API-16', 'GET', 'api/v1/inventory/stock-ledger', 'StockLedgerQueryService', 'getStockCard'],
    ['API-17', 'GET', 'api/v1/inventory/return-receipts', 'ReturnReceiptQueryService', 'listPosted'],
    ['API-18', 'GET', 'api/v1/inventory/do-dispatch-allocations', 'DispatchTraceService', 'getByDeliveryOrder'],
    ['API-19', 'GET', 'api/v1/production/hpp-estimate', 'HppEstimateService', 'getLatestUnitHpp'],
    ['API-20', 'GET', 'api/v1/production/hpp-summary', 'HppReportService', 'getPeriodSummary'],
    ['API-21', 'GET', 'api/v1/production/work-orders', 'WorkOrderQueryService', 'listByFilter'],
    ['API-22', 'PATCH', 'api/v1/production/work-orders/{id}/qc-status', 'WorkOrderQcGateService', 'updateQcStatus'],
    ['API-23', 'PATCH', 'api/v1/production/work-orders/{id}/spbb-sync', 'WorkOrderMaterialSyncService', 'syncPostedSpbb'],
    ['API-24', 'GET', 'api/v1/production/pro/{id}/so-allocations', 'ProAllocationService', 'getOrderedAllocations'],
    ['API-25', 'PATCH', 'api/v1/production/pro/{id}/so-allocations/fulfillment', 'ProAllocationService', 'recordFulfillment'],
    ['API-26', 'GET', 'api/v1/production/pro-results', 'ProResultQueryService', 'listPendingQc'],
    ['API-27', 'PATCH', 'api/v1/production/pro-results/{id}/status', 'ProResultService', 'markInspected'],
    ['API-28', 'POST', 'api/v1/qc/pro-results', 'QcQueueService', 'registerProResult'],
    ['API-30', 'GET', 'api/v1/qc/wo-inspections', 'WoQcInspectionQueryService', 'listByWorkOrder'],
    ['API-31', 'GET', 'api/v1/qc/inspection-reports', 'InspectionReportQueryService', 'listOrGetEvidence'],
    ['API-32', 'GET', 'api/v1/delivery-orders', 'DeliveryOrderQueryService', 'listByStatus'],
    ['API-33', 'PATCH', 'api/v1/delivery-orders/{id}/status', 'DeliveryOrderDispatchService', 'markDispatched'],
];

// 1) Ambil route yang terdaftar
$norm = fn($p) => preg_replace('/\([^()]*\)|\{[^}]*\}/', '{}', trim($p, '/ '));
$routes = [];
foreach (explode("\n", (string) shell_exec('php spark routes')) as $line) {
    $c = array_map('trim', explode('|', $line));
    if (count($c) > 3) $routes[strtoupper($c[1]) . ' ' . $norm($c[2])] = true;
}
if (!$routes) exit("Route tidak terbaca. Coba jalankan: php spark routes\n");

// 2) Kumpulkan class service di proyek (selain vendor dll.)
$skip = ['vendor', 'writable', 'node_modules', '.git', 'tests'];
$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS),
    fn($f) => !($f->isDir() && in_array($f->getFilename(), $skip))
));
$services = [];
foreach ($files as $f) {
    if (substr($f->getFilename(), -11) === 'Service.php') $services[$f->getBasename('.php')] = file_get_contents($f->getPathname());
}

// 3) Laporan
$okR = $okS = 0;
foreach ($api as [$kode, $method, $path, $class, $fn]) {
    $r = isset($routes[$method . ' ' . $norm($path)]);
    $s = isset($services[$class]) && preg_match('/function\s+' . $fn . '\s*\(/', $services[$class]);
    $okR += $r;
    $okS += $s;
    printf("%s | route %-5s | service %-5s | %s /%s\n", $kode, $r ? 'ADA' : 'BELUM', $s ? 'ADA' : 'BELUM', $method, $path);
}
echo "\nRoute: $okR/" . count($api) . ", Service: $okS/" . count($api) . " (API-29 nomor cadangan, endpoint tidak tersedia)\n";
