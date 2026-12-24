<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Models\D1\SalesOrderItemModel;
use App\Models\D1\SalesOrderModel;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Services\SalesOrderPricingService;
use App\Modules\D1\Services\SalesOrderService;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-07-5
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : API estimasi HPP D3 gagal: SO tidak tersimpan setengah jadi
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Matikan atau paksa gagal API estimasi HPP D3.
 *   3) Simpan SO Reguler.
 * Harapan      : SO tidak tersimpan setengah jadi dan muncul pesan “Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.”
 *
 * @group whitebox
 */
final class TC_D1_07_5Test extends TestingSupport
{
    public function testTC_D1_07_5(): void
    {
        $customer = $this->db()->table('customers')->where('is_active', true)->limit(1)->get()->getRowArray();
        $actor    = $this->db()->table('users')->limit(1)->get()->getRowArray();
        if ($customer === null || $actor === null) {
            $this->markTestSkipped('Data master customer/user belum tersedia.');
        }

        $soBefore  = $this->countRows('sales_orders');
        $soiBefore = $this->countRows('sales_order_items');

        $failingPricing = new class extends SalesOrderPricingService {
            public function evaluateRegulerOrder(array $rawLines): array
            {
                throw new DomainValidationException(
                    'VAL-056',
                    'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                    422
                );
            }
        };

        $dbCfg    = config(\Config\Database::class);
        $oldTests = $dbCfg->tests;
        $dbCfg->tests = $dbCfg->default;

        $service = new SalesOrderService(
            $failingPricing,
            new SalesOrderModel($this->db()),
            new SalesOrderItemModel($this->db()),
            null,
            null,
            new \App\Modules\D1\Services\CreditExposureService($this->db())
        );
        $caught  = false;
        try {
            $service->createReguler([
                'customer_id'   => (int) $customer['id'],
                'submit_action' => 'draft',
                'items'         => [['item_id' => 1, 'unit_id' => 1, 'qty_ordered' => 1]],
            ], (int) $actor['id']);
        } catch (DomainValidationException $e) {
            $caught = true;
            $this->assertStringContainsString('dibatalkan', strtolower($e->getMessage()));
        } finally {
            $dbCfg->tests = $oldTests;
        }

        $this->assertTrue($caught, 'Kegagalan estimasi HPP D3 harus melempar exception dan membatalkan transaksi.');
        $this->assertSame($soBefore, $this->countRows('sales_orders'), 'Tidak boleh ada baris sales_orders setengah tersimpan.');
        $this->assertSame($soiBefore, $this->countRows('sales_order_items'), 'Tidak boleh ada baris sales_order_items setengah tersimpan.');
    }
}
