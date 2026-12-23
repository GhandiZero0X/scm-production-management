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

    public function testParseMoneyKeepsDecimalAndIndonesianFormats(): void
    {
        $this->assertSame('15000.50', PpicMasterService::parseMoney('15000.50'));
        $this->assertSame('500.00', PpicMasterService::parseMoney('500.00'));
        $this->assertSame('15000.50', PpicMasterService::parseMoney('15.000,50'));
        $this->assertSame('15000.50', PpicMasterService::parseMoney(15000.5));
        $this->assertNull(PpicMasterService::parseMoney('bukan angka'));
        $this->assertNull(PpicMasterService::parseMoney(''));
    }

    public function testCalculateLineSubtotalMatchesProSnapshotRounding(): void
    {
        $result = PpicMasterService::calculateLine('0.1234', '10.00', '100.0000');
        $this->assertSame('12.3400', $result['qty_required']);
        $this->assertSame('123.40', $result['subtotal']);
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

    public function testBomStatusLabelsAreExplicit(): void
    {
        $this->assertSame('Default Aktif', PpicMasterService::bomStatusLabel('ACTIVE'));
        $this->assertSame('Belum Jadi Default', PpicMasterService::bomStatusLabel('BELUM_DEFAULT'));
        $this->assertSame('Nonaktif', PpicMasterService::bomStatusLabel('INACTIVE'));
        $this->assertSame('BELUM_DEFAULT', PpicMasterService::bomStatusOf(['status' => 'BELUM_DEFAULT', 'is_active' => false]));
        $this->assertSame('INACTIVE', PpicMasterService::bomStatusOf(['status' => 'INACTIVE', 'is_active' => false]));
    }

    public function testBomEligibilityRequiresThreeLevelsAndActiveCosts(): void
    {
        $item = ['item_code' => 'RM-01', 'item_type' => 'RM', 'item_is_active' => true, 'active_standard_cost' => '1000.00'];
        $complete = ['item_is_active' => true, 'levels' => [
            ['level_no' => 1, 'items' => [$item]],
            ['level_no' => 2, 'items' => [$item]],
            ['level_no' => 3, 'items' => [$item]],
        ]];
        $this->assertSame([], PpicMasterService::bomEligibilityErrors($complete));

        $withoutL3 = $complete;
        $withoutL3['levels'][2]['items'] = [];
        $this->assertContains(
            'Master BOM belum memiliki bahan baku atau jasa utilitas untuk Level 3.',
            PpicMasterService::bomEligibilityErrors($withoutL3)
        );

        // Perlengkapan QC sah di Master BOM bila dasar pemakaiannya benar,
        // tetapi level tetap wajib punya bahan baku atau jasa.
        $qcItem = $complete;
        $qcItem['levels'][0]['items'][] = [
            'item_code' => 'QC-LBL-01', 'item_type' => 'QC_CONSUMABLE',
            'item_is_active' => true, 'active_standard_cost' => '500.00',
            'usage_basis' => 'PER_INSPECTION',
        ];
        $this->assertSame([], PpicMasterService::bomEligibilityErrors($qcItem));

        $qcOnly = $complete;
        $qcOnly['levels'][0]['items'] = [[
            'item_code' => 'QC-LBL-01', 'item_type' => 'QC_CONSUMABLE',
            'item_is_active' => true, 'active_standard_cost' => '500.00',
            'usage_basis' => 'PER_INSPECTION',
        ]];
        $this->assertContains(
            'Master BOM belum memiliki bahan baku atau jasa utilitas untuk Level 1.',
            PpicMasterService::bomEligibilityErrors($qcOnly)
        );

        $withoutCost = $complete;
        $withoutCost['levels'][0]['items'][0]['active_standard_cost'] = null;
        $this->assertContains(
            'Komponen BOM RM-01 belum memiliki harga standar aktif.',
            PpicMasterService::bomEligibilityErrors($withoutCost)
        );

        $inactiveProduct = $complete;
        $inactiveProduct['item_is_active'] = false;
        $this->assertContains(
            'Produk BOM sudah tidak aktif.',
            PpicMasterService::bomEligibilityErrors($inactiveProduct)
        );
    }
}
