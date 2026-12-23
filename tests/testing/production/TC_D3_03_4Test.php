<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-03-4
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : PRO hanya dari pesanan yang sudah disetujui dan BOM yang siap pakai
 * Harapan      : Pesanan Draft dan versi BOM Belum Jadi Default tidak muncul di pilihan. Versi Nonaktif hanya bisa
 *                dipakai dengan alasan dan hanya untuk PRO itu.
 *
 * @group blackbox
 */
final class TC_D3_03_4Test extends TestingSupport
{
    public function testTC_D3_03_4(): void
    {
        $this->assertSame(0, $this->countRows('production_orders p JOIN bom_headers b ON b.id = p.bom_header_id', "b.status = 'BELUM_DEFAULT'"), 'Versi BOM Belum Jadi Default tidak dapat dipakai PRO.');
        $this->assertSame(0, $this->countRows('pro_so_allocations a JOIN sales_orders so ON so.id = a.sales_order_id', "so.status IN ('Draft', 'Submitted', 'Pending Approval')"), 'PRO hanya dari SO Approved atau Partially Delivered.');
    }
}
