<?php

declare(strict_types=1);

namespace Tests\Unit\D1;

use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Services\PricingMathHelper;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Qty satuan diskrit pada SO, SO Reject, dan Retur wajib bilangan bulat.
 *
 * @group unit
 */
final class PricingMathHelperDiscreteTest extends CIUnitTestCase
{
    public function testDecimalPcsIsRejected(): void
    {
        $this->expectException(DomainValidationException::class);
        PricingMathHelper::assertDiscreteQty('10.5000', 'PCS', 'items.0.qty_ordered');
    }

    public function testDecimalPackIsRejected(): void
    {
        $this->expectException(DomainValidationException::class);
        PricingMathHelper::assertDiscreteQty('1.5000', 'PACK', 'items.0.qty_ordered');
    }

    public function testWholeDiscreteQtyPasses(): void
    {
        PricingMathHelper::assertDiscreteQty('100.0000', 'PCS', 'items.0.qty_ordered');
        PricingMathHelper::assertDiscreteQty('10.0000', 'DUS', 'items.0.qty_ordered');
        $this->addToAssertionCount(1);
    }

    public function testContinuousUnitDecimalPasses(): void
    {
        PricingMathHelper::assertDiscreteQty('10.5000', 'KG', 'items.0.qty_ordered');
        $this->addToAssertionCount(1);
    }
}
