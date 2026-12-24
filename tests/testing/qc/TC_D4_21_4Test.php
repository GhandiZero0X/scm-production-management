<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-21-4
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & Inspeksi Kode D4
 * Skenario     : Integritas Audit Trail (master_log_activities) pada modul D4 bersifat append-only
 * Harapan      : Tidak ada pemanggilan update() atau delete() terhadap tabel master_log_activities di seluruh service D4.
 *
 * @group whitebox
 */
final class TC_D4_21_4Test extends TestingSupport
{
    public function testTC_D4_21_4(): void
    {
        $files = $this->findProjectFiles('app/Modules/D4', 'php');
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $content = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression(
                "/table\\(\\s*'master_log_activities'\\s*\\).*?->(?:update|delete)\\s*\\(/s",
                $content,
                "File {$file} tidak boleh melakukan update/delete pada master_log_activities."
            );
        }
    }
}
