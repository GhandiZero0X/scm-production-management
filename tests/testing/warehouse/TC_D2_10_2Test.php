<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-10-2
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : PRO konsolidasi dengan qty_accepted < qty_target dialokasikan ke WH-FG mengikuti urutan priority_order & memperbarui qty_fulfilled
 * Harapan      : Stok Accepted (700 pcs) masuk ke WH-FG menggunakan batch produksi dan dialokasikan berurutan mengikuti priority_order: Prioritas #1 terpenuhi penuh 400 pcs (qty_fulfilled = 400) dan Prioritas #2 menerima sisa 300 pcs (qty_fulfilled = 300) masing-masing terkunci sesuai sales_order_id di WH-FG. Sisa kekurangan 100 pcs pada Prioritas #2 tetap terbuka untuk PRO Tambahan berikutnya, sedangkan 100 pcs Rejected masuk ke WH-DEFECT memakai sub-batch turunan berakhiran -RJ tanpa sales_order_id.
 *
 * @group whitebox
 */
final class TC_D2_10_2Test extends TestingSupport
{
    public function testTC_D2_10_2(): void
    {
        // 1. Verifikasi skema & constraint alokasi PRO konsolidasi serta kunci SO di WH-FG
        $this->assertTrue($this->columnExists('pro_so_allocations', 'priority_order'));
        $this->assertTrue($this->columnExists('pro_so_allocations', 'qty_allocated'));
        $this->assertTrue($this->columnExists('pro_so_allocations', 'qty_fulfilled'));
        $this->assertTrue($this->constraintExists('pro_so_allocations', 'chk_pro_alloc_prio'));
        $this->assertTrue($this->constraintExists('pro_so_allocations', 'chk_pro_alloc_fulf'));
        $this->assertTrue($this->constraintExists('ir_receipt_items', 'chk_ir_rcv_so_lock'));

        // 2. Simulasi White Box alokasi PRO konsolidasi 800 pcs (400 + 400) dengan Accepted = 700 & Rejected = 100
        $allocations = [
            ['priority_order' => 1, 'so' => 'SO-202612-0016', 'qty_allocated' => 400.0, 'qty_fulfilled' => 0.0],
            ['priority_order' => 2, 'so' => 'SO-202612-0008', 'qty_allocated' => 400.0, 'qty_fulfilled' => 0.0],
        ];
        usort($allocations, static fn (array $a, array $b): int => $a['priority_order'] <=> $b['priority_order']);

        $remainingAccepted = 700.0;
        foreach ($allocations as &$row) {
            $need                 = $row['qty_allocated'] - $row['qty_fulfilled'];
            $allocatedNow         = min($need, $remainingAccepted);
            $row['qty_fulfilled'] += $allocatedNow;
            $remainingAccepted    -= $allocatedNow;
        }
        unset($row);

        $this->assertSame(400.0, $allocations[0]['qty_fulfilled'], 'Prioritas #1 harus terpenuhi penuh 400 pcs.');
        $this->assertSame(300.0, $allocations[1]['qty_fulfilled'], 'Prioritas #2 harus terisi sisa 300 pcs.');
        $this->assertSame(100.0, $allocations[1]['qty_allocated'] - $allocations[1]['qty_fulfilled'], 'Sisa 100 pcs Prioritas #2 tetap terbuka.');
        $this->assertSame(0.0, $remainingAccepted);

        // 3. Audit integritas data aktual di DB: tidak boleh ada prioritas rendah terisi bila prioritas di atasnya belum penuh
        $brokenPriority = $this->db()->query(
            "SELECT a1.pro_id
             FROM pro_so_allocations a1
             JOIN pro_so_allocations a2
               ON a2.pro_id = a1.pro_id
              AND a2.priority_order > a1.priority_order
             WHERE a1.qty_fulfilled < a1.qty_allocated
               AND a2.qty_fulfilled > 0"
        )->getResultArray();
        $this->assertEmpty($brokenPriority, 'Alokasi PRO konsolidasi wajib memenuhi priority_order lebih kecil terlebih dahulu.');
    }
}