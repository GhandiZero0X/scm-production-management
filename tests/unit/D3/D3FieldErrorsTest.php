<?php

declare(strict_types=1);

namespace Tests\Unit\D3;

use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\WorkOrderService;
use App\Modules\D3\Support\D3FieldErrors;
use CodeIgniter\Test\CIUnitTestCase;
use ReflectionMethod;
use ReflectionClass;

final class D3FieldErrorsTest extends CIUnitTestCase
{
    public function testOneMessagePerFieldAndGeneralIsNotDuplicated(): void
    {
        $exception = DomainValidationException::unprocessable('VAL-002', 'Data tidak valid.', [
            'rm[12][qty_consumed]' => ['Maks. 88 KG.', 'Pesan kedua untuk field yang sama.'],
            'qty_output'           => ['Hasil produksi tidak boleh negatif.'],
            'validation'           => ['Maks. 88 KG.', 'SPBB Awal belum diposting.'],
        ]);

        ['fields' => $fields, 'general' => $general] = D3FieldErrors::fromException($exception);

        $this->assertSame([
            'rm[12][qty_consumed]' => 'Maks. 88 KG.',
            'qty_output'           => 'Hasil produksi tidak boleh negatif.',
        ], $fields);
        $this->assertSame(['SPBB Awal belum diposting.'], $general);
    }

    public function testGeneralOnlyErrorStaysUnderValidationForApi(): void
    {
        $exception = DomainValidationException::unprocessable('VAL-002', 'WO belum bisa dieksekusi.', [
            'validation' => ['SPBB Awal belum diposting.', 'SPBB Awal belum diposting.'],
        ]);

        $this->assertSame(
            ['validation' => ['SPBB Awal belum diposting.']],
            D3FieldErrors::forApi($exception)
        );
    }

    public function testApiShapeUsesExactInputNames(): void
    {
        $exception = DomainValidationException::unprocessable('VAL-002', 'Data tidak valid.', [
            'items[2][1][qty_per_unit]' => ['Takaran harus lebih dari 0.'],
        ]);

        $this->assertSame(
            ['items[2][1][qty_per_unit]' => ['Takaran harus lebih dari 0.']],
            D3FieldErrors::forApi($exception)
        );
    }

    public function testWoFieldMapsToItsTab(): void
    {
        $this->assertSame('bahan', D3FieldErrors::woTabForField('rm[12][qty_consumed]'));
        $this->assertSame('bahan', D3FieldErrors::woTabForField('rm[12][variance_reason]'));
        $this->assertSame('utilitas', D3FieldErrors::woTabForField('jasa[7][meter_end]'));
        $this->assertSame('pelaksanaan', D3FieldErrors::woTabForField('qty_output'));
        $this->assertSame('pelaksanaan', D3FieldErrors::woTabForField('execution_notes'));
        $this->assertSame('pelaksanaan', D3FieldErrors::woTabForField('completed_at'));
        $this->assertNull(D3FieldErrors::woTabForField('hpp'));
        $this->assertSame(
            ['bahan' => 2, 'utilitas' => 1],
            D3FieldErrors::woTabCounts([
                'rm[1][qty_consumed]'    => 'x',
                'rm[2][variance_reason]' => 'x',
                'jasa[3][meter_start]'   => 'x',
            ])
        );
    }

    public function testBomFieldMapsToItsWizardStep(): void
    {
        $this->assertSame(0, D3FieldErrors::bomStepForField('item_fg_id'));
        $this->assertSame(0, D3FieldErrors::bomStepForField('batch_qty'));
        $this->assertSame(1, D3FieldErrors::bomStepForField('items[1][0][item_id]'));
        $this->assertSame(2, D3FieldErrors::bomStepForField('qc_items[2][0][qty_standard]'));
        $this->assertSame(3, D3FieldErrors::bomStepForField('items[3]'));
        $this->assertNull(D3FieldErrors::bomStepForField('items[9][0][item_id]'));
        $this->assertSame(
            [0 => 1, 2 => 2],
            D3FieldErrors::bomStepCounts([
                'batch_qty'                    => 'x',
                'items[2][0][qty_per_unit]'    => 'x',
                'qc_items[2][1][usage_basis]'  => 'x',
            ])
        );
    }

    public function testBomValidationExceptionKeepsFieldKeys(): void
    {
        $service = (new ReflectionClass(PpicMasterService::class))->newInstanceWithoutConstructor();
        $method  = new ReflectionMethod(PpicMasterService::class, 'validationException');
        $method->setAccessible(true);

        /** @var DomainValidationException $exception */
        $exception = $method->invoke($service, [
            'items[2][1][reserve_pct]' => 'Persen cadangan harus antara 0 sampai 100.',
            'batch_qty'                => 'Qty Batch wajib bilangan bulat.',
            'Error umum tanpa field.',
        ]);

        $this->assertSame([
            'items[2][1][reserve_pct]' => ['Persen cadangan harus antara 0 sampai 100.'],
            'batch_qty'                => ['Qty Batch wajib bilangan bulat.'],
            'validation'               => ['Error umum tanpa field.'],
        ], $exception->getErrors());
    }

    public function testWoRowKeyFollowsSubmittedRow(): void
    {
        $service = (new ReflectionClass(WorkOrderService::class))->newInstanceWithoutConstructor();
        $method  = new ReflectionMethod(WorkOrderService::class, 'snapshotRowInput');
        $method->setAccessible(true);

        // Form web: kunci snapshot id.
        [$row, $key] = $method->invoke($service, [12 => ['qty_consumed' => '5']], 12, 99);
        $this->assertSame(['qty_consumed' => '5'], $row);
        $this->assertSame(12, $key);

        // API list per item_id: kunci error mengikuti indeks list yang dikirim.
        [$row, $key] = $method->invoke($service, [
            ['item_id' => 55, 'qty_consumed' => '1'],
            ['item_id' => 99, 'qty_consumed' => '2'],
        ], 12, 99);
        $this->assertSame('2', $row['qty_consumed']);
        $this->assertSame(1, $key);
    }
}
