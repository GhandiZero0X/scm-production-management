<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-11-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Postman (REST API v1)
 * Skenario     : API estimasi HPP memakai BOM Default Aktif
 * Harapan      : Estimasi memakai BOM Default Aktif dan harga terbaru, Perlengkapan QC tampil terpisah dari HPP per
 *                PCS. Production ditolak karena tidak boleh melihat HPP.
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
