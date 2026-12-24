<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-05-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Disposisi Dijual Kembali menjadikan saldo WH-DEFECT berstatus SIAP_JUAL_REJECT
 * Harapan      : Tabel reject_dispositions tersedia dan batches memiliki constraint chk_batch_reject_disp (NONE | SIAP_JUAL_REJECT).
 *
 * @group blackbox
 */
final class TC_D4_05_1Test extends TestingSupport
{
    public function testTC_D4_05_1(): void
    {
        $this->assertTrue($this->tableExists('reject_dispositions'));
        $this->assertTrue($this->columnExists('batches', 'reject_disposition'));
        $this->assertTrue($this->constraintExists('batches', 'chk_batch_reject_disp'));
    }
}
