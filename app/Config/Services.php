<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseService;

/**
 * Services Configuration file.
 *
 * Services are simply other classes/libraries that the system uses
 * to do its job. This is used by CodeIgniter to allow the core of the
 * framework to be swapped out easily without affecting the usage within
 * the rest of your application.
 *
 * This file holds any application-specific services, or service overrides
 * that you might need. An example has been included with the general
 * method format you should use for your service methods. For more examples,
 * see the core Services file at system/Config/Services.php.
 */
class Services extends BaseService
{
    /*
     * public static function example($getShared = true)
     * {
     *     if ($getShared) {
     *         return static::getSharedInstance('example');
     *     }
     *
     *     return new \CodeIgniter\Example();
     * }
     */
    // -------------------------------------------------------------------------
    // Core / SYS & D2 Engine
    // -------------------------------------------------------------------------

    public static function auditLog(bool $getShared = true): \App\Contracts\Sys\AuditLogServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('auditLog');
        }

        return new \Modules\Core\Services\AuditLogService();
    }

    public static function rbacService(bool $getShared = true): \App\Contracts\Sys\RbacServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('rbacService');
        }

        return new \Modules\Core\Services\RolePermissionService(
            new \Modules\Core\Repositories\RolePermissionRepository(),
            static::auditLog()
        );
    }

    public static function userMaster(bool $getShared = true): \Modules\Core\Services\UserMasterService
    {
        if ($getShared) {
            return static::getSharedInstance('userMaster');
        }

        return new \Modules\Core\Services\UserMasterService(
            new \Modules\Core\Repositories\UserRepository(),
            static::auditLog()
        );
    }

    public static function coreMasterData(bool $getShared = true): \Modules\Core\Services\CoreMasterDataService
    {
        if ($getShared) {
            return static::getSharedInstance('coreMasterData');
        }

        return new \Modules\Core\Services\CoreMasterDataService(
            new \Modules\Core\Repositories\CoreMasterDataRepository(),
            static::auditLog()
        );
    }

    public static function coreCsvExport(bool $getShared = true): \Modules\Core\Services\CoreCsvExportService
    {
        if ($getShared) {
            return static::getSharedInstance('coreCsvExport');
        }

        return new \Modules\Core\Services\CoreCsvExportService(static::auditLog());
    }

    public static function masterDataExport(bool $getShared = true): \Modules\Core\Services\MasterDataExportService
    {
        if ($getShared) {
            return static::getSharedInstance('masterDataExport');
        }

        return new \Modules\Core\Services\MasterDataExportService(
            new \Modules\Core\Repositories\PgMasterDataExportRepository(),
            static::auditLog()
        );
    }

    public static function masterLogExport(bool $getShared = true): \Modules\Core\Services\MasterLogExportService
    {
        if ($getShared) {
            return static::getSharedInstance('masterLogExport');
        }

        return new \Modules\Core\Services\MasterLogExportService(
            new \Modules\Core\Repositories\AuditLogRepository(),
            static::auditLog()
        );
    }

    public static function adminDashboard(bool $getShared = true): \Modules\Core\Services\AdminDashboardService
    {
        if ($getShared) {
            return static::getSharedInstance('adminDashboard');
        }

        return new \Modules\Core\Services\AdminDashboardService(null, static::hppEstimate());
    }

    public static function coreNotification(bool $getShared = true): \Modules\Core\Services\NotificationService
    {
        if ($getShared) {
            return static::getSharedInstance('coreNotification');
        }

        return new \Modules\Core\Services\NotificationService();
    }

    public static function coreIdempotencyGuard(bool $getShared = true): \Modules\Core\Services\IdempotencyGuard
    {
        if ($getShared) {
            return static::getSharedInstance('coreIdempotencyGuard');
        }

        return new \Modules\Core\Services\IdempotencyGuard();
    }

    public static function authRepository(bool $getShared = true): \Modules\Core\Repositories\AuthRepositoryInterface
    {
        if ($getShared) {
            return static::getSharedInstance('authRepository');
        }

        return new \Modules\Core\Repositories\PgAuthRepository();
    }

    public static function userMfaRepository(bool $getShared = true): \Modules\Core\Repositories\UserMfaRepositoryInterface
    {
        if ($getShared) {
            return static::getSharedInstance('userMfaRepository');
        }

        return new \Modules\Core\Repositories\PgUserMfaRepository();
    }

    public static function totpService(bool $getShared = true): \Modules\Core\Services\TotpService
    {
        if ($getShared) {
            return static::getSharedInstance('totpService');
        }

        return new \Modules\Core\Services\TotpService(
            static::userMfaRepository(),
            static::auditLog()
        );
    }

    public static function emailOtpRepository(bool $getShared = true): \Modules\Core\Repositories\EmailOtpRepositoryInterface
    {
        if ($getShared) {
            return static::getSharedInstance('emailOtpRepository');
        }

        return new \Modules\Core\Repositories\PostgresEmailOtpRepository();
    }

    public static function otpMailer(bool $getShared = true): \Modules\Core\Services\Contracts\OtpMailerInterface
    {
        if ($getShared) {
            return static::getSharedInstance('otpMailer');
        }

        return new \Modules\Core\Services\Ci4SmtpOtpMailer();
    }

    public static function emailOtpService(bool $getShared = true): \Modules\Core\Services\EmailOtpService
    {
        if ($getShared) {
            return static::getSharedInstance('emailOtpService');
        }

        return new \Modules\Core\Services\EmailOtpService(
            static::emailOtpRepository(),
            static::otpMailer(),
            static::auditLog()
        );
    }

    public static function authService(bool $getShared = true): \Modules\Core\Services\AuthService
    {
        if ($getShared) {
            return static::getSharedInstance('authService');
        }

        return new \Modules\Core\Services\AuthService(
            static::authRepository(),
            static::auditLog(),
            static::emailOtpService()
        );
    }

    public static function documentSequence(bool $getShared = true): \App\Contracts\Sys\DocumentSequenceServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('documentSequence');
        }

        return new \App\Modules\D2\Services\DocumentSequenceService();
    }

    public static function stockMutation(bool $getShared = true): \App\Modules\D2\Services\StockMutationService
    {
        if ($getShared) {
            return static::getSharedInstance('stockMutation');
        }

        return new \App\Modules\D2\Services\StockMutationService();
    }

    public static function idempotencyGuard(bool $getShared = true): \App\Modules\D2\Services\IdempotencyGuard
    {
        if ($getShared) {
            return static::getSharedInstance('idempotencyGuard');
        }

        return new \App\Modules\D2\Services\IdempotencyGuard();
    }

    // -------------------------------------------------------------------------
    // Domain D2 Services (API-08 .. API-18)
    // -------------------------------------------------------------------------

    public static function warehouseQuery(bool $getShared = true): \App\Contracts\D2\WarehouseQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('warehouseQuery');
        }

        return new \App\Modules\D2\Services\WarehouseQueryService();
    }

    public static function warehouseMaster(bool $getShared = true): \App\Modules\D2\Services\WarehouseMasterService
    {
        if ($getShared) {
            return static::getSharedInstance('warehouseMaster');
        }

        return new \App\Modules\D2\Services\WarehouseMasterService(
            new \App\Modules\D2\Repositories\PgWarehouseMasterRepository(),
            static::auditLog()
        );
    }

    public static function inventoryAvailability(bool $getShared = true): \App\Contracts\D2\InventoryAvailabilityServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryAvailability');
        }

        return new \App\Modules\D2\Services\InventoryAvailabilityService(null, static::stockMutation());
    }

    public static function spbbRequest(bool $getShared = true): \App\Contracts\D2\SpbbRequestServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('spbbRequest');
        }

        return new \App\Modules\D2\Services\SpbbRequestService(
            null,
            static::documentSequence(),
            static::auditLog(),
            static::idempotencyGuard(),
            static::workOrderQuery()
        );
    }

    public static function spbbPosting(bool $getShared = true): \App\Modules\D2\Services\SpbbPostingService
    {
        if ($getShared) {
            return static::getSharedInstance('spbbPosting');
        }

        return new \App\Modules\D2\Services\SpbbPostingService(
            null,
            static::stockMutation(),
            static::auditLog(),
            static::idempotencyGuard(),
            static::workOrderQuery(),
            static::workOrderMaterialSync(),
            static::woQcRequirement()
        );
    }

    public static function spbbQuery(bool $getShared = true): \App\Contracts\D2\SpbbQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('spbbQuery');
        }

        return new \App\Modules\D2\Services\SpbbQueryService();
    }

    public static function whProdConsumption(bool $getShared = true): \App\Contracts\D2\WhProdConsumptionServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('whProdConsumption');
        }

        return new \App\Modules\D2\Services\WhProdConsumptionService(
            null,
            static::stockMutation(),
            static::auditLog(),
            static::idempotencyGuard(),
            null,
            static::workOrderQuery()
        );
    }

    public static function irReceiptQueue(bool $getShared = true): \App\Contracts\D2\IrReceiptQueueServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('irReceiptQueue');
        }

        return new \App\Modules\D2\Services\IrReceiptQueueService(
            null,
            static::idempotencyGuard(),
            static::auditLog()
        );
    }

    public static function irReceiptPosting(bool $getShared = true): \App\Modules\D2\Services\IrReceiptPostingService
    {
        if ($getShared) {
            return static::getSharedInstance('irReceiptPosting');
        }

        return new \App\Modules\D2\Services\IrReceiptPostingService(
            null,
            static::documentSequence(),
            static::stockMutation(),
            static::auditLog(),
            static::idempotencyGuard(),
            static::inspectionReportQuery(),
            static::proAllocation()
        );
    }

    public static function returnReceiptPosting(bool $getShared = true): \App\Modules\D2\Services\ReturnReceiptPostingService
    {
        if ($getShared) {
            return static::getSharedInstance('returnReceiptPosting');
        }

        return new \App\Modules\D2\Services\ReturnReceiptPostingService(
            null,
            static::documentSequence(),
            static::stockMutation(),
            static::auditLog(),
            static::idempotencyGuard(),
            static::salesReturnQuery(),
            static::salesOrderProgress(),
            static::salesReturnState(),
            static::dispatchTrace()
        );
    }

    public static function doDispatch(bool $getShared = true): \App\Modules\D2\Services\DoDispatchService
    {
        if ($getShared) {
            return static::getSharedInstance('doDispatch');
        }

        return new \App\Modules\D2\Services\DoDispatchService(
            null,
            static::stockMutation(),
            static::auditLog(),
            static::idempotencyGuard(),
            static::deliveryOrderQuery(),
            static::deliveryOrderDispatch(),
            static::salesOrderProgress(),
            static::salesReturnQuery(),
            static::salesReturnState(),
            static::stockBalanceQuery(),
            static::dispatchTrace()
        );
    }

    public static function batchDisposition(bool $getShared = true): \App\Contracts\D2\BatchDispositionServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('batchDisposition');
        }

        return new \App\Modules\D2\Services\BatchDispositionService(
            null,
            static::auditLog(),
            static::idempotencyGuard()
        );
    }

    public static function stockBalanceQuery(bool $getShared = true): \App\Contracts\D2\StockBalanceQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('stockBalanceQuery');
        }

        return new \App\Modules\D2\Services\StockBalanceQueryService(null, static::stockMutation());
    }

    public static function batchBalanceRecap(bool $getShared = true): \App\Modules\D2\Services\BatchBalanceRecapService
    {
        if ($getShared) {
            return static::getSharedInstance('batchBalanceRecap');
        }

        return new \App\Modules\D2\Services\BatchBalanceRecapService(null, static::stockMutation());
    }

    public static function stockLedgerQuery(bool $getShared = true): \App\Contracts\D2\StockLedgerQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('stockLedgerQuery');
        }

        return new \App\Modules\D2\Services\StockLedgerQueryService(null, static::stockMutation());
    }

    public static function returnReceiptQuery(bool $getShared = true): \App\Contracts\D2\ReturnReceiptQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('returnReceiptQuery');
        }

        return new \App\Modules\D2\Services\ReturnReceiptQueryService();
    }

    public static function dispatchTrace(bool $getShared = true): \App\Contracts\D2\DispatchTraceServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('dispatchTrace');
        }

        return new \App\Modules\D2\Services\DispatchTraceService();
    }

    public static function warehouseDashboard(bool $getShared = true): \App\Modules\D2\Services\WarehouseDashboardService
    {
        if ($getShared) {
            return static::getSharedInstance('warehouseDashboard');
        }

        return new \App\Modules\D2\Services\WarehouseDashboardService(null, static::stockMutation());
    }

    public static function receivingRm(bool $getShared = true): \App\Modules\D2\Services\ReceivingRmService
    {
        if ($getShared) {
            return static::getSharedInstance('receivingRm');
        }

        return new \App\Modules\D2\Services\ReceivingRmService(
            null,
            static::documentSequence(),
            static::stockMutation(),
            static::auditLog(),
            static::idempotencyGuard()
        );
    }

    public static function warehouseExport(bool $getShared = true): \App\Modules\D2\Services\WarehouseExportService
    {
        if ($getShared) {
            return static::getSharedInstance('warehouseExport');
        }

        return new \App\Modules\D2\Services\WarehouseExportService(
            static::stockLedgerQuery(),
            static::stockBalanceQuery(),
            static::warehouseDashboard(),
            static::warehouseQuery(),
            static::spbbPosting(),
            static::auditLog(),
            null,
            null,
            static::batchBalanceRecap()
        );
    }

    // -------------------------------------------------------------------------
    // Domain D3 Services (Production)
    // -------------------------------------------------------------------------

    public static function ppicMaster(bool $getShared = true): \App\Modules\D3\Services\PpicMasterService
    {
        if ($getShared) {
            return static::getSharedInstance('ppicMaster');
        }

        return new \App\Modules\D3\Services\PpicMasterService(
            new \App\Modules\D3\Repositories\PgPpicMasterRepository(),
            static::auditLog(),
            static::idempotencyGuard()
        );
    }

    public static function itemStandardCost(bool $getShared = true): \App\Modules\D3\Services\ItemStandardCostService
    {
        if ($getShared) {
            return static::getSharedInstance('itemStandardCost');
        }

        return new \App\Modules\D3\Services\ItemStandardCostService(
            new \App\Modules\D3\Repositories\PgItemStandardCostRepository(),
            static::auditLog()
        );
    }

    public static function hppEstimate(bool $getShared = true): \App\Contracts\D3\HppEstimateServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('hppEstimate');
        }

        return new \App\Modules\D3\Services\HppEstimateService(static::ppicMaster(false));
    }

    public static function d3Dashboard(bool $getShared = true): \App\Modules\D3\Services\D3DashboardService
    {
        if ($getShared) {
            return static::getSharedInstance('d3Dashboard');
        }

        return new \App\Modules\D3\Services\D3DashboardService();
    }

    public static function proService(bool $getShared = true): \App\Modules\D3\Services\ProService
    {
        if ($getShared) {
            return static::getSharedInstance('proService');
        }

        return new \App\Modules\D3\Services\ProService(
            new \App\Modules\D3\Repositories\PgProRepository(),
            static::documentSequence(),
            static::auditLog(),
            static::idempotencyGuard(),
            static::salesOrderQuery(),
            static::salesReturnQuery()
        );
    }

    public static function workOrderService(bool $getShared = true): \App\Modules\D3\Services\WorkOrderService
    {
        if ($getShared) {
            return static::getSharedInstance('workOrderService');
        }

        return new \App\Modules\D3\Services\WorkOrderService(
            new \App\Modules\D3\Repositories\PgWorkOrderRepository(),
            static::auditLog(),
            static::inventoryAvailability(),
            static::spbbRequest(),
            static::spbbQuery(),
            static::stockBalanceQuery(),
            static::woQcRequirement(),
            static::woQcInspectionQuery(),
            static::whProdConsumption(),
            static::idempotencyGuard()
        );
    }

    public static function spbbLanjutan(bool $getShared = true): \App\Modules\D3\Services\SpbbLanjutanService
    {
        if ($getShared) {
            return static::getSharedInstance('spbbLanjutan');
        }

        return new \App\Modules\D3\Services\SpbbLanjutanService(
            null,
            static::spbbRequest(),
            static::spbbQuery(),
            static::stockBalanceQuery(),
            static::auditLog(),
            static::idempotencyGuard()
        );
    }

    public static function proResult(bool $getShared = true): \App\Modules\D3\Services\ProResultService
    {
        if ($getShared) {
            return static::getSharedInstance('proResult');
        }

        return new \App\Modules\D3\Services\ProResultService(
            new \App\Modules\D3\Repositories\PgProResultRepository(),
            static::auditLog(),
            static::idempotencyGuard(),
            static::qcQueue(),
            static::inspectionReportQuery()
        );
    }

    public static function productionReport(bool $getShared = true): \App\Modules\D3\Services\ProductionReportService
    {
        if ($getShared) {
            return static::getSharedInstance('productionReport');
        }

        return new \App\Modules\D3\Services\ProductionReportService();
    }

    // -------------------------------------------------------------------------
    // Domain D1 Services (Master Harga & Diskon)
    // -------------------------------------------------------------------------

    public static function itemSellingPrice(bool $getShared = true): \App\Modules\D1\Services\ItemSellingPriceService
    {
        if ($getShared) {
            return static::getSharedInstance('itemSellingPrice');
        }

        return new \App\Modules\D1\Services\ItemSellingPriceService(
            new \App\Modules\D1\Repositories\PgItemSellingPriceRepository(),
            static::hppEstimate(),
            static::auditLog()
        );
    }

    public static function rejectPriceScheme(bool $getShared = true): \App\Modules\D1\Services\RejectPriceSchemeService
    {
        if ($getShared) {
            return static::getSharedInstance('rejectPriceScheme');
        }

        return new \App\Modules\D1\Services\RejectPriceSchemeService(
            new \App\Modules\D1\Repositories\PgRejectPriceSchemeRepository(),
            static::auditLog()
        );
    }

    public static function discountScheme(bool $getShared = true): \App\Modules\D1\Services\DiscountSchemeService
    {
        if ($getShared) {
            return static::getSharedInstance('discountScheme');
        }

        return new \App\Modules\D1\Services\DiscountSchemeService(
            new \App\Modules\D1\Repositories\PgDiscountSchemeRepository(),
            static::hppEstimate(),
            static::auditLog()
        );
    }

    public static function hppReport(bool $getShared = true): \App\Contracts\D3\HppReportServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('hppReport');
        }

        return new \App\Modules\D3\Services\HppReportService(static::productionReport(false));
    }

    // -------------------------------------------------------------------------
    // Cross-Domain Contract Services
    // -------------------------------------------------------------------------

    public static function salesOrderProgress(bool $getShared = true): \App\Contracts\D1\SalesOrderProgressServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('salesOrderProgress');
        }

        return new \App\Modules\D1\Services\SalesOrderProgressService(
            null,
            static::auditLog(),
            static::idempotencyGuard()
        );
    }

    public static function salesReturnQuery(bool $getShared = true): \App\Contracts\D1\SalesReturnQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('salesReturnQuery');
        }

        return new \App\Modules\D1\Services\SalesReturnQueryService();
    }

    public static function salesOrderQuery(bool $getShared = true): \App\Contracts\D1\SalesOrderQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('salesOrderQuery');
        }

        return new \App\Modules\D1\Services\SalesOrderQueryService();
    }

    public static function salesReturnState(bool $getShared = true): \App\Contracts\D1\SalesReturnStateServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('salesReturnState');
        }

        return new \App\Modules\D1\Services\SalesReturnStateService(
            null,
            null,
            static::auditLog()
        );
    }

    public static function workOrderQuery(bool $getShared = true): \App\Contracts\D3\WorkOrderQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('workOrderQuery');
        }

        return new \App\Modules\D3\Services\WorkOrderQueryService();
    }

    public static function workOrderQcGate(bool $getShared = true): \App\Contracts\D3\WorkOrderQcGateServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('workOrderQcGate');
        }

        return new \App\Modules\D3\Services\WorkOrderQcGateService(static::workOrderService(false));
    }

    public static function qcLineInspection(bool $getShared = true): \App\Modules\D4\Services\QcLineInspectionService
    {
        if ($getShared) {
            return static::getSharedInstance('qcLineInspection');
        }

        return new \App\Modules\D4\Services\QcLineInspectionService(
            null,
            static::workOrderQuery(),
            static::workOrderQcGate(),
            static::woQcRequirement(),
            static::documentSequence(),
            static::auditLog()
        );
    }

    public static function workOrderMaterialSync(bool $getShared = true): \App\Contracts\D3\WorkOrderMaterialSyncServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('workOrderMaterialSync');
        }

        return new \App\Modules\D3\Services\WorkOrderMaterialSyncService(
            null,
            static::auditLog(),
            static::idempotencyGuard()
        );
    }

    public static function proAllocation(bool $getShared = true): \App\Contracts\D3\ProAllocationServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('proAllocation');
        }

        return new \App\Modules\D3\Services\ProAllocationService(
            null,
            static::auditLog(),
            static::idempotencyGuard()
        );
    }

    public static function proResultQuery(bool $getShared = true): \App\Contracts\D3\ProResultQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('proResultQuery');
        }

        return new \App\Modules\D3\Services\ProResultQueryService(static::proResult(false));
    }

    public static function inspectionReport(bool $getShared = true): \App\Modules\D4\Services\InspectionReportService
    {
        if ($getShared) {
            return static::getSharedInstance('inspectionReport');
        }

        return new \App\Modules\D4\Services\InspectionReportService();
    }

    public static function qcParameter(bool $getShared = true): \App\Modules\D4\Services\QcParameterService
    {
        if ($getShared) {
            return static::getSharedInstance('qcParameter');
        }

        return new \App\Modules\D4\Services\QcParameterService(
            new \App\Modules\D4\Repositories\PgQcParameterRepository(),
            static::auditLog()
        );
    }

    public static function woQcRequirement(bool $getShared = true): \App\Contracts\D4\WoQcRequirementServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('woQcRequirement');
        }

        return new \App\Modules\D4\Services\WoQcRequirementService();
    }

    public static function qcQueue(bool $getShared = true): \App\Contracts\D4\QcQueueServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('qcQueue');
        }

        return new \App\Modules\D4\Services\QcQueueService(null, static::auditLog());
    }

    public static function woQcInspectionQuery(bool $getShared = true): \App\Contracts\D4\WoQcInspectionQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('woQcInspectionQuery');
        }

        return new \App\Modules\D4\Services\WoQcInspectionQueryService();
    }

    public static function inspectionReportQuery(bool $getShared = true): \App\Contracts\D4\InspectionReportQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('inspectionReportQuery');
        }

        return new \App\Modules\D4\Services\InspectionReportQueryService();
    }

    public static function deliveryOrderQuery(bool $getShared = true): \App\Contracts\D4\DeliveryOrderQueryServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('deliveryOrderQuery');
        }

        return new \App\Modules\D4\Services\DeliveryOrderQueryService();
    }

    public static function deliveryOrderDispatch(bool $getShared = true): \App\Contracts\D4\DeliveryOrderDispatchServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('deliveryOrderDispatch');
        }

        return new \App\Modules\D4\Services\DeliveryOrderDispatchService(null, static::auditLog());
    }

    public static function deliveryOrder(bool $getShared = true): \App\Modules\D4\Services\DeliveryOrderService
    {
        if ($getShared) {
            return static::getSharedInstance('deliveryOrder');
        }

        return new \App\Modules\D4\Services\DeliveryOrderService();
    }

    public static function returnInspection(bool $getShared = true): \App\Modules\D4\Services\ReturnInspectionService
    {
        if ($getShared) {
            return static::getSharedInstance('returnInspection');
        }

        return new \App\Modules\D4\Services\ReturnInspectionService();
    }
}