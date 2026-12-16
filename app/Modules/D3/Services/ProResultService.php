<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\ProResultQueryServiceInterface;
use App\Contracts\D3\ProResultServiceInterface;
use App\Contracts\D4\QcQueueServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\PgProResultRepository;
use App\Modules\D3\Repositories\ProResultRepositoryInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use Throwable;

class ProResultService implements ProResultQueryServiceInterface, ProResultServiceInterface
{
    private BaseConnection $db;
    private ProResultRepositoryInterface $repo;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;
    private ?QcQueueServiceInterface $qcQueue;

    public function __construct(
        ?ProResultRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?QcQueueServiceInterface $qcQueue = null
    ) {
        $this->repo        = $repo ?? new PgProResultRepository();
        $this->db          = $this->repo->connection();
        $this->auditLog    = $auditLog ?? Services::auditLog();
        $this->idempotency = $idempotency ?? Services::idempotencyGuard();
        $this->qcQueue     = $qcQueue;
    }

    /** @return array{rows: list<array<string, mixed>>, ready_pros: list<array<string, mixed>>} */
    public function indexData(array $filters = []): array
    {
        return [
            'rows'       => $this->repo->listResults($filters),
            'ready_pros' => $this->repo->listReadyPros(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function getDetail(int $id): ?array
    {
        $res = $this->repo->findResult($id);
        if ($res === null) {
            return null;
        }

        return [
            'result'      => $res,
            'work_orders' => $this->repo->findProWorkOrders((int) $res['pro_id']),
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
        if ($source === 'api') {
            $key = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueInAuditLog('D3', 'CREATE_PRO_RESULT', $key);
        }

        $proId       = (int) ($input['pro_id'] ?? 0);
        $qtyProduced = PpicMasterService::decimal($input['qty_produced'] ?? '0', 4);

        if ($proId <= 0 || bccomp($qtyProduced, '0.0000', 4) <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'PRO dan Qty Hasil Produksi (> 0) wajib diisi.');
        }

        $this->db->transBegin();
        try {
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

            $mat      = PpicMasterService::decimal($pro['total_hpp_material'] ?? '0', 2);
            $ovh      = PpicMasterService::decimal($pro['total_hpp_overhead'] ?? '0', 2);
            $spbbLjt  = PpicMasterService::decimal($pro['total_hpp_spbb_lanjutan'] ?? '0', 2);
            $leftover = PpicMasterService::decimal($pro['total_hpp_leftover_deduction'] ?? '0', 2);

            $totalHpp = bcsub(bcadd(bcadd($mat, $ovh, 2), $spbbLjt, 2), $leftover, 2);
            if (bccomp($totalHpp, '0.00', 2) < 0) {
                $totalHpp = '0.00';
            }
            $hppPerUnit = bcdiv($totalHpp, $qtyProduced, 2);
            $now        = date('Y-m-d H:i:sP');

            $resultId = $this->repo->insertResult([
                'pro_id'                => $proId,
                'qty_produced'          => $qtyProduced,
                'status'                => 'Pending QC',
                'total_hpp_snapshot'    => $totalHpp,
                'hpp_per_unit_snapshot' => $hppPerUnit,
                'created_by'            => (int) ($actor['id'] ?? 1),
                'created_at'            => $now,
            ]);

            $this->repo->updatePro($proId, [
                'status'       => 'Completed',
                'total_hpp'    => $totalHpp,
                'hpp_per_unit' => $hppPerUnit,
                'updated_at'   => $now,
            ]);

            if ($this->qcQueue !== null) {
                $this->qcQueue->registerProResult([
                    'pro_result_id'         => $resultId,
                    'pro_id'                => $proId,
                    'pro_number'            => $pro['pro_number'],
                    'item_fg_id'            => (int) $pro['item_fg_id'],
                    'qty_produced'          => $qtyProduced,
                    'total_hpp_snapshot'    => $totalHpp,
                    'hpp_per_unit_snapshot' => $hppPerUnit,
                ]);
            }

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D3',
                'action'          => 'CREATE_PRO_RESULT',
                'status'          => 'SUCCESS',
                'entity_type'     => 'pro_results',
                'entity_id'       => $resultId,
                'entity_label'    => (string) $pro['pro_number'],
                'user_id'         => (int) ($actor['id'] ?? 1),
                'username'        => (string) ($actor['username'] ?? 'production'),
                'role_code'       => (string) ($actor['role_code'] ?? 'production'),
                'ip_address'      => (string) ($actor['ip'] ?? '127.0.0.1'),
                'user_agent'      => (string) ($actor['user_agent'] ?? 'cli'),
                'idempotency_key' => $idempotencyKey,
                'metadata'        => ['qty_produced' => $qtyProduced, 'total_hpp' => $totalHpp, 'hpp_per_unit' => $hppPerUnit],
            ]);

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Transaksi simpan PRO Result gagal.');
            }
            $this->db->transCommit();

            return $this->getDetail($resultId) ?? ['result' => ['id' => $resultId]];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function listPendingQc(array $filter = []): array
    {
        return $this->repo->listResults(['status' => 'Pending QC'] + $filter);
    }

    public function getById(int $proResultId): array
    {
        $row = $this->repo->findResult($proResultId);
        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'PRO Result tidak ditemukan.');
        }

        return $row;
    }

    public function markInspected(int $proResultId, int $irId, ?string $idempotencyKey = null): array
    {
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueInAuditLog('D3', 'MARK_PRO_RESULT_INSPECTED', $idempotencyKey);
        }

        $row = $this->repo->findResult($proResultId);
        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'PRO Result tidak ditemukan.');
        }
        $this->repo->updateResult($proResultId, ['status' => 'Inspected']);

        return $this->repo->findResult($proResultId) ?? $row;
    }
}
