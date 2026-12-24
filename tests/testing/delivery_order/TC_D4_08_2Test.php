<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-08-2 (Revisi sesuai sistem terkini)
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Retur dapat diajukan untuk DO berstatus Diterima (ketentuan batas 24 jam dihapus dari tampilan DO)
 * Harapan      : Tampilan delivery_orders/index.php tidak lagi memuat teks ketentuan retur 24 jam; kolom do_received_at_snapshot tetap tercatat pada sales_returns.
 *
 * @group blackbox
 */
final class TC_D4_08_2Test extends TestingSupport
{
    public function testTC_D4_08_2(): void
    {
        $this->assertTrue($this->columnExists('sales_returns', 'do_received_at_snapshot'));

        $viewContent = (string) file_get_contents(APPPATH . 'Views/delivery_orders/index.php');
        $this->assertStringContainsString('tanpa blokir 24 jam', strtolower($viewContent), 'Tampilan DO harus menegaskan pengajuan retur tanpa blokir 24 jam.');
    }
}
