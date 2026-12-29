<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use App\Contracts\D4\QcQueueServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Bridge adapter for API-28 (POST /api/v1/qc/pro-results).
 */
class QcQueueService implements QcQueueServiceInterface
{
    private BaseConnection $db;
    private AuditLogServiceInterface $auditLog;

    public function __construct(
        ?BaseConnection $db = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->db       = $db ?? Database::connect();
        $this->auditLog = $auditLog ?? Services::auditLog();
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function registerProResult(array $payload, ?string $idempotencyKey = null): array
    {
        $proResultId = (int) ($payload['pro_result_id'] ?? 0);
        $qtyRaw      = $payload['qty_produced'] ?? null;
        $qtyProduced = is_scalar($qtyRaw) && preg_match('/^\d+(\.\d+)?$/', trim((string) $qtyRaw))
            ? bcadd(trim((string) $qtyRaw), '0', 4)
            : '0.0000';
        $actorId     = (int) ($payload['created_by'] ?? $payload['actor_id'] ?? $payload['user_id'] ?? 0);

        if ($proResultId <= 0 || bccomp($qtyProduced, '0.0000', 4) <= 0 || $actorId <= 0) {
            throw new DomainValidationException('VAL-070', 'pro_result_id, qty_produced (> 0), dan pengguna pendaftar wajib valid.', 422);
        }

        $existingIr = $this->db->table('inspection_reports')
            ->select('id, ir_number, status')
            ->where('pro_result_id', $proResultId)
            ->get()
            ->getRowArray();

        if ($existingIr !== null) {
            throw DomainValidationException::conflict(
                'VAL-071',
                'PRO Result ini sudah terdaftar / sudah memiliki Laporan Inspeksi aktif (' . ($existingIr['ir_number'] ?? '') . ').'
            );
        }

        $nowIso          = \App\Libraries\AppClock::isoNowWib();
        $proNumber       = trim((string) ($payload['pro_number'] ?? ('PRO-RES-' . $proResultId)));
        $batchNumber     = trim((string) ($payload['batch_number'] ?? ''));
        $expiredDate     = isset($payload['expired_date']) && trim((string) $payload['expired_date']) !== ''
            ? substr(trim((string) $payload['expired_date']), 0, 10)
            : null;
        $shelfLifeMonths = isset($payload['shelf_life_months_snapshot']) && (int) $payload['shelf_life_months_snapshot'] > 0
            ? (int) $payload['shelf_life_months_snapshot']
            : null;

        $this->auditLog->record([
            'event_category' => 'API',
            'domain_code'    => 'D4',
            'action'         => 'QC_QUEUE_REGISTERED',
            'status'         => 'SUCCESS',
            'entity_type'    => 'pro_results',
            'entity_id'      => $proResultId,
            'entity_label'   => $proNumber,
            'user_id'        => $actorId,
            'source'         => 'api',
            'payload'        => [
                'pro_result_id'              => $proResultId,
                'pro_id'                     => (int) ($payload['pro_id'] ?? 0),
                'pro_number'                 => $proNumber,
                'pro_type'                   => (string) ($payload['pro_type'] ?? 'TUNGGAL'),
                'item_fg_id'                 => (int) ($payload['item_fg_id'] ?? 0),
                'batch_number'               => $batchNumber !== '' ? $batchNumber : null,
                'shelf_life_months_snapshot' => $shelfLifeMonths,
                'expired_date'               => $expiredDate,
                'qty_produced'               => $qtyProduced,
                'qc_queue_status'            => 'Pending QC',
                'idempotency_key'            => $idempotencyKey,
            ],
        ]);

        return [
            'pro_result_id'              => $proResultId,
            'batch_number'               => $batchNumber !== '' ? $batchNumber : null,
            'shelf_life_months_snapshot' => $shelfLifeMonths,
            'expired_date'               => $expiredDate,
            'qc_queue_status'            => 'Pending QC',
            'registered_at'              => $nowIso,
        ];
    }
}
