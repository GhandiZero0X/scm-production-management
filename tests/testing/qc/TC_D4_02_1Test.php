<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-02-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Accepted + Hold + Rejected sama dengan qty PRO Result, hasil siap diposting ke D2
 * Harapan      : Semua baris inspection_reports memenuhi qty_accepted + qty_hold + qty_rejected = qty_inspected; skema batches mendukung batch_kind GOOD/REJECT.
 *
 * @group blackbox
 */
final class TC_D4_02_1Test extends TestingSupport
{
    public function testTC_D4_02_1(): void
    {
        $this->assertTrue($this->columnExists('batches', 'batch_kind'));
        $this->assertTrue($this->constraintExists('batches', 'chk_batches_kind'));

        $invalid = $this->db()->query(
            'SELECT id FROM inspection_reports WHERE qty_accepted + qty_hold + qty_rejected <> qty_inspected'
        )->getResultArray();
        $this->assertSame([], $invalid, 'Total Accepted + Hold + Rejected harus selalu sama dengan qty_inspected.');
    }
}
