<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-21-2
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & Inspeksi Service
 * Skenario     : Layanan tanda tangan QR resmi dan endpoint verifikasi publik aktif untuk seluruh dokumen D4
 * Harapan      : DocumentQrSignatureService mendefinisikan wo_qc_inspections, inspection_reports, return_inspections, dan delivery_orders; route verify/doc terdaftar.
 *
 * @group whitebox
 */
final class TC_D4_21_2Test extends TestingSupport
{
    public function testTC_D4_21_2(): void
    {
        $this->assertRouteKeywordRegistered('verify/doc');

        $svc = (string) file_get_contents(APPPATH . 'Services/DocumentQrSignatureService.php');
        foreach (['wo_qc_inspections', 'inspection_reports', 'return_inspections', 'delivery_orders'] as $entity) {
            $this->assertStringContainsString("'{$entity}'", $svc, "Entitas {$entity} wajib didukung oleh DocumentQrSignatureService.");
        }
    }
}
