<?php

declare(strict_types=1);

namespace App\Services\Bridge\D3;

use App\Contracts\D3\ProResultQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Bridge adapter for API-26 (GET /api/v1/production/pro-results).
 */
class BridgeProResultQueryService implements ProResultQueryServiceInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listPendingQc(array $filter = []): array
    {
        $status = trim((string) ($filter['status'] ?? 'Pending QC'));
        $limit  = min(100, max(1, (int) ($filter['limit'] ?? 50)));

        $rows = $this->db->query(
            'SELECT pr.id, pr.pro_id, po.pro_number, po.pro_type, po.item_fg_id,
                    i.code AS item_code, i.name AS item_name, u.code AS unit_base,
                    pr.qty_produced, pr.status, pr.total_hpp_snapshot, pr.hpp_per_unit_snapshot, pr.created_at
             FROM pro_results pr
             INNER JOIN production_orders po ON po.id = pr.pro_id
             INNER JOIN items i ON i.id = po.item_fg_id
             INNER JOIN units u ON u.id = i.unit_id
             WHERE pr.status = ?
             ORDER BY pr.id DESC
             LIMIT ?',
            [$status, $limit]
        )->getResultArray();

        return array_map(fn (array $row): array => $this->normalizeRow($row), $rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function getById(int $proResultId): array
    {
        $row = $this->db->query(
            'SELECT pr.id, pr.pro_id, po.pro_number, po.pro_type, po.item_fg_id,
                    i.code AS item_code, i.name AS item_name, u.code AS unit_base,
                    pr.qty_produced, pr.status, pr.total_hpp_snapshot, pr.hpp_per_unit_snapshot, pr.created_at
             FROM pro_results pr
             INNER JOIN production_orders po ON po.id = pr.pro_id
             INNER JOIN items i ON i.id = po.item_fg_id
             INNER JOIN units u ON u.id = i.unit_id
             WHERE pr.id = ?
             LIMIT 1',
            [$proResultId]
        )->getRowArray();

        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'Hasil PRO tidak ditemukan.');
        }

        return $this->normalizeRow($row);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        $id = (int) $row['id'];

        return [
            'pro_result_id'         => $id,
            'id'                    => $id,
            'pro_id'                => (int) $row['pro_id'],
            'pro_number'            => (string) $row['pro_number'],
            'pro_type'              => (string) ($row['pro_type'] ?? 'REGULER'),
            'item_fg_id'            => (int) $row['item_fg_id'],
            'item_code'             => (string) $row['item_code'],
            'item_name'             => (string) $row['item_name'],
            'unit_base'             => (string) $row['unit_base'],
            'qty_produced'          => bcadd((string) $row['qty_produced'], '0', 4),
            'status'                => (string) $row['status'],
            'total_hpp_snapshot'    => bcadd((string) $row['total_hpp_snapshot'], '0', 2),
            'hpp_per_unit_snapshot' => bcadd((string) $row['hpp_per_unit_snapshot'], '0', 2),
            'created_at'            => $this->formatIsoWib((string) $row['created_at']),
        ];
    }

    private function formatIsoWib(string $timestamp): string
    {
        try {
            return (new DateTimeImmutable($timestamp, new DateTimeZone('Asia/Jakarta')))
                ->setTimezone(new DateTimeZone('Asia/Jakarta'))
                ->format(DateTimeInterface::ATOM);
        } catch (\Throwable) {
            return $timestamp;
        }
    }
}
