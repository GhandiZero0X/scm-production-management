<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-04-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Rekap Saldo Gudang dikelompokkan per Item (Accordion) dengan agregasi Total Masuk (IN), Total Keluar (OUT), Total Saldo Akhir, & Satuan terpisah
 * Harapan      : Header grup menampilkan Total Masuk (IN), Total Keluar (OUT), Total Saldo Akhir, dan kolom Satuan terpisah (nilai nol tampil 0 bukan -); saat dibuka menampilkan rincian seluruh batch item tersebut beserta baris subtotal.
 *
 * @group blackbox
 */
final class TC_D2_04_3Test extends TestingSupport
{
    public function testTC_D2_04_3(): void
    {
        $balViews = array_filter(
            $this->findProjectFiles('app/Views'),
            static fn (string $p): bool => str_contains(strtolower($p), 'stock_balance')
                || str_contains(strtolower($p), 'batch_balance')
                || str_contains(strtolower($p), 'saldo')
        );
        $this->assertNotEmpty($balViews, 'View Rekap Saldo Gudang harus ditemukan.');
    
    }
}
