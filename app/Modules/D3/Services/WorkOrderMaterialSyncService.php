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
            if ($cleanKey !== null) {
                $this->idempotency->claimInAuditLog('D3', 'SPBB_SYNC', $cleanKey, 'VAL-086');
            }
            $wo = $this->db->query(
                'SELECT id, pro_id, wo_number, wo_type, status, qc_status FROM work_orders WHERE id = ? FOR UPDATE',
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

            // Verifikasi dokumen SPBB dari database, bukan payload pemanggil.
            $spbbId = (int) ($payload['spbb_id'] ?? 0);
            if ($spbbId <= 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'spbb_id wajib diisi untuk spbb-sync.');
            }
            $this->db->query('/*spbb-sync-lock*/ SELECT pg_advisory_xact_lock(hashtext(?))', ['spbb-sync-' . $spbbId]);
            $spbbDoc = $this->db->query(
                '/*spbb-sync-doc*/ SELECT id, spbb_number, spbb_type, pro_id, wo_id, parent_spbb_id, status FROM spbb_documents WHERE id = ? FOR UPDATE',
                [$spbbId]
            )->getRowArray();
            if ($spbbDoc === null
                || (string) ($spbbDoc['status'] ?? '') !== 'Posted'
                || (int) ($spbbDoc['wo_id'] ?? 0) !== $woId
                || (int) ($spbbDoc['pro_id'] ?? 0) !== $proId
                || strtoupper((string) ($spbbDoc['spbb_type'] ?? '')) !== $spbbType
                || (isset($payload['spbb_number']) && trim((string) $payload['spbb_number']) !== '' && (string) $payload['spbb_number'] !== (string) $spbbDoc['spbb_number'])
                || (($spbbDoc['parent_spbb_id'] === null ? null : (int) $spbbDoc['parent_spbb_id']) !== $parentSpbbId)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Dokumen SPBB tidak ditemukan, belum Posted, atau tidak cocok dengan WO dan PRO ini.');
            }
            $alreadySynced = $this->db->query(
                "/*spbb-sync-used*/ SELECT id FROM master_log_activities WHERE domain_code = 'D3' AND action = 'SPBB_SYNC' AND status = 'SUCCESS' AND payload->>'spbb_id' = ? LIMIT 1",
                [(string) $spbbId]
            )->getRowArray();
            if ($alreadySynced !== null) {
                throw DomainValidationException::conflict('VAL-086', 'Dokumen SPBB ini sudah pernah disinkronkan ke WO.');
            }
            $dbItems = $this->db->query(
                '/*spbb-sync-items*/ SELECT sitem.item_id, itm.item_type, SUM(sitem.qty_issued) AS qty_issued FROM spbb_items sitem INNER JOIN items itm ON itm.id = sitem.item_id WHERE sitem.spbb_id = ? GROUP BY sitem.item_id, itm.item_type ORDER BY sitem.item_id ASC',
                [$spbbId]
            )->getResultArray();
            if ($dbItems === []) {
                throw DomainValidationException::unprocessable('VAL-002', 'Dokumen SPBB tidak memiliki rincian item terposting.');
            }
            $verifiedItems = [];
            foreach ($dbItems as $dbItem) {
                $itemId = (int) $dbItem['item_id'];
                $qtyIssued = bcadd((string) ($dbItem['qty_issued'] ?? '0'), '0', 4);
                if ($itemId <= 0 || bccomp($qtyIssued, '0.0000', 4) <= 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Qty terposting SPBB tidak valid.');
                }
                $snap = $this->db->query(
                    '/*spbb-sync-snapshot-cost*/ SELECT item_type_snapshot, standard_cost_snapshot FROM wo_bom_snapshots WHERE work_order_id = ? AND item_id = ? ORDER BY id ASC LIMIT 1',
                    [$woId, $itemId]
                )->getRowArray();
                if ($snap === null || (string) ($snap['item_type_snapshot'] ?? '') !== (string) ($dbItem['item_type'] ?? '')) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Item SPBB tidak cocok dengan snapshot WO ini.');
                }
                $verifiedItems[] = [
                    'item_id' => $itemId,
                    'item_type' => (string) $dbItem['item_type'],
                    'qty_issued' => $qtyIssued,
                    'standard_cost_snapshot' => bcadd((string) ($snap['standard_cost_snapshot'] ?? '0'), '0', 2),
                ];
            }
            if ($spbbType === 'LANJUTAN' && (string) ($wo['status'] ?? '') === 'Completed'
                && strtoupper((string) ($wo['qc_status'] ?? '')) === 'LULUS') {
                foreach ($verifiedItems as $verifiedItem) {
                    if ($verifiedItem['item_type'] === 'RM') {
                        throw DomainValidationException::unprocessable('VAL-071', 'SPBB Lanjutan bahan baku sesudah WO Completed dan Lulus QC tidak dapat masuk HPP. Sinkronisasi ditolak.');
                    }
                }
            }
            // Payload items bila dikirim harus sama persis dengan database.
            if (isset($payload['items']) && is_array($payload['items']) && $payload['items'] !== []) {
                $payloadByItem = [];
                foreach ($payload['items'] as $entry) {
                    if (! is_array($entry)) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Format items spbb-sync tidak valid.');
                    }
                    $pid = (int) ($entry['item_id'] ?? 0);
                    if ($pid <= 0 || isset($payloadByItem[$pid]) || ! is_numeric((string) ($entry['qty_issued'] ?? ''))) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Items spbb-sync tidak cocok dengan dokumen SPBB terposting.');
                    }
                    $payloadByItem[$pid] = bcadd((string) $entry['qty_issued'], '0', 4);
                }
                if (count($payloadByItem) !== count($verifiedItems)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Items spbb-sync tidak cocok dengan dokumen SPBB terposting.');
                }
                foreach ($verifiedItems as $verifiedItem) {
                    if (! isset($payloadByItem[$verifiedItem['item_id']])
                        || bccomp($payloadByItem[$verifiedItem['item_id']], $verifiedItem['qty_issued'], 4) !== 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Items spbb-sync tidak cocok dengan dokumen SPBB terposting.');
                    }
                }
            }
            $payload['items'] = $verifiedItems;
            $payload['spbb_number'] = (string) $spbbDoc['spbb_number'];

            $newSpbbLanjutan = bcadd((string) $pro['total_hpp_spbb_lanjutan'], '0', 2);
            $newTotalHpp     = bcadd((string) $pro['total_hpp'], '0', 2);

            // Perlengkapan QC yang diposting SPBB menambah alokasi dan sisa
            // layak di WH-PROD. HPP-nya belum naik di sini, HPP naik hanya
            // sebesar qty terpakai nyata yang dicatat QC Inspector.
            $syncItems = is_array($payload['items'] ?? null) ? $payload['items'] : [];
            $qcItemIds = [];
            $qcAdditionalCost = '0.00';
            foreach ($syncItems as $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $itemId = (int) ($entry['item_id'] ?? 0);
                $qtyIssued = bcadd((string) ($entry['qty_issued'] ?? '0'), '0', 4);
                if ($itemId <= 0 || bccomp($qtyIssued, '0.0000', 4) <= 0) {
                    continue;
                }
                $snapshots = $this->db->query(
                    '/*spbb-sync-qc-snapshot*/ SELECT id, item_type_snapshot, qty_required, qty_additional, qty_consumed, qty_leftover, standard_cost_snapshot FROM wo_bom_snapshots WHERE work_order_id = ? AND item_id = ? ORDER BY id ASC FOR UPDATE',
                    [$woId, $itemId]
                )->getResultArray();
                foreach ($snapshots as $snap) {
                    if ((string) ($snap['item_type_snapshot'] ?? '') !== 'QC_CONSUMABLE') {
                        continue;
                    }
                    $qcItemIds[$itemId] = true;
                    if ($spbbType === 'LANJUTAN') {
                        $newAdditional = bcadd(bcadd((string) ($snap['qty_additional'] ?? '0'), '0', 4), $qtyIssued, 4);
                        $allocation = bcadd(bcadd((string) ($snap['qty_required'] ?? '0'), '0', 4), $newAdditional, 4);
                        $leftover = bcsub($allocation, bcadd((string) ($snap['qty_consumed'] ?? '0'), '0', 4), 4);
                        if (bccomp($leftover, '0.0000', 4) < 0) {
                            $leftover = '0.0000';
                        }
                        $this->db->query(
                            '/*spbb-sync-qc-additional*/ UPDATE wo_bom_snapshots SET qty_additional = ?, qty_leftover = ? WHERE id = ?',
                            [$newAdditional, $leftover, (int) $snap['id']]
                        );
                        $qcAdditionalCost = bcadd(
                            $qcAdditionalCost,
                            bcmul($qtyIssued, bcadd((string) ($snap['standard_cost_snapshot'] ?? $entry['standard_cost_snapshot'] ?? '0'), '0', 2), 2),
                            2
                        );
                    } else {
                        $allocation = bcadd(
                            bcadd((string) ($snap['qty_required'] ?? '0'), '0', 4),
                            bcadd((string) ($snap['qty_additional'] ?? '0'), '0', 4),
                            4
                        );
                        $leftover = bcsub($allocation, bcadd((string) ($snap['qty_consumed'] ?? '0'), '0', 4), 4);
                        if (bccomp($leftover, '0.0000', 4) < 0) {
                            $leftover = '0.0000';
                        }
                        $this->db->query(
                            '/*spbb-sync-qc-leftover*/ UPDATE wo_bom_snapshots SET qty_leftover = ? WHERE id = ?',
                            [$leftover, (int) $snap['id']]
                        );
                    }
                    break;
                }
                if (! isset($qcItemIds[$itemId]) && strtoupper(trim((string) ($entry['item_type'] ?? ''))) === 'QC_CONSUMABLE') {
                    $qcItemIds[$itemId] = true;
                }
            }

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
                        if (isset($qcItemIds[(int) ($entry['item_id'] ?? 0)])
                            || strtoupper(trim((string) ($entry['item_type'] ?? ''))) === 'QC_CONSUMABLE') {
                            continue;
                        }

                        $qtyIssued = bcadd((string) ($entry['qty_issued'] ?? '0'), '0', 4);
                        $stdCost   = bcadd((string) ($entry['standard_cost_snapshot'] ?? '0'), '0', 2);
                        $lineCost  = bcmul($qtyIssued, $stdCost, 2);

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
                if (bccomp($qcAdditionalCost, '0.00', 2) > 0) {
                    // Basis material dan pengurang sisa sama-sama naik
                    // sebesar alokasi QC tambahan, total HPP tidak berubah
                    // sampai QC Inspector mencatat qty terpakai.
                    $this->db->query(
                        '/*spbb-sync-qc-hpp-basis*/ UPDATE production_orders SET total_hpp_material = total_hpp_material + ?, total_hpp_leftover_deduction = total_hpp_leftover_deduction + ? WHERE id = ?',
                        [$qcAdditionalCost, $qcAdditionalCost, $proId]
                    );
                }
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
