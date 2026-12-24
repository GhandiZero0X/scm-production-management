<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-16-1
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web), Postman & pgAdmin (PostgreSQL)
 * Skenario     : Admin Master membuat Customer: credit_limit diabaikan backend, default 0 & TOP 14 hari
 * Langkah Uji  :
 *   1) Login sebagai Admin Master Data.
 *   2) Buat Customer baru (coba sisipkan field credit_limit lewat form/POST).
 *   3) Periksa data Customer di DB.
 * Harapan      : Customer tersimpan dengan credit_limit = 0.00 dan payment_term_days = 14; input credit_limit dari Admin diabaikan.
 *
 * @group whitebox
 */
final class TC_D1_16_1Test extends TestingSupport
{
    public function testTC_D1_16_1(): void
    {
        $this->assertTrue($this->tableExists('customers'));
        $this->assertTrue($this->columnExists('customers', 'credit_limit'), 'Kolom customers.credit_limit tidak ditemukan.');
        $this->assertTrue($this->columnExists('customers', 'payment_term_days'), 'Kolom customers.payment_term_days tidak ditemukan.');

        $baru = $this->db()->table('customers')->orderBy('id', 'DESC')->limit(1)
            ->get()->getResultArray();
        if ($baru === []) {
            $this->markTestSkipped('Data uji belum ada: buat customer baru sebagai Admin Master sambil menyisipkan credit_limit.');
        }

        $this->assertEqualsWithDelta(0, (float) $baru[0]['credit_limit'], 0.001);
        $this->assertSame(14, (int) $baru[0]['payment_term_days']);
    }
}
