<?php

declare(strict_types=1);

namespace Tests\Feature\D2;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Contracts\D2\DispatchTraceServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\D4\DeliveryOrderDispatchServiceInterface;
use App\Contracts\D4\DeliveryOrderQueryServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\BatchDispositionService;
use App\Modules\D2\Services\DispatchTraceService;
use App\Modules\D2\Services\DoDispatchService;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\InventoryAvailabilityService;
use App\Modules\D2\Services\IrReceiptQueueService;
use App\Modules\D2\Services\ReturnReceiptQueryService;
use App\Modules\D2\Services\SpbbQueryService;
use App\Modules\D2\Services\SpbbRequestService;
use App\Modules\D2\Services\StockBalanceQueryService;
use App\Modules\D2\Services\StockLedgerQueryService;
use App\Modules\D2\Services\StockMutationService;
use App\Modules\D2\Services\WarehouseQueryService;
use App\Modules\D2\Services\WhProdConsumptionService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\D2\AbstractFakeDbConnection;
use Tests\Support\D2\InMemoryAuditLogService;
use Tests\Support\D2\TestDbResult;

/**
 * End-to-end REST API v1 contract test for all 11 Domain D2 endpoints (API-08 s.d. API-18),
 * global envelopes, decimal string precision, WIB ISO-8601 timestamps, RBAC, Idempotency-Key,
 * header forwarding, and SRS v11 negative validation rules.
 */
final class WarehouseApiContractTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const CLOCK_DATE   = '2026-12-15';
    private const WIB_REGEX    = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+07:00$/';

    protected function tearDown(): void
    {
        Services::reset(true);
        parent::tearDown();
    }

    public function testAllElevenD2EndpointsPositiveContractCompliance(): void
    {
        $h = $this->wireMockedServices();

        // API-08: GET /api/v1/inventory/warehouses
        $res08 = $this->withSession($this->sessionFor('warehouse', 6))
            ->get('api/v1/inventory/warehouses');
        $res08->assertStatus(200);
        $json08 = $this->decodeJson($res08->getJSON());
        $this->assertSuccessEnvelope($json08);
        $this->assertNotEmpty($json08['data']);
        $this->assertArrayHasKey('warehouse_id', $json08['data'][0]);
        $this->assertArrayHasKey('has_active_stock', $json08['data'][0]['locations'][0]);

        // API-09: GET /api/v1/inventory/rm-availability
        $res09 = $this->withSession($this->sessionFor('production', 5))
            ->get('api/v1/inventory/rm-availability?items[0][item_id]=4&items[0][qty_required]=150');
        $res09->assertStatus(200);
        $json09 = $this->decodeJson($res09->getJSON());
        $this->assertSuccessEnvelope($json09);
        $this->assertTrue($json09['data']['is_sufficient']);
        $this->assertSame('100.0000', $json09['data']['items'][0]['wh_prod_active_qty']);
        $this->assertSame('200.0000', $json09['data']['items'][0]['wh_rm_active_qty']);
        $this->assertSame('100.0000', $json09['data']['items'][0]['recommended_from_wh_prod']);
        $this->assertSame('50.0000', $json09['data']['items'][0]['net_spbb_qty']);
        $this->assertSame('0.0000', $json09['data']['items'][0]['shortage_qty']);

        // API-10: POST /api/v1/inventory/spbb-requests (AWAL + LANJUTAN with headers)
        $res10Awal = $this->withSession($this->sessionFor('production', 5))
            ->withHeaders([
                'Idempotency-Key'  => 'idem-api10-awal-1',
                'X-Request-Domain' => 'D3',
                'X-Correlation-Id' => 'corr-api10-awal-1',
            ])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/spbb-requests', [
                'spbb_type'    => 'AWAL',
                'pro_id'       => 10,
                'wo_id'        => 100,
                'requested_by' => 5,
                'items'        => [['item_id' => 4, 'qty_requested' => '50.0000', 'standard_cost_snapshot' => '18000.00']],
            ]);
        $res10Awal->assertStatus(201);
        $json10Awal = $this->decodeJson($res10Awal->getJSON());
        $this->assertSuccessEnvelope($json10Awal);
        $this->assertSame('AWAL', $json10Awal['data']['spbb_type']);
        $this->assertSame('Requested', $json10Awal['data']['status']);

        $lastLogAwal = $h['audit']->records[array_key_last($h['audit']->records)];
        $this->assertSame('api', $lastLogAwal['source']);
        $this->assertSame('D3', $lastLogAwal['payload']['request_domain']);
        $this->assertSame('corr-api10-awal-1', $lastLogAwal['payload']['correlation_id']);

        // Mark AWAL posted so LANJUTAN can reference it
        $awalId                                        = (int) $json10Awal['data']['spbb_id'];
        $h['db']->spbbDocuments[$awalId]['status']     = 'Posted';
        $h['db']->spbbDocuments[$awalId]['posted_at']  = '2026-12-15 09:00:00+07';
        $res10Lanjutan                                 = $this->withSession($this->sessionFor('production', 5))
            ->withHeaders([
                'Idempotency-Key'  => 'idem-api10-lanjutan-1',
                'X-Request-Domain' => 'D3',
                'X-Correlation-Id' => 'corr-api10-lanjutan-1',
            ])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/spbb-requests', [
                'spbb_type'      => 'LANJUTAN',
                'pro_id'         => 10,
                'wo_id'          => 100,
                'parent_spbb_id' => $awalId,
                'request_notes'  => 'Tambahan bahan karena susut penggorengan',
                'requested_by'   => 5,
                'items'          => [['item_id' => 4, 'qty_requested' => '10.0000']],
            ]);
        $res10Lanjutan->assertStatus(201);
        $lastLogLanjutan = $h['audit']->records[array_key_last($h['audit']->records)];
        $this->assertSame($awalId, $lastLogLanjutan['parent_spbb_id']);

        // API-11: GET /api/v1/inventory/spbb-documents
        $res11 = $this->withSession($this->sessionFor('warehouse', 6))
            ->get('api/v1/inventory/spbb-documents?wo_id=100');
        $res11->assertStatus(200);
        $json11 = $this->decodeJson($res11->getJSON());
        $this->assertSuccessEnvelope($json11);
        $this->assertMatchesRegularExpression(self::WIB_REGEX, (string) $json11['data'][0]['posted_at']);
        $this->assertSame('50.0000', $json11['data'][0]['items'][0]['qty_requested']);
        $this->assertArrayNotHasKey('standard_cost_snapshot', $json11['data'][0]['items'][0]);

        // API-12: POST /api/v1/inventory/wh-prod/consume (WO 103 Completed & LULUS)
        $res12 = $this->withSession($this->sessionFor('production', 5))
            ->withHeaders([
                'Idempotency-Key'  => 'idem-api12-1',
                'X-Request-Domain' => 'D3',
                'X-Correlation-Id' => 'corr-api12-1',
            ])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/wh-prod/consume', [
                'work_order_id' => 103,
                'pro_id'        => 10,
                'wo_number'     => 'WO-202612-0004',
                'consumed_by'   => 5,
                'items'         => [
                    [
                        'item_id'          => 4,
                        'qty_from_wh_prod' => '100.0000',
                        'qty_spbb_issued'  => '0.0000',
                        'qty_consumed'     => '60.0000',
                        'qty_leftover'     => '40.0000',
                    ],
                ],
            ]);
        $res12->assertStatus(200);
        $json12 = $this->decodeJson($res12->getJSON());
        $this->assertSuccessEnvelope($json12);
        $this->assertSame('60.0000', $json12['data']['consumed_batches'][0]['qty_consumed']);
        $this->assertSame('40.0000', $json12['data']['consumed_batches'][0]['remaining_wh_prod_qty']);
        $lastLog12 = $h['audit']->records[array_key_last($h['audit']->records)];
        $this->assertSame('api', $lastLog12['source']);
        $this->assertSame('D3', $lastLog12['payload']['request_domain']);
        $this->assertSame('corr-api12-1', $lastLog12['payload']['correlation_id']);

        // API-13: POST /api/v1/inventory/qc-receipt
        $res13 = $this->withSession($this->sessionFor('qc_inspector', 8))
            ->withHeaders([
                'Idempotency-Key'  => 'idem-api13-1',
                'X-Request-Domain' => 'D4',
                'X-Correlation-Id' => 'corr-api13-1',
            ])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/qc-receipt', [
                'inspection_report_id' => 50,
                'ir_number'            => 'IR-202612-0050',
                'qty_accepted'         => '800.0000',
                'qty_hold'             => '50.0000',
                'qty_rejected'         => '20.0000',
                'hold_notes'           => 'Uji kadar air ulang 24 jam',
                'actor_id'             => 8,
            ]);
        $res13->assertStatus(201);
        $json13 = $this->decodeJson($res13->getJSON());
        $this->assertSuccessEnvelope($json13);
        $this->assertSame('READY_FOR_WAREHOUSE', $json13['data']['receipt_queue_status']);
        $this->assertSame('800.0000', $json13['data']['postable_accepted']);
        $this->assertSame('50.0000', $json13['data']['quarantined_hold']);
        $this->assertSame('20.0000', $json13['data']['postable_rejected']);

        // API-14: PATCH /api/v1/inventory/batches/{id}/reject-disposition
        $res14 = $this->withSession($this->sessionFor('qc_inspector', 8))
            ->withHeaders([
                'Idempotency-Key'  => 'idem-api14-1',
                'X-Request-Domain' => 'D4',
                'X-Correlation-Id' => 'corr-api14-1',
            ])
            ->withBodyFormat('json')
            ->patch('api/v1/inventory/batches/201/reject-disposition', [
                'disposition_type'   => 'DIJUAL_KEMBALI',
                'reject_disposition' => 'SIAP_JUAL_REJECT',
                'decided_by'         => 8,
            ]);
        $res14->assertStatus(200);
        $json14 = $this->decodeJson($res14->getJSON());
        $this->assertSuccessEnvelope($json14);
        $this->assertSame('SIAP_JUAL_REJECT', $json14['data']['reject_disposition']);
        $this->assertMatchesRegularExpression(self::WIB_REGEX, (string) $json14['data']['updated_at']);

        // API-15: GET /api/v1/inventory/balances
        $res15 = $this->withSession($this->sessionFor('sales', 2))
            ->get('api/v1/inventory/balances?warehouse_code=WH-RM&item_id=4');
        $res15->assertStatus(200);
        $json15 = $this->decodeJson($res15->getJSON());
        $this->assertSuccessEnvelope($json15);
        $this->assertSame('200.0000', $json15['data']['total_qty_on_hand']);
        $this->assertSame('200.0000', $json15['data']['details'][0]['qty_on_hand']);

        // API-16: GET /api/v1/inventory/stock-ledger
        $res16 = $this->withSession($this->sessionFor('warehouse', 6))
            ->get('api/v1/inventory/stock-ledger?item_id=4&start_date=2026-12-01&end_date=2026-12-15');
        $res16->assertStatus(200);
        $json16 = $this->decodeJson($res16->getJSON());
        $this->assertSuccessEnvelope($json16);
        $this->assertSame('60.0000', $json16['data']['movements'][0]['qty_out']);
        $this->assertSame('40.0000', $json16['data']['movements'][0]['running_balance']);
        $this->assertMatchesRegularExpression(self::WIB_REGEX, (string) $json16['data']['movements'][0]['created_at']);

        // API-17: GET /api/v1/inventory/return-receipts
        $res17 = $this->withSession($this->sessionFor('warehouse', 6))
            ->get('api/v1/inventory/return-receipts?start_date=2026-12-01&end_date=2026-12-15');
        $res17->assertStatus(200);
        $json17 = $this->decodeJson($res17->getJSON());
        $this->assertSuccessEnvelope($json17);
        $this->assertSame('RET-RCV-202612-0001', $json17['data'][0]['rr_number']);
        $this->assertMatchesRegularExpression(self::WIB_REGEX, (string) $json17['data'][0]['created_at']);
        $this->assertSame('15.0000', $json17['data'][0]['items'][0]['qty_received']);

        // API-18: GET /api/v1/inventory/do-dispatch-allocations
        $res18 = $this->withSession($this->sessionFor('logistics', 9))
            ->get('api/v1/inventory/do-dispatch-allocations?delivery_order_id=900');
        $res18->assertStatus(200);
        $json18 = $this->decodeJson($res18->getJSON());
        $this->assertSuccessEnvelope($json18);
        $this->assertSame('250.0000', $json18['data'][0]['qty_picked']);
        $this->assertSame(50, $json18['data'][0]['origin_inspection_report_id']);
    }

    public function testNegativeValidationAndRbacContractsAcrossD2(): void
    {
        $h = $this->wireMockedServices();

        // 1. RBAC VAL-023: warehouse & ppic_manager read-only on Master Warehouse
        foreach (['warehouse', 'ppic_manager'] as $role) {
            $res = $this->withSession($this->sessionFor($role, 6))
                ->withBodyFormat('json')
                ->post('api/v1/inventory/warehouses', ['code' => 'WH-NEW']);
            $res->assertStatus(403);
            $this->assertErrorEnvelope($this->decodeJson($res->getJSON()), 'VAL-023');
        }

        // 2. RBAC VAL-092: Stock Ledger only warehouse, ppic_manager, production (sales & admin_master blocked)
        foreach (['sales', 'admin_master'] as $role) {
            $res = $this->withSession($this->sessionFor($role, 2))
                ->get('api/v1/inventory/stock-ledger?item_id=4');
            $res->assertStatus(403);
            $this->assertErrorEnvelope($this->decodeJson($res->getJSON()), 'VAL-092');
        }

        // 3. Idle screen lock VAL-009 -> 423 Locked
        $lockedSession                  = $this->sessionFor('warehouse', 6);
        $lockedSession['last_activity'] = time() - 3700;
        $resLocked                      = $this->withSession($lockedSession)->get('api/v1/inventory/warehouses');
        $resLocked->assertStatus(423);
        $lockedJson = $this->decodeJson($resLocked->getJSON());
        $this->assertErrorEnvelope($lockedJson, 'VAL-009');
        $this->assertTrue($lockedJson['locked'] ?? false);

        // 4. Reject JASA (VAL-077 -> 422) on API-09, API-10, API-12
        $resJasa09 = $this->withSession($this->sessionFor('production', 5))
            ->get('api/v1/inventory/rm-availability?items[0][item_id]=9&items[0][qty_required]=10');
        $resJasa09->assertStatus(422);
        $this->assertErrorEnvelope($this->decodeJson($resJasa09->getJSON()), 'VAL-077');

        $resJasa10 = $this->withSession($this->sessionFor('production', 5))
            ->withHeaders(['Idempotency-Key' => 'idem-jasa-10'])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/spbb-requests', [
                'spbb_type'    => 'AWAL',
                'pro_id'       => 10,
                'wo_id'        => 100,
                'requested_by' => 5,
                'items'        => [['item_id' => 9, 'qty_requested' => '10.0000']],
            ]);
        $resJasa10->assertStatus(422);
        $this->assertErrorEnvelope($this->decodeJson($resJasa10->getJSON()), 'VAL-077');

        $resJasa12 = $this->withSession($this->sessionFor('production', 5))
            ->withHeaders(['Idempotency-Key' => 'idem-jasa-12'])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/wh-prod/consume', [
                'work_order_id' => 103,
                'wo_number'     => 'WO-202612-0004',
                'consumed_by'   => 5,
                'items'         => [['item_id' => 9, 'qty_consumed' => '10.0000', 'qty_leftover' => '0.0000']],
            ]);
        $resJasa12->assertStatus(422);
        $this->assertErrorEnvelope($this->decodeJson($resJasa12->getJSON()), 'VAL-077');

        // 5. Missing Idempotency-Key -> 400 VAL-002 on API-10, API-12, API-13, API-14
        $resMissingIdem = $this->withSession($this->sessionFor('production', 5))
            ->withHeaders(['Idempotency-Key' => ''])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/spbb-requests', [
                'spbb_type'    => 'AWAL',
                'pro_id'       => 10,
                'wo_id'        => 100,
                'requested_by' => 5,
                'items'        => [['item_id' => 4, 'qty_requested' => '5.0000']],
            ]);
        $resMissingIdem->assertStatus(400);
        $this->assertErrorEnvelope($this->decodeJson($resMissingIdem->getJSON()), 'VAL-002');

        // 6. Duplicate Idempotency-Key -> 409 Conflict
        $this->withSession($this->sessionFor('qc_inspector', 8))
            ->withHeaders(['Idempotency-Key' => 'idem-dup-13'])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/qc-receipt', [
                'inspection_report_id' => 51,
                'qty_accepted'         => '100.0000',
                'qty_hold'             => '0.0000',
                'qty_rejected'         => '0.0000',
                'actor_id'             => 8,
            ])->assertStatus(201);

        $resDup13 = $this->withSession($this->sessionFor('qc_inspector', 8))
            ->withHeaders(['Idempotency-Key' => 'idem-dup-13'])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/qc-receipt', [
                'inspection_report_id' => 52,
                'qty_accepted'         => '100.0000',
                'qty_hold'             => '0.0000',
                'qty_rejected'         => '0.0000',
                'actor_id'             => 8,
            ]);
        $resDup13->assertStatus(409);
        $this->assertErrorEnvelope($this->decodeJson($resDup13->getJSON()), 'VAL-086');

        // 7. Reject start_date > end_date -> 422 VAL-091 on API-16 & API-17
        $resDate16 = $this->withSession($this->sessionFor('warehouse', 6))
            ->get('api/v1/inventory/stock-ledger?item_id=4&start_date=2026-12-20&end_date=2026-12-01');
        $resDate16->assertStatus(422);
        $this->assertErrorEnvelope($this->decodeJson($resDate16->getJSON()), 'VAL-091');

        $resDate17 = $this->withSession($this->sessionFor('warehouse', 6))
            ->get('api/v1/inventory/return-receipts?start_date=2026-12-20&end_date=2026-12-01');
        $resDate17->assertStatus(422);
        $this->assertErrorEnvelope($this->decodeJson($resDate17->getJSON()), 'VAL-091');

        // 8. Reject SPBB LANJUTAN without request_notes -> 422 VAL-068a
        $h['db']->spbbDocuments[90] = [
            'id' => 90, 'spbb_number' => 'SPBB-202612-0090', 'spbb_type' => 'AWAL',
            'pro_id' => 10, 'wo_id' => 100, 'parent_spbb_id' => null, 'status' => 'Posted',
            'request_notes' => null, 'idempotency_key' => 'seed-90', 'requested_by' => 5,
            'posted_by' => 6, 'posted_at' => '2026-12-15 08:00:00+07',
        ];
        $resNoNotes = $this->withSession($this->sessionFor('production', 5))
            ->withHeaders(['Idempotency-Key' => 'idem-no-notes'])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/spbb-requests', [
                'spbb_type'      => 'LANJUTAN',
                'pro_id'         => 10,
                'wo_id'          => 100,
                'parent_spbb_id' => 90,
                'request_notes'  => '',
                'requested_by'   => 5,
                'items'          => [['item_id' => 4, 'qty_requested' => '10.0000']],
            ]);
        $resNoNotes->assertStatus(422);
        $this->assertErrorEnvelope($this->decodeJson($resNoNotes->getJSON()), 'VAL-068a');

        // 9. Reject API-12 on WO not Completed/LULUS (VAL-061) & Expired-only batch (VAL-063b)
        $resWoNotCompleted = $this->withSession($this->sessionFor('production', 5))
            ->withHeaders(['Idempotency-Key' => 'idem-wo-released'])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/wh-prod/consume', [
                'work_order_id' => 100,
                'wo_number'     => 'WO-202612-0001',
                'consumed_by'   => 5,
                'items'         => [['item_id' => 4, 'qty_consumed' => '10.0000', 'qty_leftover' => '0.0000']],
            ]);
        $resWoNotCompleted->assertStatus(422);
        $this->assertErrorEnvelope($this->decodeJson($resWoNotCompleted->getJSON()), 'VAL-061');

        // Set WH-PROD to only have expired batch 101 -> VAL-063b
        $h['db']->setBalance(4, 2, 3, 102, '0.0000');
        $resExpired12 = $this->withSession($this->sessionFor('production', 5))
            ->withHeaders(['Idempotency-Key' => 'idem-exp-12'])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/wh-prod/consume', [
                'work_order_id' => 103,
                'wo_number'     => 'WO-202612-0004',
                'consumed_by'   => 5,
                'items'         => [['item_id' => 4, 'qty_consumed' => '60.0000', 'qty_leftover' => '40.0000']],
            ]);
        $resExpired12->assertStatus(422);
        $this->assertErrorEnvelope($this->decodeJson($resExpired12->getJSON()), 'VAL-063b');

        // 10. Reject API-13 qty_hold > 0 without hold_notes -> 422 VAL-102b
        $resHoldNotes = $this->withSession($this->sessionFor('qc_inspector', 8))
            ->withHeaders(['Idempotency-Key' => 'idem-hold-nonotes'])
            ->withBodyFormat('json')
            ->post('api/v1/inventory/qc-receipt', [
                'inspection_report_id' => 53,
                'qty_accepted'         => '100.0000',
                'qty_hold'             => '10.0000',
                'qty_rejected'         => '0.0000',
                'hold_notes'           => '',
                'actor_id'             => 8,
            ]);
        $resHoldNotes->assertStatus(422);
        $this->assertErrorEnvelope($this->decodeJson($resHoldNotes->getJSON()), 'VAL-102b');

        // 11. Reject API-14 empty disposition -> 422 VAL-104
        $resEmptyDisp = $this->withSession($this->sessionFor('qc_inspector', 8))
            ->withHeaders(['Idempotency-Key' => 'idem-empty-disp'])
            ->withBodyFormat('json')
            ->patch('api/v1/inventory/batches/201/reject-disposition', [
                'decided_by' => 8,
            ]);
        $resEmptyDisp->assertStatus(422);
        $this->assertErrorEnvelope($this->decodeJson($resEmptyDisp->getJSON()), 'VAL-104');

        // 12. Reject DO_OUT cross sales_order_id -> 422 VAL-095
        try {
            $h['doDispatch']->postDispatch(900, [
                'allocations' => [
                    [
                        'delivery_order_item_id' => 9001,
                        'item_id'                => 1,
                        'warehouse_id'           => 3, // WH-FG
                        'location_id'            => 4,
                        'batch_id'               => 202, // belongs to SO 888, DO 900 is SO 777
                        'sales_order_id'         => 888,
                        'qty_picked'             => '100.0000',
                    ],
                ],
            ], 6, 'idem-do-cross-so');
            $this->fail('Expected VAL-095 for cross-SO WH-FG picking.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-095', $e->getErrorCode());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionFor(string $role, int $userId): array
    {
        return [
            'user_id'       => $userId,
            'username'      => $role . '_user',
            'full_name'     => strtoupper($role) . ' User',
            'role_code'     => $role,
            'last_activity' => time(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string|false $body): array
    {
        $this->assertIsString($body);
        $decoded = json_decode($body, true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    /**
     * @param array<string, mixed> $json
     */
    private function assertSuccessEnvelope(array $json): void
    {
        $this->assertSame('success', $json['status'] ?? null);
        $this->assertArrayHasKey('message', $json);
        $this->assertArrayHasKey('data', $json);
        $this->assertSame('D2', $json['meta']['domain'] ?? null);
        $this->assertMatchesRegularExpression(self::WIB_REGEX, (string) ($json['meta']['timestamp'] ?? ''));
    }

    /**
     * @param array<string, mixed> $json
     */
    private function assertErrorEnvelope(array $json, string $expectedCode): void
    {
        $this->assertSame('error', $json['status'] ?? null);
        $this->assertSame($expectedCode, $json['error_code'] ?? null);
        $this->assertArrayHasKey('message', $json);
        $this->assertStringNotContainsString('SQLSTATE', (string) ($json['message'] ?? ''));
    }

    /**
     * @return array{db: ContractTestDb, audit: InMemoryAuditLogService, doDispatch: DoDispatchService}
     */
    private function wireMockedServices(): array
    {
        $audit      = new InMemoryAuditLogService();
        $db         = new ContractTestDb($audit);
        $repo       = new ContractStockRepo($db);
        $mutation   = new StockMutationService($repo);
        $idem       = new IdempotencyGuard($db);
        $sequence   = new ContractSequenceService();
        $woQuery    = new ContractWoQuery($db);

        $warehouseQuery        = new WarehouseQueryService($db);
        $inventoryAvailability = new InventoryAvailabilityService($db, $mutation, self::CLOCK_DATE);
        $spbbRequest           = new SpbbRequestService($db, $sequence, $audit, $idem, $woQuery);
        $spbbQuery             = new SpbbQueryService($db);
        $whProdConsumption     = new WhProdConsumptionService($db, $mutation, $audit, $idem, self::CLOCK_DATE, $woQuery);
        $irReceiptQueue        = new IrReceiptQueueService($db, $idem, $audit);
        $batchDisposition      = new BatchDispositionService($db, $audit, $idem);
        $stockBalanceQuery     = new StockBalanceQueryService($db, $mutation);
        $stockLedgerQuery      = new StockLedgerQueryService($db, $mutation);
        $returnReceiptQuery    = new ReturnReceiptQueryService($db);
        $dispatchTrace         = new DispatchTraceService($db);

        $doDispatch = new DoDispatchService(
            $db,
            $mutation,
            $audit,
            $idem,
            new ContractDoQuery($db),
            new ContractDoDispatchBridge(),
            new ContractSoProgressBridge(),
            new ContractRetQueryBridge(),
            new ContractRetStateBridge(),
            $stockBalanceQuery,
            $dispatchTrace
        );

        Services::injectMock('auditLog', $audit);
        Services::injectMock('idempotencyGuard', $idem);
        Services::injectMock('warehouseQuery', $warehouseQuery);
        Services::injectMock('inventoryAvailability', $inventoryAvailability);
        Services::injectMock('spbbRequest', $spbbRequest);
        Services::injectMock('spbbQuery', $spbbQuery);
        Services::injectMock('whProdConsumption', $whProdConsumption);
        Services::injectMock('irReceiptQueue', $irReceiptQueue);
        Services::injectMock('batchDisposition', $batchDisposition);
        Services::injectMock('stockBalanceQuery', $stockBalanceQuery);
        Services::injectMock('stockLedgerQuery', $stockLedgerQuery);
        Services::injectMock('returnReceiptQuery', $returnReceiptQuery);
        Services::injectMock('dispatchTrace', $dispatchTrace);

        return ['db' => $db, 'audit' => $audit, 'doDispatch' => $doDispatch];
    }
}

final class ContractSequenceService implements DocumentSequenceServiceInterface
{
    private int $seq = 1;

    public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array
    {
        $n = $this->seq++;

        return [
            'doc_type'        => strtoupper($docType),
            'period_ym'       => $periodYm ?? '202612',
            'sequence_number' => $n,
            'document_number' => sprintf('%s-%s-%04d', strtoupper($docType), $periodYm ?? '202612', $n),
        ];
    }
}

final class ContractWoQuery implements WorkOrderQueryServiceInterface
{
    public function __construct(private ContractTestDb $db)
    {
    }

    public function listByFilter(array $filter = []): array
    {
        return array_values($this->db->workOrders);
    }

    public function getById(int $workOrderId): array
    {
        return $this->db->workOrders[$workOrderId];
    }
}

final class ContractDoQuery implements DeliveryOrderQueryServiceInterface
{
    public function __construct(private ContractTestDb $db)
    {
    }

    public function listByStatus(array $filter = []): array
    {
        $status = $filter['status'] ?? null;

        return array_values(array_filter(
            $this->db->deliveryOrders,
            static fn (array $do): bool => $status === null || ($do['status'] ?? '') === $status
        ));
    }

    public function getById(int $deliveryOrderId): array
    {
        return $this->db->deliveryOrders[$deliveryOrderId];
    }
}

final class ContractDoDispatchBridge implements DeliveryOrderDispatchServiceInterface
{
    public function markDispatched(int $deliveryOrderId, array $payload, ?string $idempotencyKey = null): array
    {
        return ['delivery_order_id' => $deliveryOrderId, 'status' => 'Dikirim'];
    }
}

final class ContractSoProgressBridge implements SalesOrderProgressServiceInterface
{
    public function adjustProgress(int $soId, array $payload, ?string $idempotencyKey = null): array
    {
        return ['sales_order_id' => $soId];
    }
}

final class ContractRetQueryBridge implements SalesReturnQueryServiceInterface
{
    public function listByStatus(array $filter = []): array
    {
        return [];
    }

    public function getById(int $salesReturnId): array
    {
        return [];
    }
}

final class ContractRetStateBridge implements SalesReturnStateServiceInterface
{
    public function updateStatus(int $retId, array $payload, ?string $idempotencyKey = null): array
    {
        return [];
    }
}

final class ContractStockRepo implements StockMutationRepositoryInterface
{
    /** @var list<array<string, mixed>> */
    public array $ledger = [];

    public function __construct(private ContractTestDb $db)
    {
    }

    public function transBegin(): void
    {
    }

    public function transCommit(): void
    {
    }

    public function transRollback(): void
    {
    }

    public function findItem(int $itemId): ?array
    {
        return $this->db->items[$itemId] ?? null;
    }

    public function findWarehouse(int $warehouseId): ?array
    {
        return $this->db->warehouses[$warehouseId] ?? null;
    }

    public function findLocation(int $locationId): ?array
    {
        return $this->db->locations[$locationId] ?? null;
    }

    public function findBatch(int $batchId): ?array
    {
        return $this->db->batches[$batchId] ?? null;
    }

    public function ensureAndLockBalance(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId, string $updatedAt): array
    {
        return $this->db->ensureBalanceRow($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
    }

    public function lockBalanceForOut(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array
    {
        return $this->db->findBalanceRow($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
    }

    public function updateBalance(int $balanceId, string $newQty, string $updatedAt): void
    {
        $this->db->updateBalanceById($balanceId, $newQty);
    }

    public function insertLedger(array $row): int
    {
        $id             = count($this->ledger) + 1;
        $row['id']      = $id;
        $this->ledger[] = $row;
        $this->db->stockLedger[] = $row;

        return $id;
    }
}

final class ContractTestDb extends AbstractFakeDbConnection
{
    /** @var array<int, array<string, mixed>> */
    public array $warehouses = [
        1 => ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang Bahan Baku', 'is_active' => true],
        2 => ['id' => 2, 'code' => 'WH-PROD', 'name' => 'Gudang Produksi', 'is_active' => true],
        3 => ['id' => 3, 'code' => 'WH-FG', 'name' => 'Gudang Barang Jadi', 'is_active' => true],
        4 => ['id' => 4, 'code' => 'WH-DEFECT', 'name' => 'Gudang Defect', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $locations = [
        1 => ['id' => 1, 'warehouse_id' => 1, 'code' => 'LOC-RM-A1', 'name' => 'Rak A1', 'is_active' => true],
        3 => ['id' => 3, 'warehouse_id' => 2, 'code' => 'LOC-PROD-L1', 'name' => 'Produksi L1', 'is_active' => true],
        4 => ['id' => 4, 'warehouse_id' => 3, 'code' => 'LOC-FG-01', 'name' => 'FG Rak 1', 'is_active' => true],
        5 => ['id' => 5, 'warehouse_id' => 4, 'code' => 'LOC-DEF-01', 'name' => 'Defect Rak 1', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $items = [
        1 => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang 100g', 'item_type' => 'FG', 'unit_code' => 'PCS', 'standard_cost' => '10000.00', 'is_active' => true],
        4 => ['id' => 4, 'code' => 'RM-KTG-01', 'name' => 'Kentang Dieng', 'item_type' => 'RM', 'unit_code' => 'KG', 'standard_cost' => '18000.00', 'is_active' => true],
        9 => ['id' => 9, 'code' => 'JSA-01', 'name' => 'Jasa Listrik', 'item_type' => 'JASA', 'unit_code' => 'KWH', 'standard_cost' => '1500.00', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $batches = [
        101 => ['id' => 101, 'batch_number' => 'BTH-RM-EXP', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2026-12-01', 'reject_disposition' => 'NONE'],
        102 => ['id' => 102, 'batch_number' => 'BTH-RM-002', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-02-01', 'reject_disposition' => 'NONE'],
        201 => ['id' => 201, 'batch_number' => 'BTH-DEF-001', 'item_id' => 1, 'source_type' => 'IR_REJECTED', 'expired_date' => '2027-03-01', 'reject_disposition' => 'NONE'],
        202 => ['id' => 202, 'batch_number' => 'BTH-FG-888', 'item_id' => 1, 'source_type' => 'IR_ACCEPTED', 'expired_date' => '2027-06-01', 'reject_disposition' => 'NONE'],
    ];

    /** @var array<string, array<string, mixed>> */
    public array $stockBalances = [];

    /** @var list<array<string, mixed>> */
    public array $stockLedger = [];

    /** @var array<int, array<string, mixed>> */
    public array $workOrders = [
        100 => ['id' => 100, 'work_order_id' => 100, 'pro_id' => 10, 'pro_number' => 'PRO-202612-0001', 'wo_number' => 'WO-202612-0001', 'wo_type' => 'L1', 'status' => 'Released', 'qc_status' => 'PENDING'],
        103 => ['id' => 103, 'work_order_id' => 103, 'pro_id' => 10, 'pro_number' => 'PRO-202612-0001', 'wo_number' => 'WO-202612-0004', 'wo_type' => 'L1', 'status' => 'Completed', 'qc_status' => 'LULUS'],
    ];

    /** @var list<array<string, mixed>> */
    public array $woBomSnapshots = [
        [
            'work_order_id'      => 100,
            'item_id'            => 4,
            'item_type_snapshot' => 'RM',
            'qty_required'       => '100.0000',
            'qty_additional'     => '0.0000',
            'qty_from_wh_prod'   => '0.0000',
            'qty_recipe'         => '100.0000',
            'qty_reserve'        => '0.0000',
            'qty_reserve_used'   => '0.0000',
            'qty_consumed'       => '0.0000',
            'qty_leftover'       => '0.0000',
        ],
        [
            'work_order_id'      => 103,
            'item_id'            => 4,
            'item_type_snapshot' => 'RM',
            'qty_required'       => '100.0000',
            'qty_additional'     => '0.0000',
            'qty_from_wh_prod'   => '100.0000',
            'qty_recipe'         => '100.0000',
            'qty_reserve'        => '0.0000',
            'qty_reserve_used'   => '0.0000',
            'qty_consumed'       => '60.0000',
            'qty_leftover'       => '40.0000',
        ],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $inspectionReports = [
        50 => ['id' => 50, 'ir_number' => 'IR-202612-0050', 'qty_accepted' => '800.0000', 'qty_hold' => '50.0000', 'qty_rejected' => '20.0000', 'expired_date' => '2027-06-15', 'shelf_life_months_snapshot' => 6, 'batch_number' => 'BTH-PRO-202612-0050'],
        51 => ['id' => 51, 'ir_number' => 'IR-202612-0051', 'qty_accepted' => '100.0000', 'qty_hold' => '0.0000', 'qty_rejected' => '0.0000', 'expired_date' => '2027-06-15', 'shelf_life_months_snapshot' => 6, 'batch_number' => 'BTH-PRO-202612-0051'],
        52 => ['id' => 52, 'ir_number' => 'IR-202612-0052', 'qty_accepted' => '100.0000', 'qty_hold' => '0.0000', 'qty_rejected' => '0.0000', 'expired_date' => '2027-06-15', 'shelf_life_months_snapshot' => 6, 'batch_number' => 'BTH-PRO-202612-0052'],
        53 => ['id' => 53, 'ir_number' => 'IR-202612-0053', 'qty_accepted' => '100.0000', 'qty_hold' => '10.0000', 'qty_rejected' => '0.0000', 'expired_date' => '2027-06-15', 'shelf_life_months_snapshot' => 6, 'batch_number' => 'BTH-PRO-202612-0053'],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $spbbDocuments = [];

    /** @var list<array<string, mixed>> */
    public array $spbbItems = [];

    /** @var array<int, array<string, mixed>> */
    public array $deliveryOrders = [
        900 => [
            'delivery_order_id' => 900,
            'id'                => 900,
            'do_number'         => 'DO-202612-0900',
            'do_type'           => 'NORMAL',
            'status'            => 'Siap Kirim',
            'sales_order_id'    => 777,
            'so_number'         => 'SO-202612-0777',
            'items'             => [
                ['delivery_order_item_id' => 9001, 'sales_order_item_id' => 7771, 'item_id' => 1, 'qty_delivered_base' => '100.0000'],
            ],
        ],
    ];

    /** @var list<array<string, mixed>> */
    public array $dispatchAllocations = [
        [
            'id'                          => 1,
            'delivery_order_id'           => 900,
            'delivery_order_item_id'      => 9001,
            'item_id'                     => 1,
            'item_code'                   => 'FG-KTG-ORI',
            'item_name'                   => 'Keripik Kentang 100g',
            'unit_code'                   => 'PCS',
            'batch_id'                    => 202,
            'batch_number'                => 'BTH-FG-888',
            'warehouse_id'                => 3,
            'warehouse_code'              => 'WH-FG',
            'location_id'                 => 4,
            'location_code'               => 'LOC-FG-01',
            'expired_date'                => '2027-06-01',
            'sales_order_id'              => 777,
            'qty_picked'                  => '250.0000',
            'dispatched_by'               => 6,
            'dispatched_at'               => '2026-12-15 11:00:00+07',
            'origin_inspection_report_id' => 50,
        ],
    ];

    private int $balSeq = 1;
    private int $spbbSeq = 1;

    public function __construct(private ?InMemoryAuditLogService $audit = null)
    {
        $this->setBalance(4, 1, 1, 102, '200.0000');
        $this->setBalance(4, 2, 3, 101, '15.0000');
        $this->setBalance(4, 2, 3, 102, '100.0000');
        $this->setBalance(1, 4, 5, 201, '30.0000');
        $this->setBalance(1, 3, 4, 202, '100.0000', 888);

        $this->stockLedger[] = [
            'id'               => 1,
            'item_id'          => 4,
            'warehouse_id'     => 2,
            'warehouse_code'   => 'WH-PROD',
            'location_id'      => 3,
            'location_code'    => 'LOC-PROD-L1',
            'batch_id'         => 102,
            'batch_number'     => 'BTH-RM-002',
            'sales_order_id'   => null,
            'transaction_type' => 'PROD_CONSUME',
            'reference_type'   => 'PROD_CONSUME',
            'reference_id'     => 103,
            'reference_number' => 'WO-202612-0004',
            'qty_in'           => '0.0000',
            'qty_out'          => '60.0000',
            'balance_after'    => '40.0000',
            'notes'            => 'Pemakaian aktual',
            'created_by'       => 5,
            'created_at'       => '2026-12-15 10:00:00+07',
        ];
    }

    public function setBalance(int $itemId, int $whId, int $locId, int $batchId, string $qty, ?int $soId = null): void
    {
        $row = $this->ensureBalanceRow($itemId, $whId, $locId, $batchId, $soId);
        $this->updateBalanceById((int) $row['id'], bcadd($qty, '0', 4));
    }

    /** @return array<string, mixed> */
    public function ensureBalanceRow(int $itemId, int $whId, int $locId, int $batchId, ?int $soId): array
    {
        $key = "{$itemId}|{$whId}|{$locId}|{$batchId}|" . ($soId ?? 'null');
        if (! isset($this->stockBalances[$key])) {
            $this->stockBalances[$key] = [
                'id'             => $this->balSeq++,
                'item_id'        => $itemId,
                'warehouse_id'   => $whId,
                'location_id'    => $locId,
                'batch_id'       => $batchId,
                'sales_order_id' => $soId,
                'qty_on_hand'    => '0.0000',
            ];
        }

        return $this->stockBalances[$key];
    }

    /** @return array<string, mixed>|null */
    public function findBalanceRow(int $itemId, int $whId, int $locId, int $batchId, ?int $soId): ?array
    {
        $key = "{$itemId}|{$whId}|{$locId}|{$batchId}|" . ($soId ?? 'null');

        return $this->stockBalances[$key] ?? null;
    }

    public function updateBalanceById(int $balanceId, string $newQty): void
    {
        foreach ($this->stockBalances as &$row) {
            if ((int) $row['id'] === $balanceId) {
                $row['qty_on_hand'] = $newQty;
                return;
            }
        }
    }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $binds = is_array($binds) ? $binds : [];

        // API-08: warehouses & locations + has_active_stock
        if (str_contains($sql, 'FROM warehouses w') && str_contains($sql, 'ORDER BY w.id ASC')) {
            $out = [];
            foreach ($this->warehouses as $w) {
                $hasActive = false;
                foreach ($this->stockBalances as $sb) {
                    if ($sb['warehouse_id'] === $w['id'] && bccomp((string) $sb['qty_on_hand'], '0.0000', 4) > 0) {
                        $hasActive = true;
                        break;
                    }
                }
                $out[] = [
                    'id'               => $w['id'],
                    'code'             => $w['code'],
                    'name'             => $w['name'],
                    'is_active'        => $w['is_active'],
                    'has_active_stock' => $hasActive,
                ];
            }

            return new TestDbResult($out);
        }
        if (str_contains($sql, 'FROM warehouse_locations wl') && str_contains($sql, 'wl.warehouse_id IN')) {
            $out = [];
            foreach ($this->locations as $l) {
                $activeBatches = [];
                foreach ($this->stockBalances as $sb) {
                    if ($sb['location_id'] === $l['id'] && bccomp((string) $sb['qty_on_hand'], '0.0000', 4) > 0) {
                        $activeBatches[$sb['batch_id']] = true;
                    }
                }
                $cnt   = count($activeBatches);
                $out[] = [
                    'id'                 => $l['id'],
                    'warehouse_id'       => $l['warehouse_id'],
                    'code'               => $l['code'],
                    'name'               => $l['name'],
                    'is_active'          => $l['is_active'],
                    'active_batch_count' => $cnt,
                    'has_active_stock'   => $cnt > 0,
                ];
            }

            return new TestDbResult($out);
        }

        // API-09 & API-10 & API-16 item lookup
        if (str_contains($sql, 'FROM items i') && str_contains($sql, 'WHERE i.id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->items[$id]) ? [$this->items[$id]] : []);
        }
        if (str_contains($sql, 'FROM items WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->items[$id]) ? [$this->items[$id]] : []);
        }

        // API-09 combined WH-PROD + WH-RM
        if (str_contains($sql, "w.code IN ('WH-PROD', 'WH-RM')")) {
            $itemId = (int) ($binds[0] ?? 0);
            $rows   = [];
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] !== $itemId || bccomp((string) $sb['qty_on_hand'], '0.0000', 4) <= 0) {
                    continue;
                }
                $whCode = $this->warehouses[$sb['warehouse_id']]['code'] ?? '';
                if (! in_array($whCode, ['WH-PROD', 'WH-RM'], true)) {
                    continue;
                }
                $b      = $this->batches[$sb['batch_id']];
                $rows[] = [
                    'warehouse_code' => $whCode,
                    'batch_id'       => $b['id'],
                    'batch_number'   => $b['batch_number'],
                    'expired_date'   => $b['expired_date'],
                    'qty_on_hand'    => $sb['qty_on_hand'],
                ];
            }

            return new TestDbResult($rows);
        }

        // Idempotency checks
        if (str_contains($sql, '/*spbb-snapshot-check*/') || str_contains($sql, '/*wh-prod-snapshots*/')) {
            $woId = (int) ($binds[0] ?? 0);
            $rows = array_values(array_filter(
                $this->woBomSnapshots,
                static fn (array $s): bool => (int) $s['work_order_id'] === $woId
            ));

            return new TestDbResult($rows);
        }
        if (str_contains($sql, '/*wh-prod-wo-lock*/')) {
            $woId = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->workOrders[$woId]) ? [$this->workOrders[$woId]] : []);
        }
        if (str_contains($sql, '/*wh-prod-used*/')) {
            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM inspection_reports ir')) {
            $irId = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->inspectionReports[$irId]) ? [$this->inspectionReports[$irId]] : []);
        }
        if (str_contains($sql, 'FROM spbb_documents WHERE idempotency_key')) {
            $key = (string) ($binds[0] ?? '');
            foreach ($this->spbbDocuments as $doc) {
                if ($doc['idempotency_key'] === $key) {
                    return new TestDbResult([['id' => $doc['id']]]);
                }
            }

            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM master_log_activities') && str_contains($sql, 'idempotency_key')) {
            $domain = (string) ($binds[0] ?? '');
            $action = (string) ($binds[1] ?? '');
            $key    = (string) ($binds[2] ?? '');
            foreach ($this->audit?->records ?? [] as $idx => $log) {
                if (
                    ($log['domain_code'] ?? '') === $domain
                    && ($log['action'] ?? '') === $action
                    && (($log['payload']['idempotency_key'] ?? null) === $key)
                ) {
                    return new TestDbResult([['id' => $idx + 1]]);
                }
            }

            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM ir_receipts WHERE idempotency_key')) {
            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM ir_receipts WHERE inspection_report_id') || str_contains($sql, 'FROM ir_receipts WHERE hold_resolution_id')) {
            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM warehouses WHERE code = ?')) {
            $code = (string) ($binds[0] ?? '');
            foreach ($this->warehouses as $w) {
                if ($w['code'] === $code) {
                    return new TestDbResult([$w]);
                }
            }

            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM warehouses WHERE code = \'WH-PROD\'')) {
            return new TestDbResult([['id' => 2]]);
        }
        if (str_contains($sql, 'FROM warehouse_locations WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->locations[$id]) ? [$this->locations[$id]] : []);
        }
        if (str_contains($sql, 'FROM batches WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->batches[$id]) ? [$this->batches[$id]] : []);
        }

        // SPBB checks & inserts
        if (str_contains($sql, "FROM spbb_documents WHERE wo_id = ? AND spbb_type = 'AWAL'")) {
            $woId = (int) ($binds[0] ?? 0);
            foreach ($this->spbbDocuments as $doc) {
                if ((int) $doc['wo_id'] === $woId && $doc['spbb_type'] === 'AWAL') {
                    return new TestDbResult([['id' => $doc['id']]]);
                }
            }

            return new TestDbResult([]);
        }
        if (str_contains($sql, "FROM spbb_documents WHERE id = ? AND spbb_type = 'AWAL'")) {
            $id  = (int) ($binds[0] ?? 0);
            $doc = $this->spbbDocuments[$id] ?? null;

            return new TestDbResult(($doc !== null && $doc['spbb_type'] === 'AWAL') ? [$doc] : []);
        }
        if (str_contains($sql, 'INSERT INTO spbb_documents')) {
            $id                         = $this->spbbSeq++;
            $this->spbbDocuments[$id]   = [
                'id'              => $id,
                'spbb_number'     => $binds[0],
                'spbb_type'       => $binds[1],
                'pro_id'          => $binds[2],
                'wo_id'           => $binds[3],
                'parent_spbb_id'  => $binds[4],
                'status'          => 'Requested',
                'request_notes'   => $binds[5],
                'idempotency_key' => $binds[6],
                'requested_by'    => $binds[7],
                'posted_at'       => null,
            ];

            return new TestDbResult([['id' => $id]]);
        }
        if (str_contains($sql, 'INSERT INTO spbb_items')) {
            $this->spbbItems[] = [
                'spbb_id'                => $binds[0],
                'item_id'                => $binds[1],
                'batch_id'               => null,
                'source_location_id'     => null,
                'dest_location_id'       => null,
                'qty_requested'          => $binds[2],
                'qty_issued'             => '0.0000',
                'standard_cost_snapshot' => $binds[3],
            ];

            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM spbb_documents') && str_contains($sql, 'ORDER BY id ASC')) {
            return new TestDbResult(array_values($this->spbbDocuments));
        }
        if (str_contains($sql, 'FROM spbb_items WHERE spbb_id IN')) {
            return new TestDbResult($this->spbbItems);
        }

        // API-12 lock WH-PROD balances
        if (str_contains($sql, 'FROM stock_balances sb') && str_contains($sql, 'FOR UPDATE OF sb')) {
            $itemId = (int) ($binds[0] ?? 0);
            $whId   = (int) ($binds[1] ?? 0);
            $rows   = [];
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] === $itemId && (int) $sb['warehouse_id'] === $whId && bccomp((string) $sb['qty_on_hand'], '0.0000', 4) > 0) {
                    $b      = $this->batches[$sb['batch_id']];
                    $rows[] = [
                        'id'           => $sb['id'],
                        'location_id'  => $sb['location_id'],
                        'batch_id'     => $sb['batch_id'],
                        'qty_on_hand'  => $sb['qty_on_hand'],
                        'batch_number' => $b['batch_number'],
                        'expired_date' => $b['expired_date'],
                    ];
                }
            }
            usort($rows, static fn (array $a, array $b): int => [$a['expired_date'], $a['batch_id']] <=> [$b['expired_date'], $b['batch_id']]);

            return new TestDbResult($rows);
        }

        // API-14 batch lock & WH-DEFECT sum
        if (str_contains($sql, 'FROM batches WHERE id = ? FOR UPDATE')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->batches[$id]) ? [$this->batches[$id]] : []);
        }
        if (str_contains($sql, 'COALESCE(SUM(sb.qty_on_hand), 0) AS qty') && str_contains($sql, "w.code = 'WH-DEFECT'")) {
            $batchId = (int) ($binds[0] ?? 0);
            $sum     = '0.0000';
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['batch_id'] === $batchId && (int) $sb['warehouse_id'] === 4) {
                    $sum = bcadd($sum, (string) $sb['qty_on_hand'], 4);
                }
            }

            return new TestDbResult([['qty' => $sum]]);
        }
        if (str_contains($sql, 'UPDATE batches SET reject_disposition')) {
            $this->batches[(int) $binds[2]]['reject_disposition'] = $binds[0];

            return new TestDbResult([]);
        }

        // API-15 balances
        if (str_contains($sql, 'AS total_qty_on_hand') && str_contains($sql, 'FROM stock_balances sb')) {
            $sb = $this->findBalanceRow(4, 1, 1, 102, null);

            return new TestDbResult([[
                'total'             => 1,
                'total_qty_on_hand' => $sb['qty_on_hand'] ?? '200.0000',
            ]]);
        }
        if (str_contains($sql, 'FROM stock_balances sb') && str_contains($sql, 'LIMIT ? OFFSET ?')) {
            $sb = $this->findBalanceRow(4, 1, 1, 102, null);

            return new TestDbResult([[
                'id'                 => $sb['id'] ?? 1,
                'item_id'            => 4,
                'item_code'          => 'RM-KTG-01',
                'item_name'          => 'Kentang Dieng',
                'item_type'          => 'RM',
                'unit_code'          => 'KG',
                'unit_name'          => 'Kilogram',
                'warehouse_id'       => 1,
                'warehouse_code'     => 'WH-RM',
                'warehouse_name'     => 'Gudang Bahan Baku',
                'location_id'        => 1,
                'location_code'      => 'LOC-RM-A1',
                'location_name'      => 'Rak A1',
                'batch_id'           => 102,
                'batch_number'       => 'BTH-RM-002',
                'source_type'        => 'RECEIVING_RM',
                'expired_date'       => '2027-02-01',
                'reject_disposition' => 'NONE',
                'sales_order_id'     => null,
                'so_number'          => null,
                'qty_in'             => '200.0000',
                'qty_out'            => '0.0000',
                'qty_on_hand'        => $sb['qty_on_hand'] ?? '200.0000',
                'updated_at'         => '2026-12-15 08:00:00+07',
            ]]);
        }

        // API-16 stock-ledger (CTE ledger_running)
        if (str_contains($sql, 'FROM ledger_running l') && str_contains($sql, 'SELECT COUNT(*) AS total')) {
            return new TestDbResult([['total' => 1]]);
        }
        if (str_contains($sql, 'FROM ledger_running l') && str_contains($sql, 'LIMIT ? OFFSET ?')) {
            return new TestDbResult([[
                'ledger_id'        => 1,
                'movement_type'    => 'OUT',
                'item_id'          => 4,
                'item_code'        => 'RM-KTG-01',
                'item_name'        => 'Kentang Dieng',
                'unit_code'        => 'KG',
                'warehouse_id'     => 2,
                'warehouse_code'   => 'WH-PROD',
                'location_id'      => 3,
                'location_code'    => 'LOC-PROD-L1',
                'batch_id'         => 102,
                'batch_number'     => 'BTH-RM-002',
                'expired_date'     => '2027-02-01',
                'sales_order_id'   => null,
                'so_number'        => null,
                'qty_change'       => '-60.0000',
                'running_balance'  => '40.0000',
                'reference_type'   => 'PROD_CONSUME',
                'reference_id'     => 103,
                'reference_number' => 'WO-202612-0004',
                'notes'            => 'Pemakaian aktual',
                'created_by'       => 5,
                'created_at'       => '2026-12-15 10:00:00+07',
            ]]);
        }

        // API-18 do-dispatch-allocations (must come before return_receipt_items because of LATERAL subquery)
        if (str_contains($sql, 'FROM do_dispatch_allocations dda')) {
            return new TestDbResult($this->dispatchAllocations);
        }

        // DoDispatchService DO lock & items
        if (str_contains($sql, 'FROM delivery_orders WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->deliveryOrders[$id]) ? [$this->deliveryOrders[$id]] : []);
        }
        if (str_contains($sql, 'FROM delivery_order_items') && str_contains($sql, 'delivery_order_id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult($this->deliveryOrders[$id]['items'] ?? []);
        }

        // API-17 return-receipts
        if (str_contains($sql, 'FROM return_receipts rr')) {
            return new TestDbResult([[
                'id'              => 1,
                'rr_number'       => 'RET-RCV-202612-0001',
                'sales_return_id' => 300,
                'receipt_date'    => '2026-12-14',
                'warehouse_id'    => 4,
                'warehouse_code'  => 'WH-DEFECT',
                'notes'           => 'Retur kemasan penyok',
                'posted_by'       => 6,
                'is_inspected'    => false,
                'created_at'      => '2026-12-14 15:00:00+07',
            ]]);
        }
        if (str_contains($sql, 'FROM return_receipt_items rri')) {
            return new TestDbResult([[
                'id'                   => 11,
                'return_receipt_id'    => 1,
                'sales_return_item_id' => 3001,
                'item_id'              => 1,
                'item_code'            => 'FG-KTG-ORI',
                'item_name'            => 'Keripik Kentang 100g',
                'unit_code'            => 'PCS',
                'location_id'          => 5,
                'location_code'        => 'LOC-DEF-01',
                'source_batch_id'      => 202,
                'batch_id'             => 201,
                'batch_number'         => 'BTH-DEF-001',
                'qty_received'         => '15.0000',
                'expired_date'         => '2027-03-01',
            ]]);
        }

        return new TestDbResult([]);
    }
}
