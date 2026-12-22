<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-03-2
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Saldo stok sama dengan total mutasi pada ledger
 * Harapan      : Saldo stok sama dengan total mutasi pada ledger.
 *
 * @group whitebox
 */
final class TC_D2_03_2Test extends TestingSupport
{
    public function testTC_D2_03_2(): void
    {
        $diff = $this->db()->query(
            "WITH ledger_sum AS (
                SELECT item_id, warehouse_id, location_id, batch_id, sales_order_id, SUM(qty_change) AS net_qty
                FROM stock_ledger
                GROUP BY item_id, warehouse_id, location_id, batch_id, sales_order_id
            )
            SELECT sb.id, sb.qty_on_hand, COALESCE(ls.net_qty, 0) AS ledger_qty
            FROM stock_balances sb
            LEFT JOIN ledger_sum ls
              ON ls.item_id = sb.item_id
             AND ls.warehouse_id = sb.warehouse_id
             AND ls.location_id = sb.location_id
             AND ls.batch_id = sb.batch_id
             AND ls.sales_order_id IS NOT DISTINCT FROM sb.sales_order_id
            WHERE sb.qty_on_hand <> COALESCE(ls.net_qty, 0)"
        )->getResultArray();
        $this->assertEmpty($diff, 'Saldo stock_balances wajib 100% sama dengan SUM(qty_change) pada stock_ledger.');
    
    }
}
