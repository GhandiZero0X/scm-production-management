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
    public function __construct(
        private readonly SalesOrderPricingService $pricing = new SalesOrderPricingService(),
        private readonly SalesOrderModel $soModel = new SalesOrderModel(),
        private readonly SalesOrderItemModel $soiModel = new SalesOrderItemModel(),
        private readonly ?DocumentSequenceServiceInterface $sequences = null,
        private readonly ?AuditLogServiceInterface $audit = null
    ) {}

    private function sequenceService(): DocumentSequenceServiceInterface
    {
        return $this->sequences ?? \Config\Services::documentSequence();
    }

    private function auditService(): AuditLogServiceInterface
    {
        return $this->audit ?? \Config\Services::auditLog();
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

            $eval = $this->pricing->evaluateRegulerOrder((array) ($input['items'] ?? []));
            $submitNow = ($input['submit_action'] ?? 'draft') === 'submit';

            if ($submitNow && $eval['has_danger']) {
                throw DomainValidationException::unprocessable(
                    'VAL-039',
                    'Harga netto di bawah HPP. Transaksi ditolak, sesuaikan diskon.'
                );
            }

            $periodYm = \App\Libraries\AppClock::currentPeriodYmWib();
            $seq = $this->sequenceService()->generateNext('SO', $periodYm);
            $soNumber = is_array($seq) ? (string) ($seq['document_number'] ?? '') : (string) $seq;

            $status = $this->resolveTargetStatus($submitNow, $eval['has_warning']);
            $now = \App\Libraries\AppClock::dbNowWib();

            $soData = [
                'so_number'             => $soNumber,
                'so_type'               => 'REGULER',
                'customer_id'           => $customerId,
                'so_date'               => (string) ($input['so_date'] ?? \App\Libraries\AppClock::todayWib()),
                'status'                => $status,
                'hpp_zone'              => $eval['hpp_zone'],
                'gross_amount'          => $eval['gross_amount'],
                'total_discount_amount' => $eval['total_discount_amount'],
                'net_amount'            => $eval['net_amount'],
                'created_by'            => $actorId,
                'approved_by'           => ($submitNow && $status === 'Approved') ? $actorId : null,
                'approved_at'           => ($submitNow && $status === 'Approved') ? $now : null,
            ];

            $soId = (int) $this->soModel->insert($soData, true);
            $this->persistItems($soId, $eval['items']);

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => $submitNow ? 'APPROVE' : 'CREATE',
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_orders',
                'entity_id'       => $soId,
                'entity_label'    => $soNumber,
                'document_number' => $soNumber,
                'user_id'         => $actorId,
                'new_values'      => [
                    'so_number'  => $soNumber,
                    'status'     => $status,
                    'hpp_zone'   => $eval['hpp_zone'],
                    'net_amount' => $eval['net_amount'],
                ],
            ]);

            $db->transCommit();
            return ['id' => $soId, 'so_number' => $soNumber, 'status' => $status, 'hpp_zone' => $eval['hpp_zone']];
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

            $eval = $this->pricing->evaluateRegulerOrder((array) ($input['items'] ?? []));
            $submitNow = ($input['submit_action'] ?? 'draft') === 'submit';

            if ($submitNow && $eval['has_danger']) {
                throw DomainValidationException::unprocessable(
                    'VAL-039',
                    'Harga netto di bawah HPP. Transaksi ditolak, sesuaikan diskon.'
                );
            }

            $newStatus = $this->resolveTargetStatus($submitNow, $eval['has_warning']);
            $now = \App\Libraries\AppClock::dbNowWib();

            $this->soModel->update($soId, [
                'customer_id'           => $customerId,
                'so_date'               => (string) ($input['so_date'] ?? $so['so_date']),
                'status'                => $newStatus,
                'hpp_zone'              => $eval['hpp_zone'],
                'gross_amount'          => $eval['gross_amount'],
                'total_discount_amount' => $eval['total_discount_amount'],
                'net_amount'            => $eval['net_amount'],
                'approved_by'           => ($submitNow && $newStatus === 'Approved') ? $actorId : $so['approved_by'],
                'approved_at'           => ($submitNow && $newStatus === 'Approved') ? $now : $so['approved_at'],
            ]);

            $db->table('sales_order_items')->where('sales_order_id', $soId)->delete();
            $this->persistItems($soId, $eval['items']);

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => 'UPDATE',
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_orders',
                'entity_id'       => $soId,
                'entity_label'    => (string) $so['so_number'],
                'document_number' => (string) $so['so_number'],
                'user_id'         => $actorId,
                'old_values'      => ['status' => $so['status'], 'net_amount' => $so['net_amount']],
                'new_values'      => ['status' => $newStatus, 'net_amount' => $eval['net_amount']],
            ]);

            $db->transCommit();
            return ['id' => $soId, 'so_number' => (string) $so['so_number'], 'status' => $newStatus];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    private function resolveTargetStatus(bool $submitNow, bool $hasWarning): string
    {
        if (! $submitNow) {
            return 'Draft';
        }
        return $hasWarning ? 'Pending Approval' : 'Submitted';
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
                'auto_cap_adjustment'          => $it['auto_cap_adjustment'],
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
