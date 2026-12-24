<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Modules\D1\Services\CreditExposureService;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-18-5
 * Tipe Uji     : White Box
 * Alat Uji     : Browser / Postman & pgAdmin (PostgreSQL)
 * Skenario     : Skenario d: Dua Draft SO Siap dilanjutkan bersamaan, limit hanya cukup satu (row lock customers)
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Siapkan 2 Draft SO yang sama-sama cukup bila hanya salah satu yang diajukan.
 *   3) Submit keduanya bersamaan / berurutan.
 * Harapan      : Transaksi mengunci baris customers (FOR UPDATE). Submit pertama berhasil; submit kedua (dan/atau approve kedua) ditolak VAL-040 karena limit sudah terpakai.
 *
 * @group whitebox
 */
final class TC_D1_18_5Test extends TestingSupport
{
    public function testTC_D1_18_5(): void
    {
        $this->assertTrue($this->tableExists('customers'));
        $this->assertTrue($this->columnExists('customers', 'credit_limit'), 'Kolom customers.credit_limit tidak ditemukan.');

        // Pastikan lockCustomerForUpdate() memakai row lock FOR UPDATE dan submitDraft() memanggilnya
        $creditSrc = (string) file_get_contents(APPPATH . 'Modules/D1/Services/CreditExposureService.php');
        $this->assertStringContainsString('FOR UPDATE', $creditSrc, 'lockCustomerForUpdate wajib memakai SELECT ... FOR UPDATE.');

        $soSrc = (string) file_get_contents(APPPATH . 'Modules/D1/Services/SalesOrderService.php');
        $this->assertStringContainsString('lockCustomerForUpdate', $soSrc, 'SalesOrderService wajib mengunci baris customer.');

        $apprSrc = (string) file_get_contents(APPPATH . 'Modules/D1/Services/SalesOrderApprovalService.php');
        $this->assertStringContainsString('lockCustomerForUpdate', $apprSrc, 'SalesOrderApprovalService wajib mengunci baris customer.');

        // Simulasi matematis Skenario d: limit 10 jt, 2 draft @ 7 jt.
        // Draft 1 diajukan saat open_so = 0 -> lolos (kurang = 0).
        $first = CreditExposureService::computeCreditDecision('10000000', '0', '0', '7000000');
        $this->assertFalse($first['exceeds_limit'], 'Submit Draft pertama harus lolos.');

        // Draft 2 diajukan setelah Draft 1 aktif (open_so = 7 jt) -> ditolak (kurang = 4 jt).
        $second = CreditExposureService::computeCreditDecision('10000000', '0', '7000000', '7000000');
        $this->assertTrue($second['exceeds_limit'], 'Submit Draft kedua harus ditolak karena limit sudah terpakai Draft pertama.');
        $this->assertSame('4000000.00', $second['shortage_amount']);
    }
}
