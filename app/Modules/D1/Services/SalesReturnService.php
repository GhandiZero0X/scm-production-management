<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Models\D1\SalesReturnItemModel;
use App\Models\D1\SalesReturnModel;
use App\Modules\D1\Exceptions\DomainValidationException;
use Config\Database;

class SalesReturnService
{
    public function __construct(
        private readonly SalesReturnModel $retModel = new SalesReturnModel(),
        private readonly SalesReturnItemModel $retItemModel = new SalesReturnItemModel(),
        private readonly ?AuditLogServiceInterface $audit = null
    ) {}

    private function auditService(): AuditLogServiceInterface
    {
        return $this->audit ?? \Config\Services::auditLog();
    }

    /**
     * UC-09: Ajukan Retur Penjualan (<= 24 Jam dari received_at DO berstatus Diterima).
     * Validasi: VAL-047 (DO Diterima), VAL-048 (<= 24 jam), VAL-049 & VAL-050 (item & qty sesuai DO).
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public function submitReturn(array $post, int $actorId): array
    {
        $db = Database::connect();
        $db->transBegin();

        try {
            $doId = (int) ($post['delivery_order_id'] ?? 0);
            $do = $db->table('delivery_orders')
                ->where('id', $doId)
                ->get()
                ->getRowArray();

            if ($do === null || (string) $do['status'] !== 'Diterima' || empty($do['received_at'])) {
                throw DomainValidationException::unprocessable(
                    'VAL-047',
                    'Retur hanya dapat diajukan untuk DO berstatus Diterima.'
                );
            }

            // ERD v3: Tidak ada hard-block 24 jam pada pengajuan retur.
            // Simpan snapshot received_at dan hitung durasi sejak diterima untuk informasi QC/Manager Sales.
            $receivedDt = \App\Libraries\AppClock::parseWib((string) $do['received_at']);
            $receivedTs = $receivedDt !== null ? $receivedDt->getTimestamp() : false;
            $nowTs = \App\Libraries\AppClock::nowWib()->getTimestamp();
            $elapsedSeconds = ($receivedTs !== false && $nowTs >= $receivedTs) ? ($nowTs - $receivedTs) : 0;

            $rawItems = array_values(array_filter((array) ($post['items'] ?? []), static fn($r): bool => is_array($r)));
            $validLines = [];
            $hasException = false;
            $requestedBySoi = [];

            foreach ($rawItems as $idx => $line) {
                $doItemId = (int) ($line['delivery_order_item_id'] ?? 0);
                $qtyReturn = $this->normalizeDecimal((string) ($line['qty_return'] ?? '0'), 4);

                if (bccomp($qtyReturn, '0.0000', 4) <= 0) {
                    continue;
                }

                $doItem = $db->table('delivery_order_items')
                    ->where('id', $doItemId)
                    ->where('delivery_order_id', $doId)
                    ->get()
                    ->getRowArray();

                if ($doItem === null) {
                    throw DomainValidationException::unprocessable(
                        'VAL-049',
                        'Item yang diretur harus sesuai dengan item yang diterima pada DO.'
                    );
                }

                $unitId = (int) ($line['unit_id'] ?? $doItem['unit_id']);
                $itemId = (int) $doItem['item_id'];

                if ($unitId === (int) $doItem['unit_id']) {
                    $convFactor = $this->normalizeDecimal((string) $doItem['conversion_factor_snapshot'], 4);
                } else {
                    $itemRow = $db->table('items')
                        ->select('unit_id')
                        ->where('id', $itemId)
                        ->get()
                        ->getRowArray();

                    if ($itemRow !== null && $unitId === (int) ($itemRow['unit_id'] ?? 0)) {
                        $convFactor = '1.0000';
                    } else {
                        $convRow = $db->table('item_unit_conversions')
                            ->where('item_id', $itemId)
                            ->where('unit_id', $unitId)
                            ->where('is_active', true)
                            ->get()
                            ->getRowArray();

                        if ($convRow === null) {
                            throw DomainValidationException::unprocessable('VAL-036', 'Satuan pesanan tidak terdaftar atau tidak aktif untuk item ini.');
                        }
                        $convFactor = $this->normalizeDecimal((string) $convRow['conversion_factor'], 4);
                    }
                }

                $unitRow = $db->table('units')->select('code')->where('id', $unitId)->get()->getRowArray();
                PricingMathHelper::assertDiscreteQty($qtyReturn, (string) ($unitRow['code'] ?? ''), "items.{$idx}.qty_return");

                $qtyReturnBase = bcmul($qtyReturn, $convFactor, 4);
                PricingMathHelper::assertDiscreteQty($qtyReturnBase, 'PCS', "items.{$idx}.qty_return");

                // Hitung akumulasi retur aktif (non-Cancelled) pada delivery_order_item_id ini
                $prevRet = $db->table('sales_return_items sri')
                    ->selectSum('sri.qty_return_base', 'prev_base')
                    ->join('sales_returns sr', 'sr.id = sri.sales_return_id', 'inner')
                    ->where('sri.delivery_order_item_id', $doItemId)
                    ->where('sr.status !=', 'Cancelled')
                    ->get()
                    ->getRowArray();

                $prevBase = $this->normalizeDecimal((string) ($prevRet['prev_base'] ?? '0'), 4);
                $deliveredBase = $this->normalizeDecimal((string) $doItem['qty_delivered_base'], 4);
                $remainingReturnableBase = bcsub($deliveredBase, $prevBase, 4);

                if (bccomp($qtyReturnBase, $remainingReturnableBase, 4) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-049',
                        'Qty retur harus lebih dari 0 dan tidak melebihi kuantitas barang yang diterima pada DO.',
                        ["items.{$idx}.qty_return" => ["Maksimal sisa yang dapat diretur: {$remainingReturnableBase} PCS."]]
                    );
                }

                $soItemId = (int) $doItem['sales_order_item_id'];
                $soiRow = $db->table('sales_order_items')
                    ->select('qty_ordered_base')
                    ->where('id', $soItemId)
                    ->get()
                    ->getRowArray();
                $orderedBase = $this->normalizeDecimal((string) ($soiRow['qty_ordered_base'] ?? '0'), 4);

                // Akumulasi retur non-Cancelled untuk item SO ini (cek batas 20% kumulatif)
                $prevSoiRet = $db->table('sales_return_items sri')
                    ->selectSum('sri.qty_return_base', 'prev_soi_base')
                    ->join('sales_returns sr', 'sr.id = sri.sales_return_id', 'inner')
                    ->where('sri.sales_order_item_id', $soItemId)
                    ->where('sr.status !=', 'Cancelled')
                    ->get()
                    ->getRowArray();
                $prevSoiBase = $this->normalizeDecimal((string) ($prevSoiRet['prev_soi_base'] ?? '0'), 4);
                $runningSoiReq = $requestedBySoi[$soItemId] ?? '0.0000';
                $cumulativeSoiBase = bcadd(bcadd($prevSoiBase, $runningSoiReq, 4), $qtyReturnBase, 4);
                $requestedBySoi[$soItemId] = bcadd($runningSoiReq, $qtyReturnBase, 4);

                $limit20Pct = bcmul($orderedBase, '0.2000', 4);
                $exceedsQtyLimit = bccomp($orderedBase, '0.0000', 4) > 0 && bccomp($cumulativeSoiBase, $limit20Pct, 4) > 0;
                $belowMinOrderQty = bccomp($orderedBase, '1000.0000', 4) < 0;

                if ($belowMinOrderQty) {
                    $ordFmt = number_format((float) $orderedBase, 0, ',', '.');
                    throw DomainValidationException::unprocessable(
                        'VAL-050',
                        "Retur penjualan ditolak: minimal pesanan untuk dapat diretur adalah 1.000 PCS (pesanan item ini hanya {$ordFmt} PCS)."
                    );
                }

                if ($exceedsQtyLimit) {
                    $hasException = true;
                }

                $validLines[] = [
                    'delivery_order_item_id'     => $doItemId,
                    'sales_order_item_id'        => $soItemId,
                    'item_id'                    => $itemId,
                    'unit_id'                    => $unitId,
                    'conversion_factor_snapshot' => $convFactor,
                    'qty_return'                 => $qtyReturn,
                    'qty_return_base'            => $qtyReturnBase,
                    'exceeds_qty_limit'          => $exceedsQtyLimit,
                    'below_min_order_qty'        => $belowMinOrderQty,
                    'qty_received_defect'        => '0.0000',
                    'qty_received_defect_base'   => '0.0000',
                    'qty_replaced'               => '0.0000',
                    'qty_replaced_base'          => '0.0000',
                ];
            }

            if ($validLines === []) {
                throw DomainValidationException::unprocessable(
                    'VAL-050',
                    'Pilih minimal satu item retur yang sesuai dengan barang yang diterima pada DO.'
                );
            }

            $exceptionNotes = trim((string) ($post['exception_notes'] ?? ''));
            if ($hasException && $exceptionNotes === '') {
                throw DomainValidationException::unprocessable(
                    'VAL-050',
                    'Catatan pengecualian (exception_notes) wajib diisi karena retur melebihi 20% kumulatif item SO.'
                );
            }

            $retNumber = $this->nextDocumentNumber($db, 'RET');
            $now = \App\Libraries\AppClock::dbNowWib();

            $retId = (int) $this->retModel->insert([
                'return_number'           => $retNumber,
                'delivery_order_id'       => $doId,
                'sales_order_id'          => (int) $do['sales_order_id'],
                'status'                  => 'Pending QC',
                'do_received_at_snapshot' => (string) $do['received_at'],
                'submitted_at'            => $now,
                'claim_notes'             => trim((string) ($post['claim_notes'] ?? '')) ?: null,
                'exception_notes'         => $exceptionNotes !== '' ? $exceptionNotes : null,
                'created_by'              => $actorId,
                'created_at'              => $now,
                'updated_at'              => $now,
            ], true);

            foreach ($validLines as $lineData) {
                $lineData['sales_return_id'] = $retId;
                $this->retItemModel->insert($lineData);
            }

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => 'CREATE',
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_returns',
                'entity_id'       => $retId,
                'entity_label'    => $retNumber,
                'document_number' => $retNumber,
                'user_id'         => $actorId,
                'new_values'      => [
                    'return_number'     => $retNumber,
                    'delivery_order_id' => $doId,
                    'status'            => 'Pending QC',
                ],
            ]);

            $db->transCommit();

            return [
                'id'            => $retId,
                'return_number' => $retNumber,
                'status'        => 'Pending QC',
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * UC-10: Approval Retur Verified Defect oleh Manager Sales (VAL-052, VAL-053, VAL-054).
     */
    public function approveVerifiedDefect(int $retId, int $managerId): string
    {
        $db = Database::connect();
        $db->transBegin();

        try {
            $ret = $db->query('SELECT * FROM sales_returns WHERE id = ? FOR UPDATE', [$retId])->getRowArray();
            if ($ret === null) {
                throw DomainValidationException::notFound('Dokumen Retur tidak ditemukan.');
            }

            $currentStatus = (string) $ret['status'];
            if (in_array($currentStatus, ['Approved', 'Cancelled', 'Replacement In Progress', 'Completed'], true)) {
                throw DomainValidationException::conflict('VAL-054', 'RET ini sudah diproses dan tidak dapat diubah.');
            }

            if ($currentStatus !== 'Verified Defect') {
                throw DomainValidationException::unprocessable('VAL-053', 'RET belum berstatus Verified Defect.');
            }

            $now = \App\Libraries\AppClock::dbNowWib();
            $this->retModel->update($retId, [
                'status'      => 'Approved',
                'approved_by' => $managerId,
                'approved_at' => $now,
            ]);

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => 'APPROVE',
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_returns',
                'entity_id'       => $retId,
                'entity_label'    => (string) $ret['return_number'],
                'document_number' => (string) $ret['return_number'],
                'user_id'         => $managerId,
                'old_values'      => ['status' => $currentStatus],
                'new_values'      => ['status' => 'Approved'],
            ]);

            $db->transCommit();
            return 'Approved';
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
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
