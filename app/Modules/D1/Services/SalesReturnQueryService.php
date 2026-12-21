<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Modules\D1\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

class SalesReturnQueryService implements SalesReturnQueryServiceInterface
{
    private const ALLOWED_STATUSES = [
        'Pending QC',
        'Verified Defect',
        'Approved',
        'Cancelled',
        'Replacement In Progress',
        'Completed',
    ];

    public function __construct(
        private readonly ?BaseConnection $db = null
    ) {}

    private function conn(): BaseConnection
    {
        return $this->db ?? Database::connect();
    }

    /**
     * API-06: Mengambil daftar dokumen Retur Penjualan (RET) berdasarkan filter/status
     * beserta rincian item retur dan konversi satuan dasarnya.
     *
     * @param array<string, mixed> $filter
     * @return list<array<string, mixed>>
     */
    public function listByStatus(array $filter = []): array
    {
        $db = $this->conn();

        $builder = $db->table('sales_returns sr')
            ->select(
                'sr.id AS sales_return_id, '
                    . 'sr.return_number, '
                    . 'sr.delivery_order_id, '
                    . 'd.do_number, '
                    . 'sr.sales_order_id, '
                    . 'so.so_number, '
                    . 'so.customer_id, '
                    . 'c.code AS customer_code, '
                    . 'c.name AS customer_name, '
                    . 'sr.status, '
                    . 'sr.do_received_at_snapshot, '
                    . 'sr.submitted_at, '
                    . 'sr.claim_notes, '
                    . 'sr.ir_evidence_id, '
                    . 'sr.qc_verification_notes, '
                    . 'sr.qc_verified_by, '
                    . 'sr.qc_verified_at, '
                    . 'sr.approved_by, '
                    . 'sr.approved_at, '
                    . 'sr.created_by, '
                    . 'sr.created_at'
            )
            ->join('delivery_orders d', 'd.id = sr.delivery_order_id', 'left')
            ->join('sales_orders so', 'so.id = sr.sales_order_id', 'left')
            ->join('customers c', 'c.id = so.customer_id', 'left');

        if (! empty($filter['sales_return_id'])) {
            $builder->where('sr.id', (int) $filter['sales_return_id']);
        }

        if (! empty($filter['return_number'])) {
            $builder->where('sr.return_number', trim((string) $filter['return_number']));
        }

        if (! empty($filter['delivery_order_id'])) {
            $builder->where('sr.delivery_order_id', (int) $filter['delivery_order_id']);
        }

        if (! empty($filter['sales_order_id'])) {
            $builder->where('sr.sales_order_id', (int) $filter['sales_order_id']);
        }

        if (! empty($filter['customer_id'])) {
            $builder->where('so.customer_id', (int) $filter['customer_id']);
        }

        if (isset($filter['status']) && $filter['status'] !== '') {
            $rawStatuses = is_array($filter['status'])
                ? $filter['status']
                : array_values(array_filter(array_map('trim', explode(',', (string) $filter['status']))));

            foreach ($rawStatuses as $st) {
                if (! in_array($st, self::ALLOWED_STATUSES, true)) {
                    throw DomainValidationException::badRequest(
                        'VAL-400',
                        "Parameter status retur '{$st}' tidak valid."
                    );
                }
            }

            if ($rawStatuses !== []) {
                $builder->whereIn('sr.status', $rawStatuses);
            }
        }

        $headers = $builder->orderBy('sr.created_at', 'DESC')->orderBy('sr.id', 'DESC')->get()->getResultArray();
        if ($headers === []) {
            return [];
        }

        $retIds = array_column($headers, 'sales_return_id');
        $itemRows = $db->table('sales_return_items sri')
            ->select(
                'sri.id AS sales_return_item_id, '
                    . 'sri.sales_return_id, '
                    . 'sri.delivery_order_item_id, '
                    . 'sri.sales_order_item_id, '
                    . 'sri.item_id, '
                    . 'i.code AS item_code, '
                    . 'i.name AS item_name, '
                    . 'sri.unit_id, '
                    . 'u.code AS unit_code, '
                    . 'u.name AS unit_name, '
                    . 'sri.conversion_factor_snapshot, '
                    . 'sri.qty_return, '
                    . 'sri.qty_return_base, '
                    . 'sri.qty_received_defect, '
                    . 'sri.qty_received_defect_base, '
                    . 'sri.qty_replaced, '
                    . 'sri.qty_replaced_base'
            )
            ->join('items i', 'i.id = sri.item_id', 'left')
            ->join('units u', 'u.id = sri.unit_id', 'left')
            ->whereIn('sri.sales_return_id', $retIds)
            ->orderBy('sri.id', 'ASC')
            ->get()
            ->getResultArray();

        $itemsByRet = [];
        foreach ($itemRows as $row) {
            $itemsByRet[(int) $row['sales_return_id']][] = [
                'sales_return_item_id'         => (int) $row['sales_return_item_id'],
                'delivery_order_item_id'       => (int) $row['delivery_order_item_id'],
                'sales_order_item_id'          => (int) $row['sales_order_item_id'],
                'item_id'                      => (int) $row['item_id'],
                'item_code'                    => (string) ($row['item_code'] ?? ''),
                'item_name'                    => (string) ($row['item_name'] ?? ''),
                'unit_id'                      => (int) $row['unit_id'],
                'unit_code'                    => (string) ($row['unit_code'] ?? 'PCS'),
                'unit_name'                    => (string) ($row['unit_name'] ?? 'Pieces'),
                'conversion_factor_snapshot'   => bcadd((string) ($row['conversion_factor_snapshot'] ?? '1'), '0', 4),
                'qty_return'                   => bcadd((string) ($row['qty_return'] ?? '0'), '0', 4),
                'qty_return_base'              => bcadd((string) ($row['qty_return_base'] ?? '0'), '0', 4),
                'qty_received_defect'          => bcadd((string) ($row['qty_received_defect'] ?? '0'), '0', 4),
                'qty_received_defect_base'     => bcadd((string) ($row['qty_received_defect_base'] ?? '0'), '0', 4),
                'qty_replaced'                 => bcadd((string) ($row['qty_replaced'] ?? '0'), '0', 4),
                'qty_replaced_base'            => bcadd((string) ($row['qty_replaced_base'] ?? '0'), '0', 4),
            ];
        }

        /** @var list<array<string, mixed>> $result */
        $result = [];
        foreach ($headers as $h) {
            $rid = (int) $h['sales_return_id'];
            $result[] = [
                'sales_return_id'         => $rid,
                'return_number'           => (string) $h['return_number'],
                'delivery_order_id'       => (int) ($h['delivery_order_id'] ?? 0),
                'do_number'               => (string) ($h['do_number'] ?? ''),
                'sales_order_id'          => (int) ($h['sales_order_id'] ?? 0),
                'so_number'               => (string) ($h['so_number'] ?? ''),
                'customer_id'             => (int) ($h['customer_id'] ?? 0),
                'customer_code'           => (string) ($h['customer_code'] ?? ''),
                'customer_name'           => (string) ($h['customer_name'] ?? ''),
                'status'                  => (string) $h['status'],
                'do_received_at_snapshot' => \App\Libraries\AppClock::toIsoWib($h['do_received_at_snapshot'] ?? null) ?? '',
                'submitted_at'            => \App\Libraries\AppClock::toIsoWib($h['submitted_at'] ?? null) ?? '',
                'claim_notes'             => $h['claim_notes'],
                'ir_evidence_id'          => $h['ir_evidence_id'] !== null ? (int) $h['ir_evidence_id'] : null,
                'qc_verification_notes'   => $h['qc_verification_notes'],
                'qc_verified_by'          => $h['qc_verified_by'] !== null ? (int) $h['qc_verified_by'] : null,
                'qc_verified_at'          => \App\Libraries\AppClock::toIsoWib($h['qc_verified_at'] ?? null),
                'approved_by'             => $h['approved_by'] !== null ? (int) $h['approved_by'] : null,
                'approved_at'             => \App\Libraries\AppClock::toIsoWib($h['approved_at'] ?? null),
                'created_by'              => $h['created_by'] !== null ? (int) $h['created_by'] : null,
                'created_at'              => \App\Libraries\AppClock::toIsoWib($h['created_at'] ?? null) ?? '',
                'items'                   => $itemsByRet[$rid] ?? [],
            ];
        }

        return $result;
    }

    /**
     * Mengambil detail satu dokumen Retur Penjualan berdasarkan ID.
     *
     * @return array<string, mixed>
     */
    public function getById(int $retId): array
    {
        $rows = $this->listByStatus(['sales_return_id' => $retId]);
        if ($rows !== []) {
            return $rows[0];
        }

        throw DomainValidationException::notFound('Dokumen Retur Penjualan tidak ditemukan.');
    }
}
