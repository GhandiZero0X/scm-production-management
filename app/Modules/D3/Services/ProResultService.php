<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\ProResultQueryServiceInterface;
use App\Contracts\D3\ProResultServiceInterface;
use App\Contracts\D4\InspectionReportQueryServiceInterface;
use App\Contracts\D4\QcQueueServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\PgProResultRepository;
use App\Modules\D3\Repositories\ProResultRepositoryInterface;
use App\Modules\D3\Support\D3ValidationHelper;
use App\Modules\D3\Support\FgExpiryCalculator;
use App\Modules\D3\Support\FinancialVisibility;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

class ProResultService implements ProResultQueryServiceInterface, ProResultServiceInterface
{
    private BaseConnection $db;
    private ProResultRepositoryInterface $repo;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;
    private ?QcQueueServiceInterface $qcQueue;
    private ?InspectionReportQueryServiceInterface $irQuery;

    public function __construct(
        ?ProResultRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?QcQueueServiceInterface $qcQueue = null,
        ?InspectionReportQueryServiceInterface $irQuery = null
    ) {
        $this->repo        = $repo ?? new PgProResultRepository();
        $this->db          = $this->repo->connection();
        $this->auditLog    = $auditLog ?? Services::auditLog();
        $this->idempotency = $idempotency ?? Services::idempotencyGuard();
        $this->qcQueue     = $qcQueue;
        $this->irQuery     = $irQuery;
    }

    /** @return array{rows: list<array<string, mixed>>, ready_pros: list<array<string, mixed>>} */
    public function indexData(array $filters = []): array
    {
        $rows = array_map(static function (array $row): array {
            if (array_key_exists('l3_execution_notes', $row)) {
                $row['variance_reason'] = trim((string) $row['l3_execution_notes']) !== '' ? (string) $row['l3_execution_notes'] : null;
            }
            $row['shelf_life_months_snapshot'] = FgExpiryCalculator::resolveShelfLifeMonths(
                $row['shelf_life_months_snapshot'] ?? $row['shelf_life_months'] ?? null
            );
            $row['packaging_date'] = FgExpiryCalculator::packagingDate($row['l3_completed_at'] ?? null);

            return $row;
        }, $this->repo->listResults($filters));

        $readyPros = array_map(static function (array $pro): array {
            $shelfLife = FgExpiryCalculator::resolveShelfLifeMonths($pro['shelf_life_months'] ?? null);
            $pro['shelf_life_months_snapshot'] = $shelfLife;
            $pro['packaging_date']             = FgExpiryCalculator::packagingDate($pro['l3_completed_at'] ?? null);
            $pro['expired_date']               = FgExpiryCalculator::calculateOrNull($pro['l3_completed_at'] ?? null, $shelfLife);

            return $pro;
        }, $this->repo->listReadyPros());

        return [
            'rows'       => $rows,
            'ready_pros' => $readyPros,
        ];
    }

    /** @return array<string, mixed>|null */
    public function getDetail(int $id): ?array
    {
        $res = $this->repo->findResult($id);
        if ($res === null) {
            return null;
        }

        if (array_key_exists('l3_execution_notes', $res)) {
            $res['variance_reason'] = trim((string) $res['l3_execution_notes']) !== '' ? (string) $res['l3_execution_notes'] : null;
        }
        $res['shelf_life_months_snapshot'] = FgExpiryCalculator::resolveShelfLifeMonths(
            $res['shelf_life_months_snapshot'] ?? $res['shelf_life_months'] ?? null
        );
        $res['packaging_date'] = FgExpiryCalculator::packagingDate($res['l3_completed_at'] ?? null);
        $proId = (int) $res['pro_id'];
        $db = $this->repo->connection();
        $hasReasonCol = $db->fieldExists('variance_reason', 'wo_bom_snapshots');
        $reasonSelect = $hasReasonCol ? 's.variance_reason' : "NULL::text AS variance_reason";
        $usageVariances = $db->query(
            "SELECT wo.wo_type, wo.level_name, s.item_type_snapshot,
                    i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                    CASE WHEN s.item_type_snapshot = 'RM' AND s.qty_recipe > 0 THEN s.qty_recipe ELSE s.qty_required END AS qty_standard,
                    s.qty_consumed,
                    (s.qty_consumed - CASE WHEN s.item_type_snapshot = 'RM' AND s.qty_recipe > 0 THEN s.qty_recipe ELSE s.qty_required END) AS variance_qty,
                    {$reasonSelect}
             FROM wo_bom_snapshots s
             INNER JOIN work_orders wo ON wo.id = s.work_order_id
             INNER JOIN items i ON i.id = s.item_id
             INNER JOIN units u ON u.id = i.unit_id
             WHERE wo.pro_id = ?
               AND s.item_type_snapshot IN ('RM', 'JASA')
             ORDER BY CASE wo.wo_type WHEN 'L1' THEN 1 WHEN 'L2' THEN 2 WHEN 'L3' THEN 3 ELSE 4 END ASC,
                      CASE s.item_type_snapshot WHEN 'RM' THEN 1 ELSE 2 END ASC,
                      i.code ASC",
            [$proId]
        )->getResultArray();

        return [
            'result'          => $res,
            'work_orders'     => $this->repo->findProWorkOrders($proId),
            'usage_variances' => $usageVariances,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function recordResult(array $input, array $actor, string $source = 'web', ?string $idempotencyKey = null): array
    {
        $role = trim((string) ($actor['role_code'] ?? ''));
        if ($role !== 'production') {
            throw DomainValidationException::forbidden('VAL-003', 'Hanya Production Staff yang dapat mencatat PRO Result.');
        }
        $key = $source === 'api' ? $this->idempotency->requireKey($idempotencyKey) : null;

        $actorId = (int) ($actor['id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'Pengguna tidak valid.');
        }
        if (FinancialVisibility::financialInputKeys($input) !== []) {
            throw DomainValidationException::forbidden('VAL-003', 'Production tidak boleh mengisi HPP, harga, biaya, atau margin.');
        }
        $proId = D3ValidationHelper::optionalPositiveInt($input['pro_id'] ?? null, 'pro_id', 'PRO') ?? 0;
        foreach (['qty_good', 'qty_reject', 'qty_rework', 'hpp', 'standard_cost', 'price', 'margin'] as $forbidden) {
            if (array_key_exists($forbidden, $input)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty bagus, reject, rework, dan HPP tidak diisi Production. Nilai itu berasal dari QC dan PPIC.');
            }
        }
        $submittedQty = array_key_exists('qty_produced', $input) && $input['qty_produced'] !== '' && $input['qty_produced'] !== null
            ? D3ValidationHelper::decimal($input['qty_produced'], 'qty_produced', 'Qty Hasil Produksi', 4, false, false, 'PCS') : null;
        if ($proId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'PRO wajib dipilih.');
        }
        // variance_reason dari pemanggil diabaikan: sumber alasan hanya Catatan WO L3.

        $this->db->transBegin();
        try {
            if ($key !== null) {
                $this->idempotency->claimInAuditLog('D3', 'CREATE_PRO_RESULT', $key);
            }
            $pro = $this->repo->lockPro($proId);
            if ($pro === null) {
                throw DomainValidationException::notFound('VAL-004', 'Production Order tidak ditemukan.');
            }
            if ($this->repo->hasResultForPro($proId)) {
                throw DomainValidationException::unprocessable('VAL-002', 'PRO Result untuk PRO ini sudah pernah dicatat.');
            }

            $workOrders = $this->repo->findProWorkOrders($proId);
            if ($workOrders === []) {
                throw DomainValidationException::unprocessable('VAL-002', 'PRO belum memiliki Work Order.');
            }
            foreach ($workOrders as $wo) {
                if (($wo['status'] ?? '') !== 'Completed' || ($wo['qc_status'] ?? '') !== 'LULUS') {
                    throw DomainValidationException::unprocessable(
                        'VAL-002',
                        'PRO Result ditahan: Work Order ' . ($wo['wo_number'] ?? '') . ' belum Completed dan Lulus QC.'
                    );
                }
            }

            $byType = [];
            foreach ($workOrders as $wo) {
                $byType[(string) ($wo['wo_type'] ?? '')] = $wo;
            }
            $finalWo = $byType['L3'] ?? null;
            if ($finalWo === null) {
                throw DomainValidationException::unprocessable('VAL-002', 'WO L3 belum tersedia untuk PRO Result.');
            }
            $qtyOutput = PpicMasterService::decimal($finalWo['qty_output'] ?? '0', 4);
            if (bccomp($qtyOutput, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty hasil produksi WO L3 masih 0, PRO Result belum dapat dicatat.');
            }
            if ($submittedQty !== null && bccomp($submittedQty, $qtyOutput, 4) !== 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty PRO Result harus sama dengan qty hasil produksi WO L3 (' . $qtyOutput . ' PCS).');
            }
            $qtyProduced = $qtyOutput;
            $qtyGood     = $qtyOutput;
            $qtyReject   = '0.0000';
            $qtyRework   = '0.0000';
            $qtyTarget = PpicMasterService::decimal($pro['qty_target'] ?? '0', 4);
            $varianceReason = trim((string) ($finalWo['execution_notes'] ?? ''));
            if (bccomp($qtyGood, $qtyTarget, 4) !== 0 && $varianceReason === '') {
                throw DomainValidationException::unprocessable('VAL-002', 'Catatan WO L3 wajib diisi sebagai alasan selisih hasil akhir dari target PRO.');
            }
            $batchNumber = trim((string) ($pro['batch_number'] ?? ''));
            if ($batchNumber === '') {
                throw DomainValidationException::unprocessable('VAL-002', 'Nomor batch produksi belum dibuat. Rilis WO terlebih dahulu.');
            }

            $l3CompletedAt = $finalWo['completed_at'] ?? null;
            if ($l3CompletedAt === null || trim((string) $l3CompletedAt) === '') {
                throw DomainValidationException::unprocessable('VAL-002', 'Waktu selesai WO L3 Pengemasan belum tercatat sehingga tanggal kedaluwarsa tidak dapat dihitung.');
            }
            $shelfLifeMonths      = FgExpiryCalculator::resolveShelfLifeMonths($pro['shelf_life_months'] ?? null);
            $calculatedExpiredDate = FgExpiryCalculator::calculate((string) $l3CompletedAt, $shelfLifeMonths);

            if (array_key_exists('expired_date', $input) && D3ValidationHelper::date($input['expired_date'], 'expired_date', 'Tanggal kedaluwarsa') !== '' && D3ValidationHelper::date($input['expired_date'], 'expired_date', 'Tanggal kedaluwarsa') !== $calculatedExpiredDate) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Tanggal kedaluwarsa produk jadi dihitung dan dikunci otomatis dari WO L3 Pengemasan (' . $calculatedExpiredDate . ') dan tidak dapat diubah manual.',
                    ['expired_date' => ['Tanggal kedaluwarsa dikunci otomatis dari WO L3 Pengemasan.']]
                );
            }
            if (array_key_exists('shelf_life_months_snapshot', $input) && $input['shelf_life_months_snapshot'] !== '' && $input['shelf_life_months_snapshot'] !== null && D3ValidationHelper::positiveInt($input['shelf_life_months_snapshot'], 'shelf_life_months_snapshot', 'Masa simpan', 600) !== $shelfLifeMonths) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Masa simpan produk jadi mengikuti Master Item (' . $shelfLifeMonths . ' bulan) dan tidak dapat diubah manual.',
                    ['shelf_life_months_snapshot' => ['Masa simpan dikunci otomatis dari Master Item.']]
                );
            }

            $mat      = PpicMasterService::decimal($pro['total_hpp_material'] ?? '0', 2);
            $ovh      = PpicMasterService::decimal($pro['total_hpp_overhead'] ?? '0', 2);
            $spbbLjt  = PpicMasterService::decimal($pro['total_hpp_spbb_lanjutan'] ?? '0', 2);
            $leftover = PpicMasterService::decimal($pro['total_hpp_leftover_deduction'] ?? '0', 2);

            $totalHpp = bcsub(bcadd(bcadd($mat, $ovh, 2), $spbbLjt, 2), $leftover, 2);
            if (bccomp($totalHpp, '0.00', 2) < 0) {
                $totalHpp = '0.00';
            }
            $hppPerUnit = bcdiv($totalHpp, $qtyGood, 2);
            $now        = \App\Libraries\AppClock::dbNowWib();

            $resultId = $this->repo->insertResult([
                'pro_id'                     => $proId,
                'qty_produced'               => $qtyProduced,
                'qty_good'                   => $qtyGood,
                'qty_reject'                 => $qtyReject,
                'qty_rework'                 => $qtyRework,
                'variance_reason'            => $varianceReason !== '' ? $varianceReason : null,
                'status'                     => 'Pending QC',
                'total_hpp_snapshot'         => $totalHpp,
                'hpp_per_unit_snapshot'      => $hppPerUnit,
                'shelf_life_months_snapshot' => $shelfLifeMonths,
                'expired_date'               => $calculatedExpiredDate,
                'created_by'                 => $actorId,
                'created_at'                 => $now,
            ]);

            $this->repo->updatePro($proId, [
                'status'       => 'Completed',
                'total_hpp'    => $totalHpp,
                'hpp_per_unit' => $hppPerUnit,
                'updated_at'   => $now,
            ]);

            // Daftarkan ke antrean QC D4 (API-28) dalam transaksi yang sama.
            // Wiring produksi ada di Config\Services::proResult().
            $qcQueue = $this->qcQueue ?? Services::qcQueue();
            $qcQueue->registerProResult([
                'pro_result_id'              => $resultId,
                'pro_id'                     => $proId,
                'pro_number'                 => $pro['pro_number'],
                'pro_type'                   => (string) ($pro['pro_type'] ?? 'TUNGGAL'),
                'item_fg_id'                 => (int) $pro['item_fg_id'],
                'qty_produced'               => $qtyProduced,
                'qty_good'                   => $qtyGood,
                'qty_reject'                 => $qtyReject,
                'qty_rework'                 => $qtyRework,
                'batch_number'               => $batchNumber,
                'shelf_life_months_snapshot' => $shelfLifeMonths,
                'expired_date'               => $calculatedExpiredDate,
                'variance_qty'               => bcsub($qtyGood, $qtyTarget, 4),
                'variance_reason'            => $varianceReason,
                'total_hpp_snapshot'         => $totalHpp,
                'hpp_per_unit_snapshot'      => $hppPerUnit,
                'created_by'                 => $actorId,
            ], $idempotencyKey);

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D3',
                'action'          => 'CREATE_PRO_RESULT',
                'status'          => 'SUCCESS',
                'entity_type'     => 'pro_results',
                'entity_id'       => $resultId,
                'entity_label'    => (string) $pro['pro_number'],
                'document_number' => (string) $pro['pro_number'],
                'new_values'      => [
                    'batch_number'               => $batchNumber,
                    'shelf_life_months_snapshot' => $shelfLifeMonths,
                    'expired_date'               => $calculatedExpiredDate,
                    'qty_produced'               => $qtyProduced,
                    'qty_good'                   => $qtyGood,
                    'qty_reject'                 => $qtyReject,
                    'qty_rework'                 => $qtyRework,
                    'variance_qty'               => bcsub($qtyGood, $qtyTarget, 4),
                    'variance_reason'            => $varianceReason,
                    'total_hpp'                  => $totalHpp,
                    'hpp_per_unit'               => $hppPerUnit,
                ],
                'payload'         => array_filter([
                    'source' => $source, 'idempotency_key' => $idempotencyKey,
                ], static fn ($value): bool => $value !== null),
                'source'          => $source === 'api' ? 'api' : 'app',
                'user_id'         => $actorId,
                'actor_username'  => (string) ($actor['username'] ?? ''),
                'role_code'       => (string) ($actor['role_code'] ?? 'production'),
                'ip_address'      => (string) ($actor['ip'] ?? '127.0.0.1'),
                'user_agent'      => (string) ($actor['user_agent'] ?? 'cli'),
            ]);

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Transaksi simpan PRO Result gagal.');
            }
            $this->db->transCommit();

            return $this->getDetail($resultId) ?? ['result' => ['id' => $resultId]];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $this->asD3Exception($e);
        }
    }

    public function listPendingQc(array $filter = []): array
    {
        $status = trim((string) ($filter['status'] ?? 'Pending QC'));
        if ($status === '') {
            $status = 'Pending QC';
        }
        if (! in_array($status, ['Pending QC', 'Inspected'], true)) {
            throw DomainValidationException::badRequest(
                'VAL-002',
                'Parameter status tidak valid.',
                ['status' => ['Parameter status harus Pending QC atau Inspected.']]
            );
        }

        $limit = D3ValidationHelper::positiveInt($filter['limit'] ?? 100, 'limit', 'Batas data', 500);
        $rows  = $this->repo->listResults(array_merge($filter, [
            'status' => $status,
            'limit'  => $limit,
        ]));

        return array_map(fn (array $row): array => $this->normalizeContractRow($row), array_slice($rows, 0, $limit));
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listPendingQcPage(array $filter = []): array
    {
        $limit  = D3ValidationHelper::positiveInt($filter['limit'] ?? 100, 'limit', 'Batas data', 500);
        $offsetRaw = $filter['offset'] ?? 0;
        $offset = $offsetRaw === 0 || $offsetRaw === '0' ? 0 : D3ValidationHelper::positiveInt($offsetRaw, 'offset', 'Offset', 10000000);
        if (isset($filter['page']) && $filter['page'] !== '' && $filter['page'] !== null) {
            $offset = (D3ValidationHelper::positiveInt($filter['page'], 'page', 'Halaman', 100000) - 1) * $limit;
        }
        $data  = $this->listPendingQc(array_merge($filter, ['limit' => $limit, 'offset' => $offset]));
        $status = trim((string) ($filter['status'] ?? 'Pending QC')) ?: 'Pending QC';
        $total = method_exists($this->repo, 'countResults')
            ? $this->repo->countResults(['status' => $status])
            : $offset + count($data);

        return [
            'data' => $data,
            'meta' => [
                'total'     => $total,
                'limit'     => $limit,
                'offset'    => $offset,
                'page'      => $limit > 0 ? intdiv($offset, $limit) + 1 : 1,
                'truncated' => ($offset + count($data)) < $total,
            ],
        ];
    }

    public function getById(int $proResultId): array
    {
        if ($proResultId <= 0) {
            throw DomainValidationException::badRequest('VAL-002', 'pro_result_id tidak valid.', ['pro_result_id' => ['pro_result_id tidak valid.']]);
        }

        $row = $this->repo->findResult($proResultId);
        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'PRO Result tidak ditemukan.');
        }

        return $this->normalizeContractRow($row);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeContractRow(array $row): array
    {
        $id        = (int) ($row['id'] ?? $row['pro_result_id'] ?? 0);
        $netWeight = PpicMasterService::decimal($row['net_weight_grams'] ?? '0', 2);
        if (bccomp($netWeight, '0.00', 2) <= 0) {
            $netWeight = '100.00';
        }

        $row['id']                         = $id;
        $row['pro_result_id']              = $id;
        $row['pro_id']                     = (int) ($row['pro_id'] ?? 0);
        $row['item_fg_id']                 = isset($row['item_fg_id']) ? (int) $row['item_fg_id'] : (isset($row['item_id']) ? (int) $row['item_id'] : null);
        $row['batch_number']               = (string) ($row['batch_number'] ?? '');
        $row['net_weight_grams']           = $netWeight;
        $row['shelf_life_months_snapshot'] = FgExpiryCalculator::resolveShelfLifeMonths(
            $row['shelf_life_months_snapshot'] ?? $row['shelf_life_months'] ?? null
        );
        $row['expired_date']               = isset($row['expired_date']) && trim((string) $row['expired_date']) !== ''
            ? substr(trim((string) $row['expired_date']), 0, 10)
            : FgExpiryCalculator::calculateOrNull($row['l3_completed_at'] ?? null, $row['shelf_life_months_snapshot']);
        $row['packaging_date']             = FgExpiryCalculator::packagingDate($row['l3_completed_at'] ?? null);
        $row['output_uom']        = 'PCS';
        $row['output_item_name']  = (string) ($row['output_item_name'] ?? $row['item_name'] ?? '');
        $row['unit_base']         = (string) ($row['unit_base'] ?? $row['unit_code'] ?? 'PCS');
        $row['qty_produced']      = PpicMasterService::decimal($row['qty_produced'] ?? '0', 4);
        $row['qty_good']          = PpicMasterService::decimal($row['qty_good'] ?? $row['qty_produced'], 4);
        $row['qty_reject']        = PpicMasterService::decimal($row['qty_reject'] ?? '0', 4);
        $row['qty_rework']        = PpicMasterService::decimal($row['qty_rework'] ?? '0', 4);
        $row['qty_target']        = PpicMasterService::decimal($row['qty_target'] ?? '0', 4);
        $row['variance_qty']      = bcsub($row['qty_good'], $row['qty_target'], 4);
        if (array_key_exists('l3_execution_notes', $row)) {
            $row['variance_reason'] = trim((string) $row['l3_execution_notes']) !== '' ? (string) $row['l3_execution_notes'] : null;
        } elseif (! array_key_exists('variance_reason', $row)) {
            $row['variance_reason'] = null;
        }
        if (isset($row['created_at']) && is_string($row['created_at'])) {
            $row['created_at'] = $this->formatIsoWib($row['created_at']);
        }

        return $row;
    }

    private function formatIsoWib(string $timestamp): string
    {
        return \App\Libraries\AppClock::toIsoWib($timestamp) ?? $timestamp;
    }

    public function markInspected(int $proResultId, int $irId, ?string $idempotencyKey = null): array
    {
        if ($proResultId <= 0 || $irId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'Parameter pro_result_id dan ir_id wajib valid.');
        }

        $cleanKey = null;
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $cleanKey = $this->idempotency->requireKey($idempotencyKey);
        }

        $managedTx = $this->db->transDepth === 0;
        if ($managedTx) {
            $this->db->transBegin();
        }

        try {
            $row = $this->repo->lockResult($proResultId);
            if ($row === null) {
                throw DomainValidationException::notFound('VAL-004', 'PRO Result tidak ditemukan.');
            }

            // IR harus benar-benar milik PRO Result ini (kontrak D4 API-31),
            // bukan sekadar angka ir_id dari pemanggil.
            $irQuery = $this->irQuery ?? Services::inspectionReportQuery();
            try {
                $ir = $irQuery->getEvidence($irId);
            } catch (Throwable $e) {
                if (method_exists($e, 'getErrorCode') && method_exists($e, 'getHttpStatus')) {
                    throw new DomainValidationException((string) $e->getErrorCode(), $e->getMessage(), (int) $e->getHttpStatus());
                }
                throw $e;
            }
            if ((int) ($ir['pro_result_id'] ?? 0) !== $proResultId) {
                throw DomainValidationException::unprocessable('VAL-002', 'Inspection Report tidak terhubung ke PRO Result ini.');
            }

            $currentStatus = (string) ($row['status'] ?? '');
            if ($currentStatus === 'Inspected') {
                // Replay dengan IR yang sama bersifat idempoten; status final
                // tidak ditulis ulang dan audit tidak diduplikasi.
                if ($managedTx) {
                    $this->db->transCommit();
                }

                return array_merge($this->normalizeContractRow($row), [
                    'pro_result_id'   => $proResultId,
                    'pro_id'          => (int) $row['pro_id'],
                    'previous_status' => $currentStatus,
                    'new_status'      => 'Inspected',
                    'status'          => 'Inspected',
                    'ir_id'           => $irId,
                    'already_done'    => true,
                ]);
            }
            if ($currentStatus !== 'Pending QC') {
                throw DomainValidationException::conflict('VAL-002', 'Status PRO Result tidak dapat diubah ke Inspected dari status ' . $currentStatus . '.');
            }

            if ($cleanKey !== null) {
                $this->idempotency->claimInAuditLog('D3', 'MARK_PRO_RESULT_INSPECTED', $cleanKey);
            }

            $this->repo->updateResult($proResultId, ['status' => 'Inspected']);

            $inspectorId = (int) ($ir['inspector_id'] ?? 0);
            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D3',
                'action'          => 'MARK_PRO_RESULT_INSPECTED',
                'status'          => 'SUCCESS',
                'entity_type'     => 'pro_results',
                'entity_id'       => $proResultId,
                'entity_label'    => (string) ($row['pro_number'] ?? ('PRO-RES-' . $proResultId)),
                'document_number' => (string) ($ir['ir_number'] ?? ''),
                'old_values'      => ['status' => $currentStatus],
                'new_values'      => ['status' => 'Inspected', 'ir_id' => $irId],
                'payload'         => array_filter([
                    'source'          => 'app',
                    'ir_id'           => $irId,
                    'idempotency_key' => $cleanKey,
                ], static fn ($value): bool => $value !== null),
                'source'          => $inspectorId > 0 ? 'app' : 'system',
                'user_id'         => $inspectorId > 0 ? $inspectorId : null,
                'actor_username'  => $inspectorId > 0 ? 'qc_inspector' : null,
                'role_code'       => $inspectorId > 0 ? 'qc_inspector' : null,
                'ip_address'      => '127.0.0.1',
                'user_agent'      => 'cli',
            ]);

            if ($managedTx) {
                if ($this->db->transStatus() === false) {
                    throw new \RuntimeException('Transaksi markInspected gagal.');
                }
                $this->db->transCommit();
            }

            $updated = $this->repo->findResult($proResultId) ?? $row;

            return array_merge($this->normalizeContractRow($updated), [
                'pro_result_id'   => $proResultId,
                'pro_id'          => (int) $row['pro_id'],
                'previous_status' => $currentStatus,
                'new_status'      => 'Inspected',
                'status'          => 'Inspected',
                'ir_id'           => $irId,
                'already_done'    => false,
            ]);
        } catch (Throwable $e) {
            if ($managedTx && $this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            throw $e;
        }
    }

    private function asD3Exception(Throwable $e): Throwable
    {
        if ($e instanceof DomainValidationException) {
            return $e;
        }
        if (method_exists($e, 'getErrorCode') && method_exists($e, 'getHttpStatus')) {
            return new DomainValidationException(
                (string) $e->getErrorCode(),
                $e->getMessage(),
                (int) $e->getHttpStatus(),
                method_exists($e, 'getErrors') ? (array) $e->getErrors() : []
            );
        }

        return $e;
    }
}
