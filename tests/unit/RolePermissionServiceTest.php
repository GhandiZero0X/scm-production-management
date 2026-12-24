<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\RolePermissionRepository;
use Modules\Core\Services\RolePermissionService;
use Tests\Support\D2\AbstractFakeDbConnection;
use Tests\Support\D2\InMemoryAuditLogService;
use Tests\Support\D2\TestDbResult;

final class RolePermissionServiceTest extends CIUnitTestCase
{
    private function makeFakeDb(): AbstractFakeDbConnection
    {
        return new class extends AbstractFakeDbConnection {
            public array $roles = [
                1 => ['id' => 1, 'code' => 'admin_master', 'name' => 'Admin Master Data'],
                4 => ['id' => 4, 'code' => 'ppic_manager', 'name' => 'PPIC Manager'],
            ];
            public array $permissions = [
                ['id' => 1, 'code' => 'sys.master.manage', 'domain_code' => 'SYS', 'description' => 'Kelola master data'],
                ['id' => 6, 'code' => 'd3.ppic.manage', 'domain_code' => 'D3', 'description' => 'Kelola Master BOM & Harga Standar'],
                ['id' => 9, 'code' => 'sys.export.report', 'domain_code' => 'SYS', 'description' => 'Ekspor CSV/PDF'],
            ];
            public array $rolePermissions = [
                1 => [1, 9],
                4 => [6, 9],
            ];

            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                $binds = is_array($binds) ? $binds : [];

                if (str_contains($sql, 'FROM roles WHERE id = ?')) {
                    $id = (int) ($binds[0] ?? 0);
                    return isset($this->roles[$id]) ? new TestDbResult([$this->roles[$id]]) : new TestDbResult([]);
                }

                if (str_contains($sql, 'FROM permissions ORDER BY')) {
                    return new TestDbResult($this->permissions);
                }

                if (str_contains($sql, 'SELECT permission_id FROM role_permissions WHERE role_id = ?')) {
                    $rid  = (int) ($binds[0] ?? 0);
                    $rows = array_map(
                        static fn(int $pid): array => ['permission_id' => $pid],
                        $this->rolePermissions[$rid] ?? []
                    );
                    return new TestDbResult($rows);
                }

                if (str_contains($sql, 'DELETE FROM role_permissions WHERE role_id = ?')) {
                    $rid                         = (int) ($binds[0] ?? 0);
                    $this->rolePermissions[$rid] = [];
                    return new TestDbResult([]);
                }

                if (str_contains($sql, 'INSERT INTO role_permissions')) {
                    $rid                           = (int) $binds[0];
                    $pid                           = (int) $binds[1];
                    $this->rolePermissions[$rid][] = $pid;
                    return new TestDbResult([]);
                }

                return new TestDbResult([]);
            }
        };
    }

    public function testAdminMasterCannotBeAssignedBomWritePermission(): void
    {
        $db      = $this->makeFakeDb();
        $audit   = new InMemoryAuditLogService();
        $service = new RolePermissionService(new RolePermissionRepository($db), $audit, $db);

        try {
            $service->syncRolePermissions(1, [1, 6, 9], ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);
            $this->fail('Expected DomainValidationException VAL-033 when assigning d3.ppic.manage to admin_master.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-033', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
            $this->assertSame([1, 9], $db->rolePermissions[1]);
        }
    }

    public function testSyncRolePermissionsPersistsAndRecordsAuditLog(): void
    {
        $db      = $this->makeFakeDb();
        $audit   = new InMemoryAuditLogService();
        $service = new RolePermissionService(new RolePermissionRepository($db), $audit, $db);

        $service->syncRolePermissions(4, [6], ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);

        $this->assertSame([6], $db->rolePermissions[4]);
        $this->assertCount(1, $audit->records);
        $this->assertSame('role_permissions', $audit->records[0]['entity_type']);
        $this->assertSame([6, 9], $audit->records[0]['old_values']['permission_ids']);
        $this->assertSame([6], $audit->records[0]['new_values']['permission_ids']);
    }

    public function testInvalidRoleThrowsVal012(): void
    {
        $db      = $this->makeFakeDb();
        $service = new RolePermissionService(new RolePermissionRepository($db), new InMemoryAuditLogService(), $db);

        try {
            $service->syncRolePermissions(999, [1]);
            $this->fail('Expected VAL-012');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-012', $e->getErrorCode());
        }
    }

    public function testAdminMasterCannotRevokeSysMasterManagePermission(): void
    {
        $db      = $this->makeFakeDb();
        $audit   = new InMemoryAuditLogService();
        $service = new RolePermissionService(new RolePermissionRepository($db), $audit, $db);

        try {
            $service->syncRolePermissions(1, [9], ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);
            $this->fail('Expected DomainValidationException when revoking sys.master.manage from admin_master.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-014', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame([1, 9], $db->rolePermissions[1]);
        }
    }
}
