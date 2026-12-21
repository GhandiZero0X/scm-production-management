<?php

declare(strict_types=1);

namespace Tests\Unit\D2;

use App\Modules\D2\Services\BatchBalanceRecapService;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Test\CIUnitTestCase;

final class BatchBalanceGroupingTest extends CIUnitTestCase
{
    public function testGroupBatchesByItemAggregatesTotalsCountsAndOrdersFefo(): void
    {
        $rows = [
            [
                'item_id'        => 4,
                'item_code'      => 'RM-KTG-01',
                'item_name'      => 'Kentang Dieng Segar',
                'item_type'      => 'RM',
                'unit_code'      => 'KG',
                'batch_number'   => 'BTH-RM-202611-001',
                'expired_date'   => '2027-05-01',
                'age_status'     => StockMutationService::AGE_AKTIF,
                'total_in'       => '1000.1250',
                'total_out'      => '200.0250',
                'saldo_akhir'    => '800.1000',
            ],
            [
                'item_id'        => 4,
                'item_code'      => 'RM-KTG-01',
                'item_name'      => 'Kentang Dieng Segar',
                'item_type'      => 'RM',
                'unit_code'      => 'KG',
                'batch_number'   => 'BTH-RM-202612-001',
                'expired_date'   => '2026-12-22',
                'age_status'     => StockMutationService::AGE_NEAR_EXPIRY,
                'total_in'       => '500.2500',
                'total_out'      => '0.0000',
                'saldo_akhir'    => '500.2500',
            ],
            [
                'item_id'        => 6,
                'item_code'      => 'RM-GRM-01',
                'item_name'      => 'Garam Halus',
                'item_type'      => 'RM',
                'unit_code'      => 'KG',
                'batch_number'   => 'BTH-RM-202612-002',
                'expired_date'   => '2026-12-10',
                'age_status'     => StockMutationService::AGE_EXPIRED,
                'total_in'       => '25.0000',
                'total_out'      => '5.0000',
                'saldo_akhir'    => '20.0000',
            ],
            [
                'item_id'        => 6,
                'item_code'      => 'RM-GRM-01',
                'item_name'      => 'Garam Halus',
                'item_type'      => 'RM',
                'unit_code'      => 'KG',
                'batch_number'   => 'BTH-RM-202612-007',
                'expired_date'   => '2027-12-15',
                'age_status'     => StockMutationService::AGE_AKTIF,
                'total_in'       => '10.0000',
                'total_out'      => '0.0000',
                'saldo_akhir'    => '10.0000',
            ],
        ];

        $groups = BatchBalanceRecapService::groupBatchesByItem($rows);

        $this->assertCount(2, $groups);

        // RM-GRM-01 has an EXPIRED batch so it is prioritized first
        $grm = $groups[0];
        $this->assertSame(6, $grm['item_id']);
        $this->assertSame('RM-GRM-01', $grm['item_code']);
        $this->assertSame(2, $grm['batch_count']);
        $this->assertSame('35.0000', $grm['total_in']);
        $this->assertSame('5.0000', $grm['total_out']);
        $this->assertSame('30.0000', $grm['total_ending_balance']);
        $this->assertSame(1, $grm['expired_count']);
        $this->assertSame(0, $grm['near_expiry_count']);
        $this->assertSame('BTH-RM-202612-002', $grm['batches'][0]['batch_number']);
        $this->assertSame('BTH-RM-202612-007', $grm['batches'][1]['batch_number']);

        // RM-KTG-01 has a NEAR_EXPIRY batch; decimal precision verified via bcadd
        $ktg = $groups[1];
        $this->assertSame(4, $ktg['item_id']);
        $this->assertSame('RM-KTG-01', $ktg['item_code']);
        $this->assertSame(2, $ktg['batch_count']);
        $this->assertSame('1500.3750', $ktg['total_in']);
        $this->assertSame('200.0250', $ktg['total_out']);
        $this->assertSame('1300.3500', $ktg['total_ending_balance']);
        $this->assertSame(0, $ktg['expired_count']);
        $this->assertSame(1, $ktg['near_expiry_count']);
        // FEFO: 2026-12-22 before 2027-05-01
        $this->assertSame('BTH-RM-202612-001', $ktg['batches'][0]['batch_number']);
        $this->assertSame('BTH-RM-202611-001', $ktg['batches'][1]['batch_number']);
    }

    public function testGroupBatchesByItemReturnsEmptyArrayWhenInputIsEmpty(): void
    {
        $this->assertSame([], BatchBalanceRecapService::groupBatchesByItem([]));
    }
}
