<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Libraries\ExcelExportService;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Dompdf\Dompdf;
use Dompdf\Options;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\AuditLogRepository;
use Modules\Core\Repositories\MasterLogExportRepositoryInterface;
use Throwable;

/**
 * Layanan Export Excel (.xlsx, 21 kolom lengkap) & Export PDF Master Log Activity
 * (UC-28, UC-29, FR-SYS-07*, FR-SYS-08*, NFR-SEC-09*, NFR-INT-06*, NFR-PER-02*, VAL-123..VAL-129).
 */
class MasterLogExportService
{
    public const MAX_XLSX_ROWS = 10000;
    public const MAX_CSV_ROWS  = self::MAX_XLSX_ROWS;
    public const MAX_PDF_ROWS  = 1000;

    /**
     * Peran yang diizinkan mengekspor Excel/CSV Master Log Activity.
     *
     * @var list<string>
     */
    public const ALLOWED_CSV_ROLES  = ['admin_master', 'manager_sales', 'manajemen'];
    public const ALLOWED_XLSX_ROLES = self::ALLOWED_CSV_ROLES;

    /**
     * Peran yang diizinkan mengekspor PDF Master Log Activity.
     * Catatan: Sesuai Tabel 2.4 SRS v12 dapat dikunci hanya ['manager_sales', 'manajemen']
     * bila diperlukan pengujian ketat.
     *
     * @var list<string>
     */
    public const ALLOWED_PDF_ROLES = ['admin_master', 'manager_sales', 'manajemen'];

    /**
     * Key sensitif/kredensial yang wajib disensor dari old_values, new_values, dan payload.
     *
     * @var list<string>
     */
    public const SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'pin',
        'pin_hash',
        'totp_secret',
        'totp_secret_encrypted',
        'totp_last_used_timestep',
        'otp',
        'otp_hash',
        'otp_code',
        'otp_secret',
        'recovery_code',
        'recovery_codes',
        'code_hash',
        'token',
        'remember_token',
        'session_token',
        'active_session_token',
        'access_token',
        'refresh_token',
    ];

    /**
     * Urutan baku 21 kolom CSV (seluruh 20 kolom master_log_activities + Nama Pelaku dari users.full_name).
     *
     * @var list<string>
     */
    public const CSV_HEADERS = [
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
    ];

    /**
     * @var list<string>
     */
    public const XLSX_HEADERS = self::CSV_HEADERS;

    /**
     * @var list<string>
     */
    private const FILTER_KEYS = [
        'start_date',
        'end_date',
        'domain_code',
        'event_category',
        'action',
        'status',
        'user_id',
        'role_code',
        'actor_username',
        'document_number',
        'parent_spbb_id',
        'search',
        'q',
    ];

    private MasterLogExportRepositoryInterface $repository;
    private AuditLogServiceInterface $auditLog;
    private ?string $clockNow;
    private ?string $logoPath;

    /**
     * @var (callable(string): string)|null
     */
    private $pdfRenderer;

    private ExcelExportService $excelExport;

    /**
     * @param (callable(string): string)|null $pdfRenderer
     */
    public function __construct(
        ?MasterLogExportRepositoryInterface $repository = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?string $clockNow = null,
        ?string $logoPath = null,
        ?callable $pdfRenderer = null,
        ?ExcelExportService $excelExport = null
    ) {
        $this->repository  = $repository ?? new AuditLogRepository();
        $this->auditLog    = $auditLog ?? Services::auditLog();
        $this->clockNow    = $clockNow;
        $this->logoPath    = $logoPath;
        $this->pdfRenderer = $pdfRenderer;
        $this->excelExport = $excelExport ?? new ExcelExportService();
    }

    /**
     * @param array<string, mixed>      $filters
     * @param array<string, mixed>|null $actor
     *
     * @return array{filename: string, content: string, mime: string, row_count: int, format: string, html_preview: ?string}
     */
    public function exportExcel(array $filters = [], ?array $actor = null): array
    {
        return $this->export('xlsx', $filters, $actor);
    }

    /**
     * @param array<string, mixed>      $filters
     * @param array<string, mixed>|null $actor
     *
     * @return array{filename: string, content: string, mime: string, row_count: int, format: string, html_preview: ?string}
     */
    public function exportCsv(array $filters = [], ?array $actor = null): array
    {
        return $this->export('csv', $filters, $actor);
    }

    /**
     * @param array<string, mixed>      $filters
     * @param array<string, mixed>|null $actor
     *
     * @return array{filename: string, content: string, mime: string, row_count: int, format: string, html_preview: ?string}
     */
    public function exportPdf(array $filters = [], ?array $actor = null): array
    {
        return $this->export('pdf', $filters, $actor);
    }

    /**
     * Mengekspor Master Log Activity dalam format CSV atau PDF dengan RBAC, redaksi kredensial,
     * sanitasi CSV Injection, validasi tanggal/dataset, serta pencatatan audit trail.
     *
     * @param array<string, mixed>      $filters
     * @param array<string, mixed>|null $actor
     *
     * @return array{filename: string, content: string, mime: string, row_count: int, format: string, html_preview: ?string}
     */
    public function export(string $format, array $filters = [], ?array $actor = null): array
    {
        $normalizedFormat = strtolower(trim($format === '' ? 'xlsx' : $format));
        if ($normalizedFormat === 'excel') {
            $normalizedFormat = 'xlsx';
        }
        $resolvedActor    = $this->resolveActor($actor);
        $activeFilters    = $this->extractActiveFilters($filters);

        $this->assertRbacAndFormat($normalizedFormat, $activeFilters, $resolvedActor);
        $this->assertValidDateRange($filters);

        $maxRows = $normalizedFormat === 'xlsx' ? self::MAX_XLSX_ROWS : self::MAX_PDF_ROWS;
        $result  = $this->repository->fetchForExport($activeFilters, $maxRows);
        $rows    = $result['items'] ?? [];
        $total   = (int) ($result['total'] ?? count($rows));

        if ($total === 0 || ($total <= $maxRows && $rows === [])) {
            throw DomainValidationException::unprocessable(
                'VAL-126',
                'Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.'
            );
        }

        if ($total > $maxRows || count($rows) > $maxRows) {
            throw DomainValidationException::unprocessable(
                'VAL-127',
                'Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu.'
            );
        }

        $nowWib      = $this->nowWib();
        $rowCount    = count($rows);
        $htmlPreview = null;

        if ($normalizedFormat === 'xlsx') {
            $filename = sprintf('master_log_activity_%s.xlsx', $nowWib->format('Ymd_His'));
            $content  = $this->buildXlsxContent($rows);
            $mime     = ExcelExportService::MIME_XLSX;
        } else {
            $filename    = sprintf('master_log_activity_%s.pdf', $nowWib->format('Ymd_His'));
            $htmlPreview = $this->renderPdfHtml($rows, $activeFilters, $resolvedActor, $nowWib);
            $downloader  = trim((string) ($resolvedActor['full_name'] ?: ($resolvedActor['actor_username'] ?: 'Pengguna Sistem')));
            $printedAt   = $nowWib->format('d/m/Y H:i') . ' WIB';
            $content     = $this->renderPdfBinary($htmlPreview, 'Dicetak oleh: ' . $downloader . ' • ' . $printedAt);
            $mime        = 'application/pdf';
        }

        $this->auditLog->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'SYS',
            'action'         => 'EXPORT',
            'status'         => 'SUCCESS',
            'entity_type'    => 'report_export',
            'entity_id'      => null,
            'entity_label'   => 'Master Log Activity',
            'user_id'        => $resolvedActor['user_id'],
            'actor_username' => $resolvedActor['actor_username'],
            'role_code'      => $resolvedActor['role_code'] !== '' ? $resolvedActor['role_code'] : null,
            'ip_address'     => $resolvedActor['ip_address'],
            'user_agent'     => $resolvedActor['user_agent'],
            'payload'        => [
                'format'    => strtoupper($normalizedFormat),
                'filters'   => $activeFilters,
                'row_count' => $rowCount,
                'filename'  => $filename,
            ],
        ]);

        return [
            'filename'     => $filename,
            'content'      => $content,
            'mime'         => $mime,
            'row_count'    => $rowCount,
            'format'       => strtoupper($normalizedFormat),
            'html_preview' => $htmlPreview,
        ];
    }

    /**
     * Menyensor/menghapus key rahasia secara rekursif pada old_values, new_values, dan payload.
     *
     * @param array<mixed>|string|null $data
     *
     * @return array<mixed>|string|null
     */
    public static function redactSensitiveFields(array|string|null $data): array|string|null
    {
        if ($data === null) {
            return null;
        }

        if (is_string($data)) {
            $trimmed = trim($data);
            if ($trimmed === '') {
                return '';
            }

            if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    $redacted = self::redactArrayRecursive($decoded);
                    $encoded  = json_encode($redacted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    return $encoded === false ? '{}' : $encoded;
                }
            }

            return $data;
        }

        return self::redactArrayRecursive($data);
    }

    /**
     * Sanitasi CSV/Formula Injection (NFR-SEC-09*):
     * awali dengan tanda petik tunggal (') bila sel diawali =, +, -, @, \t, atau \r.
     */
    public static function sanitizeCsvCell(string $value): string
    {
        return ExcelExportService::sanitizeCell($value);
    }

    /**
     * Merangkum perubahan old -> new serta konteks payload secara ringkas untuk tabel PDF.
     *
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     * @param array<string, mixed>|null $payload
     */
    public static function formatPdfSummary(?array $oldValues, ?array $newValues, ?array $payload): string
    {
        $cleanOld     = $oldValues !== null ? self::redactSensitiveFields($oldValues) : null;
        $cleanNew     = $newValues !== null ? self::redactSensitiveFields($newValues) : null;
        $cleanPayload = $payload !== null ? self::redactSensitiveFields($payload) : null;

        $oldArr     = is_array($cleanOld) ? $cleanOld : [];
        $newArr     = is_array($cleanNew) ? $cleanNew : [];
        $payloadArr = is_array($cleanPayload) ? $cleanPayload : [];

        $segments = [];

        if ($oldArr !== [] || $newArr !== []) {
            $keys    = array_values(array_unique(array_merge(array_keys($oldArr), array_keys($newArr))));
            $changes = [];
            foreach ($keys as $key) {
                $hasOld = array_key_exists($key, $oldArr);
                $hasNew = array_key_exists($key, $newArr);
                $oldVal = $hasOld ? self::formatSummaryScalar($oldArr[$key]) : '-';
                $newVal = $hasNew ? self::formatSummaryScalar($newArr[$key]) : '-';

                if ($hasOld && $hasNew) {
                    if ($oldVal === $newVal) {
                        continue;
                    }
                    $changes[] = "{$key}: {$oldVal} -> {$newVal}";
                } elseif ($hasNew) {
                    $changes[] = "{$key}: {$newVal}";
                } else {
                    $changes[] = "{$key}: {$oldVal} -> -";
                }
            }

            if ($changes !== []) {
                $shown = array_slice($changes, 0, 5);
                $text  = implode('; ', $shown);
                if (count($changes) > 5) {
                    $text .= ' (+' . (count($changes) - 5) . ' lainnya)';
                }
                $segments[] = 'Perubahan: ' . $text;
            }
        }

        if ($payloadArr !== []) {
            $priorityKeys = [
                'method'     => 'Metode',
                'format'     => 'Format',
                'reason'     => 'Alasan',
                'notes'      => 'Catatan',
                'warehouse'  => 'Gudang',
                'batch'      => 'Batch',
                'so_type'    => 'Tipe SO',
                'period'     => 'Periode',
                'row_count'  => 'Baris',
                'error_code' => 'Kode',
            ];

            $contextParts = [];
            foreach ($priorityKeys as $k => $label) {
                if (array_key_exists($k, $payloadArr) && $payloadArr[$k] !== null && $payloadArr[$k] !== '') {
                    $contextParts[] = $label . ': ' . self::formatSummaryScalar($payloadArr[$k]);
                }
            }

            foreach ($payloadArr as $k => $v) {
                if (array_key_exists((string) $k, $priorityKeys) || $v === null || $v === '' || $v === []) {
                    continue;
                }
                if (count($contextParts) >= 6) {
                    break;
                }
                $contextParts[] = $k . ': ' . self::formatSummaryScalar($v);
            }

            if ($contextParts !== []) {
                $segments[] = 'Konteks: ' . implode(' | ', $contextParts);
            }
        }

        if ($segments === []) {
            return '-';
        }

        return implode("\n", $segments);
    }

    /**
     * @param array<string, mixed> $activeFilters
     * @param array<string, mixed> $actor
     */
    private function assertRbacAndFormat(string $format, array $activeFilters, array $actor): void
    {
        $roleCode     = (string) ($actor['role_code'] ?? '');
        $allowedUnion = array_values(array_unique(array_merge(self::ALLOWED_CSV_ROLES, self::ALLOWED_PDF_ROLES)));

        if ($roleCode === '' || ! in_array($roleCode, $allowedUnion, true)) {
            $this->recordAccessDenied($format, $activeFilters, $actor, 'VAL-123');

            throw DomainValidationException::forbidden(
                'VAL-123',
                'Anda tidak memiliki hak akses untuk mengekspor laporan atau dokumen ini.'
            );
        }

        $allowedForFormat = match ($format) {
            'xlsx'  => self::ALLOWED_XLSX_ROLES,
            'pdf'   => self::ALLOWED_PDF_ROLES,
            default => [],
        };

        if (! in_array($roleCode, $allowedForFormat, true)) {
            $this->recordAccessDenied($format, $activeFilters, $actor, 'VAL-124');

            throw DomainValidationException::forbidden(
                'VAL-124',
                'Format ekspor ' . strtoupper($format) . ' tidak didukung atau tidak diizinkan untuk jenis dokumen dan peran Anda.'
            );
        }
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function assertValidDateRange(array $filters): void
    {
        $startDate = trim((string) ($filters['start_date'] ?? ''));
        $endDate   = trim((string) ($filters['end_date'] ?? ''));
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
     * @param list<array<string, mixed>> $rows
     */
    private function buildXlsxContent(array $rows): string
    {
        $tableRows = [];
        foreach ($rows as $row) {
            $oldJson     = $this->encodeRedactedJson($row['old_values'] ?? null, false);
            $newJson     = $this->encodeRedactedJson($row['new_values'] ?? null, false);
            $payloadJson = $this->encodeRedactedJson($row['payload'] ?? null, true);

            $tableRows[] = [
                (string) ($row['id'] ?? ''),
                $this->formatCsvWibTimestamp((string) ($row['created_at'] ?? '')),
                $row['user_id'] !== null && $row['user_id'] !== '' ? (string) $row['user_id'] : '',
                (string) ($row['actor_username'] ?? ''),
                (string) ($row['actor_full_name'] ?? ''),
                (string) ($row['role_code'] ?? ''),
                (string) ($row['domain_code'] ?? ''),
                (string) ($row['event_category'] ?? ''),
                (string) ($row['action'] ?? ''),
                (string) ($row['status'] ?? ''),
                (string) ($row['entity_type'] ?? ''),
                $row['entity_id'] !== null && $row['entity_id'] !== '' ? (string) $row['entity_id'] : '',
                (string) ($row['document_number'] ?? ''),
                (string) ($row['entity_label'] ?? ''),
                $row['parent_spbb_id'] !== null && $row['parent_spbb_id'] !== '' ? (string) $row['parent_spbb_id'] : '',
                $oldJson,
                $newJson,
                $payloadJson,
                (string) ($row['ip_address'] ?? ''),
                (string) ($row['user_agent'] ?? ''),
                (string) ($row['source'] ?? 'app'),
            ];
        }

        try {
            return $this->excelExport->generate('Master Log Activity', self::XLSX_HEADERS, $tableRows, [0, 2, 11, 14]);
        } catch (Throwable $e) {
            throw new DomainValidationException('VAL-129', 'Gagal membuat berkas ekspor. Silakan coba kembali.', 500, [], $e);
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed>       $activeFilters
     * @param array<string, mixed>       $actor
     */
    private function renderPdfHtml(
        array $rows,
        array $activeFilters,
        array $actor,
        DateTimeImmutable $nowWib
    ): string {
        try {
            $preparedRows = [];
            foreach ($rows as $r) {
                $oldArr     = $this->decodeJsonArray($r['old_values'] ?? null);
                $newArr     = $this->decodeJsonArray($r['new_values'] ?? null);
                $payloadArr = $this->decodeJsonArray($r['payload'] ?? null);

                $preparedRows[] = [
                    'id'              => (int) ($r['id'] ?? 0),
                    'created_at_wib'  => $this->formatPdfWibTimestamp((string) ($r['created_at'] ?? '')),
                    'user_id'         => $r['user_id'] !== null && $r['user_id'] !== '' ? (int) $r['user_id'] : null,
                    'actor_username'  => (string) ($r['actor_username'] ?? ''),
                    'actor_full_name' => (string) ($r['actor_full_name'] ?? ($r['actor_username'] ?: 'Sistem')),
                    'role_label'      => (string) ($r['role_name'] ?? ($r['role_code'] ?: 'Sistem')),
                    'domain_code'     => (string) ($r['domain_code'] ?? ''),
                    'event_category'  => (string) ($r['event_category'] ?? ''),
                    'action'          => (string) ($r['action'] ?? ''),
                    'status'          => (string) ($r['status'] ?? ''),
                    'document_number' => (string) ($r['document_number'] ?? ''),
                    'entity_label'    => (string) ($r['entity_label'] ?? ''),
                    'entity_type'     => (string) ($r['entity_type'] ?? ''),
                    'entity_id'       => $r['entity_id'] !== null && $r['entity_id'] !== '' ? (int) $r['entity_id'] : null,
                    'parent_spbb_id'  => $r['parent_spbb_id'] !== null && $r['parent_spbb_id'] !== '' ? (int) $r['parent_spbb_id'] : null,
                    'summary'         => self::formatPdfSummary($oldArr, $newArr, $payloadArr),
                    'ip_address'      => (string) ($r['ip_address'] ?? '-'),
                    'source'          => (string) ($r['source'] ?? 'app'),
                ];
            }

            $logoDataUri  = $this->resolveLogoDataUri();
            $filterSummary = $this->formatActiveFiltersText($activeFilters);
            $totalRows    = count($preparedRows);
            $downloader   = trim((string) ($actor['full_name'] ?: ($actor['actor_username'] ?: 'Pengguna Sistem')));
            $downloaderRole = (string) ($actor['role_name'] ?: ($actor['role_code'] ?: '-'));
            $printedAt    = $nowWib->format('d/m/Y H:i') . ' WIB';

            $viewPath = $this->resolvePdfViewPath();
            if (! is_file($viewPath)) {
                throw new \RuntimeException('Template PDF Master Log Activity tidak ditemukan.');
            }

            ob_start();
            $render = static function (string $__path, array $__data): void {
                extract($__data, EXTR_SKIP);
                require $__path;
            };
            $render($viewPath, [
                'logoDataUri'    => $logoDataUri,
                'filterSummary'  => $filterSummary,
                'totalRows'      => $totalRows,
                'downloader'     => $downloader,
                'downloaderRole' => $downloaderRole,
                'printedAt'      => $printedAt,
                'rows'           => $preparedRows,
            ]);
            $html = ob_get_clean();

            if (! is_string($html) || trim($html) === '') {
                throw new \RuntimeException('HTML template PDF kosong.');
            }

            return $html;
        } catch (Throwable $e) {
            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            $this->logError('renderPdfHtml', $e);

            throw new DomainValidationException(
                'VAL-129',
                'Gagal membuat berkas ekspor. Silakan coba kembali.',
                500,
                [],
                $e
            );
        }
    }

    private function renderPdfBinary(string $html, string $footerLeft = ''): string
    {
        try {
            if ($this->pdfRenderer !== null) {
                $binary = ($this->pdfRenderer)($html);
                if (! is_string($binary) || $binary === '') {
                    throw new \RuntimeException('Custom PDF renderer returned empty content.');
                }

                return $binary;
            }

            $options = new Options();
            $options->set('isRemoteEnabled', false);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');

            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            $canvas = $dompdf->getCanvas();
            $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
            $w      = $canvas->get_width();
            $h      = $canvas->get_height();
            $y      = $h - 24;
            $color  = [0.39, 0.45, 0.55];

            $canvas->line(28, $y - 5, $w - 28, $y - 5, [0.80, 0.84, 0.88], 0.5);
            $leftText = $footerLeft !== '' ? $footerLeft : 'PT Jatim Food Nusantara — Laporan Master Log Activity';
            $canvas->page_text(28, $y, $leftText, $font, 7.2, $color);
            $canvas->page_text($w - 110, $y, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.2, $color);

            $output = $dompdf->output();
            if (! is_string($output) || $output === '') {
                throw new \RuntimeException('Dompdf output is empty.');
            }

            return $output;
        } catch (Throwable $e) {
            $this->logError('renderPdfBinary', $e);

            throw new DomainValidationException(
                'VAL-129',
                'Gagal membuat berkas ekspor. Silakan coba kembali.',
                500,
                [],
                $e
            );
        }
    }

    private function resolvePdfViewPath(): string
    {
        if (defined('APPPATH')) {
            return rtrim((string) APPPATH, '/\\') . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'export_pdf.php';
        }

        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'export_pdf.php';
    }

    private function resolveLogoDataUri(): string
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
            $candidates[] = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo-snack-kentang.png';
        }

        foreach ($candidates as $path) {
            if (! is_file($path)) {
                continue;
            }
            $bytes = @file_get_contents($path);
            if ($bytes === false || $bytes === '') {
                continue;
            }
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
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private static function redactArrayRecursive(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $normalizedKey = is_string($key) ? strtolower(trim($key)) : '';
            if ($normalizedKey !== '' && in_array($normalizedKey, self::SENSITIVE_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::redactArrayRecursive($value);
            } elseif (is_string($value)) {
                $clean[$key] = self::redactSensitiveFields($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private static function formatSummaryScalar(mixed $value): string
    {
        if ($value === null) {
            return '-';
        }
        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }
        if (is_array($value)) {
            if ($value === []) {
                return '-';
            }
            $parts = [];
            foreach ($value as $k => $v) {
                $scalar = is_scalar($v) || $v === null ? self::formatSummaryScalar($v) : '[...]';
                $parts[] = is_int($k) ? $scalar : "{$k}={$scalar}";
                if (count($parts) >= 4) {
                    if (count($value) > 4) {
                        $parts[] = '...';
                    }
                    break;
                }
            }

            return implode(', ', $parts);
        }

        $str = trim((string) $value);
        if ($str === '') {
            return '-';
        }

        return mb_strlen($str) > 80 ? mb_substr($str, 0, 77) . '...' : $str;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonArray(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : null;
        }

        return null;
    }

    private function encodeRedactedJson(mixed $raw, bool $emptyIfEmptyArray): string
    {
        if ($raw === null || $raw === '') {
            return '';
        }

        if (is_string($raw)) {
            $redacted = self::redactSensitiveFields($raw);
            if (! is_string($redacted) || $redacted === '' || ($emptyIfEmptyArray && $redacted === '{}')) {
                return '';
            }

            return $redacted;
        }

        if (is_array($raw)) {
            $redacted = self::redactSensitiveFields($raw);
            if (! is_array($redacted) || ($emptyIfEmptyArray && $redacted === [])) {
                return '';
            }

            $encoded = json_encode($redacted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $encoded === false ? '' : $encoded;
        }

        return '';
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function extractActiveFilters(array $filters): array
    {
        $active = [];
        foreach (self::FILTER_KEYS as $key) {
            if (! array_key_exists($key, $filters)) {
                continue;
            }
            $val = trim((string) ($filters[$key] ?? ''));
            if ($val === '') {
                continue;
            }
            $active[$key] = $val;
        }

        return $active;
    }

    /**
     * @param array<string, mixed> $activeFilters
     */
    private function formatActiveFiltersText(array $activeFilters): string
    {
        if ($activeFilters === []) {
            return 'Semua data (tanpa filter khusus)';
        }

        $labels = [
            'start_date'      => 'Dari Tgl',
            'end_date'        => 'Sampai Tgl',
            'domain_code'     => 'Domain',
            'event_category'  => 'Kategori',
            'action'          => 'Aksi',
            'status'          => 'Status',
            'user_id'         => 'User ID',
            'role_code'       => 'Peran',
            'actor_username'  => 'Username',
            'document_number' => 'No. Dokumen',
            'parent_spbb_id'  => 'Parent SPBB ID',
            'search'          => 'Pencarian',
            'q'               => 'Pencarian',
        ];

        $parts = [];
        foreach ($activeFilters as $k => $v) {
            $parts[] = ($labels[$k] ?? $k) . ': ' . (string) $v;
        }

        return implode(' | ', $parts);
    }

    /**
     * @param array<string, mixed> $activeFilters
     * @param array<string, mixed> $actor
     */
    private function recordAccessDenied(string $format, array $activeFilters, array $actor, string $errorCode): void
    {
        try {
            $this->auditLog->record([
                'event_category' => 'SECURITY',
                'domain_code'    => 'SYS',
                'action'         => 'ACCESS_DENIED',
                'status'         => 'FAILED',
                'entity_type'    => 'report_export',
                'entity_id'      => null,
                'entity_label'   => 'Master Log Activity',
                'user_id'        => $actor['user_id'],
                'actor_username' => $actor['actor_username'],
                'role_code'      => $actor['role_code'] !== '' ? $actor['role_code'] : null,
                'ip_address'     => $actor['ip_address'],
                'user_agent'     => $actor['user_agent'],
                'payload'        => [
                    'requested_format' => strtoupper($format),
                    'filters'          => $activeFilters,
                    'error_code'       => $errorCode,
                ],
            ]);
        } catch (Throwable) {
            // Jangan menutupi exception 403 bila penulisan log gagal
        }
    }

    /**
     * @param array<string, mixed>|null $actor
     *
     * @return array{
     *   user_id: ?int,
     *   actor_username: ?string,
     *   full_name: ?string,
     *   role_code: string,
     *   role_name: ?string,
     *   ip_address: ?string,
     *   user_agent: ?string
     * }
     */
    private function resolveActor(?array $actor): array
    {
        if ($actor !== null) {
            return [
                'user_id'        => isset($actor['user_id']) && $actor['user_id'] !== '' ? (int) $actor['user_id'] : null,
                'actor_username' => isset($actor['actor_username'])
                    ? (string) $actor['actor_username']
                    : (isset($actor['username']) ? (string) $actor['username'] : null),
                'full_name'      => isset($actor['full_name']) ? (string) $actor['full_name'] : null,
                'role_code'      => strtolower(trim((string) ($actor['role_code'] ?? ''))),
                'role_name'      => isset($actor['role_name']) ? (string) $actor['role_name'] : null,
                'ip_address'     => isset($actor['ip_address']) ? (string) $actor['ip_address'] : null,
                'user_agent'     => isset($actor['user_agent']) ? (string) $actor['user_agent'] : null,
            ];
        }

        try {
            $session = session();

            return [
                'user_id'        => $session->get('user_id') !== null ? (int) $session->get('user_id') : null,
                'actor_username' => $session->get('username') !== null ? (string) $session->get('username') : null,
                'full_name'      => $session->get('full_name') !== null ? (string) $session->get('full_name') : null,
                'role_code'      => strtolower(trim((string) ($session->get('role_code') ?? ''))),
                'role_name'      => $session->get('role_name') !== null ? (string) $session->get('role_name') : null,
                'ip_address'     => null,
                'user_agent'     => null,
            ];
        } catch (Throwable) {
            return [
                'user_id'        => null,
                'actor_username' => null,
                'full_name'      => null,
                'role_code'      => '',
                'role_name'      => null,
                'ip_address'     => null,
                'user_agent'     => null,
            ];
        }
    }

    private function nowWib(): DateTimeImmutable
    {
        $tz = \App\Libraries\AppClock::timezone();
        if ($this->clockNow !== null && trim($this->clockNow) !== '') {
            return (new DateTimeImmutable(trim($this->clockNow), $tz))->setTimezone($tz);
        }

        return \App\Libraries\AppClock::nowWib();
    }

    private function formatCsvWibTimestamp(string $timestamp): string
    {
        return \App\Libraries\AppClock::formatDisplayWib($timestamp, 'Y-m-d H:i:s P', $timestamp);
    }

    private function formatPdfWibTimestamp(string $timestamp): string
    {
        return \App\Libraries\AppClock::formatDisplayWib($timestamp, 'd/m/Y H:i:s', '-');
    }

    private function logError(string $context, Throwable $e): void
    {
        if (function_exists('log_message')) {
            log_message('error', '[MasterLogExportService::{context}] {message}', [
                'context' => $context,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
