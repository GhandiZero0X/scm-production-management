<?php

declare(strict_types=1);

namespace Tests\Unit\D3;

use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Support\D3ValidationHelper;
use App\Modules\D3\Support\FinancialVisibility;
use CodeIgniter\Test\CIUnitTestCase;

final class D3ValidationBoundaryTest extends CIUnitTestCase
{
    public function testDiscreteQuantityMustBeWholeNumber(): void
    {
        $this->assertSame('398.0000', D3ValidationHelper::decimal('398', 'qty', 'Qty', 4, false, false, 'PCS'));
        $this->expectException(DomainValidationException::class);
        D3ValidationHelper::decimal('398.5', 'qty', 'Qty', 4, false, false, 'PCS');
    }

    public function testExcessPrecisionIsRejectedNotTruncated(): void
    {
        foreach (['1.23456', '398.00001', '1e9', '100.004'] as $value) {
            try {
                D3ValidationHelper::decimal($value, 'qty', 'Qty', $value === '100.004' ? 2 : 4, false, false, 'PCS');
                $this->fail('Value should be rejected: ' . $value);
            } catch (DomainValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testContinuousQuantityKeepsFourDecimals(): void
    {
        $this->assertSame('1.2345', D3ValidationHelper::decimal('1,2345', 'qty', 'Qty', 4, false, false, 'KG'));
    }

    public function testOverflowAndNonFiniteAreRejected(): void
    {
        foreach (['999999999999.0000', INF, NAN] as $value) {
            try {
                D3ValidationHelper::decimal($value, 'qty', 'Qty');
                $this->fail('Value should be rejected');
            } catch (DomainValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPositiveIntRejectsLooseCasts(): void
    {
        $this->assertSame(12, D3ValidationHelper::positiveInt('12', 'id', 'ID'));
        foreach (['1abc', 1.9, true, '0', '-1', [1]] as $value) {
            try {
                D3ValidationHelper::positiveInt($value, 'id', 'ID');
                $this->fail('Value should be rejected');
            } catch (DomainValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testStrictBoolAndTextBounds(): void
    {
        $this->assertTrue(D3ValidationHelper::strictBool('TRUE', 'is_active', 'Status aktif'));
        $this->assertFalse(D3ValidationHelper::strictBool('0', 'is_active', 'Status aktif'));
        try {
            D3ValidationHelper::strictBool('yes', 'is_active', 'Status aktif');
            $this->fail('yes should be rejected');
        } catch (DomainValidationException) {
            $this->addToAssertionCount(1);
        }
        try {
            D3ValidationHelper::text(str_repeat('a', 101), 'operator_name', 'Nama operator', 100);
            $this->fail('Long operator name should be rejected');
        } catch (DomainValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testDateEnumSearchAndPaginationBounds(): void
    {
        $this->assertSame('2026-12-30', D3ValidationHelper::date('2026-12-30', 'date', 'Tanggal'));
        foreach ([
            static fn () => D3ValidationHelper::date('2026-02-30', 'date', 'Tanggal'),
            static fn () => D3ValidationHelper::enum('garbage', 'status', 'Status', ['active']),
            static fn () => D3ValidationHelper::search(str_repeat('a', 101)),
            static fn () => D3ValidationHelper::pagination('1abc', '20'),
            static fn () => D3ValidationHelper::pagination('1', '101'),
        ] as $call) {
            try {
                $call();
                $this->fail('Invalid filter should be rejected');
            } catch (DomainValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([2, 50], D3ValidationHelper::pagination('2', '50'));
    }

    public function testParseMoneyRejectsScientificAndExcessPrecision(): void
    {
        $this->assertSame('15000.50', PpicMasterService::parseMoney('15.000,50'));
        $this->assertNull(PpicMasterService::parseMoney('1e9'));
        $this->assertNull(PpicMasterService::parseMoney('100.999'));
        $this->assertNull(PpicMasterService::parseMoney(INF));
    }

    public function testFinancialInputKeysFindNestedSynonyms(): void
    {
        $keys = FinancialVisibility::financialInputKeys([
            'rm' => [['grand_total' => 1, 'amount' => 2]],
            'qty_output' => 10,
        ]);
        $this->assertContains('rm.grand_total', $keys);
        $this->assertContains('rm.amount', $keys);
    }

    public function testValidationMessagesExistInAllLanguages(): void
    {
        foreach (['default', 'id', 'en', 'ja'] as $locale) {
            $messages = require APPPATH . 'Language/' . $locale . '/Production.php';
            $this->assertArrayHasKey('validation', $messages, $locale);
            foreach (['required', 'number_precision', 'qty_discrete', 'text_max', 'date_invalid'] as $key) {
                $this->assertNotEmpty($messages['validation'][$key] ?? null, $locale . '.' . $key);
            }
        }
    }
}
