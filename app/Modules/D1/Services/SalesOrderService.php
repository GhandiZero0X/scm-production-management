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
            $customer   = $this->creditService()->lockCustomerForUpdate($customerId);
            if ($customer === null || ! ($customer['is_active'] === true || $customer['is_active'] === 't' || $customer['is_active'] === 1 || $customer['is_active'] === '1')) {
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
                'approved_by'               => null,
                'approved_at'               => null,
            ];

            $soId = (int) $this->soModel->insert($soData, true);
            $this->persistItems($soId, $eval['items']);

            $auditAction = 'CREATE';
            if ($submitNow && $meta['held_as_draft']) {
                $auditAction = $meta['settlement_option'] === 'JAMINAN' ? 'HOLD_WAITING_DP' : 'HOLD_WAITING_SETTLEMENT';
            } elseif ($submitNow && $meta['settlement_option'] === 'JAMINAN') {
                $auditAction = 'SUBMIT_WITH_GUARANTEE';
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
                    'shortage_amount'   => $credit['shortage_amount'],
                    'guarantee_type'    => $meta['guarantee_type'],
                    'guarantee_value'   => $meta['guarantee_value'],
                    'net_amount'        => $eval['net_amount'],
                ],
            ]);

            $db->transCommit();
            return [
                'id'              => $soId,
                'so_number'       => $soNumber,
                'status'          => $status,
                'hpp_zone'        => $eval['hpp_zone'],
                'approval_level'  => $meta['approval_level'],
                'held_as_draft'   => $meta['held_as_draft'],
                'shortage_amount' => $credit['shortage_amount'],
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
            $customer   = $this->creditService()->lockCustomerForUpdate($customerId);
            if ($customer === null || ! ($customer['is_active'] === true || $customer['is_active'] === 't' || $customer['is_active'] === 1 || $customer['is_active'] === '1')) {
                throw DomainValidationException::unprocessable('VAL-034', 'Customer aktif wajib dipilih.');
            }

            $eval      = $this->pricing->evaluateRegulerOrder((array) ($input['items'] ?? []));
            $submitNow = ($input['submit_action'] ?? 'draft') === 'submit';
            $credit    = $this->creditService()->evaluateForOrder($customerId, $eval['net_amount'], $soId);
            $meta      = $this->resolveGovernanceFields($input, $eval, $credit, $submitNow);

            $newStatus = $meta['status'];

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
            ]);

            $db->table('sales_order_items')->where('sales_order_id', $soId)->delete();
            $this->persistItems($soId, $eval['items']);

            $auditAction = ($submitNow && $meta['held_as_draft'])
                ? ($meta['settlement_option'] === 'JAMINAN' ? 'HOLD_WAITING_DP' : 'HOLD_WAITING_SETTLEMENT')
                : (($submitNow && $meta['settlement_option'] === 'JAMINAN') ? 'SUBMIT_WITH_GUARANTEE' : 'UPDATE');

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
                    'shortage_amount'   => $credit['shortage_amount'],
                ],
            ]);

            $db->transCommit();
            return [
                'id'              => $soId,
                'so_number'       => (string) $so['so_number'],
                'status'          => $newStatus,
                'approval_level'  => $meta['approval_level'],
                'held_as_draft'   => $meta['held_as_draft'],
                'shortage_amount' => $credit['shortage_amount'],
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Ajukan ulang Draft SO yang sudah "Siap dilanjutkan" ke approval manager/direksi.
     * Wajib mengunci baris customer (FOR UPDATE) agar dua draft tidak memakai limit yang sama.
     *
     * @return array<string, mixed>
     */
    public function submitDraft(int $soId, int $actorId): array
    {
        $db = Database::connect();
        $db->transBegin();

        try {
            $so = $db->query('SELECT * FROM sales_orders WHERE id = ? FOR UPDATE', [$soId])->getRowArray();
            if ($so === null) {
                throw DomainValidationException::notFound('Sales Order tidak ditemukan.');
            }

            if ((string) $so['status'] !== 'Draft') {
                throw DomainValidationException::conflict(
                    'VAL-043',
                    'Hanya Sales Order berstatus Draft yang dapat diajukan.'
                );
            }

            $customerId = (int) $so['customer_id'];
            $customer   = $this->creditService()->lockCustomerForUpdate($customerId);
            if ($customer === null) {
                throw DomainValidationException::unprocessable('VAL-034', 'Customer tidak ditemukan.');
            }

            $credit = $this->creditService()->evaluateForOrder($customerId, (string) $so['net_amount'], $soId);
            if ($credit['exceeds_limit']) {
                $shortageFmt = number_format((float) $credit['shortage_amount'], 0, ',', '.');
                $availFmt    = number_format((float) $credit['available_credit'], 0, ',', '.');
                throw DomainValidationException::unprocessable(
                    'VAL-040',
                    "Limit kredit belum mencukupi (tersedia Rp {$availFmt}, kurang Rp {$shortageFmt}). Lakukan pelunasan atau konfirmasi DP terlebih dahulu."
                );
            }

            $zone = strtoupper((string) ($so['hpp_zone'] ?? 'AMAN'));
            if ($zone === 'BAHAYA' && empty($so['non_profit_reason'])) {
                throw DomainValidationException::unprocessable(
                    'VAL-039',
                    'Untuk SO di bawah HPP (Zona Bahaya), alasan non-profit wajib diisi sebelum diajukan.'
                );
            }

            $reasons = [];
            if ($zone === 'BAHAYA') {
                $reasons[] = 'DI_BAWAH_HPP';
            }
            if ($zone === 'PERINGATAN') {
                $reasons[] = 'DI_BAWAH_FLOOR_PRICE';
            }
            if ($credit['has_arrears']) {
                $reasons[] = 'TUNGGAKAN_DO';
            }
            if (bccomp((string) ($credit['confirmed_dp_amount'] ?? '0'), '0.00', 2) > 0) {
                $reasons[] = 'SUBMIT_DENGAN_DP';
            }

            $approvalLevel = ($zone === 'BAHAYA') ? 'DIREKSI' : 'MANAGER_SO';
            $newStatus     = ($zone === 'BAHAYA' || $zone === 'PERINGATAN')
                ? 'Pending Approval'
                : 'Submitted';

            $updateData = [
                'status'                   => $newStatus,
                'approval_level'           => $approvalLevel,
                'approval_reasons'         => json_encode($reasons, JSON_UNESCAPED_UNICODE) ?: '[]',
                'credit_limit_snapshot'    => $credit['credit_limit'],
                'credit_exposure_snapshot' => $credit['credit_exposure'],
                'arrears_amount_snapshot'  => $credit['arrears_amount'],
            ];

            if (bccomp((string) ($credit['confirmed_dp_amount'] ?? '0'), '0.00', 2) > 0) {
                $updateData['settlement_option'] = 'JAMINAN';
                $updateData['guarantee_type']    = 'DP';
                $updateData['guarantee_value']   = $credit['confirmed_dp_amount'];
                $updateData['guarantee_status']  = 'AKTIF';
            }

            $this->soModel->update($soId, $updateData);

            $auditAction = bccomp((string) ($credit['confirmed_dp_amount'] ?? '0'), '0.00', 2) > 0
                ? 'SUBMIT_WITH_GUARANTEE'
                : 'SUBMIT';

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
                'old_values'      => ['status' => 'Draft'],
                'new_values'      => [
                    'status'              => $newStatus,
                    'approval_level'      => $approvalLevel,
                    'available_credit'    => $credit['available_credit'],
                    'confirmed_dp_amount' => $credit['confirmed_dp_amount'],
                ],
            ]);

            $db->transCommit();

            return [
                'id'             => $soId,
                'so_number'      => (string) $so['so_number'],
                'status'         => $newStatus,
                'approval_level' => $approvalLevel,
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Validasi non-profit (BAHAYA), opsi penyelesaian kredit (LUNAS_DULU / DP), dan penentuan status.
     * Sesuai aturan baru: SO yang kena limit (kurang > 0) WAJIB disimpan sebagai Draft.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $eval
     * @param array<string, mixed> $credit
     * @return array<string, mixed>
     */
    private function resolveGovernanceFields(array $input, array $eval, array $credit, bool $submitNow): array
    {
        $hasDanger    = (bool) ($eval['has_danger'] ?? false);
        $hasWarning   = (bool) ($eval['has_warning'] ?? false);
        $exceeds      = (bool) ($credit['exceeds_limit'] ?? false);
        $hasArrears   = (bool) ($credit['has_arrears'] ?? false);
        $canLunasDulu = (bool) ($credit['can_lunas_dulu'] ?? false);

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
        $guaranteeType    = '';
        $guaranteeValRaw  = self::normalizeRupiahInput((string) ($input['guarantee_value'] ?? ''));
        $guaranteeDoc     = trim((string) ($input['guarantee_doc_number'] ?? ''));
        $guaranteeDue     = trim((string) ($input['guarantee_due_date'] ?? ''));
        $guaranteeNotes   = trim((string) ($input['guarantee_notes'] ?? ''));
        $guaranteeValue   = null;
        $guaranteeStatus  = null;

        // Jika limit cukup (kurang <= 0), abaikan input jaminan kecuali sudah ada DP terkonfirmasi.
        $confirmedDp = (string) ($credit['confirmed_dp_amount'] ?? '0.00');
        if (! $exceeds && bccomp($confirmedDp, '0.00', 2) <= 0) {
            $settlementOption = '';
            $guaranteeDoc     = '';
            $guaranteeDue     = '';
            $guaranteeNotes   = '';
            $guaranteeValRaw  = '';
        }

        if ($settlementOption !== '' && ! in_array($settlementOption, self::VALID_SETTLEMENT_OPTIONS, true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Opsi penyelesaian kredit tidak valid (LUNAS_DULU / JAMINAN).');
        }

        if ($exceeds) {
            if ($settlementOption === '') {
                $settlementOption = $canLunasDulu ? 'LUNAS_DULU' : 'JAMINAN';
            }

            if ($settlementOption === 'LUNAS_DULU' && ! $canLunasDulu) {
                throw DomainValidationException::unprocessable(
                    'VAL-040',
                    (string) ($credit['lunas_dulu_disabled_reason'] ?? 'Pelunasan piutang belum mencukupi kekurangan limit. Gunakan opsi DP.')
                );
            }

            if ($settlementOption === 'JAMINAN') {
                $guaranteeType = 'DP';
                $minDp         = (string) ($credit['shortage_amount'] ?? '0.00');
                if ($guaranteeValRaw === '' || ! is_numeric($guaranteeValRaw)) {
                    $guaranteeValue = $minDp;
                } elseif (bccomp($guaranteeValRaw, $minDp, 2) < 0) {
                    $minDpFmt = number_format((float) $minDp, 0, ',', '.');
                    throw DomainValidationException::unprocessable(
                        'VAL-040',
                        "Nilai DP minimal sebesar kekurangan limit (Rp {$minDpFmt})."
                    );
                } else {
                    $guaranteeValue = bcadd($guaranteeValRaw, '0', 2);
                }
                $guaranteeStatus = 'AKTIF';
            }
        } elseif (bccomp($confirmedDp, '0.00', 2) > 0) {
            $settlementOption = 'JAMINAN';
            $guaranteeType    = 'DP';
            $guaranteeValue   = $confirmedDp;
            $guaranteeStatus  = 'AKTIF';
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

        // Hanya SO di bawah HPP (Zona Bahaya) yang dieskalasi ke Direksi;
        // selain itu (termasuk masalah limit kredit / DP) cukup ke Manager Sales.
        $approvalLevel = $hasDanger ? 'DIREKSI' : 'MANAGER_SO';

        // Aturan wajib: SO yang kena limit (kurang > 0) disimpan sebagai Draft menunggu pelunasan/DP.
        $heldAsDraft = false;
        if (! $submitNow) {
            $status = 'Draft';
        } elseif ($exceeds) {
            $status      = 'Draft';
            $heldAsDraft = true;
        } elseif ($hasDanger || $hasWarning || $hasArrears) {
            $status = 'Pending Approval';
        } else {
            $status = 'Submitted';
        }

        return [
            'status'                => $status,
            'held_as_draft'         => $heldAsDraft,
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
     * Normalisasi input nominal Rupiah (mendukung pemisah ribuan titik "16.010.340" maupun desimal "16010340.50").
     */
    private static function normalizeRupiahInput(string $raw): string
    {
        $val = str_replace(' ', '', trim($raw));
        if ($val === '') {
            return '';
        }
        if (str_contains($val, ',')) {
            $val = str_replace('.', '', $val);
            $val = str_replace(',', '.', $val);
            return $val;
        }
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $val) === 1) {
            return str_replace('.', '', $val);
        }
        return $val;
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
