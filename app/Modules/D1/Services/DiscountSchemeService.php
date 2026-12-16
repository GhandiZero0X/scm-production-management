<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\D3\HppEstimateServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Repositories\DiscountSchemeRepositoryInterface;
use App\Modules\D1\Repositories\PgDiscountSchemeRepository;
use Config\Services;
use Throwable;

class DiscountSchemeService
{
    /**
     * SRS Tabel 2.3 (UC-05): admin_master (CRUD), manager_so (CRU), sales (R).
     *
     * @var list<string>
     */
    public const READ_ROLES = ['admin_master', 'manager_so', 'sales'];

    /**
     * @var list<string>
     */
    public const WRITE_ROLES = ['admin_master', 'manager_so'];

    /**
     * @var list<string>
     */
    public const DELETE_ROLES = ['admin_master'];

    /**
     * @var list<string>
     */
    public const VALID_METHODS = ['PROGRESIF', 'ALL_UNIT'];

    /**
     * @var list<string>
     */
    public const VALID_DANGER_ACTIONS = ['AUTO_CAP', 'HARD_BLOCK'];

    private DiscountSchemeRepositoryInterface $repo;
    private HppEstimateServiceInterface $hppEstimate;
    private AuditLogServiceInterface $auditLog;

    public function __construct(
        ?DiscountSchemeRepositoryInterface $repo = null,
        ?HppEstimateServiceInterface $hppEstimate = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->repo        = $repo ?? new PgDiscountSchemeRepository();
        $this->hppEstimate = $hppEstimate ?? Services::hppEstimate();
        $this->auditLog    = $auditLog ?? Services::auditLog();
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $actor
     *
     * @return list<array<string, mixed>>
     */
    public function list(array $filters = [], array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        return $this->repo->search($filters);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listActiveFgItems(array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        return $this->repo->listActiveFgItems();
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id, array $actor = []): ?array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        return $this->repo->findById($id);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function create(array $input, array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanWrite($resolved['role_code']);

        $validated = $this->validatePayload($input);

        return $this->repo->transaction(function () use ($validated, $resolved): array {
            $newId   = $this->repo->insert($validated);
            $created = $this->repo->findById($newId) ?? array_merge(['id' => $newId], $validated);

            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'CREATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'discount_schemes',
                'entity_id'      => $newId,
                'entity_label'   => $validated['name'],
                'old_values'     => null,
                'new_values'     => $created,
                'payload'        => [
                    'method'             => $validated['method'],
                    'danger_zone_action' => $validated['danger_zone_action'],
                    'tier_count'         => count($validated['tiers']),
                ],
                'user_id'        => $resolved['user_id'] > 0 ? $resolved['user_id'] : null,
                'actor_username' => $resolved['actor_username'],
                'role_code'      => $resolved['role_code'] !== '' ? $resolved['role_code'] : null,
            ]);

            return $created;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function update(int $id, array $input, array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanWrite($resolved['role_code']);

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data skema diskon tidak ditemukan.');
        }

        $validated = $this->validatePayload($input);

        return $this->repo->transaction(function () use ($id, $existing, $validated, $resolved): array {
            $this->repo->update($id, $validated);
            $updated = $this->repo->findById($id) ?? array_merge($existing, $validated);

            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'UPDATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'discount_schemes',
                'entity_id'      => $id,
                'entity_label'   => $validated['name'],
                'old_values'     => $existing,
                'new_values'     => $updated,
                'payload'        => [
                    'method'             => $validated['method'],
                    'danger_zone_action' => $validated['danger_zone_action'],
                    'tier_count'         => count($validated['tiers']),
                ],
                'user_id'        => $resolved['user_id'] > 0 ? $resolved['user_id'] : null,
                'actor_username' => $resolved['actor_username'],
                'role_code'      => $resolved['role_code'] !== '' ? $resolved['role_code'] : null,
            ]);

            return $updated;
        });
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function toggleStatus(int $id, array $actor = []): bool
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanDeleteOrDeactivate($resolved['role_code']);

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data skema diskon tidak ditemukan.');
        }

        $targetActive = ! PricingMathHelper::toBool($existing['is_active'] ?? false);

        return $this->repo->transaction(function () use ($id, $existing, $targetActive, $resolved): bool {
            if ($targetActive) {
                $itemId         = $existing['item_id'] !== null ? (int) $existing['item_id'] : null;
                $activeStdMargin = $this->repo->findMinActiveStandardMarginForScope($itemId);
                if ($activeStdMargin !== null && bccomp((string) $existing['min_margin_pct'], $activeStdMargin, 2) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-026',
                        'Margin minimum tidak boleh lebih besar dari Margin Jual Standar aktif.'
                    );
                }
            }

            $this->repo->update($id, [
                'name'               => (string) $existing['name'],
                'item_id'            => $existing['item_id'] !== null ? (int) $existing['item_id'] : null,
                'method'             => (string) $existing['method'],
                'min_margin_pct'     => (string) $existing['min_margin_pct'],
                'danger_zone_action' => (string) $existing['danger_zone_action'],
                'tiers'              => (array) ($existing['tiers'] ?? []),
                'is_active'          => $targetActive,
            ]);

            $updated = $this->repo->findById($id) ?? array_merge($existing, ['is_active' => $targetActive]);

            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => $targetActive ? 'UPDATE' : 'DEACTIVATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'discount_schemes',
                'entity_id'      => $id,
                'entity_label'   => (string) $existing['name'],
                'old_values'     => $existing,
                'new_values'     => $updated,
                'user_id'        => $resolved['user_id'] > 0 ? $resolved['user_id'] : null,
                'actor_username' => $resolved['actor_username'],
                'role_code'      => $resolved['role_code'] !== '' ? $resolved['role_code'] : null,
            ]);

            return $targetActive;
        });
    }

    /**
     * BR-01: Skema yang sudah dipakai pada sales_order_items hanya dinonaktifkan.
     *
     * @param array<string, mixed> $actor
     *
     * @return array{id: int, deleted: bool, deactivated: bool, used_in_transactions: bool}
     */
    public function delete(int $id, array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanDeleteOrDeactivate($resolved['role_code']);

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data skema diskon tidak ditemukan.');
        }

        return $this->repo->transaction(function () use ($id, $existing, $resolved): array {
            $usedInSo = $this->repo->isReferencedInSalesOrderItems($id);

            if ($usedInSo) {
                $this->repo->update($id, [
                    'name'               => (string) $existing['name'],
                    'item_id'            => $existing['item_id'] !== null ? (int) $existing['item_id'] : null,
                    'method'             => (string) $existing['method'],
                    'min_margin_pct'     => (string) $existing['min_margin_pct'],
                    'danger_zone_action' => (string) $existing['danger_zone_action'],
                    'tiers'              => (array) ($existing['tiers'] ?? []),
                    'is_active'          => false,
                ]);

                $updated = $this->repo->findById($id) ?? array_merge($existing, ['is_active' => false]);
                $this->auditLog->record([
                    'event_category' => 'MASTER',
                    'domain_code'    => 'D1',
                    'action'         => 'DEACTIVATE',
                    'status'         => 'SUCCESS',
                    'entity_type'    => 'discount_schemes',
                    'entity_id'      => $id,
                    'entity_label'   => (string) $existing['name'],
                    'old_values'     => $existing,
                    'new_values'     => $updated,
                    'payload'        => ['reason' => 'used_in_sales_order_items'],
                    'user_id'        => $resolved['user_id'] > 0 ? $resolved['user_id'] : null,
                    'actor_username' => $resolved['actor_username'],
                    'role_code'      => $resolved['role_code'] !== '' ? $resolved['role_code'] : null,
                ]);

                return [
                    'id'                   => $id,
                    'deleted'              => false,
                    'deactivated'          => true,
                    'used_in_transactions' => true,
                ];
            }

            $this->repo->delete($id);
            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'DEACTIVATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'discount_schemes',
                'entity_id'      => $id,
                'entity_label'   => (string) $existing['name'],
                'old_values'     => $existing,
                'new_values'     => null,
                'payload'        => ['hard_deleted' => true],
                'user_id'        => $resolved['user_id'] > 0 ? $resolved['user_id'] : null,
                'actor_username' => $resolved['actor_username'],
                'role_code'      => $resolved['role_code'] !== '' ? $resolved['role_code'] : null,
            ]);

            return [
                'id'                   => $id,
                'deleted'              => true,
                'deactivated'          => false,
                'used_in_transactions' => false,
            ];
        });
    }

    /**
     * Kalkulasi Floor Price & Diskon Maksimal Aman murni memakai bcmath (TC-D1-02-3).
     *
     * @return array{
     *   hpp_per_unit: string,
     *   normal_price: string,
     *   min_margin_pct: string,
     *   floor_price: string,
     *   max_safe_discount_amount: string,
     *   max_safe_discount_pct: string,
     *   max_breakeven_discount_pct: string
     * }
     */
    public static function calculateProtectionMetrics(
        string $hppPerUnit,
        string $normalPrice,
        string $minMarginPct
    ): array {
        $hpp       = bcadd($hppPerUnit, '0', 2);
        $normal    = bcadd($normalPrice, '0', 2);
        $minMargin = bcadd($minMarginPct, '0', 2);

        $floorFactor = bcadd('1', bcdiv($minMargin, '100', 6), 6);
        $floorPrice  = PricingMathHelper::bcRound(bcmul($hpp, $floorFactor, 6), 2);

        $maxSafeAmount = '0.00';
        $maxSafePct    = '0.00';
        if (bccomp($normal, $floorPrice, 2) > 0 && bccomp($normal, '0.00', 2) > 0) {
            $maxSafeAmount = bcsub($normal, $floorPrice, 2);
            $maxSafePct    = PricingMathHelper::bcRound(
                bcmul(bcdiv($maxSafeAmount, $normal, 8), '100', 8),
                2
            );
        }

        $maxBreakevenPct = '0.00';
        if (bccomp($normal, $hpp, 2) > 0 && bccomp($normal, '0.00', 2) > 0) {
            $breakevenDiff   = bcsub($normal, $hpp, 2);
            $maxBreakevenPct = PricingMathHelper::bcRound(
                bcmul(bcdiv($breakevenDiff, $normal, 8), '100', 8),
                2
            );
        }

        return [
            'hpp_per_unit'               => $hpp,
            'normal_price'               => $normal,
            'min_margin_pct'             => $minMargin,
            'floor_price'                => $floorPrice,
            'max_safe_discount_amount'   => $maxSafeAmount,
            'max_safe_discount_pct'      => $maxSafePct,
            'max_breakeven_discount_pct' => $maxBreakevenPct,
        ];
    }

    /**
     * Helper simulasi cepat untuk layar & API.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function simulate(array $input, array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        $minMarginPct = PricingMathHelper::normalizeDecimal(
            $input['min_margin_pct'] ?? '0',
            2,
            'VAL-026',
            'Margin minimum harus berupa angka dan tidak boleh negatif.'
        );
        if (bccomp($minMarginPct, '0.00', 2) < 0) {
            throw DomainValidationException::unprocessable(
                'VAL-026',
                'Margin minimum harus berupa angka dan tidak boleh negatif.'
            );
        }

        $itemId = isset($input['item_id']) && $input['item_id'] !== '' ? (int) $input['item_id'] : null;

        $hppRaw = $input['hpp_per_unit'] ?? null;
        if (($hppRaw === null || trim((string) $hppRaw) === '') && $itemId !== null && $itemId > 0) {
            try {
                $hppResp = $this->hppEstimate->getLatestUnitHpp($itemId);
                $hppRaw  = $hppResp['estimated_hpp_per_unit'] ?? null;
            } catch (Throwable) {
                $hppRaw = null;
            }
        }
        $hppPerUnit = ($hppRaw !== null && trim((string) $hppRaw) !== '')
            ? PricingMathHelper::normalizeDecimal($hppRaw, 2, 'VAL-002', 'HPP per unit tidak valid.')
            : '7000.00';

        $normalRaw = $input['normal_price'] ?? null;
        if ($normalRaw !== null && trim((string) $normalRaw) !== '') {
            $normalPrice = PricingMathHelper::normalizeDecimal($normalRaw, 2, 'VAL-002', 'Harga jual normal tidak valid.');
        } else {
            $stdMarginRaw = $input['standard_margin_pct'] ?? null;
            if (($stdMarginRaw === null || trim((string) $stdMarginRaw) === '') && ($itemId === null || $itemId <= 0)) {
                $normalPrice = '10000.00';
            } else {
                if ($stdMarginRaw === null || trim((string) $stdMarginRaw) === '') {
                    $stdMarginRaw = $this->repo->findMinActiveStandardMarginForScope($itemId) ?? '40.00';
                }
                $stdMargin   = PricingMathHelper::normalizeDecimal($stdMarginRaw, 2, 'VAL-018', 'Margin standar tidak valid.');
                $normalPrice = ItemSellingPriceService::calculateNormalSellingPrice($hppPerUnit, $stdMargin);
            }
        }

        $metrics = self::calculateProtectionMetrics($hppPerUnit, $normalPrice, $minMarginPct);

        // Simulasi opsional jika qty_base dan tiers dikirimkan
        $qtyRaw = $input['qty_base'] ?? null;
        $tiers  = $input['tiers'] ?? null;
        $method = strtoupper(trim((string) ($input['method'] ?? 'PROGRESIF')));

        if ($qtyRaw !== null && trim((string) $qtyRaw) !== '' && is_array($tiers) && $tiers !== []) {
            $qtyBase = PricingMathHelper::normalizeDecimal($qtyRaw, 4, 'VAL-002', 'Kuantitas simulasi tidak valid.');
            if (bccomp($qtyBase, '0.0000', 4) > 0 && in_array($method, self::VALID_METHODS, true)) {
                $normalizedTiers = $this->validateAndNormalizeTiers($tiers);
                $tierSim         = $this->evaluateTierDiscount($qtyBase, $normalPrice, $method, $normalizedTiers);
                $netUnit         = $tierSim['net_unit_price'];

                $zone = 'AMAN';
                if (bccomp($netUnit, $hppPerUnit, 2) < 0) {
                    $zone = 'BAHAYA';
                } elseif (bccomp($netUnit, $metrics['floor_price'], 2) < 0) {
                    $zone = 'PERINGATAN';
                }

                $metrics['qty_base']       = $qtyBase;
                $metrics['gross_amount']   = $tierSim['gross_amount'];
                $metrics['total_discount'] = $tierSim['total_discount'];
                $metrics['net_amount']     = $tierSim['net_amount'];
                $metrics['net_unit_price'] = $netUnit;
                $metrics['hpp_zone']       = $zone;
            }
        }

        return $metrics;
    }

    /**
     * Validasi server menyeluruh untuk DiscountScheme (VAL-016, VAL-024..027).
     *
     * @param array<string, mixed> $input
     *
     * @return array{
     *   name: string,
     *   item_id: int|null,
     *   method: string,
     *   min_margin_pct: string,
     *   danger_zone_action: string,
     *   tiers: list<array{tier_order: int, min_qty: string, max_qty: string|null, discount_pct: string}>,
     *   is_active: bool
     * }
     */
    private function validatePayload(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Nama skema diskon wajib diisi.');
        }
        if (mb_strlen($name) > 120) {
            throw DomainValidationException::unprocessable('VAL-002', 'Nama skema diskon maksimal 120 karakter.');
        }

        $rawItemId = $input['item_id'] ?? null;
        $itemId    = ($rawItemId !== null && $rawItemId !== '' && (int) $rawItemId > 0)
            ? (int) $rawItemId
            : null;

        if ($itemId !== null) {
            $item = $this->repo->findItemById($itemId);
            if ($item === null || ! PricingMathHelper::toBool($item['is_active'] ?? false) || ($item['item_type'] ?? '') !== 'FG') {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Cakupan item skema diskon harus berupa Barang Jadi (FG) yang aktif.'
                );
            }
        }

        $method = strtoupper(trim((string) ($input['method'] ?? '')));
        if (! in_array($method, self::VALID_METHODS, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Metode diskon harus PROGRESIF atau ALL_UNIT.'
            );
        }

        $minMarginPct = PricingMathHelper::normalizeDecimal(
            $input['min_margin_pct'] ?? '',
            2,
            'VAL-026',
            'Margin minimum harus berupa angka dan tidak boleh negatif.'
        );
        if (bccomp($minMarginPct, '0.00', 2) < 0 || bccomp($minMarginPct, '999.99', 2) > 0) {
            throw DomainValidationException::unprocessable(
                'VAL-026',
                'Margin minimum harus berupa angka dan tidak boleh negatif.'
            );
        }

        $isActive        = PricingMathHelper::toBool($input['is_active'] ?? true);
        $activeStdMargin = $this->repo->findMinActiveStandardMarginForScope($itemId);
        if ($isActive && $activeStdMargin !== null && bccomp($minMarginPct, $activeStdMargin, 2) > 0) {
            throw DomainValidationException::unprocessable(
                'VAL-026',
                'Margin minimum tidak boleh lebih besar dari Margin Jual Standar aktif.'
            );
        }

        $dangerAction = strtoupper(trim((string) ($input['danger_zone_action'] ?? '')));
        if (! in_array($dangerAction, self::VALID_DANGER_ACTIONS, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-027',
                'Aksi Zona Bahaya wajib dipilih (Auto-Cap atau Hard Block).'
            );
        }

        $rawTiers = $input['tiers'] ?? [];
        if (is_string($rawTiers)) {
            $decoded  = json_decode($rawTiers, true);
            $rawTiers = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($rawTiers)) {
            throw DomainValidationException::unprocessable('VAL-024', 'Daftar tier diskon harus berupa array.');
        }

        $tiers = $this->validateAndNormalizeTiers($rawTiers);

        return [
            'name'               => $name,
            'item_id'            => $itemId,
            'method'             => $method,
            'min_margin_pct'     => $minMarginPct,
            'danger_zone_action' => $dangerAction,
            'tiers'              => $tiers,
            'is_active'          => $isActive,
        ];
    }

    /**
     * Validasi array tiers: minimal 1 tier, discount_pct 0..100 (VAL-025),
     * min_qty >= 0, max_qty === null hanya boleh di tier terakhir,
     * terurut naik & tidak tumpang tindih (VAL-024).
     *
     * @param array<int|string, mixed> $rawTiers
     *
     * @return list<array{tier_order: int, min_qty: string, max_qty: string|null, discount_pct: string}>
     */
    private function validateAndNormalizeTiers(array $rawTiers): array
    {
        $tierList = array_values($rawTiers);
        if ($tierList === []) {
            throw DomainValidationException::unprocessable(
                'VAL-024',
                'Minimal 1 lapisan tier diskon harus diisi.'
            );
        }

        $total      = count($tierList);
        $normalized = [];
        $prevMin    = null;
        $prevMax    = null;

        foreach ($tierList as $index => $tier) {
            if (! is_array($tier)) {
                throw DomainValidationException::unprocessable('VAL-024', 'Format data tier tidak valid.');
            }

            $minQty = PricingMathHelper::normalizeDecimal(
                $tier['min_qty'] ?? '',
                4,
                'VAL-024',
                'Kuantitas minimum tier harus berupa angka tidak negatif.'
            );
            if (bccomp($minQty, '0.0000', 4) < 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-024',
                    'Kuantitas minimum tier tidak boleh negatif.'
                );
            }

            $rawMax = $tier['max_qty'] ?? null;
            $rawMaxStr = $rawMax !== null ? trim((string) $rawMax) : '';
            if (strcasecmp($rawMaxStr, 'Tanpa Batas') === 0 || $rawMaxStr === '∞') {
                $rawMaxStr = '';
            }
            $isLast = ($index === $total - 1);
            $maxQty = null;

            if ($rawMaxStr !== '') {
                $maxQty = PricingMathHelper::normalizeDecimal(
                    $rawMaxStr,
                    4,
                    'VAL-024',
                    'Kuantitas maksimum tier harus berupa angka valid.'
                );
                if (bccomp($maxQty, $minQty, 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-024',
                        'Rentang tier tidak boleh tumpang tindih.'
                    );
                }
            } elseif (! $isLast) {
                throw DomainValidationException::unprocessable(
                    'VAL-024',
                    'Rentang tier tidak boleh tumpang tindih.'
                );
            }

            $discountPct = PricingMathHelper::normalizeDecimal(
                $tier['discount_pct'] ?? '',
                2,
                'VAL-025',
                'Persentase diskon harus antara 0 dan 100.'
            );
            if (bccomp($discountPct, '0.00', 2) < 0 || bccomp($discountPct, '100.00', 2) > 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-025',
                    'Persentase diskon harus antara 0 dan 100.'
                );
            }

            if ($index > 0) {
                // Tier sebelumnya pasti memiliki max_qty non-null karena dicek di atas.
                if (
                    $prevMin === null
                    || $prevMax === null
                    || bccomp($minQty, $prevMin, 4) <= 0
                    || bccomp($minQty, $prevMax, 4) <= 0
                ) {
                    throw DomainValidationException::unprocessable(
                        'VAL-024',
                        'Rentang tier tidak boleh tumpang tindih.'
                    );
                }
            }

            $normalized[] = [
                'tier_order'   => $index + 1,
                'min_qty'      => $minQty,
                'max_qty'      => $maxQty,
                'discount_pct' => $discountPct,
            ];

            $prevMin = $minQty;
            $prevMax = $maxQty;
        }

        return $normalized;
    }

    /**
     * @param list<array{tier_order: int, min_qty: string, max_qty: string|null, discount_pct: string}> $tiers
     *
     * @return array{gross_amount: string, total_discount: string, net_amount: string, net_unit_price: string}
     */
    private function evaluateTierDiscount(string $qtyBase, string $unitPrice, string $method, array $tiers): array
    {
        $grossAmount = PricingMathHelper::bcRound(bcmul($qtyBase, $unitPrice, 6), 2);
        $totalDisc   = '0.00';

        if ($method === 'ALL_UNIT') {
            $appliedPct = '0.00';
            foreach ($tiers as $tier) {
                $geMin = bccomp($qtyBase, $tier['min_qty'], 4) >= 0;
                $leMax = $tier['max_qty'] === null || bccomp($qtyBase, $tier['max_qty'], 4) <= 0;
                if ($geMin && $leMax) {
                    $appliedPct = $tier['discount_pct'];
                }
            }
            $totalDisc = PricingMathHelper::bcRound(
                bcmul($grossAmount, bcdiv($appliedPct, '100', 6), 6),
                2
            );
        } else {
            // PROGRESIF (Graduated Tier)
            $remaining = $qtyBase;
            foreach ($tiers as $index => $tier) {
                if (bccomp($remaining, '0.0000', 4) <= 0) {
                    break;
                }
                if (bccomp($qtyBase, $tier['min_qty'], 4) < 0) {
                    break;
                }

                if ($tier['max_qty'] === null) {
                    $sliceQty = $remaining;
                } else {
                    $lowerBound = $index === 0
                        ? '0.0000'
                        : bcsub($tier['min_qty'], '1.0000', 4);
                    $capacity = bcsub($tier['max_qty'], $lowerBound, 4);
                    if (bccomp($capacity, '0.0000', 4) < 0) {
                        $capacity = '0.0000';
                    }
                    $sliceQty = bccomp($remaining, $capacity, 4) <= 0 ? $remaining : $capacity;
                }

                $sliceGross = bcmul($sliceQty, $unitPrice, 6);
                $sliceDisc  = bcmul($sliceGross, bcdiv($tier['discount_pct'], '100', 6), 6);
                $totalDisc  = bcadd($totalDisc, PricingMathHelper::bcRound($sliceDisc, 2), 2);
                $remaining  = bcsub($remaining, $sliceQty, 4);
            }
        }

        $netAmount    = bcsub($grossAmount, $totalDisc, 2);
        $netUnitPrice = bccomp($qtyBase, '0.0000', 4) > 0
            ? PricingMathHelper::bcRound(bcdiv($netAmount, $qtyBase, 6), 2)
            : '0.00';

        return [
            'gross_amount'   => $grossAmount,
            'total_discount' => $totalDisc,
            'net_amount'     => $netAmount,
            'net_unit_price' => $netUnitPrice,
        ];
    }

    private function assertCanRead(string $roleCode): void
    {
        if (! in_array($roleCode, self::READ_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-029',
                'Anda tidak memiliki hak akses untuk aksi ini.'
            );
        }
    }

    private function assertCanWrite(string $roleCode): void
    {
        if (! in_array($roleCode, self::WRITE_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-029',
                'Anda tidak memiliki hak akses untuk aksi ini.'
            );
        }
    }

    private function assertCanDeleteOrDeactivate(string $roleCode): void
    {
        if (! in_array($roleCode, self::DELETE_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-029',
                'Anda tidak memiliki hak akses untuk aksi ini.'
            );
        }
    }
}
