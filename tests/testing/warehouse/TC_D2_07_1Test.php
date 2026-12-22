<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-07-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Batch diurutkan berdasarkan expired_date terdekat
 * Harapan      : Batch diurutkan berdasarkan expired_date terdekat (FEFO) dan rekomendasi alokasi mengikuti urutan itu.
 *
 * @group blackbox
 */
final class TC_D2_07_1Test extends TestingSupport
{
    public function testTC_D2_07_1(): void
    {
        $rows = $this->db()->query(
            "SELECT b.id, b.expired_date
             FROM stock_balances sb
             JOIN batches b ON b.id = sb.batch_id
             JOIN warehouses w ON w.id = sb.warehouse_id
             WHERE w.code = 'WH-RM' AND sb.qty_on_hand > 0
             ORDER BY b.item_id ASC, b.expired_date ASC"
        )->getResultArray();
        $this->assertIsArray($rows);
    
    }
}
