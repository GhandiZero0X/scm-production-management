<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\HppEstimateServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\PgPpicMasterRepository;
use App\Modules\D3\Repositories\PpicMasterRepositoryInterface;
use App\Modules\D3\Support\D3ValidationHelper;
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
    ];

    public const USAGE_BASIS_PER_UNIT = 'PER_UNIT';
    public const USAGE_BASIS_PER_INSPECTION = 'PER_INSPECTION';
    public const USAGE_BASIS_PER_BATCH = 'PER_BATCH';

    public static function usageBasisLabel(string $basis): string
    {
        return match (strtoupper(trim($basis))) {
            self::USAGE_BASIS_PER_INSPECTION => lang('Production.bom.basis_inspection'),
            self::USAGE_BASIS_PER_BATCH => lang('Production.bom.basis_batch'),
            default => lang('Production.bom.mode_pcs'),
        };
    }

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
            if (in_array(($requirement['item_type'] ?? ''), ['JASA', 'QC_CONSUMABLE'], true)) {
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
            'estimated_qc_consumable_standard_total' => self::decimal($detail['estimated_qc_consumable_standard_total'] ?? '0', 2),
            'estimated_qc_consumable_reserve_total' => self::decimal($detail['estimated_qc_consumable_reserve_total'] ?? '0', 2),
            'estimated_qc_consumable_total' => self::decimal($detail['estimated_qc_consumable_total'] ?? '0', 2),
            'estimated_hpp_total_including_qc_consumables' => bcadd($estimated, self::decimal($detail['estimated_qc_consumable_total'] ?? '0', 2), 2),
            'calculated_at' => \App\Libraries\AppClock::isoNowWib(),
            'requirements' => $detail['requirements'],
        ];
    }

    /**
     * Error berkunci field (nama input persis, misalnya
     * `items[2][0][qty_per_unit]`) diteruskan apa adanya dengan satu pesan
     * per field. Error tanpa field tetap di bawah `validation`.
     *
     * @param array<int|string, string> $errors
     */
    private function validationException(array $errors): DomainValidationException
    {
        $fieldErrors = [];
        $general     = [];
        foreach ($errors as $field => $message) {
            if (is_string($field) && $field !== 'validation') {
                $fieldErrors[$field] ??= [(string) $message];
            } elseif (! in_array((string) $message, $general, true)) {
                $general[] = (string) $message;
            }
        }
        if ($general !== []) {
            $fieldErrors['validation'] = $general;
        }

        return DomainValidationException::unprocessable('VAL-002', 'Data tidak valid.', $fieldErrors);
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
        return $this->idempotencyGuard->requireKey($key);
    }

    private function claimIdempotency(string $action, ?string $key): void
    {
        if ($key !== null) {
            $this->idempotencyGuard->claimInAuditLog('D3', $action, $key);
        }
    }

    /**
     * Terima format desimal biasa (15000.50) dan format Indonesia (15.000,50).
     * Titik tanpa koma selalu dianggap titik desimal, bukan pemisah ribuan,
     * karena form dan API mengirim angka desimal biasa.
     */
    public static function parseMoney(mixed $value): ?string
    {
        if (is_float($value) && ! is_finite($value)) {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            try {
                return D3ValidationHelper::decimal($value, 'standard_cost', 'Harga standar', 2);
            } catch (DomainValidationException) {
                return null;
            }
        }
        if (! is_string($value)) {
            return null;
        }
        $raw = str_replace(' ', '', trim($value));
        if ($raw === '') {
            return null;
        }
        if (str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        }
        try {
            return D3ValidationHelper::decimal($raw, 'standard_cost', 'Harga standar', 2);
        } catch (DomainValidationException) {
            return null;
        }
    }

    private static function today(): string
    {
        return \App\Libraries\AppClock::todayWib();
    }

    private function requireActor(array $actor): int
    {
        $actorId = (int) ($actor['id'] ?? 0);
        if ($actorId <= 0 || trim((string) ($actor['role_code'] ?? '')) === '') {
            throw $this->validationException(['Pengguna tidak valid.']);
        }
        return $actorId;
    }

    /** @param list<string> $roles */
    private function requireActorRole(array $actor, array $roles, string $message): void
    {
        $this->requireActor($actor);
        if (! in_array(trim((string) ($actor['role_code'] ?? '')), $roles, true)) {
            throw DomainValidationException::forbidden('VAL-003', $message);
        }
    }

    public static function boolValue(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true' || $value === 'TRUE';
    }

    /**
     * Status eksplisit BOM. Nilai BELUM_DEFAULT dari schema berarti versi baru
     * belum jadi Default, bukan menunggu QC. BOM hanya Level 1-3.
     */
    public static function bomStatusOf(array $row): string
    {
        $status = strtoupper(trim((string) ($row['status'] ?? '')));
        if (in_array($status, ['ACTIVE', 'INACTIVE', 'BELUM_DEFAULT'], true)) {
            return $status;
        }
        return self::boolValue($row['is_active'] ?? false) ? 'ACTIVE' : 'BELUM_DEFAULT';
    }

    public static function bomStatusLabel(string $status): string
    {
        return match (strtoupper(trim($status))) {
            'ACTIVE' => lang('Production.bom.default_active'),
            'BELUM_DEFAULT' => lang('Production.bom.belum_default'),
            default => lang('Production.bom.inactive'),
        };
    }

    /**
     * Syarat versi BOM layak dipakai: produk aktif, Level 1 sampai 3 punya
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
        foreach ([1, 2, 3] as $levelNo) {
            $productionItems = array_filter(
                $levelMap[$levelNo]['items'] ?? [],
                static fn (array $item): bool => in_array(($item['item_type'] ?? ''), ['RM', 'JASA'], true)
            );
            if ($productionItems === []) {
                $errors[] = 'Master BOM belum memiliki bahan baku atau jasa utilitas untuk Level ' . $levelNo . '.';
            }
        }
        foreach (($detail['levels'] ?? []) as $level) {
            foreach (($level['items'] ?? []) as $item) {
                if (array_key_exists('item_is_active', $item) && ! self::boolValue($item['item_is_active'])) {
                    $errors[] = 'Komponen BOM ' . ($item['item_code'] ?? '') . ' sudah tidak aktif.';
                }
                if (isset($item['item_type']) && ! in_array($item['item_type'], ['RM', 'JASA', 'QC_CONSUMABLE'], true)) {
                    $errors[] = 'Komponen BOM ' . ($item['item_code'] ?? '') . ' harus bahan baku, jasa utilitas, atau Perlengkapan QC.';
                }
                if (($item['item_type'] ?? '') === 'QC_CONSUMABLE'
                    && ! in_array(($item['usage_basis'] ?? ''), [self::USAGE_BASIS_PER_INSPECTION, self::USAGE_BASIS_PER_BATCH], true)) {
                    $errors[] = 'Perlengkapan QC ' . ($item['item_code'] ?? '') . ' wajib memakai dasar per pemeriksaan atau per batch.';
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
                $q = D3ValidationHelper::search($filters['q']);
                $builder->groupStart()
                    ->like('items.code', $q, 'both', null, true)
                    ->orLike('items.name', $q, 'both', null, true)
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
        $this->requireActorRole($actor, ['admin_master', 'ppic_manager'], 'Hanya Admin Master Data atau PPIC Manager yang dapat mengelola harga standar.');
        $idempotencyKey = $this->guardIdempotency('CREATE_STANDARD_COST', $source, $idempotencyKey);
        [$data, $errors] = $this->validateStandardCost($input, null);
        if ($errors !== []) {
            throw $this->validationException($errors);
        }
        $this->db->transBegin();
        try {
            $this->claimIdempotency('CREATE_STANDARD_COST', $idempotencyKey);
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
        $this->requireActorRole($actor, ['admin_master', 'ppic_manager'], 'Hanya Admin Master Data atau PPIC Manager yang dapat mengelola harga standar.');
        $idempotencyKey = $this->guardIdempotency('UPDATE_STANDARD_COST', $source, $idempotencyKey);
        $old = $this->standardCostDetail($id);
        if ($old === null) {
            throw $this->notFoundException('Harga standar tidak ditemukan.');
        }
        if (isset($input['item_id']) && (int) $input['item_id'] > 0 && (int) $input['item_id'] !== (int) $old['item_id']) {
            throw $this->validationException(['Harga standar tidak dapat dipindah ke item lain. Tambah harga standar baru untuk item tersebut.']);
        }
        [$data, $errors] = $this->validateStandardCost($input, $old);
        if ($errors !== []) {
            throw $this->validationException($errors);
        }
        $this->db->transBegin();
        try {
            $this->claimIdempotency('UPDATE_STANDARD_COST', $idempotencyKey);
            $this->repository->lockStandardCost($id);
            $old = $this->standardCostDetail($id) ?? $old;
            if ((int) $data['item_id'] !== (int) $old['item_id']) {
                throw $this->validationException(['Harga standar tidak dapat dipindah ke item lain.']);
            }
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
        $itemId = D3ValidationHelper::optionalPositiveInt($input['item_id'] ?? ($old['item_id'] ?? null), 'item_id', 'Item') ?? 0;
        $item = $itemId > 0 ? $this->db->table('items')->where('id', $itemId)->get()->getRowArray() : null;
        if ($item === null || ! in_array($item['item_type'], ['RM', 'JASA', 'QC_CONSUMABLE'], true)) {
            $errors[] = 'Item harus bahan baku, jasa utilitas, atau Perlengkapan QC.';
        } elseif (! self::boolValue($item['is_active']) && ($old === null || (int) $old['item_id'] !== $itemId)) {
            $errors[] = 'Item yang dipilih sudah tidak aktif.';
        }
        $costRaw = array_key_exists('standard_cost', $input)
            ? self::parseMoney($input['standard_cost'])
            : ($old['standard_cost'] ?? null);
        if ($costRaw === null || bccomp($costRaw, '0', 2) <= 0 || bccomp($costRaw, '9999999999999.99', 2) > 0) {
            $errors[] = 'Harga standar harus lebih dari nol dan tidak melebihi batas maksimum.';
            $costRaw = '0.00';
        }
        $date = D3ValidationHelper::date($input['effective_date'] ?? ($old['effective_date'] ?? self::today()), 'effective_date', 'Tanggal mulai berlaku', true);
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $errors[] = 'Tanggal mulai berlaku tidak valid.';
        }
        $activate = array_key_exists('is_active', $input)
            ? D3ValidationHelper::strictBool($input['is_active'], 'is_active', 'Status aktif')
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
                $q = D3ValidationHelper::search($filters['q']);
                $builder->groupStart()->like('items.code', $q, 'both', null, true)->orLike('items.name', $q, 'both', null, true)->groupEnd();
            }
            $statusFilter = match (strtolower(trim((string) ($filters['status'] ?? '')))) {
                'active' => 'ACTIVE',
                'inactive' => 'INACTIVE',
                'belum_default', 'belum-default' => 'BELUM_DEFAULT',
                default => '',
            };
            if ($statusFilter !== '') {
                $builder->where('bom_headers.status', $statusFilter);
            }
            if (! empty($filters['version'])) {
                $builder->where('bom_headers.version', D3ValidationHelper::positiveInt($filters['version'], 'version', 'Versi BOM'));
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
            $row['belum_default'] = $row['status'] === 'BELUM_DEFAULT';
            $row['status_label'] = self::bomStatusLabel($row['status']);
            $row['is_default'] = $row['status'] === 'ACTIVE';
            $row['eligibility_errors'] = $detail['eligibility_errors'] ?? [];
            $row['eligible_for_default'] = in_array($row['status'], ['INACTIVE', 'BELUM_DEFAULT'], true) && $row['eligibility_errors'] === [];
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
        $qcStandardTotal = '0.00';
        $qcReserveTotal = '0.00';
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
            $levelQcStandardTotal = '0.00';
            $levelQcReserveTotal = '0.00';
            foreach ($items as &$item) {
                $item['id'] = (int) $item['id'];
                $item['item_id'] = (int) $item['item_id'];
                $item['item_is_active'] = self::boolValue($item['item_is_active'] ?? false);
                $item['usage_basis'] = strtoupper(trim((string) ($item['usage_basis'] ?? self::USAGE_BASIS_PER_UNIT)));
                $item['usage_basis_label'] = self::usageBasisLabel($item['usage_basis']);
                $item['is_qc_consumable'] = $item['item_type'] === 'QC_CONSUMABLE';
                $item['qty_per_unit'] = self::decimal($item['qty_per_unit'], 4);
                $item['qty_standard'] = $item['qty_per_unit'];
                $item['reserve_pct'] = self::decimal($item['reserve_pct'] ?? '0', 2);
                $item['qty_reserve_per_unit'] = self::decimal($item['qty_reserve_per_unit'] ?? '0', 4);
                $item['active_standard_cost'] = $item['active_standard_cost'] === null ? null : self::decimal($item['active_standard_cost'], 2);
                $standardCost = $item['active_standard_cost'] ?? '0.00';

                if ($item['is_qc_consumable']) {
                    // qty_per_unit dan qty_reserve_per_unit adalah kolom lama.
                    // Untuk Perlengkapan QC nilainya takaran tetap per
                    // pemeriksaan atau per batch, bukan dikali qty target.
                    $item['qty_recipe'] = $item['qty_standard'];
                    $item['qty_reserve'] = $item['qty_reserve_per_unit'];
                    $item['qty_required'] = bcadd($item['qty_recipe'], $item['qty_reserve'], 4);
                    $item['total_qty_per_unit'] = '0.0000';
                    $item['subtotal_per_unit'] = null;
                    $item['subtotal_standard'] = $item['active_standard_cost'] === null ? null : bcmul($item['qty_recipe'], $standardCost, 2);
                    $item['subtotal_reserve'] = $item['active_standard_cost'] === null ? null : bcmul($item['qty_reserve'], $standardCost, 2);
                    $item['subtotal'] = $item['active_standard_cost'] === null ? null : bcmul($item['qty_required'], $standardCost, 2);
                    if ($item['subtotal_standard'] !== null) {
                        $levelQcStandardTotal = bcadd($levelQcStandardTotal, $item['subtotal_standard'], 2);
                        $levelQcReserveTotal = bcadd($levelQcReserveTotal, $item['subtotal_reserve'], 2);
                    }
                } else {
                    $totalPerUnit = bcadd($item['qty_per_unit'], $item['qty_reserve_per_unit'], 4);
                    $item['total_qty_per_unit'] = $totalPerUnit;
                    $calculation = self::calculateLine($totalPerUnit, $standardCost, $qty);
                    $item['qty_recipe'] = bcmul($item['qty_per_unit'], $qty, 4);
                    $item['qty_reserve'] = bcmul($item['qty_reserve_per_unit'], $qty, 4);
                    $item['qty_required'] = $calculation['qty_required'];
                    $item['subtotal_per_unit'] = $item['active_standard_cost'] === null ? null : $calculation['subtotal_per_unit'];
                    $item['subtotal_standard'] = $item['active_standard_cost'] === null ? null : bcmul($item['qty_recipe'], $standardCost, 2);
                    $item['subtotal_reserve'] = $item['active_standard_cost'] === null ? null : bcmul($item['qty_reserve'], $standardCost, 2);
                    $item['subtotal'] = $item['active_standard_cost'] === null ? null : $calculation['subtotal'];
                    $recipeLine = self::calculateLine($item['qty_per_unit'], $standardCost, $qty);
                    if ($item['active_standard_cost'] !== null) {
                        $recipeTotal = bcadd($recipeTotal, $recipeLine['subtotal_per_unit'], 2);
                        $levelTotal = bcadd($levelTotal, $calculation['subtotal_per_unit'], 2);
                    }
                }
                $item['needs_spbb'] = $item['item_type'] !== 'JASA';
                $item['spbb_note'] = match ($item['item_type']) {
                    'JASA' => 'Jasa utilitas, tidak memicu SPBB',
                    'QC_CONSUMABLE' => 'Perlengkapan QC dari SPBB ke WH-PROD',
                    default => 'Bahan fisik dari SPBB',
                };

                $key = $item['item_id'];
                if (! isset($requirements[$key])) {
                    $requirements[$key] = [
                        'item_id' => $key, 'item_code' => $item['item_code'], 'item_name' => $item['item_name'],
                        'item_type' => $item['item_type'], 'unit_code' => $item['unit_code'],
                        'usage_basis' => $item['usage_basis'], 'usage_basis_label' => $item['usage_basis_label'],
                        'qty_per_unit' => '0.0000', 'qty_reserve_per_unit' => '0.0000', 'qty_standard' => '0.0000',
                        'qty_recipe' => '0.0000', 'qty_reserve' => '0.0000', 'qty_required' => '0.0000',
                        'active_standard_cost' => $item['active_standard_cost'], 'subtotal' => '0.00',
                        'needs_spbb' => $item['needs_spbb'],
                    ];
                } elseif ($requirements[$key]['usage_basis'] !== $item['usage_basis']) {
                    $requirements[$key]['usage_basis'] = 'MIXED';
                    $requirements[$key]['usage_basis_label'] = 'berbeda per tahap';
                }
                if (! $item['is_qc_consumable']) {
                    $requirements[$key]['qty_per_unit'] = bcadd($requirements[$key]['qty_per_unit'], $item['qty_per_unit'], 4);
                    $requirements[$key]['qty_reserve_per_unit'] = bcadd($requirements[$key]['qty_reserve_per_unit'], $item['qty_reserve_per_unit'], 4);
                }
                $requirements[$key]['qty_standard'] = bcadd($requirements[$key]['qty_standard'], $item['qty_standard'], 4);
                $requirements[$key]['qty_recipe'] = bcadd($requirements[$key]['qty_recipe'], $item['qty_recipe'], 4);
                $requirements[$key]['qty_reserve'] = bcadd($requirements[$key]['qty_reserve'], $item['qty_reserve'], 4);
                $requirements[$key]['qty_required'] = bcadd($requirements[$key]['qty_required'], $item['qty_required'], 4);
                $requirements[$key]['subtotal'] = bcadd($requirements[$key]['subtotal'], $item['subtotal'] ?? '0.00', 2);
            }
            unset($item);
            // Overhead hanya dari item JASA bermeter, tarif preset level
            // tidak pernah masuk estimasi.
            $level['items'] = $items;
            $level['component_items'] = array_values(array_filter($items, static fn (array $item): bool => $item['item_type'] !== 'QC_CONSUMABLE'));
            $level['qc_items'] = array_values(array_filter($items, static fn (array $item): bool => $item['item_type'] === 'QC_CONSUMABLE'));
            $level['estimated_cost_per_unit'] = $levelTotal;
            $level['estimated_qc_consumable_standard_total'] = $levelQcStandardTotal;
            $level['estimated_qc_consumable_reserve_total'] = $levelQcReserveTotal;
            $level['estimated_qc_consumable_total'] = bcadd($levelQcStandardTotal, $levelQcReserveTotal, 2);
            $level['estimated_cost'] = bcadd(bcmul($levelTotal, $qty, 2), $level['estimated_qc_consumable_total'], 2);
            $total = bcadd($total, $levelTotal, 2);
            $qcStandardTotal = bcadd($qcStandardTotal, $levelQcStandardTotal, 2);
            $qcReserveTotal = bcadd($qcReserveTotal, $levelQcReserveTotal, 2);
        }
        unset($level);
        $qcTotal = bcadd($qcStandardTotal, $qcReserveTotal, 2);
        $estimatedTotal = bcadd(bcmul($total, $qty, 2), $qcTotal, 2);
        $header['levels'] = $levels;
        $header['qty'] = $qty;
        $header['estimated_hpp_per_unit'] = $total;
        $header['estimated_hpp_recipe_per_unit'] = $recipeTotal;
        $header['estimated_qc_consumable_standard_total'] = $qcStandardTotal;
        $header['estimated_qc_consumable_reserve_total'] = $qcReserveTotal;
        $header['estimated_qc_consumable_total'] = $qcTotal;
        $header['estimated_hpp_total'] = $estimatedTotal;
        $header['estimated_hpp_per_unit_including_qc_consumables'] = bcdiv($estimatedTotal, $qty, 2);
        $header['requirements'] = array_values($requirements);
        $header['used_by_pro'] = $this->db->table('production_orders')->where('bom_header_id', $id)->countAllResults();
        $header['belum_default'] = $header['status'] === 'BELUM_DEFAULT';
        $header['status_label'] = self::bomStatusLabel($header['status']);
        $header['is_default'] = $header['status'] === 'ACTIVE';
        $header['eligibility_errors'] = self::bomEligibilityErrors($header);
        $header['eligible_for_default'] = in_array($header['status'], ['INACTIVE', 'BELUM_DEFAULT'], true) && $header['eligibility_errors'] === [];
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
        $this->requireActorRole($actor, ['ppic_manager'], 'Hanya PPIC Manager yang dapat mengelola Master BOM.');
        $idempotencyKey = $this->guardIdempotency('CREATE_BOM', $source, $idempotencyKey);
        [$data, $errors] = $this->validateBom($input);
        if ($errors !== []) {
            throw $this->validationException($errors);
        }
        $this->db->transBegin();
        try {
            $this->claimIdempotency('CREATE_BOM', $idempotencyKey);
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
        $this->requireActorRole($actor, ['ppic_manager'], 'Hanya PPIC Manager yang dapat mengelola Master BOM.');
        $idempotencyKey = $this->guardIdempotency('UPDATE_BOM', $source, $idempotencyKey);
        $old = $this->bomDetail($id);
        if ($old === null) {
            throw $this->notFoundException('Master BOM tidak ditemukan.');
        }
        if (empty($input['item_fg_id'])) {
            $input['item_fg_id'] = $old['item_fg_id'];
        }
        if ((int) $input['item_fg_id'] !== (int) $old['item_fg_id']) {
            throw $this->validationException(['item_fg_id' => 'Versi baru Master BOM harus untuk barang jadi yang sama. Buat Master BOM baru bila barang jadinya berbeda.']);
        }
        [$data, $errors] = $this->validateBom($input, $old);
        if ($errors !== []) {
            throw $this->validationException($errors);
        }
        $this->db->transBegin();
        try {
            $this->claimIdempotency('UPDATE_BOM', $idempotencyKey);
            $this->repository->lockBomHeader($id);
            $this->repository->lockBomHeadersForProduct((int) $data['item_fg_id']);
            // Satu versi BOM tidak pernah diedit di tempat. Memperbarui
            // resep selalu membuat header versi berikutnya yang menunggu
            // aktivasi PPIC, sedangkan versi lama tetap utuh.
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
     * Jadikan versi INACTIVE atau BELUM_DEFAULT yang layak sebagai Default
     * Aktif. BELUM_DEFAULT berarti belum jadi Default. Default Aktif
     * tidak bisa dinonaktifkan tanpa pengganti, jadi $active = false
     * selalu ditolak dan pergantian default hanya lewat versi lain.
     */
    public function toggleBom(int $id, bool $active, array $actor, string $source = 'web'): array
    {
        $this->requireActorRole($actor, ['ppic_manager'], 'Hanya PPIC Manager yang dapat mengaktifkan Master BOM.');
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
                if ($status === 'BELUM_DEFAULT') {
                    throw $this->validationException(['Master BOM belum jadi Default, jadi tidak ada yang perlu dinonaktifkan.']);
                }
                throw $this->validationException(['Master BOM versi ini sudah Nonaktif.']);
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

    private function insertBomVersion(array $data, array $actor, ?array $old = null): int
    {
        $max = $this->db->table('bom_headers')->selectMax('version')->where('item_fg_id', $data['item_fg_id'])->get()->getRowArray();
        $version = (int) ($max['version'] ?? 0) + 1;
        // Versi baru selalu belum jadi Default. Default lama tidak
        // berubah sampai PPIC menjadikan versi ini Default Aktif.
        $this->db->table('bom_headers')->insert([
            'item_fg_id' => $data['item_fg_id'], 'version' => $version, 'is_active' => false,
            'status' => 'BELUM_DEFAULT',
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
                'overhead_utility_rate' => self::decimal($level['overhead_utility_rate'], 2),
            ]);
            $levelId = (int) $this->db->insertID();
            foreach ($level['items'] as $item) {
                $this->db->table('bom_items')->insert([
                    'bom_level_id'         => $levelId,
                    'item_id'              => $item['item_id'],
                    'qty_per_unit'         => self::decimal($item['qty_per_unit'], 4),
                    'usage_basis'          => (string) ($item['usage_basis'] ?? self::USAGE_BASIS_PER_UNIT),
                    'reserve_pct'          => self::decimal($item['reserve_pct'] ?? '0', 2),
                    'qty_reserve_per_unit' => self::decimal($item['qty_reserve_per_unit'] ?? '0', 4),
                ]);
            }
        }
    }

    private function validateBom(array $input, ?array $old = null): array
    {
        $errors = [];
        // PPIC hanya menetapkan takaran standar dan cadangan Perlengkapan
        // QC di Master BOM. Qty terpakai nyata hanya diisi QC Inspector
        // saat inspeksi, jadi field pemakaian di input BOM ditolak.
        $scanUsage = static function (array $rows) use (&$scanUsage): bool {
            foreach ($rows as $key => $value) {
                if (is_string($key) && in_array(strtolower($key), ['qty_used', 'qty_consumed', 'qc_consumables'], true)) {
                    return true;
                }
                if (is_array($value) && $scanUsage($value)) {
                    return true;
                }
            }
            return false;
        };
        if ($scanUsage($input)) {
            $errors['qc_items'] = 'Master BOM hanya berisi takaran standar dan cadangan Perlengkapan QC. Qty terpakai nyata hanya diisi QC Inspector saat inspeksi.';
        }
        $itemFgId = D3ValidationHelper::optionalPositiveInt($input['item_fg_id'] ?? null, 'item_fg_id', 'Produk') ?? 0;
        $product = $itemFgId > 0 ? $this->db->table('items')->where('id', $itemFgId)->get()->getRowArray() : null;
        if ($product === null || $product['item_type'] !== 'FG' || ! self::boolValue($product['is_active'])) {
            $errors['item_fg_id'] = 'Produk harus barang jadi yang aktif.';
        }
        $notes = D3ValidationHelper::text($input['notes'] ?? '', 'notes', 'Catatan BOM', D3ValidationHelper::MAX_NOTES_LENGTH);
        if ($notes === '') {
            $notes = 'Takaran masak dan cadangan Rework dipisah per komponen. Perlengkapan QC dicatat per tahap. Jasa utilitas masuk HPP dan tidak memicu SPBB.';
        }
        $inputMode = is_string($input['qty_input_mode'] ?? 'pcs') ? strtolower(trim($input['qty_input_mode'] ?? 'pcs')) : '';
        if (! in_array($inputMode, ['pcs', 'batch'], true)) {
            $errors['qty_input_mode'] = 'Mode takaran harus Per 1 PCS atau Per Batch.';
            $inputMode = 'pcs';
        }
        $batchQtyRaw = $input['batch_qty'] ?? null;
        $batchQty = 1;
        if ($inputMode === 'batch') {
            if ($batchQtyRaw === null || ! is_scalar($batchQtyRaw)
                || preg_match('/^\d+$/', trim((string) $batchQtyRaw)) !== 1
                || (int) $batchQtyRaw <= 0 || (int) $batchQtyRaw > 1000000 || strlen(trim((string) $batchQtyRaw)) > 7) {
                $errors['batch_qty'] = 'Qty Batch wajib berupa bilangan bulat lebih dari nol pada mode Per Batch.';
            } else {
                $batchQty = (int) $batchQtyRaw;
            }
        } elseif ($batchQtyRaw !== null && (! is_scalar($batchQtyRaw) || (trim((string) $batchQtyRaw) !== '' && (int) $batchQtyRaw !== 1))) {
            $errors['batch_qty'] = 'Qty Batch hanya dipakai pada mode Per Batch. Pada mode Per 1 PCS takaran tidak dibagi batch.';
        }
        foreach (['levels', 'items', 'qc_items'] as $group) {
            if (isset($input[$group]) && ! is_array($input[$group])) {
                $errors[$group] ??= 'Data ' . $group . ' BOM tidak valid.';
            }
            foreach (is_array($input[$group] ?? null) ? array_keys($input[$group]) : [] as $levelKey) {
                if (! in_array((int) $levelKey, [1, 2, 3], true) || (string) $levelKey !== (string) (int) $levelKey) {
                    $errors[$group . '[' . $levelKey . ']'] ??= 'Master BOM hanya Level 1, 2, dan 3.';
                }
            }
        }
        $levelsInput = is_array($input['levels'] ?? null) ? $input['levels'] : [];
        $itemsInput = is_array($input['items'] ?? null) ? $input['items'] : [];
        $qcItemsInput = is_array($input['qc_items'] ?? null) ? $input['qc_items'] : [];
        $levels = [];

        foreach (self::LEVEL_NAMES as $levelNo => $levelName) {
            $overheadInput = $levelsInput[$levelNo]['overhead_utility_rate'] ?? 0;
            $overheadRaw = is_scalar($overheadInput) ? str_replace(',', '.', trim((string) $overheadInput)) : '';
            if (preg_match('/^0+(\.0+)?$/', $overheadRaw) !== 1) {
                $errors['levels[' . $levelNo . '][overhead_utility_rate]'] = 'Tarif overhead preset level ' . $levelNo . ' tidak dipakai. Overhead hanya dari meter item JASA, jadi nilainya harus 0.';
            }
            $overheadRaw = '0';

            $rows = [];
            foreach ((is_array($itemsInput[$levelNo] ?? null) ? $itemsInput[$levelNo] : []) as $rowIndex => $row) {
                if (is_array($row)) {
                    $rows[] = $row + ['_section' => 'component', '_index' => $rowIndex];
                }
            }
            foreach ((is_array($qcItemsInput[$levelNo] ?? null) ? $qcItemsInput[$levelNo] : []) as $rowIndex => $row) {
                if (is_array($row)) {
                    $rows[] = $row + ['_section' => 'qc', '_index' => $rowIndex];
                }
            }

            $seen = [];
            $cleanRows = [];
            $productionRows = 0;
            if (count($rows) > 200) {
                $errors['items[' . $levelNo . ']'] = 'Jumlah item level ' . $levelNo . ' terlalu banyak.';
            }
            foreach ($rows as $row) {
                // Nama input persis baris ini, untuk kunci error field.
                $rowField = (($row['_section'] ?? '') === 'qc' ? 'qc_items' : 'items')
                    . '[' . $levelNo . '][' . ($row['_index'] ?? 0) . ']';
                if (empty($row['item_id'])) {
                    if (array_filter($row, static fn ($value, $key): bool => $key !== '_section' && $key !== '_index' && $value !== '' && $value !== null && $value !== '0' && $value !== 0, ARRAY_FILTER_USE_BOTH) !== []) {
                        $errors[$rowField . '[item_id]'] ??= 'Item level ' . $levelNo . ' wajib dipilih bila takarannya diisi.';
                    }
                    continue;
                }
                try {
                    $itemId = D3ValidationHelper::positiveInt($row['item_id'], $rowField . '[item_id]', 'Item level ' . $levelNo);
                } catch (DomainValidationException $e) {
                    $errors[$rowField . '[item_id]'] ??= $e->getMessage();
                    continue;
                }
                if (isset($seen[$itemId])) {
                    $errors[$rowField . '[item_id]'] ??= 'Item yang sama tidak boleh dobel dalam level ' . $levelNo . '.';
                    continue;
                }
                $seen[$itemId] = true;
                $item = $this->db->table('items')->select('items.*, units.code AS unit_code')->join('units', 'units.id = items.unit_id')->where('items.id', $itemId)->get()->getRowArray();
                if ($item === null || ! self::boolValue($item['is_active'])) {
                    $errors[$rowField . '[item_id]'] ??= 'Item level ' . $levelNo . ' tidak ditemukan atau sudah tidak aktif.';
                    continue;
                }
                if (! in_array($item['item_type'], ['RM', 'JASA', 'QC_CONSUMABLE'], true)) {
                    $errors[$rowField . '[item_id]'] ??= 'Level ' . $levelNo . ' hanya boleh memakai bahan baku, jasa utilitas, atau Perlengkapan QC.';
                    continue;
                }
                if (($row['_section'] ?? '') === 'qc' && $item['item_type'] !== 'QC_CONSUMABLE') {
                    $errors[$rowField . '[item_id]'] ??= 'Bagian Perlengkapan QC level ' . $levelNo . ' hanya boleh memakai item Perlengkapan QC.';
                    continue;
                }

                if ($item['item_type'] === 'QC_CONSUMABLE') {
                    $usageBasis = strtoupper(trim((string) ($row['usage_basis'] ?? self::USAGE_BASIS_PER_INSPECTION)));
                    if (! in_array($usageBasis, [self::USAGE_BASIS_PER_INSPECTION, self::USAGE_BASIS_PER_BATCH], true)) {
                        $errors[$rowField . '[usage_basis]'] ??= 'Dasar takaran Perlengkapan QC ' . $item['code'] . ' harus per pemeriksaan atau per batch.';
                        continue;
                    }
                    try {
                        $qtyRaw = D3ValidationHelper::decimal($row['qty_standard'] ?? $row['qty_per_unit'] ?? '', $rowField . '[qty_standard]', 'Takaran standar Perlengkapan QC ' . $item['code'], 4, false, false, (string) ($item['unit_code'] ?? ''));
                        $reserveRaw = D3ValidationHelper::decimal($row['qty_reserve'] ?? $row['qty_reserve_per_unit'] ?? '0', $rowField . '[qty_reserve]', 'Cadangan Perlengkapan QC ' . $item['code'], 4, true, false, (string) ($item['unit_code'] ?? ''));
                    } catch (DomainValidationException $e) {
                        $failedField = array_key_first($e->getErrors());
                        $errors[is_string($failedField) ? $failedField : $rowField . '[qty_standard]'] ??= $e->getMessage();
                        continue;
                    }
                    $cleanRows[] = [
                        'item_id'              => $itemId,
                        'qty_per_unit'         => self::decimal($qtyRaw, 4),
                        'usage_basis'          => $usageBasis,
                        'reserve_pct'          => '0.00',
                        'qty_reserve_per_unit' => self::decimal($reserveRaw, 4),
                    ];
                    continue;
                }

                $productionRows++;
                try {
                    $qtyRaw = D3ValidationHelper::decimal($row['qty_per_unit'] ?? '', $rowField . '[qty_per_unit]', 'Takaran item ' . $item['code'], 4, false);
                } catch (DomainValidationException $e) {
                    $errors[$rowField . '[qty_per_unit]'] ??= $e->getMessage();
                    continue;
                }
                $qtyDec = self::decimal($qtyRaw, 4);
                if ($inputMode === 'batch' && $batchQty > 1) {
                    // Bagi per batch ke per 1 PCS dengan bcmath, bulat
                    // setengah ke atas pada 4 desimal.
                    $qtyDec = bcadd(bcdiv($qtyRaw, (string) $batchQty, 8), '0.00005', 4);
                    if (bccomp($qtyDec, '0.0000', 4) <= 0) {
                        $errors[$rowField . '[qty_per_unit]'] ??= 'Takaran item ' . $item['code'] . ' per 1 PCS setelah dibagi Batch (' . $batchQty . ') terlalu kecil (< 0,0001).';
                        continue;
                    }
                }
                try {
                    $resRaw = D3ValidationHelper::decimal($row['reserve_pct'] ?? '0', $rowField . '[reserve_pct]', 'Persen cadangan item ' . $item['code'], 2, true, false, null, '100.00');
                } catch (DomainValidationException) {
                    $errors[$rowField . '[reserve_pct]'] ??= 'Persen cadangan item ' . $item['code'] . ' harus antara 0 sampai 100 dengan maksimal 2 angka di belakang koma.';
                    continue;
                }
                if ($item['item_type'] === 'JASA' && bccomp($resRaw, '0', 2) !== 0) {
                    $errors[$rowField . '[reserve_pct]'] ??= 'Item JASA ' . $item['code'] . ' tidak memakai cadangan, persen cadangannya harus 0.';
                    continue;
                }
                $resPct = $item['item_type'] === 'JASA' ? '0.00' : self::decimal($resRaw, 2);
                $qtyResPerUnit = bccomp($resPct, '0.00', 2) > 0
                    ? bcmul($qtyDec, bcdiv($resPct, '100', 4), 4)
                    : '0.0000';
                $cleanRows[] = [
                    'item_id'              => $itemId,
                    'qty_per_unit'         => $qtyDec,
                    'usage_basis'          => self::USAGE_BASIS_PER_UNIT,
                    'reserve_pct'          => $resPct,
                    'qty_reserve_per_unit' => $qtyResPerUnit,
                ];
            }
            if ($productionRows === 0) {
                $errors['items[' . $levelNo . ']'] ??= 'Level ' . $levelNo . ' ' . $levelName . ' wajib punya minimal satu bahan baku atau jasa utilitas.';
            }
            $levels[$levelNo] = ['overhead_utility_rate' => self::decimal($overheadRaw, 2), 'items' => $cleanRows];
        }
        return [[
            'item_fg_id' => $itemFgId,
            'notes' => $notes,
            'is_active' => array_key_exists('is_active', $input) ? D3ValidationHelper::strictBool($input['is_active'], 'is_active', 'Status aktif') : ($old !== null ? self::boolValue($old['is_active']) : true),
            'levels' => $levels,
        ], $errors];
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