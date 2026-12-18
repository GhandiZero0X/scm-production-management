<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Models\D1\SalesOrderModel;
use App\Modules\D1\Exceptions\DomainValidationException;
use Config\Database;

class SalesOrderApprovalService
{
    public function __construct(
        private readonly SalesOrderModel $soModel = new SalesOrderModel(),
        private readonly ?AuditLogServiceInterface $audit = null
    ) {}

    private function auditService(): AuditLogServiceInterface
    {
        return $this->audit ?? \Config\Services::auditLog();
    }

    public function decide(int $soId, string $decision, string $notes, int $managerId): string
    {
        $db = Database::connect();
        $db->transBegin();

        try {
            $so = $db->query('SELECT * FROM sales_orders WHERE id = ? FOR UPDATE', [$soId])->getRowArray();
            if ($so === null) {
                throw DomainValidationException::notFound('Sales Order tidak ditemukan.');
            }

            $currentStatus = (string) ($so['status'] ?? '');
            if (! in_array($currentStatus, ['Pending Approval', 'Submitted'], true)) {
                throw DomainValidationException::conflict(
                    'VAL-044',
                    'Hanya Sales Order berstatus Submitted atau Pending Approval yang dapat diproses.'
                );
            }

            if ((string) ($so['hpp_zone'] ?? '') === 'BAHAYA') {
                throw DomainValidationException::unprocessable(
                    'VAL-039',
                    'Sales Order Zona Bahaya (di bawah HPP) tidak dapat disetujui.'
                );
            }

            $normalizedDecision = strtoupper(trim($decision));
            $now = \App\Libraries\AppClock::dbNowWib();

            if ($normalizedDecision === 'APPROVE') {
                $newStatus = 'Approved';
                $this->soModel->update($soId, [
                    'status'         => $newStatus,
                    'approved_by'    => $managerId,
                    'approved_at'    => $now,
                    'revision_notes' => null,
                ]);
                $action = 'APPROVE';
            } elseif ($normalizedDecision === 'REVISE') {
                if (trim($notes) === '') {
                    throw DomainValidationException::unprocessable(
                        'VAL-045',
                        'Catatan revisi Manager SO wajib diisi saat mengembalikan pesanan ke Draft.'
                    );
                }
                $newStatus = 'Draft';
                $this->soModel->update($soId, [
                    'status'         => $newStatus,
                    'revision_notes' => trim($notes),
                ]);
                $action = 'RETURN_REVISION';
            } else {
                throw DomainValidationException::badRequest('VAL-046', 'Keputusan approval tidak valid.');
            }

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => $action,
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_orders',
                'entity_id'       => $soId,
                'entity_label'    => (string) $so['so_number'],
                'document_number' => (string) $so['so_number'],
                'user_id'         => $managerId,
                'old_values'      => ['status' => $currentStatus],
                'new_values'      => ['status' => $newStatus],
                'payload'         => ['notes' => trim($notes)],
            ]);

            $db->transCommit();
            return $newStatus;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }
}
