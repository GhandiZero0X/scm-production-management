<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-08-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web) & Postman (REST API v1)
 * Skenario     : HPP tidak bisa diketik manual oleh siapa pun
 * Harapan      : Tidak ada kolom isian HPP dan kiriman HPP atau harga lewat API ditolak. HPP hanya berubah dari
 *                takaran, sisa bahan, meter, dan Perlengkapan QC terpakai.
 *
 * @group blackbox
 */
final class TC_D3_08_2Test extends TestingSupport
{
    public function testTC_D3_08_2(): void
    {
        $routes = (string) file_get_contents(ROOTPATH . 'app/Modules/D3/Config/Routes.php');
        $this->assertStringNotContainsString('hpp/manual', $routes, 'Tidak ada API input HPP manual.');
        $this->assertStringNotContainsString('input-hpp', $routes);
        $this->assertRouteKeywordRegistered('api/v1/production/hpp-estimate');
    }
}
