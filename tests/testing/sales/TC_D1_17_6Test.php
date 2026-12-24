<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Modules\D1\Services\CreditExposureService;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-17-6
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Draft tidak memotong limit & SO kena limit selalu tersimpan sebagai Draft
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Buat SO baru yang melebihi limit tersedia lalu klik tombol simpan/ajukan.
 *   3) Periksa status SO dan cek open_so_exposure customer saat membuat SO lain.
 * Harapan      : SO tersimpan berstatus Draft (Menunggu pelunasan / Menunggu DP). Nilai Draft tersebut tidak menambah open_so_exposure.
 *
 * @group whitebox
 */
final class TC_D1_17_6Test extends TestingSupport
{
    public function testTC_D1_17_6(): void
    {
        $this->assertTrue($this->tableExists('sales_orders'));
        $this->assertTrue($this->columnExists('sales_orders', 'status'), 'Kolom sales_orders.status tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_orders', 'settlement_option'), 'Kolom sales_orders.settlement_option tidak ditemukan.');

        // Pastikan status Draft tidak masuk ACTIVE_SO_STATUSES
        $this->assertNotContains('Draft', CreditExposureService::ACTIVE_SO_STATUSES, 'Draft tidak boleh masuk ACTIVE_SO_STATUSES.');

        $customer = $this->db()->table('customers')->where('is_active', true)->limit(1)->get()->getRowArray();
        $user     = $this->db()->table('users')->limit(1)->get()->getRowArray();
        if ($customer === null || $user === null) {
            $this->markTestSkipped('Data master customer/user belum tersedia.');
        }

        $cid       = (int) $customer['id'];
        $creditSvc = new CreditExposureService($this->db());
        $before    = $creditSvc->getCustomerSummary($cid);

        $db = $this->db();
        $db->transBegin();
        try {
            $db->table('sales_orders')->insert([
                'so_number'   => 'SO-TEST-DRFT-' . bin2hex(random_bytes(3)),
                'so_type'     => 'REGULER',
                'customer_id' => $cid,
                'so_date'     => date('Y-m-d'),
                'status'      => 'Draft',
                'net_amount'  => 99999999,
                'created_by'  => (int) $user['id'],
            ]);

            $after = $creditSvc->getCustomerSummary($cid);
            $this->assertSame($before['open_so_exposure'], $after['open_so_exposure'], 'Draft SO tidak boleh menambah open_so_exposure.');
        } finally {
            $db->transRollback();
        }
    }
}
