<?php

declare(strict_types=1);

namespace Tests\Unit\D2;

use App\Modules\D2\Services\SpbbPostingService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Production dan role operasional lain tidak melihat harga standar
 * atau HPP pada data SPBB.
 *
 * @group unit
 */
final class SpbbFinancialVisibilityTest extends CIUnitTestCase
{
    /** @return array<string, mixed> */
    private function sample(): array
    {
        return [
            'item_groups' => [[
                'item_code'              => 'RM-KTG-01',
                'qty_requested'          => '27.5000',
                'standard_cost_snapshot' => '16000.00',
                'subtotal_cost'          => '440000.00',
            ]],
            'spbb' => ['spbb_number' => 'SPBB-202612-0021', 'status' => 'Requested'],
        ];
    }

    public function testProductionDoesNotSeeStandardCost(): void
    {
        $clean = SpbbPostingService::stripFinancialFields($this->sample(), 'production');
        $this->assertArrayNotHasKey('standard_cost_snapshot', $clean['item_groups'][0]);
        $this->assertArrayNotHasKey('subtotal_cost', $clean['item_groups'][0]);
        $this->assertSame('27.5000', $clean['item_groups'][0]['qty_requested']);
    }

    public function testWarehouseDoesNotSeeStandardCost(): void
    {
        $clean = SpbbPostingService::stripFinancialFields($this->sample(), 'warehouse');
        $this->assertArrayNotHasKey('standard_cost_snapshot', $clean['item_groups'][0]);
    }

    public function testPpicStillSeesStandardCost(): void
    {
        $clean = SpbbPostingService::stripFinancialFields($this->sample(), 'ppic_manager');
        $this->assertSame('16000.00', $clean['item_groups'][0]['standard_cost_snapshot']);
    }
}
