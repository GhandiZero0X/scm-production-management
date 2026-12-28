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
        private readonly ?AuditLogServiceInterface $audit = null,
        private readonly ?CreditExposureService $creditExposure = null
    ) {}

    private function auditService(): AuditLogServiceInterface
    {
        return $this->audit ?? \Config\Services::auditLog();
    }

    private function creditService(): CreditExposureService
    {
        return $this->creditExposure ?? new CreditExposureService();
    }

    public const VALID_GUARANTEE_STATUSES = ['AKTIF', 'DICAIRKAN', 'DIKEMBALIKAN'];

    public function decide(
        int $soId,
        string $decision,
        string $notes,
        int $approverId,
        string $actorRole = '',
        ?string $guaranteeStatus = null
    ): string {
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

            $approvalLevel = strtoupper(trim((string) ($so['approval_level'] ?? 'MANAGER_SO')));
            $role = strtolower(trim($actorRole !== '' ? $actorRole : (string) (session()->get('role_code') ?? '')));

            // Sinkronisasi guard permission d1.so.approve_direksi (Direksi) vs d1.so.approve (Manager Sales)
            if ($approvalLevel === 'DIREKSI' && $role !== 'manajemen') {
                throw DomainValidationException::forbidden(
                    'VAL-029',
                    'Sales Order ini memerlukan persetujuan Direksi/Pimpinan (d1.so.approve_direksi).'
                );
            }
            if ($approvalLevel !== 'DIREKSI' && ! in_array($role, ['manager_sales', 'manajemen'], true)) {
                throw DomainValidationException::forbidden(
                    'VAL-029',
                    'Anda tidak memiliki hak akses untuk menyetujui Sales Order ini.'
                );
            }

            $normalizedDecision = strtoupper(trim($decision));
            $now = \App\Libraries\AppClock::dbNowWib();

            $updateGuaranteeStatus = null;
            if ($guaranteeStatus !== null && trim($guaranteeStatus) !== '' && ! empty($so['settlement_option']) && $so['settlement_option'] === 'JAMINAN') {
                $gs = strtoupper(trim($guaranteeStatus));
                if (! in_array($gs, self::VALID_GUARANTEE_STATUSES, true)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Status jaminan tidak valid.');
                }
                $updateGuaranteeStatus = $gs;
            }

            if ($normalizedDecision === 'APPROVE') {
                // Kunci baris customer & hitung ulang limit saat approve agar tidak dua SO memakai limit yang sama
                $customerId = (int) ($so['customer_id'] ?? 0);
                $this->creditService()->lockCustomerForUpdate($customerId);
                $credit = $this->creditService()->evaluateForOrder($customerId, (string) ($so['net_amount'] ?? '0'), $soId);
                if ($credit['exceeds_limit']) {
                    $shortageFmt = number_format((float) $credit['shortage_amount'], 0, ',', '.');
                    $availFmt    = number_format((float) $credit['available_credit'], 0, ',', '.');
                    throw DomainValidationException::unprocessable(
                        'VAL-040',
                        "Approval ditolak: limit kredit customer tidak mencukupi (tersedia Rp {$availFmt}, kurang Rp {$shortageFmt}). Minta pelunasan piutang atau konfirmasi DP terlebih dahulu."
                    );
                }

                $newStatus = 'Approved';
                $updateData = [
                    'status'                   => $newStatus,
                    'approved_by'              => $approverId,
                    'approved_at'              => $now,
                    'revision_notes'           => null,
                    'credit_limit_snapshot'    => $credit['credit_limit'],
                    'credit_exposure_snapshot' => $credit['credit_exposure'],
                    'arrears_amount_snapshot'  => $credit['arrears_amount'],
                ];
                if ($updateGuaranteeStatus !== null) {
                    $updateData['guarantee_status'] = $updateGuaranteeStatus;
                }
                $this->soModel->update($soId, $updateData);
                $action = 'APPROVE';
            } elseif ($normalizedDecision === 'REVISE') {
                if (trim($notes) === '') {
                    throw DomainValidationException::unprocessable(
                        'VAL-045',
                        'Catatan revisi wajib diisi saat mengembalikan pesanan ke Draft.'
                    );
                }
                $newStatus = 'Draft';
                $updateData = [
                    'status'         => $newStatus,
                    'revision_notes' => trim($notes),
                ];
                if ($updateGuaranteeStatus !== null) {
                    $updateData['guarantee_status'] = $updateGuaranteeStatus;
                }
                $this->soModel->update($soId, $updateData);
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
                'user_id'         => $approverId,
                'role_code'       => $role !== '' ? $role : null,
                'old_values'      => ['status' => $currentStatus, 'guarantee_status' => $so['guarantee_status'] ?? null],
                'new_values'      => ['status' => $newStatus, 'guarantee_status' => $updateGuaranteeStatus ?? ($so['guarantee_status'] ?? null)],
                'payload'         => ['notes' => trim($notes), 'approval_level' => $approvalLevel],
            ]);

            $db->transCommit();
            return $newStatus;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }
}
