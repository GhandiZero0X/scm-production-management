<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-06-4
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : DO multi-satuan mencetak satuan pesanan pada surat jalan dan memotong saldo WH-FG dalam satuan dasar (PCS)
 * Harapan      : Tabel delivery_order_items menyimpan qty_delivered, unit_id, conversion_factor_snapshot, dan qty_delivered_base secara konsisten.
 *
 * @group blackbox
 */
final class TC_D4_06_4Test extends TestingSupport
{
    public function testTC_D4_06_4(): void
    {
        $this->assertTrue($this->columnExists('delivery_order_items', 'unit_id'));
        $this->assertTrue($this->columnExists('delivery_order_items', 'conversion_factor_snapshot'));
        $this->assertTrue($this->columnExists('delivery_order_items', 'qty_delivered'));
        $this->assertTrue($this->columnExists('delivery_order_items', 'qty_delivered_base'));

        $mismatch = $this->db()->query(
            'SELECT id FROM delivery_order_items WHERE ROUND(qty_delivered * conversion_factor_snapshot, 4) <> ROUND(qty_delivered_base, 4)'
        )->getResultArray();
        $this->assertSame([], $mismatch, 'qty_delivered_base harus sama dengan qty_delivered * conversion_factor_snapshot.');
    }
}
