<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Libraries\ExcelExportService;
use App\Modules\D1\Services\D1PdfExportService;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\MasterDataExportRepositoryInterface;
use Modules\Core\Repositories\PgMasterDataExportRepository;
use Modules\Core\Traits\CsvSanitizerTrait;

/**
 * Layanan Export Excel (.xlsx) & PDF Master Data Terpadu (UC-29, Tabel 2.4, FR-SYS-07*, FR-SYS-08*, NFR-SEC-09*, VAL-123..VAL-129).
 */
class MasterDataExportService
{
    use CsvSanitizerTrait;

    public const MAX_XLSX_ROWS = 10000;
    public const MAX_CSV_ROWS  = self::MAX_XLSX_ROWS;

    /**
     * @var list<string>
     */
    public const SUPPORTED_TYPES = [
        'users',
        'roles',
        'units',
        'unit_conversions',
        'customers',
        'items',
        'selling_prices',
        'discount_schemes',
        'reject_prices',
        'warehouses',
        'standard_costs',
        'qc_parameters',
    ];

    /**
     * Kolom sensitif/kredensial yang dilarang keras muncul pada ekspor CSV (FR-SYS-08*, NFR-SEC-09*).
     *
     * @var list<string>
     */
    public const FORBIDDEN_SENSITIVE_FIELDS = [
        'password',
        'password_hash',
        'pin',
        'pin_hash',
        'otp',
        'otp_hash',
        'otp_code',
        'otp_secret',
        'totp_secret',
        'totp_secret_encrypted',
        'totp_last_used_timestep',
        'code_hash',
        'recovery_code',
        'recovery_codes',
        'remember_token',
        'active_session_token',
    ];

    /**
     * Matriks RBAC & format ekspor master data sesuai SRS v11 Tabel 2.4.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const ROLE_EXPORT_MATRIX = [
        'admin_master' => [
            'users'            => ['xlsx'],
            'roles'            => ['xlsx'],
            'units'            => ['xlsx'],
            'unit_conversions' => ['xlsx'],
            'customers'        => ['xlsx'],
            'items'            => ['xlsx'],
            'selling_prices'   => ['xlsx'],
            'discount_schemes' => ['xlsx'],
            'reject_prices'    => ['xlsx'],
            'warehouses'       => ['xlsx'],
            'standard_costs'   => ['xlsx'],
            'qc_parameters'    => ['xlsx'],
        ],
        'manager_sales' => [
            'customers'        => ['xlsx', 'pdf'],
            'items'            => ['xlsx', 'pdf'],
            'unit_conversions' => ['xlsx', 'pdf'],
            'selling_prices'   => ['xlsx', 'pdf'],
            'discount_schemes' => ['xlsx', 'pdf'],
            'reject_prices'    => ['xlsx', 'pdf'],
        ],
        'manajemen' => [
            'customers'        => ['xlsx', 'pdf'],
            'items'            => ['xlsx', 'pdf'],
            'unit_conversions' => ['xlsx', 'pdf'],
            'selling_prices'   => ['xlsx', 'pdf'],
            'discount_schemes' => ['xlsx', 'pdf'],
            'reject_prices'    => ['xlsx', 'pdf'],
        ],
        'sales' => [
            'customers'        => ['xlsx', 'pdf'],
            'items'            => ['xlsx', 'pdf'],
            'unit_conversions' => ['xlsx', 'pdf'],
            'selling_prices'   => ['xlsx', 'pdf'],
            'discount_schemes' => ['xlsx', 'pdf'],
            'reject_prices'    => ['xlsx', 'pdf'],
        ],
        'ppic_manager' => [
            'warehouses'     => ['xlsx'],
            'standard_costs' => ['xlsx'],
        ],
        'warehouse' => [
            'warehouses' => ['xlsx'],
        ],
        'qc_inspector' => [
            'qc_parameters' => ['xlsx'],
        ],
    ];

    /**
     * @var array<string, string>
     */
    private const ENTITY_LABELS = [
        'users'            => 'Master Pengguna',
        'roles'            => 'Level & Hak Akses',
        'units'            => 'Master Satuan (UoM)',
        'unit_conversions' => 'Konversi Satuan Jual FG',
        'customers'        => 'Master Customer',
        'items'            => 'Master Item Terpadu',
        'selling_prices'   => 'Margin Jual Standar',
        'discount_schemes' => 'Skema Diskon Bertingkat',
        'reject_prices'    => 'Harga Khusus Reject',
        'warehouses'       => 'Master Gudang & Lokasi',
        'standard_costs'   => 'Harga Standar Item (RM & Jasa)',
        'qc_parameters'    => 'Master Parameter QC',
    ];

    private MasterDataExportRepositoryInterface $repository;
    private AuditLogServiceInterface $auditLog;
    private ?string $clockNow;
    private ExcelExportService $excelExport;

    public function __construct(
        ?MasterDataExportRepositoryInterface $repository = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?string $clockNow = null,
        ?ExcelExportService $excelExport = null
    ) {
        $this->repository  = $repository ?? new PgMasterDataExportRepository();
        $this->auditLog    = $auditLog ?? Services::auditLog();
        $this->clockNow    = $clockNow;
        $this->excelExport = $excelExport ?? new ExcelExportService();
    }

    /**
     * @param array<string, mixed>      $filters
     * @param array<string, mixed>|null $actor
     *
     * @return array{filename: string, content: string, mime: string, row_count: int, type: string, format: string}
     */
    public function export(
        string $type,
        string $format = 'xlsx',
        array $filters = [],
        ?array $actor = null
    ): array {
        $normalizedType   = strtolower(trim($type));
        $normalizedFormat = strtolower(trim($format === '' ? 'xlsx' : $format));
        if ($normalizedFormat === 'excel') {
            $normalizedFormat = 'xlsx';
        }
        $resolvedActor    = $this->resolveActor($actor);

        if (! in_array($normalizedType, self::SUPPORTED_TYPES, true)) {
            throw DomainValidationException::badRequest(
                'VAL-124',
                'Jenis data master tidak dikenali.'
            );
        }

        $label    = self::ENTITY_LABELS[$normalizedType] ?? $normalizedType;
        $roleCode = (string) ($resolvedActor['role_code'] ?? '');

        // VAL-123: Validasi hak akses peran terhadap jenis master data (Tabel 2.4)
        $roleMap = self::ROLE_EXPORT_MATRIX[$roleCode] ?? [];
        if ($roleCode === '' || ! array_key_exists($normalizedType, $roleMap)) {
            $this->recordAccessDenied($normalizedType, $normalizedFormat, $label, $resolvedActor, 'VAL-123', []);

            throw DomainValidationException::forbidden(
                'VAL-123',
                'Anda tidak memiliki hak akses untuk mengekspor laporan atau dokumen ini.'
            );
        }

        // VAL-124: Validasi format ekspor yang diizinkan (admin_master hanya boleh CSV; PDF wajib 403)
        $allowedFormats = $roleMap[$normalizedType];
        if (! in_array($normalizedFormat, $allowedFormats, true)) {
            $this->recordAccessDenied($normalizedType, $normalizedFormat, $label, $resolvedActor, 'VAL-124', $allowedFormats);

            throw DomainValidationException::forbidden(
                'VAL-124',
                'Format ekspor ' . strtoupper($normalizedFormat) . ' tidak didukung atau tidak diizinkan untuk jenis dokumen dan peran Anda.'
            );
        }

        // VAL-125: Validasi rentang tanggal bila filter tanggal digunakan
        $startDate = trim((string) ($filters['start_date'] ?? $filters['date_from'] ?? ''));
        $endDate   = trim((string) ($filters['end_date'] ?? $filters['date_to'] ?? ''));
        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            throw DomainValidationException::unprocessable(
                'VAL-125',
                'Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.'
            );
        }

        $rows = $this->repository->fetchRows($normalizedType, $filters, self::MAX_XLSX_ROWS + 1);

        // VAL-126: Dataset kosong
        if ($rows === []) {
            throw DomainValidationException::unprocessable(
                'VAL-126',
                'Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.'
            );
        }

        // VAL-127: Batas maksimum 10.000 baris Excel
        if (count($rows) > self::MAX_XLSX_ROWS) {
            throw DomainValidationException::unprocessable(
                'VAL-127',
                'Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu.'
            );
        }

        [$headers, $mappedRows] = $this->mapDataset($normalizedType, $rows);

        $now           = $this->now();
        $activeFilters = array_filter(
            $filters,
            static fn($v): bool => $v !== null && $v !== ''
        );

        if ($normalizedFormat === 'pdf') {
            $pdfRows = array_slice($mappedRows, 0, D1PdfExportService::MAX_PDF_ROWS);
            $content = D1PdfExportService::renderTablePdf([
                'title'           => $label,
                'subtitle'        => 'Rekap Data ' . $label,
                'division'        => D1PdfExportService::resolveDivisionByRole($roleCode),
                'filter_label'    => D1PdfExportService::formatFilterLabel($activeFilters),
                'headers'         => $headers,
                'rows'            => $pdfRows,
                'downloader_name' => (string) ($resolvedActor['actor_username'] ?: D1PdfExportService::resolveDownloaderName()),
            ]);

            $filename = sprintf('master_%s_%s.pdf', $normalizedType, $now->format('Ymd_His'));

            $this->auditLog->record([
                'event_category' => 'EXPORT',
                'domain_code'    => 'SYS',
                'action'         => 'EXPORT',
                'status'         => 'SUCCESS',
                'entity_type'    => $normalizedType,
                'entity_label'   => 'Export PDF ' . $label,
                'user_id'        => $resolvedActor['user_id'],
                'actor_username' => $resolvedActor['actor_username'],
                'role_code'      => $resolvedActor['role_code'],
                'ip_address'     => $resolvedActor['ip_address'],
                'payload'        => [
                    'master_type' => $normalizedType,
                    'format'      => 'PDF',
                    'filename'    => $filename,
                    'row_count'   => count($pdfRows),
                    'filters'     => $activeFilters,
                ],
            ]);

            return [
                'filename'  => $filename,
                'content'   => $content,
                'mime'      => 'application/pdf',
                'row_count' => count($pdfRows),
                'type'      => $normalizedType,
                'format'    => 'PDF',
            ];
        }

        try {
            $content = $this->excelExport->generate(
                $label,
                $headers,
                $mappedRows,
                $this->numericColumnsForType($normalizedType)
            );
        } catch (\Throwable $e) {
            throw new DomainValidationException('VAL-129', 'Gagal membuat berkas ekspor. Silakan coba kembali.', 500, [], $e);
        }

        $filename = sprintf('master_%s_%s.xlsx', $normalizedType, $now->format('Ymd_His'));

        $this->auditLog->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'SYS',
            'action'         => 'EXPORT',
            'status'         => 'SUCCESS',
            'entity_type'    => $normalizedType,
            'entity_label'   => 'Export Excel ' . $label,
            'user_id'        => $resolvedActor['user_id'],
            'actor_username' => $resolvedActor['actor_username'],
            'role_code'      => $resolvedActor['role_code'],
            'ip_address'     => $resolvedActor['ip_address'],
            'payload'        => [
                'master_type' => $normalizedType,
                'format'      => 'XLSX',
                'filename'    => $filename,
                'row_count'   => count($mappedRows),
                'filters'     => $activeFilters,
            ],
        ]);

        return [
            'filename'  => $filename,
            'content'   => $content,
            'mime'      => ExcelExportService::MIME_XLSX,
            'row_count' => count($mappedRows),
            'type'      => $normalizedType,
            'format'    => 'XLSX',
        ];
    }

    /**
     * Indeks kolom 0-based yang diformat sebagai angka (TYPE_NUMERIC) di Excel.
     * Kolom kode master, nomor telepon/kontak, dan deskripsi tier tetap dipaksa TYPE_STRING.
     *
     * @return list<int>
     */
    private function numericColumnsForType(string $type): array
    {
        return match ($type) {
            'users'            => [0],
            'roles'            => [0, 4, 5],
            'units'            => [0, 4],
            'unit_conversions' => [0, 4],
            'customers'        => [0],
            'items'            => [0],
            'selling_prices'   => [0, 4],
            'discount_schemes' => [0, 4, 6],
            'reject_prices'    => [0, 4],
            'warehouses'       => [],
            'standard_costs'   => [0, 5],
            'qc_parameters'    => [4, 5],
            default            => [],
        };
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapDataset(string $type, array $rows): array
    {
        $cleanRows = array_map([$this, 'stripSensitiveFields'], $rows);

        return match ($type) {
            'users'            => $this->mapUsers($cleanRows),
            'roles'            => $this->mapRoles($cleanRows),
            'units'            => $this->mapUnits($cleanRows),
            'unit_conversions' => $this->mapUnitConversions($cleanRows),
            'customers'        => $this->mapCustomers($cleanRows),
            'items'            => $this->mapItems($cleanRows),
            'selling_prices'   => $this->mapSellingPrices($cleanRows),
            'discount_schemes' => $this->mapDiscountSchemes($cleanRows),
            'reject_prices'    => $this->mapRejectPrices($cleanRows),
            'warehouses'       => $this->mapWarehouses($cleanRows),
            'standard_costs'   => $this->mapStandardCosts($cleanRows),
            'qc_parameters'    => $this->mapQcParameters($cleanRows),
            default            => [[], []],
        };
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function stripSensitiveFields(array $row): array
    {
        foreach (self::FORBIDDEN_SENSITIVE_FIELDS as $sensitiveKey) {
            unset($row[$sensitiveKey]);
        }

        return $row;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapUsers(array $rows): array
    {
        $headers = ['ID', 'Nama Lengkap', 'Username', 'Email Aktif', 'Kode Peran', 'Nama Peran', 'Status MFA', 'TOTP Aktif', 'Status Akun', 'Login Terakhir'];
        $mapped  = [];
        foreach ($rows as $r) {
            $mapped[] = [
                (int) ($r['id'] ?? 0),
                (string) ($r['full_name'] ?? ''),
                (string) ($r['username'] ?? ''),
                (string) ($r['email'] ?? ''),
                (string) ($r['role_code'] ?? ''),
                (string) ($r['role_name'] ?? ''),
                $this->toBool($r['mfa_enabled'] ?? false) ? 'Aktif' : 'Belum Set PIN',
                ! empty($r['totp_enabled_at']) ? 'Ya' : 'Tidak',
                $this->toBool($r['is_active'] ?? false) ? 'Aktif' : 'Nonaktif',
                (string) ($r['last_login_at'] ?? '-'),
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapRoles(array $rows): array
    {
        $headers = ['ID', 'Kode Peran', 'Nama Peran', 'Deskripsi', 'Jumlah Pengguna', 'Jumlah Hak Akses Aktif'];
        $mapped  = [];
        foreach ($rows as $r) {
            $mapped[] = [
                (int) ($r['id'] ?? 0),
                (string) ($r['code'] ?? ''),
                (string) ($r['name'] ?? ''),
                (string) ($r['description'] ?? '-'),
                (int) ($r['user_count'] ?? 0),
                (int) ($r['perm_count'] ?? 0),
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapUnits(array $rows): array
    {
        $headers = ['ID', 'Kode Satuan', 'Nama Satuan', 'Keterangan', 'Jumlah Item Terkait', 'Status'];
        $mapped  = [];
        foreach ($rows as $r) {
            $mapped[] = [
                (int) ($r['id'] ?? 0),
                (string) ($r['code'] ?? ''),
                (string) ($r['name'] ?? ''),
                (string) ($r['description'] ?? '-'),
                (int) ($r['item_count'] ?? 0),
                $this->toBool($r['is_active'] ?? false) ? 'Aktif' : 'Nonaktif',
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapUnitConversions(array $rows): array
    {
        $headers = ['ID', 'Kode FG', 'Nama Barang Jadi', 'Satuan Jual', 'Faktor Konversi', 'Satuan Dasar', 'Default Jual', 'Status'];
        $mapped  = [];
        foreach ($rows as $r) {
            $mapped[] = [
                (int) ($r['id'] ?? 0),
                (string) ($r['item_code'] ?? ''),
                (string) ($r['item_name'] ?? ''),
                (string) ($r['sales_unit_code'] ?? ''),
                $this->formatDecimal($r['conversion_factor'] ?? '0', 4),
                (string) ($r['base_unit_code'] ?? 'PCS'),
                $this->toBool($r['is_default_sales'] ?? false) ? 'Default' : '-',
                $this->toBool($r['is_active'] ?? false) ? 'Aktif' : 'Nonaktif',
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapCustomers(array $rows): array
    {
        $headers = ['ID', 'Kode Customer', 'Nama Customer', 'Kontak / Telepon', 'Alamat Pengiriman', 'Status'];
        $mapped  = [];
        foreach ($rows as $r) {
            $mapped[] = [
                (int) ($r['id'] ?? 0),
                (string) ($r['code'] ?? ''),
                (string) ($r['name'] ?? ''),
                (string) ($r['contact_info'] ?? ''),
                (string) ($r['shipping_address'] ?? ''),
                $this->toBool($r['is_active'] ?? false) ? 'Aktif' : 'Nonaktif',
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapItems(array $rows): array
    {
        $headers = ['ID', 'Kode Item', 'Nama Item', 'Tipe Item', 'Satuan Dasar', 'Status'];
        $mapped  = [];
        foreach ($rows as $r) {
            $mapped[] = [
                (int) ($r['id'] ?? 0),
                (string) ($r['code'] ?? ''),
                (string) ($r['name'] ?? ''),
                (string) ($r['item_type'] ?? ''),
                (string) ($r['unit_code'] ?? ''),
                $this->toBool($r['is_active'] ?? false) ? 'Aktif' : 'Nonaktif',
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapSellingPrices(array $rows): array
    {
        $headers = ['ID', 'Kode FG', 'Nama Barang Jadi', 'Satuan Dasar', 'Margin Standar (%)', 'Tanggal Berlaku', 'Status'];
        $mapped  = [];
        foreach ($rows as $r) {
            $mapped[] = [
                (int) ($r['id'] ?? 0),
                (string) ($r['item_code'] ?? ''),
                (string) ($r['item_name'] ?? ''),
                (string) ($r['unit_code'] ?? 'PCS'),
                $this->formatDecimal($r['standard_margin_pct'] ?? '0', 2),
                (string) ($r['effective_date'] ?? ''),
                $this->toBool($r['is_active'] ?? false) ? 'Aktif' : 'Nonaktif',
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapDiscountSchemes(array $rows): array
    {
        $headers = ['ID', 'Nama Skema', 'Target Item FG', 'Metode Tier', 'Jumlah Tier', 'Ringkasan Tier (PCS)', 'Margin Minimum (%)', 'Status'];
        $mapped  = [];
        foreach ($rows as $r) {
            $tiers = $r['tiers'] ?? [];
            if (is_string($tiers)) {
                $decoded = json_decode($tiers, true);
                $tiers   = is_array($decoded) ? $decoded : [];
            }
            if (! is_array($tiers)) {
                $tiers = [];
            }

            $tierLabels = [];
            foreach ($tiers as $tier) {
                if (! is_array($tier)) {
                    continue;
                }
                $minQty = $tier['min_qty'] ?? $tier['min_qty_base'] ?? 0;
                $maxQty = $tier['max_qty'] ?? $tier['max_qty_base'] ?? null;
                $pct    = $tier['discount_pct'] ?? 0;
                $range  = $maxQty === null || $maxQty === '' ? ($minQty . '+') : ($minQty . '-' . $maxQty);
                $tierLabels[] = $range . ' PCS: ' . $pct . '%';
            }

            $target = ! empty($r['item_id'])
                ? trim((string) ($r['item_code'] ?? '') . ' - ' . (string) ($r['item_name'] ?? ''))
                : 'Global - Semua FG';

            $mapped[] = [
                (int) ($r['id'] ?? 0),
                (string) ($r['name'] ?? ''),
                $target,
                (string) ($r['method'] ?? ''),
                count($tiers),
                $tierLabels === [] ? '-' : implode(' | ', $tierLabels),
                $this->formatDecimal($r['min_margin_pct'] ?? '0', 2),
                $this->toBool($r['is_active'] ?? false) ? 'Aktif' : 'Nonaktif',
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapRejectPrices(array $rows): array
    {
        $headers = ['ID', 'Kode FG', 'Nama Barang Jadi', 'Satuan Dasar', 'Harga Khusus Reject (Rp/PCS)', 'Diperbarui', 'Status'];
        $mapped  = [];
        foreach ($rows as $r) {
            $mapped[] = [
                (int) ($r['id'] ?? 0),
                (string) ($r['item_code'] ?? ''),
                (string) ($r['item_name'] ?? ''),
                (string) ($r['unit_code'] ?? 'PCS'),
                $this->formatDecimal($r['reject_price'] ?? '0', 2),
                (string) ($r['updated_at'] ?? ''),
                $this->toBool($r['is_active'] ?? false) ? 'Aktif' : 'Nonaktif',
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapWarehouses(array $rows): array
    {
        $headers = ['Kode Gudang', 'Nama Gudang', 'Status Gudang', 'Kode Lokasi', 'Nama Lokasi', 'Status Lokasi'];
        $mapped  = [];
        foreach ($rows as $r) {
            $hasLoc = ! empty($r['location_code']);
            $mapped[] = [
                (string) ($r['warehouse_code'] ?? ''),
                (string) ($r['warehouse_name'] ?? ''),
                $this->toBool($r['warehouse_active'] ?? false) ? 'Aktif' : 'Nonaktif',
                $hasLoc ? (string) $r['location_code'] : '-',
                $hasLoc ? (string) ($r['location_name'] ?? '-') : '-',
                $hasLoc ? ($this->toBool($r['location_active'] ?? false) ? 'Aktif' : 'Nonaktif') : '-',
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapStandardCosts(array $rows): array
    {
        $headers = ['ID', 'Kode Item', 'Nama Item', 'Tipe', 'Satuan Dasar', 'Harga / Tarif Standar (Rp)', 'Tanggal Berlaku', 'Diperbarui Oleh', 'Status'];
        $mapped  = [];
        foreach ($rows as $r) {
            $mapped[] = [
                (int) ($r['id'] ?? 0),
                (string) ($r['item_code'] ?? ''),
                (string) ($r['item_name'] ?? ''),
                (string) ($r['item_type'] ?? ''),
                (string) ($r['unit_code'] ?? ''),
                $this->formatDecimal($r['standard_cost'] ?? '0', 2),
                (string) ($r['effective_date'] ?? ''),
                (string) ($r['actor_name'] ?? '-'),
                $this->toBool($r['is_active'] ?? false) ? 'Aktif' : 'Riwayat',
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function mapQcParameters(array $rows): array
    {
        $headers = ['Kode', 'Nama Parameter', 'Tahap Inspeksi', 'Tipe Uji', 'Nilai Minimum', 'Nilai Maksimum', 'Satuan Uji', 'Label Lulus', 'Label Gagal', 'Sifat', 'Status'];
        $mapped  = [];
        foreach ($rows as $r) {
            $mapped[] = [
                (string) ($r['code'] ?? ''),
                (string) ($r['name'] ?? ''),
                (string) ($r['inspection_stage'] ?? ''),
                (string) ($r['data_type'] ?? ''),
                $r['min_value'] !== null && $r['min_value'] !== '' ? (string) $r['min_value'] : '-',
                $r['max_value'] !== null && $r['max_value'] !== '' ? (string) $r['max_value'] : '-',
                (string) ($r['unit_label'] ?? '-'),
                (string) ($r['pass_label'] ?? '-'),
                (string) ($r['fail_label'] ?? '-'),
                $this->toBool($r['is_mandatory'] ?? false) ? 'Wajib' : 'Opsional',
                $this->toBool($r['is_active'] ?? false) ? 'Aktif' : 'Nonaktif',
            ];
        }

        return [$headers, $mapped];
    }

    /**
     * @param array<string, mixed> $actor
     * @param list<string>         $allowedFormats
     */
    private function recordAccessDenied(
        string $type,
        string $requestedFormat,
        string $label,
        array $actor,
        string $errorCode,
        array $allowedFormats
    ): void {
        try {
            $this->auditLog->record([
                'event_category' => 'SECURITY',
                'domain_code'    => 'SYS',
                'action'         => 'ACCESS_DENIED',
                'status'         => 'FAILED',
                'entity_type'    => $type,
                'entity_label'   => 'Penolakan Ekspor ' . strtoupper($requestedFormat) . ' — ' . $label,
                'user_id'        => $actor['user_id'],
                'actor_username' => $actor['actor_username'],
                'role_code'      => $actor['role_code'] !== '' ? $actor['role_code'] : null,
                'ip_address'     => $actor['ip_address'],
                'payload'        => [
                    'master_type'      => $type,
                    'requested_format' => strtoupper($requestedFormat),
                    'allowed_formats'  => array_map('strtoupper', $allowedFormats),
                    'error_code'       => $errorCode,
                ],
            ]);
        } catch (\Throwable) {
            // Never mask the 403 DomainValidationException if audit write fails
        }
    }

    /**
     * @param array<string, mixed>|null $actor
     *
     * @return array{user_id: ?int, actor_username: ?string, role_code: string, ip_address: ?string}
     */
    private function resolveActor(?array $actor): array
    {
        if ($actor !== null) {
            return [
                'user_id'        => isset($actor['user_id']) ? (int) $actor['user_id'] : null,
                'actor_username' => isset($actor['actor_username'])
                    ? (string) $actor['actor_username']
                    : (isset($actor['username']) ? (string) $actor['username'] : null),
                'role_code'      => strtolower(trim((string) ($actor['role_code'] ?? ''))),
                'ip_address'     => isset($actor['ip_address']) ? (string) $actor['ip_address'] : null,
            ];
        }

        try {
            $session = session();

            return [
                'user_id'        => $session->get('user_id') !== null ? (int) $session->get('user_id') : null,
                'actor_username' => $session->get('username') !== null ? (string) $session->get('username') : null,
                'role_code'      => strtolower(trim((string) ($session->get('role_code') ?? ''))),
                'ip_address'     => null,
            ];
        } catch (\Throwable) {
            return [
                'user_id'        => null,
                'actor_username' => null,
                'role_code'      => '',
                'ip_address'     => null,
            ];
        }
    }

    private function formatDecimal(mixed $raw, int $scale): string
    {
        $normalized = str_replace(',', '.', trim((string) $raw));
        if ($normalized === '' || ! is_numeric($normalized)) {
            return bcadd('0', '0', $scale);
        }

        return bcadd($normalized, '0', $scale);
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
    }

    private function now(): DateTimeImmutable
    {
        $tz = \App\Libraries\AppClock::timezone();
        if ($this->clockNow !== null && trim($this->clockNow) !== '') {
            return (new DateTimeImmutable(trim($this->clockNow), $tz))->setTimezone($tz);
        }

        return \App\Libraries\AppClock::nowWib();
    }
}
