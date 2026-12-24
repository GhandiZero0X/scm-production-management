<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Models\D1\SalesOrderItemModel;
use App\Models\D1\SalesOrderModel;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Services\CreditExposureService;
use App\Modules\D1\Services\SalesOrderPricingService;
use App\Modules\D1\Services\SalesOrderService;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-17-5
 * Tipe Uji     : White Box
 * Alat Uji     : Postman (REST API v1)
 * Skenario     : Validasi backend menolak LUNAS_DULU jika dipaksa saat piutang < kurang atau piutang = 0
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Pada Skenario b atau c, kirim POST/request langsung dengan settlement_option = LUNAS_DULU.
 * Harapan      : Backend menolak dengan error VAL-040 (pelunasan tidak mencukupi / tidak ada piutang); SO tidak lolos.
 *
 * @group whitebox
 */
final class TC_D1_17_5Test extends TestingSupport
{
    public function testTC_D1_17_5(): void
    {
        $this->assertTrue($this->tableExists('sales_orders'));
        $this->assertTrue($this->columnExists('sales_orders', 'status'), 'Kolom sales_orders.status tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_orders', 'settlement_option'), 'Kolom sales_orders.settlement_option tidak ditemukan.');

        $svc = new SalesOrderService(
            new SalesOrderPricingService(),
            new SalesOrderModel($this->db()),
            new SalesOrderItemModel($this->db())
        );
        $ref = new \ReflectionMethod($svc, 'resolveGovernanceFields');

        $evalSafe = ['has_danger' => false, 'has_warning' => false];

        // Skenario b: piutang = 0, kurang > 0 -> LUNAS_DULU wajib ditolak VAL-040
        $creditB = CreditExposureService::computeCreditDecision('25000000', '0', '22395324', '28046600');
        $caughtB = false;
        try {
            $ref->invoke($svc, ['settlement_option' => 'LUNAS_DULU'], $evalSafe, $creditB, true);
        } catch (DomainValidationException $e) {
            $caughtB = true;
            $this->assertSame('VAL-040', $e->getErrorCode());
        }
        $this->assertTrue($caughtB, 'LUNAS_DULU pada Skenario b (piutang = 0) wajib ditolak VAL-040.');

        // Skenario c: piutang < kurang -> LUNAS_DULU wajib ditolak VAL-040
        $creditC = CreditExposureService::computeCreditDecision('25000000', '496400', '19483700', '9741850');
        $caughtC = false;
        try {
            $ref->invoke($svc, ['settlement_option' => 'LUNAS_DULU'], $evalSafe, $creditC, true);
        } catch (DomainValidationException $e) {
            $caughtC = true;
            $this->assertSame('VAL-040', $e->getErrorCode());
        }
        $this->assertTrue($caughtC, 'LUNAS_DULU pada Skenario c (piutang < kurang) wajib ditolak VAL-040.');
    }
}
