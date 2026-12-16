<?php

declare(strict_types=1);

namespace App\Services\Bridge\D4;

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
class BridgeQcQueueService implements QcQueueServiceInterface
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
        $qtyProduced = (float) ($payload['qty_produced'] ?? 0);

        if ($proResultId <= 0 || $qtyProduced <= 0) {
            throw new DomainValidationException('VAL-070', 'pro_result_id dan qty_produced (> 0) wajib valid.', 422);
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

        $nowIso    = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('c');
        $proNumber = trim((string) ($payload['pro_number'] ?? ('PRO-RES-' . $proResultId)));

        $this->auditLog->record([
            'event_category' => 'API',
            'domain_code'    => 'D4',
            'action'         => 'QC_QUEUE_REGISTERED',
            'status'         => 'SUCCESS',
            'entity_type'    => 'pro_results',
            'entity_id'      => $proResultId,
            'entity_label'   => $proNumber,
            'actor_id'       => (int) ($payload['created_by'] ?? 1),
            'source'         => 'api',
            'payload_after'  => [
                'pro_result_id'   => $proResultId,
                'pro_id'          => (int) ($payload['pro_id'] ?? 0),
                'pro_number'      => $proNumber,
                'pro_type'        => (string) ($payload['pro_type'] ?? 'TUNGGAL'),
                'item_fg_id'      => (int) ($payload['item_fg_id'] ?? 0),
                'qty_produced'    => number_format($qtyProduced, 4, '.', ''),
                'qc_queue_status' => 'Pending QC',
                'idempotency_key' => $idempotencyKey,
            ],
        ]);

        return [
            'pro_result_id'   => $proResultId,
            'qc_queue_status' => 'Pending QC',
            'registered_at'   => $nowIso,
        ];
    }
}
