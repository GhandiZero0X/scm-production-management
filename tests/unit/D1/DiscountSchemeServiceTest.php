<?php

declare(strict_types=1);

use App\Contracts\D3\HppEstimateServiceInterface;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Repositories\DiscountSchemeRepositoryInterface;
use App\Modules\D1\Services\DiscountSchemeService;
use App\Modules\D1\Services\PricingMathHelper;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\InMemoryAuditLogService;

final class DiscountSchemeServiceTest extends CIUnitTestCase
{
    private function makeRepo(): DiscountSchemeRepositoryInterface
    {
        return new class implements DiscountSchemeRepositoryInterface {
            /** @var array<int, array<string, mixed>> */
            public array $items = [
                1 => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG', 'unit_id' => 1, 'unit_code' => 'PCS', 'unit_name' => 'Pieces', 'is_active' => true],
                2 => ['id' => 2, 'code' => 'RM-KTG-01', 'name' => 'Kentang Segar', 'item_type' => 'RM', 'unit_id' => 6, 'unit_code' => 'KG', 'unit_name' => 'Kilogram', 'is_active' => true],
            ];

            /** @var array<int, array<string, mixed>> */
            public array $schemes = [];

            /** @var array<int, string> */
            public array $activeStdMargins = [1 => '40.00'];

            /** @var list<int> */
            public array $usedInSoIds = [];

            public int $nextId = 1;

            public function transaction(callable $callback): mixed
            {
                return $callback();
            }

            public function findItemById(int $itemId): ?array
            {
                return $this->items[$itemId] ?? null;
            }

            public function listActiveFgItems(): array
            {
                return [$this->items[1]];
            }

            public function findById(int $id): ?array
            {
                $row = $this->schemes[$id] ?? null;
                if ($row === null) {
                    return null;
                }
                if ($row['item_id'] !== null && isset($this->items[(int) $row['item_id']])) {
                    $row['item_code'] = $this->items[(int) $row['item_id']]['code'];
                    $row['item_name'] = $this->items[(int) $row['item_id']]['name'];
                }

                return $row;
            }

            public function search(array $filters = []): array
            {
                return array_values($this->schemes);
            }

            public function findMinActiveStandardMarginForScope(?int $itemId): ?string
            {
                if ($itemId !== null) {
                    return $this->activeStdMargins[$itemId] ?? null;
                }

                return $this->activeStdMargins === [] ? null : min($this->activeStdMargins);
            }

            public function insert(array $data): int
            {
                $id                  = $this->nextId++;
                $this->schemes[$id]  = array_merge(['id' => $id], $data);

                return $id;
            }

            public function update(int $id, array $data): bool
            {
                if (! isset($this->schemes[$id])) {
                    return false;
                }
                $this->schemes[$id] = array_merge($this->schemes[$id], $data);

                return true;
            }

            public function delete(int $id): bool
            {
                unset($this->schemes[$id]);

                return true;
            }

            public function isReferencedInSalesOrderItems(int $id): bool
            {
                return in_array($id, $this->usedInSoIds, true);
            }
        };
    }

    private function makeHppStub(string $hpp = '7000.00'): HppEstimateServiceInterface
    {
        return new class ($hpp) implements HppEstimateServiceInterface {
            public function __construct(private string $hpp) {}

            public function getLatestUnitHpp(int $itemFgId): array
            {
                return [
                    'item_fg_id'             => $itemFgId,
                    'estimated_hpp_per_unit' => $this->hpp,
                ];
            }
        };
    }

    public function testCreateValidProgressiveSchemeAndAuditLog(): void
    {
        $repo    = $this->makeRepo();
        $audit   = new InMemoryAuditLogService();
        $service = new DiscountSchemeService($repo, $this->makeHppStub(), $audit);
        $actor   = ['user_id' => 1, 'actor_username' => 'mgr_sales', 'role_code' => 'manager_sales'];

        $created = $service->create([
            'name'               => 'Skema Progresif Reguler',
            'item_id'            => null,
            'method'             => 'PROGRESIF',
            'min_margin_pct'     => '15.00',
            'danger_zone_action' => 'AUTO_CAP',
            'tiers'              => [
                ['min_qty' => '0', 'max_qty' => '500', 'discount_pct' => '0'],
                ['min_qty' => '501', 'max_qty' => '1500', 'discount_pct' => '5'],
                ['min_qty' => '1501', 'max_qty' => null, 'discount_pct' => '10'],
            ],
        ], $actor);

        $this->assertSame('PROGRESIF', $created['method']);
        $this->assertSame('15.00', $created['min_margin_pct']);
        $this->assertCount(3, $created['tiers']);
        $this->assertSame(1, $created['tiers'][0]['tier_order']);
        $this->assertNull($created['tiers'][2]['max_qty']);
        $this->assertCount(1, $audit->records);
        $this->assertSame('discount_schemes', $audit->records[0]['entity_type']);
        $this->assertSame('D1', $audit->records[0]['domain_code']);
    }

    public function testRejectsOverlappingAndInvalidTiersVal024(): void
    {
        $service = new DiscountSchemeService($this->makeRepo(), $this->makeHppStub(), new InMemoryAuditLogService());
        $actor   = ['user_id' => 1, 'actor_username' => 'mgr_sales', 'role_code' => 'manager_sales'];

        // Overlapping range: tier 1 max_qty = 500, tier 2 min_qty = 500
        try {
            $service->create([
                'name'               => 'Overlap Test',
                'method'             => 'PROGRESIF',
                'min_margin_pct'     => '15',
                'danger_zone_action' => 'AUTO_CAP',
                'tiers'              => [
                    ['min_qty' => '0', 'max_qty' => '500', 'discount_pct' => '0'],
                    ['min_qty' => '500', 'max_qty' => null, 'discount_pct' => '5'],
                ],
            ], $actor);
            $this->fail('Expected VAL-024 for overlapping tiers');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-024', $e->getErrorCode());
        }

        // Open-ended max_qty (null) on non-last tier
        try {
            $service->create([
                'name'               => 'Open Middle Tier',
                'method'             => 'ALL_UNIT',
                'min_margin_pct'     => '15',
                'danger_zone_action' => 'HARD_BLOCK',
                'tiers'              => [
                    ['min_qty' => '0', 'max_qty' => null, 'discount_pct' => '0'],
                    ['min_qty' => '100', 'max_qty' => null, 'discount_pct' => '5'],
                ],
            ], $actor);
            $this->fail('Expected VAL-024 for null max_qty in non-last tier');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-024', $e->getErrorCode());
        }
    }

    public function testRejectsDiscountOutOfRangeVal025(): void
    {
        $service = new DiscountSchemeService($this->makeRepo(), $this->makeHppStub(), new InMemoryAuditLogService());
        $actor   = ['user_id' => 3, 'actor_username' => 'mgr_sales', 'role_code' => 'manager_sales'];

        try {
            $service->create([
                'name'               => 'Diskon > 100',
                'method'             => 'ALL_UNIT',
                'min_margin_pct'     => '10',
                'danger_zone_action' => 'AUTO_CAP',
                'tiers'              => [
                    ['min_qty' => '0', 'max_qty' => null, 'discount_pct' => '105'],
                ],
            ], $actor);
            $this->fail('Expected VAL-025 for discount_pct > 100');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-025', $e->getErrorCode());
        }
    }

    public function testRejectsNegativeMinMarginVal026AndIgnoresRemovedDangerAction(): void
    {
        $service = new DiscountSchemeService($this->makeRepo(), $this->makeHppStub(), new InMemoryAuditLogService());
        $actor   = ['user_id' => 1, 'actor_username' => 'mgr_sales', 'role_code' => 'manager_sales'];

        try {
            $service->create([
                'name'               => 'Margin Negatif',
                'method'             => 'PROGRESIF',
                'min_margin_pct'     => '-1',
                'danger_zone_action' => 'AUTO_CAP',
                'tiers'              => [['min_qty' => '0', 'max_qty' => null, 'discount_pct' => '5']],
            ], $actor);
            $this->fail('Expected VAL-026');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-026', $e->getErrorCode());
        }

        // danger_zone_action sudah dihapus: tidak ada auto-cap atau hard block,
        // SO di bawah HPP lewat alasan non-profit dan persetujuan Direksi.
        $created = $service->create([
            'name'               => 'Tanpa Danger Action',
            'method'             => 'PROGRESIF',
            'min_margin_pct'     => '15',
            'danger_zone_action' => '',
            'tiers'              => [['min_qty' => '0', 'max_qty' => null, 'discount_pct' => '5']],
        ], $actor);
        $this->assertArrayNotHasKey('danger_zone_action', $created);
    }

    public function testFloorPriceAndMaxSafeDiscountCalculationTcD1023(): void
    {
        // TC-D1-02-3: HPP 7000, Normal 10000, Min Margin 15% => Floor = 8050.00, Max Safe Disc = 19.50%
        $metrics = DiscountSchemeService::calculateProtectionMetrics('7000.00', '10000.00', '15.00');

        $this->assertSame('8050.00', $metrics['floor_price']);
        $this->assertSame('1950.00', $metrics['max_safe_discount_amount']);
        $this->assertSame('19.50', $metrics['max_safe_discount_pct']);
        $this->assertSame('30.00', $metrics['max_breakeven_discount_pct']);

        // Dengan Margin Standar 40% (Normal = 9800.00) & Min Margin 15% (Floor = 8050.00)
        $service = new DiscountSchemeService($this->makeRepo(), $this->makeHppStub('7000.00'), new InMemoryAuditLogService());
        $sim     = $service->simulate([
            'item_id'        => 1,
            'min_margin_pct' => '15.00',
        ], ['user_id' => 2, 'actor_username' => 'sales_jfn', 'role_code' => 'sales']);

        $this->assertSame('9800.00', $sim['normal_price']);
        $this->assertSame('8050.00', $sim['floor_price']);
        $this->assertSame('17.86', $sim['max_safe_discount_pct']);
    }

    public function testRbacAndBr01DeactivateWhenReferenced(): void
    {
        $repo    = $this->makeRepo();
        $service = new DiscountSchemeService($repo, $this->makeHppStub(), new InMemoryAuditLogService());

        // Sales tidak boleh create -> 403 VAL-029
        try {
            $service->create([
                'name'               => 'Blocked',
                'method'             => 'PROGRESIF',
                'min_margin_pct'     => '10',
                'danger_zone_action' => 'AUTO_CAP',
                'tiers'              => [['min_qty' => '0', 'max_qty' => null, 'discount_pct' => '5']],
            ], ['user_id' => 2, 'actor_username' => 'sales_jfn', 'role_code' => 'sales']);
            $this->fail('Expected VAL-029');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-029', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
        }

        $created             = $service->create([
            'name'               => 'Dipakai SO',
            'method'             => 'ALL_UNIT',
            'min_margin_pct'     => '10',
            'danger_zone_action' => 'AUTO_CAP',
            'tiers'              => [['min_qty' => '0', 'max_qty' => null, 'discount_pct' => '5']],
        ], ['user_id' => 1, 'actor_username' => 'mgr_sales', 'role_code' => 'manager_sales']);
        $repo->usedInSoIds[] = (int) $created['id'];

        $deleteResult = $service->delete((int) $created['id'], ['user_id' => 1, 'actor_username' => 'mgr_sales', 'role_code' => 'manager_sales']);
        $this->assertFalse($deleteResult['deleted']);
        $this->assertTrue($deleteResult['deactivated']);
        $this->assertFalse($repo->findById((int) $created['id'])['is_active']);
    }

    public function testNormalizeDecimalThousandSeparatorAndGlobalSimulation(): void
    {
        $this->assertSame('0.5000', PricingMathHelper::normalizeDecimal('0.500', 4, 'VAL-002', 'Err'));
        $this->assertSame('1000.0000', PricingMathHelper::normalizeDecimal('1.000', 4, 'VAL-002', 'Err'));

        $service = new DiscountSchemeService($this->makeRepo(), $this->makeHppStub('7000.00'), new InMemoryAuditLogService());
        $actor   = ['user_id' => 1, 'actor_username' => 'mgr_sales', 'role_code' => 'manager_sales'];

        $sim = $service->simulate(['min_margin_pct' => '15'], $actor);
        $this->assertSame('7000.00', $sim['hpp_per_unit']);
        $this->assertSame('10000.00', $sim['normal_price']);
        $this->assertSame('8050.00', $sim['floor_price']);
        $this->assertSame('19.50', $sim['max_safe_discount_pct']);

        $created = $service->create([
            'name'               => 'Tanpa Batas Tier',
            'method'             => 'PROGRESIF',
            'min_margin_pct'     => '15',
            'danger_zone_action' => 'AUTO_CAP',
            'tiers'              => [
                ['min_qty' => '0', 'max_qty' => '1.000', 'discount_pct' => '0'],
                ['min_qty' => '1.001', 'max_qty' => 'Tanpa Batas', 'discount_pct' => '5'],
            ],
        ], $actor);
        $this->assertSame('1000.0000', $created['tiers'][0]['max_qty']);
        $this->assertSame('1001.0000', $created['tiers'][1]['min_qty']);
        $this->assertNull($created['tiers'][1]['max_qty']);
    }
}
