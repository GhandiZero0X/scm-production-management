<?php

use App\Modules\D4\Models\QcParameterModel;
use CodeIgniter\Test\CIUnitTestCase;

final class QcParameterEvaluationTest extends CIUnitTestCase
{
    private QcParameterModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $ref         = new ReflectionClass(QcParameterModel::class);
        $this->model = $ref->newInstanceWithoutConstructor();
    }

    public function testBooleanStatusEvaluation(): void
    {
        $param = [
            'name'       => 'Kerapatan Segel',
            'data_type'  => 'BOOLEAN_STATUS',
            'pass_label' => 'Lulus',
            'fail_label' => 'Bocor',
        ];

        $pass = $this->model->evaluateParameterValue($param, 'Lulus');
        $this->assertTrue($pass['passed']);
        $this->assertNull($pass['measured_value']);
        $this->assertSame('Lulus', $pass['result_label']);
        $this->assertNull($pass['error']);

        $fail = $this->model->evaluateParameterValue($param, 'Bocor');
        $this->assertFalse($fail['passed']);
        $this->assertSame('Bocor', $fail['result_label']);
        $this->assertNull($fail['error']);

        $invalid = $this->model->evaluateParameterValue($param, 'Invalid');
        $this->assertFalse($invalid['passed']);
        $this->assertNotNull($invalid['error']);
    }

    public function testNumericRangeEvaluation(): void
    {
        $param = [
            'name'       => 'Suhu Minyak Penggorengan',
            'data_type'  => 'NUMERIC_RANGE',
            'min_value'  => 160.00,
            'max_value'  => 180.00,
            'pass_label' => 'Memenuhi Standar',
            'fail_label' => 'Di Luar Standar',
        ];

        $pass = $this->model->evaluateParameterValue($param, '172.5');
        $this->assertTrue($pass['passed']);
        $this->assertSame('172.50', $pass['measured_value']);
        $this->assertSame('Memenuhi Standar', $pass['result_label']);

        $failHigh = $this->model->evaluateParameterValue($param, '184.50');
        $this->assertFalse($failHigh['passed']);
        $this->assertSame('Di Luar Standar', $failHigh['result_label']);

        $failLow = $this->model->evaluateParameterValue($param, '159.99');
        $this->assertFalse($failLow['passed']);
        $this->assertSame('Di Luar Standar', $failLow['result_label']);
    }

    public function testNumericMaxAndMinEvaluation(): void
    {
        $maxParam = [
            'name'       => 'Kadar Air Keripik (%)',
            'data_type'  => 'NUMERIC_MAX',
            'min_value'  => null,
            'max_value'  => 2.00,
            'pass_label' => 'Memenuhi Standar',
            'fail_label' => 'Di Atas Standar',
        ];

        $this->assertTrue($this->model->evaluateParameterValue($maxParam, '2.00')['passed']);
        $this->assertFalse($this->model->evaluateParameterValue($maxParam, '2.01')['passed']);

        $minParam = [
            'name'       => 'Berat per Pak (gram)',
            'data_type'  => 'NUMERIC_MIN',
            'min_value'  => 100.00,
            'max_value'  => null,
            'pass_label' => 'Memenuhi Standar',
            'fail_label' => 'Di Bawah Standar',
        ];

        $this->assertTrue($this->model->evaluateParameterValue($minParam, '100.00')['passed']);
        $this->assertFalse($this->model->evaluateParameterValue($minParam, '96.50')['passed']);

        $negative = $this->model->evaluateParameterValue($minParam, '-5');
        $this->assertFalse($negative['passed']);
        $this->assertNotNull($negative['error']);
    }
}
