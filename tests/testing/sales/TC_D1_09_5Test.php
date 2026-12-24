<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Models\D1\SalesOrderModel;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Services\SalesOrderApprovalService;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-09-5
 * Tipe Uji     : White Box
 * Alat Uji     : Postman & pgAdmin (PostgreSQL)
 * Skenario     : SO Approved tidak dapat dibatalkan atau dikembalikan; persetujuan ganda hanya diproses sekali
 * Langkah Uji  :
 *   1) Buka SO berstatus Approved.
 *   2) Cari aksi Cancel atau kembalikan ke Draft.
 *   3) Kirim dua request Approve bersamaan pada SO Submitted.
 * Harapan      : Tidak ada aksi pembatalan/pengembalian untuk SO Approved. Persetujuan ganda hanya diproses sekali; yang kedua ditolak “SO ini sudah diproses dan tidak dapat diubah.”
 *
 * @group whitebox
 */
final class TC_D1_09_5Test extends TestingSupport
{
    public function testTC_D1_09_5(): void
    {
        $this->assertTrue($this->tableExists('sales_orders'));
        $this->assertTrue($this->columnExists('sales_orders', 'so_number'), 'Kolom sales_orders.so_number tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_orders', 'status'), 'Kolom sales_orders.status tidak ditemukan.');

        $approved = $this->db()->table('sales_orders')->where('status', 'Approved')->limit(1)->get()->getRowArray();
        $manager  = $this->db()->table('users u')
            ->select('u.id')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.code', 'manajemen')
            ->limit(1)
            ->get()
            ->getRowArray();

        if ($approved === null || $manager === null) {
            $this->markTestSkipped('Data uji SO Approved atau akun manajemen belum tersedia.');
        }

        $dbCfg    = config(\Config\Database::class);
        $oldTests = $dbCfg->tests;
        $dbCfg->tests = $dbCfg->default;

        $svc = new SalesOrderApprovalService(
            new SalesOrderModel($this->db()),
            null,
            new \App\Modules\D1\Services\CreditExposureService($this->db())
        );

        try {
            // 1. Persetujuan ganda pada SO Approved harus ditolak
            $doubleApproveRejected = false;
            try {
                $svc->decide((int) $approved['id'], 'APPROVE', '', (int) $manager['id'], 'manajemen');
            } catch (DomainValidationException $e) {
                $doubleApproveRejected = true;
                $this->assertSame('VAL-044', $e->getErrorCode());
            }
            $this->assertTrue($doubleApproveRejected, 'Approve kedua pada SO yang sudah Approved wajib ditolak (VAL-044).');

            // 2. Mengembalikan SO Approved ke Draft (REVISE) harus ditolak
            $reviseRejected = false;
            try {
                $svc->decide((int) $approved['id'], 'REVISE', 'Coba kembalikan ke draft', (int) $manager['id'], 'manajemen');
            } catch (DomainValidationException $e) {
                $reviseRejected = true;
                $this->assertSame('VAL-044', $e->getErrorCode());
            }
            $this->assertTrue($reviseRejected, 'REVISE pada SO yang sudah Approved wajib ditolak (VAL-044).');
        } finally {
            $dbCfg->tests = $oldTests;
        }
    }
}
