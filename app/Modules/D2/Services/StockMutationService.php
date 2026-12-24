<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\PgStockMutationRepository;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Single-gate stock mutation engine for Domain D2.
 * Enforces row-level locking on stock_balances, non-negative qty_on_hand,
 * JASA exclusion, WH-FG sales_order_id locking, and atomic append-only stock_ledger writes.
 */
class StockMutationService
{
    public const MOVEMENT_IN  = 'IN';
    public const MOVEMENT_OUT = 'OUT';

    public const AGE_EXPIRED     = 'EXPIRED';
    public const AGE_NEAR_EXPIRY = 'NEAR_EXPIRY';
    public const AGE_AKTIF       = 'AKTIF';

    public const NEAR_EXPIRY_DAYS = 14;

    /**
     * @var list<string>
     */
    public const VALID_REFERENCE_TYPES = [
        'RECEIVING_RM',
        'SPBB_OUT_RM',
        'SPBB_IN_PROD',
        'PROD_CONSUME',
        'QC_CONSUME',
        'IR_RECEIPT',
        'RETURN_RECEIPT',
        'DO_OUT',
    ];

    /**
     * @var list<string>
     */
    private const IN_REFERENCE_TYPES = [
        'RECEIVING_RM',
        'SPBB_IN_PROD',
        'IR_RECEIPT',
        'RETURN_RECEIPT',
    ];

    /**
     * @var list<string>
     */
    private const OUT_REFERENCE_TYPES = [
        'SPBB_OUT_RM',
        'PROD_CONSUME',
        'QC_CONSUME',
        'DO_OUT',
    ];

    private StockMutationRepositoryInterface $repo;

    public function __construct(?StockMutationRepositoryInterface $repo = null, ?BaseConnection $db = null)
    {
        $this->repo = $repo ?? new PgStockMutationRepository($db);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function stockIn(array $params): array
    {
        $params['movement_type'] = self::MOVEMENT_IN;

        return $this->mutate($params);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function stockOut(array $params): array
    {
        $params['movement_type'] = self::MOVEMENT_OUT;

        return $this->mutate($params);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array{
     *   ledger_id: int,
     *   balance_id: int,
     *   movement_type: string,
     *   qty_change: string,
     *   previous_balance: string,
     *   new_balance: string,
     *   reference_type: string,
     *   reference_number: string
     * }
     */
    public function mutate(array $params): array
    {
        $movementType    = strtoupper(trim((string) ($params['movement_type'] ?? '')));
        $referenceType   = strtoupper(trim((string) ($params['reference_type'] ?? '')));
        $referenceId     = (int) ($params['reference_id'] ?? 0);
        $referenceNumber = trim((string) ($params['reference_number'] ?? ''));
        $createdBy       = (int) ($params['created_by'] ?? 0);
        $notes           = isset($params['notes']) && trim((string) $params['notes']) !== ''
            ? mb_substr(trim((string) $params['notes']), 0, 255)
            : null;

        if (! in_array($movementType, [self::MOVEMENT_IN, self::MOVEMENT_OUT], true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'movement_type harus bernilai IN atau OUT.',
                ['movement_type' => ['Nilai tidak valid.']]
            );
        }

        if (! in_array($referenceType, self::VALID_REFERENCE_TYPES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'reference_type mutasi stok tidak valid.',
                ['reference_type' => ['Tipe referensi tidak terdaftar.']]
            );
        }

        if ($movementType === self::MOVEMENT_IN && ! in_array($referenceType, self::IN_REFERENCE_TYPES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                "reference_type '{$referenceType}' tidak valid untuk mutasi IN."
            );
        }

        if ($movementType === self::MOVEMENT_OUT && ! in_array($referenceType, self::OUT_REFERENCE_TYPES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                "reference_type '{$referenceType}' tidak valid untuk mutasi OUT."
            );
        }

        if ($referenceId <= 0 || $referenceNumber === '' || $createdBy <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'reference_id, reference_number, dan created_by wajib valid.'
            );
        }

        $qty = $this->normalizePositiveQty($params['qty'] ?? null);

        $itemId       = (int) ($params['item_id'] ?? 0);
        $warehouseId  = (int) ($params['warehouse_id'] ?? 0);
        $locationId   = (int) ($params['location_id'] ?? 0);
        $batchId      = (int) ($params['batch_id'] ?? 0);
        $salesOrderId = isset($params['sales_order_id']) && $params['sales_order_id'] !== '' && $params['sales_order_id'] !== null
            ? (int) $params['sales_order_id']
            : null;

        $item = $this->repo->findItem($itemId);
        if ($item === null) {
            throw DomainValidationException::notFound(
                'VAL-077',
                'Item bahan baku atau produk tidak ditemukan.',
                ['item_id' => ['Item tidak ditemukan.']]
            );
        }

        if ($item['item_type'] === 'JASA') {
            throw DomainValidationException::unprocessable(
                'VAL-077',
                'Item bertipe JASA (non-inventori) dilarang masuk ke stok atau stock ledger.',
                ['item_id' => ['Item JASA tidak dikelola sebagai inventori gudang.']]
            );
        }

        $warehouse = $this->repo->findWarehouse($warehouseId);
        if ($warehouse === null) {
            throw DomainValidationException::notFound(
                'VAL-002',
                'Gudang tidak ditemukan.',
                ['warehouse_id' => ['Gudang tidak ditemukan.']]
            );
        }

        $location = $this->repo->findLocation($locationId);
        if ($location === null || $location['warehouse_id'] !== $warehouseId) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Lokasi rak tidak ditemukan atau bukan milik gudang terkait.',
                ['location_id' => ['Lokasi tidak valid untuk gudang ini.']]
            );
        }

        // Stok bebas hasil kelebihan produksi hanya boleh lewat jalur
        // eksplisit IR Receipt (allow_free_stock), bukan mutasi umum.
        if ($warehouse['code'] === 'WH-FG' && ($salesOrderId === null || $salesOrderId <= 0)
            && empty($params['allow_free_stock'])) {
            throw DomainValidationException::unprocessable(
                'VAL-095',
                'Stok WH-FG wajib terkunci pada sales_order_id yang valid.',
                ['sales_order_id' => ['sales_order_id wajib diisi untuk mutasi WH-FG.']]
            );
        }

        if ($warehouse['code'] !== 'WH-FG' && $salesOrderId !== null) {
            throw DomainValidationException::unprocessable(
                'VAL-095',
                'sales_order_id hanya diperbolehkan untuk mutasi di gudang WH-FG.',
                ['sales_order_id' => ["Gudang {$warehouse['code']} tidak menggunakan kunci sales_order_id."]]
            );
        }

        $batch = $this->repo->findBatch($batchId);
        if ($batch === null) {
            throw DomainValidationException::notFound(
                'VAL-084',
                'Batch/Lot tidak ditemukan.',
                ['batch_id' => ['Batch tidak ditemukan.']]
            );
        }

        if ($batch['item_id'] !== $itemId) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Batch/Lot tidak sesuai dengan item yang dimutasikan.',
                ['batch_id' => ['Item pada batch tidak cocok.']]
            );
        }

        $nowWib = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:sP');

        $this->repo->transBegin();

        try {
            if ($movementType === self::MOVEMENT_IN) {
                $balance         = $this->repo->ensureAndLockBalance($itemId, $warehouseId, $locationId, $batchId, $salesOrderId, $nowWib);
                $previousBalance = $balance['qty_on_hand'];
                $newBalance      = bcadd($previousBalance, $qty, 4);
                $qtyChange       = $qty;
            } else {
                $balance = $this->repo->lockBalanceForOut($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
                $previousBalance = $balance !== null ? $balance['qty_on_hand'] : '0.0000';
                $newBalance      = bcsub($previousBalance, $qty, 4);

                if ($balance === null || bccomp($newBalance, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-094',
                        'Kuantitas keluar melebihi saldo tersedia pada gudang sumber.',
                        ['qty' => ["Saldo tersedia ({$previousBalance}) tidak mencukupi untuk pengeluaran ({$qty})."]]
                    );
                }

                $qtyChange = '-' . $qty;
            }

            $balanceId = $balance['id'];
            $this->repo->updateBalance($balanceId, $newBalance, $nowWib);

            $ledgerId = $this->repo->insertLedger([
                'movement_type'    => $movementType,
                'item_id'          => $itemId,
                'warehouse_id'     => $warehouseId,
                'location_id'      => $locationId,
                'batch_id'         => $batchId,
                'sales_order_id'   => $salesOrderId,
                'qty_change'       => $qtyChange,
                'reference_type'   => $referenceType,
                'reference_id'     => $referenceId,
                'reference_number' => $referenceNumber,
                'notes'            => $notes,
                'created_by'       => $createdBy,
                'created_at'       => $nowWib,
            ]);

            $this->repo->transCommit();
        } catch (Throwable $e) {
            $this->repo->transRollback();
            throw $e;
        }

        return [
            'ledger_id'        => $ledgerId,
            'balance_id'       => $balanceId,
            'movement_type'    => $movementType,
            'qty_change'       => $qtyChange,
            'previous_balance' => $previousBalance,
            'new_balance'      => $newBalance,
            'reference_type'   => $referenceType,
            'reference_number' => $referenceNumber,
        ];
    }

    /**
     * Classifies batch age relative to reference date (defaults to today WIB):
     * - EXPIRED: expired_date <= refDate
     * - NEAR_EXPIRY: 1..14 days remaining
     * - AKTIF: > 14 days remaining
     */
    public function classifyBatchAge(string $expiredDate, ?string $refDate = null): string
    {
        $tz  = new DateTimeZone('Asia/Jakarta');
        $exp = DateTimeImmutable::createFromFormat('!Y-m-d', trim($expiredDate), $tz);

        if ($exp === false || $exp->format('Y-m-d') !== trim($expiredDate)) {
            throw DomainValidationException::badRequest(
                'VAL-002',
                'Format expired_date harus YYYY-MM-DD.',
                ['expired_date' => ['Tanggal kedaluwarsa tidak valid.']]
            );
        }

        if ($refDate !== null && trim($refDate) !== '') {
            $ref = DateTimeImmutable::createFromFormat('!Y-m-d', trim($refDate), $tz);
            if ($ref === false || $ref->format('Y-m-d') !== trim($refDate)) {
                throw DomainValidationException::badRequest(
                    'VAL-002',
                    'Format refDate harus YYYY-MM-DD.',
                    ['ref_date' => ['Tanggal acuan tidak valid.']]
                );
            }
        } else {
            $todayStr = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
            $ref      = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz);
        }

        $diffDays = (int) $ref->diff($exp)->format('%r%a');

        if ($diffDays <= 0) {
            return self::AGE_EXPIRED;
        }

        if ($diffDays <= self::NEAR_EXPIRY_DAYS) {
            return self::AGE_NEAR_EXPIRY;
        }

        return self::AGE_AKTIF;
    }

    private function normalizePositiveQty(mixed $rawQty): string
    {
        if (is_int($rawQty) || is_float($rawQty)) {
            $str = number_format((float) $rawQty, 4, '.', '');
        } elseif (is_string($rawQty)) {
            $str = trim($rawQty);
        } else {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Kuantitas harus berupa angka lebih dari 0.',
                ['qty' => ['Kuantitas tidak valid.']]
            );
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $str)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Kuantitas harus berupa angka lebih dari 0.',
                ['qty' => ['Kuantitas harus bernilai numerik positif.']]
            );
        }

        $normalized = bcadd($str, '0', 4);
        if (bccomp($normalized, '0.0000', 4) <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Kuantitas harus berupa angka lebih dari 0.',
                ['qty' => ['Kuantitas tidak boleh nol atau negatif.']]
            );
        }

        return $normalized;
    }
}
