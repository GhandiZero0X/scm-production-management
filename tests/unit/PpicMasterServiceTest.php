<?php

declare(strict_types=1);

use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use CodeIgniter\Test\CIUnitTestCase;

final class PpicMasterServiceTest extends CIUnitTestCase
{
    public function testDecimalUsesRequestedScale(): void
    {
        $this->assertSame('1.2300', PpicMasterService::decimal('1,23', 4));
        $this->assertSame('15000.50', PpicMasterService::decimal('15000.5', 2));
        $this->assertSame('0.0000', PpicMasterService::decimal('bukan angka', 4));
    }

    public function testCalculateLineUsesBcmathScales(): void
    {
        $result = PpicMasterService::calculateLine('0.1320', '15000.00', '100.0000');

        $this->assertSame('13.2000', $result['qty_required']);
        $this->assertSame('1980.00', $result['subtotal_per_unit']);
        $this->assertSame('198000.00', $result['subtotal']);
    }

    public function testBoolValueAcceptsPostgresBooleanForms(): void
    {
        $this->assertTrue(PpicMasterService::boolValue('t'));
        $this->assertTrue(PpicMasterService::boolValue('1'));
        $this->assertFalse(PpicMasterService::boolValue('f'));
    }

    public function testDomainValidationExceptionCarriesValCode(): void
    {
        $exception = DomainValidationException::unprocessable(
            'VAL-002',
            'Data tidak valid.',
            ['validation' => ['Takaran harus lebih dari nol.']]
        );

        $this->assertSame('VAL-002', $exception->getErrorCode());
        $this->assertSame(422, $exception->getHttpStatus());
        $this->assertSame(['Takaran harus lebih dari nol.'], $exception->getErrors()['validation']);
    }
}
