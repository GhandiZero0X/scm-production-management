<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D2\StockLedgerQueryServiceInterface;
use App\Contracts\D2\WarehouseQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Libraries\ExcelExportService;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
use DateTimeImmutable;
use DateTimeZone;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/**
 * Layanan Export Excel (.xlsx) & PDF Domain D2 (UC-29, FR-SYS-07*, FR-D2-14*, NFR-SEC-09*, VAL-123..VAL-129).
 */
class WarehouseExportService
{
    public const TYPE_STOCK_CARD     = 'stock_card';
    public const TYPE_STOCK_BALANCES = 'stock_balances';
    public const TYPE_EXPIRY_MONITOR = 'expiry_monitor';
    public const TYPE_WAREHOUSES     = 'warehouses';
    public const TYPE_SPBB           = 'spbb';

    public const FORMAT_XLSX = 'XLSX';
    public const FORMAT_CSV  = 'CSV';
    public const FORMAT_PDF  = 'PDF';

    public const SCOPE_SINGLE_SPBB     = 'SINGLE_SPBB';
    public const SCOPE_RECAP_BY_PRO    = 'RECAP_BY_PRO';
    public const SCOPE_PER_SPBB_BY_PRO = 'PER_SPBB_BY_PRO';

    public const MAX_XLSX_ROWS = 10000;
    public const MAX_CSV_ROWS  = self::MAX_XLSX_ROWS;
    public const MAX_PDF_ROWS  = 1000;

    /**
     * Matriks RBAC ekspor Domain D2 sesuai SRS v11 Tabel 2.4.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const ROLE_FORMAT_MATRIX = [
        'warehouse' => [
            self::TYPE_STOCK_CARD     => [self::FORMAT_XLSX, self::FORMAT_PDF],
            self::TYPE_STOCK_BALANCES => [self::FORMAT_XLSX, self::FORMAT_PDF],
            self::TYPE_EXPIRY_MONITOR => [self::FORMAT_XLSX, self::FORMAT_PDF],
            self::TYPE_WAREHOUSES     => [self::FORMAT_XLSX, self::FORMAT_PDF],
            self::TYPE_SPBB           => [self::FORMAT_PDF],
        ],
        'ppic_manager' => [
            self::TYPE_STOCK_CARD     => [self::FORMAT_XLSX, self::FORMAT_PDF],
            self::TYPE_STOCK_BALANCES => [self::FORMAT_XLSX, self::FORMAT_PDF],
            self::TYPE_EXPIRY_MONITOR => [self::FORMAT_XLSX, self::FORMAT_PDF],
            self::TYPE_WAREHOUSES     => [self::FORMAT_XLSX, self::FORMAT_PDF],
        ],
        'production' => [
            self::TYPE_STOCK_CARD => [self::FORMAT_XLSX, self::FORMAT_PDF],
        ],
        'admin_master' => [
            self::TYPE_WAREHOUSES => [self::FORMAT_XLSX],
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
        self::TYPE_WAREHOUSES     => 'Master Gudang & Lokasi',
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
    private ExcelExportService $excelExport;

    public function __construct(
        ?StockLedgerQueryServiceInterface $ledgerQuery = null,
        ?StockBalanceQueryServiceInterface $balanceQuery = null,
        ?WarehouseDashboardService $dashboardService = null,
        ?WarehouseQueryServiceInterface $warehouseQuery = null,
        ?SpbbPostingService $spbbPostingService = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?string $clockNow = null,
        ?string $logoPath = null,
        ?BatchBalanceRecapService $batchRecapService = null,
        ?ExcelExportService $excelExport = null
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
        $this->excelExport        = $excelExport ?? new ExcelExportService();
    }

    /**
     * Mengekspor data/dokumen Domain D2 ke Excel (.xlsx) atau PDF sesuai RBAC Tabel 2.4 & validasi VAL-123..129.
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
                D2ValidationHelper::msg('session_expired', [], 'Sesi berakhir karena tidak aktif. Silakan login kembali.')
            );
        }

        $normalizedType   = strtolower(trim($type));
        $normalizedFormat = strtoupper(trim($format));
        if ($normalizedFormat === 'EXCEL') {
            $normalizedFormat = self::FORMAT_XLSX;
        }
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

        $maxRows = $normalizedFormat === self::FORMAT_XLSX ? self::MAX_XLSX_ROWS : self::MAX_PDF_ROWS;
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
            $errMsg = D2ValidationHelper::msg('export_cross_domain_failed', [], 'Gagal memuat data lintas domain yang diperlukan untuk ekspor. Silakan coba kembali.');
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
                $errMsg
            );

            throw new DomainValidationException(
                'VAL-128',
                $errMsg,
                500,
                [],
                $e
            );
        }

        $filename = $this->buildFilename($normalizedType, $normalizedFormat, $scope, $nowWib);

        // 4. Generate output Excel (.xlsx) atau PDF
        try {
            $htmlPreview = null;
            if ($normalizedFormat === self::FORMAT_XLSX) {
                $content  = $this->buildXlsxContent(
                    (string) ($dataset['title'] ?? 'Laporan'),
                    $dataset['headers'],
                    $dataset['rows'],
                    $dataset['numeric_cols'] ?? []
                );
                $mimeType = ExcelExportService::MIME_XLSX;
            } else {
                $htmlPreview = $this->renderPdfHtml(
                    $normalizedType,
                    $scope,
                    $dataset,
                    $cleanFilters,
                    $downloader,
                    $printedAt
                );
                $orientation = 'landscape';
                $footerLeft  = 'Dicetak oleh: ' . $downloader . ' • ' . $printedAt;
                $spbbId      = (int) ($dataset['entity_id'] ?? $filters['spbb_id'] ?? 0);
                if ($normalizedType === self::TYPE_SPBB && $scope === self::SCOPE_SINGLE_SPBB && $spbbId > 0) {
                    $spbbPreview = is_array($dataset['spbb_preview'] ?? null) ? $dataset['spbb_preview'] : [];
                    $spbbData    = is_array($spbbPreview['spbb'] ?? null) ? $spbbPreview['spbb'] : $spbbPreview;
                    $docNo       = (string) ($dataset['document_number'] ?? $spbbData['spbb_number'] ?? ('SPBB-' . $spbbId));
                    $canonical   = [
                        'entity'      => 'spbb_documents',
                        'id'          => $spbbId,
                        'spbb_number' => $docNo,
                        'status'      => (string) ($spbbData['status'] ?? ''),
                        'posted_by'   => (string) ($spbbData['posted_by'] ?? ''),
                        'posted_at'   => (string) ($spbbData['posted_at'] ?? ''),
                        'updated_at'  => (string) ($spbbData['updated_at'] ?? ''),
                    ];
                    $issued  = (new \App\Services\DocumentVerificationService())->issueOrGetPdf(
                        'spbb_documents',
                        $spbbId,
                        $docNo,
                        $canonical,
                        fn(): string => $this->renderDompdf($htmlPreview, $orientation, $footerLeft),
                        $userId > 0 ? $userId : null
                    );
                    $content = $issued['bytes'];
                } elseif ($normalizedType === self::TYPE_SPBB && $scope === self::SCOPE_RECAP_BY_PRO && (int) ($dataset['entity_id'] ?? $filters['pro_id'] ?? 0) > 0) {
                    $proEntityId = (int) ($dataset['entity_id'] ?? $filters['pro_id'] ?? 0);
                    $spbbPreview = is_array($dataset['spbb_preview'] ?? null) ? $dataset['spbb_preview'] : [];
                    $proData     = is_array($spbbPreview['pro'] ?? null) ? $spbbPreview['pro'] : [];
                    $docNo       = (string) ($dataset['document_number'] ?? $proData['pro_number'] ?? ('PRO-' . $proEntityId));
                    $spbbIds     = array_map(
                        static fn(array $d): int => (int) ($d['id'] ?? $d['spbb_id'] ?? 0),
                        is_array($proData['spbb_documents'] ?? null) ? $proData['spbb_documents'] : []
                    );
                    sort($spbbIds);
                    $canonical   = [
                        'entity'         => 'production_orders',
                        'scope'          => self::SCOPE_RECAP_BY_PRO,
                        'id'             => $proEntityId,
                        'pro_number'     => $docNo,
                        'spbb_ids'       => $spbbIds,
                        'row_count'      => (int) ($dataset['row_count'] ?? 0),
                    ];
                    $issued  = (new \App\Services\DocumentVerificationService())->issueOrGetPdf(
                        'production_orders',
                        $proEntityId,
                        $docNo . '_REKAP',
                        $canonical,
                        fn(): string => $this->renderDompdf($htmlPreview, $orientation, $footerLeft),
                        $userId > 0 ? $userId : null
                    );
                    $content = $issued['bytes'];
                } else {
                    $content = $this->renderDompdf($htmlPreview, $orientation, $footerLeft);
                }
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
            $errMsg = D2ValidationHelper::msg('export_render_failed', [], 'Gagal membuat berkas ekspor. Silakan coba kembali.');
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
                $errMsg
            );

            throw new DomainValidationException(
                'VAL-129',
                $errMsg,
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
     * Sanitasi Excel/CSV Formula Injection (NFR-SEC-09*):
     * awali dengan tanda kutip tunggal (') jika dimulai karakter =, +, -, @, \t, atau \r.
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        return ExcelExportService::sanitizeCell($value);
    }

    /**
     * Sanitasi sel Excel terhadap Formula Injection (alias untuk sanitizeCsvCell).
     */
    public static function sanitizeExcelCell(mixed $value): string
    {
        return ExcelExportService::sanitizeCell($value);
    }

    /**
     * Format penamaan file baku: [jenis]_[YYYYMMDD_HHMMSS].[xlsx|pdf].
     */
    public function buildFilename(
        string $type,
        string $format,
        ?string $scope = null,
        ?DateTimeImmutable $timestamp = null
    ): string {
        $normalizedType   = strtolower(trim($type));
        $normalizedFormat = strtolower(trim($format));
        if ($normalizedFormat === 'excel') {
            $normalizedFormat = 'xlsx';
        }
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
            $fmtMsg = D2ValidationHelper::msg(
                'export_format_invalid',
                ['format' => $format],
                "Format ekspor {$format} tidak didukung atau tidak diizinkan untuk jenis dokumen dan peran Anda."
            );
            $this->recordAudit('ACCESS_DENIED', 'FAILED', $type, $format, $scope, null, null, $cleanFilters, $actor, 'VAL-124', $fmtMsg);

            throw DomainValidationException::forbidden('VAL-124', $fmtMsg);
        }

        $roleMatrix = self::ROLE_FORMAT_MATRIX[$roleCode] ?? [];
        if (! isset($roleMatrix[$type])) {
            $forbMsg = D2ValidationHelper::msg('export_forbidden', [], 'Anda tidak memiliki hak akses untuk mengekspor laporan atau dokumen ini.');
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
                $forbMsg
            );

            throw DomainValidationException::forbidden('VAL-123', $forbMsg);
        }

        if (isset($actor['permissions']) && is_array($actor['permissions']) && $actor['permissions'] !== []
            && ! in_array('sys.export.report', $actor['permissions'], true)
        ) {
            $forbMsg = D2ValidationHelper::msg('export_forbidden', [], 'Anda tidak memiliki hak akses untuk mengekspor laporan atau dokumen ini.');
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
                $forbMsg
            );

            throw DomainValidationException::forbidden('VAL-123', $forbMsg);
        }

        $allowedFormats = $roleMatrix[$type];
        if (! in_array($format, [self::FORMAT_XLSX, self::FORMAT_PDF], true) || ! in_array($format, $allowedFormats, true)) {
            $fmtMsg = D2ValidationHelper::msg(
                'export_format_invalid',
                ['format' => $format],
                "Format ekspor {$format} tidak didukung atau tidak diizinkan untuk jenis dokumen dan peran Anda."
            );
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
                $fmtMsg
            );

            throw DomainValidationException::forbidden('VAL-124', $fmtMsg);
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
                $msg = D2ValidationHelper::msg('date_period_start_invalid', [], 'Format tanggal awal periode harus YYYY-MM-DD.');
                throw DomainValidationException::unprocessable('VAL-125', $msg, ['start_date' => [$msg]]);
            }
        }

        if ($endDate !== '') {
            $parsedEnd = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $tz);
            if ($parsedEnd === false || $parsedEnd->format('Y-m-d') !== $endDate) {
                $msg = D2ValidationHelper::msg('date_period_end_invalid', [], 'Format tanggal akhir periode harus YYYY-MM-DD.');
                throw DomainValidationException::unprocessable('VAL-125', $msg, ['end_date' => [$msg]]);
            }
        }

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            $msg = D2ValidationHelper::msg('date_period_range_invalid', [], 'Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.');
            throw DomainValidationException::unprocessable('VAL-125', $msg, ['start_date' => [$msg]]);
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

        $subtitle = 'Riwayat Mutasi Keluar-Masuk Persediaan';
        if (isset($firstPage['opening_balance'], $firstPage['total_in'], $firstPage['total_out'], $firstPage['closing_balance'])) {
            $unitSuffix = ! empty($firstPage['unit_base']) ? ' ' . (string) $firstPage['unit_base'] : '';
            $subtitle  .= ' • Saldo Awal: ' . $this->formatIdNumberPdf($firstPage['opening_balance']) . $unitSuffix
                . ' | IN: ' . $this->formatIdNumberPdf($firstPage['total_in']) . $unitSuffix
                . ' | OUT: ' . $this->formatIdNumberPdf($firstPage['total_out']) . $unitSuffix
                . ' | Saldo Akhir: ' . $this->formatIdNumberPdf($firstPage['closing_balance']) . $unitSuffix;
        }

        return [
            'title'           => self::EXPORT_TITLES[self::TYPE_STOCK_CARD],
            'subtitle'        => $subtitle,
            'headers'         => $headers,
            'rows'            => $rows,
            'raw_rows'        => $movements,
            'numeric_cols'    => [11, 12, 13],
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
            'subtitle'        => 'Total Saldo: ' . $this->formatIdNumberPdf($firstPage['total_qty_on_hand'] ?? '0'),
            'headers'         => $headers,
            'rows'            => $rows,
            'raw_rows'        => $details,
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
            'Kode Barang',
            'Nama Barang',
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
            $rows[] = [
                (string) ($item['batch_number'] ?? ''),
                (string) ($item['source_label'] ?? ''),
                trim((string) ($item['item_code'] ?? '')),
                trim((string) ($item['item_name'] ?? '')),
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
            'numeric_cols'    => [9, 10, 11],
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
            'raw_rows'        => $filtered,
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
                D2ValidationHelper::msg('export_empty', [], 'Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.')
            );
        }

        if ($count > $maxRows) {
            throw DomainValidationException::unprocessable(
                'VAL-127',
                D2ValidationHelper::msg('export_max_rows', [], 'Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu.')
            );
        }
    }

    /**
     * @param list<string>           $headers
     * @param list<list<int|string>> $rows
     * @param list<int>              $numericCols
     */
    private function buildXlsxContent(string $sheetTitle, array $headers, array $rows, array $numericCols = []): string
    {
        return $this->excelExport->generate($sheetTitle, $headers, $rows, $numericCols);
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

        $docTitle     = (string) ($dataset['title'] ?? 'Laporan Gudang');
        $docSubtitle  = trim((string) ($dataset['subtitle'] ?? 'Divisi Gudang & Inventaris'));
        $rowCount     = (int) ($dataset['row_count'] ?? count($dataset['rows'] ?? []));
        $safeFilter   = $this->esc($filterText);
        $divisionName = 'MANUFACTURING & SUPPLY CHAIN MANAGEMENT — DIVISI GUDANG & INVENTARIS';

        $stylesHtml = $this->renderPdfPartial('pdf/_official_styles.php', [
            'pageSize'     => 'A4 landscape',
            'pageMargin'   => '10mm 10mm 14mm 10mm',
            'baseFontSize' => '7.5pt',
        ]);

        $letterheadHtml = $this->renderPdfPartial('pdf/_official_letterhead.php', [
            'logoDataUri'  => $logoUri,
            'divisionName' => $divisionName,
            'docTitle'     => strtoupper($docTitle),
            'docSubtitle'  => $docSubtitle . ' • ' . $this->formatIdInt($rowCount) . ' Baris',
        ]);

        $tableHtml = $this->buildReportTableHtml($type, $dataset);

        return <<<HTML
        <!DOCTYPE html>
        <html lang="id">
        <head>
        <meta charset="UTF-8">
        <title>{$this->esc($docTitle)} — PT Jatim Food Nusantara</title>
        {$stylesHtml}
        <style>
          .data-table { width: 100%; table-layout: fixed; border-collapse: collapse; border: 1px solid #CBD5E1; word-wrap: break-word; overflow-wrap: break-word; }
          .data-table thead { display: table-header-group; }
          .data-table thead th { background-color: #1E293B; color: #FFFFFF; border: 1px solid #334155; padding: 5px 4px; font-size: 7pt; font-weight: bold; text-align: left; vertical-align: middle; }
          .data-table tbody td { border: 1px solid #CBD5E1; padding: 4px 4px; font-size: 7pt; vertical-align: top; word-wrap: break-word; overflow-wrap: break-word; }
          .data-table tbody tr:nth-child(even) { background-color: #F8FAFC; }
          .data-table tr { page-break-inside: avoid; }
          .data-table th.num, .data-table td.num { text-align: right; white-space: nowrap; }
          .data-table td.cell-center, .data-table th.cell-center { text-align: center; }
          .data-table tr.group-header td { background-color: #E2E8F0 !important; color: #0F172A; font-weight: bold; font-size: 7.4pt; padding: 5px 6px; }
          .data-table tr.group-total td { background-color: #F1F5F9 !important; color: #0F172A; font-weight: bold; border-top: 1.5px solid #64748B; }
          .cell-main { font-weight: bold; color: #0F172A; }
          .cell-sub { color: #475569; font-size: 6.4pt; margin-top: 1px; }
          .cell-mono { font-family: "DejaVu Sans Mono", monospace; font-size: 6.8pt; }
        </style>
        </head>
        <body>
          {$letterheadHtml}
          <div class="jfn-filter-strip">
            <strong>Filter Aktif:</strong> {$safeFilter} &nbsp;|&nbsp; <strong>Dicetak oleh:</strong> {$this->esc($downloaderName)} ({$this->esc($printedAt)})
          </div>
          {$tableHtml}
        </body>
        </html>
        HTML;
    }

    /**
     * Builds the optimized table HTML for each D2 PDF report type.
     *
     * @param array<string, mixed> $dataset
     */
    private function buildReportTableHtml(string $type, array $dataset): string
    {
        if ($type === self::TYPE_STOCK_CARD && ! empty($dataset['raw_rows']) && is_array($dataset['raw_rows'])) {
            $tbody = '';
            foreach ($dataset['raw_rows'] as $m) {
                $timeStr = $this->esc($this->formatWibDateTime((string) ($m['created_at'] ?? '')));
                $mType   = $this->esc((string) ($m['movement_type'] ?? ''));
                $refType = $this->esc((string) ($m['reference_type'] ?? ''));
                $refNum  = $this->esc((string) ($m['reference_number'] ?? '-'));
                $iCode   = $this->esc((string) ($m['item_code'] ?? ''));
                $iName   = $this->esc((string) ($m['item_name'] ?? ''));
                $whCode  = $this->esc((string) ($m['warehouse_code'] ?? ''));
                $locCode = $this->esc((string) ($m['location_code'] ?? ''));
                $batch   = $this->esc((string) ($m['batch_number'] ?? '-'));
                $ageLbl  = $this->esc($this->humanizeAgeStatus((string) ($m['age_status'] ?? 'AKTIF')));
                $soNum   = $this->esc((string) ($m['so_number'] ?? '-'));
                $qtyIn   = $this->esc($this->formatIdNumberPdf($m['qty_in'] ?? '0'));
                $qtyOut  = $this->esc($this->formatIdNumberPdf($m['qty_out'] ?? '0'));
                $bal     = $this->esc($this->formatIdNumberPdf($m['running_balance'] ?? '0'));
                $unit    = $this->esc((string) ($m['unit_code'] ?? ''));
                $notes   = $this->esc((string) ($m['notes'] ?? '-'));

                $tbody .= "<tr>"
                    . "<td class=\"cell-mono\">{$timeStr}</td>"
                    . "<td><div class=\"cell-main\">{$mType}</div><div class=\"cell-sub\">{$refType}</div></td>"
                    . "<td class=\"cell-mono\">{$refNum}</td>"
                    . "<td><div class=\"cell-main cell-mono\">{$iCode}</div><div class=\"cell-sub\">{$iName}</div></td>"
                    . "<td><div class=\"cell-main cell-mono\">{$whCode}</div><div class=\"cell-sub cell-mono\">{$locCode}</div></td>"
                    . "<td class=\"cell-mono\">{$batch}</td>"
                    . "<td>{$ageLbl}</td>"
                    . "<td class=\"cell-mono\">{$soNum}</td>"
                    . "<td class=\"num cell-mono\">{$qtyIn}</td>"
                    . "<td class=\"num cell-mono\">{$qtyOut}</td>"
                    . "<td class=\"num cell-mono\"><strong>{$bal}</strong></td>"
                    . "<td class=\"cell-center cell-mono\">{$unit}</td>"
                    . "<td>{$notes}</td>"
                    . "</tr>";
            }

            return <<<HTML
            <table class="data-table">
              <thead>
                <tr>
                  <th style="width:9%;">Waktu (WIB)</th>
                  <th style="width:8%;">Mutasi &amp; Ref.</th>
                  <th style="width:10%;">No. Dokumen</th>
                  <th style="width:14%;">Kode &amp; Nama Item</th>
                  <th style="width:7%;">Gudang &amp; Lokasi</th>
                  <th style="width:9%;">Batch/Lot</th>
                  <th style="width:7%;">Status Umur</th>
                  <th style="width:7%;">SO</th>
                  <th class="num" style="width:6%;">Masuk (IN)</th>
                  <th class="num" style="width:6%;">Keluar (OUT)</th>
                  <th class="num" style="width:6%;">Saldo Akhir</th>
                  <th class="cell-center" style="width:4%;">Satuan</th>
                  <th style="width:7%;">Catatan</th>
                </tr>
              </thead>
              <tbody>{$tbody}</tbody>
            </table>
            HTML;
        }

        if (! empty($dataset['item_groups']) && is_array($dataset['item_groups'])) {
            $tbody = '';
            foreach ($dataset['item_groups'] as $group) {
                $gTitle = $this->esc((string) ($group['item_code'] ?? '') . ' — ' . (string) ($group['item_name'] ?? ''))
                    . ' (' . (int) ($group['batch_count'] ?? 0) . ' Batch)';
                $tbody .= '<tr class="group-header"><td colspan="11">' . $gTitle . '</td></tr>';
                foreach ($group['batches'] ?? [] as $item) {
                    $tbody .= '<tr>'
                        . '<td class="cell-mono">' . $this->esc((string) ($item['batch_number'] ?? '')) . '</td>'
                        . '<td>' . $this->esc((string) ($item['source_label'] ?? '')) . '</td>'
                        . '<td class="cell-mono">' . $this->esc((string) ($item['warehouse_code'] ?? '')) . '</td>'
                        . '<td class="cell-mono">' . $this->esc((string) ($item['location_code'] ?? '')) . '</td>'
                        . '<td>' . $this->esc($this->formatShortDate($item['expired_date'] ?? null)) . '</td>'
                        . '<td>' . $this->esc($this->humanizeAgeStatus((string) ($item['age_status_label'] ?? $item['age_status'] ?? '-'))) . '</td>'
                        . '<td>' . $this->esc((string) ($item['so_disposition_label'] ?? '-')) . '</td>'
                        . '<td class="num cell-mono">' . $this->esc($this->formatIdNumberPdf($item['total_in'] ?? '0')) . '</td>'
                        . '<td class="num cell-mono">' . $this->esc($this->formatIdNumberPdf($item['total_out'] ?? '0')) . '</td>'
                        . '<td class="num cell-mono"><strong>' . $this->esc($this->formatIdNumberPdf($item['saldo_akhir'] ?? '0')) . '</strong></td>'
                        . '<td class="cell-center cell-mono">' . $this->esc((string) ($item['unit_code'] ?? '')) . '</td>'
                        . '</tr>';
                }
                $tbody .= '<tr class="group-total">'
                    . '<td colspan="7" class="num">Total Item</td>'
                    . '<td class="num cell-mono">' . $this->esc($this->formatIdNumberPdf($group['total_in'] ?? '0')) . '</td>'
                    . '<td class="num cell-mono">' . $this->esc($this->formatIdNumberPdf($group['total_out'] ?? '0')) . '</td>'
                    . '<td class="num cell-mono">' . $this->esc($this->formatIdNumberPdf($group['total_ending_balance'] ?? '0')) . '</td>'
                    . '<td class="cell-center cell-mono">' . $this->esc((string) ($group['unit_code'] ?? '')) . '</td>'
                    . '</tr>';
            }

            return <<<HTML
            <table class="data-table">
              <thead>
                <tr>
                  <th style="width:12%;">Batch/Lot</th>
                  <th style="width:10%;">Sumber</th>
                  <th style="width:7%;">Gudang</th>
                  <th style="width:8%;">Lokasi</th>
                  <th style="width:9%;">Tgl Kedaluwarsa</th>
                  <th style="width:11%;">Status Umur</th>
                  <th style="width:15%;">Sales Order / Disposisi</th>
                  <th class="num" style="width:8%;">Masuk (IN)</th>
                  <th class="num" style="width:8%;">Keluar (OUT)</th>
                  <th class="num" style="width:8%;">Saldo Akhir</th>
                  <th class="cell-center" style="width:4%;">Satuan</th>
                </tr>
              </thead>
              <tbody>{$tbody}</tbody>
            </table>
            HTML;
        }

        if ($type === self::TYPE_STOCK_BALANCES && ! empty($dataset['raw_rows']) && is_array($dataset['raw_rows'])) {
            $tbody = '';
            foreach ($dataset['raw_rows'] as $d) {
                $tbody .= '<tr>'
                    . '<td class="cell-mono">' . $this->esc((string) ($d['batch_number'] ?? '')) . '</td>'
                    . '<td>' . $this->esc((string) ($d['source_type'] ?? '')) . '</td>'
                    . '<td><div class="cell-main cell-mono">' . $this->esc((string) ($d['item_code'] ?? '')) . '</div><div class="cell-sub">' . $this->esc((string) ($d['item_name'] ?? '')) . '</div></td>'
                    . '<td><div class="cell-main cell-mono">' . $this->esc((string) ($d['warehouse_code'] ?? '')) . '</div><div class="cell-sub cell-mono">' . $this->esc((string) ($d['location_code'] ?? '')) . '</div></td>'
                    . '<td>' . $this->esc($this->formatShortDate($d['expired_date'] ?? null)) . '</td>'
                    . '<td>' . $this->esc($this->humanizeAgeStatus((string) ($d['age_status'] ?? 'AKTIF'))) . '</td>'
                    . '<td class="cell-mono">' . $this->esc((string) ($d['so_number'] ?? '-')) . '</td>'
                    . '<td>' . $this->esc($this->humanizeDisposition((string) ($d['reject_disposition'] ?? 'NONE'))) . '</td>'
                    . '<td class="num cell-mono">' . $this->esc($this->formatIdNumberPdf($d['qty_in'] ?? '0')) . '</td>'
                    . '<td class="num cell-mono">' . $this->esc($this->formatIdNumberPdf($d['qty_out'] ?? '0')) . '</td>'
                    . '<td class="num cell-mono"><strong>' . $this->esc($this->formatIdNumberPdf($d['qty_on_hand'] ?? '0')) . '</strong></td>'
                    . '<td class="cell-center cell-mono">' . $this->esc((string) ($d['unit_code'] ?? '')) . '</td>'
                    . '</tr>';
            }

            return <<<HTML
            <table class="data-table">
              <thead>
                <tr>
                  <th style="width:11%;">Batch/Lot</th>
                  <th style="width:9%;">Sumber</th>
                  <th style="width:16%;">Kode &amp; Nama Item</th>
                  <th style="width:8%;">Gudang &amp; Lokasi</th>
                  <th style="width:8%;">Tgl Kedaluwarsa</th>
                  <th style="width:10%;">Status Umur</th>
                  <th style="width:8%;">Sales Order</th>
                  <th style="width:8%;">Disposisi</th>
                  <th class="num" style="width:6%;">Masuk (IN)</th>
                  <th class="num" style="width:6%;">Keluar (OUT)</th>
                  <th class="num" style="width:6%;">Saldo Akhir</th>
                  <th class="cell-center" style="width:4%;">Satuan</th>
                </tr>
              </thead>
              <tbody>{$tbody}</tbody>
            </table>
            HTML;
        }

        if ($type === self::TYPE_EXPIRY_MONITOR && ! empty($dataset['raw_rows']) && is_array($dataset['raw_rows'])) {
            $tbody = '';
            foreach ($dataset['raw_rows'] as $r) {
                $daysRem = $r['days_remaining'] ?? ($r['days_to_expiry'] ?? null);
                $daysStr = $daysRem !== null ? (string) $daysRem : '-';
                $tbody .= '<tr>'
                    . '<td class="cell-mono">' . $this->esc((string) ($r['batch_number'] ?? '')) . '</td>'
                    . '<td><div class="cell-main cell-mono">' . $this->esc((string) ($r['item_code'] ?? '')) . '</div><div class="cell-sub">' . $this->esc((string) ($r['item_name'] ?? '')) . '</div></td>'
                    . '<td class="cell-mono">' . $this->esc((string) ($r['location_code'] ?? '')) . '</td>'
                    . '<td class="num cell-mono"><strong>' . $this->esc($this->formatIdNumberPdf($r['qty_on_hand'] ?? '0')) . '</strong></td>'
                    . '<td class="cell-center cell-mono">' . $this->esc((string) ($r['unit_code'] ?? '')) . '</td>'
                    . '<td>' . $this->esc((string) ($r['expired_date_formatted'] ?? $this->formatShortDate($r['expired_date'] ?? null))) . '</td>'
                    . '<td class="num cell-mono">' . $this->esc($daysStr) . '</td>'
                    . '<td>' . $this->esc($this->humanizeAgeStatus((string) ($r['age_status'] ?? ''))) . '</td>'
                    . '<td>' . $this->esc((string) ($r['keterangan'] ?? '-')) . '</td>'
                    . '</tr>';
            }

            return <<<HTML
            <table class="data-table">
              <thead>
                <tr>
                  <th style="width:13%;">Batch/Lot</th>
                  <th style="width:20%;">Kode &amp; Nama Bahan Baku</th>
                  <th style="width:9%;">Lokasi (WH-RM)</th>
                  <th class="num" style="width:9%;">Saldo Akhir</th>
                  <th class="cell-center" style="width:5%;">Satuan</th>
                  <th style="width:10%;">Tgl Kedaluwarsa</th>
                  <th class="num" style="width:6%;">Sisa Hari</th>
                  <th style="width:13%;">Status Umur</th>
                  <th style="width:15%;">Keterangan</th>
                </tr>
              </thead>
              <tbody>{$tbody}</tbody>
            </table>
            HTML;
        }

        // Default generic table (e.g., warehouses)
        $headers     = $dataset['headers'] ?? [];
        $rows        = $dataset['rows'] ?? [];
        $numericCols = $dataset['numeric_cols'] ?? [];

        $thHtml = '';
        foreach ($headers as $idx => $head) {
            $cls     = in_array($idx, $numericCols, true) ? ' class="num"' : '';
            $thHtml .= "<th{$cls}>" . $this->esc((string) $head) . '</th>';
        }

        $tbodyHtml = '';
        foreach ($rows as $r) {
            $tbodyHtml .= '<tr>';
            foreach ($r as $idx => $cell) {
                $cls       = in_array($idx, $numericCols, true) ? ' class="num cell-mono"' : '';
                $display   = in_array($idx, $numericCols, true) && is_numeric($cell)
                    ? $this->formatIdNumberPdf($cell)
                    : (string) $cell;
                $tbodyHtml .= "<td{$cls}>" . $this->esc($display) . '</td>';
            }
            $tbodyHtml .= '</tr>';
        }

        return "<table class=\"data-table\"><thead><tr>{$thHtml}</tr></thead><tbody>{$tbodyHtml}</tbody></table>";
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
            $docTitle   = lang('Warehouse.spbb.pdf_title_recap');
            $docCode    = (string) ($pro['pro_number'] ?? '');
            $docBadge   = lang('Warehouse.spbb.pdf_badge_recap');
            $proNumber  = $docCode !== '' ? $this->esc($docCode) : '-';
            $fgLabel    = $this->esc(trim((string) ($pro['fg_code'] ?? '') . ' • ' . (string) ($pro['fg_name'] ?? '')));
            $proCount   = (int) ($pro['spbb_count'] ?? 1);
            $minDate    = $this->formatShortDate($pro['min_posted_at'] ?? null);
            $maxDate    = $this->formatShortDate($pro['max_posted_at'] ?? null);
            $periodText = $minDate === $maxDate ? $minDate : ($minDate . ' – ' . $maxDate);
            $targetQty  = $this->esc($this->formatIdNumberPdf($pro['pro_qty_target'] ?? '0')) . ' PCS';

            $letterheadHtml = $this->renderPdfPartial('pdf/_official_letterhead.php', [
                'logoDataUri'  => $safeLogo,
                'divisionName' => lang('Warehouse.spbb.pdf_division_full'),
                'docTitle'     => $docTitle,
                'docNumber'    => $docCode,
                'docSubtitle'  => $docBadge,
            ]);

            $lblProNo    = $this->esc(lang('Warehouse.spbb.col_pro_no') . ':');
            $lblFg       = $this->esc(lang('Warehouse.spbb.pdf_fg_label'));
            $lblTarget   = $this->esc(lang('Warehouse.spbb.pdf_target_label'));
            $lblTotDocs  = $this->esc(lang('Warehouse.spbb.pdf_total_docs_label'));
            $valTotDocs  = $this->esc(lang('Warehouse.spbb.pdf_total_docs_val', ['count' => $proCount]));
            $lblPeriod   = $this->esc(lang('Warehouse.spbb.pdf_posting_period'));
            $lblOrigWh   = $this->esc(lang('Warehouse.spbb.pdf_origin_wh'));

            $summaryLeft = <<<HTML
              <div><span class="jfn-muted">{$lblProNo}</span> <strong class="jfn-mono">{$proNumber}</strong></div>
              <div><span class="jfn-muted">{$lblFg}</span> <strong>{$fgLabel}</strong></div>
              <div><span class="jfn-muted">{$lblTarget}</span> <strong>{$targetQty}</strong></div>
            HTML;

            $summaryRight = <<<HTML
              <div><span class="jfn-muted">{$lblTotDocs}</span> <strong>{$valTotDocs}</strong></div>
              <div><span class="jfn-muted">{$lblPeriod}</span> <strong>{$this->esc($periodText)}</strong></div>
              <div><span class="jfn-muted">{$lblOrigWh}</span> <strong class="jfn-mono">WH-RM</strong></div>
            HTML;

            $hSpbbType = $this->esc(lang('Warehouse.spbb.pdf_col_spbb_type'));
            $hWoLevel  = $this->esc(lang('Warehouse.spbb.col_wo_level'));
            $hRawMat   = $this->esc(lang('Warehouse.spbb.pdf_col_raw_material'));
            $hBatchExp = $this->esc(lang('Warehouse.spbb.pdf_col_batch_exp'));
            $hFlowLoc  = $this->esc(lang('Warehouse.spbb.pdf_col_flow_loc'));
            $hQtyOut   = $this->esc(lang('Warehouse.spbb.pdf_col_qty_out'));
            $hUnit     = $this->esc(lang('Warehouse.spbb.col_unit'));

            $theadHtml = <<<HTML
              <tr>
                <th style="width:4%;" class="num">No</th>
                <th style="width:16%;">{$hSpbbType}</th>
                <th style="width:12%;">{$hWoLevel}</th>
                <th style="width:20%;">{$hRawMat}</th>
                <th style="width:14%;">{$hBatchExp}</th>
                <th style="width:18%;">{$hFlowLoc}</th>
                <th style="width:9%;" class="num">{$hQtyOut}</th>
                <th style="width:7%;" class="jfn-center">{$hUnit}</th>
              </tr>
            HTML;

            $tbodyHtml = '';
            $lblParent = $this->esc(lang('Warehouse.spbb.pdf_parent_prefix'));
            foreach (($pro['consolidated_rows'] ?? []) as $idx => $crow) {
                $no         = $idx + 1;
                $cNum       = $this->esc((string) ($crow['spbb_number'] ?? ''));
                $cType      = strtoupper((string) ($crow['spbb_type'] ?? 'AWAL'));
                $parentText = ! empty($crow['parent_spbb_number'])
                    ? ' &bull; ' . $lblParent . ' ' . $this->esc((string) $crow['parent_spbb_number'])
                    : '';
                $woType     = $this->esc((string) ($crow['wo_type'] ?? ''));
                $lvlName    = $this->esc((string) ($crow['level_name'] ?? ''));
                $itemLabel  = $this->esc((string) ($crow['item_code'] ?? '') . ' • ' . (string) ($crow['item_name'] ?? ''));
                $batchNum   = $this->esc((string) ($crow['batch_number'] ?? '-'));
                $expHtml    = ! empty($crow['expired_date'])
                    ? '<div class="jfn-muted-sm">Exp: ' . $this->esc($this->formatShortDate((string) $crow['expired_date'])) . '</div>'
                    : '';
                $srcLoc     = $this->esc((string) ($crow['source_location_code'] ?? '-'));
                $dstLoc     = $this->esc((string) ($crow['dest_location_code'] ?? '-'));
                $qtyOut     = $this->esc($this->formatIdNumberPdf($crow['qty_issued'] ?? '0'));
                $unitCode   = $this->esc((string) ($crow['unit_code'] ?? ''));

                $tbodyHtml .= <<<HTML
                <tr>
                  <td class="num">{$no}</td>
                  <td>
                    <div class="jfn-mono jfn-bold">{$cNum}</div>
                    <span class="chip">{$this->esc($cType)}{$parentText}</span>
                  </td>
                  <td>
                    <div class="jfn-bold">WO-{$woType}</div>
                    <div class="jfn-muted-sm">{$lvlName}</div>
                  </td>
                  <td>{$itemLabel}</td>
                  <td>
                    <div class="jfn-mono">{$batchNum}</div>
                    {$expHtml}
                  </td>
                  <td class="jfn-mono">{$srcLoc} &#8594; {$dstLoc}</td>
                  <td class="num jfn-bold jfn-mono">{$qtyOut}</td>
                  <td class="jfn-center jfn-mono">{$unitCode}</td>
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
                    $nLabel = $this->esc(lang('Warehouse.spbb.pdf_notes_recap', ['type' => (string) ($n['spbb_type'] ?? '')]));
                    $notesHtml .= "<div><strong>{$nLabel} (<span class=\"jfn-mono\">{$nNum}</span>):</strong> {$nTxt}</div>";
                }
                $notesHtml .= '</div>';
            }

            $rawWhSign   = trim((string) ($signers['warehouse'] ?? ''));
            $rawProdSign = trim((string) ($signers['production'] ?? ''));
            $rawQcSign   = trim((string) ($signers['qc'] ?? ''));

            $proDocsForSig = ! empty($pro['spbb_documents']) ? $pro['spbb_documents'] : ($pro['consolidated_rows'] ?? []);
            $hasProdSpbb   = false;
            $hasQcSpbb     = false;
            $prodDoc       = null;
            $qcDoc         = null;

            foreach ($proDocsForSig as $dItem) {
                $dType = strtoupper(trim((string) ($dItem['spbb_type'] ?? '')));
                if ($dType === 'WO_QC') {
                    $hasQcSpbb = true;
                    if ($qcDoc === null && ! empty($dItem['requested_by'])) {
                        $qcDoc = $dItem;
                    }
                } else {
                    $hasProdSpbb = true;
                    if ($prodDoc === null && ! empty($dItem['requested_by'])) {
                        $prodDoc = $dItem;
                    }
                }
            }

            if (! $hasProdSpbb && ! $hasQcSpbb) {
                $hasProdSpbb = true;
            }

            $signWhDisplay   = $rawWhSign !== '' ? '( ' . $this->esc($rawWhSign) . ' )' : '( ............................ )';
            $signProdDisplay = $rawProdSign !== '' ? '( ' . $this->esc($rawProdSign) . ' )' : '( ............................ )';

            // Fix bug: NEVER print a production user's name in Tim QC signature column
            $qcInvalid = $rawQcSign === ''
                || strtolower($rawQcSign) === 'tim qc'
                || strtolower($rawQcSign) === 'tim quality control'
                || ($rawProdSign !== '' && strcasecmp($rawQcSign, $rawProdSign) === 0);
            $signQcDisplay = $qcInvalid ? '( ............................ )' : '( ' . $this->esc($rawQcSign) . ' )';

            $refSpbb   = ! empty($spbb) ? $spbb : (($pro['spbb_documents'][0] ?? []));
            $refId     = (int) ($refSpbb['id'] ?? $refSpbb['spbb_id'] ?? 0);
            $refNum    = (string) ($refSpbb['spbb_number'] ?? '');
            $refStatus = (string) ($refSpbb['status'] ?? '');

            $qrWhRecap = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
                'spbb_documents',
                $refId,
                'POSTED',
                ! empty($refSpbb['posted_by']) ? (int) $refSpbb['posted_by'] : null,
                ! empty($refSpbb['posted_at']) ? (string) $refSpbb['posted_at'] : null,
                $refNum,
                $refStatus,
                48
            );

            $sigColumns = [
                [
                    'label' => $this->esc(lang('Warehouse.spbb.pdf_sig_given')),
                    'unit'  => $this->esc(lang('Warehouse.spbb.pdf_sig_unit_wh')),
                    'qr'    => $qrWhRecap,
                    'name'  => $signWhDisplay,
                ],
            ];

            if ($hasProdSpbb) {
                $prodRef = $prodDoc ?? $refSpbb;
                $qrProdRecap = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
                    'spbb_documents',
                    (int) ($prodRef['id'] ?? $prodRef['spbb_id'] ?? 0),
                    'REQUESTER',
                    ! empty($prodRef['requested_by']) ? (int) $prodRef['requested_by'] : null,
                    ! empty($prodRef['created_at']) ? (string) $prodRef['created_at'] : null,
                    (string) ($prodRef['spbb_number'] ?? ''),
                    (string) ($prodRef['status'] ?? ''),
                    48
                );
                $sigColumns[] = [
                    'label' => $this->esc(lang('Warehouse.spbb.pdf_sig_received')),
                    'unit'  => $this->esc(lang('Warehouse.spbb.pdf_sig_unit_prod')),
                    'qr'    => $qrProdRecap,
                    'name'  => $signProdDisplay,
                ];
            }

            if ($hasQcSpbb) {
                $qrQcRecap = $qcDoc !== null && ! $qcInvalid
                    ? \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
                        'spbb_documents',
                        (int) ($qcDoc['id'] ?? 0),
                        'REQUESTER',
                        (int) $qcDoc['requested_by'],
                        (string) ($qcDoc['created_at'] ?? ''),
                        (string) ($qcDoc['spbb_number'] ?? ''),
                        (string) ($qcDoc['status'] ?? ''),
                        48
                    )
                    : '<div class="jfn-sig-space"></div>';

                $sigColumns[] = [
                    'label' => $this->esc(lang('Warehouse.spbb.pdf_sig_received')),
                    'unit'  => $this->esc(lang('Warehouse.spbb.pdf_sig_unit_qc')),
                    'qr'    => $qrQcRecap,
                    'name'  => $signQcDisplay,
                ];
            }

            $colWidth     = number_format(100 / count($sigColumns), 2, '.', '');
            $sigCellsHtml = '';
            foreach ($sigColumns as $col) {
                $sigCellsHtml .= <<<HTML
                    <td style="width:{$colWidth}%;">
                      <div class="jfn-sig-label">{$col['label']}</div>
                      <div class="jfn-sig-unit">{$col['unit']}</div>
                      {$col['qr']}
                      <div class="jfn-sig-line"></div>
                      <div class="jfn-sig-name">{$col['name']}</div>
                    </td>
                HTML;
            }

            $signatureHtml = <<<HTML
              <div class="jfn-keep-together">
                {$notesHtml}
                <table class="jfn-sig-table">
                  <tr>
                    {$sigCellsHtml}
                  </tr>
                </table>
              </div>
            HTML;

            $sheetsHtml = <<<HTML
              <div class="spbb-sheet">
                {$letterheadHtml}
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
                {$signatureHtml}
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
                $pageBadge   = lang('Warehouse.spbb.pdf_page_of', ['page' => $pageNo, 'total' => $totalDocs]);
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

        $stylesHtml = $this->renderPdfPartial('pdf/_official_styles.php', [
            'pageSize'     => 'A4 landscape',
            'pageMargin'   => '10mm 12mm 14mm 12mm',
            'baseFontSize' => '8.5pt',
        ]);

        return <<<HTML
        <!DOCTYPE html>
        <html lang="id">
        <head>
        <meta charset="UTF-8">
        <title>Surat Pengeluaran Bahan Baku — PT Jatim Food Nusantara</title>
        {$stylesHtml}
        <style>
          .spbb-sheet { width: 100%; }
          .spbb-sheet-break { page-break-after: always; }
          .summary-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8.5pt; }
          .summary-table td { width: 50%; vertical-align: top; padding: 2px 0; border: none; }
          .summary-table td.right { text-align: right; }
          .data-table { width: 100%; table-layout: fixed; border-collapse: collapse; border: 1px solid #CBD5E1; word-wrap: break-word; overflow-wrap: break-word; }
          .data-table thead { display: table-header-group; }
          .data-table thead th { background-color: #1E293B; color: #FFFFFF; border: 1px solid #334155; padding: 5.5px 5px; font-size: 7.8pt; font-weight: bold; text-align: left; }
          .data-table tbody td { border: 1px solid #CBD5E1; padding: 5px 5px; font-size: 7.8pt; vertical-align: top; word-wrap: break-word; }
          .data-table tbody tr:nth-child(even) { background-color: #F8FAFC; }
          .data-table tr { page-break-inside: avoid; }
          .data-table th.num, .data-table td.num { text-align: right; }
          .chip { display: inline-block; background-color: #FEF3C7; border: 1px solid #F59E0B; color: #78350F; border-radius: 3px; padding: 1px 4px; font-size: 6.8pt; font-weight: bold; margin-top: 2px; }
          .notes-box { background-color: #F8FAFC; border: 1px solid #CBD5E1; border-radius: 3px; padding: 6px 9px; margin-top: 10px; font-size: 8pt; color: #334155; page-break-inside: avoid; }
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
        $docTitle  = lang('Warehouse.spbb.pdf_title_single');
        $docCode   = (string) ($spbb['spbb_number'] ?? '');
        $spbbType  = strtoupper((string) ($spbb['spbb_type'] ?? 'AWAL'));
        $docBadge  = $spbbType === 'LANJUTAN' ? lang('Warehouse.spbb.badge_lanjutan') : lang('Warehouse.spbb.badge_awal');
        if ($pageBadge !== null) {
            $docBadge .= ' • ' . $pageBadge;
        }

        $letterheadHtml = $this->renderPdfPartial('pdf/_official_letterhead.php', [
            'logoDataUri'  => $safeLogo,
            'divisionName' => lang('Warehouse.spbb.pdf_division_full'),
            'docTitle'     => $docTitle,
            'docNumber'    => $docCode,
            'docSubtitle'  => $docBadge,
        ]);

        $proNumber = $this->esc((string) ($pro['pro_number'] ?? '-'));
        $fgLabel   = $this->esc(trim((string) ($pro['fg_code'] ?? '') . ' • ' . (string) ($pro['fg_name'] ?? '')));
        $woNumber  = $this->esc((string) ($spbb['wo_number'] ?? '-'));
        $lvlName   = $this->esc((string) ($spbb['level_name'] ?? '-'));
        $postedAt  = $this->esc($this->formatWibDateTime((string) ($spbb['posted_at'] ?? ''), false));
        $flowText  = 'WH-RM &#8594; WH-PROD';
        $lblPro    = $this->esc(lang('Warehouse.spbb.col_pro_no') . ':');
        $lblWo     = $this->esc(lang('Warehouse.spbb.col_wo_no') . ':');
        $lblParent = $this->esc(lang('Warehouse.spbb.pdf_parent_spbb'));
        $lblReq    = $this->esc(lang('Warehouse.spbb.pdf_requester'));
        $lblPostDt = $this->esc(lang('Warehouse.spbb.pdf_posting_date'));
        $lblFlow   = $this->esc(lang('Warehouse.spbb.pdf_wh_flow'));
        $lblTarget = $this->esc(lang('Warehouse.spbb.pdf_target_prod'));
        $thirdLeft = $spbbType === 'LANJUTAN'
            ? '<div><span class="jfn-muted">' . $lblParent . '</span> <strong class="jfn-mono">' . $this->esc((string) ($spbb['parent_spbb_number'] ?? '-')) . '</strong></div>'
            : '<div><span class="jfn-muted">' . $lblReq . '</span> <strong>' . $this->esc((string) ($spbb['requested_by_name'] ?? '-')) . '</strong></div>';

        $summaryLeft = <<<HTML
          <div><span class="jfn-muted">{$lblPro}</span> <strong class="jfn-mono">{$proNumber}</strong></div>
          <div><span class="jfn-muted">{$lblWo}</span> <strong class="jfn-mono">{$woNumber}</strong> ({$lvlName})</div>
          {$thirdLeft}
        HTML;

        $summaryRight = <<<HTML
          <div><span class="jfn-muted">{$lblPostDt}</span> <strong>{$postedAt}</strong></div>
          <div><span class="jfn-muted">{$lblFlow}</span> <strong class="jfn-mono">{$flowText}</strong></div>
          <div><span class="jfn-muted">{$lblTarget}</span> <strong>{$fgLabel}</strong></div>
        HTML;

        $destHead  = $this->esc(lang('Warehouse.spbb.pdf_col_dest'));
        $hRawMat   = $this->esc(lang('Warehouse.spbb.pdf_col_raw_material'));
        $hBatch    = $this->esc(lang('Warehouse.dashboard.col_batch_lot'));
        $hExpiry   = $this->esc(lang('Warehouse.spbb.col_expiry'));
        $hOrigin   = $this->esc(lang('Warehouse.spbb.pdf_col_origin'));
        $hQtyOut   = $this->esc(lang('Warehouse.spbb.pdf_col_qty_out'));
        $hUnit     = $this->esc(lang('Warehouse.spbb.col_unit'));
        $theadHtml = <<<HTML
          <tr>
            <th style="width:4%;" class="num">No</th>
            <th style="width:28%;">{$hRawMat}</th>
            <th style="width:16%;">{$hBatch}</th>
            <th style="width:12%;">{$hExpiry}</th>
            <th style="width:12%;">{$hOrigin}</th>
            <th style="width:12%;">{$destHead}</th>
            <th style="width:10%;" class="num">{$hQtyOut}</th>
            <th style="width:6%;" class="jfn-center">{$hUnit}</th>
          </tr>
        HTML;

        $tbodyHtml = '';
        foreach (($spbb['items'] ?? []) as $idx => $sitem) {
            $no       = $idx + 1;
            $itemLbl  = $this->esc((string) ($sitem['item_code'] ?? '') . ' • ' . (string) ($sitem['item_name'] ?? ''));
            $batchNum = $this->esc((string) ($sitem['batch_number'] ?? '-'));
            $expStr   = $this->esc($this->formatShortDate($sitem['expired_date'] ?? null));
            $srcLoc   = $this->esc((string) ($sitem['source_location_code'] ?? '-'));
            $dstLoc   = $this->esc((string) ($sitem['dest_location_code'] ?? '-'));
            $qtyOut   = $this->esc($this->formatIdNumberPdf($sitem['qty_issued'] ?? '0'));
            $unitCode = $this->esc((string) ($sitem['unit_code'] ?? ''));

            $tbodyHtml .= <<<HTML
            <tr>
              <td class="num">{$no}</td>
              <td>{$itemLbl}</td>
              <td class="jfn-mono">{$batchNum}</td>
              <td>{$expStr}</td>
              <td class="jfn-mono">{$srcLoc}</td>
              <td class="jfn-mono">{$dstLoc}</td>
              <td class="num jfn-bold jfn-mono">{$qtyOut}</td>
              <td class="jfn-center jfn-mono">{$unitCode}</td>
            </tr>
            HTML;
        }

        $notesHtml = '';
        if (! empty($spbb['request_notes'])) {
            $lblNote = $this->esc(lang('Warehouse.spbb.pdf_notes_issue'));
            $notesHtml = '<div class="notes-box"><strong>' . $lblNote . '</strong> '
                . $this->esc((string) $spbb['request_notes']) . '</div>';
        }

        $rawWhSign = trim((string) ($spbb['posted_by_name'] ?? $signers['warehouse'] ?? ''));
        $signWh    = $rawWhSign !== '' && $rawWhSign !== '-'
            ? '( ' . $this->esc($rawWhSign) . ' )'
            : '( ............................ )';

        $recvUnit    = $this->esc(lang('Warehouse.spbb.pdf_sig_unit_prod'));
        $rawProdName = trim((string) ($spbb['requested_by_name'] ?? $signers['production'] ?? ''));
        $signRecv    = $rawProdName !== '' && $rawProdName !== '-'
            ? '( ' . $this->esc($rawProdName) . ' )'
            : '( ............................ )';

        $spbbId     = (int) ($spbb['id'] ?? $spbb['spbb_id'] ?? 0);
        $spbbNumber = (string) ($spbb['spbb_number'] ?? '');
        $spbbStatus = (string) ($spbb['status'] ?? '');
        $qrWh = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
            'spbb_documents',
            $spbbId,
            'POSTED',
            ! empty($spbb['posted_by']) ? (int) $spbb['posted_by'] : null,
            ! empty($spbb['posted_at']) ? (string) $spbb['posted_at'] : null,
            $spbbNumber,
            $spbbStatus,
            52
        );
        $qrRecv = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
            'spbb_documents',
            $spbbId,
            'REQUESTER',
            ! empty($spbb['requested_by']) ? (int) $spbb['requested_by'] : null,
            ! empty($spbb['created_at']) ? (string) $spbb['created_at'] : null,
            $spbbNumber,
            $spbbStatus,
            52
        );

        $sigGiven    = $this->esc(lang('Warehouse.spbb.pdf_sig_given'));
        $sigUnitWh   = $this->esc(lang('Warehouse.spbb.pdf_sig_unit_wh'));
        $sigReceived = $this->esc(lang('Warehouse.spbb.pdf_sig_received'));
        $signatureHtml = <<<HTML
          <div class="jfn-keep-together">
            {$notesHtml}
            <table class="jfn-sig-table">
              <tr>
                <td style="width:50%;">
                  <div class="jfn-sig-label">{$sigGiven}</div>
                  <div class="jfn-sig-unit">{$sigUnitWh}</div>
                  {$qrWh}
                  <div class="jfn-sig-line"></div>
                  <div class="jfn-sig-name">{$signWh}</div>
                </td>
                <td style="width:50%;">
                  <div class="jfn-sig-label">{$sigReceived}</div>
                  <div class="jfn-sig-unit">{$recvUnit}</div>
                  {$qrRecv}
                  <div class="jfn-sig-line"></div>
                  <div class="jfn-sig-name">{$signRecv}</div>
                </td>
              </tr>
            </table>
          </div>
        HTML;

        return <<<HTML
          <div class="spbb-sheet{$breakClass}">
            {$letterheadHtml}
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
            {$signatureHtml}
          </div>
        HTML;
    }

    private function renderDompdf(string $html, string $orientation = 'landscape', string $footerLeft = ''): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $w      = $canvas->get_width();
        $h      = $canvas->get_height();
        $y      = $h - 24;
        $color  = [0.39, 0.45, 0.55];

        $canvas->line(28, $y - 5, $w - 28, $y - 5, [0.80, 0.84, 0.88], 0.5);
        if ($footerLeft !== '') {
            $canvas->page_text(28, $y, $footerLeft, $font, 7.2, $color);
        }
        $canvas->page_text($w - 110, $y, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.2, $color);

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

        // Skip internal technical keys from human-readable PDF filter summary
        $hiddenKeys = ['scope', 'spbb_id', 'pro_id', 'item_id', 'location_id', 'batch_id', 'sales_order_id'];

        $labelMap = [
            'warehouse_code'     => 'Gudang',
            'age_status'         => 'Status Umur',
            'age_filter'         => 'Status Umur',
            'reject_disposition' => 'Disposisi',
            'movement_type'      => 'Jenis Mutasi',
            'reference_type'     => 'Referensi',
            'start_date'         => 'Periode Awal',
            'end_date'           => 'Periode Akhir',
            'date_from'          => 'Periode Awal',
            'date_to'            => 'Periode Akhir',
            'search'             => 'Kata Kunci',
            'q'                  => 'Kata Kunci',
            'include_zero'       => 'Termasuk Saldo 0',
            'stock_filter'       => 'Status Saldo',
            'is_active'          => 'Status Aktif',
        ];

        $parts = [];
        foreach ($cleanFilters as $k => $v) {
            if (in_array($k, $hiddenKeys, true)) {
                continue;
            }
            $label = $labelMap[$k] ?? ucwords(str_replace('_', ' ', (string) $k));
            $val   = is_scalar($v) ? trim((string) $v) : json_encode($v);
            if ($val === '' || $val === false) {
                continue;
            }
            if ($k === 'age_status' || $k === 'age_filter') {
                $val = $this->humanizeAgeStatus((string) $val);
            } elseif ($k === 'reject_disposition') {
                $val = $this->humanizeDisposition((string) $val);
            } elseif ($k === 'stock_filter') {
                $val = match (strtolower((string) $val)) {
                    'stocked' => 'Ada Saldo Aktif',
                    'empty'   => 'Kosong',
                    'all'     => 'Semua',
                    default   => (string) $val,
                };
            } elseif ($k === 'include_zero') {
                $val = filter_var($val, FILTER_VALIDATE_BOOLEAN) ? 'Ya' : 'Tidak';
            } elseif ($k === 'is_active') {
                $val = filter_var($val, FILTER_VALIDATE_BOOLEAN) ? 'Aktif' : 'Nonaktif';
            }
            $parts[] = $label . ': ' . $val;
        }

        return $parts !== [] ? implode(' | ', $parts) : 'Semua data (tanpa filter khusus)';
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
            'report_type' => $exportType,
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

    /**
     * Format angka baku Indonesia untuk tampilan PDF:
     * - Nol ditampilkan sebagai '0' (tanpa empat angka nol di belakang koma)
     * - Ribuan dipisah titik '.', desimal dipisah koma ',' (2 desimal, atau 3-4 bila signifikan)
     */
    private function formatIdNumberPdf(mixed $raw): string
    {
        $numStr = trim((string) ($raw ?? '0'));
        if ($numStr === '' || ! is_numeric($numStr)) {
            return '0';
        }

        if (bccomp($numStr, '0', 4) === 0) {
            return '0';
        }

        $val   = bcadd($numStr, '0', 4);
        $isNeg = str_starts_with($val, '-');
        if ($isNeg) {
            $val = substr($val, 1);
        }

        $parts = explode('.', $val);
        $int   = number_format((int) $parts[0], 0, ',', '.');
        $frac  = $parts[1] ?? '0000';

        if (substr($frac, 2) === '00') {
            $fracFormatted = substr($frac, 0, 2);
        } else {
            $fracFormatted = rtrim($frac, '0');
        }

        return ($isNeg ? '-' : '') . $int . ',' . $fracFormatted;
    }

    private function formatIdInt(int $val): string
    {
        return number_format($val, 0, ',', '.');
    }

    private function humanizeAgeStatus(string $status): string
    {
        return match (strtolower(str_replace('-', '_', trim($status)))) {
            'all', ''      => 'Semua',
            'near_expiry'  => 'Mendekati Kedaluwarsa (<= 14 Hari)',
            'expired'      => 'Kedaluwarsa',
            'aktif', 'active' => 'Aktif / Segar',
            default        => $status,
        };
    }

    private function humanizeDisposition(string $disp): string
    {
        return match (strtolower(trim($disp))) {
            'all', ''  => 'Semua',
            'none'     => 'Tanpa Disposisi',
            'rework'   => 'Rework',
            'scrap'    => 'Scrap / Pemusnahan',
            'discount' => 'Jual Diskon',
            default    => ucwords(str_replace('_', ' ', $disp)),
        };
    }

    /**
     * Render a shared PDF partial view from app/Views/ safely in both CI4 and unit tests.
     *
     * @param array<string, mixed> $data
     */
    private function renderPdfPartial(string $relativePath, array $data = []): string
    {
        $base = defined('APPPATH')
            ? rtrim((string) APPPATH, '/\\') . DIRECTORY_SEPARATOR . 'Views'
            : dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'Views';
        $fullPath = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($relativePath, '/\\'));

        if (! is_file($fullPath)) {
            throw new \RuntimeException("Template PDF partial tidak ditemukan: {$relativePath}");
        }

        ob_start();
        $render = static function (string $__path, array $__data): void {
            extract($__data, EXTR_SKIP);
            require $__path;
        };
        $render($fullPath, $data);

        return (string) ob_get_clean();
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
