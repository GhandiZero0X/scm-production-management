<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\D3\HppEstimateServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Repositories\ItemSellingPriceRepositoryInterface;
use App\Modules\D1\Repositories\PgItemSellingPriceRepository;
use Config\Services;
use Throwable;

class ItemSellingPriceService
{
    /**
     * SRS Tabel 2.3 (UC-03): admin_master CRUD, sales..logistics R, manajemen -.
     *
     * @var list<string>
     */
    public const READ_ROLES = [
        'admin_master',
        'sales',
        'manager_sales',
        'ppic_manager',
        'production',
        'warehouse',
        'qc_inspector',
        'logistics',
    ];

    /**
     * @var list<string>
     */
    public const WRITE_ROLES = ['admin_master'];

    private ItemSellingPriceRepositoryInterface $repo;
    private HppEstimateServiceInterface $hppEstimate;
    private AuditLogServiceInterface $auditLog;

    public function __construct(
        ?ItemSellingPriceRepositoryInterface $repo = null,
        ?HppEstimateServiceInterface $hppEstimate = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->repo        = $repo ?? new PgItemSellingPriceRepository();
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

        $rows     = $this->repo->search($filters);
        $hppCache = [];

        foreach ($rows as &$row) {
            $itemId = (int) ($row['item_id'] ?? 0);
            if (! array_key_exists($itemId, $hppCache)) {
                $hppCache[$itemId] = $this->fetchSafeUnitHpp($itemId);
            }

            $hppData                     = $hppCache[$itemId];
            $row['has_active_bom']       = $hppData['has_active_bom'];
            $row['estimated_hpp_unit']   = $hppData['estimated_hpp_per_unit'];
            $row['normal_selling_price'] = $hppData['estimated_hpp_per_unit'] !== null
                ? self::calculateNormalSellingPrice($hppData['estimated_hpp_per_unit'], (string) $row['standard_margin_pct'])
                : null;
        }

        return $rows;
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
     * Formula: Estimasi HPP dasar * (1 + standard_margin_pct / 100), dibulatkan skala 2 (bcmath).
     */
    public static function calculateNormalSellingPrice(string $unitHpp, string $standardMarginPct): string
    {
        $hpp    = bcadd($unitHpp, '0', 6);
        $margin = bcadd($standardMarginPct, '0', 6);
        $factor = bcadd('1', bcdiv($margin, '100', 6), 6);

        return PricingMathHelper::bcRound(bcmul($hpp, $factor, 6), 2);
    }

    /**
     * Pratinjau Harga Jual Normal & Floor Price memakai Service Contract D3 API-19.
     *
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function previewForItem(int $itemId, ?string $marginPct = null, array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        $item = $this->repo->findItemById($itemId);
        if ($item === null || ! PricingMathHelper::toBool($item['is_active'] ?? false) || ($item['item_type'] ?? '') !== 'FG') {
            throw DomainValidationException::unprocessable(
                'VAL-018',
                'Item harus aktif dan bertipe Barang Jadi (FG).'
            );
        }

        $activeMarginRow = $this->repo->findActiveByItemId($itemId);
        $usedMargin      = $marginPct !== null && trim($marginPct) !== ''
            ? PricingMathHelper::normalizeDecimal(
                $marginPct,
                2,
                'VAL-018',
                'Margin jual standar harus berupa angka lebih dari 0 dan tidak lebih kecil dari margin minimum.'
            )
            : ($activeMarginRow !== null ? (string) $activeMarginRow['standard_margin_pct'] : '0.00');

        $minMarginPct = $this->repo->findMaxActiveMinMarginForItem($itemId);
        $hppInfo      = $this->fetchSafeUnitHpp($itemId);

        $hppUnit     = $hppInfo['estimated_hpp_per_unit'];
        $normalPrice = ($hppUnit !== null && bccomp($usedMargin, '0.00', 2) > 0)
            ? self::calculateNormalSellingPrice($hppUnit, $usedMargin)
            : null;
        $floorPrice  = ($hppUnit !== null && $minMarginPct !== null)
            ? self::calculateNormalSellingPrice($hppUnit, $minMarginPct)
            : null;

        return [
            'item_id'                => $itemId,
            'item_code'              => $item['code'],
            'item_name'              => $item['name'],
            'unit_code'              => $item['unit_code'] ?? 'PCS',
            'has_active_bom'         => $hppInfo['has_active_bom'],
            'estimated_hpp_per_unit' => $hppUnit,
            'standard_margin_pct'    => $usedMargin,
            'min_margin_pct'         => $minMarginPct,
            'floor_price'            => $floorPrice,
            'normal_selling_price'   => $normalPrice,
        ];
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
            $itemId = (int) $validated['item_id'];
            $this->repo->lockItemPricingRows($itemId);

            $oldActive = $this->repo->findActiveByItemId($itemId);
            if ($validated['is_active'] && $oldActive !== null) {
                $this->repo->deactivateActiveByItemId($itemId);
            }

            $newId = $this->repo->insert([
                'item_id'             => $itemId,
                'standard_margin_pct' => $validated['standard_margin_pct'],
                'effective_date'      => $validated['effective_date'],
                'is_active'           => $validated['is_active'],
                'created_by'          => $resolved['user_id'] > 0 ? $resolved['user_id'] : 1,
            ]);

            $created = $this->repo->findById($newId) ?? [
                'id'                  => $newId,
                'item_id'             => $itemId,
                'standard_margin_pct' => $validated['standard_margin_pct'],
                'effective_date'      => $validated['effective_date'],
                'is_active'           => $validated['is_active'],
            ];

            $label = trim((string) ($created['item_code'] ?? ('FG#' . $itemId))) . ' (' . $validated['standard_margin_pct'] . '%)';
            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'CREATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'item_selling_prices',
                'entity_id'      => $newId,
                'entity_label'   => $label,
                'old_values'     => $oldActive,
                'new_values'     => $created,
                'payload'        => ['replaced_active_id' => $oldActive['id'] ?? null],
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
            throw DomainValidationException::notFound('VAL-004', 'Data margin jual standar tidak ditemukan.');
        }

        if (! isset($input['item_id']) || (int) $input['item_id'] <= 0) {
            $input['item_id'] = (int) $existing['item_id'];
        }

        $validated = $this->validatePayload($input);

        return $this->repo->transaction(function () use ($id, $existing, $validated, $resolved): array {
            $itemId = (int) $validated['item_id'];
            $this->repo->lockItemPricingRows($itemId);

            if ($validated['is_active']) {
                $this->repo->deactivateActiveByItemId($itemId, $id);
            }

            $this->repo->update($id, [
                'item_id'             => $itemId,
                'standard_margin_pct' => $validated['standard_margin_pct'],
                'effective_date'      => $validated['effective_date'],
                'is_active'           => $validated['is_active'],
            ]);

            $updated = $this->repo->findById($id) ?? array_merge($existing, $validated);
            $label   = trim((string) ($updated['item_code'] ?? ('FG#' . $itemId))) . ' (' . $validated['standard_margin_pct'] . '%)';

            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'UPDATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'item_selling_prices',
                'entity_id'      => $id,
                'entity_label'   => $label,
                'old_values'     => $existing,
                'new_values'     => $updated,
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
        $this->assertCanWrite($resolved['role_code']);

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data margin jual standar tidak ditemukan.');
        }

        $targetActive = ! PricingMathHelper::toBool($existing['is_active'] ?? false);

        return $this->repo->transaction(function () use ($id, $existing, $targetActive, $resolved): bool {
            $itemId = (int) $existing['item_id'];
            $this->repo->lockItemPricingRows($itemId);

            if ($targetActive) {
                $maxMinMargin = $this->repo->findMaxActiveMinMarginForItem($itemId);
                if ($maxMinMargin !== null && bccomp((string) $existing['standard_margin_pct'], $maxMinMargin, 2) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-018',
                        'Margin jual standar harus berupa angka lebih dari 0 dan tidak lebih kecil dari margin minimum.'
                    );
                }
                $this->repo->deactivateActiveByItemId($itemId, $id);
            }

            $this->repo->update($id, [
                'item_id'             => $itemId,
                'standard_margin_pct' => (string) $existing['standard_margin_pct'],
                'effective_date'      => (string) $existing['effective_date'],
                'is_active'           => $targetActive,
            ]);

            $updated = $this->repo->findById($id) ?? array_merge($existing, ['is_active' => $targetActive]);
            $label   = trim((string) ($existing['item_code'] ?? ('FG#' . $itemId))) . ' (' . $existing['standard_margin_pct'] . '%)';

            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => $targetActive ? 'UPDATE' : 'DEACTIVATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'item_selling_prices',
                'entity_id'      => $id,
                'entity_label'   => $label,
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
     * @param array<string, mixed> $actor
     */
    public function deactivate(int $id, array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanWrite($resolved['role_code']);

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data margin jual standar tidak ditemukan.');
        }

        if (PricingMathHelper::toBool($existing['is_active'] ?? false)) {
            $this->toggleStatus($id, $actor);
        }

        return [
            'id'          => $id,
            'is_active'   => false,
            'deactivated' => true,
        ];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{item_id: int, standard_margin_pct: string, effective_date: string, is_active: bool}
     */
    private function validatePayload(array $input): array
    {
        $itemId = (int) ($input['item_id'] ?? 0);
        if ($itemId <= 0) {
            throw DomainValidationException::unprocessable('VAL-018', 'Item Barang Jadi (FG) wajib dipilih.');
        }

        $item = $this->repo->findItemById($itemId);
        if ($item === null || ! PricingMathHelper::toBool($item['is_active'] ?? false) || ($item['item_type'] ?? '') !== 'FG') {
            throw DomainValidationException::unprocessable(
                'VAL-018',
                'Margin jual standar hanya dapat diatur untuk item aktif bertipe Barang Jadi (FG).'
            );
        }

        $margin = PricingMathHelper::normalizeDecimal(
            $input['standard_margin_pct'] ?? '',
            2,
            'VAL-018',
            'Margin jual standar harus berupa angka lebih dari 0 dan tidak lebih kecil dari margin minimum.'
        );

        if (bccomp($margin, '0.00', 2) <= 0 || bccomp($margin, '999.99', 2) > 0) {
            throw DomainValidationException::unprocessable(
                'VAL-018',
                'Margin jual standar harus berupa angka lebih dari 0 dan tidak lebih kecil dari margin minimum.'
            );
        }

        $isActive     = PricingMathHelper::toBool($input['is_active'] ?? true);
        $maxMinMargin = $this->repo->findMaxActiveMinMarginForItem($itemId);
        if ($isActive && $maxMinMargin !== null && bccomp($margin, $maxMinMargin, 2) < 0) {
            throw DomainValidationException::unprocessable(
                'VAL-018',
                'Margin jual standar harus berupa angka lebih dari 0 dan tidak lebih kecil dari margin minimum.'
            );
        }

        $effectiveDate = trim((string) ($input['effective_date'] ?? \App\Libraries\AppClock::todayWib()));
        if ($effectiveDate === '') {
            $effectiveDate = \App\Libraries\AppClock::todayWib();
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveDate) !== 1) {
            throw DomainValidationException::unprocessable('VAL-002', 'Format tanggal berlaku harus YYYY-MM-DD.');
        }

        return [
            'item_id'             => $itemId,
            'standard_margin_pct' => $margin,
            'effective_date'      => $effectiveDate,
            'is_active'           => $isActive,
        ];
    }

    /**
     * @return array{has_active_bom: bool, estimated_hpp_per_unit: string|null}
     */
    private function fetchSafeUnitHpp(int $itemId): array
    {
        try {
            $result = $this->hppEstimate->getLatestUnitHpp($itemId);
            $raw    = $result['estimated_hpp_per_unit'] ?? null;
            if ($raw === null || $raw === '') {
                return ['has_active_bom' => false, 'estimated_hpp_per_unit' => null];
            }

            return [
                'has_active_bom'         => true,
                'estimated_hpp_per_unit' => bcadd((string) $raw, '0', 2),
            ];
        } catch (Throwable) {
            return ['has_active_bom' => false, 'estimated_hpp_per_unit' => null];
        }
    }

    private function assertCanRead(string $roleCode): void
    {
        if (! in_array($roleCode, self::READ_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-019',
                'Anda tidak memiliki hak akses untuk aksi ini.'
            );
        }
    }

    private function assertCanWrite(string $roleCode): void
    {
        if (! in_array($roleCode, self::WRITE_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-019',
                'Anda tidak memiliki hak akses untuk aksi ini.'
            );
        }
    }
}
