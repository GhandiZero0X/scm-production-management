<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\WorkOrderMaterialSyncServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\AuditLogService;
use App\Modules\D2\Services\IdempotencyGuard;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Native D3 service for API-23 (PATCH /api/v1/production/work-orders/{id}/spbb-sync).
 */
class WorkOrderMaterialSyncService implements WorkOrderMaterialSyncServiceInterface
{
    private BaseConnection $db;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;

    public function __construct(
        ?BaseConnection $db = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null
    ) {
        $this->db          = $db ?? Database::connect();
        $this->auditLog    = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency = $idempotency ?? new IdempotencyGuard($this->db);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function syncPostedSpbb(int $woId, array $payload, ?string $idempotencyKey = null): array
    {
        if ($woId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'work_order_id tidak valid.');
        }

        $actorId = (int) ($payload['actor_id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'actor_id wajib diisi.');
        }

        $cleanKey = null;
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $cleanKey = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueInAuditLog('D3', 'SPBB_SYNC', $cleanKey, 'VAL-086');
        }

        $spbbType     = strtoupper(trim((string) ($payload['spbb_type'] ?? 'AWAL')));
        if (! in_array($spbbType, ['AWAL', 'LANJUTAN'], true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'spbb_type harus AWAL atau LANJUTAN.');
        }
        $parentSpbbId = isset($payload['parent_spbb_id']) && $payload['parent_spbb_id'] !== ''
            ? (int) $payload['parent_spbb_id']
            : null;
        $nowWib       = \App\Libraries\AppClock::dbNowWib();

        $this->db->transBegin();

        try {
            $wo = $this->db->query(
                'SELECT id, pro_id, wo_number, wo_type, status FROM work_orders WHERE id = ? FOR UPDATE',
                [$woId]
            )->getRowArray();

            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }

            $proId = (int) $wo['pro_id'];
            $pro   = $this->db->query(
                <<<'SQL'
                SELECT id, pro_number, qty_target,
                       total_hpp_material, total_hpp_overhead,
                       total_hpp_spbb_lanjutan, total_hpp_leftover_deduction,
                       total_hpp, hpp_per_unit
                FROM production_orders
                WHERE id = ?
                FOR UPDATE
                SQL,
                [$proId]
            )->getRowArray();

            if ($pro === null) {
                throw DomainValidationException::notFound('VAL-004', 'Production Order tidak ditemukan.');
            }

            $newSpbbLanjutan = bcadd((string) $pro['total_hpp_spbb_lanjutan'], '0', 2);
            $newTotalHpp     = bcadd((string) $pro['total_hpp'], '0', 2);

            if ($spbbType === 'LANJUTAN') {
                $proResult = $this->db->query(
                    'SELECT id FROM pro_results WHERE pro_id = ? LIMIT 1',
                    [$proId]
                )->getRowArray();

                if ($proResult !== null) {
                    throw DomainValidationException::unprocessable(
                        'VAL-071',
                        'PRO Result sudah dikunci sehingga SPBB Lanjutan tidak dapat mengubah HPP PRO.'
                    );
                }

                $extraCost = '0.00';
                $items     = $payload['items'] ?? [];
                if (is_array($items)) {
                    foreach ($items as $entry) {
                        if (! is_array($entry)) {
                            continue;
                        }

                        if (isset($entry['subtotal_cost']) && is_numeric((string) $entry['subtotal_cost'])) {
                            $lineCost = bcadd((string) $entry['subtotal_cost'], '0', 2);
                        } else {
                            $qtyIssued = bcadd((string) ($entry['qty_issued'] ?? '0'), '0', 4);
                            $stdCost   = bcadd((string) ($entry['standard_cost_snapshot'] ?? '0'), '0', 2);
                            $lineCost  = bcmul($qtyIssued, $stdCost, 2);
                        }

                        if (bccomp($lineCost, '0.00', 2) > 0) {
                            $extraCost = bcadd($extraCost, $lineCost, 2);
                        }
                    }
                }

                $newSpbbLanjutan = bcadd($newSpbbLanjutan, $extraCost, 2);
                $mat             = bcadd((string) $pro['total_hpp_material'], '0', 2);
                $oh              = bcadd((string) $pro['total_hpp_overhead'], '0', 2);
                $ded             = bcadd((string) $pro['total_hpp_leftover_deduction'], '0', 2);
                $gross           = bcadd(bcadd($mat, $oh, 2), $newSpbbLanjutan, 2);
                $newTotalHpp     = bcsub($gross, $ded, 2);
                if (bccomp($newTotalHpp, '0.00', 2) < 0) {
                    $newTotalHpp = '0.00';
                }

                $qtyTarget     = bcadd((string) $pro['qty_target'], '0', 4);
                $newHppPerUnit = bccomp($qtyTarget, '0.0000', 4) > 0
                    ? bcdiv($newTotalHpp, $qtyTarget, 2)
                    : '0.00';

                $this->db->query(
                    <<<'SQL'
                    UPDATE production_orders
                    SET total_hpp_spbb_lanjutan = ?,
                        total_hpp = ?,
                        hpp_per_unit = ?,
                        updated_at = ?
                    WHERE id = ?
                    SQL,
                    [$newSpbbLanjutan, $newTotalHpp, $newHppPerUnit, $nowWib, $proId]
                );
            }

            $this->db->query(
                'UPDATE work_orders SET updated_at = ? WHERE id = ?',
                [$nowWib, $woId]
            );

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D3',
                'action'          => 'SPBB_SYNC',
                'status'          => 'SUCCESS',
                'entity_type'     => 'work_orders',
                'entity_id'       => $woId,
                'entity_label'    => (string) $wo['wo_number'],
                'document_number' => (string) ($payload['spbb_number'] ?? $wo['wo_number']),
                'parent_spbb_id'  => $parentSpbbId,
                'user_id'         => $actorId,
                'old_values'      => [
                    'total_hpp_spbb_lanjutan' => bcadd((string) $pro['total_hpp_spbb_lanjutan'], '0', 2),
                    'total_hpp'               => bcadd((string) $pro['total_hpp'], '0', 2),
                ],
                'new_values'      => [
                    'spbb_id'                 => $payload['spbb_id'] ?? null,
                    'spbb_type'               => $spbbType,
                    'total_hpp_spbb_lanjutan' => $newSpbbLanjutan,
                    'total_hpp'               => $newTotalHpp,
                ],
                'payload'         => [
                    'spbb_id'         => $payload['spbb_id'] ?? null,
                    'spbb_number'     => $payload['spbb_number'] ?? null,
                    'spbb_type'       => $spbbType,
                    'idempotency_key' => $cleanKey,
                ],
            ]);

            $this->db->transCommit();

            return [
                'pro_id'                  => $proId,
                'work_order_id'           => $woId,
                'wo_number'               => (string) $wo['wo_number'],
                'total_hpp_spbb_lanjutan' => $newSpbbLanjutan,
                'updated_total_hpp'       => $newTotalHpp,
                'synced_at'               => $nowWib,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}
