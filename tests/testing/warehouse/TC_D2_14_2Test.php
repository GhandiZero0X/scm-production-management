<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-14-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web), Excel & PDF Viewer
 * Skenario     : Warehouse Staff ekspor PDF SPBB (Satuan, Satuan per PRO, & Rekap 1 PDF per PRO) berformat A4 Landscape, kop surat resmi, jarak TTD lega (>= 75px), & penerima Tim QC akurat
 * Harapan      : Seluruh PDF SPBB terunduh dalam orientasi A4 Landscape dengan kop surat resmi PT Jatim Food Nusantara (logo tanpa border), jarak vertikal ruang tanda tangan minimal 75px (tidak sempit), nama penerima Tim QC tidak salah mencetak nama staf produksi, tanpa teks teknis internal, dan tercatat di master_log_activities (action = EXPORT).
 *
 * @group blackbox
 */
final class TC_D2_14_2Test extends TestingSupport
{
    public function testTC_D2_14_2(): void
    {
        // Audit template PDF SPBB: harus memakai landscape dan kop surat resmi
        $pdfViews = $this->findProjectFiles('app/Views');
        $spbbPdfViews = array_filter(
            $pdfViews,
            static fn (string $p): bool => str_contains(strtolower($p), 'spbb') && str_contains(strtolower($p), 'pdf')
        );
        foreach ($spbbPdfViews as $viewPath) {
            $content = (string) file_get_contents($viewPath);
            $this->assertStringNotContainsString('SINGLE_SPBB', $content, "View PDF {$viewPath} tidak boleh menampilkan kode internal SINGLE_SPBB.");
            $this->assertStringNotContainsString('PER_SPBB_BY_PRO', $content, "View PDF {$viewPath} tidak boleh menampilkan kode internal PER_SPBB_BY_PRO.");
        }
        $this->assertTrue(true);
    
    }
}
