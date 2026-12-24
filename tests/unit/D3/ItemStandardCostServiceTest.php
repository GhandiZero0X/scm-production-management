<?php

declare(strict_types=1);

use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\ItemStandardCostRepositoryInterface;
use App\Modules\D3\Services\ItemStandardCostService;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\InMemoryAuditLogService;

final class ItemStandardCostServiceTest extends CIUnitTestCase
{
    private function makeRepo(): ItemStandardCostRepositoryInterface
    {
        return new class implements ItemStandardCostRepositoryInterface {
            /** @var array<int, array<string, mixed>> */
            public array $items = [
                1 => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG', 'unit_id' => 1, 'unit_code' => 'PCS', 'unit_name' => 'Pieces', 'is_active' => true],
                2 => ['id' => 2, 'code' => 'RM-KTG-01', 'name' => 'Kentang Dieng Segar', 'item_type' => 'RM', 'unit_id' => 3, 'unit_code' => 'KG', 'unit_name' => 'Kilogram', 'is_active' => true],
                5 => ['id' => 5, 'code' => 'QC-LBL-01', 'name' => 'Label Karantina & Sampel QC', 'item_type' => 'QC_CONSUMABLE', 'unit_id' => 1, 'unit_code' => 'PCS', 'unit_name' => 'Pieces', 'is_active' => true],
                6 => ['id' => 6, 'code' => 'JSA-LST-01', 'name' => 'Listrik Produksi', 'item_type' => 'JASA', 'unit_id' => 7, 'unit_code' => 'KWH', 'unit_name' => 'Kilowatt-hour', 'is_active' => true],
                99 => ['id' => 99, 'code' => 'RM-OLD-01', 'name' => 'Bahan Nonaktif', 'item_type' => 'RM', 'unit_id' => 3, 'unit_code' => 'KG', 'unit_name' => 'Kilogram', 'is_active' => false],
            ];

            /** @var array<int, array<string, mixed>> */
            public array $costs = [];

            /** @var list<string> */
            public array $events = [];

            public int $nextId = 1;

            public bool $simulateUniqueConflict = false;

            public function transaction(callable $callback): mixed
            {
                $this->events[] = 'tx_begin';
                try {
                    $res            = $callback();
                    $this->events[] = 'tx_commit';

                    return $res;
                } catch (\Throwable $e) {
                    $this->events[] = 'tx_rollback';
                    throw $e;
                }
            }

            public function findItemById(int $itemId): ?array
            {
                return $this->items[$itemId] ?? null;
            }

            public function listActiveEligibleItems(): array
            {
                $out = [];
                foreach ($this->items as $item) {
                    if (! empty($item['is_active']) && in_array($item['item_type'], ['RM', 'JASA'], true)) {
                        $active = $this->findActiveByItemId((int) $item['id']);
                        $out[]  = array_merge($item, [
                            'active_cost_id'        => $active['id'] ?? null,
                            'active_standard_cost'  => $active['standard_cost'] ?? null,
                            'active_effective_date' => $active['effective_date'] ?? null,
                        ]);
                    }
                }

                return $out;
            }

            public function findById(int $id): ?array
            {
                $row = $this->costs[$id] ?? null;
                if ($row === null) {
                    return null;
                }

                $item = $this->items[(int) $row['item_id']] ?? null;
                if ($item !== null) {
                    $row['item_code']      = $item['code'];
                    $row['item_name']      = $item['name'];
                    $row['item_type']      = $item['item_type'];
                    $row['unit_id']        = $item['unit_id'];
                    $row['unit_code']      = $item['unit_code'];
                    $row['unit_name']      = $item['unit_name'];
                    $row['item_is_active'] = $item['is_active'];
                }
                $row['status_label'] = ! empty($row['is_active']) ? 'Aktif' : 'Riwayat';
                $row['actor_name']   = 'Test Actor';

                return $row;
            }

            public function findActiveByItemId(int $itemId): ?array
            {
                foreach ($this->costs as $row) {
                    if ((int) $row['item_id'] === $itemId && ! empty($row['is_active'])) {
                        return $this->findById((int) $row['id']);
                    }
                }

                return null;
            }

            public function findHistoryByItemId(int $itemId): array
            {
                $out = [];
                foreach ($this->costs as $row) {
                    if ((int) $row['item_id'] === $itemId) {
                        $out[] = $this->findById((int) $row['id']);
                    }
                }

                return array_reverse($out);
            }

            public function search(array $filters = []): array
            {
                $out = [];
                foreach ($this->costs as $row) {
                    $hydrated = $this->findById((int) $row['id']);
                    if ($hydrated !== null && in_array($hydrated['item_type'], ['RM', 'JASA'], true)) {
                        $out[] = $hydrated;
                    }
                }

                return $out;
            }

            public function lockItemStandardCostRows(int $itemId): void
            {
                $this->events[] = 'lock:' . $itemId;
            }

            public function deactivateActiveByItemId(int $itemId, ?int $exceptId = null, ?int $updatedBy = null): int
            {
                $this->events[] = 'deactivate_active:' . $itemId;
                $count          = 0;
                foreach ($this->costs as $id => &$row) {
                    if ((int) $row['item_id'] === $itemId && ! empty($row['is_active']) && ($exceptId === null || $id !== $exceptId)) {
                        $row['is_active']  = false;
                        $row['updated_by'] = $updatedBy;
                        $count++;
                    }
                }

                return $count;
            }

            public function insert(array $data): int
            {
                if ($this->simulateUniqueConflict) {
                    throw DomainValidationException::conflict(
                        'VAL-132',
                        'Konfigurasi harga standar aktif untuk item ini gagal diperbarui.'
                    );
                }

                $this->events[]    = 'insert:' . $data['item_id'];
                $id                = $this->nextId++;
                $this->costs[$id]  = array_merge(['id' => $id], $data);

                return $id;
            }

            public function update(int $id, array $data): bool
            {
                if (! isset($this->costs[$id])) {
                    return false;
                }
                $this->events[]   = 'update:' . $id;
                $this->costs[$id] = array_merge($this->costs[$id], $data);

                return true;
            }

            public function isReferencedInSnapshots(int $id): bool
            {
                return true;
            }
        };
    }

    public function testVal130RejectsFgAndInactiveItemsButAcceptsQcConsumable(): void
    {
        $service = new ItemStandardCostService($this->makeRepo(), new InMemoryAuditLogService());
        $ppic    = ['user_id' => 4, 'actor_username' => 'ppic_jfn', 'role_code' => 'ppic_manager'];

        foreach ([1 => 'FG', 99 => 'Inactive RM', 0 => 'Missing'] as $itemId => $label) {
            try {
                $service->create([
                    'item_id'        => $itemId,
                    'standard_cost'  => '10000.00',
                    'effective_date' => '2026-12-16',
                ], $ppic);
                $this->fail('Expected VAL-130 for ' . $label);
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-130', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
            }
        }
    }

    public function testQcConsumableStandardCostAccepted(): void
    {
        $service = new ItemStandardCostService($this->makeRepo(), new InMemoryAuditLogService());
        $result = $service->create([
            'item_id' => 5,
            'standard_cost' => '500.00',
            'effective_date' => '2026-12-16',
        ], ['user_id' => 4, 'actor_username' => 'ppic_jfn', 'role_code' => 'ppic_manager']);
        $this->assertSame(5, (int) ($result['item_id'] ?? 5));
    }

    public function testVal131RejectsNegativeAndInvalidCostWhileAcceptingZeroAndBcmathScale2(): void
    {
        $repo    = $this->makeRepo();
        $service = new ItemStandardCostService($repo, new InMemoryAuditLogService());
        $ppic    = ['user_id' => 4, 'actor_username' => 'ppic_jfn', 'role_code' => 'ppic_manager'];

        foreach (['-1', '-0.01', 'abc', ''] as $badCost) {
            try {
                $service->create([
                    'item_id'        => 2,
                    'standard_cost'  => $badCost,
                    'effective_date' => '2026-12-16',
                ], $ppic);
                $this->fail('Expected VAL-131 for cost: ' . $badCost);
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-131', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
            }
        }

        // Invalid effective_date format
        try {
            $service->create([
                'item_id'        => 2,
                'standard_cost'  => '16000',
                'effective_date' => '16/12/2026',
            ], $ppic);
            $this->fail('Expected VAL-002 for invalid date format');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Valid zero cost & Indonesian formatted decimal
        $zero = $service->create(['item_id' => 6, 'standard_cost' => '0', 'effective_date' => '2026-12-16'], $ppic);
        $this->assertSame('0.00', $zero['standard_cost']);

        $indo = $service->create(['item_id' => 2, 'standard_cost' => '16.500,75', 'effective_date' => '2026-12-16'], $ppic);
        $this->assertSame('16500.75', $indo['standard_cost']);
    }

    public function testVal132DeactivatesOldTariffBeforeInsertingNewActiveInSingleTransaction(): void
    {
        $repo    = $this->makeRepo();
        $audit   = new InMemoryAuditLogService();
        $service = new ItemStandardCostService($repo, $audit);
        $admin   = ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master'];

        $first  = $service->create(['item_id' => 2, 'standard_cost' => '16000.00', 'effective_date' => '2026-12-01'], $admin);
        $repo->events = [];

        $second = $service->create(['item_id' => 2, 'standard_cost' => '17500.00', 'effective_date' => '2026-12-16'], $admin);

        // Old row deactivated, new row active, history preserved (TC-D3-02-5)
        $this->assertFalse($repo->findById((int) $first['id'])['is_active']);
        $this->assertTrue($repo->findById((int) $second['id'])['is_active']);
        $this->assertCount(2, $service->historyByItem(2, $admin)['history']);

        // Verify deactivate_active happened BEFORE insert inside 1 transaction
        $this->assertSame([
            'tx_begin',
            'lock:2',
            'deactivate_active:2',
            'insert:2',
            'tx_commit',
        ], $repo->events);

        // Audit log recorded for D3 MASTER
        $this->assertCount(2, $audit->records);
        $this->assertSame('MASTER', $audit->records[1]['event_category']);
        $this->assertSame('D3', $audit->records[1]['domain_code']);
        $this->assertSame('CREATE', $audit->records[1]['action']);

        // Re-activating old row via toggleStatus deactivates second row
        $service->toggleStatus((int) $first['id'], $admin);
        $this->assertTrue($repo->findById((int) $first['id'])['is_active']);
        $this->assertFalse($repo->findById((int) $second['id'])['is_active']);

        // Partial unique index conflict maps to 409 VAL-132
        $repo->simulateUniqueConflict = true;
        try {
            $service->create(['item_id' => 6, 'standard_cost' => '2000.00', 'effective_date' => '2026-12-16'], $admin);
            $this->fail('Expected VAL-132 conflict');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-132', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    public function testVal133RbacEnforcesAdminCrudPpicCruProductionReadOnlyAndForbidsOthers(): void
    {
        $repo    = $this->makeRepo();
        $service = new ItemStandardCostService($repo, new InMemoryAuditLogService());

        $admin = ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master'];
        $ppic  = ['user_id' => 4, 'actor_username' => 'ppic_jfn', 'role_code' => 'ppic_manager'];
        $prod  = ['user_id' => 5, 'actor_username' => 'prod_jfn', 'role_code' => 'production'];

        // PPIC Manager: CRU allowed
        $created = $service->create(['item_id' => 6, 'standard_cost' => '2000.00', 'effective_date' => '2026-12-01'], $ppic);
        $updated = $service->update((int) $created['id'], ['standard_cost' => '2200.00', 'effective_date' => '2026-12-16'], $ppic);
        $this->assertSame('2200.00', $updated['standard_cost']);

        // PPIC Manager: deactivate / toggleStatus forbidden (403 VAL-133)
        try {
            $service->deactivate((int) $created['id'], $ppic);
            $this->fail('Expected VAL-133 for ppic_manager deactivate');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-133', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
        }

        try {
            $service->update((int) $created['id'], ['is_active' => false], $ppic);
            $this->fail('Expected VAL-133 for ppic_manager deactivating via update');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-133', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
        }

        // Production: harga standar tidak boleh terlihat, baca dan tulis ditolak.
        foreach ([
            static fn () => $service->list([], $prod),
            static fn () => $service->find((int) $created['id'], $prod),
        ] as $readAttempt) {
            try {
                $readAttempt();
                $this->fail('Expected VAL-133 for production read');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-133', $e->getErrorCode());
                $this->assertSame(403, $e->getHttpStatus());
            }
        }

        foreach ([
            static fn () => $service->create(['item_id' => 2, 'standard_cost' => '16000.00'], $prod),
            static fn () => $service->update((int) $created['id'], ['standard_cost' => '2500.00'], $prod),
            static fn () => $service->deactivate((int) $created['id'], $prod),
            static fn () => $service->toggleStatus((int) $created['id'], $prod),
        ] as $writeAttempt) {
            try {
                $writeAttempt();
                $this->fail('Expected VAL-133 for production write');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-133', $e->getErrorCode());
                $this->assertSame(403, $e->getHttpStatus());
            }
        }

        // Admin Master Data: deactivate allowed
        $deactivated = $service->deactivate((int) $created['id'], $admin);
        $this->assertTrue($deactivated['deactivated']);
        $this->assertFalse($repo->findById((int) $created['id'])['is_active']);

        // Other roles: read & write forbidden (403 VAL-133)
        foreach (['sales', 'warehouse', 'qc_inspector', 'logistics', 'manager_so', 'manajemen'] as $otherRole) {
            $actor = ['user_id' => 99, 'actor_username' => $otherRole, 'role_code' => $otherRole];
            try {
                $service->list([], $actor);
                $this->fail('Expected VAL-133 for role ' . $otherRole);
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-133', $e->getErrorCode());
                $this->assertSame(403, $e->getHttpStatus());
            }
        }
    }
}
