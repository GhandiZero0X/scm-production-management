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

            $periodYm = date('Ym');
            $seq = $this->sequenceService()->generateNext('SO', $periodYm);
            $soNumber = is_array($seq) ? (string) ($seq['document_number'] ?? '') : (string) $seq;

            $status = $this->resolveTargetStatus($submitNow, $eval['has_warning']);
            $now = date('Y-m-d H:i:sP');

            $soData = [
                'so_number'        => $soNumber,
                'so_type'          => 'REGULER',
                'customer_id'      => $customerId,
                'shipping_address' => trim((string) ($input['shipping_address'] ?? $customer['address'] ?? '')),
                'order_date'       => (string) ($input['order_date'] ?? date('Y-m-d')),
                'status'           => $status,
                'hpp_zone_status'  => $eval['document_zone'],
                'subtotal_amount'  => $eval['subtotal_gross'],
                'discount_amount'  => $eval['total_discount'],
                'total_amount'     => $eval['total_net'],
                'notes'            => trim((string) ($input['notes'] ?? '')),
                'created_by'       => $actorId,
                'submitted_at'     => $submitNow ? $now : null,
                'approved_by'      => ($submitNow && $status === 'Approved') ? $actorId : null,
                'approved_at'      => ($submitNow && $status === 'Approved') ? $now : null,
            ];

            $soId = (int) $this->soModel->insert($soData, true);
            $this->persistItems($soId, $eval['items']);

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => $submitNow ? 'SUBMIT_SO_REGULER' : 'CREATE_SO_DRAFT',
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_orders',
                'entity_id'       => $soId,
                'entity_label'    => $soNumber,
                'document_number' => $soNumber,
                'user_id'         => $actorId,
                'new_values'      => [
                    'so_number'       => $soNumber,
                    'status'          => $status,
                    'hpp_zone_status' => $eval['document_zone'],
                    'total_amount'    => $eval['total_net'],
                ],
            ]);

            $db->transCommit();
            return ['id' => $soId, 'so_number' => $soNumber, 'status' => $status, 'zone' => $eval['document_zone']];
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

            if (! in_array((string) $so['status'], ['Draft', 'Draft - Perlu Revisi'], true)) {
                throw DomainValidationException::conflict(
                    'VAL-043',
                    'Hanya Sales Order berstatus Draft atau Perlu Revisi yang dapat diubah.'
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
            $now = date('Y-m-d H:i:sP');

            $this->soModel->update($soId, [
                'customer_id'      => $customerId,
                'shipping_address' => trim((string) ($input['shipping_address'] ?? $customer['address'] ?? '')),
                'order_date'       => (string) ($input['order_date'] ?? $so['order_date']),
                'status'           => $newStatus,
                'hpp_zone_status'  => $eval['document_zone'],
                'subtotal_amount'  => $eval['subtotal_gross'],
                'discount_amount'  => $eval['total_discount'],
                'total_amount'     => $eval['total_net'],
                'notes'            => trim((string) ($input['notes'] ?? '')),
                'submitted_at'     => $submitNow ? $now : $so['submitted_at'],
                'approved_by'      => ($submitNow && $newStatus === 'Approved') ? $actorId : $so['approved_by'],
                'approved_at'      => ($submitNow && $newStatus === 'Approved') ? $now : $so['approved_at'],
            ]);

            $db->table('sales_order_items')->where('sales_order_id', $soId)->delete();
            $this->persistItems($soId, $eval['items']);

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => $submitNow ? 'RESUBMIT_SO_REGULER' : 'UPDATE_SO_DRAFT',
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_orders',
                'entity_id'       => $soId,
                'entity_label'    => (string) $so['so_number'],
                'document_number' => (string) $so['so_number'],
                'user_id'         => $actorId,
                'old_values'      => ['status' => $so['status'], 'total_amount' => $so['total_amount']],
                'new_values'      => ['status' => $newStatus, 'total_amount' => $eval['total_net']],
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
        return $hasWarning ? 'Pending Approval' : 'Approved';
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    private function persistItems(int $soId, array $items): void
    {
        foreach ($items as $it) {
            $this->soiModel->insert([
                'sales_order_id'              => $soId,
                'item_id'                     => $it['item_id'],
                'unit_id'                     => $it['unit_id'],
                'conversion_factor_snapshot'  => $it['conversion_factor_snapshot'],
                'qty_ordered'                 => $it['qty_ordered'],
                'qty_ordered_base'            => $it['qty_ordered_base'],
                'qty_delivered'               => '0.0000',
                'qty_delivered_base'          => '0.0000',
                'hpp_unit_snapshot'           => $it['hpp_unit_snapshot'],
                'margin_pct_snapshot'         => $it['margin_pct_snapshot'],
                'floor_price_unit_snapshot'   => $it['floor_price_unit_snapshot'],
                'normal_price_unit_snapshot'  => $it['normal_price_unit_snapshot'],
                'discount_tier_amount'        => $it['discount_tier_amount'],
                'discount_autocap_adjustment' => $it['discount_autocap_adjustment'],
                'discount_final_amount'       => $it['discount_final_amount'],
                'net_unit_price'              => $it['net_unit_price'],
                'line_subtotal_gross'         => $it['line_subtotal_gross'],
                'line_subtotal_net'           => $it['line_subtotal_net'],
                'item_zone'                   => $it['item_zone'],
                'discount_breakdown_json'     => json_encode($it['breakdown'], JSON_UNESCAPED_UNICODE),
            ]);
        }
    }
}
