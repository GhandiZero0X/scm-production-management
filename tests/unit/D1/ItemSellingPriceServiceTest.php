<?php

declare(strict_types=1);

use App\Contracts\D3\HppEstimateServiceInterface;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Repositories\ItemSellingPriceRepositoryInterface;
use App\Modules\D1\Services\ItemSellingPriceService;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\InMemoryAuditLogService;

final class ItemSellingPriceServiceTest extends CIUnitTestCase
{
    private function makeRepo(): ItemSellingPriceRepositoryInterface
    {
        return new class implements ItemSellingPriceRepositoryInterface {
            /** @var array<int, array<string, mixed>> */
            public array $items = [
                1 => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG', 'unit_id' => 1, 'unit_code' => 'PCS', 'unit_name' => 'Pieces', 'is_active' => true],
                2 => ['id' => 2, 'code' => 'RM-KTG-01', 'name' => 'Kentang Segar', 'item_type' => 'RM', 'unit_id' => 6, 'unit_code' => 'KG', 'unit_name' => 'Kilogram', 'is_active' => true],
            ];

            /** @var array<int, array<string, mixed>> */
            public array $prices = [];

            public ?string $maxMinMargin = '15.00';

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
                $row = $this->prices[$id] ?? null;
                if ($row === null) {
                    return null;
                }
                $item = $this->items[(int) $row['item_id']] ?? null;
                if ($item !== null) {
                    $row['item_code'] = $item['code'];
                    $row['item_name'] = $item['name'];
                    $row['unit_code'] = $item['unit_code'];
                }

                return $row;
            }

            public function findActiveByItemId(int $itemId): ?array
            {
                foreach ($this->prices as $row) {
                    if ((int) $row['item_id'] === $itemId && ! empty($row['is_active'])) {
                        return $this->findById((int) $row['id']);
                    }
                }

                return null;
            }

            public function search(array $filters = []): array
            {
                $out = [];
                foreach ($this->prices as $row) {
                    $out[] = $this->findById((int) $row['id']);
                }

                return $out;
            }

            public function lockItemPricingRows(int $itemId): void {}

            public function deactivateActiveByItemId(int $itemId, ?int $exceptId = null): int
            {
                $count = 0;
                foreach ($this->prices as $id => &$row) {
                    if ((int) $row['item_id'] === $itemId && ! empty($row['is_active']) && ($exceptId === null || $id !== $exceptId)) {
                        $row['is_active'] = false;
                        $count++;
                    }
                }

                return $count;
            }

            public function insert(array $data): int
            {
                $id                = $this->nextId++;
                $this->prices[$id] = array_merge(['id' => $id], $data);

                return $id;
            }

            public function update(int $id, array $data): bool
            {
                if (! isset($this->prices[$id])) {
                    return false;
                }
                $this->prices[$id] = array_merge($this->prices[$id], $data);

                return true;
            }

            public function findMaxActiveMinMarginForItem(int $itemId): ?string
            {
                return $this->maxMinMargin;
            }

            public function isReferencedInSalesOrderItems(int $id): bool
            {
                return false;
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

    public function testCreateDeactivatesPreviousActiveRowAndCalculatesPreview(): void
    {
        $repo    = $this->makeRepo();
        $audit   = new InMemoryAuditLogService();
        $service = new ItemSellingPriceService($repo, $this->makeHppStub('7000.00'), $audit);
        $manager   = ['user_id' => 3, 'actor_username' => 'mgr_sales', 'role_code' => 'manager_sales'];

        $first  = $service->create(['item_id' => 1, 'standard_margin_pct' => '35.00', 'effective_date' => '2026-10-01'], $manager);
        $second = $service->create(['item_id' => 1, 'standard_margin_pct' => '40.00', 'effective_date' => '2026-12-01'], $manager);

        $this->assertFalse($repo->findById((int) $first['id'])['is_active']);
        $this->assertTrue($repo->findById((int) $second['id'])['is_active']);
        $this->assertCount(2, $audit->records);

        $preview = $service->previewForItem(1, '40.00', ['user_id' => 2, 'actor_username' => 'sales_jfn', 'role_code' => 'sales']);
        $this->assertSame('7000.00', $preview['estimated_hpp_per_unit']);
        $this->assertSame('9800.00', $preview['normal_selling_price']);
        $this->assertSame('8050.00', $preview['floor_price']);
    }

    public function testRejectsInvalidMarginAndNonAdminWriteVal018Val019(): void
    {
        $service = new ItemSellingPriceService($this->makeRepo(), $this->makeHppStub(), new InMemoryAuditLogService());
        $manager   = ['user_id' => 3, 'actor_username' => 'mgr_sales', 'role_code' => 'manager_sales'];

        // Margin <= 0 -> VAL-018
        try {
            $service->create(['item_id' => 1, 'standard_margin_pct' => '0'], $manager);
            $this->fail('Expected VAL-018 for zero margin');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-018', $e->getErrorCode());
        }

        // Margin < min_margin_pct (15.00) -> VAL-018
        try {
            $service->create(['item_id' => 1, 'standard_margin_pct' => '12.50'], $manager);
            $this->fail('Expected VAL-018 for margin below min_margin_pct');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-018', $e->getErrorCode());
        }

        // Non-admin write -> 403 VAL-019
        try {
            $service->create(['item_id' => 1, 'standard_margin_pct' => '40.00'], ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);
            $this->fail('Expected VAL-019');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-019', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
        }

        // Manajemen read -> 403 VAL-019 (SRS Tabel 2.3 UC-03)
        try {
            $service->list([], ['user_id' => 9, 'actor_username' => 'mgmt_jfn', 'role_code' => 'manajemen']);
            $this->fail('Expected VAL-019 for manajemen read');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-019', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
        }
    }
}
