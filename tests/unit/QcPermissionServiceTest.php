<?php

declare(strict_types=1);

use App\Contracts\D3\WorkOrderQcGateServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D4\Exceptions\QcValidationException;
use App\Modules\D4\Services\QcLineInspectionService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

final class QcPermissionServiceTest extends CIUnitTestCase
{
    public function testOnlyQcInspectorCanPostInspection(): void
    {
        $service = $this->makeService();

        foreach (['production', 'ppic_manager', 'sales', 'admin_master', ''] as $role) {
            try {
                $service->postInspection(
                    ['work_order_id' => 1],
                    ['id' => 5, 'username' => 'x', 'role_code' => $role],
                    []
                );
                $this->fail('Role ' . $role . ' harus ditolak mengisi inspeksi QC.');
            } catch (QcValidationException $e) {
                $this->assertSame(403, $e->getHttpStatus());
                $this->assertSame('VAL-003', $e->getErrorCode());
            }

        }
    }

    public function testQcValidationExceptionKeepsLegacyCodeFirstShape(): void
    {
        $e = new QcValidationException('VAL-004', 'Tidak ditemukan.');
        $this->assertSame('VAL-004', $e->getErrorCode());
        $this->assertSame(404, $e->getHttpStatus());
        $this->assertSame('Tidak ditemukan.', $e->getMessage());
    }

    public function testD4RoutesGuardWriteEndpointsWithQcPermission(): void
    {
        $routes = (string) file_get_contents(APPPATH . 'Modules/D4/Config/Routes.php');
        $this->assertStringContainsString("post('/', [QcLineInspectionController::class, 'store'], ['filter' => 'auth:d4.qc.inspect']", $routes);
        $this->assertStringContainsString("post('wo-inspections', [QcApiController::class, 'createWoInspection'], ['filter' => 'auth:d4.qc.inspect']", $routes);
        $this->assertStringNotContainsString('wo-requirements', $routes);
        $this->assertStringNotContainsString('qc/bom', $routes);
        $this->assertStringContainsString('d3.production.manage', $routes);
    }

    public function testPostInspectionForwardsQcConsumablesToGate(): void
    {
        $source = (string) file_get_contents(APPPATH . 'Modules/D4/Services/QcLineInspectionService.php');
        $this->assertStringContainsString('qc_consumables', $source);
        $this->assertStringContainsString("payload['qc_consumables']", $source);
        $this->assertStringContainsString("actor['role_code']", $source);
        $this->assertStringContainsString('qty terpakai nyata Perlengkapan QC', $source);
    }

    public function testL3SampleBelowStandardDoesNotFlipQcResult(): void
    {
        // Berat sampel L3 hanya dicatat, hasil QC mengikuti parameter
        // pilihan QC Inspector di layanan D4 maupun form inspeksi.
        $service = (string) file_get_contents(APPPATH . 'Modules/D4/Services/QcLineInspectionService.php');
        $this->assertStringContainsString('$resultStatus = $parameterStatus;', $service);
        $this->assertStringNotContainsString("bccomp(\$sampleMin, \$netWeight", $service);
        $this->assertStringContainsString("'sample_weight_min_g' => \$sampleMin", $service);

        $form = (string) file_get_contents(FCPATH . 'assets/js/qc-line-inspection-form.js');
        $this->assertStringNotContainsString('&& samplePass', $form);
        $this->assertStringContainsString('sampleBelowStd', $form);
        $this->assertStringContainsString('sample_weight_min_g: numVal', $form);
    }

    private function makeService(): QcLineInspectionService
    {
        $db = new class extends BaseConnection {
            public function __construct() { parent::__construct(['database' => 'fake', 'DBDriver' => 'Postgre']); }
            public function initialize(): bool { return true; }
            public function connect(bool $persistent = false) { return true; }
            public function reconnect(): bool { return true; }
            public function setDatabase(string $databaseName): bool { return true; }
            public function getVersion(): string { return '18.0'; }
            public function _close(): void {}
            public function affectedRows(): int { return 0; }
            public function error(): array { return ['code' => 0, 'message' => '']; }
            public function insertID() { return 0; }
            protected function execute(string $sql) { return true; }
            protected function prepQuery(string $sql) { return $sql; }
            protected function _transBegin(): bool { return true; }
            protected function _transCommit(): bool { return true; }
            protected function _transRollback(): bool { return true; }
            protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): array|string { return []; }
            protected function _listColumns($table = ''): array|string { return []; }
            protected function _fieldData(string $table): array { return []; }
            protected function _indexData(string $table): array { return []; }
            protected function _foreignKeyData(string $table): array { return []; }
        };

        return new QcLineInspectionService(
            $db,
            new class implements WorkOrderQueryServiceInterface {
                public function listByFilter(array $filter = []): array { return []; }
                public function getById(int $woId): array { return []; }
            },
            new class implements WorkOrderQcGateServiceInterface {
                public function updateQcStatus(int $woId, array $payload, ?string $idempotencyKey = null): array { return []; }
            },
            new class implements DocumentSequenceServiceInterface {
                public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array { return []; }
            },
            new class implements AuditLogServiceInterface {
                public function record(array $dto): array { return ['id' => 1]; }
                public function search(array $filter = []): array { return []; }
            }
        );
    }
}
