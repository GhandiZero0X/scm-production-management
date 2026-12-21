<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D2\StockLedgerQueryServiceInterface;
use App\Contracts\D2\WarehouseQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use DateTimeImmutable;
use DateTimeZone;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/**
 * Layanan Export CSV & PDF Domain D2 (UC-29, FR-SYS-07*, FR-D2-14*, NFR-SEC-09*, VAL-123..VAL-129).
 */
class WarehouseExportService
{
    public const TYPE_STOCK_CARD     = 'stock_card';
    public const TYPE_STOCK_BALANCES = 'stock_balances';
    public const TYPE_EXPIRY_MONITOR = 'expiry_monitor';
    public const TYPE_WAREHOUSES     = 'warehouses';
    public const TYPE_SPBB           = 'spbb';

    public const FORMAT_CSV = 'CSV';
    public const FORMAT_PDF = 'PDF';

    public const SCOPE_SINGLE_SPBB     = 'SINGLE_SPBB';
    public const SCOPE_RECAP_BY_PRO    = 'RECAP_BY_PRO';
    public const SCOPE_PER_SPBB_BY_PRO = 'PER_SPBB_BY_PRO';

    public const MAX_CSV_ROWS = 10000;
    public const MAX_PDF_ROWS = 1000;

    /**
     * Matriks RBAC ekspor Domain D2 sesuai SRS v11 Tabel 2.4.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const ROLE_FORMAT_MATRIX = [
        'warehouse' => [
            self::TYPE_STOCK_CARD     => [self::FORMAT_CSV, self::FORMAT_PDF],
            self::TYPE_STOCK_BALANCES => [self::FORMAT_CSV, self::FORMAT_PDF],
            self::TYPE_EXPIRY_MONITOR => [self::FORMAT_CSV, self::FORMAT_PDF],
            self::TYPE_WAREHOUSES     => [self::FORMAT_CSV, self::FORMAT_PDF],
            self::TYPE_SPBB           => [self::FORMAT_PDF],
        ],
        'ppic_manager' => [
            self::TYPE_STOCK_CARD     => [self::FORMAT_CSV, self::FORMAT_PDF],
            self::TYPE_STOCK_BALANCES => [self::FORMAT_CSV, self::FORMAT_PDF],
            self::TYPE_EXPIRY_MONITOR => [self::FORMAT_CSV, self::FORMAT_PDF],
            self::TYPE_WAREHOUSES     => [self::FORMAT_CSV, self::FORMAT_PDF],
        ],
        'production' => [
            self::TYPE_STOCK_CARD => [self::FORMAT_CSV, self::FORMAT_PDF],
        ],
        'admin_master' => [
            self::TYPE_WAREHOUSES => [self::FORMAT_CSV],
        ],
    ];

    /**
     * @var array<string, string>
     */
    private const FILENAME_PREFIXES = [
        self::TYPE_STOCK_CARD     => 'kartu_stok',
        self::TYPE_STOCK_BALANCES => 'saldo_stok',
        self::TYPE_EXPIRY_MONITOR => 'monitoring_umur_stok',
        self::TYPE_WAREHOUSES     => 'master_warehouse_location',
        self::TYPE_SPBB           => 'spbb',
    ];

    /**
     * @var array<string, string>
     */
    private const EXPORT_TITLES = [
        self::TYPE_STOCK_CARD     => 'Kartu Stok & Riwayat Mutasi',
        self::TYPE_STOCK_BALANCES => 'Rekap Saldo Stok Real-Time',
        self::TYPE_EXPIRY_MONITOR => 'Monitoring Umur Bahan Baku (Near-Expiry / Expired)',
        self::TYPE_WAREHOUSES     => 'Master Warehouse & Location',
        self::TYPE_SPBB           => 'Surat Pengeluaran Bahan Baku (SPBB)',
    ];

    private StockLedgerQueryServiceInterface $ledgerQuery;
    private StockBalanceQueryServiceInterface $balanceQuery;
    private WarehouseDashboardService $dashboardService;
    private WarehouseQueryServiceInterface $warehouseQuery;
    private SpbbPostingService $spbbPostingService;
    private AuditLogServiceInterface $auditLog;
    private ?string $clockNow;
    private ?string $logoPath;
    private ?BatchBalanceRecapService $batchRecapService;

    public function __construct(
        ?StockLedgerQueryServiceInterface $ledgerQuery = null,
        ?StockBalanceQueryServiceInterface $balanceQuery = null,
        ?WarehouseDashboardService $dashboardService = null,
        ?WarehouseQueryServiceInterface $warehouseQuery = null,
        ?SpbbPostingService $spbbPostingService = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?string $clockNow = null,
        ?string $logoPath = null,
        ?BatchBalanceRecapService $batchRecapService = null
    ) {
        $this->ledgerQuery        = $ledgerQuery ?? new StockLedgerQueryService();
        $this->balanceQuery       = $balanceQuery ?? new StockBalanceQueryService();
        $this->dashboardService   = $dashboardService ?? new WarehouseDashboardService();
        $this->warehouseQuery     = $warehouseQuery ?? new WarehouseQueryService();
        $this->spbbPostingService = $spbbPostingService ?? new SpbbPostingService();
        $this->auditLog           = $auditLog ?? new AuditLogService();
        $this->clockNow           = $clockNow;
        $this->logoPath           = $logoPath;
        $this->batchRecapService  = $batchRecapService;
    }

    /**
     * Mengekspor data/dokumen Domain D2 ke CSV atau PDF sesuai RBAC Tabel 2.4 & validasi VAL-123..129.
     *
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $actor
     *
     * @return array{
     *   filename: string,
     *   mime_type: string,
     *   content: string,
     *   format: string,
     *   export_type: string,
     *   scope: ?string,
     *   row_count: int,
     *   html_preview: ?string,
     *   printed_at: string
     * }
     */
    public function export(string $type, string $format, array $filters, array $actor): array
    {
        $userId        = (int) ($actor['user_id'] ?? 0);
        $roleCode      = trim((string) ($actor['role_code'] ?? ''));
        $actorUsername = trim((string) ($actor['actor_username'] ?? $actor['username'] ?? ''));
        $downloader    = trim((string) ($actor['full_name'] ?? $actorUsername));
        if ($downloader === '') {
            $downloader = 'Pengguna Sistem';
        }

        if ($userId <= 0 || $roleCode === '') {
            throw DomainValidationException::unauthorized(
                'VAL-009',
                'Sesi berakhir karena tidak aktif. Silakan login kembali.'
            );
        }

        $normalizedType   = strtolower(trim($type));
        $normalizedFormat = strtoupper(trim($format));
        $scope            = $this->resolveSpbbScope($normalizedType, $filters);
        $cleanFilters     = $this->extractActiveFilters($normalizedType, $filters, $scope);

        // 1. Validasi tipe ekspor & RBAC server-side (VAL-123 & VAL-124)
        $this->assertRbacAndFormat($normalizedType, $normalizedFormat, $scope, $cleanFilters, $actor);

        // 2. Validasi rentang tanggal (VAL-125)
        try {
            $this->assertValidDateRange($filters);
        } catch (DomainValidationException $e) {
            $this->recordAudit(
                'EXPORT',
                'FAILED',
                $normalizedType,
                $normalizedFormat,
                $scope,
                null,
                null,
                $cleanFilters,
                $actor,
                $e->getErrorCode(),
                $e->getMessage()
            );

            throw $e;
        }

        $maxRows = $normalizedFormat === self::FORMAT_CSV ? self::MAX_CSV_ROWS : self::MAX_PDF_ROWS;
        $nowWib  = $this->nowWib();
        $printedAt = $nowWib->format('d/m/Y H:i') . ' WIB';

        // 3. Ambil dataset & validasi kosong (VAL-126) / batas baris (VAL-127)
        try {
            $dataset = $this->loadDataset($normalizedType, $normalizedFormat, $scope, $filters, $maxRows);
        } catch (DomainValidationException $e) {
            $this->recordAudit(
                'EXPORT',
                'FAILED',
                $normalizedType,
                $normalizedFormat,
                $scope,
                null,
                null,
                $cleanFilters,
                $actor,
                $e->getErrorCode(),
                $e->getMessage()
            );

            throw $e;
        } catch (Throwable $e) {
            $this->logError('loadDataset', $e);
            $this->recordAudit(
                'EXPORT',
                'FAILED',
                $normalizedType,
                $normalizedFormat,
                $scope,
                null,
                null,
                $cleanFilters,
                $actor,
                'VAL-128',
                'Gagal memuat data lintas domain yang diperlukan untuk ekspor. Silakan coba kembali.'
            );

            throw new DomainValidationException(
                'VAL-128',
                'Gagal memuat data lintas domain yang diperlukan untuk ekspor. Silakan coba kembali.',
                500,
                [],
                $e
            );
        }

        $filename = $this->buildFilename($normalizedType, $normalizedFormat, $scope, $nowWib);

        // 4. Generate output CSV atau PDF
        try {
            $htmlPreview = null;
            if ($normalizedFormat === self::FORMAT_CSV) {
                $content  = $this->buildCsvContent($dataset['headers'], $dataset['rows']);
                $mimeType = 'text/csv; charset=UTF-8';
            } else {
                $htmlPreview = $this->renderPdfHtml(
                    $normalizedType,
                    $scope,
                    $dataset,
                    $cleanFilters,
                    $downloader,
                    $printedAt
                );
                $orientation = in_array($normalizedType, [self::TYPE_STOCK_CARD, self::TYPE_STOCK_BALANCES], true)
                    ? 'landscape'
                    : 'portrait';
                $content     = $this->renderDompdf($htmlPreview, $orientation);
                $mimeType    = 'application/pdf';
            }
        } catch (DomainValidationException $e) {
            $this->recordAudit(
                'EXPORT',
                'FAILED',
                $normalizedType,
                $normalizedFormat,
                $scope,
                $dataset['entity_id'] ?? null,
                $dataset['document_number'] ?? null,
                $cleanFilters,
                $actor,
                $e->getErrorCode(),
                $e->getMessage()
            );

            throw $e;
        } catch (Throwable $e) {
            $this->logError('renderOutput', $e);
            $this->recordAudit(
                'EXPORT',
                'FAILED',
                $normalizedType,
                $normalizedFormat,
                $scope,
                $dataset['entity_id'] ?? null,
                $dataset['document_number'] ?? null,
                $cleanFilters,
                $actor,
                'VAL-129',
                'Gagal membuat berkas ekspor. Silakan coba kembali.'
            );

            throw new DomainValidationException(
                'VAL-129',
                'Gagal membuat berkas ekspor. Silakan coba kembali.',
                500,
                [],
                $e
            );
        }

        // 5. Catat ekspor sukses ke master_log_activities
        $this->recordAudit(
            'EXPORT',
            'SUCCESS',
            $normalizedType,
            $normalizedFormat,
            $scope,
            $dataset['entity_id'] ?? null,
            $dataset['document_number'] ?? null,
            [
                'filters'   => $cleanFilters,
                'filename'  => $filename,
                'row_count' => $dataset['row_count'],
            ],
            $actor
        );

        return [
            'filename'     => $filename,
            'mime_type'    => $mimeType,
            'content'      => $content,
            'format'       => $normalizedFormat,
            'export_type'  => $normalizedType,
            'scope'        => $scope,
            'row_count'    => $dataset['row_count'],
            'html_preview' => $htmlPreview,
            'printed_at'   => $printedAt,
        ];
    }

    /**
     * Sanitasi CSV/Formula Injection (NFR-SEC-09*):
     * awali dengan tanda kutip tunggal (') jika dimulai karakter =, +, -, @, \t, atau \r.
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Format penamaan file baku: [jenis]_[YYYYMMDD_HHMMSS].[csv|pdf].
     */
    public function buildFilename(
        string $type,
        string $format,
        ?string $scope = null,
        ?DateTimeImmutable $timestamp = null
    ): string {
        $normalizedType   = strtolower(trim($type));
        $normalizedFormat = strtolower(trim($format));
        $dt               = $timestamp ?? $this->nowWib();

        $prefix = self::FILENAME_PREFIXES[$normalizedType] ?? 'export_gudang';
        if ($normalizedType === self::TYPE_SPBB) {
            if ($scope === self::SCOPE_RECAP_BY_PRO) {
                $prefix = 'spbb_rekap_pro';
            } elseif ($scope === self::SCOPE_PER_SPBB_BY_PRO) {
                $prefix = 'spbb_satuan_pro';
            }
        }

        return sprintf('%s_%s.%s', $prefix, $dt->format('Ymd_His'), $normalizedFormat);
    }

    /**
     * Mengembalikan Data URI logo resmi PT JATIM FOOD NUSANTARA tanpa border.
     * Memakai public/assets/img/logo-snack-kentang.png bila ekstensi GD aktif,
     * atau fallback Base64 SVG inline agar Dompdf tetap merender bersih tanpa GD.
     */
    public function resolveLogoDataUri(): string
    {
        $candidates = [];
        if ($this->logoPath !== null && $this->logoPath !== '') {
            $candidates[] = $this->logoPath;
        } else {
            if (defined('FCPATH')) {
                $candidates[] = rtrim((string) FCPATH, '/\\') . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo-snack-kentang.png';
            }
            if (defined('ROOTPATH')) {
                $candidates[] = rtrim((string) ROOTPATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo-snack-kentang.png';
            }
        }

        foreach ($candidates as $path) {
            if (! is_file($path)) {
                continue;
            }
            $bytes = @file_get_contents($path);
            if ($bytes === false || $bytes === '') {
                continue;
            }

            // Dompdf's CPDF::addPngFromFile requires PHP GD (`imagecreatefrompng`) for PNG decoding.
            // If GD is available, embed the official PNG as Base64; otherwise use the crisp vector SVG fallback.
            if (function_exists('imagecreatefrompng')) {
                return 'data:image/png;base64,' . base64_encode($bytes);
            }

            break;
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
            . '<circle cx="32" cy="32" r="30" fill="#F9B115"/>'
            . '<circle cx="32" cy="32" r="24" fill="#FFF8E6"/>'
            . '<text x="32" y="37" font-family="DejaVu Sans, sans-serif" font-size="16" font-weight="bold" text-anchor="middle" fill="#3E2723">JFN</text>'
            . '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $cleanFilters
     * @param array<string, mixed> $actor
     */
    private function assertRbacAndFormat(
        string $type,
        string $format,
        ?string $scope,
        array $cleanFilters,
        array $actor
    ): void {
        $roleCode = trim((string) ($actor['role_code'] ?? ''));

        if (! isset(self::EXPORT_TITLES[$type])) {
            $this->recordAudit('ACCESS_DENIED', 'FAILED', $type, $format, $scope, null, null, $cleanFilters, $actor, 'VAL-124', 'Jenis dokumen ekspor tidak dikenal.');

            throw DomainValidationException::forbidden(
                'VAL-124',
                "Format ekspor {$format} tidak didukung atau tidak diizinkan untuk jenis dokumen dan peran Anda."
            );
        }

        $roleMatrix = self::ROLE_FORMAT_MATRIX[$roleCode] ?? [];
        if (! isset($roleMatrix[$type])) {
            $this->recordAudit(
                'ACCESS_DENIED',
                'FAILED',
                $type,
                $format,
                $scope,
                null,
                null,
                $cleanFilters,
                $actor,
                'VAL-123',
                'Anda tidak memiliki hak akses untuk mengekspor laporan atau dokumen ini.'
            );

            throw DomainValidationException::forbidden(
                'VAL-123',
                'Anda tidak memiliki hak akses untuk mengekspor laporan atau dokumen ini.'
            );
        }

        $allowedFormats = $roleMatrix[$type];
        if (! in_array($format, [self::FORMAT_CSV, self::FORMAT_PDF], true) || ! in_array($format, $allowedFormats, true)) {
            $this->recordAudit(
                'ACCESS_DENIED',
                'FAILED',
                $type,
                $format,
                $scope,
                null,
                null,
                $cleanFilters,
                $actor,
                'VAL-124',
                "Format ekspor {$format} tidak didukung atau tidak diizinkan untuk jenis dokumen dan peran Anda."
            );

            throw DomainValidationException::forbidden(
                'VAL-124',
                "Format ekspor {$format} tidak didukung atau tidak diizinkan untuk jenis dokumen dan peran Anda."
            );
        }
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function assertValidDateRange(array $filters): void
    {
        $startDate = trim((string) ($filters['start_date'] ?? $filters['date_from'] ?? ''));
        $endDate   = trim((string) ($filters['end_date'] ?? $filters['date_to'] ?? ''));
        $tz        = new DateTimeZone('Asia/Jakarta');

        if ($startDate !== '') {
            $parsedStart = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $tz);
            if ($parsedStart === false || $parsedStart->format('Y-m-d') !== $startDate) {
                throw DomainValidationException::unprocessable(
                    'VAL-125',
                    'Format tanggal awal periode harus YYYY-MM-DD.',
                    ['start_date' => ['Format tanggal awal tidak valid.']]
                );
            }
        }

        if ($endDate !== '') {
            $parsedEnd = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $tz);
            if ($parsedEnd === false || $parsedEnd->format('Y-m-d') !== $endDate) {
                throw DomainValidationException::unprocessable(
                    'VAL-125',
                    'Format tanggal akhir periode harus YYYY-MM-DD.',
                    ['end_date' => ['Format tanggal akhir tidak valid.']]
                );
            }
        }

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            throw DomainValidationException::unprocessable(
                'VAL-125',
                'Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.',
                ['start_date' => ['Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.']]
            );
        }
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function loadDataset(
        string $type,
        string $format,
        ?string $scope,
        array $filters,
        int $maxRows
    ): array {
        return match ($type) {
            self::TYPE_STOCK_CARD     => $this->loadStockCardDataset($filters, $maxRows),
            self::TYPE_STOCK_BALANCES => $this->loadStockBalancesDataset($filters, $maxRows),
            self::TYPE_EXPIRY_MONITOR => $this->loadExpiryMonitorDataset($filters, $maxRows),
            self::TYPE_WAREHOUSES     => $this->loadWarehousesDataset($filters, $maxRows),
            self::TYPE_SPBB           => $this->loadSpbbDataset($scope ?? self::SCOPE_SINGLE_SPBB, $filters, $maxRows),
            default                   => throw DomainValidationException::unprocessable('VAL-124', 'Jenis ekspor tidak didukung.'),
        };
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function loadStockCardDataset(array $filters, int $maxRows): array
    {
        $queryFilter = [
            'item_id'        => $filters['item_id'] ?? '',
            'warehouse_code' => $filters['warehouse_code'] ?? '',
            'location_id'    => $filters['location_id'] ?? '',
            'batch_id'       => $filters['batch_id'] ?? '',
            'sales_order_id' => $filters['sales_order_id'] ?? '',
            'age_status'     => $filters['age_status'] ?? '',
            'movement_type'  => $filters['movement_type'] ?? '',
            'reference_type' => $filters['reference_type'] ?? '',
            'start_date'     => $filters['start_date'] ?? ($filters['date_from'] ?? ''),
            'end_date'       => $filters['end_date'] ?? ($filters['date_to'] ?? ''),
            'q'              => $filters['q'] ?? '',
            'page'           => 1,
            'per_page'       => 200,
        ];

        $firstPage = $this->ledgerQuery->getStockCard($queryFilter);
        $total     = (int) ($firstPage['pagination']['total'] ?? count($firstPage['movements'] ?? []));

        $this->assertDatasetBounds($total, $maxRows);

        $movements  = $firstPage['movements'] ?? [];
        $totalPages = (int) ($firstPage['pagination']['total_pages'] ?? 1);
        for ($page = 2; $page <= $totalPages; $page++) {
            $nextPage  = $this->ledgerQuery->getStockCard(array_merge($queryFilter, ['page' => $page]));
            $movements = array_merge($movements, $nextPage['movements'] ?? []);
        }

        $this->assertDatasetBounds(count($movements), $maxRows);

        $headers = [
            'Waktu (WIB)',
            'Jenis Mutasi',
            'Referensi',
            'No. Dokumen',
            'Kode Item',
            'Nama Item',
            'Gudang',
            'Lokasi',
            'Batch/Lot',
            'Status Umur',
            'Sales Order',
            'Masuk (IN)',
            'Keluar (OUT)',
            'Saldo Akhir',
            'Satuan',
            'Catatan',
        ];

        $rows = [];
        foreach ($movements as $m) {
            $rows[] = [
                $this->formatWibDateTime((string) ($m['created_at'] ?? '')),
                (string) ($m['movement_type'] ?? ''),
                (string) ($m['reference_type'] ?? ''),
                (string) ($m['reference_number'] ?? ''),
                (string) ($m['item_code'] ?? ''),
                (string) ($m['item_name'] ?? ''),
                (string) ($m['warehouse_code'] ?? ''),
                (string) ($m['location_code'] ?? ''),
                (string) ($m['batch_number'] ?? ''),
                (string) ($m['age_status'] ?? 'AKTIF'),
                (string) ($m['so_number'] ?? '-'),
                $this->formatNumeric($m['qty_in'] ?? '0', 4),
                $this->formatNumeric($m['qty_out'] ?? '0', 4),
                $this->formatNumeric($m['running_balance'] ?? '0', 4),
                (string) ($m['unit_code'] ?? ''),
                (string) ($m['notes'] ?? '-'),
            ];
        }

        return [
            'title'         => self::EXPORT_TITLES[self::TYPE_STOCK_CARD],
            'subtitle'      => 'Sumber Data: Stock Ledger (Append-Only)',
            'headers'       => $headers,
            'rows'          => $rows,
            'numeric_cols'  => [11, 12, 13],
            'row_count'     => count($rows),
            'entity_id'     => null,
            'document_number' => null,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function loadStockBalancesDataset(array $filters, int $maxRows): array
    {
        if (! empty($filters['recap_mode'])) {
            return $this->loadBatchRecapDataset($filters, $maxRows);
        }

        $queryFilter = [
            'item_id'               => $filters['item_id'] ?? '',
            'warehouse_code'        => $filters['warehouse_code'] ?? '',
            'location_id'           => $filters['location_id'] ?? '',
            'batch_id'              => $filters['batch_id'] ?? '',
            'sales_order_id'        => $filters['sales_order_id'] ?? '',
            'age_status'            => $filters['age_status'] ?? '',
            'reject_disposition'    => $filters['reject_disposition'] ?? '',
            'q'                     => $filters['q'] ?? '',
            'include_zero'          => filter_var($filters['include_zero'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'include_expiry_status' => true,
            'page'                  => 1,
            'per_page'              => 200,
        ];

        $firstPage = $this->balanceQuery->getAvailableBalances($queryFilter);
        $total     = (int) ($firstPage['pagination']['total'] ?? count($firstPage['details'] ?? []));

        $this->assertDatasetBounds($total, $maxRows);

        $details    = $firstPage['details'] ?? [];
        $totalPages = (int) ($firstPage['pagination']['total_pages'] ?? 1);
        for ($page = 2; $page <= $totalPages; $page++) {
            $nextPage = $this->balanceQuery->getAvailableBalances(array_merge($queryFilter, ['page' => $page]));
            $details  = array_merge($details, $nextPage['details'] ?? []);
        }

        $this->assertDatasetBounds(count($details), $maxRows);

        $headers = [
            'Batch/Lot',
            'Sumber Batch',
            'Kode Item',
            'Nama Item',
            'Gudang',
            'Lokasi',
            'Tgl Kedaluwarsa',
            'Status Umur',
            'Sales Order',
            'Disposisi Reject',
            'Masuk (IN)',
            'Keluar (OUT)',
            'Saldo Akhir',
            'Satuan',
        ];

        $rows = [];
        foreach ($details as $d) {
            $rows[] = [
                (string) ($d['batch_number'] ?? ''),
                (string) ($d['source_type'] ?? ''),
                (string) ($d['item_code'] ?? ''),
                (string) ($d['item_name'] ?? ''),
                (string) ($d['warehouse_code'] ?? ''),
                (string) ($d['location_code'] ?? ''),
                $this->formatShortDate($d['expired_date'] ?? null),
                (string) ($d['age_status'] ?? 'AKTIF'),
                (string) ($d['so_number'] ?? '-'),
                (string) ($d['reject_disposition'] ?? 'NONE'),
                $this->formatNumeric($d['qty_in'] ?? '0', 4),
                $this->formatNumeric($d['qty_out'] ?? '0', 4),
                $this->formatNumeric($d['qty_on_hand'] ?? '0', 4),
                (string) ($d['unit_code'] ?? ''),
            ];
        }

        return [
            'title'           => self::EXPORT_TITLES[self::TYPE_STOCK_BALANCES],
            'subtitle'        => 'Total Saldo: ' . $this->formatNumeric($firstPage['total_qty_on_hand'] ?? '0', 4),
            'headers'         => $headers,
            'rows'            => $rows,
            'numeric_cols'    => [10, 11, 12],
            'row_count'       => count($rows),
            'entity_id'       => null,
            'document_number' => null,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function loadBatchRecapDataset(array $filters, int $maxRows): array
    {
        $recapService = $this->batchRecapService ?? new BatchBalanceRecapService();
        $queryFilter  = [
            'warehouse_code'     => $filters['warehouse_code'] ?? '',
            'search'             => $filters['search'] ?? ($filters['q'] ?? ''),
            'age_status'         => $filters['age_status'] ?? 'all',
            'reject_disposition' => $filters['reject_disposition'] ?? 'all',
            'page'               => 1,
            'per_page'           => 200,
        ];

        $firstPage = $recapService->getBatchRecap($queryFilter);
        $total     = (int) ($firstPage['pagination']['total'] ?? count($firstPage['items'] ?? []));

        $this->assertDatasetBounds($total, $maxRows);

        $items      = $firstPage['items'] ?? [];
        $totalPages = (int) ($firstPage['pagination']['total_pages'] ?? 1);
        for ($page = 2; $page <= $totalPages; $page++) {
            $nextPage = $recapService->getBatchRecap(array_merge($queryFilter, ['page' => $page]));
            $items    = array_merge($items, $nextPage['items'] ?? []);
        }

        $this->assertDatasetBounds(count($items), $maxRows);

        $headers = [
            'Batch/Lot',
            'Sumber',
            'Barang',
            'Gudang',
            'Lokasi',
            'Tgl Kedaluwarsa',
            'Status Umur',
            'Sales Order / Disposisi',
            'Masuk (IN)',
            'Keluar (OUT)',
            'Saldo Akhir',
            'Satuan',
        ];

        $rows = [];
        foreach ($items as $item) {
            $itemLabel = trim((string) ($item['item_name'] ?? ''));
            $itemCode  = trim((string) ($item['item_code'] ?? ''));
            if ($itemCode !== '') {
                $itemLabel .= ' (' . $itemCode . ')';
            }

            $rows[] = [
                (string) ($item['batch_number'] ?? ''),
                (string) ($item['source_label'] ?? ''),
                $itemLabel,
                (string) ($item['warehouse_code'] ?? ''),
                (string) ($item['location_code'] ?? ''),
                $this->formatShortDate($item['expired_date'] ?? null),
                (string) ($item['age_status_label'] ?? '-'),
                (string) ($item['so_disposition_label'] ?? '-'),
                $this->formatNumeric($item['total_in'] ?? '0', 4),
                $this->formatNumeric($item['total_out'] ?? '0', 4),
                $this->formatNumeric($item['saldo_akhir'] ?? '0', 4),
                (string) ($item['unit_code'] ?? ''),
            ];
        }

        return [
            'title'           => 'Rekap Saldo Batch',
            'subtitle'        => 'Ringkasan Posisi Saldo Batch/Lot pada 4 Gudang',
            'headers'         => $headers,
            'rows'            => $rows,
            'item_groups'     => BatchBalanceRecapService::groupBatchesByItem($items),
            'numeric_cols'    => [8, 9, 10],
            'row_count'       => count($rows),
            'entity_id'       => null,
            'document_number' => null,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function loadExpiryMonitorDataset(array $filters, int $maxRows): array
    {
        $dashboard = $this->dashboardService->getDashboardData();
        $rawRows   = $dashboard['monitoring_rows'] ?? [];

        $ageFilter = strtoupper(trim((string) ($filters['age_filter'] ?? $filters['age_status'] ?? 'ALL')));
        if ($ageFilter === '') {
            $ageFilter = 'ALL';
        }
        $startDate = trim((string) ($filters['start_date'] ?? $filters['date_from'] ?? ''));
        $endDate   = trim((string) ($filters['end_date'] ?? $filters['date_to'] ?? ''));

        $filtered = [];
        foreach ($rawRows as $row) {
            $status = strtoupper((string) ($row['age_status'] ?? 'AKTIF'));
            if ($ageFilter !== 'ALL' && $status !== $ageFilter) {
                continue;
            }
            $exp = (string) ($row['expired_date'] ?? '');
            if ($startDate !== '' && ($exp === '' || $exp < $startDate)) {
                continue;
            }
            if ($endDate !== '' && ($exp === '' || $exp > $endDate)) {
                continue;
            }
            $filtered[] = $row;
        }

        $this->assertDatasetBounds(count($filtered), $maxRows);

        $headers = [
            'Batch/Lot',
            'Kode Item',
            'Nama Bahan Baku',
            'Lokasi (WH-RM)',
            'Saldo Akhir',
            'Satuan',
            'Tgl Kedaluwarsa',
            'Sisa Hari',
            'Status Umur',
            'Keterangan',
        ];

        $rows = [];
        foreach ($filtered as $r) {
            $daysRem = $r['days_remaining'] ?? null;
            $rows[]  = [
                (string) ($r['batch_number'] ?? ''),
                (string) ($r['item_code'] ?? ''),
                (string) ($r['item_name'] ?? ''),
                (string) ($r['location_code'] ?? ''),
                $this->formatNumeric($r['qty_on_hand'] ?? '0', 4),
                (string) ($r['unit_code'] ?? ''),
                (string) ($r['expired_date_formatted'] ?? $this->formatShortDate($r['expired_date'] ?? null)),
                $daysRem !== null ? (string) $daysRem : '-',
                (string) ($r['age_status'] ?? ''),
                (string) ($r['keterangan'] ?? ''),
            ];
        }

        return [
            'title'           => self::EXPORT_TITLES[self::TYPE_EXPIRY_MONITOR],
            'subtitle'        => 'Posisi Per Tanggal: ' . $this->formatShortDate($dashboard['as_of_date'] ?? null),
            'headers'         => $headers,
            'rows'            => $rows,
            'numeric_cols'    => [4, 7],
            'row_count'       => count($rows),
            'entity_id'       => null,
            'document_number' => null,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function loadWarehousesDataset(array $filters, int $maxRows): array
    {
        $queryFilter = ['include_locations' => true];
        if (! empty($filters['warehouse_code'])) {
            $queryFilter['warehouse_code'] = strtoupper(trim((string) $filters['warehouse_code']));
        }
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $queryFilter['is_active'] = $filters['is_active'];
        }

        $warehouses  = $this->warehouseQuery->listWithLocations($queryFilter);
        $search      = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $stockFilter = strtolower(trim((string) ($filters['stock_filter'] ?? 'all')));

        $headers = [
            'Kode Gudang',
            'Nama Gudang',
            'Status Gudang',
            'Kode Lokasi',
            'Nama Lokasi',
            'Batch Aktif',
            'Status Saldo Lokasi',
            'Status Lokasi',
        ];

        $rows = [];
        foreach ($warehouses as $wh) {
            $whCode   = (string) ($wh['code'] ?? '');
            $whName   = (string) ($wh['name'] ?? '');
            $whStatus = ! empty($wh['is_active']) ? 'Aktif' : 'Nonaktif';
            $locs     = $wh['locations'] ?? [];

            if ($locs === []) {
                $hasStock = ! empty($wh['has_active_stock']);
                if ($stockFilter === 'stocked' && ! $hasStock) {
                    continue;
                }
                if ($stockFilter === 'empty' && $hasStock) {
                    continue;
                }
                if ($search !== '' && ! str_contains(mb_strtolower($whCode . ' ' . $whName), $search)) {
                    continue;
                }

                $rows[] = [
                    $whCode,
                    $whName,
                    $whStatus,
                    '-',
                    '-',
                    '0',
                    $hasStock ? 'Ada Saldo Aktif' : 'Kosong',
                    '-',
                ];
                continue;
            }

            foreach ($locs as $loc) {
                $locCode  = (string) ($loc['code'] ?? '');
                $locName  = (string) ($loc['name'] ?? '');
                $hasStock = ! empty($loc['has_active_stock']);

                if ($stockFilter === 'stocked' && ! $hasStock) {
                    continue;
                }
                if ($stockFilter === 'empty' && $hasStock) {
                    continue;
                }
                if ($search !== '') {
                    $hay = mb_strtolower($whCode . ' ' . $whName . ' ' . $locCode . ' ' . $locName);
                    if (! str_contains($hay, $search)) {
                        continue;
                    }
                }

                $rows[] = [
                    $whCode,
                    $whName,
                    $whStatus,
                    $locCode,
                    $locName,
                    (string) ((int) ($loc['active_batch_count'] ?? 0)),
                    $hasStock ? 'Ada Saldo Aktif' : 'Kosong',
                    ! empty($loc['is_active']) ? 'Aktif' : 'Nonaktif',
                ];
            }
        }

        $this->assertDatasetBounds(count($rows), $maxRows);

        return [
            'title'           => self::EXPORT_TITLES[self::TYPE_WAREHOUSES],
            'subtitle'        => 'Daftar Gudang & Lokasi Penyimpanan Resmi',
            'headers'         => $headers,
            'rows'            => $rows,
            'numeric_cols'    => [5],
            'row_count'       => count($rows),
            'entity_id'       => null,
            'document_number' => null,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function loadSpbbDataset(string $scope, array $filters, int $maxRows): array
    {
        $spbbId = (int) ($filters['spbb_id'] ?? 0);
        $proId  = (int) ($filters['pro_id'] ?? 0);

        if ($scope === self::SCOPE_RECAP_BY_PRO || $scope === self::SCOPE_PER_SPBB_BY_PRO) {
            $preview = $proId > 0
                ? $this->spbbPostingService->getProRecapPreviewData($proId)
                : ($spbbId > 0 ? $this->spbbPostingService->getPrintPreviewData($spbbId, 'pro') : null);
        } else {
            $preview = $spbbId > 0
                ? $this->spbbPostingService->getPrintPreviewData($spbbId, 'single')
                : null;
        }

        if ($preview === null || ! empty($preview['is_requested'])) {
            throw DomainValidationException::unprocessable(
                'VAL-126',
                'Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.'
            );
        }

        $pro  = $preview['pro'] ?? [];
        $spbb = $preview['spbb'] ?? [];

        if ($scope === self::SCOPE_PER_SPBB_BY_PRO) {
            $docs = $pro['spbb_documents'] ?? [];
            if ($docs === [] && ! empty($spbb['items'])) {
                $docs = [$spbb];
            }
            $totalRows = 0;
            foreach ($docs as $doc) {
                $totalRows += count($doc['items'] ?? []);
            }
            $this->assertDatasetBounds($totalRows, $maxRows);

            return [
                'title'           => 'Dokumen Satuan SPBB Per Lembar (1 PRO)',
                'subtitle'        => (string) ($pro['pro_number'] ?? ''),
                'spbb_preview'    => $preview,
                'headers'         => [],
                'rows'            => $docs,
                'row_count'       => $totalRows,
                'entity_id'       => (int) ($pro['pro_id'] ?? $proId),
                'document_number' => (string) ($pro['pro_number'] ?? ''),
            ];
        }

        $rows = $scope === self::SCOPE_RECAP_BY_PRO
            ? ($pro['consolidated_rows'] ?? [])
            : ($spbb['items'] ?? []);

        $this->assertDatasetBounds(count($rows), $maxRows);

        return [
            'title'           => $scope === self::SCOPE_RECAP_BY_PRO
                ? 'Rekap Surat Pengeluaran Bahan Baku (SPBB)'
                : 'Surat Pengeluaran Bahan Baku (SPBB)',
            'subtitle'        => $scope === self::SCOPE_RECAP_BY_PRO
                ? (string) ($pro['pro_number'] ?? '')
                : (string) ($spbb['spbb_number'] ?? ''),
            'spbb_preview'    => $preview,
            'headers'         => [],
            'rows'            => $rows,
            'row_count'       => count($rows),
            'entity_id'       => $scope === self::SCOPE_RECAP_BY_PRO
                ? (int) ($pro['pro_id'] ?? $proId)
                : (int) ($spbb['id'] ?? $spbbId),
            'document_number' => $scope === self::SCOPE_RECAP_BY_PRO
                ? (string) ($pro['pro_number'] ?? '')
                : (string) ($spbb['spbb_number'] ?? ''),
        ];
    }

    private function assertDatasetBounds(int $count, int $maxRows): void
    {
        if ($count <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-126',
                'Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.'
            );
        }

        if ($count > $maxRows) {
            throw DomainValidationException::unprocessable(
                'VAL-127',
                'Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu.'
            );
        }
    }

    /**
     * @param list<string>              $headers
     * @param list<list<int|string>>    $rows
     */
    private function buildCsvContent(array $headers, array $rows): string
    {
        $fp = fopen('php://temp', 'r+');
        if ($fp === false) {
            throw new \RuntimeException('Failed to open memory stream for CSV generation.');
        }

        try {
            // UTF-8 BOM agar karakter & angka rapi saat dibuka di Microsoft Excel
            fwrite($fp, "\xEF\xBB\xBF");

            $sanitizedHeaders = array_map([self::class, 'sanitizeCsvCell'], $headers);
            fputcsv($fp, $sanitizedHeaders, ',', '"', '');

            foreach ($rows as $row) {
                $sanitizedRow = array_map([self::class, 'sanitizeCsvCell'], $row);
                fputcsv($fp, $sanitizedRow, ',', '"', '');
            }

            rewind($fp);
            $csv = stream_get_contents($fp);

            return $csv === false ? '' : $csv;
        } finally {
            fclose($fp);
        }
    }

    /**
     * @param array<string, mixed> $dataset
     * @param array<string, mixed> $cleanFilters
     */
    private function renderPdfHtml(
        string $type,
        ?string $scope,
        array $dataset,
        array $cleanFilters,
        string $downloaderName,
        string $printedAt
    ): string {
        $logoUri    = $this->resolveLogoDataUri();
        $filterText = $this->formatActiveFiltersText($cleanFilters);

        if ($type === self::TYPE_SPBB) {
            return $this->renderSpbbPdfHtml(
                $scope ?? self::SCOPE_SINGLE_SPBB,
                $dataset['spbb_preview'],
                $logoUri,
                $filterText,
                $downloaderName,
                $printedAt
            );
        }

        $title        = $this->esc((string) ($dataset['title'] ?? 'Laporan Gudang'));
        $subtitle     = $this->esc((string) ($dataset['subtitle'] ?? 'Divisi Gudang & Inventaris'));
        $headers      = $dataset['headers'] ?? [];
        $rows         = $dataset['rows'] ?? [];
        $numericCols  = $dataset['numeric_cols'] ?? [];
        $safeUser     = $this->esc($downloaderName);
        $safePrinted  = $this->esc($printedAt);
        $safeFilter   = $this->esc($filterText);
        $rowCount     = (int) ($dataset['row_count'] ?? count($rows));

        $thHtml = '';
        foreach ($headers as $idx => $head) {
            $cls     = in_array($idx, $numericCols, true) ? ' class="num"' : '';
            $thHtml .= "<th{$cls}>" . $this->esc((string) $head) . '</th>';
        }

        $tbodyHtml = '';
        if (! empty($dataset['item_groups']) && is_array($dataset['item_groups'])) {
            $colCount = count($headers);
            foreach ($dataset['item_groups'] as $group) {
                $gTitle = $this->esc((string) ($group['item_code'] ?? '') . ' • ' . (string) ($group['item_name'] ?? ''))
                    . ' (' . (int) ($group['batch_count'] ?? 0) . ' Batch)';
                $tbodyHtml .= '<tr style="background-color:#F6F4EF;"><td colspan="' . $colCount . '"><strong>' . $gTitle . '</strong></td></tr>';
                foreach ($group['batches'] ?? [] as $item) {
                    $itemLabel = trim((string) ($item['item_name'] ?? ''));
                    $itemCode  = trim((string) ($item['item_code'] ?? ''));
                    if ($itemCode !== '') {
                        $itemLabel .= ' (' . $itemCode . ')';
                    }
                    $r = [
                        (string) ($item['batch_number'] ?? ''),
                        (string) ($item['source_label'] ?? ''),
                        $itemLabel,
                        (string) ($item['warehouse_code'] ?? ''),
                        (string) ($item['location_code'] ?? ''),
                        $this->formatShortDate($item['expired_date'] ?? null),
                        (string) ($item['age_status_label'] ?? '-'),
                        (string) ($item['so_disposition_label'] ?? '-'),
                        $this->formatNumeric($item['total_in'] ?? '0', 4),
                        $this->formatNumeric($item['total_out'] ?? '0', 4),
                        $this->formatNumeric($item['saldo_akhir'] ?? '0', 4),
                        (string) ($item['unit_code'] ?? ''),
                    ];
                    $tbodyHtml .= '<tr>';
                    foreach ($r as $idx => $cell) {
                        $cls        = in_array($idx, $numericCols, true) ? ' class="num"' : '';
                        $tbodyHtml .= "<td{$cls}>" . $this->esc((string) $cell) . '</td>';
                    }
                    $tbodyHtml .= '</tr>';
                }
                $tbodyHtml .= '<tr style="background-color:#FAFAF8;">'
                    . '<td colspan="8" class="num"><strong>Total Item</strong></td>'
                    . '<td class="num"><strong>' . $this->esc($this->formatNumeric($group['total_in'] ?? '0', 4)) . '</strong></td>'
                    . '<td class="num"><strong>' . $this->esc($this->formatNumeric($group['total_out'] ?? '0', 4)) . '</strong></td>'
                    . '<td class="num"><strong>' . $this->esc($this->formatNumeric($group['total_ending_balance'] ?? '0', 4)) . '</strong></td>'
                    . '<td><strong>' . $this->esc((string) ($group['unit_code'] ?? '')) . '</strong></td>'
                    . '</tr>';
            }
        } else {
            foreach ($rows as $r) {
                $tbodyHtml .= '<tr>';
                foreach ($r as $idx => $cell) {
                    $cls        = in_array($idx, $numericCols, true) ? ' class="num"' : '';
                    $tbodyHtml .= "<td{$cls}>" . $this->esc((string) $cell) . '</td>';
                }
                $tbodyHtml .= '</tr>';
            }
        }

        return <<<HTML
        <!DOCTYPE html>
        <html lang="id">
        <head>
        <meta charset="UTF-8">
        <style>
          @page { margin: 16mm 14mm 16mm 14mm; }
          body { font-family: 'DejaVu Sans', sans-serif; color: #2B2622; font-size: 9.5px; line-height: 1.4; margin: 0; padding: 0; }
          .letterhead { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
          .letterhead td { vertical-align: middle; padding: 0; }
          .logo-cell { width: 58px; }
          .logo-img { width: 50px; height: 50px; border: 0; padding: 0; background: transparent; display: block; }
          .company-name { font-size: 13px; font-weight: bold; color: #2B2622; letter-spacing: 0.2px; }
          .company-sub { font-size: 9.5px; color: #6B645C; margin-top: 2px; }
          .doc-title-cell { text-align: right; }
          .doc-title { font-size: 12px; font-weight: bold; color: #2B2622; text-transform: uppercase; }
          .doc-sub { font-size: 9px; color: #B45309; font-weight: bold; margin-top: 2px; }
          .divider { border-top: 2px solid #2B2622; margin: 6px 0 10px 0; }
          .filter-box { background-color: #FAFAF8; border: 1px solid #E9E6E0; border-radius: 4px; padding: 6px 9px; margin-bottom: 10px; font-size: 8.5px; color: #2B2622; }
          .data-table { width: 100%; border-collapse: collapse; border: 1px solid #E9E6E0; }
          .data-table thead th { background-color: #F6F4EF; border-bottom: 1px solid #D9D5CE; border-right: 1px solid #E9E6E0; padding: 6px 5px; font-size: 8.5px; font-weight: bold; text-align: left; color: #2B2622; }
          .data-table tbody td { border-bottom: 1px solid #E9E6E0; border-right: 1px solid #E9E6E0; padding: 5px; font-size: 8.5px; vertical-align: top; word-wrap: break-word; }
          .data-table th.num, .data-table td.num { text-align: right; }
          .footer { border-top: 1px solid #E9E6E0; margin-top: 12px; padding-top: 6px; font-size: 8.5px; color: #6B645C; }
        </style>
        </head>
        <body>
          <table class="letterhead">
            <tr>
              <td class="logo-cell">
                <img src="{$logoUri}" alt="Logo PT Jatim Food Nusantara" class="logo-img">
              </td>
              <td>
                <div class="company-name">PT JATIM FOOD NUSANTARA</div>
                <div class="company-sub">Divisi Gudang &amp; Inventaris</div>
              </td>
              <td class="doc-title-cell">
                <div class="doc-title">{$title}</div>
                <div class="doc-sub">{$subtitle} &bull; {$rowCount} Baris</div>
              </td>
            </tr>
          </table>
          <div class="divider"></div>
          <div class="filter-box">
            <strong>Filter Aktif:</strong> {$safeFilter}
          </div>
          <table class="data-table">
            <thead><tr>{$thHtml}</tr></thead>
            <tbody>{$tbodyHtml}</tbody>
          </table>
          <div class="footer">
            Dicetak oleh: {$safeUser} &bull; {$safePrinted}
          </div>
        </body>
        </html>
        HTML;
    }

    /**
     * Render dokumen resmi SPBB A4 mengacu desain docs/stitch_warehouse.html:
     * - SINGLE_SPBB: 1 lembar SPBB dengan 2 blok TTD (Gudang & Produksi/Tim QC)
     * - PER_SPBB_BY_PRO: seluruh SPBB Posted milik 1 PRO dalam 1 PDF, dipisah per lembar A4 (masing-masing 2 blok TTD)
     * - RECAP_BY_PRO: menggabungkan seluruh SPBB Posted milik 1 PRO dalam 1 lembar + 3 blok TTD (Gudang, Produksi, Tim QC).
     *
     * @param array<string, mixed> $preview
     */
    private function renderSpbbPdfHtml(
        string $scope,
        array $preview,
        string $logoUri,
        string $filterText,
        string $downloaderName,
        string $printedAt
    ): string {
        $spbb    = $preview['spbb'] ?? [];
        $pro     = $preview['pro'] ?? [];
        $signers = $preview['signers'] ?? ['warehouse' => 'Staf Gudang', 'production' => 'Staf Produksi', 'qc' => 'Tim QC'];

        $safeLogo    = $logoUri;
        $safeUser    = $this->esc($downloaderName);
        $safePrinted = $this->esc($printedAt);
        $safeFilter  = $this->esc($filterText);

        if ($scope === self::SCOPE_RECAP_BY_PRO) {
            $docTitle  = 'REKAP SURAT PENGELUARAN BAHAN BAKU';
            $docCode   = $this->esc((string) ($pro['pro_number'] ?? ''));
            $docBadge  = 'GABUNGAN SEMUA LEVEL WO';
            $proNumber = $docCode !== '' ? $docCode : '-';
            $fgLabel   = $this->esc(trim((string) ($pro['fg_code'] ?? '') . ' • ' . (string) ($pro['fg_name'] ?? '')));
            $proCount   = (int) ($pro['spbb_count'] ?? 1);
            $minDate    = $this->formatShortDate($pro['min_posted_at'] ?? null);
            $maxDate    = $this->formatShortDate($pro['max_posted_at'] ?? null);
            $periodText = $minDate === $maxDate ? $minDate : ($minDate . ' – ' . $maxDate);
            $targetQty  = $this->esc($this->formatIdNumber($pro['pro_qty_target'] ?? '0', 2)) . ' PCS';

            $summaryLeft = <<<HTML
              <div><span class="muted">No. PRO:</span> <strong class="mono">{$proNumber}</strong></div>
              <div><span class="muted">Produk Jadi:</span> <strong>{$fgLabel}</strong></div>
              <div><span class="muted">Target Produksi:</span> <strong>{$targetQty}</strong></div>
            HTML;

            $summaryRight = <<<HTML
              <div><span class="muted">Total Dokumen SPBB:</span> <strong>{$proCount} Dokumen</strong></div>
              <div><span class="muted">Periode Posting:</span> <strong>{$this->esc($periodText)}</strong></div>
              <div><span class="muted">Gudang Asal:</span> <strong class="mono">WH-RM</strong></div>
            HTML;

            $theadHtml = <<<'HTML'
              <tr>
                <th style="width:24px;">No</th>
                <th>No. SPBB &amp; Tipe</th>
                <th>Level WO</th>
                <th>Bahan / Item</th>
                <th>Batch/Lot &amp; Exp</th>
                <th>Alur &amp; Lokasi</th>
                <th class="num">Qty Keluar</th>
                <th>Satuan</th>
              </tr>
            HTML;

            $tbodyHtml = '';
            foreach (($pro['consolidated_rows'] ?? []) as $idx => $crow) {
                $no         = $idx + 1;
                $cNum       = $this->esc((string) ($crow['spbb_number'] ?? ''));
                $cType      = strtoupper((string) ($crow['spbb_type'] ?? 'AWAL'));
                $parentText = ! empty($crow['parent_spbb_number'])
                    ? ' &bull; Induk: ' . $this->esc((string) $crow['parent_spbb_number'])
                    : '';
                $woType     = $this->esc((string) ($crow['wo_type'] ?? ''));
                $lvlName    = $this->esc((string) ($crow['level_name'] ?? ''));
                $itemLabel  = $this->esc((string) ($crow['item_code'] ?? '') . ' • ' . (string) ($crow['item_name'] ?? ''));
                $batchNum   = $this->esc((string) ($crow['batch_number'] ?? '-'));
                $expHtml    = ! empty($crow['expired_date'])
                    ? '<div class="muted-sm">Exp: ' . $this->esc($this->formatShortDate((string) $crow['expired_date'])) . '</div>'
                    : '';
                $srcLoc     = $this->esc((string) ($crow['source_location_code'] ?? '-'));
                $dstLoc     = $cType === 'WO_QC' ? 'Tim QC' : $this->esc((string) ($crow['dest_location_code'] ?? '-'));
                $qtyOut     = $this->esc($this->formatIdNumber($crow['qty_issued'] ?? '0', 2));
                $unitCode   = $this->esc((string) ($crow['unit_code'] ?? ''));

                $tbodyHtml .= <<<HTML
                <tr>
                  <td class="num">{$no}</td>
                  <td>
                    <div class="mono bold">{$cNum}</div>
                    <span class="chip">{$this->esc($cType)}{$parentText}</span>
                  </td>
                  <td>
                    <div class="bold">WO-{$woType}</div>
                    <div class="muted-sm">{$lvlName}</div>
                  </td>
                  <td>{$itemLabel}</td>
                  <td>
                    <div class="mono">{$batchNum}</div>
                    {$expHtml}
                  </td>
                  <td class="mono">{$srcLoc} &rarr; {$dstLoc}</td>
                  <td class="num bold">{$qtyOut}</td>
                  <td class="mono">{$unitCode}</td>
                </tr>
                HTML;
            }

            $notesHtml = '';
            if (! empty($pro['notes'])) {
                $notesHtml .= '<div class="notes-box">';
                foreach ($pro['notes'] as $n) {
                    $nType = $this->esc((string) ($n['spbb_type'] ?? ''));
                    $nNum  = $this->esc((string) ($n['spbb_number'] ?? ''));
                    $nTxt  = $this->esc((string) ($n['notes'] ?? ''));
                    $notesHtml .= "<div><strong>Catatan {$nType} (<span class=\"mono\">{$nNum}</span>):</strong> {$nTxt}</div>";
                }
                $notesHtml .= '</div>';
            }

            $signWh   = $this->esc((string) ($signers['warehouse'] ?? 'Staf Gudang'));
            $signProd = $this->esc((string) ($signers['production'] ?? 'Staf Produksi'));
            $signQc   = $this->esc((string) ($signers['qc'] ?? 'Tim QC'));

            $signatureHtml = <<<HTML
              <table class="sig-table">
                <tr>
                  <td style="width:33.33%;">
                    <div class="sig-role">Diserahkan Oleh (Gudang)</div>
                    <div class="sig-space"></div>
                    <div class="sig-line">{$signWh}</div>
                  </td>
                  <td style="width:33.33%;">
                    <div class="sig-role">Diterima Oleh (Produksi)</div>
                    <div class="sig-space"></div>
                    <div class="sig-line">{$signProd}</div>
                  </td>
                  <td style="width:33.33%;">
                    <div class="sig-role">Diterima Oleh (Tim QC)</div>
                    <div class="sig-space"></div>
                    <div class="sig-line">{$signQc}</div>
                  </td>
                </tr>
              </table>
            HTML;

            $sheetsHtml = <<<HTML
              <div class="spbb-sheet">
                <table class="letterhead">
                  <tr>
                    <td class="logo-cell">
                      <img src="{$safeLogo}" alt="Logo PT Jatim Food Nusantara" class="logo-img">
                    </td>
                    <td>
                      <div class="company-name">PT JATIM FOOD NUSANTARA</div>
                      <div class="company-sub">Divisi Gudang &amp; Inventaris</div>
                    </td>
                    <td class="doc-title-cell">
                      <div class="doc-title">{$docTitle}</div>
                      <div class="doc-code">{$docCode}</div>
                      <div class="doc-badge">{$docBadge}</div>
                    </td>
                  </tr>
                </table>
                <div class="divider"></div>
                <div class="filter-strip"><strong>Ringkasan Filter:</strong> {$safeFilter}</div>
                <table class="summary-table">
                  <tr>
                    <td>{$summaryLeft}</td>
                    <td class="right">{$summaryRight}</td>
                  </tr>
                </table>
                <table class="data-table">
                  <thead>{$theadHtml}</thead>
                  <tbody>{$tbodyHtml}</tbody>
                </table>
                {$notesHtml}
                {$signatureHtml}
                <div class="footer">
                  Dicetak oleh: {$safeUser} &bull; {$safePrinted}
                </div>
              </div>
            HTML;
        } elseif ($scope === self::SCOPE_PER_SPBB_BY_PRO) {
            $docs = $pro['spbb_documents'] ?? [];
            if ($docs === [] && ! empty($spbb)) {
                $docs = [$spbb];
            }

            $totalDocs  = count($docs);
            $sheetsHtml = '';
            foreach (array_values($docs) as $i => $doc) {
                $pageNo      = $i + 1;
                $breakClass  = $i < $totalDocs - 1 ? ' spbb-sheet-break' : '';
                $pageBadge   = "Lembar {$pageNo} dari {$totalDocs}";
                $sheetsHtml .= $this->renderSingleSpbbSheetHtml(
                    $doc,
                    $pro,
                    $signers,
                    $safeLogo,
                    $safeFilter,
                    $safeUser,
                    $safePrinted,
                    $breakClass,
                    $pageBadge
                );
            }
        } else {
            $sheetsHtml = $this->renderSingleSpbbSheetHtml(
                $spbb,
                $pro,
                $signers,
                $safeLogo,
                $safeFilter,
                $safeUser,
                $safePrinted,
                '',
                null
            );
        }

        return <<<HTML
        <!DOCTYPE html>
        <html lang="id">
        <head>
        <meta charset="UTF-8">
        <style>
          @page { margin: 16mm 14mm 16mm 14mm; }
          body { font-family: 'DejaVu Sans', sans-serif; color: #2B2622; font-size: 9.5px; line-height: 1.45; margin: 0; padding: 0; }
          .spbb-sheet { width: 100%; }
          .spbb-sheet-break { page-break-after: always; }
          .letterhead { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
          .letterhead td { vertical-align: middle; padding: 0; }
          .logo-cell { width: 60px; }
          .logo-img { width: 52px; height: 52px; border: 0; padding: 0; background: transparent; display: block; }
          .company-name { font-size: 13.5px; font-weight: bold; color: #2B2622; }
          .company-sub { font-size: 10px; color: #6B645C; margin-top: 2px; }
          .doc-title-cell { text-align: right; }
          .doc-title { font-size: 12px; font-weight: bold; color: #2B2622; }
          .doc-code { font-family: 'DejaVu Sans Mono', monospace; font-size: 10.5px; font-weight: bold; color: #2B2622; margin-top: 2px; }
          .doc-badge { font-size: 9px; font-weight: bold; color: #B45309; margin-top: 2px; }
          .divider { border-top: 2px solid #2B2622; margin: 6px 0 10px 0; }
          .filter-strip { background-color: #FAFAF8; border: 1px solid #E9E6E0; border-radius: 4px; padding: 5px 8px; margin-bottom: 10px; font-size: 8.5px; color: #6B645C; }
          .summary-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 9.5px; }
          .summary-table td { width: 50%; vertical-align: top; padding: 0; }
          .summary-table td.right { text-align: right; }
          .muted { color: #6B645C; }
          .muted-sm { color: #6B645C; font-size: 8px; }
          .mono { font-family: 'DejaVu Sans Mono', monospace; }
          .bold { font-weight: bold; }
          .data-table { width: 100%; border-collapse: collapse; border: 1px solid #E9E6E0; }
          .data-table thead th { background-color: #F6F4EF; border-bottom: 1px solid #D9D5CE; border-right: 1px solid #E9E6E0; padding: 6px 5px; font-size: 8.5px; font-weight: bold; text-align: left; color: #2B2622; }
          .data-table tbody td { border-bottom: 1px solid #E9E6E0; border-right: 1px solid #E9E6E0; padding: 6px 5px; font-size: 8.5px; vertical-align: top; }
          .data-table th.num, .data-table td.num { text-align: right; }
          .chip { display: inline-block; background-color: #FFF8E6; border: 1px solid #F9B115; color: #3E2723; border-radius: 8px; padding: 1px 5px; font-size: 7.5px; font-weight: bold; margin-top: 2px; }
          .notes-box { background-color: #FAFAF8; border: 1px solid #E9E6E0; border-radius: 4px; padding: 7px 9px; margin-top: 10px; font-size: 8.8px; }
          .sig-table { width: 100%; border-collapse: collapse; margin-top: 18px; }
          .sig-table td { text-align: center; vertical-align: top; padding: 0 10px; }
          .sig-role { font-size: 9px; color: #6B645C; }
          .sig-space { height: 42px; }
          .sig-line { border-top: 1px solid #D9D5CE; padding-top: 4px; font-size: 9.5px; font-weight: bold; color: #2B2622; margin: 0 auto; width: 160px; }
          .footer { border-top: 1px solid #E9E6E0; margin-top: 14px; padding-top: 6px; font-size: 8.5px; color: #6B645C; }
        </style>
        </head>
        <body>
          {$sheetsHtml}
        </body>
        </html>
        HTML;
    }

    /**
     * Render 1 lembar SPBB satuan lengkap (kop, ringkasan, tabel 8 kolom, catatan, 2 TTD, footer).
     *
     * @param array<string, mixed> $spbb
     * @param array<string, mixed> $pro
     * @param array<string, mixed> $signers
     */
    private function renderSingleSpbbSheetHtml(
        array $spbb,
        array $pro,
        array $signers,
        string $safeLogo,
        string $safeFilter,
        string $safeUser,
        string $safePrinted,
        string $breakClass = '',
        ?string $pageBadge = null
    ): string {
        $docTitle   = 'SURAT PENGELUARAN BAHAN BAKU';
        $docCode    = $this->esc((string) ($spbb['spbb_number'] ?? ''));
        $spbbType   = strtoupper((string) ($spbb['spbb_type'] ?? 'AWAL'));
        $docBadge   = 'TIPE: ' . $this->esc($spbbType);
        $proNumber  = $this->esc((string) ($pro['pro_number'] ?? '-'));
        $fgLabel    = $this->esc(trim((string) ($pro['fg_code'] ?? '') . ' • ' . (string) ($pro['fg_name'] ?? '')));
        $woNumber   = $this->esc((string) ($spbb['wo_number'] ?? '-'));
        $lvlName    = $this->esc((string) ($spbb['level_name'] ?? '-'));
        $postedAt   = $this->esc($this->formatWibDateTime((string) ($spbb['posted_at'] ?? ''), false));
        $flowText   = $spbbType === 'WO_QC' ? 'WH-RM &rarr; Tim QC' : 'WH-RM &rarr; WH-PROD';
        $thirdLeft  = $spbbType === 'LANJUTAN'
            ? '<div><span class="muted">SPBB Induk:</span> <strong class="mono">' . $this->esc((string) ($spbb['parent_spbb_number'] ?? '-')) . '</strong></div>'
            : '<div><span class="muted">Pemohon:</span> <strong>' . $this->esc((string) ($spbb['requested_by_name'] ?? '-')) . '</strong></div>';

        $summaryLeft = <<<HTML
          <div><span class="muted">No. PRO:</span> <strong class="mono">{$proNumber}</strong></div>
          <div><span class="muted">No. WO:</span> <strong class="mono">{$woNumber}</strong> ({$lvlName})</div>
          {$thirdLeft}
        HTML;

        $summaryRight = <<<HTML
          <div><span class="muted">Tanggal Posting:</span> <strong>{$postedAt}</strong></div>
          <div><span class="muted">Alur Gudang:</span> <strong class="mono">{$flowText}</strong></div>
          <div><span class="muted">Produk Target:</span> <strong>{$fgLabel}</strong></div>
        HTML;

        $destHead  = $spbbType === 'WO_QC' ? 'Tujuan' : 'Tujuan (WH-PROD)';
        $theadHtml = <<<HTML
          <tr>
            <th style="width:24px;">No</th>
            <th>Bahan Baku</th>
            <th>Batch/Lot</th>
            <th>Tgl Kedaluwarsa</th>
            <th>Asal (WH-RM)</th>
            <th>{$destHead}</th>
            <th class="num">Qty Keluar</th>
            <th>Satuan</th>
          </tr>
        HTML;

        $tbodyHtml = '';
        foreach (($spbb['items'] ?? []) as $idx => $sitem) {
            $no       = $idx + 1;
            $itemLbl  = $this->esc((string) ($sitem['item_code'] ?? '') . ' • ' . (string) ($sitem['item_name'] ?? ''));
            $batchNum = $this->esc((string) ($sitem['batch_number'] ?? '-'));
            $expStr   = $this->esc($this->formatShortDate($sitem['expired_date'] ?? null));
            $srcLoc   = $this->esc((string) ($sitem['source_location_code'] ?? '-'));
            $dstLoc   = $spbbType === 'WO_QC' ? 'Tim QC' : $this->esc((string) ($sitem['dest_location_code'] ?? '-'));
            $qtyOut   = $this->esc($this->formatIdNumber($sitem['qty_issued'] ?? '0', 2));
            $unitCode = $this->esc((string) ($sitem['unit_code'] ?? ''));

            $tbodyHtml .= <<<HTML
            <tr>
              <td class="num">{$no}</td>
              <td>{$itemLbl}</td>
              <td class="mono">{$batchNum}</td>
              <td>{$expStr}</td>
              <td class="mono">{$srcLoc}</td>
              <td class="mono">{$dstLoc}</td>
              <td class="num bold">{$qtyOut}</td>
              <td class="mono">{$unitCode}</td>
            </tr>
            HTML;
        }

        $notesHtml = '';
        if (! empty($spbb['request_notes'])) {
            $notesHtml = '<div class="notes-box"><strong>Catatan Pengeluaran:</strong> '
                . $this->esc((string) $spbb['request_notes']) . '</div>';
        }

        $signWh    = $this->esc((string) ($spbb['posted_by_name'] ?? $signers['warehouse'] ?? 'Staf Gudang'));
        $recvLabel = $spbbType === 'WO_QC' ? 'Diterima Oleh (Tim QC)' : 'Diterima Oleh (Produksi)';
        $signRecv  = $this->esc((string) ($spbb['requested_by_name'] ?? ($spbbType === 'WO_QC' ? ($signers['qc'] ?? 'Tim QC') : ($signers['production'] ?? 'Staf Produksi'))));

        $signatureHtml = <<<HTML
          <table class="sig-table">
            <tr>
              <td style="width:50%;">
                <div class="sig-role">Diserahkan Oleh (Gudang)</div>
                <div class="sig-space"></div>
                <div class="sig-line">{$signWh}</div>
              </td>
              <td style="width:50%;">
                <div class="sig-role">{$recvLabel}</div>
                <div class="sig-space"></div>
                <div class="sig-line">{$signRecv}</div>
              </td>
            </tr>
          </table>
        HTML;

        $pageInfoHtml = $pageBadge !== null ? ' &bull; <strong>' . $this->esc($pageBadge) . '</strong>' : '';

        return <<<HTML
          <div class="spbb-sheet{$breakClass}">
            <table class="letterhead">
              <tr>
                <td class="logo-cell">
                  <img src="{$safeLogo}" alt="Logo PT Jatim Food Nusantara" class="logo-img">
                </td>
                <td>
                  <div class="company-name">PT JATIM FOOD NUSANTARA</div>
                  <div class="company-sub">Divisi Gudang &amp; Inventaris</div>
                </td>
                <td class="doc-title-cell">
                  <div class="doc-title">{$docTitle}</div>
                  <div class="doc-code">{$docCode}</div>
                  <div class="doc-badge">{$docBadge}</div>
                </td>
              </tr>
            </table>
            <div class="divider"></div>
            <div class="filter-strip"><strong>Ringkasan Filter:</strong> {$safeFilter}</div>
            <table class="summary-table">
              <tr>
                <td>{$summaryLeft}</td>
                <td class="right">{$summaryRight}</td>
              </tr>
            </table>
            <table class="data-table">
              <thead>{$theadHtml}</thead>
              <tbody>{$tbodyHtml}</tbody>
            </table>
            {$notesHtml}
            {$signatureHtml}
            <div class="footer">
              Dicetak oleh: {$safeUser} &bull; {$safePrinted}{$pageInfoHtml}
            </div>
          </div>
        HTML;
    }

    private function renderDompdf(string $html, string $orientation = 'portrait'): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function resolveSpbbScope(string $type, array $filters): ?string
    {
        if ($type !== self::TYPE_SPBB) {
            return null;
        }

        $rawScope = strtoupper(trim((string) ($filters['scope'] ?? '')));
        if (in_array($rawScope, [self::SCOPE_SINGLE_SPBB, self::SCOPE_RECAP_BY_PRO, self::SCOPE_PER_SPBB_BY_PRO], true)) {
            return $rawScope;
        }

        $rawMode = strtolower(trim((string) ($filters['mode'] ?? '')));
        if ($rawMode === 'per_spbb') {
            return self::SCOPE_PER_SPBB_BY_PRO;
        }
        if ($rawMode === 'pro' || ! empty($filters['pro_id'])) {
            return self::SCOPE_RECAP_BY_PRO;
        }

        return self::SCOPE_SINGLE_SPBB;
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function extractActiveFilters(string $type, array $filters, ?string $scope): array
    {
        $keys = [
            'warehouse_code',
            'item_id',
            'location_id',
            'batch_id',
            'sales_order_id',
            'age_status',
            'age_filter',
            'reject_disposition',
            'movement_type',
            'reference_type',
            'start_date',
            'end_date',
            'date_from',
            'date_to',
            'search',
            'q',
            'include_zero',
            'stock_filter',
            'is_active',
            'spbb_id',
            'pro_id',
        ];

        $active = [];
        foreach ($keys as $k) {
            if (! array_key_exists($k, $filters)) {
                continue;
            }
            $val = $filters[$k];
            if ($val === '' || $val === null || $val === false) {
                continue;
            }
            $active[$k] = is_scalar($val) ? (string) $val : $val;
        }

        if ($type === self::TYPE_SPBB && $scope !== null) {
            $active['scope'] = $scope;
        }

        return $active;
    }

    /**
     * @param array<string, mixed> $cleanFilters
     */
    private function formatActiveFiltersText(array $cleanFilters): string
    {
        if ($cleanFilters === []) {
            return 'Semua data (tanpa filter khusus)';
        }

        $labelMap = [
            'warehouse_code'     => 'Gudang',
            'item_id'            => 'ID Item',
            'location_id'        => 'ID Lokasi',
            'batch_id'           => 'ID Batch',
            'sales_order_id'     => 'ID SO',
            'age_status'         => 'Status Umur',
            'age_filter'         => 'Filter Umur',
            'reject_disposition' => 'Disposisi',
            'movement_type'      => 'Jenis Mutasi',
            'reference_type'     => 'Referensi',
            'start_date'         => 'Tgl Awal',
            'end_date'           => 'Tgl Akhir',
            'date_from'          => 'Tgl Awal',
            'date_to'            => 'Tgl Akhir',
            'search'             => 'Pencarian',
            'q'                  => 'Pencarian',
            'include_zero'       => 'Termasuk Saldo 0',
            'stock_filter'       => 'Status Saldo',
            'is_active'          => 'Status Aktif',
            'scope'              => 'Mode Cetak',
            'spbb_id'            => 'ID SPBB',
            'pro_id'             => 'ID PRO',
        ];

        $parts = [];
        foreach ($cleanFilters as $k => $v) {
            $label   = $labelMap[$k] ?? $k;
            $parts[] = $label . ': ' . (is_scalar($v) ? (string) $v : json_encode($v));
        }

        return implode(' | ', $parts);
    }

    /**
     * @param array<string, mixed> $payloadMeta
     * @param array<string, mixed> $actor
     */
    private function recordAudit(
        string $action,
        string $status,
        string $exportType,
        string $format,
        ?string $scope,
        ?int $entityId,
        ?string $documentNumber,
        array $payloadMeta,
        array $actor,
        ?string $errorCode = null,
        ?string $errorMessage = null
    ): void {
        $payload = [
            'export_type' => $exportType,
            'format'      => $format,
            'filters'     => $payloadMeta['filters'] ?? $payloadMeta,
        ];
        if ($scope !== null) {
            $payload['scope'] = $scope;
        }
        if (isset($payloadMeta['filename'])) {
            $payload['filename'] = $payloadMeta['filename'];
        }
        if (isset($payloadMeta['row_count'])) {
            $payload['row_count'] = $payloadMeta['row_count'];
        }
        if ($errorCode !== null) {
            $payload['error_code'] = $errorCode;
        }
        if ($errorMessage !== null) {
            $payload['error_message'] = $errorMessage;
        }

        $title = self::EXPORT_TITLES[$exportType] ?? $exportType;

        $dto = [
            'event_category'  => 'EXPORT',
            'domain_code'     => 'D2',
            'action'          => $action,
            'status'          => $status,
            'entity_type'     => $exportType === self::TYPE_SPBB ? 'spbb_documents' : 'report_export',
            'entity_id'       => $entityId,
            'entity_label'    => "Export {$format} {$title}",
            'document_number' => $documentNumber !== '' ? $documentNumber : null,
            'payload'         => $payload,
            'source'          => (string) ($actor['source'] ?? 'app'),
            'user_id'         => (int) $actor['user_id'],
            'actor_username'  => $actor['actor_username'] ?? ($actor['username'] ?? null),
            'role_code'       => (string) $actor['role_code'],
            'ip_address'      => $actor['ip_address'] ?? null,
            'user_agent'      => $actor['user_agent'] ?? null,
        ];

        if ($status === 'FAILED') {
            try {
                $this->auditLog->record($dto);
            } catch (Throwable $e) {
                $this->logError('recordAuditFailedState', $e);
            }

            return;
        }

        $this->auditLog->record($dto);
    }

    private function nowWib(): DateTimeImmutable
    {
        $tz = \App\Libraries\AppClock::timezone();
        if ($this->clockNow !== null && trim($this->clockNow) !== '') {
            return (new DateTimeImmutable(trim($this->clockNow), $tz))->setTimezone($tz);
        }

        return \App\Libraries\AppClock::nowWib();
    }

    private function formatWibDateTime(string $ts, bool $withSeconds = true): string
    {
        return \App\Libraries\AppClock::formatDisplayWib($ts, $withSeconds ? 'd/m/Y H:i:s' : 'd/m/Y H:i', $ts !== '' ? $ts : '-');
    }

    private function formatShortDate(?string $ymd): string
    {
        return \App\Libraries\AppClock::formatDisplayWib($ymd, 'd/m/Y', $ymd !== null && trim($ymd) !== '' ? $ymd : '-');
    }

    private function formatNumeric(mixed $raw, int $scale = 4): string
    {
        return bcadd((string) ($raw ?? '0'), '0', $scale);
    }

    private function formatIdNumber(mixed $raw, int $scale = 2): string
    {
        $val   = bcadd((string) ($raw ?? '0'), '0', $scale);
        $parts = explode('.', $val);
        $int   = number_format((int) $parts[0], 0, ',', '.');

        return $scale > 0 ? $int . ',' . ($parts[1] ?? str_repeat('0', $scale)) : $int;
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function logError(string $context, Throwable $e): void
    {
        if (function_exists('log_message')) {
            log_message('error', '[WarehouseExportService::{context}] {message}', [
                'context' => $context,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
