<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Contracts\Sys\RbacServiceInterface;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Modules\Core\Repositories\RolePermissionRepository;
use Modules\Core\Services\AuditLogService;
use Modules\Core\Services\RolePermissionService;
use Tests\Support\D2\AbstractFakeDbConnection;
use Tests\Support\D2\InMemoryAuditLogService;
use Tests\Support\D2\TestDbResult;

final class CoreAdminApiContractTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function tearDown(): void
    {
        Services::reset(true);
        parent::tearDown();
    }

    public function testAuditLogApiAuthRbacDateValidationAndAppendOnly(): void
    {
        $fakeDb = new class extends AbstractFakeDbConnection {
            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                if (str_contains($sql, 'SELECT COUNT(*) AS cnt FROM master_log_activities')) {
                    return new TestDbResult([['cnt' => 1]]);
                }
                if (str_contains($sql, 'COUNT(*) AS total_logs')) {
                    return new TestDbResult([[
                        'total_logs'     => 1,
                        'today_total'    => 1,
                        'master_changes' => 1,
                        'auth_total'     => 0,
                        'auth_success'   => 0,
                        'auth_failed'    => 0,
                        'failed_total'   => 0,
                    ]]);
                }
                if (str_contains($sql, 'FROM master_log_activities l')) {
                    return new TestDbResult([[
                        'id'              => 1,
                        'event_category'  => 'MASTER',
                        'domain_code'     => 'SYS',
                        'action'          => 'CREATE',
                        'status'          => 'SUCCESS',
                        'entity_type'     => 'units',
                        'entity_id'       => 1,
                        'entity_label'    => 'PCS - Pieces',
                        'document_number' => null,
                        'parent_spbb_id'  => null,
                        'old_values'      => null,
                        'new_values'      => '{"code":"PCS"}',
                        'payload'         => '{}',
                        'source'          => 'app',
                        'user_id'         => 1,
                        'actor_username'  => 'admin_jfn',
                        'role_code'       => 'admin_master',
                        'ip_address'      => '127.0.0.1',
                        'user_agent'      => 'PHPUnit',
                        'created_at'      => '2026-12-16 09:00:00+07',
                        'actor_full_name' => 'Andi Pratama',
                        'role_name'       => 'Admin Master Data',
                    ]]);
                }
                if (str_contains($sql, 'INSERT INTO master_log_activities')) {
                    return new TestDbResult([['id' => 99, 'created_at' => '2026-12-16 10:00:00+07']]);
                }
                return new TestDbResult([]);
            }
        };

        Services::injectMock('auditLog', new AuditLogService($fakeDb));

        // 401 when unauthenticated
        $resUnauth = $this->get('api/v1/logs/activities');
        $resUnauth->assertStatus(401);
        $jsonUnauth = json_decode($resUnauth->getJSON(), true);
        $this->assertSame('VAL-009', $jsonUnauth['error_code']);

        // 403 for non-viewer role (sales)
        $resForbidden = $this->withSession(['user_id' => 2, 'role_code' => 'sales', 'last_activity' => time()])
            ->get('api/v1/logs/activities');
        $resForbidden->assertStatus(403);
        $jsonForbidden = json_decode($resForbidden->getJSON(), true);
        $this->assertSame('VAL-121', $jsonForbidden['error_code']);

        // 422 VAL-120 when start_date > end_date
        $resBadDates = $this->withSession(['user_id' => 1, 'role_code' => 'admin_master', 'last_activity' => time()])
            ->get('api/v1/logs/activities?start_date=2026-12-20&end_date=2026-12-01');
        $resBadDates->assertStatus(422);
        $jsonBadDates = json_decode($resBadDates->getJSON(), true);
        $this->assertSame('VAL-120', $jsonBadDates['error_code']);

        // 200 OK for admin_master, manager_sales, manajemen
        foreach (['admin_master', 'manager_sales', 'manajemen'] as $role) {
            $resOk = $this->withSession(['user_id' => 1, 'role_code' => $role, 'last_activity' => time()])
                ->get('api/v1/logs/activities');
            $resOk->assertStatus(200);
            $jsonOk = json_decode($resOk->getJSON(), true);
            $this->assertSame('success', $jsonOk['status']);
            $this->assertSame('SYS', $jsonOk['meta']['domain']);
            $this->assertCount(1, $jsonOk['data']['items']);
        }

        // POST /api/v1/logs/activities -> 201 Created
        $resPost = $this->withSession(['user_id' => 1, 'role_code' => 'admin_master', 'last_activity' => time()])
            ->withBodyFormat('json')
            ->post('api/v1/logs/activities', [
                'event_category' => 'TRANSACTION',
                'domain_code'    => 'D3',
                'action'         => 'RECORD_LEFTOVER',
                'status'         => 'SUCCESS',
                'entity_type'    => 'work_orders',
                'entity_id'      => 1,
                'entity_label'   => 'WO-202612-0001-L1',
                'user_id'        => 5,
                'actor_username' => 'prod_jfn',
                'role_code'      => 'production',
            ]);
        $resPost->assertStatus(201);
        $jsonPost = json_decode($resPost->getJSON(), true);
        $this->assertSame(99, $jsonPost['data']['log_id']);

        // PUT / PATCH / DELETE -> 403 VAL-122 (append-only)
        foreach (['put', 'patch', 'delete'] as $method) {
            $resMut = $this->withSession(['user_id' => 1, 'role_code' => 'admin_master', 'last_activity' => time()])
                ->{$method}('api/v1/logs/activities/1');
            $resMut->assertStatus(403);
            $jsonMut = json_decode($resMut->getJSON(), true);
            $this->assertSame('VAL-122', $jsonMut['error_code']);
        }
    }

    public function testRbacApiBlocksNonAdminBomWriteAndEnforcesIdempotency(): void
    {
        $fakeDb = new class extends AbstractFakeDbConnection {
            public array $roles = [
                1 => ['id' => 1, 'code' => 'admin_master', 'name' => 'Admin Master Data'],
            ];
            public array $permissions = [
                ['id' => 1, 'code' => 'sys.master.manage', 'domain_code' => 'SYS', 'description' => 'Kelola master data'],
                ['id' => 6, 'code' => 'd3.ppic.manage', 'domain_code' => 'D3', 'description' => 'Kelola Master BOM'],
            ];
            public array $rolePermissions = [1 => [1]];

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
                if (str_contains($sql, 'FROM role_permissions WHERE role_id = ?')) {
                    return new TestDbResult(array_map(static fn(int $pid): array => ['permission_id' => $pid], $this->rolePermissions[1]));
                }
                return new TestDbResult([]);
            }
        };

        $rbacService = new RolePermissionService(new RolePermissionRepository($fakeDb), new InMemoryAuditLogService(), $fakeDb);
        Services::injectMock('rbacService', $rbacService);

        // Non-admin_master -> 403 VAL-014
        $resNonAdmin = $this->withSession(['user_id' => 2, 'role_code' => 'sales', 'last_activity' => time()])
            ->get('api/v1/roles/1/permissions');
        $resNonAdmin->assertStatus(403);
        $this->assertSame('VAL-014', json_decode($resNonAdmin->getJSON(), true)['error_code']);

        // Missing Idempotency-Key -> 400 VAL-001
        $resNoKey = $this->withSession(['user_id' => 1, 'role_code' => 'admin_master', 'last_activity' => time()])
            ->withBodyFormat('json')
            ->put('api/v1/roles/1/permissions', ['permission_ids' => [1]]);
        $resNoKey->assertStatus(400);
        $this->assertSame('VAL-001', json_decode($resNoKey->getJSON(), true)['error_code']);

        // Assigning d3.ppic.manage to admin_master -> 403 VAL-033
        $resBom = $this->withSession(['user_id' => 1, 'role_code' => 'admin_master', 'last_activity' => time()])
            ->withHeaders(['Idempotency-Key' => 'idem-rbac-bom-' . uniqid()])
            ->withBodyFormat('json')
            ->put('api/v1/roles/1/permissions', ['permission_ids' => [1, 6]]);
        $resBom->assertStatus(403);
        $this->assertSame('VAL-033', json_decode($resBom->getJSON(), true)['error_code']);
    }
}
