<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Domain D2 Service for Receiving Bahan Baku (UC-15, FR-D2-02, FR-D2-13, VAL-077..080, VAL-091).
 */
class ReceivingRmService
{
    /**
     * @var list<string>
     */
    private const RECEIVABLE_ITEM_TYPES = ['RM', 'QC_CONSUMABLE'];

    /**
     * @var array<string, string>
     */
    public const SUPPLIER_TYPE_LABELS = [
        'PERUSAHAAN' => 'Perusahaan',
        'UMKM'       => 'UMKM / Toko Kelontong',
    ];

    /**
     * @var array<int, string>
     */
    private const MONTH_NAMES_ID = [
        1  => 'Januari',
        2  => 'Februari',
        3  => 'Maret',
        4  => 'April',
        5  => 'Mei',
        6  => 'Juni',
        7  => 'Juli',
        8  => 'Agustus',
        9  => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    private BaseConnection $db;
    private DocumentSequenceServiceInterface $sequence;
    private StockMutationService $stockMutation;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;
    private ?string $clockDate;

    public function __construct(
        ?BaseConnection $db = null,
        ?DocumentSequenceServiceInterface $sequence = null,
        ?StockMutationService $stockMutation = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?string $clockDate = null
    ) {
        $this->db            = $db ?? Database::connect();
        $this->sequence      = $sequence ?? new DocumentSequenceService($this->db);
        $this->stockMutation = $stockMutation ?? new StockMutationService(null, $this->db);
        $this->auditLog      = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency   = $idempotency ?? new IdempotencyGuard($this->db);
        $this->clockDate     = $clockDate;
    }

    /**
     * List Receiving RM documents with search, WH-RM location filter, date range (VAL-091), KPI, and pagination.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    public function listReceivings(array $filters = []): array
    {
        $startDate = trim((string) ($filters['start_date'] ?? ''));
        $endDate   = trim((string) ($filters['end_date'] ?? ''));
        $tz        = new DateTimeZone('Asia/Jakarta');

        if ($startDate !== '') {
            $parsedStart = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $tz);
            if ($parsedStart === false || $parsedStart->format('Y-m-d') !== $startDate) {
                $msg = D2ValidationHelper::msg('date_start_invalid', [], 'Format tanggal awal filter harus YYYY-MM-DD.');
                throw DomainValidationException::badRequest(
                    'VAL-091',
                    $msg,
                    ['start_date' => [$msg]]
                );
            }
        }

        if ($endDate !== '') {
            $parsedEnd = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $tz);
            if ($parsedEnd === false || $parsedEnd->format('Y-m-d') !== $endDate) {
                $msg = D2ValidationHelper::msg('date_end_invalid', [], 'Format tanggal akhir filter harus YYYY-MM-DD.');
                throw DomainValidationException::badRequest(
                    'VAL-091',
                    $msg,
                    ['end_date' => [$msg]]
                );
            }
        }

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            $msg = D2ValidationHelper::msg('date_range_invalid', [], 'Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.');
            throw DomainValidationException::unprocessable(
                'VAL-091',
                $msg,
                ['start_date' => [$msg]]
            );
        }

        $q          = trim((string) ($filters['q'] ?? ''));
        $locationId = isset($filters['location_id']) && $filters['location_id'] !== '' ? (int) $filters['location_id'] : 0;
        $page       = max(1, (int) ($filters['page'] ?? 1));
        $perPage    = min(100, max(1, (int) ($filters['per_page'] ?? 10)));
        $offset     = ($page - 1) * $perPage;

        $where  = ['1=1'];
        $params = [];

        if ($q !== '') {
            $like     = '%' . $q . '%';
            $where[]  = <<<'SQL'
                (
                    r.receiving_number ILIKE ?
                    OR COALESCE(r.supplier_doc_ref, '') ILIKE ?
                    OR EXISTS (
                        SELECT 1
                        FROM rm_receiving_items rri_q
                        INNER JOIN items i_q ON i_q.id = rri_q.item_id
                        WHERE rri_q.rm_receiving_id = r.id
                          AND (i_q.name ILIKE ? OR i_q.code ILIKE ?)
                    )
                )
            SQL;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if ($locationId > 0) {
            $where[]  = 'EXISTS (SELECT 1 FROM rm_receiving_items rri_l WHERE rri_l.rm_receiving_id = r.id AND rri_l.location_id = ?)';
            $params[] = $locationId;
        }

        if ($startDate !== '') {
            $where[]  = 'r.receipt_date >= ?';
            $params[] = $startDate;
        }

        if ($endDate !== '') {
            $where[]  = 'r.receipt_date <= ?';
            $params[] = $endDate;
        }

        $whereSql = implode(' AND ', $where);

        $countRow = $this->db->query(
            "SELECT COUNT(*) AS total FROM rm_receivings r WHERE {$whereSql}",
            $params
        )->getRowArray();

        $total      = (int) ($countRow['total'] ?? 0);
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 0;

        $rows = $this->db->query(
            <<<SQL
            SELECT r.id,
                   r.receiving_number,
                   r.supplier_type,
                   r.supplier_doc_ref,
                   r.receipt_date,
                   r.notes,
                   r.created_at,
                   w.code AS warehouse_code,
                   u.full_name AS created_by_name
            FROM rm_receivings r
            INNER JOIN warehouses w ON w.id = r.warehouse_id
            INNER JOIN users u ON u.id = r.created_by
            WHERE {$whereSql}
            ORDER BY r.receipt_date DESC, r.id DESC
            LIMIT ? OFFSET ?
            SQL,
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        $receivingIds = [];
        foreach ($rows as $row) {
            $receivingIds[] = (int) $row['id'];
        }

        $groupedItems = $this->fetchReceivingItemsGrouped($receivingIds);

        $items = array_map(static function (array $row) use ($groupedItems): array {
            $rcvId        = (int) $row['id'];
            $supplierType = strtoupper((string) ($row['supplier_type'] ?? 'PERUSAHAAN'));
            $docItems     = $groupedItems[$rcvId] ?? [];

            $uniqueLocations = [];
            $uniqueItemIds   = [];
            foreach ($docItems as $docItem) {
                $locCode = (string) ($docItem['location_code'] ?? '');
                if ($locCode !== '') {
                    $uniqueLocations[$locCode] = (string) ($docItem['location_name'] ?? '');
                }
                $itemId = (int) ($docItem['item_id'] ?? 0);
                if ($itemId > 0) {
                    $uniqueItemIds[$itemId] = true;
                }
            }

            $locationCount      = count($uniqueLocations);
            $singleLocationCode = $locationCount === 1 ? (string) array_key_first($uniqueLocations) : null;
            $singleLocationName = $locationCount === 1 ? $uniqueLocations[$singleLocationCode] : null;
            $firstItem          = $docItems[0] ?? null;
            $itemCount          = count($docItems);

            return [
                'id'                   => $rcvId,
                'receiving_number'     => (string) $row['receiving_number'],
                'supplier_type'        => $supplierType,
                'supplier_type_label'  => self::SUPPLIER_TYPE_LABELS[$supplierType] ?? $supplierType,
                'supplier_doc_ref'     => $row['supplier_doc_ref'] !== null ? (string) $row['supplier_doc_ref'] : null,
                'receipt_date'         => (string) $row['receipt_date'],
                'notes'                => $row['notes'] !== null ? (string) $row['notes'] : null,
                'created_at'           => (string) $row['created_at'],
                'warehouse_code'       => (string) $row['warehouse_code'],
                'created_by_name'      => (string) $row['created_by_name'],
                'item_count'           => $itemCount,
                'batch_count'          => $itemCount,
                'unique_item_count'    => count($uniqueItemIds),
                'location_count'       => $locationCount,
                'single_location_code' => $singleLocationCode,
                'single_location_name' => $singleLocationName,
                'first_item_code'      => $firstItem !== null ? (string) $firstItem['item_code'] : null,
                'first_item_name'      => $firstItem !== null ? (string) $firstItem['item_name'] : null,
                'status'               => 'Selesai',
                'items'                => $docItems,
            ];
        }, $rows);

        $from = $total === 0 ? 0 : $offset + 1;
        $to   = $total === 0 ? 0 : min($total, $offset + count($items));

        return [
            'items'      => $items,
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => $totalPages,
                'from'        => $from,
                'to'          => $to,
            ],
            'kpi'        => $this->getKpiSummary(),
            'locations'  => $this->getWhRmLocations(false),
        ];
    }

    /**
     * Computes 3 KPI cards for Receiving RM index page.
     *
     * @return array{total_receivings_month: int, batches_created_month: int, near_expiry_wh_rm_batches: int, period_label: string}
     */
    public function getKpiSummary(): array
    {
        $tz       = new DateTimeZone('Asia/Jakarta');
        $todayStr = $this->resolveTodayDate();
        $today    = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz);

        $monthStart = $today->format('Y-m-01');
        $monthEnd   = $today->format('Y-m-t');
        $nearEndStr = $today->modify('+' . StockMutationService::NEAR_EXPIRY_DAYS . ' days')->format('Y-m-d');
        $monthLabel = (self::MONTH_NAMES_ID[(int) $today->format('n')] ?? $today->format('F')) . ' ' . $today->format('Y');

        $rcvRow = $this->db->query(
            'SELECT COUNT(*) AS total FROM rm_receivings WHERE receipt_date BETWEEN ? AND ?',
            [$monthStart, $monthEnd]
        )->getRowArray();

        $batchRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(rri.id) AS total
            FROM rm_receiving_items rri
            INNER JOIN rm_receivings r ON r.id = rri.rm_receiving_id
            WHERE r.receipt_date BETWEEN ? AND ?
            SQL,
            [$monthStart, $monthEnd]
        )->getRowArray();

        $nearRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(DISTINCT sb.batch_id) AS total
            FROM stock_balances sb
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN batches b ON b.id = sb.batch_id
            INNER JOIN items i ON i.id = sb.item_id
            WHERE w.code = 'WH-RM'
              AND sb.qty_on_hand > 0
              AND i.item_type NOT IN ('FG', 'JASA')
              AND b.expired_date > ?
              AND b.expired_date <= ?
            SQL,
            [$todayStr, $nearEndStr]
        )->getRowArray();

        return [
            'total_receivings_month'  => (int) ($rcvRow['total'] ?? 0),
            'batches_created_month'   => (int) ($batchRow['total'] ?? 0),
            'near_expiry_wh_rm_batches' => (int) ($nearRow['total'] ?? 0),
            'period_label'            => $monthLabel,
        ];
    }

    /**
     * Lists WH-RM rack locations.
     *
     * @return list<array{id: int, code: string, name: string, is_active: bool}>
     */
    public function getWhRmLocations(bool $activeOnly = true): array
    {
        $activeClause = $activeOnly ? 'AND wl.is_active = true' : '';

        $rows = $this->db->query(
            <<<SQL
            SELECT wl.id, wl.code, wl.name, wl.is_active
            FROM warehouse_locations wl
            INNER JOIN warehouses w ON w.id = wl.warehouse_id
            WHERE w.code = 'WH-RM'
              {$activeClause}
            ORDER BY wl.code ASC
            SQL
        )->getResultArray();

        return array_map(fn (array $row): array => [
            'id'        => (int) $row['id'],
            'code'      => (string) $row['code'],
            'name'      => (string) $row['name'],
            'is_active' => $this->toBool($row['is_active']),
        ], $rows);
    }

    /**
     * Loads form metadata for GET warehouse/receiving/create.
     *
     * @return array<string, mixed>
     */
    public function getCreateFormData(?string $periodYm = null): array
    {
        $whRow = $this->db->query(
            "SELECT id, code, name FROM warehouses WHERE code = 'WH-RM' LIMIT 1"
        )->getRowArray();

        if ($whRow === null) {
            throw DomainValidationException::notFound(
                'VAL-078',
                'Gudang WH-RM tidak ditemukan pada Master Gudang.'
            );
        }

        $todayStr = $this->resolveTodayDate();
        $tz       = new DateTimeZone('Asia/Jakarta');
        $todayObj = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz);
        $period   = $periodYm !== null && trim($periodYm) !== '' ? trim($periodYm) : $todayObj->format('Ym');

        $previewRcv   = $this->previewSequence('RCV', $period);
        $previewBatch = $this->previewSequence('BTH-RM', $period);

        $itemRows = $this->db->query(
            <<<'SQL'
            SELECT i.id, i.code, i.name, i.item_type, u.code AS unit_code
            FROM items i
            INNER JOIN units u ON u.id = i.unit_id
            WHERE i.is_active = true
              AND i.item_type IN ('RM', 'QC_CONSUMABLE')
            ORDER BY CASE WHEN i.item_type = 'RM' THEN 0 ELSE 1 END, i.code ASC
            SQL
        )->getResultArray();

        $items = array_map(static fn (array $row): array => [
            'id'        => (int) $row['id'],
            'code'      => (string) $row['code'],
            'name'      => (string) $row['name'],
            'item_type' => (string) $row['item_type'],
            'unit_code' => (string) $row['unit_code'],
        ], $itemRows);

        return [
            'warehouse' => [
                'id'   => (int) $whRow['id'],
                'code' => (string) $whRow['code'],
                'name' => (string) $whRow['name'],
            ],
            'preview_receiving_number' => $previewRcv['document_number'],
            'preview_period_ym'        => $period,
            'next_batch_seq'           => $previewBatch['sequence_number'],
            'default_receipt_date'     => $todayStr,
            'near_expiry_days'         => StockMutationService::NEAR_EXPIRY_DAYS,
            'items'                    => $items,
            'locations'                => $this->getWhRmLocations(true),
        ];
    }

    /**
     * Posts a new Receiving RM document atomically inside a single DB transaction.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $auditContext
     *
     * @return array<string, mixed>
     */
    public function createReceiving(
        array $payload,
        int $actorUserId,
        ?string $idempotencyKey = null,
        array $auditContext = []
    ): array {
        if ($actorUserId <= 0) {
            throw DomainValidationException::unauthorized(
                'VAL-009',
                D2ValidationHelper::msg('session_expired', [], 'Sesi berakhir karena tidak aktif. Silakan login kembali.')
            );
        }

        $rawKey   = $idempotencyKey ?? (isset($payload['idempotency_key']) ? (string) $payload['idempotency_key'] : null);
        $cleanKey = $this->idempotency->requireKey($rawKey);
        $this->idempotency->assertUniqueKey(
            'rm_receivings',
            $cleanKey,
            'VAL-086',
            D2ValidationHelper::msg('rcv_duplicate_idem', [], 'Dokumen Receiving RM dengan Idempotency-Key ini sudah pernah diproses sebelumnya.')
        );

        $whRm = $this->db->query(
            "SELECT id, code, name, is_active FROM warehouses WHERE code = 'WH-RM' LIMIT 1"
        )->getRowArray();

        $whLockedMsg      = D2ValidationHelper::msg('rcv_wh_locked', [], 'Penerimaan bahan baku hanya diperbolehkan masuk ke gudang WH-RM.');
        $whLockedShortMsg = D2ValidationHelper::msg('rcv_wh_locked_short', [], 'Gudang tujuan wajib WH-RM.');

        if ($whRm === null || ! $this->toBool($whRm['is_active'])) {
            throw DomainValidationException::unprocessable('VAL-078', $whLockedMsg);
        }

        $whRmId = (int) $whRm['id'];

        $reqWhCode = strtoupper(trim((string) ($payload['warehouse_code'] ?? '')));
        if ($reqWhCode !== '' && $reqWhCode !== 'WH-RM') {
            throw DomainValidationException::unprocessable(
                'VAL-078',
                $whLockedMsg,
                ['warehouse_id' => [$whLockedShortMsg]]
            );
        }

        if (isset($payload['warehouse_id']) && $payload['warehouse_id'] !== '' && (int) $payload['warehouse_id'] !== $whRmId) {
            throw DomainValidationException::unprocessable(
                'VAL-078',
                $whLockedMsg,
                ['warehouse_id' => [$whLockedShortMsg]]
            );
        }

        $fieldErrors   = [];
        $primaryCode   = null;
        $primaryMsg    = null;
        $recordFailure = static function (string $field, string $code, string $msg) use (&$fieldErrors, &$primaryCode, &$primaryMsg): void {
            if (! isset($fieldErrors[$field])) {
                $fieldErrors[$field] = [$msg];
            }
            $primaryCode ??= $code;
            $primaryMsg  ??= $msg;
        };

        $rawSupplierType = isset($payload['supplier_type']) ? strtoupper(trim((string) $payload['supplier_type'])) : '';
        $supplierType    = $rawSupplierType === '' ? 'PERUSAHAAN' : $rawSupplierType;
        if (! array_key_exists($supplierType, self::SUPPLIER_TYPE_LABELS)) {
            $recordFailure(
                'supplier_type',
                'VAL-002',
                D2ValidationHelper::msg('rcv_supplier_type_invalid', [], 'Jenis supplier harus Perusahaan atau UMKM / Toko Kelontong.')
            );
        }

        if ($supplierType === 'UMKM') {
            $supplierDocRef = null;
        } else {
            $docRefTrim = trim((string) ($payload['supplier_doc_ref'] ?? ''));
            if ($docRefTrim === '') {
                $recordFailure(
                    'supplier_doc_ref',
                    'VAL-002',
                    D2ValidationHelper::msg('rcv_supplier_doc_required', [], 'Nomor dokumen supplier wajib diisi untuk supplier Perusahaan.')
                );
                $supplierDocRef = null;
            } elseif (mb_strlen($docRefTrim) > D2ValidationHelper::MAX_SUPPLIER_DOC_REF_LENGTH) {
                $recordFailure(
                    'supplier_doc_ref',
                    'VAL-002',
                    D2ValidationHelper::msg('rcv_supplier_doc_max', ['max' => D2ValidationHelper::MAX_SUPPLIER_DOC_REF_LENGTH], 'Nomor dokumen supplier maksimal 100 karakter.')
                );
                $supplierDocRef = null;
            } else {
                $supplierDocRef = $docRefTrim;
            }
        }

        $receiptDate = trim((string) ($payload['receipt_date'] ?? ''));
        $tz          = new DateTimeZone('Asia/Jakarta');
        $parsedRec   = $receiptDate !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $receiptDate, $tz) : false;
        if ($parsedRec === false || $parsedRec->format('Y-m-d') !== $receiptDate) {
            $recordFailure(
                'receipt_date',
                'VAL-002',
                D2ValidationHelper::msg('rcv_receipt_date_invalid', [], 'Tanggal terima wajib diisi dengan format YYYY-MM-DD.')
            );
        }

        $rawNotes = isset($payload['notes']) ? trim((string) $payload['notes']) : '';
        if ($rawNotes !== '' && mb_strlen($rawNotes) > D2ValidationHelper::MAX_TEXT_NOTES_LENGTH) {
            $recordFailure(
                'notes',
                'VAL-002',
                D2ValidationHelper::msg('rcv_notes_max', ['max' => D2ValidationHelper::MAX_TEXT_NOTES_LENGTH], 'Catatan penerimaan maksimal 1000 karakter.')
            );
            $notes = null;
        } else {
            $notes = $rawNotes !== '' ? $rawNotes : null;
        }

        $rawItems = $payload['items'] ?? null;
        if (! is_array($rawItems) || $rawItems === []) {
            $recordFailure(
                'items',
                'VAL-002',
                D2ValidationHelper::msg('rcv_items_required', [], 'Minimal satu baris bahan baku wajib ditambahkan.')
            );
        }

        $validatedRows = [];
        if (is_array($rawItems)) {
            foreach (array_values($rawItems) as $idx => $entry) {
                if (! is_array($entry)) {
                    $recordFailure(
                        "items.{$idx}.item_id",
                        'VAL-002',
                        D2ValidationHelper::msg('rcv_item_format_invalid', [], 'Format baris item tidak valid.')
                    );
                    continue;
                }

                $itemId      = (int) ($entry['item_id'] ?? 0);
                $locationId  = (int) ($entry['location_id'] ?? 0);
                $expiredDate = trim((string) ($entry['expired_date'] ?? ''));

                // Validate Item (VAL-077)
                $itemRow = $itemId > 0
                    ? $this->db->query(
                        <<<'SQL'
                        SELECT i.id, i.code, i.name, i.item_type, i.is_active, u.code AS unit_code
                        FROM items i
                        INNER JOIN units u ON u.id = i.unit_id
                        WHERE i.id = ?
                        LIMIT 1
                        SQL,
                        [$itemId]
                    )->getRowArray()
                    : null;

                if (
                    $itemRow === null
                    || ! $this->toBool($itemRow['is_active'])
                    || ! in_array((string) $itemRow['item_type'], self::RECEIVABLE_ITEM_TYPES, true)
                ) {
                    $recordFailure(
                        "items.{$idx}.item_id",
                        'VAL-077',
                        D2ValidationHelper::msg('rcv_item_invalid', [], 'Item bahan baku tidak ditemukan, tidak aktif, atau bertipe non-inventori (Jasa).')
                    );
                }

                // Validate Location belongs to WH-RM and is active (VAL-078 / VAL-002)
                $locRow = $locationId > 0
                    ? $this->db->query(
                        'SELECT id, warehouse_id, code, name, is_active FROM warehouse_locations WHERE id = ? LIMIT 1',
                        [$locationId]
                    )->getRowArray()
                    : null;

                if ($locRow === null) {
                    $recordFailure(
                        "items.{$idx}.location_id",
                        'VAL-002',
                        D2ValidationHelper::msg('rcv_location_required', [], 'Lokasi rak WH-RM wajib dipilih.')
                    );
                } elseif ((int) $locRow['warehouse_id'] !== $whRmId) {
                    $recordFailure(
                        "items.{$idx}.location_id",
                        'VAL-078',
                        $whLockedMsg
                    );
                } elseif (! $this->toBool($locRow['is_active'])) {
                    $recordFailure(
                        "items.{$idx}.location_id",
                        'VAL-002',
                        D2ValidationHelper::msg('rcv_location_inactive', [], 'Lokasi rak WH-RM tidak aktif.')
                    );
                }

                // Validate Kuantitas > 0 & discrete unit integer rule (VAL-079, VAL-002, NFR-USA-02)
                $unitCode      = $itemRow !== null ? (string) ($itemRow['unit_code'] ?? '') : null;
                $qtyCheck      = D2ValidationHelper::validateQuantity($entry['qty_received'] ?? null, $unitCode);
                $qtyNormalized = $qtyCheck['valid'] ? $qtyCheck['value'] : null;
                if ($qtyNormalized === null) {
                    $errCode = $qtyCheck['reason'] === 'discrete' ? 'VAL-002' : 'VAL-079';
                    $errMsg  = D2ValidationHelper::quantityErrorMessage(
                        (string) ($qtyCheck['reason'] ?? 'invalid'),
                        $unitCode,
                        'rcv_qty_invalid',
                        'Kuantitas penerimaan harus berupa angka lebih besar dari 0.'
                    );
                    $recordFailure("items.{$idx}.qty_received", $errCode, $errMsg);
                }

                // Validate expired_date > receipt_date (VAL-080)
                $parsedExp = $expiredDate !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $expiredDate, $tz) : false;
                if (
                    $parsedExp === false
                    || $parsedExp->format('Y-m-d') !== $expiredDate
                    || ($parsedRec !== false && $expiredDate <= $receiptDate)
                ) {
                    $recordFailure(
                        "items.{$idx}.expired_date",
                        'VAL-080',
                        D2ValidationHelper::msg('rcv_expired_invalid', [], 'Tanggal kedaluwarsa wajib diisi dan harus lebih besar dari tanggal terima.')
                    );
                }

                if ($itemRow !== null && $locRow !== null && $qtyNormalized !== null && $parsedExp !== false) {
                    $validatedRows[] = [
                        'item_id'       => $itemId,
                        'item_code'     => (string) $itemRow['code'],
                        'item_name'     => (string) $itemRow['name'],
                        'unit_code'     => (string) $itemRow['unit_code'],
                        'location_id'   => $locationId,
                        'location_code' => (string) $locRow['code'],
                        'qty_received'  => $qtyNormalized,
                        'expired_date'  => $expiredDate,
                    ];
                }
            }
        }

        if ($fieldErrors !== []) {
            throw DomainValidationException::unprocessable(
                $primaryCode ?? 'VAL-002',
                $primaryMsg ?? D2ValidationHelper::msg('validation_failed_generic', [], 'Validasi data gagal. Periksa kembali kolom yang ditandai merah.'),
                $fieldErrors
            );
        }

        $nowWib   = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:sP');
        $periodYm = substr($receiptDate, 0, 4) . substr($receiptDate, 5, 2);

        $this->db->transBegin();

        try {
            $rcvSeq          = $this->sequence->generateNext('RCV', $periodYm);
            $receivingNumber = $rcvSeq['document_number'];

            $rcvRow = $this->db->query(
                <<<'SQL'
                INSERT INTO rm_receivings (
                    receiving_number, supplier_type, supplier_doc_ref, receipt_date,
                    warehouse_id, notes, idempotency_key, created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                RETURNING id
                SQL,
                [
                    $receivingNumber,
                    $supplierType,
                    $supplierDocRef,
                    $receiptDate,
                    $whRmId,
                    $notes,
                    $cleanKey,
                    $actorUserId,
                    $nowWib,
                ]
            )->getRowArray();

            $receivingId  = (int) ($rcvRow['id'] ?? 0);
            $createdItems = [];

            foreach ($validatedRows as $row) {
                $batchSeq    = $this->sequence->generateNext('BTH-RM', $periodYm);
                $batchNumber = $batchSeq['document_number'];

                $batchRow = $this->db->query(
                    <<<'SQL'
                    INSERT INTO batches (
                        batch_number, item_id, source_type, expired_date,
                        reject_disposition, created_at, updated_at
                    ) VALUES (?, ?, 'RECEIVING_RM', ?, 'NONE', ?, ?)
                    RETURNING id
                    SQL,
                    [$batchNumber, $row['item_id'], $row['expired_date'], $nowWib, $nowWib]
                )->getRowArray();

                $batchId = (int) ($batchRow['id'] ?? 0);

                $rcvItemRow = $this->db->query(
                    <<<'SQL'
                    INSERT INTO rm_receiving_items (
                        rm_receiving_id, item_id, location_id, batch_id, qty_received, expired_date
                    ) VALUES (?, ?, ?, ?, ?, ?)
                    RETURNING id
                    SQL,
                    [$receivingId, $row['item_id'], $row['location_id'], $batchId, $row['qty_received'], $row['expired_date']]
                )->getRowArray();

                $ledgerNote = $supplierType === 'UMKM'
                    ? 'Receiving RM (UMKM / Toko Kelontong)'
                    : "Receiving RM ({$supplierDocRef})";

                $mutation = $this->stockMutation->stockIn([
                    'reference_type'   => 'RECEIVING_RM',
                    'reference_id'     => $receivingId,
                    'reference_number' => $receivingNumber,
                    'item_id'          => $row['item_id'],
                    'warehouse_id'     => $whRmId,
                    'location_id'      => $row['location_id'],
                    'batch_id'         => $batchId,
                    'sales_order_id'   => null,
                    'qty'              => $row['qty_received'],
                    'created_by'       => $actorUserId,
                    'notes'            => $ledgerNote,
                ]);

                $createdItems[] = [
                    'id'            => (int) ($rcvItemRow['id'] ?? 0),
                    'item_id'       => $row['item_id'],
                    'item_code'     => $row['item_code'],
                    'item_name'     => $row['item_name'],
                    'unit_code'     => $row['unit_code'],
                    'location_id'   => $row['location_id'],
                    'location_code' => $row['location_code'],
                    'batch_id'      => $batchId,
                    'batch_number'  => $batchNumber,
                    'qty_received'  => $row['qty_received'],
                    'expired_date'  => $row['expired_date'],
                    'ledger_id'     => $mutation['ledger_id'],
                    'new_balance'   => $mutation['new_balance'],
                ];
            }

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D2',
                'action'          => 'POST',
                'status'          => 'SUCCESS',
                'entity_type'     => 'rm_receivings',
                'entity_id'       => $receivingId,
                'entity_label'    => $receivingNumber,
                'document_number' => $receivingNumber,
                'new_values'      => [
                    'receiving_number' => $receivingNumber,
                    'supplier_type'    => $supplierType,
                    'supplier_doc_ref' => $supplierDocRef,
                    'receipt_date'     => $receiptDate,
                    'warehouse_code'   => 'WH-RM',
                    'batch_count'      => count($createdItems),
                ],
                'payload'         => [
                    'idempotency_key' => $cleanKey,
                    'supplier_type'   => $supplierType,
                    'items'           => array_map(static fn (array $ci): array => [
                        'item_code'    => $ci['item_code'],
                        'location'     => $ci['location_code'],
                        'batch_number' => $ci['batch_number'],
                        'qty_received' => $ci['qty_received'],
                        'expired_date' => $ci['expired_date'],
                    ], $createdItems),
                ],
                'source'          => 'app',
                'user_id'         => $actorUserId,
                'actor_username'  => $auditContext['actor_username'] ?? null,
                'role_code'       => $auditContext['role_code'] ?? null,
                'ip_address'      => $auditContext['ip_address'] ?? null,
                'user_agent'      => $auditContext['user_agent'] ?? null,
            ]);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            if ($e instanceof DomainValidationException) {
                throw $e;
            }

            if (str_contains(strtolower($e->getMessage()), 'idempotency_key')) {
                throw DomainValidationException::conflict(
                    'VAL-086',
                    D2ValidationHelper::msg('rcv_duplicate_idem', [], 'Dokumen Receiving RM dengan Idempotency-Key ini sudah pernah diproses sebelumnya.'),
                    ['idempotency_key' => [D2ValidationHelper::msg('idempotency_duplicate_short', [], 'Permintaan duplikat ditolak.')]]
                );
            }

            if (function_exists('log_message')) {
                log_message('error', '[ReceivingRmService::createReceiving] {message}', [
                    'message' => $e->getMessage(),
                ]);
            }

            throw new DomainValidationException(
                'VAL-004',
                D2ValidationHelper::msg('tx_failed', [], 'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.'),
                500,
                [],
                $e
            );
        }

        return [
            'id'                  => $receivingId,
            'receiving_number'    => $receivingNumber,
            'supplier_type'       => $supplierType,
            'supplier_type_label' => self::SUPPLIER_TYPE_LABELS[$supplierType] ?? $supplierType,
            'supplier_doc_ref'    => $supplierDocRef,
            'receipt_date'        => $receiptDate,
            'warehouse_code'      => 'WH-RM',
            'status'              => 'Selesai',
            'items'               => $createdItems,
        ];
    }

    /**
     * Fetches read-only Receiving RM detail with batch age status.
     *
     * @return array<string, mixed>|null
     */
    public function getReceivingDetail(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $header = $this->db->query(
            <<<'SQL'
            SELECT r.id,
                   r.receiving_number,
                   r.supplier_type,
                   r.supplier_doc_ref,
                   r.receipt_date,
                   r.notes,
                   r.created_at,
                   w.id AS warehouse_id,
                   w.code AS warehouse_code,
                   w.name AS warehouse_name,
                   u.full_name AS created_by_name
            FROM rm_receivings r
            INNER JOIN warehouses w ON w.id = r.warehouse_id
            INNER JOIN users u ON u.id = r.created_by
            WHERE r.id = ?
            LIMIT 1
            SQL,
            [$id]
        )->getRowArray();

        if ($header === null) {
            return null;
        }

        $rawItems = $this->db->query(
            <<<'SQL'
            SELECT rri.id,
                   rri.item_id,
                   i.code AS item_code,
                   i.name AS item_name,
                   u.code AS unit_code,
                   rri.location_id,
                   wl.code AS location_code,
                   wl.name AS location_name,
                   rri.batch_id,
                   b.batch_number,
                   rri.qty_received,
                   rri.expired_date
            FROM rm_receiving_items rri
            INNER JOIN items i ON i.id = rri.item_id
            INNER JOIN units u ON u.id = i.unit_id
            INNER JOIN warehouse_locations wl ON wl.id = rri.location_id
            INNER JOIN batches b ON b.id = rri.batch_id
            WHERE rri.rm_receiving_id = ?
            ORDER BY rri.id ASC
            SQL,
            [$id]
        )->getResultArray();

        $tz       = new DateTimeZone('Asia/Jakarta');
        $todayStr = $this->resolveTodayDate();
        $today    = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz);

        $items = [];
        foreach ($rawItems as $row) {
            $expDate   = (string) $row['expired_date'];
            $ageStatus = $this->stockMutation->classifyBatchAge($expDate, $todayStr);
            $expObj    = DateTimeImmutable::createFromFormat('!Y-m-d', $expDate, $tz);
            $daysRem   = $expObj !== false ? (int) $today->diff($expObj)->format('%r%a') : null;

            $items[] = [
                'id'             => (int) $row['id'],
                'item_id'        => (int) $row['item_id'],
                'item_code'      => (string) $row['item_code'],
                'item_name'      => (string) $row['item_name'],
                'unit_code'      => (string) $row['unit_code'],
                'location_id'    => (int) $row['location_id'],
                'location_code'  => (string) $row['location_code'],
                'location_name'  => (string) $row['location_name'],
                'batch_id'       => (int) $row['batch_id'],
                'batch_number'   => (string) $row['batch_number'],
                'qty_received'   => bcadd((string) $row['qty_received'], '0', 4),
                'expired_date'   => $expDate,
                'age_status'     => $ageStatus,
                'days_remaining' => $daysRem,
            ];
        }

        $supplierType = strtoupper((string) ($header['supplier_type'] ?? 'PERUSAHAAN'));

        return [
            'id'                  => (int) $header['id'],
            'receiving_number'    => (string) $header['receiving_number'],
            'supplier_type'       => $supplierType,
            'supplier_type_label' => self::SUPPLIER_TYPE_LABELS[$supplierType] ?? $supplierType,
            'supplier_doc_ref'    => $header['supplier_doc_ref'] !== null ? (string) $header['supplier_doc_ref'] : null,
            'receipt_date'        => (string) $header['receipt_date'],
            'notes'               => $header['notes'] !== null ? (string) $header['notes'] : null,
            'created_at'          => (string) $header['created_at'],
            'warehouse_id'        => (int) $header['warehouse_id'],
            'warehouse_code'      => (string) $header['warehouse_code'],
            'warehouse_name'      => (string) $header['warehouse_name'],
            'created_by_name'     => (string) $header['created_by_name'],
            'status'              => 'Selesai',
            'items'               => $items,
        ];
    }

    /**
     * Fetches receiving item details for a batch of receiving headers in a single query,
     * ordered by rm_receiving_items.id ASC, grouped by rm_receiving_id.
     *
     * @param list<int> $receivingIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function fetchReceivingItemsGrouped(array $receivingIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $receivingIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        $rawItems = $this->db->query(
            <<<SQL
            SELECT rri.id,
                   rri.rm_receiving_id,
                   rri.item_id,
                   i.code AS item_code,
                   i.name AS item_name,
                   u.code AS unit_code,
                   rri.location_id,
                   wl.code AS location_code,
                   wl.name AS location_name,
                   rri.batch_id,
                   b.batch_number,
                   b.source_type,
                   rri.qty_received,
                   rri.expired_date
            FROM rm_receiving_items rri
            INNER JOIN items i ON i.id = rri.item_id
            INNER JOIN units u ON u.id = i.unit_id
            INNER JOIN warehouse_locations wl ON wl.id = rri.location_id
            INNER JOIN batches b ON b.id = rri.batch_id
            WHERE rri.rm_receiving_id IN ({$placeholders})
            ORDER BY rri.id ASC
            SQL,
            $ids
        )->getResultArray();

        $tz       = new DateTimeZone('Asia/Jakarta');
        $todayStr = $this->resolveTodayDate();
        $today    = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz);

        $grouped = [];
        foreach ($rawItems as $row) {
            $rcvId     = (int) $row['rm_receiving_id'];
            $expDate   = (string) ($row['expired_date'] ?? '');
            $ageStatus = $expDate !== ''
                ? $this->stockMutation->classifyBatchAge($expDate, $todayStr)
                : StockMutationService::AGE_AKTIF;
            $expObj  = $expDate !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $expDate, $tz) : false;
            $daysRem = ($expObj !== false && $today !== false) ? (int) $today->diff($expObj)->format('%r%a') : null;

            $grouped[$rcvId][] = [
                'id'             => (int) $row['id'],
                'item_id'        => (int) $row['item_id'],
                'item_code'      => (string) $row['item_code'],
                'item_name'      => (string) $row['item_name'],
                'unit_code'      => (string) $row['unit_code'],
                'location_id'    => (int) $row['location_id'],
                'location_code'  => (string) $row['location_code'],
                'location_name'  => (string) $row['location_name'],
                'batch_id'       => (int) $row['batch_id'],
                'batch_number'   => (string) $row['batch_number'],
                'source_type'    => (string) ($row['source_type'] ?? 'RECEIVING_RM'),
                'qty_received'   => bcadd((string) $row['qty_received'], '0', 4),
                'expired_date'   => $expDate,
                'age_status'     => $ageStatus,
                'days_remaining' => $daysRem,
            ];
        }

        return $grouped;
    }

    /**
     * @return array{doc_type: string, period_ym: string, sequence_number: int, document_number: string}
     */
    private function previewSequence(string $docType, string $periodYm): array
    {
        if ($this->sequence instanceof DocumentSequenceService) {
            return $this->sequence->previewNext($docType, $periodYm);
        }

        return (new DocumentSequenceService($this->db))->previewNext($docType, $periodYm);
    }

    private function normalizePositiveQty(mixed $rawQty): ?string
    {
        if (is_int($rawQty) || is_float($rawQty)) {
            $str = number_format((float) $rawQty, 4, '.', '');
        } elseif (is_string($rawQty)) {
            $str = trim($rawQty);
        } else {
            return null;
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $str)) {
            return null;
        }

        $normalized = bcadd($str, '0', 4);

        return bccomp($normalized, '0.0000', 4) > 0 ? $normalized : null;
    }

    private function resolveTodayDate(): string
    {
        if ($this->clockDate !== null && trim($this->clockDate) !== '') {
            return trim($this->clockDate);
        }

        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array($value, [true, 1, '1', 't', 'true', 'TRUE'], true);
    }
}
