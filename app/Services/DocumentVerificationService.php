<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\AppClock;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Layanan penerbitan arsip PDF resmi (non-publik) & verifikasi keaslian SHA-256
 * lintas domain (D1, D2, D4):
 * - D1: sales_orders, sales_returns
 * - D2: spbb_documents
 * - D4: delivery_orders, inspection_reports, wo_qc_inspections, return_inspections
 *
 * - File PDF disimpan di writable/uploads/verified_pdfs/ (di luar folder public).
 * - Unduhan ulang mengembalikan file yang sama selama fingerprint data tidak berubah.
 * - Jika data dokumen berubah, versi baru diterbitkan dan hash lama diganti (otomatis tidak berlaku).
 */
final class DocumentVerificationService
{
    public const ALLOWED_ROLES = [
        'manager_sales',
        'manajemen',
    ];

    public const MAX_UPLOAD_BYTES = 5 * 1024 * 1024; // 5 MB

    public const STORAGE_SUBDIR = 'uploads/verified_pdfs';

    public const SUPPORTED_ENTITIES = [
        'sales_orders',
        'sales_returns',
        'spbb_documents',
        'production_orders',
        'delivery_orders',
        'inspection_reports',
        'wo_qc_inspections',
        'return_inspections',
    ];

    /** @var array<string, array{doc_col: string, label: string}> */
    private const ENTITY_META = [
        'sales_orders'       => ['doc_col' => 'so_number', 'label' => 'Sales Order'],
        'sales_returns'      => ['doc_col' => 'return_number', 'label' => 'Retur Penjualan'],
        'spbb_documents'     => ['doc_col' => 'spbb_number', 'label' => 'Surat Pengeluaran Bahan Baku (SPBB)'],
        'production_orders'  => ['doc_col' => 'pro_number', 'label' => 'Rekap SPBB per PRO'],
        'delivery_orders'    => ['doc_col' => 'do_number', 'label' => 'Surat Jalan / Delivery Order (DO)'],
        'inspection_reports' => ['doc_col' => 'ir_number', 'label' => 'Inspection Report Akhir (IR)'],
        'wo_qc_inspections'  => ['doc_col' => 'inspection_number', 'label' => 'Inspeksi QC Lini WO'],
        'return_inspections' => ['doc_col' => 'ir_return_number', 'label' => 'Inspeksi Retur (QC)'],
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public static function isAuthorizedRole(string $roleCode): bool
    {
        return in_array(strtolower(trim($roleCode)), self::ALLOWED_ROLES, true);
    }

    /**
     * @param array<string, mixed> $canonicalData
     */
    public static function computeDataFingerprint(array $canonicalData): string
    {
        ksort($canonicalData);
        $json = json_encode($canonicalData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', (string) $json);
    }

    /**
     * Ambil file PDF tersimpan jika data belum berubah & file masih utuh;
     * jika belum pernah diterbitkan atau data berubah, generate versi baru dan simpan hash.
     *
     * @param array<string, mixed> $canonicalData
     * @param callable(): string   $pdfGenerator
     * @return array{
     *   bytes: string,
     *   sha256: string,
     *   path: string,
     *   issued_at: string,
     *   issued_by: ?int,
     *   regenerated: bool
     * }
     */
    public function issueOrGetPdf(
        string $entityType,
        int $entityId,
        string $docNumber,
        array $canonicalData,
        callable $pdfGenerator,
        ?int $actorUserId = null
    ): array {
        $normEntity = strtolower(trim($entityType));
        if (! in_array($normEntity, self::SUPPORTED_ENTITIES, true)) {
            throw new \InvalidArgumentException('Jenis dokumen tidak didukung untuk verifikasi PDF.');
        }

        $hasCols     = $this->db->fieldExists('pdf_sha256', $normEntity);
        $fingerprint = self::computeDataFingerprint($canonicalData);

        if (! $hasCols) {
            $bytes = $pdfGenerator();

            return [
                'bytes'       => $bytes,
                'sha256'      => hash('sha256', $bytes),
                'path'        => '',
                'issued_at'   => AppClock::dbNowWib(),
                'issued_by'   => $actorUserId,
                'regenerated' => true,
            ];
        }

        $existing = $this->db->query(
            "SELECT pdf_path, pdf_sha256, pdf_issued_at, pdf_issued_by, pdf_data_fingerprint
             FROM {$normEntity}
             WHERE id = ?
             LIMIT 1",
            [$entityId]
        )->getRowArray();

        $storedPath        = is_array($existing) ? (string) ($existing['pdf_path'] ?? '') : '';
        $storedSha         = is_array($existing) ? strtolower(trim((string) ($existing['pdf_sha256'] ?? ''))) : '';
        $storedFingerprint = is_array($existing) ? strtolower(trim((string) ($existing['pdf_data_fingerprint'] ?? ''))) : '';
        $storedIssuedAt    = is_array($existing) ? (string) ($existing['pdf_issued_at'] ?? '') : '';
        $storedIssuedBy    = is_array($existing) && isset($existing['pdf_issued_by']) && $existing['pdf_issued_by'] !== null
            ? (int) $existing['pdf_issued_by']
            : null;

        if ($storedPath !== '' && $storedSha !== '' && $storedFingerprint === $fingerprint) {
            $absPath = $this->resolveAbsolutePath($storedPath);
            if ($absPath !== null && is_file($absPath)) {
                $diskSha = strtolower((string) hash_file('sha256', $absPath));
                if (hash_equals($storedSha, $diskSha)) {
                    $bytes = (string) file_get_contents($absPath);

                    return [
                        'bytes'       => $bytes,
                        'sha256'      => $storedSha,
                        'path'        => $storedPath,
                        'issued_at'   => $storedIssuedAt,
                        'issued_by'   => $storedIssuedBy,
                        'regenerated' => false,
                    ];
                }
            }
        }

        $bytes  = $pdfGenerator();
        $sha256 = strtolower(hash('sha256', $bytes));
        $nowWib = AppClock::dbNowWib();

        $safeDoc  = preg_replace('/[^a-zA-Z0-9_-]/', '_', $docNumber) ?? ('doc_' . $entityId);
        $shortSha = substr($sha256, 0, 12);
        $relPath  = self::STORAGE_SUBDIR . '/' . $normEntity . '/' . $safeDoc . '_' . $shortSha . '.pdf';
        $absPath  = $this->resolveAbsolutePath($relPath, true);

        if ($absPath === null) {
            throw new \RuntimeException('Gagal menyiapkan direktori penyimpanan PDF resmi.');
        }

        $dir = dirname($absPath);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Gagal membuat direktori arsip PDF resmi.');
        }

        if (@file_put_contents($absPath, $bytes, LOCK_EX) === false) {
            throw new \RuntimeException('Gagal menyimpan file PDF resmi.');
        }

        $this->db->query(
            "UPDATE {$normEntity}
             SET pdf_path = ?, pdf_sha256 = ?, pdf_issued_at = ?, pdf_issued_by = ?, pdf_data_fingerprint = ?
             WHERE id = ?",
            [$relPath, $sha256, $nowWib, ($actorUserId !== null && $actorUserId > 0) ? $actorUserId : null, $fingerprint, $entityId]
        );

        return [
            'bytes'       => $bytes,
            'sha256'      => $sha256,
            'path'        => $relPath,
            'issued_at'   => $nowWib,
            'issued_by'   => $actorUserId,
            'regenerated' => true,
        ];
    }

    /**
     * Respons standar saat dokumen tidak valid (tanpa membocorkan data dokumen apapun).
     *
     * @return array{matched: bool, status_label: string, message: string}
     */
    private static function invalidVerificationResult(): array
    {
        return [
            'matched'      => false,
            'status_label' => 'Dokumen Tidak Valid',
            'message'      => 'File tidak dapat diverifikasi oleh sistem.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyByUploadedFile(string $tmpFilePath): array
    {
        if (! is_file($tmpFilePath)) {
            return self::invalidVerificationResult();
        }

        $sha256 = strtolower((string) hash_file('sha256', $tmpFilePath));

        return $this->verifyByHash($sha256);
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyByHash(string $sha256): array
    {
        $cleanHash = strtolower(trim($sha256));
        if (strlen($cleanHash) !== 64 || ! ctype_xdigit($cleanHash)) {
            return self::invalidVerificationResult();
        }

        $doc = $this->findBySha256($cleanHash);
        if ($doc === null) {
            return self::invalidVerificationResult();
        }

        return [
            'matched'         => true,
            'uploaded_sha256' => $cleanHash,
            'status_label'    => 'ASLI',
            'message'         => 'Dokumen ASLI — hash SHA-256 cocok persis dengan arsip resmi sistem.',
            'document'        => $doc,
        ];
    }

    /**
     * Cari dokumen resmi berdasarkan hash SHA-256 di seluruh tabel D1, D2, dan D4.
     *
     * @return array<string, mixed>|null
     */
    public function findBySha256(string $sha256): ?array
    {
        foreach (self::SUPPORTED_ENTITIES as $entity) {
            if (! $this->db->fieldExists('pdf_sha256', $entity)) {
                continue;
            }
            $row = $this->queryDocumentRow($entity, 'sha', $sha256);
            if (is_array($row)) {
                return $this->normalizeDocumentMeta($entity, self::ENTITY_META[$entity]['label'], $row);
            }
        }

        return null;
    }

    /**
     * Cari dokumen resmi berdasarkan nomor dokumen (case-insensitive) di seluruh tabel D1, D2, dan D4.
     *
     * @return array<string, mixed>|null
     */
    public function searchByDocumentNumber(string $docNumber): ?array
    {
        $needle = strtoupper(trim($docNumber));
        if ($needle === '') {
            return null;
        }

        foreach (self::SUPPORTED_ENTITIES as $entity) {
            $row = $this->queryDocumentRow($entity, 'number', $needle);
            if (is_array($row)) {
                return $this->normalizeDocumentMeta($entity, self::ENTITY_META[$entity]['label'], $row);
            }
        }

        return null;
    }

    /**
     * @return array{bytes: string, filename: string, sha256: string}|null
     */
    public function getOfficialPdfForPreview(string $entityType, int $entityId): ?array
    {
        $normEntity = strtolower(trim($entityType));
        if (! in_array($normEntity, self::SUPPORTED_ENTITIES, true) || $entityId <= 0) {
            return null;
        }
        if (! $this->db->fieldExists('pdf_path', $normEntity)) {
            return null;
        }

        $docCol = self::ENTITY_META[$normEntity]['doc_col'];
        $row    = $this->db->query(
            "SELECT {$docCol} AS doc_number, pdf_path, pdf_sha256 FROM {$normEntity} WHERE id = ? LIMIT 1",
            [$entityId]
        )->getRowArray();

        if (! is_array($row) || empty($row['pdf_path'])) {
            return null;
        }

        $absPath = $this->resolveAbsolutePath((string) $row['pdf_path']);
        if ($absPath === null || ! is_file($absPath)) {
            return null;
        }

        $bytes   = (string) file_get_contents($absPath);
        $safeDoc = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) ($row['doc_number'] ?? $entityId)) ?? 'dokumen';

        return [
            'bytes'    => $bytes,
            'filename' => $safeDoc . '_resmi.pdf',
            'sha256'   => (string) ($row['pdf_sha256'] ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function queryDocumentRow(string $entity, string $mode, string $value): ?array
    {
        $hasPdf = $this->db->fieldExists('pdf_sha256', $entity);
        $pdfSel = $hasPdf
            ? 'd.pdf_path, d.pdf_sha256, d.pdf_issued_at'
            : 'NULL AS pdf_path, NULL AS pdf_sha256, NULL AS pdf_issued_at';
        $issuerJoin = $hasPdf ? 'LEFT JOIN users up ON up.id = d.pdf_issued_by' : '';

        $meta   = self::ENTITY_META[$entity];
        $docCol = $meta['doc_col'];
        $where  = $mode === 'sha' ? 'LOWER(d.pdf_sha256) = ?' : "UPPER(TRIM(d.{$docCol})) = ?";

        switch ($entity) {
            case 'sales_orders':
                $sql = "SELECT d.id, d.so_number AS document_number, d.so_date AS doc_date,
                               d.net_amount AS total_amount, d.status, {$pdfSel},
                               c.code AS customer_code, c.name AS customer_name,
                               COALESCE(" . ($hasPdf ? 'up.full_name, ' : '') . "uc.full_name, '-') AS issuer_name
                        FROM sales_orders d
                        LEFT JOIN customers c ON c.id = d.customer_id
                        LEFT JOIN users uc ON uc.id = d.created_by
                        {$issuerJoin}
                        WHERE {$where} LIMIT 1";
                break;

            case 'sales_returns':
                $sql = "SELECT d.id, d.return_number AS document_number, d.submitted_at AS doc_date,
                               NULL AS total_amount, d.status, {$pdfSel},
                               c.code AS customer_code, c.name AS customer_name,
                               COALESCE(" . ($hasPdf ? 'up.full_name, ' : '') . "uc.full_name, '-') AS issuer_name
                        FROM sales_returns d
                        LEFT JOIN sales_orders so ON so.id = d.sales_order_id
                        LEFT JOIN customers c ON c.id = so.customer_id
                        LEFT JOIN users uc ON uc.id = d.created_by
                        {$issuerJoin}
                        WHERE {$where} LIMIT 1";
                break;

            case 'spbb_documents':
                $sql = "SELECT d.id, d.spbb_number AS document_number, d.created_at AS doc_date,
                               NULL AS total_amount, d.status, {$pdfSel},
                               '' AS customer_code, 'Internal (Warehouse / Produksi)' AS customer_name,
                               COALESCE(" . ($hasPdf ? 'up.full_name, ' : '') . "ur.full_name, '-') AS issuer_name
                        FROM spbb_documents d
                        LEFT JOIN users ur ON ur.id = d.requested_by
                        {$issuerJoin}
                        WHERE {$where} LIMIT 1";
                break;

            case 'production_orders':
                $sql = "SELECT d.id, d.pro_number AS document_number, d.created_at AS doc_date,
                               NULL AS total_amount, d.status, {$pdfSel},
                               '' AS customer_code, 'Internal (Warehouse / Produksi)' AS customer_name,
                               COALESCE(" . ($hasPdf ? 'up.full_name, ' : '') . "uc.full_name, '-') AS issuer_name
                        FROM production_orders d
                        LEFT JOIN users uc ON uc.id = d.created_by
                        {$issuerJoin}
                        WHERE {$where} LIMIT 1";
                break;

            case 'delivery_orders':
                $sql = "SELECT d.id, d.do_number AS document_number, d.created_at AS doc_date,
                               NULL AS total_amount, d.status, {$pdfSel},
                               c.code AS customer_code, c.name AS customer_name,
                               COALESCE(" . ($hasPdf ? 'up.full_name, ' : '') . "uc.full_name, '-') AS issuer_name
                        FROM delivery_orders d
                        LEFT JOIN sales_orders so ON so.id = d.sales_order_id
                        LEFT JOIN customers c ON c.id = so.customer_id
                        LEFT JOIN users uc ON uc.id = d.created_by
                        {$issuerJoin}
                        WHERE {$where} LIMIT 1";
                break;

            case 'inspection_reports':
                $sql = "SELECT d.id, d.ir_number AS document_number, d.inspected_at AS doc_date,
                               NULL AS total_amount, d.status, {$pdfSel},
                               '' AS customer_code, 'Internal (Quality Control)' AS customer_name,
                               COALESCE(" . ($hasPdf ? 'up.full_name, ' : '') . "ui.full_name, '-') AS issuer_name
                        FROM inspection_reports d
                        LEFT JOIN users ui ON ui.id = d.inspector_id
                        {$issuerJoin}
                        WHERE {$where} LIMIT 1";
                break;

            case 'wo_qc_inspections':
                $sql = "SELECT d.id, d.inspection_number AS document_number, d.inspected_at AS doc_date,
                               NULL AS total_amount, d.result_status AS status, {$pdfSel},
                               '' AS customer_code, 'Internal (Quality Control)' AS customer_name,
                               COALESCE(" . ($hasPdf ? 'up.full_name, ' : '') . "ui.full_name, '-') AS issuer_name
                        FROM wo_qc_inspections d
                        LEFT JOIN users ui ON ui.id = d.inspector_id
                        {$issuerJoin}
                        WHERE {$where} LIMIT 1";
                break;

            case 'return_inspections':
                $sql = "SELECT d.id, d.ir_return_number AS document_number, d.inspected_at AS doc_date,
                               NULL AS total_amount, 'Inspected' AS status, {$pdfSel},
                               c.code AS customer_code, c.name AS customer_name,
                               COALESCE(" . ($hasPdf ? 'up.full_name, ' : '') . "ui.full_name, '-') AS issuer_name
                        FROM return_inspections d
                        LEFT JOIN sales_returns sr ON sr.id = d.sales_return_id
                        LEFT JOIN sales_orders so ON so.id = sr.sales_order_id
                        LEFT JOIN customers c ON c.id = so.customer_id
                        LEFT JOIN users ui ON ui.id = d.inspector_id
                        {$issuerJoin}
                        WHERE {$where} LIMIT 1";
                break;

            default:
                return null;
        }

        $row = $this->db->query($sql, [$value])->getRowArray();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizeDocumentMeta(string $entityType, string $entityLabel, array $row): array
    {
        $relPath = (string) ($row['pdf_path'] ?? '');
        $absPath = $relPath !== '' ? $this->resolveAbsolutePath($relPath) : null;
        $hasFile = $absPath !== null && is_file($absPath);

        $rawDate     = (string) ($row['doc_date'] ?? '');
        $dateDisplay = $rawDate !== ''
            ? AppClock::formatDisplayWib($rawDate, 'd/m/Y')
            : '-';

        $issuedAtRaw   = (string) ($row['pdf_issued_at'] ?? '');
        $issuedDisplay = $issuedAtRaw !== ''
            ? AppClock::formatDisplayWib($issuedAtRaw, 'd/m/Y H:i') . ' WIB'
            : '-';

        return [
            'entity_type'      => $entityType,
            'entity_label'     => $entityLabel,
            'entity_id'        => (int) ($row['id'] ?? 0),
            'document_number'  => (string) ($row['document_number'] ?? '-'),
            'customer_code'    => (string) ($row['customer_code'] ?? ''),
            'customer_name'    => (string) ($row['customer_name'] ?? '-'),
            'doc_date'         => $dateDisplay,
            'total_amount'     => $row['total_amount'] !== null ? (float) $row['total_amount'] : null,
            'status'           => (string) ($row['status'] ?? '-'),
            'issuer_name'      => (string) ($row['issuer_name'] ?? '-'),
            'pdf_sha256'       => (string) ($row['pdf_sha256'] ?? ''),
            'pdf_issued_at'    => $issuedDisplay,
            'has_official_pdf' => $hasFile,
        ];
    }

    private function resolveAbsolutePath(string $relativePath, bool $allowMissing = false): ?string
    {
        $cleanRel = ltrim(str_replace(['\\', '..'], ['/', ''], $relativePath), '/');
        if ($cleanRel === '' || ! str_starts_with($cleanRel, self::STORAGE_SUBDIR . '/')) {
            return null;
        }

        $base = defined('WRITEPATH') ? rtrim((string) WRITEPATH, '/\\') : (dirname(__DIR__, 2) . '/writable');
        $full = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);

        if ($allowMissing) {
            return $full;
        }

        $realBase = realpath($base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::STORAGE_SUBDIR));
        $realFull = realpath($full);
        if ($realBase === false || $realFull === false) {
            return null;
        }

        if (! str_starts_with($realFull, $realBase)) {
            return null;
        }

        return $realFull;
    }
}
