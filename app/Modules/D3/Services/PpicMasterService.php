<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\HppEstimateServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\PgPpicMasterRepository;
use App\Modules\D3\Repositories\PpicMasterRepositoryInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use DateTimeImmutable;
use Throwable;

class PpicMasterService implements HppEstimateServiceInterface
{
    public const LEVEL_NAMES = [
        1 => 'Penggorengan',
        2 => 'Pembumbuan',
        3 => 'Pengemasan',
        4 => 'Inspeksi Mutu',
    ];

    private BaseConnection $db;
    private PpicMasterRepositoryInterface $repository;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotencyGuard;

    public function __construct(
        ?PpicMasterRepositoryInterface $repository = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotencyGuard = null
    ) {
        $this->repository       = $repository ?? new PgPpicMasterRepository();
        $this->db               = $this->repository->connection();
        $this->auditLog         = $auditLog ?? Services::auditLog();
        $this->idempotencyGuard = $idempotencyGuard ?? Services::idempotencyGuard();
    }

    public static function decimal(mixed $value, int $scale): string
    {
        $normalized = str_replace(',', '.', trim((string) $value));
        if (! is_numeric($normalized)) {
            return bcadd('0', '0', $scale);
        }
        return bcadd($normalized, '0', $scale);
    }

    /** @return array{qty_required: string, subtotal_per_unit: string, subtotal: string} */
    public static function calculateLine(string $qtyPerUnit, string $standardCost, string $qtyTarget): array
    {
        $qtyPerUnit = self::decimal($qtyPerUnit, 4);
        $standardCost = self::decimal($standardCost, 2);
        $qtyTarget = self::decimal($qtyTarget, 4);
        $subtotalPerUnit = bcmul($qtyPerUnit, $standardCost, 2);
        $qtyRequired = bcmul($qtyPerUnit, $qtyTarget, 4);
        return [
            'qty_required' => $qtyRequired,
            'subtotal_per_unit' => $subtotalPerUnit,
            'subtotal' => bcmul($qtyRequired, $standardCost, 2),
        ];
    }

    /** @return array<string, mixed> */
    public function getLatestUnitHpp(int $itemFgId): array
    {
        if ($itemFgId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'item_fg_id tidak valid.', ['item_fg_id' => ['item_fg_id tidak valid.']]);
        }

        $detail = $this->activeBomForProduct($itemFgId, '1.0000');
        if ($detail === null || ! self::boolValue($detail['is_active'] ?? false)
            || (($detail['status'] ?? 'ACTIVE') !== '' && ($detail['status'] ?? 'ACTIVE') !== 'ACTIVE')) {
            throw DomainValidationException::notFound('VAL-056', 'BOM aktif produk tidak ditemukan.');
        }

        $materialRecipe = '0.00';
        $materialReserve = '0.00';
        foreach (($detail['requirements'] ?? []) as $requirement) {
            if (($requirement['item_type'] ?? '') === 'JASA') {
                continue;
            }
            $standardCost = $requirement['active_standard_cost'] ?? null;
            if ($standardCost === null) {
                throw DomainValidationException::unprocessable('VAL-032b', 'Komponen BOM belum memiliki harga standar aktif.');
            }
            $materialRecipe = bcadd($materialRecipe, bcmul(self::decimal($requirement['qty_per_unit'] ?? '0', 4), self::decimal($standardCost, 2), 2), 2);
            $materialReserve = bcadd($materialReserve, bcmul(self::decimal($requirement['qty_reserve_per_unit'] ?? '0', 4), self::decimal($standardCost, 2), 2), 2);
        }
        foreach (($detail['levels'] ?? []) as $level) {
            foreach (($level['items'] ?? []) as $item) {
                if (($item['active_standard_cost'] ?? null) === null) {
                    throw DomainValidationException::unprocessable('VAL-032b', 'Komponen BOM belum memiliki harga standar aktif.');
                }
            }
        }

        $material = bcadd($materialRecipe, $materialReserve, 2);
        $estimated = self::decimal($detail['estimated_hpp_per_unit'] ?? '0', 2);
        $estimatedRecipe = self::decimal($detail['estimated_hpp_recipe_per_unit'] ?? $estimated, 2);
        $overhead = bcsub($estimated, $material, 2);
        if (bccomp($overhead, '0.00', 2) < 0) {
            $overhead = '0.00';
        }
        $netWeight = self::decimal($detail['net_weight_grams'] ?? '0', 2);
        if (bccomp($netWeight, '0.00', 2) <= 0) {
            $netWeight = '100.00';
        }

        return [
            'item_fg_id' => (int) $detail['item_fg_id'],
            'item_code' => $detail['item_code'],
            'item_name' => $detail['item_name'],
            'bom_id' => (int) $detail['id'],
            'bom_header_id' => (int) $detail['id'],
            'bom_version' => (int) $detail['version'],
            'bom_status' => (string) (($detail['status'] ?? '') !== '' ? $detail['status'] : 'ACTIVE'),
            'is_active' => true,
            'net_weight_grams' => $netWeight,
            'unit_base' => (string) ($detail['unit_code'] ?? 'PCS'),
            'hpp_material_recipe_unit' => $materialRecipe,
            'hpp_material_reserve_unit' => $materialReserve,
            'hpp_material_unit' => $material,
            'hpp_overhead_jasa_unit' => $overhead,
            'estimated_hpp_recipe_per_unit' => $estimatedRecipe,
            'estimated_hpp_per_unit' => $estimated,
            'calculated_at' => \App\Libraries\AppClock::isoNowWib(),
            'requirements' => $detail['requirements'],
        ];
    }

    private function validationException(array $errors): DomainValidationException
    {
        return DomainValidationException::unprocessable('VAL-002', 'Data tidak valid.', ['validation' => array_values($errors)]);
    }

    private function notFoundException(string $message): DomainValidationException
    {
        return DomainValidationException::notFound('VAL-004', $message);
    }

    private function guardIdempotency(string $action, string $source, ?string $key): ?string
    {
        if ($source !== 'api') {
            return null;
        }
        $normalized = $this->idempotencyGuard->requireKey($key);
        $this->idempotencyGuard->assertUniqueInAuditLog('D3', $action, $normalized);
        return $normalized;
    }

    /**
     * Terima format desimal biasa (15000.50) dan format Indonesia (15.000,50).
     * Titik tanpa koma selalu dianggap titik desimal, bukan pemisah ribuan,
     * karena form dan API mengirim angka desimal biasa.
     */
    public static function parseMoney(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return self::decimal((string) $value, 2);
        }
        $raw = str_replace(' ', '', trim((string) $value));
        if ($raw === '') {
            return null;
        }
        if (str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        }
        if (! is_numeric($raw)) {
            return null;
        }
        return self::decimal($raw, 2);
    }

    private static function today(): string
    {
        return \App\Libraries\AppClock::todayWib();
    }

    private function requireActor(array $actor): int
    {
        $actorId = (int) ($actor['id'] ?? 0);
        if ($actorId <= 0) {
            throw $this->validationException(['Pengguna tidak valid.']);
        }
        return $actorId;
    }

    public static function boolValue(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
    }

    /** Status eksplisit BOM. Nilai kosong lama diturunkan dari is_active. */
    public static function bomStatusOf(array $row): string
    {
        $status = strtoupper(trim((string) ($row['status'] ?? '')));
        if (in_array($status, ['ACTIVE', 'INACTIVE', 'WAITING_QC'], true)) {
            return $status;
        }
        return self::boolValue($row['is_active'] ?? false) ? 'ACTIVE' : 'WAITING_QC';
    }

    public static function bomStatusLabel(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'ACTIVE' => 'Default Aktif',
            'WAITING_QC' => 'Menunggu QC',
            default => 'Nonaktif',
        };
    }

    /**
     * Syarat versi BOM layak dipakai: produk aktif, Level 1 sampai 4 punya
     * komponen, komponen aktif, dan semua komponen punya harga standar aktif.
     *
     * @param array<string, mixed> $detail hasil bomDetail()
     * @return list<string>
     */
    public static function bomEligibilityErrors(array $detail): array
    {
        $errors = [];
        if (array_key_exists('item_is_active', $detail) && ! self::boolValue($detail['item_is_active'])) {
            $errors[] = 'Produk BOM sudah tidak aktif.';
        }
        $levelMap = [];
        foreach (($detail['levels'] ?? []) as $level) {
            $levelMap[(int) ($level['level_no'] ?? 0)] = $level;
        }
        foreach ([1, 2, 3, 4] as $levelNo) {
            if (($levelMap[$levelNo]['items'] ?? []) === []) {
                $errors[] = 'Master BOM belum memiliki komponen untuk Level ' . $levelNo . '.';
            }
        }
        foreach (($detail['levels'] ?? []) as $level) {
            foreach (($level['items'] ?? []) as $item) {
                if (array_key_exists('item_is_active', $item) && ! self::boolValue($item['item_is_active'])) {
                    $errors[] = 'Komponen BOM ' . ($item['item_code'] ?? '') . ' sudah tidak aktif.';
                }
                if (($item['active_standard_cost'] ?? null) === null) {
                    $errors[] = 'Komponen BOM ' . ($item['item_code'] ?? '') . ' belum memiliki harga standar aktif.';
                }
            }
        }
        return array_values(array_unique($errors));
    }

    /** Versi yang ada untuk dropdown filter daftar Master BOM. @return list<int> */
    public function bomVersions(): array
    {
        $rows = $this->db->table('bom_headers')->select('version')->distinct()
            ->orderBy('version', 'ASC')->get()->getResultArray();
        return array_map(static fn (array $row): int => (int) $row['version'], $rows);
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
            foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
                $date = trim((string) ($filters[$key] ?? ''));
                $parsed = $date !== '' ? DateTimeImmutable::createFromFormat('Y-m-d', $date) : false;
                if ($parsed !== false && $parsed->format('Y-m-d') === $date) {
                    $builder->where('item_standard_costs.effective_date ' . $operator, $date);
                }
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

    public function createStandardCost(array $input, array $actor, string $source = 'web', ?string $idempotencyKey = null): array
    {
        $this->requireActor($actor);
        $idempotencyKey = $this->guardIdempotency('CREATE_STANDARD_COST', $source, $idempotencyKey);
        [$data, $errors] = $this->validateStandardCost($input, null);
        if ($errors !== []) {
            throw $this->validationException($errors);
        }
        $this->db->transBegin();
        try {
            $this->repository->lockStandardCostsForItem((int) $data['item_id']);
            if ($data['is_active']) {
                $this->db->table('item_standard_costs')->where('item_id', $data['item_id'])->where('is_active', true)
                    ->update(['is_active' => false, 'updated_by' => $actor['id'], 'updated_at' => \App\Libraries\AppClock::dbNowWib()]);
            }
            $this->db->table('item_standard_costs')->insert($data + [
                'created_by' => $actor['id'], 'updated_by' => null,
                'created_at' => \App\Libraries\AppClock::dbNowWib(), 'updated_at' => \App\Libraries\AppClock::dbNowWib(),
            ]);
            $id = (int) $this->db->insertID();
            $detail = $this->standardCostDetail($id);
            $this->log('CREATE_STANDARD_COST', 'item_standard_costs', $id, $detail['item_code'] . ' - ' . $detail['item_name'], null, $detail, $actor, $source, $idempotencyKey);
            $this->db->transCommit();
            return $detail;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function updateStandardCost(int $id, array $input, array $actor, string $source = 'web', ?string $idempotencyKey = null): array
    {
        $this->requireActor($actor);
        $idempotencyKey = $this->guardIdempotency('UPDATE_STANDARD_COST', $source, $idempotencyKey);
        $old = $this->standardCostDetail($id);
        if ($old === null) {
            throw $this->notFoundException('Harga standar tidak ditemukan.');
        }
        [$data, $errors] = $this->validateStandardCost($input, $old);
        if ($errors !== []) {
            throw $this->validationException($errors);
        }
        $this->db->transBegin();
        try {
            $this->repository->lockStandardCost($id);
            $this->repository->lockStandardCostsForItem((int) $data['item_id']);
            if ($data['is_active']) {
                $this->db->table('item_standard_costs')->where('item_id', $data['item_id'])->where('id !=', $id)->where('is_active', true)
                    ->update(['is_active' => false, 'updated_by' => $actor['id'], 'updated_at' => \App\Libraries\AppClock::dbNowWib()]);
            }
            $this->db->table('item_standard_costs')->where('id', $id)->update($data + [
                'updated_by' => $actor['id'], 'updated_at' => \App\Libraries\AppClock::dbNowWib(),
            ]);
            $detail = $this->standardCostDetail($id);
            $this->log('UPDATE_STANDARD_COST', 'item_standard_costs', $id, $detail['item_code'] . ' - ' . $detail['item_name'], $old, $detail, $actor, $source, $idempotencyKey);
            $this->db->transCommit();
            return $detail;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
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
        $costRaw = array_key_exists('standard_cost', $input)
            ? self::parseMoney($input['standard_cost'])
            : ($old['standard_cost'] ?? null);
        if ($costRaw === null || bccomp($costRaw, '0', 2) <= 0) {
            $errors[] = 'Harga standar harus lebih dari nol.';
            $costRaw = '0.00';
        }
        $date = (string) ($input['effective_date'] ?? ($old['effective_date'] ?? self::today()));
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $errors[] = 'Tanggal mulai berlaku tidak valid.';
        }
        $activate = array_key_exists('is_active', $input)
            ? self::boolValue($input['is_active'])
            : ($old !== null ? self::boolValue($old['is_active']) : true);
        if ($date > self::today()) {
            $activate = false;
        }
        if ($old !== null && self::boolValue($old['is_active']) && ! $activate && $date <= self::today()) {
            $errors[] = 'Harga aktif tidak bisa dinonaktifkan langsung. Tambah harga pengganti agar riwayat tetap jelas.';
        }
        return [[
            'item_id' => $itemId,
            'standard_cost' => self::decimal($costRaw, 2),
            'effective_date' => $date,
            'is_active' => $activate,
        ], $errors];
    }

    private function normalizeStandardCost(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['item_id'] = (int) $row['item_id'];
        $row['standard_cost'] = self::decimal($row['standard_cost'], 2);
        $row['is_active'] = self::boolValue($row['is_active']);
        if (array_key_exists('item_is_active', $row)) {
            $row['item_is_active'] = self::boolValue($row['item_is_active']);
        }
        $row['status_label'] = $row['is_active'] ? 'Aktif' : (($row['effective_date'] ?? '') > self::today() ? 'Terjadwal' : 'Riwayat');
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
            $row['active_standard_cost'] = $row['active_standard_cost'] === null ? null : self::decimal($row['active_standard_cost'], 2);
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
            $statusFilter = match (strtolower(trim((string) ($filters['status'] ?? '')))) {
                'active' => 'ACTIVE',
                'inactive' => 'INACTIVE',
                'waiting_qc', 'waiting-qc', 'waiting' => 'WAITING_QC',
                default => '',
            };
            if ($statusFilter !== '') {
                $builder->where('bom_headers.status', $statusFilter);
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
            $row['estimated_hpp_per_unit'] = $detail['estimated_hpp_per_unit'] ?? '0.00';
            $row['level_count'] = count($detail['levels'] ?? []);
            $row['item_count'] = array_sum(array_map(static fn (array $level): int => count($level['items']), $detail['levels'] ?? []));
            $row['l4_item_count'] = (int) ($detail['l4_item_count'] ?? 0);
            $row['awaiting_qc'] = $row['status'] === 'WAITING_QC';
            $row['status_label'] = self::bomStatusLabel($row['status']);
            $row['is_default'] = $row['status'] === 'ACTIVE';
            $row['eligibility_errors'] = $detail['eligibility_errors'] ?? [];
            $row['eligible_for_default'] = $row['status'] === 'INACTIVE' && $row['eligibility_errors'] === [];
            $row['eligible_for_pro'] = in_array($row['status'], ['ACTIVE', 'INACTIVE'], true) && $row['eligibility_errors'] === [];
            $row['active_version'] = $detail['active_version'] ?? null;
            $row['active_bom_header_id'] = $detail['active_bom_header_id'] ?? null;
        }
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => max(1, (int) ceil($total / max(1, $perPage)))];
    }

    public function bomDetail(int $id, string|int $qty = '1.0000'): ?array
    {
        $header = $this->db->table('bom_headers')
            ->select('bom_headers.*, items.code AS item_code, items.name AS item_name, items.net_weight_grams, items.is_active AS item_is_active, units.code AS unit_code')
            ->join('items', 'items.id = bom_headers.item_fg_id')
            ->join('units', 'units.id = items.unit_id')
            ->where('bom_headers.id', $id)->get()->getRowArray();
        if ($header === null) {
            return null;
        }
        $header = $this->normalizeBomHeader($header);
        $qty = self::decimal($qty, 4);
        if (bccomp($qty, '0', 4) <= 0) {
            $qty = '0.0001';
        }
        $levels = $this->db->table('bom_levels')->where('bom_header_id', $id)->orderBy('level_no')->get()->getResultArray();
        $total = '0.00';
        $recipeTotal = '0.00';
        $requirements = [];
        foreach ($levels as &$level) {
            $level['id'] = (int) $level['id'];
            $level['level_no'] = (int) $level['level_no'];
            $level['overhead_utility_rate'] = self::decimal($level['overhead_utility_rate'], 2);
            $items = $this->db->table('bom_items')
                ->select('bom_items.*, items.code AS item_code, items.name AS item_name, items.item_type, items.is_active AS item_is_active, units.code AS unit_code, units.name AS unit_name, item_standard_costs.id AS standard_cost_id, item_standard_costs.standard_cost AS active_standard_cost, item_standard_costs.effective_date AS standard_cost_effective_date')
                ->join('items', 'items.id = bom_items.item_id')
                ->join('units', 'units.id = items.unit_id')
                ->join('item_standard_costs', 'item_standard_costs.item_id = items.id AND item_standard_costs.is_active IS TRUE', 'left')
                ->where('bom_items.bom_level_id', $level['id'])
                ->orderBy('items.item_type')->orderBy('items.code')
                ->get()->getResultArray();
            $levelTotal = '0.00';
            foreach ($items as &$item) {
                $item['id'] = (int) $item['id'];
                $item['item_id'] = (int) $item['item_id'];
                $item['qty_per_unit'] = self::decimal($item['qty_per_unit'], 4);
                $item['reserve_pct'] = self::decimal($item['reserve_pct'] ?? '0', 2);
                $item['qty_reserve_per_unit'] = self::decimal($item['qty_reserve_per_unit'] ?? '0', 4);
                $totalPerUnit = bcadd($item['qty_per_unit'], $item['qty_reserve_per_unit'], 4);
                $item['total_qty_per_unit'] = $totalPerUnit;
                $item['active_standard_cost'] = $item['active_standard_cost'] === null ? null : self::decimal($item['active_standard_cost'], 2);
                $calculation = self::calculateLine($totalPerUnit, $item['active_standard_cost'] ?? '0.00', $qty);
                $item['qty_recipe'] = bcmul($item['qty_per_unit'], $qty, 4);
                $item['qty_reserve'] = bcmul($item['qty_reserve_per_unit'], $qty, 4);
                $item['qty_required'] = $calculation['qty_required'];
                $item['subtotal_per_unit'] = $item['active_standard_cost'] === null ? null : $calculation['subtotal_per_unit'];
                $item['subtotal'] = $item['active_standard_cost'] === null ? null : $calculation['subtotal'];
                $recipeLine = self::calculateLine($item['qty_per_unit'], $item['active_standard_cost'] ?? '0.00', $qty);
                if ($item['active_standard_cost'] !== null) {
                    $recipeTotal = bcadd($recipeTotal, $recipeLine['subtotal_per_unit'], 2);
                }
                $item['needs_spbb'] = $item['item_type'] !== 'JASA';
                $item['spbb_note'] = $item['item_type'] === 'JASA' ? 'Jasa utilitas, tidak memicu SPBB' : ($item['item_type'] === 'QC_CONSUMABLE' ? 'Kebutuhan WO-QC' : 'Bahan fisik dari SPBB');
                if ($item['subtotal_per_unit'] !== null) {
                    $levelTotal = bcadd($levelTotal, $item['subtotal_per_unit'], 2);
                }
                $key = $item['item_id'];
                if (! isset($requirements[$key])) {
                    $requirements[$key] = [
                        'item_id' => $key, 'item_code' => $item['item_code'], 'item_name' => $item['item_name'],
                        'item_type' => $item['item_type'], 'unit_code' => $item['unit_code'],
                        'qty_per_unit' => '0.0000', 'qty_reserve_per_unit' => '0.0000',
                        'qty_recipe' => '0.0000', 'qty_reserve' => '0.0000', 'qty_required' => '0.0000',
                        'active_standard_cost' => $item['active_standard_cost'], 'subtotal' => '0.00',
                        'needs_spbb' => $item['needs_spbb'],
                    ];
                }
                $requirements[$key]['qty_per_unit'] = bcadd($requirements[$key]['qty_per_unit'], $item['qty_per_unit'], 4);
                $requirements[$key]['qty_reserve_per_unit'] = bcadd($requirements[$key]['qty_reserve_per_unit'], $item['qty_reserve_per_unit'], 4);
                $requirements[$key]['qty_recipe'] = bcadd($requirements[$key]['qty_recipe'], $item['qty_recipe'], 4);
                $requirements[$key]['qty_reserve'] = bcadd($requirements[$key]['qty_reserve'], $item['qty_reserve'], 4);
                $requirements[$key]['qty_required'] = bcadd($requirements[$key]['qty_required'], $item['qty_required'], 4);
                $requirements[$key]['subtotal'] = bcadd($requirements[$key]['subtotal'], $item['subtotal'] ?? '0.00', 2);
            }
            $hasJasa = false;
            foreach ($items as $bomItem) {
                if ($bomItem['item_type'] === 'JASA') {
                    $hasJasa = true;
                    break;
                }
            }
            if (! $hasJasa && (int) $level['level_no'] < 4 && bccomp($level['overhead_utility_rate'], '0.00', 2) > 0) {
                $levelTotal = bcadd($levelTotal, $level['overhead_utility_rate'], 2);
            }
            $level['items'] = $items;
            $level['estimated_cost_per_unit'] = $levelTotal;
            $level['estimated_cost'] = bcmul($levelTotal, $qty, 2);
            $total = bcadd($total, $levelTotal, 2);
        }
        $l4ItemCount = 0;
        foreach ($levels as $lvl) {
            if ((int) ($lvl['level_no'] ?? 0) === 4) {
                $l4ItemCount = count($lvl['items'] ?? []);
                break;
            }
        }
        $header['levels'] = $levels;
        $header['qty'] = $qty;
        $header['estimated_hpp_per_unit'] = $total;
        $header['estimated_hpp_recipe_per_unit'] = $recipeTotal;
        $header['estimated_hpp_total'] = bcmul($total, $qty, 2);
        $header['requirements'] = array_values($requirements);
        $header['used_by_pro'] = $this->db->table('production_orders')->where('bom_header_id', $id)->countAllResults();
        $header['l4_item_count'] = $l4ItemCount;
        $header['awaiting_qc'] = $header['status'] === 'WAITING_QC';
        $header['status_label'] = self::bomStatusLabel($header['status']);
        $header['is_default'] = $header['status'] === 'ACTIVE';
        $header['eligibility_errors'] = self::bomEligibilityErrors($header);
        $header['eligible_for_default'] = $header['status'] === 'INACTIVE' && $header['eligibility_errors'] === [];
        $header['eligible_for_pro'] = in_array($header['status'], ['ACTIVE', 'INACTIVE'], true) && $header['eligibility_errors'] === [];
        $activeRow = $this->db->table('bom_headers')->select('id, version')
            ->where('item_fg_id', $header['item_fg_id'])->where('status', 'ACTIVE')
            ->get()->getRowArray();
        $header['active_bom_header_id'] = $activeRow === null ? null : (int) $activeRow['id'];
        $header['active_version'] = $activeRow === null ? null : (int) $activeRow['version'];
        return $header;
    }

    /** Read-only lookup for the visual BOM version comparison. */
    public function previousBomDetail(array $current, string|int $qty = '1.0000'): ?array
    {
        $itemFgId = (int) ($current['item_fg_id'] ?? 0);
        $version = (int) ($current['version'] ?? 0);
        if ($itemFgId <= 0 || $version <= 1) {
            return null;
        }

        $row = $this->db->table('bom_headers')
            ->select('id')
            ->where('item_fg_id', $itemFgId)
            ->where('version <', $version)
            ->orderBy('version', 'DESC')
            ->get()
            ->getRowArray();

        return $row === null ? null : $this->bomDetail((int) $row['id'], $qty);
    }

    public function activeBomForProduct(int $itemFgId, string|int $qty = '1.0000'): ?array
    {
        $row = $this->db->table('bom_headers')->select('id')->where('item_fg_id', $itemFgId)->where('is_active', true)->get()->getRowArray();
        return $row === null ? null : $this->bomDetail((int) $row['id'], $qty);
    }

    public function createBom(array $input, array $actor, string $source = 'web', ?string $idempotencyKey = null): array
    {
        $this->requireActor($actor);
        $idempotencyKey = $this->guardIdempotency('CREATE_BOM', $source, $idempotencyKey);
        [$data, $errors] = $this->validateBom($input);
        if ($errors !== []) {
            throw $this->validationException($errors);
        }
        $this->db->transBegin();
        try {
            $this->repository->lockBomHeadersForProduct((int) $data['item_fg_id']);
            $id = $this->insertBomVersion($data, $actor);
            $detail = $this->bomDetail($id);
            $this->log('CREATE_BOM', 'bom_headers', $id, $detail['item_code'] . ' versi ' . $detail['version'], null, $detail, $actor, $source, $idempotencyKey);
            $this->db->transCommit();
            return $detail;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function updateBom(int $id, array $input, array $actor, string $source = 'web', ?string $idempotencyKey = null): array
    {
        $this->requireActor($actor);
        $idempotencyKey = $this->guardIdempotency('UPDATE_BOM', $source, $idempotencyKey);
        $old = $this->bomDetail($id);
        if ($old === null) {
            throw $this->notFoundException('Master BOM tidak ditemukan.');
        }
        if (empty($input['item_fg_id'])) {
            $input['item_fg_id'] = $old['item_fg_id'];
        }
        if ((int) $input['item_fg_id'] !== (int) $old['item_fg_id']) {
            throw $this->validationException(['Versi baru Master BOM harus untuk barang jadi yang sama. Buat Master BOM baru bila barang jadinya berbeda.']);
        }
        [$data, $errors] = $this->validateBom($input, $old);
        if ($errors !== []) {
            throw $this->validationException($errors);
        }
        $this->db->transBegin();
        try {
            $this->repository->lockBomHeader($id);
            $this->repository->lockBomHeadersForProduct((int) $data['item_fg_id']);
            // Satu versi BOM tidak pernah diedit di tempat. Memperbarui
            // resep selalu membuat header versi berikutnya yang Menunggu
            // QC, sedangkan versi lama dan riwayatnya tetap utuh.
            $newId = $this->insertBomVersion($data, $actor, $old);
            $detail = $this->bomDetail($newId);
            $detail['created_new_version'] = true;
            $detail['previous_bom_header_id'] = $id;
            $detail['previous_version'] = (int) $old['version'];
            $this->log('UPDATE_BOM', 'bom_headers', $newId, $detail['item_code'] . ' versi ' . $detail['version'], $old, $detail, $actor, $source, $idempotencyKey, [
                'previous_bom_header_id' => $id,
                'previous_version' => (int) $old['version'],
                'new_bom_header_id' => $newId,
                'new_version' => (int) $detail['version'],
            ]);
            $this->db->transCommit();
            return $detail;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Jadikan versi INACTIVE yang layak sebagai Default Aktif.
     * Versi WAITING_QC ditolak karena belum disetujui QC Inspector.
     * Default Aktif tidak bisa dinonaktifkan tanpa pengganti, jadi
     * $active = false selalu ditolak dan pergantian default hanya
     * lewat mengaktifkan versi lain.
     */
    public function toggleBom(int $id, bool $active, array $actor, string $source = 'web'): array
    {
        $this->requireActor($actor);
        $this->db->transBegin();
        try {
            $this->repository->lockBomHeader($id);
            $old = $this->bomDetail($id);
            if ($old === null) {
                throw $this->notFoundException('Master BOM tidak ditemukan.');
            }
            $this->repository->lockBomHeadersForProduct((int) $old['item_fg_id']);
            // Baca ulang sesudah lock agar status yang dinilai adalah
            // status terbaru, bukan bacaan sebelum transaksi.
            $old = $this->bomDetail($id) ?? $old;
            $status = self::bomStatusOf($old);

            if (! $active) {
                if ($status === 'ACTIVE') {
                    throw $this->validationException(['BOM Default Aktif tidak bisa dinonaktifkan tanpa pengganti. Jadikan versi Nonaktif lain sebagai Default Aktif agar PRO baru tetap punya resep.']);
                }
                if ($status === 'WAITING_QC') {
                    throw $this->validationException(['Master BOM masih Menunggu QC dan belum menjadi Default Aktif.']);
                }
                throw $this->validationException(['Master BOM versi ini sudah Nonaktif.']);
            }
            if ($status === 'WAITING_QC') {
                throw $this->validationException(['Master BOM masih Menunggu QC. QC Inspector harus mengisi atau mengonfirmasi Level 4 dulu sebelum versi ini bisa menjadi Default Aktif.']);
            }
            if ($status === 'ACTIVE') {
                throw $this->validationException(['Master BOM versi ini sudah menjadi Default Aktif.']);
            }
            $eligibilityErrors = self::bomEligibilityErrors($old);
            if ($eligibilityErrors !== []) {
                throw $this->validationException($eligibilityErrors);
            }

            $previousActive = $this->db->table('bom_headers')->select('id, version')
                ->where('item_fg_id', $old['item_fg_id'])->where('status', 'ACTIVE')
                ->get()->getRowArray();
            $now = \App\Libraries\AppClock::dbNowWib();
            $this->db->table('bom_headers')->where('item_fg_id', $old['item_fg_id'])->where('id !=', $id)->where('status', 'ACTIVE')
                ->update(['is_active' => false, 'status' => 'INACTIVE', 'updated_by' => $actor['id'], 'updated_at' => $now]);
            $this->db->table('bom_headers')->where('id', $id)->update([
                'is_active' => true,
                'status'    => 'ACTIVE',
                'updated_by' => $actor['id'], 'updated_at' => $now,
            ]);
            $detail = $this->bomDetail($id);
            $this->log('ACTIVATE_BOM', 'bom_headers', $id, $detail['item_code'] . ' versi ' . $detail['version'], $old, $detail, $actor, $source, null, [
                'bom_header_id' => $id,
                'bom_version' => (int) $detail['version'],
                'previous_status' => $status,
                'new_status' => 'ACTIVE',
                'previous_active_bom_header_id' => $previousActive === null ? null : (int) $previousActive['id'],
                'previous_active_version' => $previousActive === null ? null : (int) $previousActive['version'],
            ]);
            $this->db->transCommit();
            return $detail;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function saveBomQcItems(int $bomId, array $itemsInput, bool $activate, array $actor, string $source = 'web'): array
    {
        $actorId = $this->requireActor($actor);
        $old = $this->bomDetail($bomId);
        if ($old === null) {
            throw $this->notFoundException('Master BOM tidak ditemukan.');
        }
        if (self::bomStatusOf($old) !== 'WAITING_QC') {
            throw $this->validationException(['Bahan QC L4 hanya bisa diisi pada versi Master BOM yang Menunggu QC. Versi yang sudah aktif atau nonaktif tidak diedit, buat versi baru bila resep perlu diperbarui.']);
        }

        $errors = [];
        $rows = [];
        $seen = [];
        foreach (array_values($itemsInput) as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $itemId = (int) ($row['item_id'] ?? 0);
            $qtyRaw = $row['qty_per_unit'] ?? '';
            if ($itemId <= 0 && ($qtyRaw === '' || $qtyRaw === null)) {
                continue;
            }
            if ($itemId <= 0) {
                $errors[] = 'Baris QC #' . ($idx + 1) . ': item wajib dipilih.';
                continue;
            }
            if (isset($seen[$itemId])) {
                $errors[] = 'Item QC tidak boleh duplikat pada Level 4.';
                continue;
            }
            $seen[$itemId] = true;
            $item = $this->db->table('items')->where('id', $itemId)->where('is_active', true)->get()->getRowArray();
            if ($item === null || (string) ($item['item_type'] ?? '') !== 'QC_CONSUMABLE') {
                $errors[] = 'Baris QC #' . ($idx + 1) . ': item harus bertipe QC_CONSUMABLE yang aktif.';
                continue;
            }
            if (! is_numeric($qtyRaw) || bccomp((string) $qtyRaw, '0', 4) <= 0) {
                $errors[] = 'Baris QC #' . ($idx + 1) . ': takaran / PCS harus lebih dari 0.';
                continue;
            }
            $hasCost = $this->db->table('item_standard_costs')->where('item_id', $itemId)->where('is_active', true)->countAllResults() > 0;
            if (! $hasCost) {
                $errors[] = 'Komponen QC ' . ($item['code'] ?? '') . ' belum memiliki harga standar aktif.';
                continue;
            }
            $rows[] = ['item_id' => $itemId, 'qty_per_unit' => self::decimal($qtyRaw, 4)];
        }
        if ($rows === []) {
            $errors[] = 'Minimal 1 item kebutuhan QC (QC_CONSUMABLE) wajib diisi untuk Level 4.';
        }
        if ($activate) {
            if (! self::boolValue($old['item_is_active'] ?? false)) {
                $errors[] = 'Produk BOM sudah tidak aktif.';
            }
            $levelMap = [];
            foreach (($old['levels'] ?? []) as $lvl) {
                $levelMap[(int) $lvl['level_no']] = $lvl;
            }
            foreach ([1, 2, 3] as $reqLvl) {
                if (($levelMap[$reqLvl]['items'] ?? []) === []) {
                    $errors[] = 'Master BOM belum memiliki komponen untuk Level ' . $reqLvl . '.';
                }
            }
        }
        if ($errors !== []) {
            throw $this->validationException($errors);
        }

        $this->db->transBegin();
        try {
            $this->repository->lockBomHeader($bomId);
            $this->repository->lockBomHeadersForProduct((int) $old['item_fg_id']);
            $old = $this->bomDetail($bomId) ?? $old;
            if (self::bomStatusOf($old) !== 'WAITING_QC') {
                throw $this->validationException(['Bahan QC L4 hanya bisa diisi pada versi Master BOM yang Menunggu QC.']);
            }
            $lvlRow = $this->db->table('bom_levels')->where('bom_header_id', $bomId)->where('level_no', 4)->get()->getRowArray();
            if ($lvlRow === null) {
                $this->db->table('bom_levels')->insert([
                    'bom_header_id'         => $bomId,
                    'level_no'              => 4,
                    'level_name'            => 'Inspeksi Mutu',
                    'overhead_utility_rate' => '0.00',
                ]);
                $lvlId = (int) $this->db->insertID();
            } else {
                $lvlId = (int) $lvlRow['id'];
            }
            $this->db->table('bom_items')->where('bom_level_id', $lvlId)->delete();
            foreach ($rows as $r) {
                $this->db->table('bom_items')->insert([
                    'bom_level_id' => $lvlId,
                    'item_id'      => $r['item_id'],
                    'qty_per_unit' => $r['qty_per_unit'],
                ]);
            }
            // QC melengkapi L4 versi baru yang Menunggu QC sebelum versi
            // itu aktif. Versi lama tidak disentuh selain status Default
            // Aktif lama menjadi Nonaktif saat versi baru diaktifkan.
            $oldStatus = self::bomStatusOf($old);
            $becomesActive = $activate;
            if ($becomesActive) {
                $fresh = $this->bomDetail($bomId);
                $eligibilityErrors = self::bomEligibilityErrors($fresh ?? []);
                if ($eligibilityErrors !== []) {
                    throw $this->validationException($eligibilityErrors);
                }
                $this->db->table('bom_headers')->where('item_fg_id', $old['item_fg_id'])->where('id !=', $bomId)->where('status', 'ACTIVE')
                    ->update(['is_active' => false, 'status' => 'INACTIVE', 'updated_by' => $actorId, 'updated_at' => \App\Libraries\AppClock::dbNowWib()]);
            }
            $this->db->table('bom_headers')->where('id', $bomId)->update([
                'is_active'  => $becomesActive ? true : $old['is_active'],
                'status'     => $becomesActive ? 'ACTIVE' : $oldStatus,
                'updated_by' => $actorId,
                'updated_at' => \App\Libraries\AppClock::dbNowWib(),
            ]);
            $detail = $this->bomDetail($bomId);
            $this->log('UPDATE_BOM_QC', 'bom_headers', $bomId, $detail['item_code'] . ' versi ' . $detail['version'], $old, $detail, $actor, $source);
            $this->db->transCommit();
            return $detail;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function insertBomVersion(array $data, array $actor, ?array $old = null): int
    {
        $max = $this->db->table('bom_headers')->selectMax('version')->where('item_fg_id', $data['item_fg_id'])->get()->getRowArray();
        $version = (int) ($max['version'] ?? 0) + 1;
        // Versi baru selalu Menunggu QC. Default lama tidak berubah sampai
        // QC Inspector mengisi atau mengonfirmasi Level 4.
        $this->db->table('bom_headers')->insert([
            'item_fg_id' => $data['item_fg_id'], 'version' => $version, 'is_active' => false,
            'status' => 'WAITING_QC',
            'notes' => $data['notes'], 'created_by' => $actor['id'], 'updated_by' => null,
            'created_at' => \App\Libraries\AppClock::dbNowWib(), 'updated_at' => \App\Libraries\AppClock::dbNowWib(),
        ]);
        $id = (int) $this->db->insertID();
        $this->replaceBomLevels($id, $data['levels']);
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
                'overhead_utility_rate' => $levelNo === 4 ? '0.00' : self::decimal($level['overhead_utility_rate'], 2),
            ]);
            $levelId = (int) $this->db->insertID();
            foreach ($level['items'] as $item) {
                $this->db->table('bom_items')->insert([
                    'bom_level_id'         => $levelId,
                    'item_id'              => $item['item_id'],
                    'qty_per_unit'         => self::decimal($item['qty_per_unit'], 4),
                    'reserve_pct'          => self::decimal($item['reserve_pct'] ?? '0', 2),
                    'qty_reserve_per_unit' => self::decimal($item['qty_reserve_per_unit'] ?? '0', 4),
                ]);
            }
        }
    }

    /** @return list<array{item_id: int, qty_per_unit: string, reserve_pct: string, qty_reserve_per_unit: string}> */
    public static function preservedBomLevelItems(?array $old, int $levelNo): array
    {
        foreach (($old['levels'] ?? []) as $level) {
            if ((int) ($level['level_no'] ?? 0) !== $levelNo) {
                continue;
            }
            $items = [];
            foreach (($level['items'] ?? []) as $item) {
                $itemId = (int) ($item['item_id'] ?? 0);
                $qty = self::decimal($item['qty_per_unit'] ?? '0', 4);
                if ($itemId > 0 && bccomp($qty, '0', 4) > 0) {
                    $items[] = [
                        'item_id'              => $itemId,
                        'qty_per_unit'         => $qty,
                        'reserve_pct'          => self::decimal($item['reserve_pct'] ?? '0', 2),
                        'qty_reserve_per_unit' => self::decimal($item['qty_reserve_per_unit'] ?? '0', 4),
                    ];
                }
            }
            return $items;
        }
        return [];
    }

    private function validateBom(array $input, ?array $old = null): array
    {
        $errors = [];
        $itemFgId = (int) ($input['item_fg_id'] ?? 0);
        $product = $itemFgId > 0 ? $this->db->table('items')->where('id', $itemFgId)->get()->getRowArray() : null;
        if ($product === null || $product['item_type'] !== 'FG' || ! self::boolValue($product['is_active'])) {
            $errors[] = 'Produk harus barang jadi yang aktif.';
        }
        $notes = trim((string) ($input['notes'] ?? ''));
        if ($notes === '') {
            $notes = 'Takaran masak dan cadangan Rework dipisah per komponen. Jasa utilitas masuk HPP dan tidak memicu SPBB.';
        }
        $levelsInput = is_array($input['levels'] ?? null) ? $input['levels'] : [];
        $itemsInput = is_array($input['items'] ?? null) ? $input['items'] : [];
        $levels = [];
        foreach (self::LEVEL_NAMES as $levelNo => $levelName) {
            $overheadRaw = str_replace(',', '.', (string) ($levelsInput[$levelNo]['overhead_utility_rate'] ?? 0));
            if (! is_numeric($overheadRaw) || bccomp($overheadRaw, '0', 2) < 0) {
                $errors[] = 'Tarif overhead level ' . $levelNo . ' tidak boleh negatif.';
                $overheadRaw = 0;
            }
            if ($levelNo === 4 && bccomp($overheadRaw, '0', 2) > 0) {
                $errors[] = 'Level WO-QC tidak memakai tarif overhead.';
            }
            $preserveLevel4 = $levelNo === 4 && $old !== null
                && (! array_key_exists(4, $itemsInput) || self::boolValue($input['preserve_level_4'] ?? false));
            if ($preserveLevel4) {
                $levels[$levelNo] = [
                    'overhead_utility_rate' => '0.00',
                    'items' => self::preservedBomLevelItems($old, 4),
                ];
                continue;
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
                if (! is_numeric($qtyRaw) || bccomp($qtyRaw, '0', 4) <= 0) {
                    $errors[] = 'Takaran item ' . $item['code'] . ' harus lebih dari nol.';
                    continue;
                }
                $qtyDec = self::decimal($qtyRaw, 4);
                $inputMode = (string) ($input['qty_input_mode'] ?? 'pcs');
                $batchQty  = max(1, (int) ($input['batch_qty'] ?? 1));
                if ($levelNo < 4 && $inputMode === 'batch' && $batchQty > 1) {
                    $qtyDec = self::decimal((string) round(((float) $qtyRaw) / $batchQty, 4), 4);
                    if (bccomp($qtyDec, '0.0000', 4) <= 0) {
                        $errors[] = 'Takaran item ' . $item['code'] . ' per 1 PCS setelah dibagi Batch (' . $batchQty . ') terlalu kecil (< 0,0001).';
                        continue;
                    }
                }
                $resRaw = str_replace(',', '.', (string) ($row['reserve_pct'] ?? '0'));
                $resPct = ($item['item_type'] === 'JASA' || ! is_numeric($resRaw) || bccomp($resRaw, '0', 2) < 0)
                    ? '0.00'
                    : (bccomp($resRaw, '100', 2) > 0 ? '100.00' : self::decimal($resRaw, 2));
                $qtyResPerUnit = bccomp($resPct, '0.00', 2) > 0
                    ? bcmul($qtyDec, bcdiv($resPct, '100', 4), 4)
                    : '0.0000';
                $cleanRows[] = [
                    'item_id'              => $itemId,
                    'qty_per_unit'         => $qtyDec,
                    'reserve_pct'          => $resPct,
                    'qty_reserve_per_unit' => $qtyResPerUnit,
                ];
            }
            if ($levelNo < 4 && $cleanRows === []) {
                $errors[] = 'Level ' . $levelNo . ' ' . $levelName . ' wajib punya minimal satu item.';
            }
            $levels[$levelNo] = ['overhead_utility_rate' => self::decimal($overheadRaw, 2), 'items' => $cleanRows];
        }
        return [[
            'item_fg_id' => $itemFgId,
            'notes' => $notes,
            'is_active' => array_key_exists('is_active', $input) ? self::boolValue($input['is_active']) : ($old !== null ? self::boolValue($old['is_active']) : true),
            'levels' => $levels,
        ], array_values(array_unique($errors))];
    }

    private function normalizeBomHeader(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['item_fg_id'] = (int) $row['item_fg_id'];
        $row['version'] = (int) $row['version'];
        $row['is_active'] = self::boolValue($row['is_active']);
        $row['status'] = self::bomStatusOf($row);
        if (array_key_exists('item_is_active', $row)) {
            $row['item_is_active'] = self::boolValue($row['item_is_active']);
        }
        return $row;
    }

    private function log(string $action, string $entityType, int $entityId, string $label, ?array $old, ?array $new, array $actor, string $source, ?string $idempotencyKey = null, array $payloadExtra = []): void
    {
        $payload = ['source' => $source, 'module' => 'ppic_master'] + $payloadExtra;
        if ($idempotencyKey !== null) {
            $payload['idempotency_key'] = $idempotencyKey;
        }
        $this->auditLog->record([
            'event_category' => 'MASTER',
            'domain_code' => 'D3',
            'action' => $action,
            'status' => 'SUCCESS',
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'entity_label' => substr($label, 0, 150),
            'document_number' => null,
            'parent_spbb_id' => null,
            'old_values' => $old,
            'new_values' => $new,
            'payload' => $payload,
            'source' => $source === 'api' ? 'api' : 'app',
            'user_id' => $actor['id'] ?? null,
            'actor_username' => $actor['username'] ?? null,
            'role_code' => $actor['role_code'] ?? null,
            'ip_address' => $actor['ip'] ?? null,
            'user_agent' => substr((string) ($actor['user_agent'] ?? ''), 0, 255),
        ]);
    }
}