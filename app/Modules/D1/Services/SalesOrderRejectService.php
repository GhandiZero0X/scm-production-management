<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Models\D1\RejectPriceModel;
use App\Models\D1\SalesOrderItemModel;
use App\Models\D1\SalesOrderModel;
use App\Modules\D1\Exceptions\DomainValidationException;
use Config\Database;

class SalesOrderRejectService
{
    public function __construct(
        private readonly SalesOrderModel $soModel = new SalesOrderModel(),
        private readonly SalesOrderItemModel $soItemModel = new SalesOrderItemModel(),
        private readonly RejectPriceModel $rejectPriceModel = new RejectPriceModel(),
        private readonly ?AuditLogServiceInterface $audit = null
    ) {}

    private function auditService(): AuditLogServiceInterface
    {
        return $this->audit ?? \Config\Services::auditLog();
    }

    /**
     * Membuat SO Reject (SO-REJ-YYYYMM-XXXX) sesuai UC-07, FR-D1-08, VAL-041, BR-09.
     * - Harga Reject diambil dari reject_price_schemes (per 1 PCS) * conversion_factor_snapshot.
     * - Validasi qty_ordered_base <= saldo WH-DEFECT Siap Jual Reject.
     * - Tidak memicu PRO/WO di D3 (hpp_zone = NULL, standard_margin_pct_snapshot = NULL).
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public function createRejectOrder(array $post, int $actorId): array
    {
        $db = Database::connect();
        $db->transBegin();

        try {
            $customerId = (int) ($post['customer_id'] ?? 0);
            $customer = $db->table('customers')
                ->where('id', $customerId)
                ->where('is_active', true)
                ->get()
                ->getRowArray();

            if ($customer === null) {
                throw DomainValidationException::unprocessable('VAL-034', 'Customer tidak valid. Pilih customer dari daftar master.');
            }

            $rawItems = array_values(array_filter((array) ($post['items'] ?? []), static fn($r): bool => is_array($r)));
            if ($rawItems === []) {
                throw DomainValidationException::unprocessable('VAL-035', 'SO harus memiliki minimal satu item.');
            }

            $soDate = trim((string) ($post['so_date'] ?? \App\Libraries\AppClock::todayWib()));
            if ($soDate === '') {
                $soDate = \App\Libraries\AppClock::todayWib();
            }

            $submitAction = strtolower(trim((string) ($post['submit_action'] ?? 'submit')));
            $status = $submitAction === 'draft' ? 'Draft' : 'Submitted';

            $evaluatedLines = [];
            $grossAmount = '0.00';
            $seenCombos = [];

            foreach ($rawItems as $idx => $line) {
                $itemId = (int) ($line['item_id'] ?? 0);
                $unitId = (int) ($line['unit_id'] ?? 0);
                $qtyOrdered = $this->normalizeDecimal((string) ($line['qty_ordered'] ?? '0'), 4);

                if ($itemId <= 0 || bccomp($qtyOrdered, '0.0000', 4) <= 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-036',
                        'Qty harus berupa angka lebih dari 0.',
                        ["items.{$idx}.qty_ordered" => ['Qty harus berupa angka lebih dari 0.']]
                    );
                }

                $comboKey = "{$itemId}:{$unitId}";
                if (isset($seenCombos[$comboKey])) {
                    throw DomainValidationException::unprocessable('VAL-036', 'Kombinasi Item FG dan Satuan Jual tidak boleh duplikat dalam satu SO.');
                }
                $seenCombos[$comboKey] = true;

                $item = $db->table('items')
                    ->where('id', $itemId)
                    ->where('item_type', 'FG')
                    ->where('is_active', true)
                    ->get()
                    ->getRowArray();

                if ($item === null) {
                    throw DomainValidationException::unprocessable('VAL-036', 'Item FG tidak ditemukan atau tidak aktif.');
                }

                $convRow = $db->table('item_unit_conversions')
                    ->where('item_id', $itemId)
                    ->where('unit_id', $unitId)
                    ->where('is_active', true)
                    ->get()
                    ->getRowArray();

                if ($convRow === null || bccomp((string) $convRow['conversion_factor'], '0.0000', 4) <= 0) {
                    throw DomainValidationException::unprocessable('VAL-036', 'Satuan pesanan tidak terdaftar atau tidak aktif untuk item ini.');
                }

                $unitRow = $db->table('units')->select('code')->where('id', $unitId)->get()->getRowArray();
                PricingMathHelper::assertDiscreteQty($qtyOrdered, (string) ($unitRow['code'] ?? ''), "items.{$idx}.qty_ordered");

                $convFactor = $this->normalizeDecimal((string) $convRow['conversion_factor'], 4);
                $qtyBase = bcmul($qtyOrdered, $convFactor, 4);
                PricingMathHelper::assertDiscreteQty($qtyBase, 'PCS', "items.{$idx}.qty_ordered");

                // FR-D1-04 & VAL-028: Harga Khusus Reject aktif per 1 PCS
                $rejectScheme = $this->rejectPriceModel->findActiveByItemId($itemId);
                if ($rejectScheme === null || bccomp((string) $rejectScheme['reject_price'], '0.00', 2) <= 0) {
                    throw DomainValidationException::unprocessable('VAL-028', 'Harga khusus Reject harus lebih dari 0.');
                }

                $rejectBasePrice = $this->normalizeDecimal((string) $rejectScheme['reject_price'], 2);
                $unitPrice = bcmul($rejectBasePrice, $convFactor, 2);
                $lineSubtotal = bcmul($qtyOrdered, $unitPrice, 2);

                // FR-D1-08 & VAL-041: Validasi saldo WH-DEFECT Siap Jual Reject
                $availableRejectStock = $this->getAvailableDefectStockBase($db, $itemId);
                if (bccomp($qtyBase, $availableRejectStock, 4) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-041',
                        'Qty melebihi saldo stok Reject yang tersedia.',
                        ["items.{$idx}.qty_ordered" => ["Qty ({$qtyBase} PCS) melebihi saldo WH-DEFECT Siap Jual ({$availableRejectStock} PCS)."]]
                    );
                }

                $grossAmount = bcadd($grossAmount, $lineSubtotal, 2);

                $evaluatedLines[] = [
                    'item_id'                      => $itemId,
                    'unit_id'                      => $unitId,
                    'conversion_factor_snapshot'   => $convFactor,
                    'qty_ordered'                  => $qtyOrdered,
                    'qty_ordered_base'             => $qtyBase,
                    'qty_delivered'                => '0.0000',
                    'qty_delivered_base'           => '0.0000',
                    'base_unit_price'              => $unitPrice,
                    'standard_margin_pct_snapshot' => null,
                    'tiered_discount_amount'       => '0.00',
                    'net_unit_price'               => $unitPrice,
                    'subtotal_net'                 => $lineSubtotal,
                    'estimated_hpp_unit_snapshot'  => null,
                    'floor_price_snapshot'         => null,
                    'hpp_zone'                     => null,
                    'selling_price_id'             => null,
                    'discount_scheme_id'           => null,
                    'reject_price_scheme_id'       => (int) $rejectScheme['id'],
                ];
            }

            $soNumber = $this->nextDocumentNumber($db, 'SO-REJ');
            $now = \App\Libraries\AppClock::dbNowWib();

            $soId = (int) $this->soModel->insert([
                'so_number'             => $soNumber,
                'so_type'               => 'REJECT',
                'customer_id'           => $customerId,
                'so_date'               => $soDate,
                'status'                => $status,
                'hpp_zone'              => null,
                'gross_amount'          => $grossAmount,
                'total_discount_amount' => '0.00',
                'net_amount'            => $grossAmount,
                'created_by'            => $actorId,
                'created_at'            => $now,
                'updated_at'            => $now,
            ], true);

            foreach ($evaluatedLines as $lineData) {
                $lineData['sales_order_id'] = $soId;
                $this->soItemModel->insert($lineData);
            }

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => 'CREATE',
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_orders',
                'entity_id'       => $soId,
                'entity_label'    => $soNumber,
                'document_number' => $soNumber,
                'user_id'         => $actorId,
                'new_values'      => [
                    'so_number'  => $soNumber,
                    'so_type'    => 'REJECT',
                    'status'     => $status,
                    'net_amount' => $grossAmount,
                ],
            ]);

            $db->transCommit();

            return [
                'id'         => $soId,
                'so_number'  => $soNumber,
                'status'     => $status,
                'net_amount' => $grossAmount,
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Cek saldo WH-DEFECT berstatus SIAP_JUAL_REJECT (via Service D2 atau query saldo WH-DEFECT).
     */
    private function getAvailableDefectStockBase($db, int $itemId): string
    {
        if (method_exists(\Config\Services::class, 'inventoryQuery')) {
            $inv = \Config\Services::inventoryQuery()->getDefectAvailableStock($itemId);
            if (is_array($inv) && isset($inv['qty_available_base'])) {
                return $this->normalizeDecimal((string) $inv['qty_available_base'], 4);
            }
        }

        if (! $db->tableExists('stock_balances') || ! $db->tableExists('warehouses') || ! $db->tableExists('batches')) {
            return '0.0000';
        }

        $row = $db->table('stock_balances sb')
            ->selectSum('sb.qty_on_hand', 'total_qty')
            ->join('warehouses w', 'w.id = sb.warehouse_id', 'inner')
            ->join('batches b', 'b.id = sb.batch_id', 'inner')
            ->where('sb.item_id', $itemId)
            ->where('w.code', 'WH-DEFECT')
            ->where('b.reject_disposition', 'SIAP_JUAL_REJECT')
            ->where('sb.qty_on_hand >', 0)
            ->get()
            ->getRowArray();

        return $this->normalizeDecimal((string) ($row['total_qty'] ?? '0'), 4);
    }

    private function nextDocumentNumber($db, string $docType): string
    {
        $ym = \App\Libraries\AppClock::currentPeriodYmWib();
        $row = $db->query(
            'SELECT id, last_number FROM document_sequences WHERE doc_type = ? AND period_ym = ? FOR UPDATE',
            [$docType, $ym]
        )->getRowArray();

        if ($row === null) {
            $next = 1;
            $db->table('document_sequences')->insert([
                'doc_type'    => $docType,
                'period_ym'   => $ym,
                'last_number' => $next,
                'updated_at'  => \App\Libraries\AppClock::dbNowWib(),
            ]);
        } else {
            $next = ((int) $row['last_number']) + 1;
            $db->table('document_sequences')->where('id', (int) $row['id'])->update([
                'last_number' => $next,
                'updated_at'  => \App\Libraries\AppClock::dbNowWib(),
            ]);
        }

        return sprintf('%s-%s-%04d', $docType, $ym, $next);
    }

    private function normalizeDecimal(string $value, int $scale): string
    {
        $clean = trim(str_replace(',', '.', $value));
        if ($clean === '' || ! is_numeric($clean)) {
            return bcadd('0', '0', $scale);
        }
        return bcadd($clean, '0', $scale);
    }
}
