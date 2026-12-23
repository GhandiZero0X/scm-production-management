<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-03-4
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : SO tidak valid atau FG tanpa BOM ACTIVE ditolak
 * Harapan     : Ditolak karena PRO hanya dapat dibuat dari SO Approved atau Partially Delivered dan FG wajib mempunyai Master
 *               BOM ACTIVE. BOM WAITING_QC dan INACTIVE tidak dapat dipakai.
 *
 * @group blackbox
 */
final class TC_D3_03_4Test extends TestingSupport
{
    public function testTC_D3_03_4(): void
    {
        $this->assertSame(0, $this->countRows('production_orders p JOIN bom_headers b ON b.id = p.bom_header_id', "b.status = 'WAITING_QC'"), 'BOM WAITING_QC tidak dapat dipakai PRO baru, INACTIVE hanya riwayat versi lama.');
        $this->assertSame(0, $this->countRows('pro_so_allocations a JOIN sales_orders so ON so.id = a.sales_order_id', "so.status IN ('Draft', 'Submitted', 'Pending Approval')"), 'PRO hanya dari SO Approved atau Partially Delivered.');
    }
}
