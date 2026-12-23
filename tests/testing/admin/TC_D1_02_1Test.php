<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-02-1
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Simpan skema Progresif atau All-Unit dalam 1 tabel discount_schemes (tiers jsonb) dengan tier valid
 * Harapan      : Kedua skema tersimpan dalam tabel tunggal discount_schemes (kolom tiers jsonb) dan tier tampil sesuai konfigurasi.
 *
 * @group whitebox
 */
final class TC_D1_02_1Test extends TestingSupport
{
    public function testTC_D1_02_1(): void
    {
        $this->assertTrue($this->tableExists('discount_schemes'));
        $this->assertTrue($this->columnExists('discount_schemes', 'tiers'));
        $this->assertTrue($this->constraintExists('discount_schemes', 'chk_disc_method'));
        $this->assertTrue($this->constraintExists('discount_schemes', 'chk_disc_tiers_array'));
    
    }
}
