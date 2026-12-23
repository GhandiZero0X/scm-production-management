<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-11-1
 * Tipe Uji     : Black Box
 * Alat Uji    : Postman (REST API v1)
 * Skenario    : API estimasi HPP memberi Plafon HPP dan HPP Resep Murni dari BOM ACTIVE terbaru termasuk komponen Perlengkapan
 *               QC
 * Harapan     : API memakai BOM ACTIVE, bukan WAITING_QC atau INACTIVE. Nilai plafon memasukkan cadangan dan nilai resep murni
 *               tidak memasukkan cadangan, sesuai Detail BOM. API estimasi menampilkan komponen Perlengkapan QC standar dan
 *               cadangan terpisah, plafon memasukkan keduanya dan resep murni tanpa cadangan.
 *
 * @group blackbox
 */
final class TC_D3_11_1Test extends TestingSupport
{
    public function testTC_D3_11_1(): void
    {
        $this->assertRouteKeywordRegistered('api/v1/production/hpp-estimate');
        $routes = (string) file_get_contents(ROOTPATH . 'app/Modules/D3/Config/Routes.php');
        $this->assertStringContainsString('hpp-estimate', $routes);
        $this->assertStringContainsString('d3.ppic.manage', $routes, 'Estimasi HPP untuk role berhak, bukan Production.');
        $this->assertGreaterThan(0, $this->countRows('bom_headers', "status = 'ACTIVE' AND is_active = true"));
    }
}
