<?php

declare(strict_types=1);

use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Repositories\RejectPriceSchemeRepositoryInterface;
use App\Modules\D1\Services\RejectPriceSchemeService;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\InMemoryAuditLogService;

final class RejectPriceSchemeServiceTest extends CIUnitTestCase
{
    private function makeRepo(): RejectPriceSchemeRepositoryInterface
    {
        return new class implements RejectPriceSchemeRepositoryInterface {
            /** @var array<int, array<string, mixed>> */
            public array $items = [
                1 => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG', 'unit_id' => 1, 'unit_code' => 'PCS', 'unit_name' => 'Pieces', 'is_active' => true],
                2 => ['id' => 2, 'code' => 'RM-KTG-01', 'name' => 'Kentang Segar', 'item_type' => 'RM', 'unit_id' => 6, 'unit_code' => 'KG', 'unit_name' => 'Kilogram', 'is_active' => true],
            ];

            /** @var array<int, array<string, mixed>> */
            public array $schemes = [];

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
                foreach ($this->schemes as $row) {
                    if ((int) $row['item_id'] === $itemId && ! empty($row['is_active'])) {
                        return $this->findById((int) $row['id']);
                    }
                }

                return null;
            }

            public function search(array $filters = []): array
            {
                return array_values($this->schemes);
            }

            public function lockItemRejectRows(int $itemId): void {}

            public function deactivateActiveByItemId(int $itemId, ?int $exceptId = null): int
            {
                $count = 0;
                foreach ($this->schemes as $id => &$row) {
                    if ((int) $row['item_id'] === $itemId && ! empty($row['is_active']) && ($exceptId === null || $id !== $exceptId)) {
                        $row['is_active'] = false;
                        $count++;
                    }
                }

                return $count;
            }

            public function insert(array $data): int
            {
                $id                 = $this->nextId++;
                $this->schemes[$id] = array_merge(['id' => $id], $data);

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

    public function testCreateValidRejectPriceAndRejectZeroOrNegativeVal028(): void
    {
        $repo    = $this->makeRepo();
        $audit   = new InMemoryAuditLogService();
        $service = new RejectPriceSchemeService($repo, $audit);
        $actor   = ['user_id' => 3, 'actor_username' => 'mgr_so', 'role_code' => 'manager_so'];

        $created = $service->create([
            'item_id'      => 1,
            'reject_price' => '3.500',
            'is_active'    => true,
        ], $actor);

        $this->assertSame('3500.00', $created['reject_price']);
        $this->assertTrue($created['is_active']);
        $this->assertCount(1, $audit->records);
        $this->assertSame('reject_price_schemes', $audit->records[0]['entity_type']);

        // Reject <= 0 -> VAL-028
        try {
            $service->create(['item_id' => 1, 'reject_price' => '0'], $actor);
            $this->fail('Expected VAL-028 for zero reject_price');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-028', $e->getErrorCode());
        }

        // Reject non-FG -> VAL-028
        try {
            $service->create(['item_id' => 2, 'reject_price' => '3500'], $actor);
            $this->fail('Expected VAL-028 for non-FG item');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-028', $e->getErrorCode());
        }
    }

    public function testRbacAndBr01DeactivateUsedRejectPrice(): void
    {
        $repo    = $this->makeRepo();
        $service = new RejectPriceSchemeService($repo, new InMemoryAuditLogService());

        // Warehouse role forbidden -> 403 VAL-029
        try {
            $service->list([], ['user_id' => 6, 'actor_username' => 'wh_jfn', 'role_code' => 'warehouse']);
            $this->fail('Expected VAL-029');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-029', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
        }

        // Sales cannot write -> 403 VAL-029
        try {
            $service->create(['item_id' => 1, 'reject_price' => '3500'], ['user_id' => 2, 'actor_username' => 'sales_jfn', 'role_code' => 'sales']);
            $this->fail('Expected VAL-029');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-029', $e->getErrorCode());
        }

        $created             = $service->create(['item_id' => 1, 'reject_price' => '3500'], ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);
        $repo->usedInSoIds[] = (int) $created['id'];

        // Manager SO cannot delete/deactivate (CRU only)
        try {
            $service->delete((int) $created['id'], ['user_id' => 3, 'actor_username' => 'mgr_so', 'role_code' => 'manager_so']);
            $this->fail('Expected VAL-029 for manager_so delete');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-029', $e->getErrorCode());
        }

        $res = $service->delete((int) $created['id'], ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);
        $this->assertFalse($res['deleted']);
        $this->assertTrue($res['deactivated']);
        $this->assertFalse($repo->findById((int) $created['id'])['is_active']);
    }
}
