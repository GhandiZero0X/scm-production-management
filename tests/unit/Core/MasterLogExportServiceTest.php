<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Libraries\ExcelExportService;
use CodeIgniter\Test\CIUnitTestCase;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\MasterLogExportRepositoryInterface;
use Modules\Core\Services\MasterLogExportService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Tests\Support\D2\InMemoryAuditLogService;

final class MasterLogExportServiceTest extends CIUnitTestCase
{
    private const CLOCK_NOW = '2026-12-18 09:15:30+07:00';

    /**
     * @param list<array<string, mixed>> $rows
     * @param callable(string): string|null $pdfRenderer
     */
    private function makeService(
        array $rows,
        ?InMemoryAuditLogService &$audit = null,
        ?int $overrideTotal = null,
        ?callable $pdfRenderer = null
    ): MasterLogExportService {
        $audit = new InMemoryAuditLogService();
        $repo  = new class ($rows, $overrideTotal) implements MasterLogExportRepositoryInterface {
            /**
             * @var list<array<string, mixed>>
             */
            public array $lastFilters = [];
            public int $lastLimit = 0;

            /**
             * @param list<array<string, mixed>> $rows
             */
            public function __construct(
                private array $rows,
                private ?int $overrideTotal = null
            ) {}

            public function fetchForExport(array $filters, int $limit): array
            {
                $this->lastFilters = $filters;
                $this->lastLimit   = $limit;
                $total             = $this->overrideTotal ?? count($this->rows);

                if ($total === 0 || $total > $limit) {
                    return [
                        'items' => [],
                        'total' => $total,
                    ];
                }

                return [
                    'items' => array_slice($this->rows, 0, $limit),
                    'total' => $total,
                ];
            }
        };

        return new MasterLogExportService($repo, $audit, self::CLOCK_NOW, null, $pdfRenderer);
    }

    /**
     * @return array<string, mixed>
     */
    private function actor(string $roleCode = 'admin_master'): array
    {
        return [
            'user_id'        => 1,
            'actor_username' => 'admin_jfn',
            'full_name'      => 'Andi Pratama',
            'role_code'      => $roleCode,
            'role_name'      => 'Admin Master Data',
            'ip_address'     => '10.10.1.5',
            'user_agent'     => 'Mozilla/5.0 PHPUnit',
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function sampleRow(array $overrides = []): array
    {
        return array_merge([
            'id'              => 101,
            'created_at'      => '2026-12-18T08:30:05+07:00',
            'user_id'         => 5,
            'actor_username'  => 'prod_jfn',
            'actor_full_name' => 'Budi Produksi',
            'role_code'       => 'production',
            'role_name'       => 'Production Staff',
            'domain_code'     => 'D3',
            'event_category'  => 'TRANSACTION',
            'action'          => 'RECORD_LEFTOVER',
            'status'          => 'SUCCESS',
            'entity_type'     => 'work_orders',
            'entity_id'       => 42,
            'document_number' => 'WO-202612-0001-L1',
            'entity_label'    => 'WO-202612-0001-L1',
            'parent_spbb_id'  => 77,
            'old_values'      => ['qty_leftover' => '0.0000'],
            'new_values'      => ['qty_leftover' => '2.0000', 'qty_consumed' => '253.0000'],
            'payload'         => ['warehouse' => 'WH-PROD', 'batch' => 'BTH-RM-202612-001'],
            'ip_address'      => '192.168.1.22',
            'user_agent'      => 'Chrome/130.0',
            'source'          => 'app',
        ], $overrides);
    }

    public function testExcelExportIncludesAll21AuditColumnsAndWibTimestamp(): void
    {
        $rowNulls = $this->sampleRow([
            'id'              => 102,
            'parent_spbb_id'  => null,
            'old_values'      => null,
            'new_values'      => null,
            'payload'         => [],
            'document_number' => null,
        ]);

        $service = $this->makeService([$this->sampleRow(), $rowNulls], $audit);
        $result  = $service->exportExcel(['domain_code' => 'D3'], $this->actor('manager_sales'));

        $this->assertSame('master_log_activity_20261218_091530.xlsx', $result['filename']);
        $this->assertSame(ExcelExportService::MIME_XLSX, $result['mime']);
        $this->assertSame(2, $result['row_count']);
        $this->assertSame('XLSX', $result['format']);
        $this->assertStringStartsWith("PK\x03\x04", $result['content']);

        $rows = $this->xlsxRows($result['content']);
        $this->assertCount(3, $rows);

        $headers = array_map(static fn ($v): string => (string) ($v ?? ''), $rows[0]);
        $this->assertSame([
            'ID',
            'Waktu',
            'User ID',
            'Username',
            'Nama Pelaku',
            'Peran',
            'Domain',
            'Kategori',
            'Aksi',
            'Status',
            'Entitas',
            'Entity ID',
            'No. Dokumen',
            'Label Objek',
            'Parent SPBB ID',
            'Nilai Sebelum',
            'Nilai Sesudah',
            'Detail Konteks',
            'IP Address',
            'User Agent',
            'Sumber',
        ], $headers);
        $this->assertCount(21, $headers);

        $firstData = $rows[1];
        $this->assertSame(101, $firstData[0]);
        $this->assertSame('2026-12-18 08:30:05 +07:00', $firstData[1]);
        $this->assertSame(5, $firstData[2]);
        $this->assertSame('prod_jfn', $firstData[3]);
        $this->assertSame('Budi Produksi', $firstData[4]);
        $this->assertSame('production', $firstData[5]);
        $this->assertSame('D3', $firstData[6]);
        $this->assertSame('TRANSACTION', $firstData[7]);
        $this->assertSame('RECORD_LEFTOVER', $firstData[8]);
        $this->assertSame('SUCCESS', $firstData[9]);
        $this->assertSame('work_orders', $firstData[10]);
        $this->assertSame(42, $firstData[11]);
        $this->assertSame('WO-202612-0001-L1', $firstData[12]);
        $this->assertSame('WO-202612-0001-L1', $firstData[13]);
        $this->assertSame(77, $firstData[14]);
        $this->assertSame('{"qty_leftover":"0.0000"}', $firstData[15]);
        $this->assertSame('{"qty_leftover":"2.0000","qty_consumed":"253.0000"}', $firstData[16]);
        $this->assertSame('{"warehouse":"WH-PROD","batch":"BTH-RM-202612-001"}', $firstData[17]);
        $this->assertSame('192.168.1.22', $firstData[18]);
        $this->assertSame('Chrome/130.0', $firstData[19]);
        $this->assertSame('app', $firstData[20]);

        $secondData = $rows[2];
        $this->assertSame('', (string) ($secondData[14] ?? '')); // parent_spbb_id null
        $this->assertSame('', (string) ($secondData[15] ?? '')); // old_values null
        $this->assertSame('', (string) ($secondData[16] ?? '')); // new_values null
        $this->assertSame('', (string) ($secondData[17] ?? '')); // payload empty
    }

    public function testExcelSanitizesFormulaInjectionValues(): void
    {
        $this->assertSame("'=SUM(A1)", MasterLogExportService::sanitizeCsvCell('=SUM(A1)'));
        $this->assertSame("'+cmd", MasterLogExportService::sanitizeCsvCell('+cmd'));
        $this->assertSame("'-1+1", MasterLogExportService::sanitizeCsvCell('-1+1'));
        $this->assertSame("'@evil", MasterLogExportService::sanitizeCsvCell('@evil'));
        $this->assertSame("'\tTAB", MasterLogExportService::sanitizeCsvCell("\tTAB"));
        $this->assertSame("'\rCR", MasterLogExportService::sanitizeCsvCell("\rCR"));
        $this->assertSame('SAFE_VALUE', MasterLogExportService::sanitizeCsvCell('SAFE_VALUE'));

        $evilRow = $this->sampleRow([
            'entity_label'   => '=SUM(A1)',
            'actor_username' => '+cmd',
            'user_agent'     => '-1+1',
            'ip_address'     => '@evil',
        ]);

        $service = $this->makeService([$evilRow], $audit);
        $result  = $service->exportExcel([], $this->actor());
        $text    = $this->xlsxToText($result['content']);

        $this->assertStringContainsString("'=SUM(A1)", $text);
        $this->assertStringContainsString("'+cmd", $text);
        $this->assertStringContainsString("'-1+1", $text);
        $this->assertStringContainsString("'@evil", $text);
    }

    public function testRedactsSensitiveCredentialsInOldNewValuesAndPayload(): void
    {
        $sensitiveRow = $this->sampleRow([
            'old_values' => [
                'full_name'     => 'Lama',
                'password_hash' => '$2y$10$OldSecretHash123',
                'pin_hash'      => '$2y$10$OldPinHash456',
            ],
            'new_values' => [
                'full_name'             => 'Baru',
                'password'              => 'PlaintextPass999',
                'pin'                   => '123456',
                'totp_secret'           => 'JBSWY3DPEHPK3PXP',
                'totp_secret_encrypted' => 'enc:v1:SecretTotpValue',
                'nested'                => [
                    'otp'           => '654321',
                    'otp_hash'      => 'OtpHashSecret',
                    'recovery_code' => 'RCV-SECRET-1',
                    'code_hash'     => 'CodeHashSecret',
                    'token'         => 'BearerSecretToken',
                    'safe_note'     => 'tetap tampil',
                ],
            ],
            'payload' => [
                'method'        => 'TOTP',
                'password_hash' => 'LeakInPayloadHash',
                'token'         => 'LeakTokenPayload',
            ],
        ]);

        $service     = $this->makeService([$sensitiveRow], $audit);
        $excelResult = $service->exportExcel([], $this->actor());
        $excelText   = $this->xlsxToText($excelResult['content']);
        $pdfResult   = $service->exportPdf([], $this->actor());

        $forbiddenStrings = [
            'OldSecretHash123',
            'OldPinHash456',
            'PlaintextPass999',
            '123456',
            'JBSWY3DPEHPK3PXP',
            'enc:v1:SecretTotpValue',
            '654321',
            'OtpHashSecret',
            'RCV-SECRET-1',
            'CodeHashSecret',
            'BearerSecretToken',
            'LeakInPayloadHash',
            'LeakTokenPayload',
        ];

        foreach ($forbiddenStrings as $secret) {
            $this->assertStringNotContainsString($secret, $excelText);
            $this->assertStringNotContainsString($secret, (string) $pdfResult['html_preview']);
        }

        $this->assertStringContainsString('tetap tampil', $excelText);
        $this->assertStringContainsString('TOTP', $excelText);
        $this->assertStringContainsString('Baru', (string) $pdfResult['html_preview']);
    }

    public function testPdfExportReturnsValidPdfBinaryWithMetadataAndSummary(): void
    {
        $service = $this->makeService([$this->sampleRow()], $audit);
        $result  = $service->exportPdf([
            'start_date'     => '2026-12-01',
            'end_date'       => '2026-12-18',
            'domain_code'    => 'D3',
            'event_category' => 'TRANSACTION',
            'status'         => 'SUCCESS',
            'search'         => 'WO-202612',
        ], $this->actor('manajemen'));

        $this->assertSame('master_log_activity_20261218_091530.pdf', $result['filename']);
        $this->assertSame('application/pdf', $result['mime']);
        $this->assertSame(1, $result['row_count']);
        $this->assertStringStartsWith('%PDF-', $result['content']);

        $html = (string) $result['html_preview'];
        $this->assertStringContainsString('PT Jatim Food Nusantara — Laporan Master Log Activity', $html);
        $this->assertStringContainsString('Dari Tgl: 2026-12-01', $html);
        $this->assertStringContainsString('Sampai Tgl: 2026-12-18', $html);
        $this->assertStringContainsString('Domain: D3', $html);
        $this->assertStringContainsString('Andi Pratama', $html);
        $this->assertStringContainsString('18/12/2026 09:15 WIB', $html);
        $this->assertStringContainsString('WO-202612-0001-L1', $html);
        $this->assertStringContainsString('qty_leftover: 0.0000 -&gt; 2.0000', $html);
        $this->assertStringContainsString('Gudang: WH-PROD', $html);
    }

    public function testFormatPdfSummaryCreatesReadableChangeAndContextText(): void
    {
        $summary = MasterLogExportService::formatPdfSummary(
            ['status' => 'Draft', 'password_hash' => 'secret'],
            ['status' => 'Approved', 'pin_hash' => 'secret'],
            ['method' => 'EMAIL_OTP', 'format' => 'PDF', 'reason' => 'Verifikasi selesai', 'warehouse' => 'WH-FG', 'token' => 'secret']
        );

        $this->assertStringContainsString('Perubahan: status: Draft -> Approved', $summary);
        $this->assertStringContainsString('Konteks: Metode: EMAIL_OTP | Format: PDF | Alasan: Verifikasi selesai | Gudang: WH-FG', $summary);
        $this->assertStringNotContainsString('secret', $summary);
        $this->assertSame('-', MasterLogExportService::formatPdfSummary(null, null, null));
    }

    public function testRejectsReversedDateRangeWithVal125(): void
    {
        $service = $this->makeService([$this->sampleRow()], $audit);

        try {
            $service->exportExcel(['start_date' => '2026-12-20', 'end_date' => '2026-12-01'], $this->actor());
            $this->fail('Expected DomainValidationException VAL-125.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-125', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.', $e->getMessage());
        }
    }

    public function testRejectsEmptyDatasetWithVal126(): void
    {
        $service = $this->makeService([], $audit, 0);

        try {
            $service->exportPdf([], $this->actor());
            $this->fail('Expected DomainValidationException VAL-126.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-126', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }
    }

    public function testRejectsOverLimitRowsWithVal127(): void
    {
        $xlsxService = $this->makeService([$this->sampleRow()], $audit, 10001);
        try {
            $xlsxService->exportExcel([], $this->actor());
            $this->fail('Expected VAL-127 for XLSX > 10.000 rows.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-127', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        $pdfService = $this->makeService([$this->sampleRow()], $audit, 1001);
        try {
            $pdfService->exportPdf([], $this->actor());
            $this->fail('Expected VAL-127 for PDF > 1.000 rows.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-127', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }
    }

    public function testRejectsUnauthorizedRolesWith403Val123AndLogsAccessDenied(): void
    {
        $blockedRoles = ['sales', 'warehouse', 'production', 'ppic_manager', 'qc_inspector', 'logistics'];

        foreach ($blockedRoles as $role) {
            $service = $this->makeService([$this->sampleRow()], $audit);

            try {
                $service->exportExcel([], $this->actor($role));
                $this->fail("Expected 403 VAL-123 for role {$role}");
            } catch (DomainValidationException $e) {
                $this->assertSame(403, $e->getHttpStatus());
                $this->assertSame('VAL-123', $e->getErrorCode());
            }

            $this->assertCount(1, $audit->records);
            $this->assertSame('SECURITY', $audit->records[0]['event_category']);
            $this->assertSame('ACCESS_DENIED', $audit->records[0]['action']);
            $this->assertSame('FAILED', $audit->records[0]['status']);
        }
    }

    public function testRejectsUnsupportedFormatWithVal124AndLogsAccessDenied(): void
    {
        foreach (['csv', 'xml'] as $badFormat) {
            $service = $this->makeService([$this->sampleRow()], $audit);

            try {
                $service->export($badFormat, [], $this->actor());
                $this->fail('Expected 403 VAL-124 for unsupported format: ' . $badFormat);
            } catch (DomainValidationException $e) {
                $this->assertSame(403, $e->getHttpStatus());
                $this->assertSame('VAL-124', $e->getErrorCode());
            }

            $this->assertCount(1, $audit->records);
            $this->assertSame('SECURITY', $audit->records[0]['event_category']);
            $this->assertSame('ACCESS_DENIED', $audit->records[0]['action']);
            $this->assertSame('FAILED', $audit->records[0]['status']);
        }
    }

    public function testHandlesPdfRenderFailureSafelyWithVal129(): void
    {
        $service = $this->makeService(
            [$this->sampleRow()],
            $audit,
            null,
            static function (string $html): string {
                throw new RuntimeException('Internal Dompdf memory crash trace');
            }
        );

        try {
            $service->exportPdf([], $this->actor());
            $this->fail('Expected VAL-129 on PDF render failure.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-129', $e->getErrorCode());
            $this->assertSame(500, $e->getHttpStatus());
            $this->assertSame('Gagal membuat berkas ekspor. Silakan coba kembali.', $e->getMessage());
            $this->assertStringNotContainsString('Dompdf', $e->getMessage());
        }
    }

    public function testRecordsExportAuditLogOnSuccessfulExcelAndPdfExports(): void
    {
        $service = $this->makeService([$this->sampleRow()], $audit);
        $filters = ['domain_code' => 'D3', 'status' => 'SUCCESS'];

        $service->exportExcel($filters, $this->actor('admin_master'));
        $service->exportPdf($filters, $this->actor('manager_sales'));

        $this->assertCount(2, $audit->records);

        foreach (['XLSX', 'PDF'] as $idx => $expectedFormat) {
            $log = $audit->records[$idx];
            $this->assertSame('EXPORT', $log['event_category']);
            $this->assertSame('SYS', $log['domain_code']);
            $this->assertSame('EXPORT', $log['action']);
            $this->assertSame('SUCCESS', $log['status']);
            $this->assertSame('report_export', $log['entity_type']);
            $this->assertSame('Master Log Activity', $log['entity_label']);
            $this->assertSame($expectedFormat, $log['payload']['format'] ?? null);
            $this->assertSame($filters, $log['payload']['filters'] ?? null);
            $this->assertSame(1, $log['payload']['row_count'] ?? null);
        }
    }

    /**
     * @return list<list<mixed>>
     */
    private function xlsxRows(string $binary): array
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'log-xlsx-');
        $this->assertIsString($tmpFile);
        try {
            file_put_contents($tmpFile, $binary);
            $sheet = IOFactory::load($tmpFile)->getActiveSheet();

            return $sheet->toArray(null, true, false, false);
        } finally {
            @unlink($tmpFile);
        }
    }

    private function xlsxToText(string $binary): string
    {
        $lines = [];
        foreach ($this->xlsxRows($binary) as $row) {
            $lines[] = implode(' | ', array_map(static fn ($v): string => (string) ($v ?? ''), $row));
        }

        return implode("\n", $lines);
    }
}
