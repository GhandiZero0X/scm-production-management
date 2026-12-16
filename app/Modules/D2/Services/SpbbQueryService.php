<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\SpbbQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * API-11: Lists SPBB documents and their items by pro_id, wo_id, spbb_type, and status.
 */
class SpbbQueryService implements SpbbQueryServiceInterface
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
    public function listByWorkOrder(array $filter = []): array
    {
        $where  = [];
        $params = [];

        if (! empty($filter['pro_id'])) {
            $where[]  = 'pro_id = ?';
            $params[] = (int) $filter['pro_id'];
        }
        if (! empty($filter['wo_id'])) {
            $where[]  = 'wo_id = ?';
            $params[] = (int) $filter['wo_id'];
        }
        if (! empty($filter['spbb_type'])) {
            $type = strtoupper(trim((string) $filter['spbb_type']));
            if (! in_array($type, ['AWAL', 'LANJUTAN', 'WO_QC'], true)) {
                throw DomainValidationException::badRequest('VAL-002', 'Filter spbb_type tidak valid.');
            }
            $where[]  = 'spbb_type = ?';
            $params[] = $type;
        }
        if (! empty($filter['status'])) {
            $status = trim((string) $filter['status']);
            if (! in_array($status, ['Requested', 'Posted'], true)) {
                throw DomainValidationException::badRequest('VAL-002', 'Filter status SPBB tidak valid.');
            }
            $where[]  = 'status = ?';
            $params[] = $status;
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $docs = $this->db->query(
            "SELECT id, spbb_number, spbb_type, pro_id, wo_id, parent_spbb_id, status, request_notes, posted_at FROM spbb_documents {$whereSql} ORDER BY id ASC",
            $params
        )->getResultArray();

        if ($docs === []) {
            return [];
        }

        $docIds       = array_map(static fn (array $d): int => (int) $d['id'], $docs);
        $placeholders = implode(',', array_fill(0, count($docIds), '?'));
        $items        = $this->db->query(
            "SELECT spbb_id, item_id, batch_id, source_location_id, dest_location_id, qty_requested, qty_issued, standard_cost_snapshot FROM spbb_items WHERE spbb_id IN ({$placeholders}) ORDER BY id ASC",
            $docIds
        )->getResultArray();

        $itemsBySpbb = [];
        foreach ($items as $item) {
            $spbbId                 = (int) $item['spbb_id'];
            $itemsBySpbb[$spbbId][] = [
                'item_id'                => (int) $item['item_id'],
                'batch_id'               => $item['batch_id'] !== null ? (int) $item['batch_id'] : null,
                'source_location_id'     => $item['source_location_id'] !== null ? (int) $item['source_location_id'] : null,
                'dest_location_id'       => $item['dest_location_id'] !== null ? (int) $item['dest_location_id'] : null,
                'qty_requested'          => bcadd((string) $item['qty_requested'], '0', 4),
                'qty_issued'             => bcadd((string) $item['qty_issued'], '0', 4),
                'standard_cost_snapshot' => bcadd((string) $item['standard_cost_snapshot'], '0', 2),
            ];
        }

        return array_map(function (array $doc) use ($itemsBySpbb): array {
            $id = (int) $doc['id'];

            return [
                'spbb_id'        => $id,
                'spbb_number'    => (string) $doc['spbb_number'],
                'spbb_type'      => (string) $doc['spbb_type'],
                'pro_id'         => (int) $doc['pro_id'],
                'wo_id'          => (int) $doc['wo_id'],
                'parent_spbb_id' => $doc['parent_spbb_id'] !== null ? (int) $doc['parent_spbb_id'] : null,
                'status'         => (string) $doc['status'],
                'request_notes'  => $doc['request_notes'],
                'posted_at'      => $this->formatIsoWib($doc['posted_at'] !== null ? (string) $doc['posted_at'] : null),
                'items'          => $itemsBySpbb[$id] ?? [],
            ];
        }, $docs);
    }

    private function formatIsoWib(?string $timestamp): ?string
    {
        if ($timestamp === null || trim($timestamp) === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($timestamp, new DateTimeZone('Asia/Jakarta')))
                ->setTimezone(new DateTimeZone('Asia/Jakarta'))
                ->format(DateTimeInterface::ATOM);
        } catch (\Throwable) {
            return $timestamp;
        }
    }
}
