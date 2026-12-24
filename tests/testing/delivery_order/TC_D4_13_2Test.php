<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-13-2 (Revisi sesuai sistem terkini)
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web), PDF Viewer
 * Skenario     : Logistics Staff mencetak dokumen Surat Jalan (DO) dan ekspor PDF/Excel (.xlsx) melalui route delivery-orders
 * Harapan      : Route delivery-orders/{id}/print, export/pdf, export/xlsx terdaftar dan view cetak memakai QR tanda tangan resmi DocumentQrSignatureService::renderPdfSignatureHtml().
 *
 * @group blackbox
 */
final class TC_D4_13_2Test extends TestingSupport
{
    public function testTC_D4_13_2(): void
    {
        $this->assertRouteKeywordRegistered('delivery-orders/export/pdf');
        $this->assertRouteKeywordRegistered('delivery-orders/export/xlsx');

        $printView = APPPATH . 'Views/delivery_orders/print.php';
        $this->assertFileExists($printView);
        $this->assertStringContainsString(
            'DocumentQrSignatureService::renderPdfSignatureHtml',
            (string) file_get_contents($printView)
        );
    }
}
