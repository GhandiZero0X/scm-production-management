<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Models\D1\SalesOrderItemModel;
use App\Models\D1\SalesOrderModel;
use App\Modules\D1\Exceptions\DomainValidationException;
use Config\Database;

class SalesOrderService
{
    public const VALID_NON_PROFIT_REASONS = [
        'SAMPEL',
        'PROMO',
        'MENDEKATI_KEDALUWARSA',
        'CUSTOMER_STRATEGIS',
        'LAINNYA',
    ];

    public const VALID_SETTLEMENT_OPTIONS = [
        'LUNAS_DULU',
        'JAMINAN',
    ];

    public const VALID_GUARANTEE_TYPES = [
        'DP',
    ];

    public function __construct(
        private readonly SalesOrderPricingService $pricing = new SalesOrderPricingService(),
        private readonly SalesOrderModel $soModel = new SalesOrderModel(),
        private readonly SalesOrderItemModel $soiModel = new SalesOrderItemModel(),
        private readonly ?DocumentSequenceServiceInterface $sequences = null,
        private readonly ?AuditLogServiceInterface $audit = null,
        private readonly ?CreditExposureService $creditExposure = null
    ) {}

    private function sequenceService(): DocumentSequenceServiceInterface
    {
        return $this->sequences ?? \Config\Services::documentSequence();
    }

    private function auditService(): AuditLogServiceInterface
    {
        return $this->audit ?? \Config\Services::auditLog();
    }

    private function creditService(): CreditExposureService
    {
        return $this->creditExposure ?? new CreditExposureService();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createReguler(array $input, int $actorId): array
    {
        $db = Database::connect();
        $db->transBegin();

        try {
            $customerId = (int) ($input['customer_id'] ?? 0);
            $customer = $db->table('customers')->where('id', $customerId)->where('is_active', true)->get()->getRowArray();
            if ($customer === null) {
                throw DomainValidationException::unprocessable('VAL-034', 'Customer aktif wajib dipilih.');
            }

            $eval      = $this->pricing->evaluateRegulerOrder((array) ($input['items'] ?? []));
            $submitNow = ($input['submit_action'] ?? 'draft') === 'submit';
            $credit    = $this->creditService()->evaluateForOrder($customerId, $eval['net_amount']);
            $meta      = $this->resolveGovernanceFields($input, $eval, $credit, $submitNow);

            $periodYm = \App\Libraries\AppClock::currentPeriodYmWib();
            $seq      = $this->sequenceService()->generateNext('SO', $periodYm);
            $soNumber = is_array($seq) ? (string) ($seq['document_number'] ?? '') : (string) $seq;

            $status = $meta['status'];
            $now    = \App\Libraries\AppClock::dbNowWib();

            $soData = [
                'so_number'                 => $soNumber,
                'so_type'                   => 'REGULER',
                'customer_id'               => $customerId,
                'so_date'                   => (string) ($input['so_date'] ?? \App\Libraries\AppClock::todayWib()),
                'status'                    => $status,
                'hpp_zone'                  => $eval['hpp_zone'],
                'gross_amount'              => $eval['gross_amount'],
                'total_discount_amount'     => $eval['total_discount_amount'],
                'net_amount'                => $eval['net_amount'],
                'approval_level'            => $meta['approval_level'],
                'approval_reasons'          => $meta['approval_reasons_json'],
                'non_profit_reason'         => $meta['non_profit_reason'],
                'non_profit_notes'          => $meta['non_profit_notes'],
                'credit_limit_snapshot'     => $credit['credit_limit'],
                'credit_exposure_snapshot'  => $credit['credit_exposure'],
                'arrears_amount_snapshot'   => $credit['arrears_amount'],
                'required_guarantee_amount' => $credit['required_guarantee_amount'],
                'settlement_option'         => $meta['settlement_option'],
                'guarantee_type'            => $meta['guarantee_type'],
                'guarantee_value'           => $meta['guarantee_value'],
                'guarantee_doc_number'      => $meta['guarantee_doc_number'],
                'guarantee_due_date'        => $meta['guarantee_due_date'],
                'guarantee_status'          => $meta['guarantee_status'],
                'guarantee_notes'           => $meta['guarantee_notes'],
                'created_by'                => $actorId,
                'approved_by'               => ($submitNow && $status === 'Approved') ? $actorId : null,
                'approved_at'               => ($submitNow && $status === 'Approved') ? $now : null,
            ];

            $soId = (int) $this->soModel->insert($soData, true);
            $this->persistItems($soId, $eval['items']);

            $auditAction = 'CREATE';
            if ($submitNow && $meta['settlement_option'] === 'JAMINAN') {
                $auditAction = 'SUBMIT_WITH_GUARANTEE';
            } elseif ($submitNow && $status === 'Approved') {
                $auditAction = 'APPROVE';
            } elseif ($submitNow) {
                $auditAction = 'SUBMIT';
            }

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => $auditAction,
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_orders',
                'entity_id'       => $soId,
                'entity_label'    => $soNumber,
                'document_number' => $soNumber,
                'user_id'         => $actorId,
                'new_values'      => [
                    'so_number'         => $soNumber,
                    'status'            => $status,
                    'hpp_zone'          => $eval['hpp_zone'],
                    'approval_level'    => $meta['approval_level'],
                    'approval_reasons'  => $meta['approval_reasons'],
                    'settlement_option' => $meta['settlement_option'],
                    'guarantee_type'    => $meta['guarantee_type'],
                    'guarantee_value'   => $meta['guarantee_value'],
                    'net_amount'        => $eval['net_amount'],
                ],
            ]);

            $db->transCommit();
            return [
                'id'             => $soId,
                'so_number'      => $soNumber,
                'status'         => $status,
                'hpp_zone'       => $eval['hpp_zone'],
                'approval_level' => $meta['approval_level'],
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updateDraftReguler(int $soId, array $input, int $actorId): array
    {
        $db = Database::connect();
        $db->transBegin();

        try {
            $so = $db->query('SELECT * FROM sales_orders WHERE id = ? FOR UPDATE', [$soId])->getRowArray();
            if ($so === null) {
                throw DomainValidationException::notFound('Data Sales Order tidak ditemukan.');
            }

            if ((string) $so['status'] !== 'Draft') {
                throw DomainValidationException::conflict(
                    'VAL-043',
                    'Hanya Sales Order berstatus Draft yang dapat diubah.'
                );
            }

            $customerId = (int) ($input['customer_id'] ?? $so['customer_id']);
            $customer = $db->table('customers')->where('id', $customerId)->where('is_active', true)->get()->getRowArray();
            if ($customer === null) {
                throw DomainValidationException::unprocessable('VAL-034', 'Customer aktif wajib dipilih.');
            }

            $eval      = $this->pricing->evaluateRegulerOrder((array) ($input['items'] ?? []));
            $submitNow = ($input['submit_action'] ?? 'draft') === 'submit';
            $credit    = $this->creditService()->evaluateForOrder($customerId, $eval['net_amount'], $soId);
            $meta      = $this->resolveGovernanceFields($input, $eval, $credit, $submitNow);

            $newStatus = $meta['status'];
            $now       = \App\Libraries\AppClock::dbNowWib();

            $this->soModel->update($soId, [
                'customer_id'               => $customerId,
                'so_date'                   => (string) ($input['so_date'] ?? $so['so_date']),
                'status'                    => $newStatus,
                'hpp_zone'                  => $eval['hpp_zone'],
                'gross_amount'              => $eval['gross_amount'],
                'total_discount_amount'     => $eval['total_discount_amount'],
                'net_amount'                => $eval['net_amount'],
                'approval_level'            => $meta['approval_level'],
                'approval_reasons'          => $meta['approval_reasons_json'],
                'non_profit_reason'         => $meta['non_profit_reason'],
                'non_profit_notes'          => $meta['non_profit_notes'],
                'credit_limit_snapshot'     => $credit['credit_limit'],
                'credit_exposure_snapshot'  => $credit['credit_exposure'],
                'arrears_amount_snapshot'   => $credit['arrears_amount'],
                'required_guarantee_amount' => $credit['required_guarantee_amount'],
                'settlement_option'         => $meta['settlement_option'],
                'guarantee_type'            => $meta['guarantee_type'],
                'guarantee_value'           => $meta['guarantee_value'],
                'guarantee_doc_number'      => $meta['guarantee_doc_number'],
                'guarantee_due_date'        => $meta['guarantee_due_date'],
                'guarantee_status'          => $meta['guarantee_status'],
                'guarantee_notes'           => $meta['guarantee_notes'],
                'approved_by'               => ($submitNow && $newStatus === 'Approved') ? $actorId : $so['approved_by'],
                'approved_at'               => ($submitNow && $newStatus === 'Approved') ? $now : $so['approved_at'],
            ]);

            $db->table('sales_order_items')->where('sales_order_id', $soId)->delete();
            $this->persistItems($soId, $eval['items']);

            $auditAction = ($submitNow && $meta['settlement_option'] === 'JAMINAN')
                ? 'SUBMIT_WITH_GUARANTEE'
                : 'UPDATE';

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => $auditAction,
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_orders',
                'entity_id'       => $soId,
                'entity_label'    => (string) $so['so_number'],
                'document_number' => (string) $so['so_number'],
                'user_id'         => $actorId,
                'old_values'      => ['status' => $so['status'], 'net_amount' => $so['net_amount']],
                'new_values'      => [
                    'status'            => $newStatus,
                    'net_amount'        => $eval['net_amount'],
                    'approval_level'    => $meta['approval_level'],
                    'settlement_option' => $meta['settlement_option'],
                ],
            ]);

            $db->transCommit();
            return [
                'id'             => $soId,
                'so_number'      => (string) $so['so_number'],
                'status'         => $newStatus,
                'approval_level' => $meta['approval_level'],
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Validasi non-profit (BAHAYA), opsi penyelesaian kredit/tunggakan, dan penentuan approval_level.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $eval
     * @param array<string, mixed> $credit
     * @return array<string, mixed>
     */
    private function resolveGovernanceFields(array $input, array $eval, array $credit, bool $submitNow): array
    {
        $hasDanger   = (bool) ($eval['has_danger'] ?? false);
        $hasWarning  = (bool) ($eval['has_warning'] ?? false);
        $exceeds     = (bool) ($credit['exceeds_limit'] ?? false);
        $hasArrears  = (bool) ($credit['has_arrears'] ?? false);

        $nonProfitReason = strtoupper(trim((string) ($input['non_profit_reason'] ?? '')));
        $nonProfitNotes  = trim((string) ($input['non_profit_notes'] ?? ''));

        if ($nonProfitReason !== '' && ! in_array($nonProfitReason, self::VALID_NON_PROFIT_REASONS, true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Alasan non-profit tidak valid.');
        }

        if ($submitNow && $hasDanger) {
            if ($nonProfitReason === '') {
                throw DomainValidationException::unprocessable(
                    'VAL-039',
                    'Untuk SO di bawah HPP (Zona Bahaya), alasan non-profit wajib dipilih.'
                );
            }
            if ($nonProfitNotes === '') {
                throw DomainValidationException::unprocessable(
                    'VAL-039',
                    'Untuk SO di bawah HPP (Zona Bahaya), catatan non-profit wajib diisi.'
                );
            }
        }

        $settlementOption = strtoupper(trim((string) ($input['settlement_option'] ?? '')));
        $guaranteeType    = strtoupper(trim((string) ($input['guarantee_type'] ?? '')));
        $guaranteeValRaw  = str_replace([',', ' '], ['.', ''], trim((string) ($input['guarantee_value'] ?? '')));
        $guaranteeDoc     = trim((string) ($input['guarantee_doc_number'] ?? ''));
        $guaranteeDue     = trim((string) ($input['guarantee_due_date'] ?? ''));
        $guaranteeNotes   = trim((string) ($input['guarantee_notes'] ?? ''));
        $guaranteeValue   = null;
        $guaranteeStatus  = null;

        // Jika kredit aman (tidak melebihi limit dan tidak ada tunggakan), abaikan input jaminan
        if (! $exceeds && ! $hasArrears) {
            $settlementOption = '';
            $guaranteeType    = '';
            $guaranteeDoc     = '';
            $guaranteeDue     = '';
            $guaranteeNotes   = '';
            $guaranteeValRaw  = '';
        }

        if ($settlementOption !== '' && ! in_array($settlementOption, self::VALID_SETTLEMENT_OPTIONS, true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Opsi penyelesaian kredit tidak valid (LUNAS_DULU / JAMINAN).');
        }

        if ($submitNow && ($exceeds || $hasArrears) && $settlementOption === '') {
            if ($hasArrears) {
                throw DomainValidationException::unprocessable(
                    'VAL-040',
                    'Customer memiliki tunggakan DO. Pilih opsi LUNAS_DULU atau JAMINAN (DP).'
                );
            }
            $settlementOption = 'JAMINAN';
        }

        if ($settlementOption === 'LUNAS_DULU' && ! $hasArrears) {
            throw DomainValidationException::unprocessable(
                'VAL-040',
                'Customer tidak memiliki tunggakan sebelumnya. Gunakan opsi JAMINAN (DP).'
            );
        }

        if ($settlementOption === 'JAMINAN') {
            $guaranteeType = 'DP';
            if ($guaranteeValRaw === '' || ! is_numeric($guaranteeValRaw) || bccomp($guaranteeValRaw, '0.00', 2) <= 0) {
                throw DomainValidationException::unprocessable('VAL-040', 'Nilai jaminan harus berupa angka lebih dari 0.');
            }
            $guaranteeValue  = bcadd($guaranteeValRaw, '0', 2);
            $guaranteeStatus = 'AKTIF';
        } else {
            $guaranteeType = '';
            $guaranteeDoc  = '';
            $guaranteeDue  = '';
            $guaranteeNotes = '';
        }

        $reasons = [];
        if ($hasDanger) {
            $reasons[] = 'DI_BAWAH_HPP';
        }
        if ($hasWarning) {
            $reasons[] = 'DI_BAWAH_FLOOR_PRICE';
        }
        if ($exceeds) {
            $reasons[] = 'MELEBIHI_LIMIT_KREDIT';
        }
        if ($hasArrears) {
            $reasons[] = 'TUNGGAKAN_DO';
        }

        if ($hasDanger || $exceeds || $hasArrears) {
            $approvalLevel = 'DIREKSI';
        } else {
            // Semua SO non-eskalasi Direksi (baik AMAN maupun PERINGATAN) tetap melalui approval Manager SO
            $approvalLevel = 'MANAGER_SO';
        }

        if (! $submitNow) {
            $status = 'Draft';
        } elseif ($hasDanger || $hasWarning || $exceeds || $hasArrears) {
            $status = 'Pending Approval';
        } else {
            $status = 'Submitted';
        }

        return [
            'status'                => $status,
            'approval_level'        => $approvalLevel,
            'approval_reasons'      => $reasons,
            'approval_reasons_json' => json_encode($reasons, JSON_UNESCAPED_UNICODE) ?: '[]',
            'non_profit_reason'     => $nonProfitReason !== '' ? $nonProfitReason : null,
            'non_profit_notes'      => $nonProfitNotes !== '' ? $nonProfitNotes : null,
            'settlement_option'     => $settlementOption !== '' ? $settlementOption : null,
            'guarantee_type'        => $guaranteeType !== '' ? $guaranteeType : null,
            'guarantee_value'       => $guaranteeValue,
            'guarantee_doc_number'  => $guaranteeDoc !== '' ? $guaranteeDoc : null,
            'guarantee_due_date'    => $guaranteeDue !== '' ? $guaranteeDue : null,
            'guarantee_status'      => $guaranteeStatus,
            'guarantee_notes'       => $guaranteeNotes !== '' ? $guaranteeNotes : null,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    private function persistItems(int $soId, array $items): void
    {
        foreach ($items as $it) {
            $this->soiModel->insert([
                'sales_order_id'               => $soId,
                'item_id'                      => $it['item_id'],
                'unit_id'                      => $it['unit_id'],
                'conversion_factor_snapshot'   => $it['conversion_factor_snapshot'],
                'qty_ordered'                  => $it['qty_ordered'],
                'qty_ordered_base'             => $it['qty_ordered_base'],
                'qty_delivered'                => '0.0000',
                'qty_delivered_base'           => '0.0000',
                'base_unit_price'              => $it['base_unit_price'],
                'standard_margin_pct_snapshot' => $it['standard_margin_pct_snapshot'],
                'tiered_discount_amount'       => $it['tiered_discount_amount'],
                'net_unit_price'               => $it['net_unit_price'],
                'subtotal_net'                 => $it['subtotal_net'],
                'estimated_hpp_unit_snapshot'  => $it['estimated_hpp_unit_snapshot'],
                'floor_price_snapshot'         => $it['floor_price_snapshot'],
                'hpp_zone'                     => $it['hpp_zone'],
                'selling_price_id'             => $it['selling_price_id'],
                'discount_scheme_id'           => $it['discount_scheme_id'],
                'reject_price_scheme_id'       => $it['reject_price_scheme_id'],
            ]);
        }
    }
}
