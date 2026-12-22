<?php

declare(strict_types=1);

use App\Modules\D3\Services\D3NotificationService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

final class D3NotificationServiceTest extends CIUnitTestCase
{
    public function testProductionEventsExcludePpicOnlyAndFinancialFields(): void
    {
        $db = new FakeD3NotificationDb($this->auditRows(), []);
        $service = new D3NotificationService($db);

        $result = $service->listForUser(7, 'production', 50);
        $types = array_column($result['events'], 'type');

        $this->assertSame(['qc_fail', 'spbb_posted', 'so_approved'], $types);
        $this->assertSame(3, $result['pending_count']);
        $payload = json_encode($result['events']);
        $this->assertIsString($payload);
        foreach (['hpp', 'standard_cost', 'unit_price', 'margin', 'Rp'] as $financialText) {
            $this->assertStringNotContainsString($financialText, $payload);
        }
        $auditQuery = $db->queries[0]['sql'];
        $this->assertStringNotContainsString('sync_hpp_info', $auditQuery);
        $this->assertStringNotContainsString('standard_cost_snapshot', $auditQuery);
        $this->assertSame(['APPROVE', 'POST_SPBB', 'QC_PASS', 'QC_FAIL', 1000], $db->queries[0]['binds']);
    }

    public function testPpicEventsIncludePendingMaterialAndSpbbLanjutanWithoutDuplicates(): void
    {
        $rows = $this->auditRows();
        $rows[] = $rows[0];
        $db = new FakeD3NotificationDb($rows, [
            ['id' => 44, 'wo_number' => 'WO-44-L1', 'level_name' => 'Penggorengan', 'updated_at' => '2026-12-21 11:00:00+07', 'pro_number' => 'PRO-44'],
        ]);
        $service = new D3NotificationService($db);

        $result = $service->listForUser(8, 'ppic_manager', 50);
        $keys = array_column($result['events'], 'key');

        $this->assertSame($keys, array_values(array_unique($keys)));
        $this->assertContains('pending_material', array_column($result['events'], 'type'));
        $this->assertContains('spbb_lanjutan', array_column($result['events'], 'type'));
        $this->assertSame(
            ['APPROVE', 'POST_SPBB', 'QC_PASS', 'QC_FAIL', 'REQUEST_SPBB_LANJUTAN', 1000],
            $db->queries[0]['binds']
        );
    }

    public function testOpeningNotificationDoesNotReducePendingBadge(): void
    {
        $service = new D3NotificationService(new FakeD3NotificationDb($this->auditRows(), []));

        // Klik hanya membuka dokumen. Selama pekerjaan belum selesai,
        // badge tetap sama berapa kali daftar dibuka.
        $this->assertSame(3, $service->listForUser(7, 'production', 50)['pending_count']);
        $this->assertSame(3, $service->listForUser(7, 'production', 50)['pending_count']);
        $this->assertFalse(method_exists($service, 'markRead'));
        $this->assertFalse(method_exists($service, 'markAllRead'));
    }

    public function testResolvedAndDuplicateEventsDoNotInflateBadge(): void
    {
        $rows = $this->auditRows();
        // SO yang sama muncul dua kali di audit, tetapi sisa alokasinya habis.
        $rows[3]['so_qty_remaining'] = 0;
        $duplicate = $rows[3];
        $duplicate['id'] = 100;
        $duplicate['created_at'] = '2026-12-21 09:59:00+07';
        $rows[] = $duplicate;
        // SPBB sudah diserahkan dan WO sudah jalan.
        $rows[2]['wo_status'] = 'In Progress';
        $rows[2]['wo_started_at'] = '2026-12-21 10:12:00+07';
        // QC gagal sudah diperiksa lagi.
        $rows[1]['has_later_qc'] = true;

        $service = new D3NotificationService(new FakeD3NotificationDb($rows, []));
        $result = $service->listForUser(7, 'production', 50);

        $this->assertSame(0, $result['pending_count']);
        $this->assertCount(3, $result['events']);
        $this->assertSame(['Selesai', 'Selesai', 'Selesai'], array_column($result['events'], 'status_label'));
        $this->assertSame(
            ['qc:31:31', 'spbb-posted:22', 'so-approved:15'],
            array_column($result['events'], 'key')
        );
    }

    public function testBadgeIsStableAcrossDisplayLimitsAndDropsWhenWorkDone(): void
    {
        foreach ([1, 10, 50, 200] as $limit) {
            $service = new D3NotificationService(new FakeD3NotificationDb($this->auditRows(), []));
            $this->assertSame(3, $service->listForUser(7, 'production', $limit)['pending_count']);
        }

        // SO sudah dibuat PRO, badge turun satu tanpa tanda dibaca.
        $rows = $this->auditRows();
        $rows[3]['so_qty_remaining'] = 0;
        $afterWorkDone = new D3NotificationService(new FakeD3NotificationDb($rows, []));
        $result = $afterWorkDone->listForUser(7, 'production', 50);
        $this->assertSame(2, $result['pending_count']);
        $this->assertSame('Selesai', $result['events'][2]['status_label']);
    }

    public function testBadgeCoversMoreThanDisplayLimit(): void
    {
        $rows = [];
        for ($i = 1; $i <= 205; $i++) {
            $row = $this->auditRows()[3];
            $row['id'] = 1000 + $i;
            $row['entity_id'] = 2000 + $i;
            $row['document_number'] = 'SO-' . $i;
            $row['so_number'] = 'SO-' . $i;
            $row['so_qty_remaining'] = 10;
            $row['created_at'] = sprintf('2026-12-21 10:%02d:%02d+07', intdiv($i, 60), $i % 60);
            $rows[] = $row;
        }

        $service = new D3NotificationService(new FakeD3NotificationDb($rows, []));
        $result = $service->listForUser(7, 'production', 200);
        $this->assertCount(200, $result['events']);
        $this->assertSame(205, $result['pending_count']);

        // Satu SO selesai dibuat PRO, badge turun walau di luar batas tampil.
        $rows[0]['so_qty_remaining'] = 0;
        $afterWorkDone = new D3NotificationService(new FakeD3NotificationDb($rows, []));
        $this->assertSame(204, $afterWorkDone->listForUser(7, 'production', 200)['pending_count']);
    }

    public function testQcSpbbLanjutanCompletedPendingStaysPendingForPpic(): void
    {
        $rows = $this->auditRows();
        $rows[0]['wo_status'] = 'Completed';
        $rows[0]['wo_qc_status'] = 'PENDING';
        $rows[0]['requested_spbb_status'] = 'Requested';
        $rows[0]['request_reason'] = 'Cadangan dan sisa habis untuk pemeriksaan ulang';
        $rows[0]['request_items'] = json_encode([[
            'item_id' => 12, 'item_type' => 'QC_CONSUMABLE',
            'item_code' => 'QC-LBL-01', 'item_name' => 'Label QC', 'qty_requested' => '2.0000',
        ]]);
        $shortage = [[
            'id' => 44, 'wo_number' => 'WO-44-L2', 'wo_type' => 'L2', 'level_name' => 'Pembumbuan',
            'status' => 'Completed', 'qc_status' => 'PENDING', 'updated_at' => '2026-12-21 11:00:00+07',
            'pro_number' => 'PRO-44', 'product_name' => 'Keripik Original',
            'item_code' => 'QC-LBL-01', 'item_name' => 'Label QC', 'unit_code' => 'PCS',
        ]];
        $service = new D3NotificationService(new FakeD3NotificationDb($rows, [], $shortage));
        $result = $service->listForUser(8, 'ppic_manager', 50);
        $types = array_column($result['events'], 'type');
        $this->assertContains('spbb_lanjutan_qc', $types);
        $this->assertContains('qc_shortage', $types);
        foreach ($result['events'] as $event) {
            if ($event['type'] === 'spbb_lanjutan_qc') {
                $this->assertFalse($event['is_resolved']);
                $this->assertStringContainsString('QC-LBL-01', $event['message']);
                $this->assertStringContainsString('Cadangan dan sisa habis', $event['message']);
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function auditRows(): array
    {
        return [
            [
                'id' => 104, 'action' => 'REQUEST_SPBB_LANJUTAN', 'entity_type' => 'work_orders',
                'entity_id' => 44, 'document_number' => 'SPBBL-104', 'entity_label' => 'WO-44-L1',
                'created_at' => '2026-12-21 10:30:00+07', 'new_status' => null, 'result_status' => null,
                'payload_wo_number' => 'WO-44-L1', 'so_number' => null, 'so_status' => null,
                'spbb_number' => null, 'spbb_type' => null, 'spbb_status' => null,
                'spbb_wo_id' => null, 'spbb_pro_id' => null, 'qc_wo_id' => null,
                'wo_number' => 'WO-44-L1', 'wo_pro_id' => 9, 'wo_status' => 'Pending Material',
            ],
            [
                'id' => 103, 'action' => 'QC_FAIL', 'entity_type' => 'wo_qc_inspections',
                'entity_id' => 31, 'document_number' => 'QC-103', 'entity_label' => 'WO-31-L2',
                'created_at' => '2026-12-21 10:20:00+07', 'new_status' => null, 'result_status' => 'TIDAK_LULUS',
                'payload_wo_number' => 'WO-31-L2', 'so_number' => null, 'so_status' => null,
                'spbb_number' => null, 'spbb_type' => null, 'spbb_status' => null,
                'spbb_wo_id' => null, 'spbb_pro_id' => null, 'qc_wo_id' => 31,
                'wo_number' => 'WO-31-L2', 'wo_pro_id' => 8, 'wo_status' => 'Rework',
            ],
            [
                'id' => 102, 'action' => 'POST_SPBB', 'entity_type' => 'spbb_documents',
                'entity_id' => 22, 'document_number' => 'SPBB-102', 'entity_label' => 'SPBB-102',
                'created_at' => '2026-12-21 10:10:00+07', 'new_status' => 'Posted', 'result_status' => null,
                'payload_wo_number' => null, 'so_number' => null, 'so_status' => null,
                'spbb_number' => 'SPBB-102', 'spbb_type' => 'AWAL', 'spbb_status' => 'Posted',
                'spbb_wo_id' => 21, 'spbb_pro_id' => 7, 'qc_wo_id' => null,
                'wo_number' => null, 'wo_pro_id' => null, 'wo_status' => null,
            ],
            [
                'id' => 101, 'action' => 'APPROVE', 'entity_type' => 'sales_orders',
                'entity_id' => 15, 'document_number' => 'SO-101', 'entity_label' => 'SO-101',
                'created_at' => '2026-12-21 10:00:00+07', 'new_status' => 'Approved', 'result_status' => null,
                'payload_wo_number' => null, 'so_number' => 'SO-101', 'so_status' => 'Approved',
                'spbb_number' => null, 'spbb_type' => null, 'spbb_status' => null,
                'spbb_wo_id' => null, 'spbb_pro_id' => null, 'qc_wo_id' => null,
                'wo_number' => null, 'wo_pro_id' => null, 'wo_status' => null,
            ],
        ];
    }
}

final class FakeD3NotificationDb extends BaseConnection
{
    /** @var list<array{sql: string, binds: mixed}> */
    public array $queries = [];

    /**
     * @param list<array<string, mixed>> $auditRows
     * @param list<array<string, mixed>> $pendingRows
     */
    public function __construct(
        private array $auditRows,
        private array $pendingRows,
        private array $qcShortageRows = []
    ) {
        parent::__construct(['database' => 'fake', 'DBDriver' => 'Postgre']);
    }

    public function initialize(): bool { return true; }
    public function connect(bool $persistent = false) { return true; }
    public function reconnect(): bool { return true; }
    public function setDatabase(string $databaseName): bool { return true; }
    public function getVersion(): string { return '18.0'; }
    public function _close(): void {}
    public function affectedRows(): int { return 0; }
    public function error(): array { return ['code' => 0, 'message' => '']; }
    public function insertID() { return 0; }
    public function tableExists(string $tableName, bool $cached = true): bool { return true; }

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

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $this->queries[] = ['sql' => $sql, 'binds' => $binds];
        $rows = match (true) {
            str_contains($sql, '/*d3-notification-audit*/') => $this->auditRows,
            str_contains($sql, '/*d3-notification-pending*/') => $this->pendingRows,
            str_contains($sql, '/*d3-notification-qc-shortage*/') => $this->qcShortageRows,
            str_contains($sql, 'FROM sales_order_items soi') => [['id' => 99]],
            default => [],
        };

        return new FakeD3NotificationResult($rows);
    }
}

final class FakeD3NotificationResult extends BaseResult
{
    /** @param list<array<string, mixed>> $rows */
    public function __construct(private array $rows)
    {
        $conn = true;
        $res = null;
        parent::__construct($conn, $res);
    }

    public function getNumRows(): int { return count($this->rows); }
    public function getResultArray(): array { return $this->rows; }
    public function getRowArray(int $n = 0): ?array { return $this->rows[$n] ?? null; }
    public function getFieldCount(): int { return 0; }
    public function getFieldNames(): array { return []; }
    public function getFieldData(): array { return []; }
    public function freeResult(): void {}
    public function dataSeek(int $n = 0): bool { return true; }
    protected function fetchAssoc() { return false; }
    protected function fetchObject(string $className = 'stdClass') { return false; }
}
