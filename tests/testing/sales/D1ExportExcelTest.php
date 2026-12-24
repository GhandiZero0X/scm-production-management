<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Libraries\ExcelExportService;
use CodeIgniter\Config\Factories;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Testing\TestingSupport;

/**
 * Verifikasi migrasi Export CSV -> Export Excel (.xlsx) pada Domain D1 (Sales).
 */
final class D1ExportExcelTest extends TestingSupport
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        // Arahkan grup DB 'tests' ke koneksi PostgreSQL default saat FeatureTest berjalan
        $dbConfig        = new Database();
        $dbConfig->tests = $dbConfig->default;
        Factories::injectMock('config', 'Database', $dbConfig);
    }

    protected function tearDown(): void
    {
        Factories::reset('config');
        parent::tearDown();
    }

    /**
     * Ambil akun nyata berdasarkan role_code dari tabel users agar lolos filter RBAC & single-session.
     *
     * @return array<string, mixed>
     */
    private function buildSessionForRole(string $roleCode): array
    {
        $row = $this->db()->table('users u')
            ->select('u.id, u.username, u.full_name, u.active_session_token, r.code AS role_code')
            ->join('roles r', 'r.id = u.role_id', 'inner')
            ->where('r.code', $roleCode)
            ->where('u.is_active', true)
            ->orderBy('u.id', 'ASC')
            ->get(1)
            ->getRowArray();

        $this->assertNotEmpty($row, "User aktif dengan role_code '{$roleCode}' tidak ditemukan di database.");

        $now = time();

        return [
            'is_logged_in'     => true,
            'user_id'          => (int) $row['id'],
            'username'         => (string) $row['username'],
            'full_name'        => (string) ($row['full_name'] ?? $row['username']),
            'role_code'        => (string) $row['role_code'],
            'last_activity'    => $now,
            'login_started_at' => $now,
        ];
    }

    private function readXlsxFromBinary(string $binary): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $this->assertGreaterThan(4, strlen($binary), 'Body binary .xlsx tidak boleh kosong.');
        $this->assertSame("PK\x03\x04", substr($binary, 0, 4), 'File .xlsx harus dimulai langsung dengan header ZIP tanpa stray output/whitespace.');

        $tmpFile = tempnam(sys_get_temp_dir(), 'd1_xlsx_');
        $this->assertNotFalse($tmpFile);
        file_put_contents($tmpFile, $binary);

        try {
            return IOFactory::load($tmpFile);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testExcelExportServiceD1SecurityAndTypes(): void
    {
        $excel   = new ExcelExportService();
        $headers = [
            'No. SO',
            'Kode Customer',
            'Nama Customer',
            'Kode Item',
            'Qty',
            'Net Sales',
            'Laba Kotor',
            'Margin',
            'Ref Bayar',
        ];
        $rows = [
            [
                'SO-202604-0001',
                'CUST-001',
                '=HYPERLINK("http://evil")',
                'FG-KTG-ORI',
                '12.5000',
                '0.00',
                '-15000.50',
                '25.5%',
                'TRF-00123',
            ],
            [
                'SO-REJ-202604-0002',
                '+CUST-002',
                '-PT Bahaya',
                '@FG-TEST',
                '0',
                '1250000.00',
                '250000.00',
                "\t=1+1",
                "\r=2+2",
            ],
        ];

        $binary = $excel->generate('Laporan D1', $headers, $rows, [4, 5, 6]);
        $sheet  = $this->readXlsxFromBinary($binary)->getActiveSheet();

        // Formatting standar: bold header, freeze pane A2, auto-size width > 0
        $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
        $this->assertSame('A2', $sheet->getFreezePane());
        $this->assertGreaterThan(0, $sheet->getColumnDimension('A')->getWidth());

        // Kode dokumen & referensi wajib TYPE_STRING
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
        $this->assertSame('SO-202604-0001', $sheet->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
        $this->assertSame('CUST-001', $sheet->getCell('B2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('D2')->getDataType());
        $this->assertSame('FG-KTG-ORI', $sheet->getCell('D2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('I2')->getDataType());
        $this->assertSame('TRF-00123', $sheet->getCell('I2')->getValue());

        // Proteksi Excel Formula Injection (=, +, -, @, \t, \r)
        $this->assertSame("'=HYPERLINK(\"http://evil\")", $sheet->getCell('C2')->getValue());
        $this->assertSame("'+CUST-002", $sheet->getCell('B3')->getValue());
        $this->assertSame("'-PT Bahaya", $sheet->getCell('C3')->getValue());
        $this->assertSame("'@FG-TEST", $sheet->getCell('D3')->getValue());
        $this->assertSame("'\t=1+1", $sheet->getCell('H3')->getValue());
        $this->assertSame("'\n=2+2", $sheet->getCell('I3')->getValue());

        // Kolom numerik akurat: 0 tetap 0 (bukan '-'), angka negatif tetap numerik
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('E2')->getDataType());
        $this->assertEqualsWithDelta(12.5, (float) $sheet->getCell('E2')->getValue(), 0.0001);
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('F2')->getDataType());
        $this->assertSame(0.0, (float) $sheet->getCell('F2')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('G2')->getDataType());
        $this->assertEqualsWithDelta(-15000.50, (float) $sheet->getCell('G2')->getValue(), 0.001);
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('E3')->getDataType());
        $this->assertSame(0, (int) $sheet->getCell('E3')->getValue());
    }

    public function testD1ReportAndSalesOrderExportExcelEndpoints(): void
    {
        $session = $this->buildSessionForRole('admin_master');

        $endpoints = [
            'sales/orders/export-excel'        => ['No. SO', 'Daftar Sales Order'],
            'sales/orders/export-csv'          => ['No. SO', 'Daftar Sales Order'],
            'reports/sales/export-excel'       => ['No. SO', 'Laporan Penjualan'],
            'reports/so-status/export-excel'   => ['No. SO', 'Status Pemenuhan SO'],
            'reports/profit-loss/export-excel' => ['No. SO', 'Laporan Laba Rugi'],
        ];

        foreach ($endpoints as $uri => [$firstHeader, $sheetTitle]) {
            $result = $this->withSession($session)->get($uri);
            $result->assertStatus(200);

            $contentType = $result->response()->getHeaderLine('Content-Type');
            $disposition = $result->response()->getHeaderLine('Content-Disposition');

            $this->assertStringContainsString(ExcelExportService::MIME_XLSX, $contentType, "Content-Type salah pada {$uri}");
            $this->assertStringContainsString('attachment;', $disposition, "Content-Disposition salah pada {$uri}");
            $this->assertStringContainsString('.xlsx', $disposition, "Filename .xlsx wajib ada pada {$uri}");

            $spreadsheet = $this->readXlsxFromBinary((string) $result->response()->getBody());
            $sheet       = $spreadsheet->getActiveSheet();

            $this->assertSame($sheetTitle, $sheet->getTitle(), "Judul sheet tidak sesuai pada {$uri}");
            $this->assertSame($firstHeader, $sheet->getCell('A1')->getValue(), "Header A1 tidak sesuai pada {$uri}");
            $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
            $this->assertSame('A2', $sheet->getFreezePane());
        }

        // Pastikan audit log tercatat di master_log_activities dengan domain_code = D1, action = EXPORT, format = XLSX
        $log = $this->db()->table('master_log_activities')
            ->where('event_category', 'EXPORT')
            ->where('domain_code', 'D1')
            ->where('action', 'EXPORT')
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();

        $this->assertNotEmpty($log, 'Log audit EXPORT D1 harus tercatat di master_log_activities.');
        $payload = is_string($log['payload'] ?? null) ? json_decode($log['payload'], true) : ($log['payload'] ?? []);
        $this->assertSame('XLSX', $payload['format'] ?? null);
    }

    public function testD1PricingMasterExportExcelEndpoints(): void
    {
        $session = $this->buildSessionForRole('admin_master');

        $endpoints = [
            'master/selling-prices/export-excel'   => 'Margin Jual Standar',
            'master/reject-prices/export-excel'    => 'Harga Khusus Reject',
            'master/discount-schemes/export-excel' => 'Skema Diskon Bertingkat',
        ];

        foreach ($endpoints as $uri => $sheetTitle) {
            $result = $this->withSession($session)->get($uri);
            $status = $result->response()->getStatusCode();

            if ($status === 200) {
                $this->assertStringContainsString(
                    ExcelExportService::MIME_XLSX,
                    $result->response()->getHeaderLine('Content-Type'),
                    "Content-Type salah pada {$uri}"
                );
                $this->assertStringContainsString(
                    '.xlsx',
                    $result->response()->getHeaderLine('Content-Disposition'),
                    "Filename .xlsx wajib ada pada {$uri}"
                );
                $sheet = $this->readXlsxFromBinary((string) $result->response()->getBody())->getActiveSheet();
                $this->assertSame($sheetTitle, $sheet->getTitle());
                $this->assertSame('ID', $sheet->getCell('A1')->getValue());
                $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
                $this->assertSame('A2', $sheet->getFreezePane());
            } else {
                $this->assertSame(302, $status, "Status tak terduga ({$status}) pada {$uri}");
            }
        }
    }

    public function testD1ExportExcelRbacEnforcement(): void
    {
        // Role sales tidak boleh mengakses Laporan Laba Rugi Excel
        $salesSession = $this->buildSessionForRole('sales');
        $resPnl       = $this->withSession($salesSession)->get('reports/profit-loss/export-excel');
        $this->assertNotSame(200, $resPnl->response()->getStatusCode());

        // Role warehouse tidak boleh mengakses Export Sales Order Excel
        $whSession = $this->buildSessionForRole('warehouse');
        $resSo     = $this->withSession($whSession)->get('sales/orders/export-excel');
        $this->assertNotSame(200, $resSo->response()->getStatusCode());
    }

    public function testD1ViewsUseExportExcelLabelAndLinks(): void
    {
        $views = [
            APPPATH . 'Views/D1/sales_orders/index.php'  => 'sales/orders/export-excel',
            APPPATH . 'Views/D1/reports/sales.php'       => 'reports/sales/export-excel',
            APPPATH . 'Views/D1/reports/so_status.php'   => 'reports/so-status/export-excel',
            APPPATH . 'Views/D1/reports/profit_loss.php' => 'reports/profit-loss/export-excel',
        ];

        foreach ($views as $path => $expectedUrl) {
            $content = (string) file_get_contents($path);
            $this->assertStringContainsString($expectedUrl, $content, "Link {$expectedUrl} tidak ditemukan pada {$path}");
            $this->assertStringContainsString('Export Excel', $content, "Label Export Excel tidak ditemukan pada {$path}");
            $this->assertStringNotContainsString('Unduh CSV', $content, "Masih ada label Unduh CSV pada {$path}");
            $this->assertStringNotContainsString('export-csv', $content, "Masih ada link export-csv pada {$path}");
        }
    }
}
