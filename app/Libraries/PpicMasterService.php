<?php

namespace App\Libraries;

use Config\Database;
use InvalidArgumentException;
use Throwable;

class PpicMasterService
{
    public const LEVEL_NAMES = [
        1 => 'Penggorengan',
        2 => 'Pembumbuan',
        3 => 'Pengemasan',
        4 => 'Inspeksi Mutu',
    ];

    private $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    public static function boolValue(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
    }

    public function standardCostItems(bool $activeOnly = true): array
    {
        $builder = $this->db->table('items')
            ->select('items.*, units.code AS unit_code, units.name AS unit_name')
            ->join('units', 'units.id = items.unit_id')
            ->whereIn('items.item_type', ['RM', 'JASA', 'QC_CONSUMABLE']);
        if ($activeOnly) {
            $builder->where('items.is_active', true);
        }

        return $builder->orderBy('items.item_type')->orderBy('items.code')->get()->getResultArray();
    }

    public function listStandardCosts(array $filters, int $page = 1, int $perPage = 10, bool $all = false): array
    {
        $apply = function ($builder) use ($filters) {
            $builder->join('items', 'items.id = item_standard_costs.item_id')
                ->join('units', 'units.id = items.unit_id')
                ->whereIn('items.item_type', ['RM', 'JASA', 'QC_CONSUMABLE']);
            if (! empty($filters['q'])) {
                $builder->groupStart()
                    ->like('items.code', $filters['q'])
                    ->orLike('items.name', $filters['q'])
                    ->groupEnd();
            }
            if (! empty($filters['item_type'])) {
                $builder->where('items.item_type', $filters['item_type']);
            }
            if (($filters['status'] ?? '') === 'active') {
                $builder->where('item_standard_costs.is_active', true);
            } elseif (($filters['status'] ?? '') === 'inactive') {
                $builder->where('item_standard_costs.is_active', false);
            }
            if (! empty($filters['date_from'])) {
                $builder->where('item_standard_costs.effective_date >=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $builder->where('item_standard_costs.effective_date <=', $filters['date_to']);
            }
            return $builder;
        };

        $total = $apply($this->db->table('item_standard_costs'))->countAllResults();
        $builder = $apply($this->db->table('item_standard_costs'))
            ->select('item_standard_costs.*, items.code AS item_code, items.name AS item_name, items.item_type, items.is_active AS item_is_active, units.code AS unit_code, units.name AS unit_name')
            ->orderBy('item_standard_costs.effective_date', 'DESC')
            ->orderBy('item_standard_costs.id', 'DESC');
        if (! $all) {
            $builder->limit($perPage, max(0, ($page - 1) * $perPage));
        }
        $rows = array_map(fn (array $row): array => $this->normalizeStandardCost($row), $builder->get()->getResultArray());

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => max(1, (int) ceil($total / max(1, $perPage)))];
    }

    public function standardCostDetail(int $id): ?array
    {
        $row = $this->db->table('item_standard_costs')
            ->select('item_standard_costs.*, items.code AS item_code, items.name AS item_name, items.item_type, items.is_active AS item_is_active, units.code AS unit_code, units.name AS unit_name')
            ->join('items', 'items.id = item_standard_costs.item_id')
            ->join('units', 'units.id = items.unit_id')
            ->where('item_standard_costs.id', $id)->get()->getRowArray();
        if ($row === null) {
            return null;
        }
        $row = $this->normalizeStandardCost($row);
        $row['history'] = $this->itemCostHistory((int) $row['item_id']);
        return $row;
    }

    public function itemCostHistory(int $itemId): array
    {
        $rows = $this->db->table('item_standard_costs')
            ->select('item_standard_costs.*, items.code AS item_code, items.name AS item_name, items.item_type, units.code AS unit_code')
            ->join('items', 'items.id = item_standard_costs.item_id')
            ->join('units', 'units.id = items.unit_id')
            ->where('item_standard_costs.item_id', $itemId)
            ->orderBy('item_standard_costs.effective_date', 'DESC')
            ->orderBy('item_standard_costs.id', 'DESC')
            ->get()->getResultArray();
        return array_map(fn (array $row): array => $this->normalizeStandardCost($row), $rows);
    }

    public function createStandardCost(array $input, array $actor, string $source = 'web'): array
    {
        [$data, $errors] = $this->validateStandardCost($input, null);
        if ($errors !== []) {
            throw new InvalidArgumentException(json_encode($errors));
        }
        $this->db->transStart();
        if ($data['is_active']) {
            $this->db->table('item_standard_costs')->where('item_id', $data['item_id'])->where('is_active', true)
                ->update(['is_active' => false, 'updated_by' => $actor['id'], 'updated_at' => date('Y-m-d H:i:sP')]);
        }
        $this->db->table('item_standard_costs')->insert($data + [
            'created_by' => $actor['id'], 'updated_by' => null,
            'created_at' => date('Y-m-d H:i:sP'), 'updated_at' => date('Y-m-d H:i:sP'),
        ]);
        $id = (int) $this->db->insertID();
        $this->db->transComplete();
        if (! $this->db->transStatus()) {
            throw new InvalidArgumentException(json_encode(['Harga standar gagal disimpan.']));
        }
        $detail = $this->standardCostDetail($id);
        $this->log('CREATE_STANDARD_COST', 'item_standard_costs', $id, $detail['item_code'] . ' - ' . $detail['item_name'], null, $detail, $actor, $source);
        return $detail;
    }

    public function updateStandardCost(int $id, array $input, array $actor, string $source = 'web'): array
    {
        $old = $this->standardCostDetail($id);
        if ($old === null) {
            throw new InvalidArgumentException(json_encode(['Harga standar tidak ditemukan.']));
        }
        [$data, $errors] = $this->validateStandardCost($input, $old);
        if ($errors !== []) {
            throw new InvalidArgumentException(json_encode($errors));
        }
        $this->db->transStart();
        if ($data['is_active']) {
            $this->db->table('item_standard_costs')->where('item_id', $data['item_id'])->where('id !=', $id)->where('is_active', true)
                ->update(['is_active' => false, 'updated_by' => $actor['id'], 'updated_at' => date('Y-m-d H:i:sP')]);
        }
        $this->db->table('item_standard_costs')->where('id', $id)->update($data + [
            'updated_by' => $actor['id'], 'updated_at' => date('Y-m-d H:i:sP'),
        ]);
        $this->db->transComplete();
        if (! $this->db->transStatus()) {
            throw new InvalidArgumentException(json_encode(['Harga standar gagal diubah.']));
        }
        $detail = $this->standardCostDetail($id);
        $this->log('UPDATE_STANDARD_COST', 'item_standard_costs', $id, $detail['item_code'] . ' - ' . $detail['item_name'], $old, $detail, $actor, $source);
        return $detail;
    }

    private function validateStandardCost(array $input, ?array $old): array
    {
        $errors = [];
        $itemId = (int) ($input['item_id'] ?? ($old['item_id'] ?? 0));
        $item = $itemId > 0 ? $this->db->table('items')->where('id', $itemId)->get()->getRowArray() : null;
        if ($item === null || ! in_array($item['item_type'], ['RM', 'JASA', 'QC_CONSUMABLE'], true)) {
            $errors[] = 'Item harus bahan baku, jasa utilitas, atau bahan QC.';
        } elseif (! self::boolValue($item['is_active']) && ($old === null || (int) $old['item_id'] !== $itemId)) {
            $errors[] = 'Item yang dipilih sudah tidak aktif.';
        }
        $costRaw = str_replace([' ', '.'], ['', ''], (string) ($input['standard_cost'] ?? ''));
        $costRaw = str_replace(',', '.', $costRaw);
        if (! is_numeric($costRaw) || (float) $costRaw <= 0) {
            $errors[] = 'Harga standar harus lebih dari nol.';
        }
        $date = (string) ($input['effective_date'] ?? date('Y-m-d'));
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $errors[] = 'Tanggal mulai berlaku tidak valid.';
        }
        $activate = array_key_exists('is_active', $input) ? self::boolValue($input['is_active']) : true;
        if ($date > date('Y-m-d')) {
            $activate = false;
        }
        if ($old !== null && self::boolValue($old['is_active']) && ! $activate && $date <= date('Y-m-d')) {
            $errors[] = 'Harga aktif tidak bisa dinonaktifkan langsung. Tambah harga pengganti agar riwayat tetap jelas.';
        }
        return [[
            'item_id' => $itemId,
            'standard_cost' => number_format((float) $costRaw, 2, '.', ''),
            'effective_date' => $date,
            'is_active' => $activate,
        ], $errors];
    }

    private function normalizeStandardCost(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['item_id'] = (int) $row['item_id'];
        $row['standard_cost'] = (float) $row['standard_cost'];
        $row['is_active'] = self::boolValue($row['is_active']);
        if (array_key_exists('item_is_active', $row)) {
            $row['item_is_active'] = self::boolValue($row['item_is_active']);
        }
        $row['status_label'] = $row['is_active'] ? 'Aktif' : (($row['effective_date'] ?? '') > date('Y-m-d') ? 'Terjadwal' : 'Riwayat');
        return $row;
    }

    public function bomProducts(bool $activeOnly = true): array
    {
        $builder = $this->db->table('items')
            ->select('items.*, units.code AS unit_code')
            ->join('units', 'units.id = items.unit_id')
            ->where('items.item_type', 'FG');
        if ($activeOnly) {
            $builder->where('items.is_active', true);
        }
        return $builder->orderBy('items.code')->get()->getResultArray();
    }

    public function bomComponentItems(): array
    {
        $rows = $this->db->table('items')
            ->select('items.*, units.code AS unit_code, units.name AS unit_name, item_standard_costs.standard_cost AS active_standard_cost')
            ->join('units', 'units.id = items.unit_id')
            ->join('item_standard_costs', 'item_standard_costs.item_id = items.id AND item_standard_costs.is_active IS TRUE', 'left')
            ->where('items.is_active', true)
            ->whereIn('items.item_type', ['RM', 'JASA', 'QC_CONSUMABLE'])
            ->orderBy('items.item_type')->orderBy('items.code')
            ->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['active_standard_cost'] = $row['active_standard_cost'] === null ? null : (float) $row['active_standard_cost'];
        }
        return $rows;
    }

    public function listBom(array $filters, int $page = 1, int $perPage = 10, bool $all = false): array
    {
        $apply = function ($builder) use ($filters) {
            $builder->join('items', 'items.id = bom_headers.item_fg_id');
            if (! empty($filters['q'])) {
                $builder->groupStart()->like('items.code', $filters['q'])->orLike('items.name', $filters['q'])->groupEnd();
            }
            if (($filters['status'] ?? '') === 'active') {
                $builder->where('bom_headers.is_active', true);
            } elseif (($filters['status'] ?? '') === 'inactive') {
                $builder->where('bom_headers.is_active', false);
            }
            if (! empty($filters['version'])) {
                $builder->where('bom_headers.version', (int) $filters['version']);
            }
            return $builder;
        };
        $total = $apply($this->db->table('bom_headers'))->countAllResults();
        $builder = $apply($this->db->table('bom_headers'))
            ->select('bom_headers.*, items.code AS item_code, items.name AS item_name, items.is_active AS item_is_active')
            ->orderBy('items.code')->orderBy('bom_headers.version', 'DESC');
        if (! $all) {
            $builder->limit($perPage, max(0, ($page - 1) * $perPage));
        }
        $rows = $builder->get()->getResultArray();
        foreach ($rows as &$row) {
            $row = $this->normalizeBomHeader($row);
            $detail = $this->bomDetail((int) $row['id']);
            $row['estimated_hpp_per_unit'] = $detail['estimated_hpp_per_unit'] ?? 0;
            $row['level_count'] = count($detail['levels'] ?? []);
            $row['item_count'] = array_sum(array_map(static fn (array $level): int => count($level['items']), $detail['levels'] ?? []));
        }
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => max(1, (int) ceil($total / max(1, $perPage)))];
    }

    public function bomDetail(int $id, float $qty = 1): ?array
    {
        $header = $this->db->table('bom_headers')
            ->select('bom_headers.*, items.code AS item_code, items.name AS item_name, items.is_active AS item_is_active, units.code AS unit_code')
            ->join('items', 'items.id = bom_headers.item_fg_id')
            ->join('units', 'units.id = items.unit_id')
            ->where('bom_headers.id', $id)->get()->getRowArray();
        if ($header === null) {
            return null;
        }
        $header = $this->normalizeBomHeader($header);
        $levels = $this->db->table('bom_levels')->where('bom_header_id', $id)->orderBy('level_no')->get()->getResultArray();
        $total = 0.0;
        $requirements = [];
        foreach ($levels as &$level) {
            $level['id'] = (int) $level['id'];
            $level['level_no'] = (int) $level['level_no'];
            $level['overhead_utility_rate'] = (float) $level['overhead_utility_rate'];
            $items = $this->db->table('bom_items')
                ->select('bom_items.*, items.code AS item_code, items.name AS item_name, items.item_type, items.is_active AS item_is_active, units.code AS unit_code, units.name AS unit_name, item_standard_costs.id AS standard_cost_id, item_standard_costs.standard_cost AS active_standard_cost, item_standard_costs.effective_date AS standard_cost_effective_date')
                ->join('items', 'items.id = bom_items.item_id')
                ->join('units', 'units.id = items.unit_id')
                ->join('item_standard_costs', 'item_standard_costs.item_id = items.id AND item_standard_costs.is_active IS TRUE', 'left')
                ->where('bom_items.bom_level_id', $level['id'])
                ->orderBy('items.item_type')->orderBy('items.code')
                ->get()->getResultArray();
            $levelTotal = 0.0;
            foreach ($items as &$item) {
                $item['id'] = (int) $item['id'];
                $item['item_id'] = (int) $item['item_id'];
                $item['qty_per_unit'] = (float) $item['qty_per_unit'];
                $item['qty_required'] = $item['qty_per_unit'] * $qty;
                $item['active_standard_cost'] = $item['active_standard_cost'] === null ? null : (float) $item['active_standard_cost'];
                $item['subtotal_per_unit'] = $item['active_standard_cost'] === null ? null : $item['qty_per_unit'] * $item['active_standard_cost'];
                $item['subtotal'] = $item['subtotal_per_unit'] === null ? null : $item['subtotal_per_unit'] * $qty;
                $item['needs_spbb'] = $item['item_type'] !== 'JASA';
                $item['spbb_note'] = $item['item_type'] === 'JASA' ? 'Jasa utilitas, tidak memicu SPBB' : ($item['item_type'] === 'QC_CONSUMABLE' ? 'Kebutuhan WO-QC' : 'Bahan fisik dari SPBB');
                if ($item['subtotal_per_unit'] !== null) {
                    $levelTotal += $item['subtotal_per_unit'];
                }
                $key = $item['item_id'];
                if (! isset($requirements[$key])) {
                    $requirements[$key] = [
                        'item_id' => $key, 'item_code' => $item['item_code'], 'item_name' => $item['item_name'],
                        'item_type' => $item['item_type'], 'unit_code' => $item['unit_code'],
                        'qty_per_unit' => 0.0, 'qty_required' => 0.0,
                        'active_standard_cost' => $item['active_standard_cost'], 'subtotal' => 0.0,
                        'needs_spbb' => $item['needs_spbb'],
                    ];
                }
                $requirements[$key]['qty_per_unit'] += $item['qty_per_unit'];
                $requirements[$key]['qty_required'] += $item['qty_required'];
                $requirements[$key]['subtotal'] += (float) ($item['subtotal'] ?? 0);
            }
            $level['items'] = $items;
            $level['estimated_cost_per_unit'] = $levelTotal;
            $level['estimated_cost'] = $levelTotal * $qty;
            $total += $levelTotal;
        }
        $header['levels'] = $levels;
        $header['qty'] = $qty;
        $header['estimated_hpp_per_unit'] = $total;
        $header['estimated_hpp_total'] = $total * $qty;
        $header['requirements'] = array_values($requirements);
        $header['used_by_pro'] = $this->db->table('production_orders')->where('bom_header_id', $id)->countAllResults();
        return $header;
    }

    public function activeBomForProduct(int $itemFgId, float $qty = 1): ?array
    {
        $row = $this->db->table('bom_headers')->select('id')->where('item_fg_id', $itemFgId)->where('is_active', true)->get()->getRowArray();
        return $row === null ? null : $this->bomDetail((int) $row['id'], $qty);
    }

    public function createBom(array $input, array $actor, string $source = 'web'): array
    {
        [$data, $errors] = $this->validateBom($input);
        if ($errors !== []) {
            throw new InvalidArgumentException(json_encode($errors));
        }
        $id = $this->insertBomVersion($data, $actor);
        $detail = $this->bomDetail($id);
        $this->log('CREATE_BOM', 'bom_headers', $id, $detail['item_code'] . ' versi ' . $detail['version'], null, $detail, $actor, $source);
        return $detail;
    }

    public function updateBom(int $id, array $input, array $actor, string $source = 'web'): array
    {
        $old = $this->bomDetail($id);
        if ($old === null) {
            throw new InvalidArgumentException(json_encode(['Master BOM tidak ditemukan.']));
        }
        if (empty($input['item_fg_id'])) {
            $input['item_fg_id'] = $old['item_fg_id'];
        }
        [$data, $errors] = $this->validateBom($input);
        if ($errors !== []) {
            throw new InvalidArgumentException(json_encode($errors));
        }
        $mustVersion = $old['used_by_pro'] > 0 || $old['is_active'] || (int) $data['item_fg_id'] !== (int) $old['item_fg_id'];
        if ($mustVersion) {
            $newId = $this->insertBomVersion($data, $actor, $old);
            $detail = $this->bomDetail($newId);
            $detail['created_new_version'] = true;
            $this->log('UPDATE_BOM_NEW_VERSION', 'bom_headers', $newId, $detail['item_code'] . ' versi ' . $detail['version'], $old, $detail, $actor, $source);
            return $detail;
        }
        $this->db->transStart();
        $this->db->table('bom_headers')->where('id', $id)->update([
            'notes' => $data['notes'], 'is_active' => $data['is_active'],
            'updated_by' => $actor['id'], 'updated_at' => date('Y-m-d H:i:sP'),
        ]);
        if ($data['is_active']) {
            $this->db->table('bom_headers')->where('item_fg_id', $data['item_fg_id'])->where('id !=', $id)->where('is_active', true)
                ->update(['is_active' => false, 'updated_by' => $actor['id'], 'updated_at' => date('Y-m-d H:i:sP')]);
        }
        $this->replaceBomLevels($id, $data['levels']);
        $this->db->transComplete();
        if (! $this->db->transStatus()) {
            throw new InvalidArgumentException(json_encode(['Master BOM gagal diubah.']));
        }
        $detail = $this->bomDetail($id);
        $detail['created_new_version'] = false;
        $this->log('UPDATE_BOM', 'bom_headers', $id, $detail['item_code'] . ' versi ' . $detail['version'], $old, $detail, $actor, $source);
        return $detail;
    }

    public function toggleBom(int $id, bool $active, array $actor, string $source = 'web'): array
    {
        $old = $this->bomDetail($id);
        if ($old === null) {
            throw new InvalidArgumentException(json_encode(['Master BOM tidak ditemukan.']));
        }
        $this->db->transStart();
        if ($active) {
            $this->db->table('bom_headers')->where('item_fg_id', $old['item_fg_id'])->where('id !=', $id)->where('is_active', true)
                ->update(['is_active' => false, 'updated_by' => $actor['id'], 'updated_at' => date('Y-m-d H:i:sP')]);
        }
        $this->db->table('bom_headers')->where('id', $id)->update([
            'is_active' => $active, 'updated_by' => $actor['id'], 'updated_at' => date('Y-m-d H:i:sP'),
        ]);
        $this->db->transComplete();
        $detail = $this->bomDetail($id);
        $this->log($active ? 'ACTIVATE_BOM' : 'DEACTIVATE_BOM', 'bom_headers', $id, $detail['item_code'] . ' versi ' . $detail['version'], $old, $detail, $actor, $source);
        return $detail;
    }

    private function insertBomVersion(array $data, array $actor, ?array $old = null): int
    {
        $this->db->transStart();
        $max = $this->db->table('bom_headers')->selectMax('version')->where('item_fg_id', $data['item_fg_id'])->get()->getRowArray();
        $version = (int) ($max['version'] ?? 0) + 1;
        if ($data['is_active']) {
            $this->db->table('bom_headers')->where('item_fg_id', $data['item_fg_id'])->where('is_active', true)
                ->update(['is_active' => false, 'updated_by' => $actor['id'], 'updated_at' => date('Y-m-d H:i:sP')]);
        }
        $this->db->table('bom_headers')->insert([
            'item_fg_id' => $data['item_fg_id'], 'version' => $version, 'is_active' => $data['is_active'],
            'notes' => $data['notes'], 'created_by' => $actor['id'], 'updated_by' => null,
            'created_at' => date('Y-m-d H:i:sP'), 'updated_at' => date('Y-m-d H:i:sP'),
        ]);
        $id = (int) $this->db->insertID();
        $this->replaceBomLevels($id, $data['levels']);
        $this->db->transComplete();
        if (! $this->db->transStatus()) {
            throw new InvalidArgumentException(json_encode(['Master BOM gagal disimpan.']));
        }
        return $id;
    }

    private function replaceBomLevels(int $bomId, array $levels): void
    {
        $oldLevelIds = array_column($this->db->table('bom_levels')->select('id')->where('bom_header_id', $bomId)->get()->getResultArray(), 'id');
        if ($oldLevelIds !== []) {
            $this->db->table('bom_items')->whereIn('bom_level_id', $oldLevelIds)->delete();
            $this->db->table('bom_levels')->where('bom_header_id', $bomId)->delete();
        }
        foreach ($levels as $levelNo => $level) {
            $this->db->table('bom_levels')->insert([
                'bom_header_id' => $bomId, 'level_no' => $levelNo,
                'level_name' => self::LEVEL_NAMES[$levelNo],
                'overhead_utility_rate' => $levelNo === 4 ? '0.00' : number_format($level['overhead_utility_rate'], 2, '.', ''),
            ]);
            $levelId = (int) $this->db->insertID();
            foreach ($level['items'] as $item) {
                $this->db->table('bom_items')->insert([
                    'bom_level_id' => $levelId, 'item_id' => $item['item_id'],
                    'qty_per_unit' => number_format($item['qty_per_unit'], 4, '.', ''),
                ]);
            }
        }
    }

    private function validateBom(array $input): array
    {
        $errors = [];
        $itemFgId = (int) ($input['item_fg_id'] ?? 0);
        $product = $itemFgId > 0 ? $this->db->table('items')->where('id', $itemFgId)->get()->getRowArray() : null;
        if ($product === null || $product['item_type'] !== 'FG' || ! self::boolValue($product['is_active'])) {
            $errors[] = 'Produk harus barang jadi yang aktif.';
        }
        $notes = trim((string) ($input['notes'] ?? ''));
        if ($notes === '') {
            $notes = 'Takaran bahan fisik sudah dilebihkan sebagai cadangan perbaikan QC. Jasa utilitas masuk HPP dan tidak memicu SPBB.';
        }
        $levelsInput = is_array($input['levels'] ?? null) ? $input['levels'] : [];
        $itemsInput = is_array($input['items'] ?? null) ? $input['items'] : [];
        $levels = [];
        foreach (self::LEVEL_NAMES as $levelNo => $levelName) {
            $overheadRaw = str_replace(',', '.', (string) ($levelsInput[$levelNo]['overhead_utility_rate'] ?? 0));
            if (! is_numeric($overheadRaw) || (float) $overheadRaw < 0) {
                $errors[] = 'Tarif overhead level ' . $levelNo . ' tidak boleh negatif.';
                $overheadRaw = 0;
            }
            if ($levelNo === 4 && (float) $overheadRaw > 0) {
                $errors[] = 'Level WO-QC tidak memakai tarif overhead.';
            }
            $rows = is_array($itemsInput[$levelNo] ?? null) ? $itemsInput[$levelNo] : [];
            $seen = [];
            $cleanRows = [];
            foreach ($rows as $row) {
                if (! is_array($row) || empty($row['item_id'])) {
                    continue;
                }
                $itemId = (int) $row['item_id'];
                $qtyRaw = str_replace(',', '.', (string) ($row['qty_per_unit'] ?? ''));
                if (isset($seen[$itemId])) {
                    $errors[] = 'Item yang sama tidak boleh dobel dalam level ' . $levelNo . '.';
                    continue;
                }
                $seen[$itemId] = true;
                $item = $this->db->table('items')->where('id', $itemId)->get()->getRowArray();
                if ($item === null || ! self::boolValue($item['is_active'])) {
                    $errors[] = 'Item level ' . $levelNo . ' tidak ditemukan atau sudah tidak aktif.';
                    continue;
                }
                if ($levelNo === 4 && $item['item_type'] !== 'QC_CONSUMABLE') {
                    $errors[] = 'Level WO-QC hanya boleh memakai bahan QC.';
                }
                if ($levelNo < 4 && ! in_array($item['item_type'], ['RM', 'JASA'], true)) {
                    $errors[] = 'Level ' . $levelNo . ' hanya boleh memakai bahan baku atau jasa utilitas.';
                }
                if (! is_numeric($qtyRaw) || (float) $qtyRaw <= 0) {
                    $errors[] = 'Takaran item ' . $item['code'] . ' harus lebih dari nol.';
                    continue;
                }
                $cleanRows[] = ['item_id' => $itemId, 'qty_per_unit' => (float) $qtyRaw];
            }
            if ($cleanRows === []) {
                $errors[] = 'Level ' . $levelNo . ' ' . $levelName . ' wajib punya minimal satu item.';
            }
            $levels[$levelNo] = ['overhead_utility_rate' => (float) $overheadRaw, 'items' => $cleanRows];
        }
        return [[
            'item_fg_id' => $itemFgId,
            'notes' => $notes,
            'is_active' => array_key_exists('is_active', $input) ? self::boolValue($input['is_active']) : true,
            'levels' => $levels,
        ], array_values(array_unique($errors))];
    }

    private function normalizeBomHeader(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['item_fg_id'] = (int) $row['item_fg_id'];
        $row['version'] = (int) $row['version'];
        $row['is_active'] = self::boolValue($row['is_active']);
        if (array_key_exists('item_is_active', $row)) {
            $row['item_is_active'] = self::boolValue($row['item_is_active']);
        }
        return $row;
    }

    private function log(string $action, string $entityType, int $entityId, string $label, ?array $old, ?array $new, array $actor, string $source): void
    {
        try {
            $this->db->table('master_log_activities')->insert([
                'event_category' => 'MASTER', 'domain_code' => 'D3', 'action' => $action, 'status' => 'SUCCESS',
                'entity_type' => $entityType, 'entity_id' => $entityId, 'entity_label' => substr($label, 0, 150),
                'document_number' => null, 'parent_spbb_id' => null,
                'old_values' => $old === null ? null : json_encode($old),
                'new_values' => $new === null ? null : json_encode($new),
                'payload' => json_encode(['source' => $source, 'module' => 'ppic_master']),
                'source' => 'app', 'user_id' => $actor['id'] ?? null,
                'actor_username' => $actor['username'] ?? null, 'role_code' => $actor['role_code'] ?? null,
                'ip_address' => $actor['ip'] ?? null, 'user_agent' => substr((string) ($actor['user_agent'] ?? ''), 0, 255),
                'created_at' => date('Y-m-d H:i:sP'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Log activity PPIC gagal: {message}', ['message' => $e->getMessage()]);
        }
    }
}
