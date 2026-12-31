<?php

declare(strict_types=1);

namespace App\Modules\D3\Repositories;

use App\Modules\D3\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * PostgreSQL implementation for Master Harga Standar Item (RM, JASA, dan Perlengkapan QC).
 */
class PgItemStandardCostRepository implements ItemStandardCostRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function transaction(callable $callback): mixed
    {
        $this->db->transBegin();
        try {
            $result = $callback();
            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new \RuntimeException('Transaksi database gagal.');
            }
            $this->db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();
            $msg = $e->getMessage();
            if (
                str_contains($msg, 'uq_item_standard_costs_active')
                || str_contains($msg, 'uq_item_std_cost_active')
                || str_contains($msg, '23505')
            ) {
                throw DomainValidationException::conflict(
                    'VAL-132',
                    'Konfigurasi harga standar aktif untuk item ini gagal diperbarui.'
                );
            }

            throw $e;
        }
    }

    public function findItemById(int $itemId): ?array
    {
        if ($itemId <= 0) {
            return null;
        }

        $row = $this->db->table('items')
            ->select('items.id, items.code, items.name, items.item_type, items.unit_id, items.is_active, units.code AS unit_code, units.name AS unit_name')
            ->join('units', 'units.id = items.unit_id')
            ->where('items.id', $itemId)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return null;
        }

        $row['id']        = (int) $row['id'];
        $row['unit_id']   = (int) $row['unit_id'];
        $row['is_active'] = $this->toBool($row['is_active'] ?? false);

        return $row;
    }

    public function listActiveEligibleItems(): array
    {
        $rows = $this->db->table('items')
            ->select(
                'items.id, items.code, items.name, items.item_type, items.unit_id, items.is_active, '
                . 'units.code AS unit_code, units.name AS unit_name, '
                . 'isc.id AS active_cost_id, isc.standard_cost AS active_standard_cost, isc.effective_date AS active_effective_date'
            )
            ->join('units', 'units.id = items.unit_id')
            ->join('item_standard_costs isc', 'isc.item_id = items.id AND isc.is_active IS TRUE', 'left')
            ->where('items.is_active', true)
            ->whereIn('items.item_type', ['RM', 'JASA', 'QC_CONSUMABLE'])
            ->orderBy("CASE WHEN items.item_type = 'RM' THEN 1 ELSE 2 END", '', false)
            ->orderBy('items.code', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($rows as &$row) {
            $row['id']                   = (int) $row['id'];
            $row['unit_id']              = (int) $row['unit_id'];
            $row['is_active']            = $this->toBool($row['is_active'] ?? false);
            $row['active_cost_id']       = $row['active_cost_id'] !== null ? (int) $row['active_cost_id'] : null;
            $row['active_standard_cost'] = $row['active_standard_cost'] !== null
                ? bcadd((string) $row['active_standard_cost'], '0', 2)
                : null;
        }

        return $rows;
    }

    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = $this->baseSelect()
            ->where('item_standard_costs.id', $id)
            ->whereIn('items.item_type', ['RM', 'JASA', 'QC_CONSUMABLE'])
            ->get()
            ->getRowArray();

        return $row !== null ? $this->normalizeRow($row) : null;
    }

    public function findActiveByItemId(int $itemId): ?array
    {
        if ($itemId <= 0) {
            return null;
        }

        $row = $this->baseSelect()
            ->where('item_standard_costs.item_id', $itemId)
            ->where('item_standard_costs.is_active', true)
            ->whereIn('items.item_type', ['RM', 'JASA', 'QC_CONSUMABLE'])
            ->get()
            ->getRowArray();

        return $row !== null ? $this->normalizeRow($row) : null;
    }

    public function findHistoryByItemId(int $itemId): array
    {
        if ($itemId <= 0) {
            return [];
        }

        $rows = $this->baseSelect()
            ->where('item_standard_costs.item_id', $itemId)
            ->whereIn('items.item_type', ['RM', 'JASA', 'QC_CONSUMABLE'])
            ->orderBy('item_standard_costs.is_active', 'DESC')
            ->orderBy('item_standard_costs.effective_date', 'DESC')
            ->orderBy('item_standard_costs.id', 'DESC')
            ->limit(1000)
            ->get()
            ->getResultArray();

        return array_map(fn (array $row): array => $this->normalizeRow($row), $rows);
    }

    public function search(array $filters = []): array
    {
        $builder = $this->baseSelect()
            ->whereIn('items.item_type', ['RM', 'JASA', 'QC_CONSUMABLE']);

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $builder->groupStart()
                ->like('items.code', $q, 'both', null, true)
                ->orLike('items.name', $q, 'both', null, true)
                ->groupEnd();
        }

        $itemType = strtoupper(trim((string) ($filters['item_type'] ?? '')));
        if (in_array($itemType, ['RM', 'JASA', 'QC_CONSUMABLE'], true)) {
            $builder->where('items.item_type', $itemType);
        }

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status === 'active') {
            $builder->where('item_standard_costs.is_active', true);
        } elseif ($status === 'inactive') {
            $builder->where('item_standard_costs.is_active', false);
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '') {
            $builder->where('item_standard_costs.effective_date >=', $dateFrom);
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '') {
            $builder->where('item_standard_costs.effective_date <=', $dateTo);
        }

        $rows = $builder
            ->orderBy('item_standard_costs.is_active', 'DESC')
            ->orderBy('items.item_type', 'ASC')
            ->orderBy('items.code', 'ASC')
            ->orderBy('item_standard_costs.effective_date', 'DESC')
            ->orderBy('item_standard_costs.id', 'DESC')
            ->limit(1000)
            ->get()
            ->getResultArray();

        return array_map(fn (array $row): array => $this->normalizeRow($row), $rows);
    }

    public function lockItemStandardCostRows(int $itemId): void
    {
        $this->db->query('SELECT id FROM items WHERE id = ? FOR UPDATE', [$itemId]);
        $this->db->query('SELECT id FROM item_standard_costs WHERE item_id = ? FOR UPDATE', [$itemId]);
    }

    public function deactivateActiveByItemId(int $itemId, ?int $exceptId = null, ?int $updatedBy = null): int
    {
        $builder = $this->db->table('item_standard_costs')
            ->where('item_id', $itemId)
            ->where('is_active', true);

        if ($exceptId !== null && $exceptId > 0) {
            $builder->where('id !=', $exceptId);
        }

        $payload = [
            'is_active'  => false,
            'updated_at' => \App\Libraries\AppClock::dbNowWib(),
        ];
        if ($updatedBy !== null && $updatedBy > 0) {
            $payload['updated_by'] = $updatedBy;
        }

        $builder->update($payload);

        return (int) $this->db->affectedRows();
    }

    public function insert(array $data): int
    {
        $now = \App\Libraries\AppClock::dbNowWib();
        $row = [
            'item_id'        => (int) $data['item_id'],
            'standard_cost'  => bcadd((string) $data['standard_cost'], '0', 2),
            'effective_date' => (string) $data['effective_date'],
            'is_active'      => (bool) ($data['is_active'] ?? true),
            'created_by'     => (int) $data['created_by'],
            'updated_by'     => $data['updated_by'] ?? null,
            'created_at'     => $now,
            'updated_at'     => $now,
        ];

        $this->db->table('item_standard_costs')->insert($row);

        return (int) $this->db->insertID();
    }

    public function update(int $id, array $data): bool
    {
        $payload = [
            'updated_at' => \App\Libraries\AppClock::dbNowWib(),
        ];

        foreach (['item_id', 'standard_cost', 'effective_date', 'is_active', 'updated_by'] as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $data[$field];
            }
        }

        if (isset($payload['standard_cost'])) {
            $payload['standard_cost'] = bcadd((string) $payload['standard_cost'], '0', 2);
        }

        return $this->db->table('item_standard_costs')
            ->where('id', $id)
            ->update($payload);
    }

    public function isReferencedInSnapshots(int $id): bool
    {
        return $this->db->table('wo_bom_snapshots')
            ->where('item_standard_cost_id', $id)
            ->countAllResults() > 0;
    }

    private function baseSelect()
    {
        return $this->db->table('item_standard_costs')
            ->select(
                'item_standard_costs.*, '
                . 'items.code AS item_code, items.name AS item_name, items.item_type, items.is_active AS item_is_active, '
                . 'units.id AS unit_id, units.code AS unit_code, units.name AS unit_name, '
                . 'creator.full_name AS created_by_name, updater.full_name AS updated_by_name'
            )
            ->join('items', 'items.id = item_standard_costs.item_id')
            ->join('units', 'units.id = items.unit_id')
            ->join('users creator', 'creator.id = item_standard_costs.created_by', 'left')
            ->join('users updater', 'updater.id = item_standard_costs.updated_by', 'left');
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        $row['id']             = (int) $row['id'];
        $row['item_id']        = (int) $row['item_id'];
        $row['unit_id']        = isset($row['unit_id']) ? (int) $row['unit_id'] : 0;
        $row['standard_cost']  = bcadd((string) $row['standard_cost'], '0', 2);
        $row['is_active']      = $this->toBool($row['is_active'] ?? false);
        $row['item_is_active'] = $this->toBool($row['item_is_active'] ?? true);
        $row['created_by']     = isset($row['created_by']) ? (int) $row['created_by'] : 0;
        $row['updated_by']     = isset($row['updated_by']) && $row['updated_by'] !== null ? (int) $row['updated_by'] : null;
        $row['status_label']   = $row['is_active'] ? 'Aktif' : 'Riwayat';

        $updatedByName = trim((string) ($row['updated_by_name'] ?? ''));
        $createdByName = trim((string) ($row['created_by_name'] ?? ''));
        $row['actor_name'] = $updatedByName !== '' ? $updatedByName : ($createdByName !== '' ? $createdByName : '-');

        return $row;
    }

    private function toBool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
    }
}
