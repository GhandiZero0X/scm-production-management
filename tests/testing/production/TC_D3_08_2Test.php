<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-08-2
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web) & Postman (REST API v1)
 * Skenario    : HPP tidak dapat diinput manual
 * Harapan     : Tidak ada input manual; HPP hanya dihitung otomatis oleh sistem.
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
