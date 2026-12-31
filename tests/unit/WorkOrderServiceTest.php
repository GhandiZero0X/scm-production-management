<?php

declare(strict_types=1);

use App\Contracts\D2\InventoryAvailabilityServiceInterface;
use App\Contracts\D2\SpbbQueryServiceInterface;
use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\D2\WhProdConsumptionServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\WorkOrderRepositoryInterface;
use App\Modules\D3\Services\WorkOrderService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

final class WorkOrderServiceTest extends CIUnitTestCase
{
    public function testReleaseBlocksL2WhenL1NotCompletedAndPassedQc(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan', 'status' => 'In Progress', 'qc_status' => 'PENDING', 'qty_target' => '100', 'overhead_rate_snapshot' => '0'];
        $repo->workOrders[2] = ['id' => 2, 'pro_id' => 1, 'wo_number' => 'WO-1-L2', 'wo_type' => 'L2', 'level_name' => 'Pembumbuan', 'status' => 'Draft', 'qc_status' => 'PENDING', 'qty_target' => '100', 'overhead_rate_snapshot' => '0'];

        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $this->emptySpbbQuery());
        $this->expectException(DomainValidationException::class);
        $service->releaseWorkOrder(2, ['id' => 5, 'role_code' => 'production']);
    }

    public function testReleaseL1AndRejectsNonLineWoType(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan', 'status' => 'Draft', 'qc_status' => 'PENDING', 'qty_target' => '100', 'overhead_rate_snapshot' => '0'];
        $repo->workOrders[4] = ['id' => 4, 'pro_id' => 1, 'wo_number' => 'WO-1-QC', 'wo_type' => 'QC', 'level_name' => 'Inspeksi Mutu', 'status' => 'Draft', 'qc_status' => 'PENDING', 'qty_target' => '100', 'overhead_rate_snapshot' => '0'];
        $spbb = new class implements SpbbRequestServiceInterface {
            public array $calls = [];
            public function createRequest(array $payload, ?string $idempotencyKey = null): array
            {
                $this->calls[] = [$payload, $idempotencyKey];
                return ['id' => count($this->calls)];
            }
        };

        $service = new WorkOrderService($repo, $this->fakeAudit(), null, $spbb);
        $res = $service->releaseWorkOrder(1, ['id' => 5, 'role_code' => 'production']);
        $this->assertTrue($res['released']);
        $this->assertSame('Released', $repo->workOrders[1]['status']);
        $this->assertSame('BTH-PRO-202612-000001', $res['batch_number'] ?? null);

        try {
            $service->releaseWorkOrder(4, ['id' => 5, 'role_code' => 'production']);
            $this->fail('WO selain L1-L3 tidak boleh dirilis.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
        }
        $this->assertSame('Draft', $repo->workOrders[4]['status']);
    }

    public function testReleaseStillSendsSpbbDraftWhenStockInsufficient(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan', 'status' => 'Draft', 'qc_status' => 'PENDING', 'qty_target' => '100', 'overhead_rate_snapshot' => '0'];
        $repo->snapshots = [
            10 => ['id' => 10, 'work_order_id' => 1, 'item_id' => 4, 'item_code' => 'RM-KTG-01', 'item_type_snapshot' => 'RM', 'qty_required' => '10.0000', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '18000.00', 'subtotal_cost' => '180000.00'],
        ];

        $avail = new class implements InventoryAvailabilityServiceInterface {
            public function checkRmStock(array $requiredItems): array
            {
                return [
                    'is_sufficient' => false,
                    'items'         => [[
                        'item_id'                  => 4,
                        'qty_required'             => '10.0000',
                        'recommended_from_wh_prod' => '0.0000',
                        'net_spbb_qty'             => '10.0000',
                    ]],
                ];
            }
        };
        $spbbReq = new class implements SpbbRequestServiceInterface {
            public array $created = [];
            public function createRequest(array $payload, ?string $idempotencyKey = null): array
            {
                $this->created[] = $payload;
                return ['id' => 99, 'status' => 'Draft'];
            }
        };

        $service = new WorkOrderService($repo, $this->fakeAudit(), $avail, $spbbReq);
        $res     = $service->releaseWorkOrder(1, ['id' => 5, 'role_code' => 'production']);

        $this->assertTrue($res['released']);
        $this->assertSame('Released', $res['status']);
        $this->assertSame('Released', $repo->workOrders[1]['status']);
        $this->assertCount(1, $spbbReq->created);
        $this->assertSame('10.0000', $spbbReq->created[0]['items'][0]['qty_requested']);
    }

    public function testReleaseLocksWhProdItemsInAscendingOrderBeforeCheckingAvailability(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan', 'status' => 'Draft', 'qc_status' => 'PENDING', 'qty_target' => '100', 'overhead_rate_snapshot' => '0'];
        // Item 9 sengaja sebelum item 4: urutan kunci tidak boleh mengikuti
        // urutan snapshot, supaya rilis multi-item tidak saling deadlock.
        $repo->snapshots = [
            11 => ['id' => 11, 'work_order_id' => 1, 'item_id' => 9, 'item_code' => 'RM-BMB-01', 'item_type_snapshot' => 'RM', 'qty_required' => '5.0000', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '1000.00', 'subtotal_cost' => '5000.00'],
            10 => ['id' => 10, 'work_order_id' => 1, 'item_id' => 4, 'item_code' => 'RM-KTG-01', 'item_type_snapshot' => 'RM', 'qty_required' => '10.0000', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '18000.00', 'subtotal_cost' => '180000.00'],
        ];

        $avail = new class($repo) implements InventoryAvailabilityServiceInterface {
            /** @var list<string>|null */
            public ?array $lockKeysAtCheck = null;

            public function __construct(private InMemoryWorkOrderRepository $repo)
            {
            }

            public function checkRmStock(array $requiredItems): array
            {
                $this->lockKeysAtCheck = [];
                foreach ($this->repo->queries as [$sql, $binds]) {
                    if (str_contains($sql, 'wh-prod-release-lock')) {
                        $this->lockKeysAtCheck[] = (string) ($binds[0] ?? '');
                    }
                }

                return [
                    'is_sufficient' => true,
                    'items'         => [
                        ['item_id' => 9, 'qty_required' => '5.0000', 'wh_prod_active_qty' => '5.0000', 'recommended_from_wh_prod' => '5.0000'],
                        ['item_id' => 4, 'qty_required' => '10.0000', 'wh_prod_active_qty' => '10.0000', 'recommended_from_wh_prod' => '10.0000'],
                    ],
                ];
            }
        };
        $spbbReq = new class implements SpbbRequestServiceInterface {
            public array $created = [];
            public function createRequest(array $payload, ?string $idempotencyKey = null): array
            {
                $this->created[] = $payload;
                return ['id' => 99, 'status' => 'Draft'];
            }
        };

        $service = new WorkOrderService($repo, $this->fakeAudit(), $avail, $spbbReq);
        $res     = $service->releaseWorkOrder(1, ['id' => 5, 'role_code' => 'production']);

        $this->assertTrue($res['released']);
        // Kunci reservasi kedua item sudah dipegang sebelum saldo WH-PROD
        // dan jatah WO lain dibaca, urut item_id naik.
        $this->assertSame(
            ['wh-prod-release-item-4', 'wh-prod-release-item-9'],
            $avail->lockKeysAtCheck
        );
        $this->assertSame('10.0000', $repo->snapshots[10]['qty_from_wh_prod']);
        $this->assertSame('5.0000', $repo->snapshots[11]['qty_from_wh_prod']);
        $this->assertSame([], $spbbReq->created);
    }

    public function testExecuteComputesUtilityMetersAndMaterialLeftover(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = [
            'id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan',
            'status' => 'Released', 'qc_status' => 'PENDING', 'qty_target' => '100.0000', 'qty_output' => '0.0000',
            'overhead_rate_snapshot' => '500.00', 'started_at' => null, 'operator_name' => null, 'execution_notes' => null,
            'pro_number' => 'PRO-1', 'pro_type' => 'TUNGGAL', 'pro_status' => 'In Progress', 'item_fg_id' => 1, 'pro_qty_target' => '100.0000',
            'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Original', 'unit_code' => 'PCS', 'released_by_name' => 'Budi',
        ];
        $repo->snapshots = [
            10 => ['id' => 10, 'work_order_id' => 1, 'item_id' => 4, 'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang', 'unit_code' => 'KG', 'item_type_snapshot' => 'RM', 'qty_required' => '12.0000', 'qty_from_wh_prod' => '2.0000', 'qty_leftover' => '0.0000', 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '18000.00', 'subtotal_cost' => '216000.00'],
            11 => ['id' => 11, 'work_order_id' => 1, 'item_id' => 9, 'item_code' => 'JSA-LST-01', 'item_name' => 'Listrik', 'unit_code' => 'KWH', 'item_type_snapshot' => 'JASA', 'qty_required' => '10.0000', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => null, 'meter_end' => null, 'qty_consumed' => '10.0000', 'standard_cost_snapshot' => '1500.00', 'subtotal_cost' => '15000.00'],
        ];

        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $this->emptySpbbQuery(), null, null, $this->fakeWhProdConsumption());
        $service->executeWorkOrder(1, [
            'submit_action' => 'complete',
            'qty_output'    => '100',
            'operator_name' => 'Budi',
            'rm'            => [10 => ['qty_leftover' => '2.0000', 'variance_reason' => 'Kentang lebih kecil dari biasanya']],
            'jasa'          => [11 => ['meter_start' => '100.0000', 'meter_end' => '112.0000', 'variance_reason' => 'Penggorengan diulang sekali']],
        ], ['id' => 5, 'role_code' => 'production']);

        $this->assertSame('Completed', $repo->workOrders[1]['status']);
        $this->assertSame('PENDING', $repo->workOrders[1]['qc_status']);
        $this->assertSame('10.0000', $repo->snapshots[10]['qty_consumed']); // 12 - 2
        $this->assertSame('12.0000', $repo->snapshots[11]['qty_consumed']); // 112 - 100
        $this->assertSame('180000.00', $repo->workOrders[1]['hpp_material_snapshot']); // 10 * 18000
        $this->assertSame('18000.00', $repo->workOrders[1]['hpp_overhead_snapshot']);  // 12 * 1500
    }

    public function testExecuteRequiresVarianceReasonForMaterialAndUtility(): void
    {
        $makeService = function (): array {
            $repo = new InMemoryWorkOrderRepository();
            $repo->workOrders[1] = [
                'id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan',
                'status' => 'Released', 'qc_status' => 'PENDING', 'qty_target' => '100.0000', 'qty_output' => '0.0000',
                'overhead_rate_snapshot' => '0', 'started_at' => null, 'operator_name' => null, 'execution_notes' => null,
            ];
            $repo->snapshots = [
                10 => ['id' => 10, 'work_order_id' => 1, 'item_id' => 4, 'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang', 'unit_code' => 'KG', 'item_type_snapshot' => 'RM', 'qty_recipe' => '10.0000', 'qty_reserve' => '2.0000', 'qty_required' => '12.0000', 'qty_leftover' => '0.0000', 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '18000.00', 'subtotal_cost' => '0.00'],
                11 => ['id' => 11, 'work_order_id' => 1, 'item_id' => 9, 'item_code' => 'JSA-LST-01', 'item_name' => 'Listrik', 'unit_code' => 'KWH', 'item_type_snapshot' => 'JASA', 'qty_required' => '10.0000', 'qty_leftover' => '0.0000', 'meter_start' => null, 'meter_end' => null, 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '1500.00', 'subtotal_cost' => '0.00'],
            ];

            return [$repo, new WorkOrderService($repo, $this->fakeAudit(), null, null, $this->emptySpbbQuery(), null, null, $this->fakeWhProdConsumption())];
        };
        $actor = ['id' => 5, 'role_code' => 'production'];
        $base  = ['submit_action' => 'complete', 'qty_output' => '100', 'operator_name' => 'Budi'];

        foreach ([
            'bahan melebihi resep' => [
                'rm' => [10 => ['qty_consumed' => '11.0000']],
                'jasa' => [11 => ['meter_start' => '100.0000', 'meter_end' => '110.0000']],
            ],
            'bahan kurang dari resep' => [
                'rm' => [10 => ['qty_consumed' => '9.0000']],
                'jasa' => [11 => ['meter_start' => '100.0000', 'meter_end' => '110.0000']],
            ],
            'utilitas melebihi standar' => [
                'rm' => [10 => ['qty_consumed' => '10.0000']],
                'jasa' => [11 => ['meter_start' => '100.0000', 'meter_end' => '112.0000']],
            ],
        ] as $label => $usage) {
            [$repo, $service] = $makeService();
            try {
                $service->executeWorkOrder(1, $base + $usage, $actor);
                $this->fail('Pemakaian ' . $label . ' tanpa catatan selisih harus ditolak.');
            } catch (DomainValidationException $e) {
                $this->assertSame(422, $e->getHttpStatus(), $label);
                $this->assertStringContainsString('Catatan selisih', $e->getMessage(), $label);
                $this->assertSame('Released', $repo->workOrders[1]['status'], $label);
            }
        }

        // Simpan progres bahan yang belum penuh tidak wajib beralasan,
        // tetapi pemakaian yang sudah melebihi standar tetap wajib.
        [, $service] = $makeService();
        $service->executeWorkOrder(1, [
            'submit_action' => 'save_progress', 'qty_output' => '50', 'operator_name' => 'Budi',
            'rm' => [10 => ['qty_consumed' => '5.0000']],
            'jasa' => [11 => ['meter_start' => '100.0000', 'meter_end' => '105.0000']],
        ], $actor);

        [$repo, $service] = $makeService();
        $service->executeWorkOrder(1, $base + [
            'rm' => [10 => ['qty_consumed' => '11.0000', 'variance_reason' => 'Banyak kentang rusak']],
            'jasa' => [11 => ['meter_start' => '100.0000', 'meter_end' => '112.0000', 'variance_reason' => 'Penggorengan diulang']],
        ], $actor);
        $this->assertSame('Completed', $repo->workOrders[1]['status']);
    }

    public function testExecuteCompleteRejectsEmptyUtilityMeters(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = [
            'id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan',
            'status' => 'Released', 'qc_status' => 'PENDING', 'qty_target' => '100.0000', 'qty_output' => '0.0000',
            'overhead_rate_snapshot' => '0',
        ];
        $repo->snapshots = [
            11 => ['id' => 11, 'work_order_id' => 1, 'item_id' => 9, 'item_code' => 'JSA-LST-01', 'item_name' => 'Listrik', 'unit_code' => 'KWH', 'item_type_snapshot' => 'JASA', 'qty_required' => '10.0000', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => null, 'meter_end' => null, 'qty_consumed' => '10.0000', 'standard_cost_snapshot' => '1500.00', 'subtotal_cost' => '15000.00'],
        ];

        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $this->emptySpbbQuery());
        try {
            $service->executeWorkOrder(1, [
                'submit_action' => 'complete',
                'qty_output'    => '100',
                'operator_name' => 'Budi',
            ], ['id' => 5, 'role_code' => 'production']);
            $this->fail('Selesaikan WO dengan meter utilitas kosong harus ditolak.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertStringContainsString('Meter awal dan meter akhir utilitas wajib diisi', $e->getMessage());
        }
    }

    public function testExecuteRejectsNonLineWoTypeAndNegativeQtyAndFutureDate(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-QC', 'wo_type' => 'QC', 'status' => 'Released', 'qc_status' => 'PENDING', 'qty_target' => '100', 'qty_output' => '0', 'overhead_rate_snapshot' => '0'];
        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $this->emptySpbbQuery());
        try {
            $service->executeWorkOrder(1, ['submit_action' => 'complete', 'qty_output' => '100'], ['id' => 5, 'role_code' => 'production']);
            $this->fail('WO selain L1-L3 tidak boleh dieksekusi Production.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
        }

        $repo->workOrders[1]['wo_type'] = 'L1';
        try {
            $service->executeWorkOrder(1, ['submit_action' => 'complete', 'qty_output' => '-5'], ['id' => 5, 'role_code' => 'production']);
            $this->fail('Qty negatif harus ditolak.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
        }
        try {
            $service->executeWorkOrder(1, ['submit_action' => 'complete', 'qty_output' => '100', 'completed_at' => '2999-01-01 10:00'], ['id' => 5, 'role_code' => 'production']);
            $this->fail('Tanggal masa depan harus ditolak.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
        }
    }

    public function testQcGateFailSetsReworkAndPassConsumesWhProdOnce(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'status' => 'Completed', 'qc_status' => 'PENDING', 'qty_target' => '100', 'qty_output' => '100', 'overhead_rate_snapshot' => '0', 'pro_number' => 'PRO-1'];
        $repo->snapshots = [
            10 => ['id' => 10, 'work_order_id' => 1, 'item_id' => 4, 'item_type_snapshot' => 'RM', 'qty_required' => '12.0000', 'qty_from_wh_prod' => '2.0000', 'qty_leftover' => '2.0000', 'qty_consumed' => '10.0000', 'standard_cost_snapshot' => '18000.00', 'subtotal_cost' => '180000.00'],
        ];
        $consume = new class implements WhProdConsumptionServiceInterface {
            public array $calls = [];
            public function consumeNet(array $payload, ?string $idempotencyKey = null): array
            {
                $this->calls[] = [$payload, $idempotencyKey];
                return ['posted' => true];
            }
        };
        $spbb = new class implements SpbbQueryServiceInterface {
            public function listByWorkOrder(array $filter = []): array
            {
                return [['spbb_id' => 1, 'spbb_type' => 'AWAL', 'status' => 'Posted', 'items' => [['item_id' => 4, 'qty_issued' => '10.0000']]]];
            }
        };
        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $spbb, null, null, $consume);

        try {
            $service->updateQcStatus(1, ['qc_status' => 'LULUS', 'inspector_id' => 5, 'role_code' => 'production']);
            $this->fail('Production tidak boleh meluluskan QC.');
        } catch (DomainValidationException $e) {
            $this->assertSame(403, $e->getHttpStatus());
        }

        $failRes = $service->updateQcStatus(1, ['qc_status' => 'TIDAK_LULUS', 'notes' => 'Segel bocor', 'inspector_id' => 7, 'role_code' => 'qc_inspector', 'check_sequence' => 1, 'wo_qc_inspection_id' => 601, 'inspection_number' => 'QCI-601', 'qty_good' => '0', 'qty_reject' => '100']);
        $this->assertSame('Rework', $repo->workOrders[1]['status']);
        $this->assertSame('100.0000', $failRes['qty_output']);
        $this->assertArrayNotHasKey('qty_good', $failRes);
        $this->assertArrayNotHasKey('qty_reject', $failRes);
        $this->assertArrayNotHasKey('qty_rework', $failRes);
        $this->assertSame([], $consume->calls);

        $repo->workOrders[1]['status'] = 'Completed';
        $repo->workOrders[1]['qc_status'] = 'PENDING';
        $passRes = $service->updateQcStatus(1, ['qc_status' => 'LULUS', 'inspector_id' => 7, 'role_code' => 'qc_inspector', 'check_sequence' => 2, 'wo_qc_inspection_id' => 602, 'inspection_number' => 'QCI-602']);
        $this->assertSame('100.0000', $passRes['qty_output']);
        $this->assertSame('BTH-PRO-202612-000001', $passRes['batch_number']);
        $this->assertSame('Completed', $repo->workOrders[1]['status']);
        $this->assertSame('LULUS', $repo->workOrders[1]['qc_status']);
        $this->assertCount(1, $consume->calls);
        $this->assertStringStartsWith('prod-consume-wo-1-delta-', $consume->calls[0][1]);
    }

    public function testQcGateL3SampleBelowStandardDoesNotFlipInspectorDecision(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L3', 'wo_type' => 'L3', 'status' => 'Completed', 'qc_status' => 'PENDING', 'qty_target' => '400', 'qty_output' => '398', 'net_weight_grams' => '100.00', 'overhead_rate_snapshot' => '0', 'pro_number' => 'PRO-1'];
        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $this->emptySpbbQuery(), null, null, $this->fakeWhProdConsumption());

        // Sampel minimum 95g di bawah standar 100g hanya dicatat.
        // QC Inspector memilih LULUS tanpa catatan, hasilnya tetap LULUS.
        $pass = $service->updateQcStatus(1, [
            'qc_status' => 'LULUS', 'inspector_id' => 7, 'role_code' => 'qc_inspector',
            'check_sequence' => 1, 'wo_qc_inspection_id' => 701, 'inspection_number' => 'QCI-701',
            'sample_weight_min_g' => '95.00', 'sample_weight_avg_g' => '98.50',
        ]);
        $this->assertSame('LULUS', $pass['qc_status']);
        $this->assertSame('Completed', $pass['wo_status']);
        $this->assertSame('LULUS', $repo->workOrders[1]['qc_status']);
        $this->assertSame('95.00', $pass['sample_weight_min_g']);
        $this->assertSame('98.50', $pass['sample_weight_avg_g']);

        // Arah sebaliknya juga tetap, TIDAK_LULUS tidak berubah jadi lulus
        // hanya karena berat sampel dicatat.
        $repo->workOrders[1]['status'] = 'Completed';
        $repo->workOrders[1]['qc_status'] = 'PENDING';
        $fail = $service->updateQcStatus(1, [
            'qc_status' => 'TIDAK_LULUS', 'notes' => 'Segel kemasan bocor', 'inspector_id' => 7,
            'role_code' => 'qc_inspector', 'check_sequence' => 2,
            'wo_qc_inspection_id' => 702, 'inspection_number' => 'QCI-702',
            'sample_weight_min_g' => '95.00', 'sample_weight_avg_g' => '98.50',
        ]);
        $this->assertSame('TIDAK_LULUS', $fail['qc_status']);
        $this->assertSame('Rework', $fail['wo_status']);
        $this->assertSame('TIDAK_LULUS', $repo->workOrders[1]['qc_status']);
        $this->assertSame('95.00', $fail['sample_weight_min_g']);
        $this->assertSame('98.50', $fail['sample_weight_avg_g']);
    }

    public function testExecuteRejectsWhenSpbbAwalNotPosted(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = [
            'id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan',
            'status' => 'Released', 'qc_status' => 'PENDING', 'qty_target' => '100.0000', 'qty_output' => '0.0000',
            'overhead_rate_snapshot' => '0',
        ];
        $spbbQuery = new class implements SpbbQueryServiceInterface {
            public function listByWorkOrder(array $filter = []): array
            {
                return [['id' => 10, 'spbb_type' => 'AWAL', 'status' => 'Draft']];
            }
        };

        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $spbbQuery);
        try {
            $service->executeWorkOrder(1, ['submit_action' => 'complete', 'qty_output' => '100'], ['id' => 5, 'role_code' => 'production']);
            $this->fail('Seharusnya ditolak karena SPBB Awal masih Draft.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertStringContainsString('SPBB Awal belum diposting', $e->getMessage());
        }
    }

    public function testExecuteRejectsDecimalQtyOutput(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = [
            'id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan',
            'status' => 'Released', 'qc_status' => 'PENDING', 'qty_target' => '100.0000', 'qty_output' => '0.0000',
            'overhead_rate_snapshot' => '0',
        ];
        $spbbQuery = new class implements SpbbQueryServiceInterface {
            public function listByWorkOrder(array $filter = []): array
            {
                return [['id' => 10, 'spbb_type' => 'AWAL', 'status' => 'Posted']];
            }
        };

        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $spbbQuery);
        try {
            $service->executeWorkOrder(1, ['submit_action' => 'complete', 'qty_output' => '89.9999'], ['id' => 5, 'role_code' => 'production']);
            $this->fail('Seharusnya ditolak karena qty_output bukan bilangan bulat.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertStringContainsString('bilangan bulat', $e->getMessage());
        }
    }

    public function testExecuteVarianceReasonStoredInExecutionNotes(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[3] = [
            'id' => 3, 'pro_id' => 1, 'wo_number' => 'WO-1-L3', 'wo_type' => 'L3', 'level_name' => 'Pengemasan',
            'status' => 'Released', 'qc_status' => 'PENDING', 'qty_target' => '400.0000', 'qty_output' => '0.0000',
            'overhead_rate_snapshot' => '0', 'execution_notes' => null,
        ];
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'status' => 'Completed', 'qc_status' => 'LULUS', 'qty_target' => '40', 'qty_output' => '40', 'overhead_rate_snapshot' => '0'];
        $repo->workOrders[2] = ['id' => 2, 'pro_id' => 1, 'wo_number' => 'WO-1-L2', 'wo_type' => 'L2', 'status' => 'Completed', 'qc_status' => 'LULUS', 'qty_target' => '40', 'qty_output' => '40', 'overhead_rate_snapshot' => '0'];
        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $this->emptySpbbQuery());
        $service->executeWorkOrder(3, [
            'submit_action'   => 'complete',
            'qty_output'      => '398',
            'operator_name'   => 'Budi',
            'variance_reason' => '2 pcs kemasan rusak saat pengemasan',
        ], ['id' => 5, 'role_code' => 'production']);
        $this->assertSame('Completed', $repo->workOrders[3]['status']);
        $this->assertStringContainsString('2 pcs kemasan rusak', (string) $repo->workOrders[3]['execution_notes']);
        $this->assertArrayNotHasKey('variance_reason', $repo->workOrders[3]);
        $this->assertArrayNotHasKey('qty_good', $repo->workOrders[3]);
    }

    public function testQcGateRecordsQcConsumableUsageAndReinspectionUsesReserve(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L2', 'wo_type' => 'L2', 'status' => 'Completed', 'qc_status' => 'PENDING', 'qty_target' => '100', 'qty_output' => '100', 'overhead_rate_snapshot' => '0', 'pro_number' => 'PRO-1'];
        $repo->snapshots = [
            20 => ['id' => 20, 'work_order_id' => 1, 'item_id' => 12, 'item_code' => 'QC-LBL-01', 'item_name' => 'Label QC', 'unit_code' => 'PCS', 'item_type_snapshot' => 'QC_CONSUMABLE', 'usage_basis_snapshot' => 'PER_INSPECTION', 'qty_recipe' => '2.0000', 'qty_reserve' => '2.0000', 'qty_reserve_used' => '0.0000', 'qty_required' => '4.0000', 'qty_additional' => '0.0000', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '4.0000', 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '500.00', 'subtotal_cost' => '2000.00'],
        ];
        $consume = new class implements WhProdConsumptionServiceInterface {
            public array $calls = [];
            public function consumeNet(array $payload, ?string $idempotencyKey = null): array
            {
                $this->calls[] = [$payload, $idempotencyKey];
                return ['posted' => true, 'consumption_type' => $payload['consumption_type'] ?? 'PROD_CONSUME'];
            }
        };
        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $this->emptySpbbQuery(), null, null, $consume);

        foreach (['production', 'ppic_manager', ''] as $role) {
            try {
                $service->updateQcStatus(1, [
                    'qc_status' => 'TIDAK_LULUS', 'notes' => 'Temuan QC', 'inspector_id' => 5, 'role_code' => $role,
                    'wo_qc_inspection_id' => 501, 'inspection_number' => 'QCI-1',
                    'qc_consumables' => [20 => '2'],
                ]);
                $this->fail('Hanya QC Inspector yang mengisi qty terpakai Perlengkapan QC.');
            } catch (DomainValidationException $e) {
                $this->assertSame(403, $e->getHttpStatus());
            }
        }

        $fail = $service->updateQcStatus(1, [
            'qc_status' => 'TIDAK_LULUS', 'notes' => 'Bumbu menggumpal', 'inspector_id' => 7,
            'role_code' => 'qc_inspector', 'check_sequence' => 1,
            'wo_qc_inspection_id' => 501, 'inspection_number' => 'QCI-1',
            'qc_consumables' => [20 => '2'],
        ]);
        $this->assertSame('2.0000', $fail['qc_consumables'][0]['qty_used']);
        $this->assertSame('2.0000', $repo->snapshots[20]['qty_consumed']);
        $this->assertSame('2.0000', $repo->snapshots[20]['qty_leftover']);
        $this->assertSame('0.0000', $repo->snapshots[20]['qty_reserve_used']);
        $this->assertSame('QC_INSPECTION', $consume->calls[0][0]['consumption_type']);
        $this->assertSame('qc_inspector', $consume->calls[0][0]['actor_role_code']);

        // Reinspection memakai cadangan 2, sisa alokasi menjadi 0.
        $repo->workOrders[1]['status'] = 'Completed';
        $repo->workOrders[1]['qc_status'] = 'PENDING';
        $pass = $service->updateQcStatus(1, [
            'qc_status' => 'LULUS', 'inspector_id' => 7, 'role_code' => 'qc_inspector',
            'check_sequence' => 2, 'wo_qc_inspection_id' => 502, 'inspection_number' => 'QCI-2',
            'qc_consumables' => [['wo_bom_snapshot_id' => 20, 'qty_used' => '2']],
        ]);
        $this->assertSame('4.0000', $pass['qc_consumables'][0]['qty_consumed_total']);
        $this->assertSame('0.0000', $pass['qc_consumables'][0]['qty_reserve_remaining']);
        $this->assertSame('2.0000', $repo->snapshots[20]['qty_reserve_used']);
        $this->assertSame('2000.00', $repo->snapshots[20]['subtotal_cost']);
    }

    public function testProductionExecutionRejectsQcUsageInput(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'status' => 'Released', 'qc_status' => 'PENDING', 'qty_target' => '100', 'qty_output' => '0', 'overhead_rate_snapshot' => '0'];
        $service = new WorkOrderService($repo, $this->fakeAudit(), null, null, $this->emptySpbbQuery());
        foreach ([
            ['submit_action' => 'complete', 'qty_output' => '100', 'qc_consumables' => [20 => '2']],
            ['submit_action' => 'save_operator', 'operator_name' => 'Budi', 'rm' => [10 => ['qty_used' => '2']]],
        ] as $input) {
            try {
                $service->executeWorkOrder(1, $input, ['id' => 5, 'role_code' => 'production']);
                $this->fail('Production tidak boleh mengisi qty terpakai Perlengkapan QC.');
            } catch (DomainValidationException $e) {
                $this->assertSame(403, $e->getHttpStatus());
            }
        }
    }

    private function emptySpbbQuery(): SpbbQueryServiceInterface
    {
        return new class implements SpbbQueryServiceInterface {
            public function listByWorkOrder(array $filter = []): array { return []; }
        };
    }

    private function fakeWhProdConsumption(): WhProdConsumptionServiceInterface
    {
        return new class implements WhProdConsumptionServiceInterface {
            public function consumeNet(array $payload, ?string $idempotencyKey = null): array { return ['posted' => true]; }
        };
    }

    private function fakeAudit(): AuditLogServiceInterface
    {
        return new class implements AuditLogServiceInterface {
            public function record(array $dto): array { return ['id' => 1]; }
            public function search(array $filter = []): array { return []; }
        };
    }
}

final class InMemoryWorkOrderRepository implements WorkOrderRepositoryInterface
{
    public array $workOrders = [];
    public array $snapshots = [];
    /** @var list<array{0: string, 1: list<mixed>}> */
    public array $queries = [];
    public array $qcUsageInserts = [];
    public array $inspections = [
        501 => ['id' => 501, 'work_order_id' => 1, 'pro_id' => 1, 'inspection_number' => 'QCI-1', 'check_sequence' => 1, 'result_status' => 'TIDAK_LULUS', 'inspector_id' => 7],
        502 => ['id' => 502, 'work_order_id' => 1, 'pro_id' => 1, 'inspection_number' => 'QCI-2', 'check_sequence' => 2, 'result_status' => 'LULUS', 'inspector_id' => 7],
        601 => ['id' => 601, 'work_order_id' => 1, 'pro_id' => 1, 'inspection_number' => 'QCI-601', 'check_sequence' => 1, 'result_status' => 'TIDAK_LULUS', 'inspector_id' => 7],
        602 => ['id' => 602, 'work_order_id' => 1, 'pro_id' => 1, 'inspection_number' => 'QCI-602', 'check_sequence' => 2, 'result_status' => 'LULUS', 'inspector_id' => 7],
        701 => ['id' => 701, 'work_order_id' => 1, 'pro_id' => 1, 'inspection_number' => 'QCI-701', 'check_sequence' => 1, 'result_status' => 'LULUS', 'inspector_id' => 7],
        702 => ['id' => 702, 'work_order_id' => 1, 'pro_id' => 1, 'inspection_number' => 'QCI-702', 'check_sequence' => 2, 'result_status' => 'TIDAK_LULUS', 'inspector_id' => 7],
    ];
    public array $usedInspectionIds = [];

    public function connection(): BaseConnection
    {
        $owner = $this;
        return new class($owner) extends BaseConnection {
            public function __construct(private InMemoryWorkOrderRepository $owner) { parent::__construct(['database' => 'fake', 'DBDriver' => 'Postgre']); }
            public function initialize(): bool { return true; }
            public function connect(bool $persistent = false) { return true; }
            public function reconnect(): bool { return true; }
            public function setDatabase(string $databaseName): bool { return true; }
            public function getVersion(): string { return '18.0'; }
            public function _close(): void {}
            public function affectedRows(): int { return 0; }
            public function getFieldNames($tableName) { return $tableName === 'wo_bom_snapshots' ? ['variance_reason'] : []; }
            public function error(): array { return ['code' => 0, 'message' => '']; }
            public function insertID() { return 0; }
            public function transBegin(bool $testMode = false): bool { return true; }
            public function transCommit(): bool { return true; }
            public function transRollback(): bool { return true; }
            public function transStatus(): bool { return true; }
            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                $owner = $this->owner;
                $owner->queries[] = [$sql, is_array($binds) ? array_values($binds) : []];
                return new class($sql, $owner, is_array($binds) ? $binds : []) {
                    public function __construct(private string $sql, private InMemoryWorkOrderRepository $owner, private array $binds = []) {}
                    public function getRowArray(): ?array
                    {
                        if (str_contains($this->sql, 'qc-gate-inspection')) {
                            return $this->owner->inspections[(int) ($this->binds[0] ?? 0)] ?? null;
                        }
                        if (str_contains($this->sql, 'qc-gate-used') || str_contains($this->sql, 'qc-gate-usage')) {
                            $iid = (int) ($this->binds[0] ?? 0);
                            if (in_array($iid, $this->owner->usedInspectionIds, true)) return ['id' => 1];
                            foreach ($this->owner->qcUsageInserts as $u) { if ((int) ($u['wo_qc_inspection_id'] ?? 0) === $iid) return ['id' => 1]; }
                            return null;
                        }
                        if (str_contains($this->sql, 'SUM(subtotal_cost)')) {
                            $total = '0.00';
                            foreach ($this->owner->snapshots as $snap) {
                                if (in_array($snap['item_type_snapshot'] ?? '', ['RM', 'QC_CONSUMABLE'], true)) {
                                    $total = bcadd($total, (string) ($snap['subtotal_cost'] ?? '0'), 2);
                                }
                            }
                            return ['total' => $total];
                        }
                        return ['id' => 1, 'batch_number' => 'BTH-PRO-202612-000001', 'batch_started_at' => '2026-12-13 08:00:00+07'];
                    }
                    public function getResultArray(): array
                    {
                        if (str_contains($this->sql, "item_type_snapshot = 'QC_CONSUMABLE'")) {
                            return array_values(array_filter(
                                $this->owner->snapshots,
                                static fn (array $snap): bool => ($snap['item_type_snapshot'] ?? '') === 'QC_CONSUMABLE'
                            ));
                        }
                        return [$this->getRowArray()];
                    }
                };
            }
            public function table($tableName)
            {
                $owner = $this->owner;
                return new class($owner, (string) $tableName) {
                    public function __construct(private InMemoryWorkOrderRepository $owner, private string $tableName) {}
                    public function insert(array $data): bool
                    {
                        if ($this->tableName === 'wo_qc_consumable_usages') {
                            $this->owner->qcUsageInserts[] = $data;
                        }
                        return true;
                    }
                };
            }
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
    }

    public function listWorkOrders(array $filters = []): array { return array_values($this->workOrders); }
    public function findWorkOrder(int $woId): ?array { return $this->workOrders[$woId] ?? null; }
    public function findProWorkOrders(int $proId): array { return array_values($this->workOrders); }
    public function findWoSnapshots(int $woId): array { return array_values($this->snapshots); }
    public function lockWorkOrder(int $woId): ?array { return $this->workOrders[$woId] ?? null; }
    public function updateWorkOrder(int $woId, array $data): void { $this->workOrders[$woId] = array_merge($this->workOrders[$woId], $data); }
    public function updateWoSnapshot(int $snapId, array $data): void { $this->snapshots[$snapId] = array_merge($this->snapshots[$snapId], $data); }
    public function updatePro(int $proId, array $data): void {}
    public function recalculateProHpp(int $proId): void {}
}
