<?php

declare(strict_types=1);

use App\Filters\WarehouseRbacFilter;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\WarehouseMasterRepositoryInterface;
use App\Modules\D2\Services\WarehouseMasterService;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\URI;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;
use Tests\Support\D2\InMemoryAuditLogService;

/**
 * Unit tests for Master Warehouse & Location (TC-D2-01-1 .. TC-D2-01-4).
 */
final class WarehouseMasterServiceTest extends CIUnitTestCase
{
    public function testTcD2011AdminCanCreateUpdateDeactivateAndReactivateWarehouseAndLocation(): void
    {
        $repo    = new InMemoryWarehouseMasterRepository();
        $audit   = new InMemoryAuditLogService();
        $service = new WarehouseMasterService($repo, $audit);

        $admin = [
            'user_id'        => 1,
            'actor_username' => 'admin_jfn',
            'role_code'      => 'admin_master',
            'source'         => 'app',
        ];

        // 1. Create warehouse
        $wh = $service->createWarehouse([
            'code' => 'WH-COLD',
            'name' => 'Gudang Pendingin Bahan',
        ], $admin);

        $this->assertSame('WH-COLD', $wh['code']);
        $this->assertSame('Gudang Pendingin Bahan', $wh['name']);
        $this->assertTrue($wh['is_active']);

        // 2. Create location under active warehouse
        $loc = $service->createLocation([
            'warehouse_id' => $wh['id'],
            'code'         => 'LOC-COLD-A1',
            'name'         => 'Rak Pendingin A1',
        ], $admin);

        $this->assertSame('LOC-COLD-A1', $loc['code']);
        $this->assertSame($wh['id'], $loc['warehouse_id']);
        $this->assertTrue($loc['is_active']);

        // 3. Update warehouse & location names
        $whUpdated = $service->updateWarehouse($wh['id'], [
            'name' => 'Gudang Pendingin Utama',
        ], $admin);
        $this->assertSame('Gudang Pendingin Utama', $whUpdated['name']);

        $locUpdated = $service->updateLocation($loc['id'], [
            'name' => 'Rak Pendingin Utama A1',
        ], $admin);
        $this->assertSame('Rak Pendingin Utama A1', $locUpdated['name']);

        // 4. Deactivate empty location, then deactivate empty warehouse without active locations
        $locDeactivated = $service->setLocationStatus($loc['id'], false, $admin);
        $this->assertFalse($locDeactivated['is_active']);

        $whDeactivated = $service->setWarehouseStatus($wh['id'], false, $admin);
        $this->assertFalse($whDeactivated['is_active']);

        // 5. Reactivate warehouse & location
        $whReactivated = $service->toggleWarehouseStatus($wh['id'], $admin);
        $this->assertTrue($whReactivated['is_active']);

        $locReactivated = $service->toggleLocationStatus($loc['id'], $admin);
        $this->assertTrue($locReactivated['is_active']);

        // Verify audit logs (MASTER, D2, old_values & new_values)
        $this->assertCount(8, $audit->records);
        $this->assertSame('MASTER', $audit->records[0]['event_category']);
        $this->assertSame('D2', $audit->records[0]['domain_code']);
        $this->assertSame('CREATE', $audit->records[0]['action']);
        $this->assertNull($audit->records[0]['old_values']);
        $this->assertSame('WH-COLD', $audit->records[0]['new_values']['code']);

        $this->assertSame('UPDATE', $audit->records[2]['action']);
        $this->assertSame('Gudang Pendingin Bahan', $audit->records[2]['old_values']['name']);
        $this->assertSame('Gudang Pendingin Utama', $audit->records[2]['new_values']['name']);

        $this->assertSame('DEACTIVATE', $audit->records[4]['action']);
        $this->assertTrue($audit->records[4]['old_values']['is_active']);
        $this->assertFalse($audit->records[4]['new_values']['is_active']);
    }

    public function testTcD2012RejectsDuplicateCodeVal020AndInvalidOrInactiveParentWarehouseVal021(): void
    {
        $repo    = new InMemoryWarehouseMasterRepository();
        $audit   = new InMemoryAuditLogService();
        $service = new WarehouseMasterService($repo, $audit);

        $admin = [
            'user_id'        => 1,
            'actor_username' => 'admin_jfn',
            'role_code'      => 'admin_master',
        ];

        // 1. Duplicate warehouse code (case-insensitive) -> VAL-020
        try {
            $service->createWarehouse([
                'code' => 'wh-rm',
                'name' => 'Gudang Duplikat',
            ], $admin);
            $this->fail('Expected VAL-020 for duplicate warehouse code.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-020', $e->getErrorCode());
            $this->assertSame('Kode gudang atau lokasi sudah digunakan.', $e->getMessage());
        }

        // 2. Duplicate location code (case-insensitive) -> VAL-020
        try {
            $service->createLocation([
                'warehouse_id' => 1,
                'code'         => 'loc-rm-a1',
                'name'         => 'Rak Duplikat',
            ], $admin);
            $this->fail('Expected VAL-020 for duplicate location code.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-020', $e->getErrorCode());
            $this->assertSame('Kode gudang atau lokasi sudah digunakan.', $e->getMessage());
        }

        // 3. Missing warehouse_id -> VAL-021
        try {
            $service->createLocation([
                'warehouse_id' => 0,
                'code'         => 'LOC-RM-Z9',
                'name'         => 'Rak Tanpa Gudang',
            ], $admin);
            $this->fail('Expected VAL-021 for missing warehouse_id.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-021', $e->getErrorCode());
            $this->assertSame('Gudang induk wajib dipilih untuk lokasi.', $e->getMessage());
        }

        // 4. Inactive parent warehouse -> VAL-021
        try {
            $service->createLocation([
                'warehouse_id' => 5, // WH-OLD (is_active = false)
                'code'         => 'LOC-OLD-A1',
                'name'         => 'Rak Gudang Nonaktif',
            ], $admin);
            $this->fail('Expected VAL-021 for inactive parent warehouse.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-021', $e->getErrorCode());
        }
    }

    public function testTcD2013RejectsDeactivatingStockedLocationAndActiveOrStockedWarehouseVal022(): void
    {
        $repo    = new InMemoryWarehouseMasterRepository();
        $audit   = new InMemoryAuditLogService();
        $service = new WarehouseMasterService($repo, $audit);

        $admin = [
            'user_id'        => 1,
            'actor_username' => 'admin_jfn',
            'role_code'      => 'admin_master',
        ];

        // 1. Deactivating location with stock_balances.qty_on_hand > 0 MUST fail with VAL-022 exact message
        try {
            $service->setLocationStatus(1, false, $admin);
            $this->fail('Expected VAL-022 when deactivating stocked location.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-022', $e->getErrorCode());
            $this->assertSame('Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok.', $e->getMessage());
        }

        // Also rejected via toggleLocationStatus and updateLocation
        try {
            $service->toggleLocationStatus(1, $admin);
            $this->fail('Expected VAL-022 via toggleLocationStatus.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-022', $e->getErrorCode());
            $this->assertSame('Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok.', $e->getMessage());
        }

        try {
            $service->updateLocation(1, ['is_active' => false], $admin);
            $this->fail('Expected VAL-022 via updateLocation.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-022', $e->getErrorCode());
            $this->assertSame('Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok.', $e->getMessage());
        }

        // 2. Deactivating warehouse that still has stock or active locations -> VAL-022
        try {
            $service->setWarehouseStatus(1, false, $admin);
            $this->fail('Expected VAL-022 when deactivating stocked warehouse.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-022', $e->getErrorCode());
        }

        // Warehouse 2 has 0 stock but still has active location (LOC-PROD-L1) -> VAL-022
        try {
            $service->setWarehouseStatus(2, false, $admin);
            $this->fail('Expected VAL-022 when deactivating warehouse with active locations.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-022', $e->getErrorCode());
        }

        // 3. Transaction rollback when audit log fails
        $failingService = new WarehouseMasterService($repo, new InMemoryAuditLogService(shouldThrow: true));
        $countBefore    = count($repo->warehouses);
        try {
            $failingService->createWarehouse(['code' => 'WH-ROLLBACK', 'name' => 'Rollback Test'], $admin);
            $this->fail('Expected RuntimeException from failing audit log.');
        } catch (RuntimeException) {
            $this->assertCount($countBefore, $repo->warehouses);
        }
    }

    public function testTcD2014EnforcesStrictRbacVal023ForWarehouseAndPpicManager(): void
    {
        $repo    = new InMemoryWarehouseMasterRepository();
        $audit   = new InMemoryAuditLogService();
        $service = new WarehouseMasterService($repo, $audit);

        foreach (['warehouse', 'ppic_manager'] as $readOnlyRole) {
            $actor = [
                'user_id'        => $readOnlyRole === 'warehouse' ? 6 : 4,
                'actor_username' => $readOnlyRole === 'warehouse' ? 'wh_jfn' : 'ppic_jfn',
                'role_code'      => $readOnlyRole,
            ];

            foreach ([
                fn () => $service->createWarehouse(['code' => 'WH-X', 'name' => 'X'], $actor),
                fn () => $service->updateWarehouse(1, ['name' => 'X'], $actor),
                fn () => $service->setWarehouseStatus(2, false, $actor),
                fn () => $service->createLocation(['warehouse_id' => 1, 'code' => 'LOC-X', 'name' => 'X'], $actor),
                fn () => $service->updateLocation(2, ['name' => 'X'], $actor),
                fn () => $service->setLocationStatus(2, false, $actor),
            ] as $call) {
                try {
                    $call();
                    $this->fail("Expected 403 VAL-023 for role {$readOnlyRole}.");
                } catch (DomainValidationException $e) {
                    $this->assertSame(403, $e->getHttpStatus());
                    $this->assertSame('VAL-023', $e->getErrorCode());
                }
            }
        }

        // Verify WarehouseRbacFilter on read & write routes
        $filter  = new WarehouseRbacFilter();
        $session = Services::session();

        // Read allowed for admin_master, warehouse, ppic_manager
        foreach (['admin_master', 'warehouse', 'ppic_manager'] as $role) {
            $session->set(['user_id' => 1, 'role_code' => $role]);
            $this->assertNull($filter->before($this->makeRequest('master/warehouses', false), ['err=VAL-023', 'admin_master', 'warehouse', 'ppic_manager']));
            $this->assertNull($filter->before($this->makeRequest('api/v1/inventory/warehouses', true), ['err=VAL-023', 'admin_master', 'warehouse', 'ppic_manager']));
        }

        // Write routes strictly admin_master only; warehouse & ppic_manager receive 403 VAL-023
        foreach (['warehouse', 'ppic_manager'] as $role) {
            $session->set(['user_id' => 6, 'role_code' => $role]);
            foreach (['master/warehouses', 'master/warehouses/locations', 'api/v1/inventory/warehouses', 'api/v1/inventory/warehouses/locations/1/status'] as $path) {
                $res = $filter->before($this->makeRequest($path, true), ['err=VAL-023', 'admin_master']);
                $this->assertNotNull($res);
                $this->assertSame(403, $res->getStatusCode());
                $body = json_decode((string) $res->getBody(), true);
                $this->assertSame('VAL-023', $body['error_code']);
            }
        }

        // admin_master allowed on write filter
        $session->set(['user_id' => 1, 'role_code' => 'admin_master']);
        $this->assertNull($filter->before($this->makeRequest('master/warehouses', true), ['err=VAL-023', 'admin_master']));
        $this->assertNull($filter->before($this->makeRequest('api/v1/inventory/warehouses/locations', true), ['err=VAL-023', 'admin_master']));
    }

    private function makeRequest(string $path, bool $ajax): IncomingRequest
    {
        $uri = new URI('http://example.com/' . ltrim($path, '/'));
        $req = new IncomingRequest(new \Config\App(), $uri, null, new \CodeIgniter\HTTP\UserAgent());
        if ($ajax) {
            $req->setHeader('X-Requested-With', 'XMLHttpRequest');
        }

        return $req;
    }
}

/**
 * In-memory repository double with transactional snapshot rollback support.
 */
final class InMemoryWarehouseMasterRepository implements WarehouseMasterRepositoryInterface
{
    /** @var array<int, array<string, mixed>> */
    public array $warehouses = [
        1 => ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang Bahan Baku', 'is_active' => true],
        2 => ['id' => 2, 'code' => 'WH-PROD', 'name' => 'Gudang Produksi', 'is_active' => true],
        5 => ['id' => 5, 'code' => 'WH-OLD', 'name' => 'Gudang Nonaktif', 'is_active' => false],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $locations = [
        1 => ['id' => 1, 'warehouse_id' => 1, 'code' => 'LOC-RM-A1', 'name' => 'Rak Bahan Baku A1', 'is_active' => true],
        2 => ['id' => 2, 'warehouse_id' => 2, 'code' => 'LOC-PROD-L1', 'name' => 'Area Produksi Line 1', 'is_active' => true],
    ];

    /** @var array<int, string> */
    public array $stockByLocation = [
        1 => '242.0000',
        2 => '0.0000',
    ];

    private int $nextWarehouseId = 10;
    private int $nextLocationId  = 10;

    public function transaction(callable $callback): mixed
    {
        $whSnap  = $this->warehouses;
        $locSnap = $this->locations;

        try {
            return $callback();
        } catch (Throwable $e) {
            $this->warehouses = $whSnap;
            $this->locations  = $locSnap;
            throw $e;
        }
    }

    public function findWarehouseById(int $id): ?array
    {
        return $this->warehouses[$id] ?? null;
    }

    public function findWarehouseByIdForUpdate(int $id): ?array
    {
        return $this->findWarehouseById($id);
    }

    public function warehouseCodeExists(string $code, ?int $excludeId = null): bool
    {
        $lower = strtolower($code);
        foreach ($this->warehouses as $id => $wh) {
            if ($excludeId !== null && $id === $excludeId) {
                continue;
            }
            if (strtolower((string) $wh['code']) === $lower) {
                return true;
            }
        }

        return false;
    }

    public function insertWarehouse(array $data): int
    {
        $id                    = $this->nextWarehouseId++;
        $this->warehouses[$id] = [
            'id'        => $id,
            'code'      => $data['code'],
            'name'      => $data['name'],
            'is_active' => (bool) $data['is_active'],
        ];

        return $id;
    }

    public function updateWarehouse(int $id, array $data): bool
    {
        if (! isset($this->warehouses[$id])) {
            return false;
        }

        $this->warehouses[$id] = array_merge($this->warehouses[$id], $data);

        return true;
    }

    public function countActiveLocationsByWarehouse(int $warehouseId): int
    {
        $count = 0;
        foreach ($this->locations as $loc) {
            if ((int) $loc['warehouse_id'] === $warehouseId && ! empty($loc['is_active'])) {
                $count++;
            }
        }

        return $count;
    }

    public function sumStockByWarehouse(int $warehouseId): string
    {
        $sum = '0.0000';
        foreach ($this->locations as $locId => $loc) {
            if ((int) $loc['warehouse_id'] === $warehouseId) {
                $sum = bcadd($sum, $this->stockByLocation[$locId] ?? '0.0000', 4);
            }
        }

        return $sum;
    }

    public function findLocationById(int $id): ?array
    {
        return $this->locations[$id] ?? null;
    }

    public function findLocationByIdForUpdate(int $id): ?array
    {
        return $this->findLocationById($id);
    }

    public function locationCodeExists(string $code, ?int $excludeId = null): bool
    {
        $lower = strtolower($code);
        foreach ($this->locations as $id => $loc) {
            if ($excludeId !== null && $id === $excludeId) {
                continue;
            }
            if (strtolower((string) $loc['code']) === $lower) {
                return true;
            }
        }

        return false;
    }

    public function insertLocation(array $data): int
    {
        $id                   = $this->nextLocationId++;
        $this->locations[$id] = [
            'id'           => $id,
            'warehouse_id' => (int) $data['warehouse_id'],
            'code'         => $data['code'],
            'name'         => $data['name'],
            'is_active'    => (bool) $data['is_active'],
        ];

        return $id;
    }

    public function updateLocation(int $id, array $data): bool
    {
        if (! isset($this->locations[$id])) {
            return false;
        }

        $this->locations[$id] = array_merge($this->locations[$id], $data);

        return true;
    }

    public function sumStockByLocation(int $locationId): string
    {
        return $this->stockByLocation[$locationId] ?? '0.0000';
    }
}
