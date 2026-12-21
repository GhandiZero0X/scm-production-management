<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Filters\AuthFilter;
use App\Modules\D2\Services\WarehouseNotificationService;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Modules\Core\Repositories\RoleNotificationRepositoryInterface;
use Modules\Core\Services\RoleNotificationService;
use ReflectionMethod;

final class RoleNotificationServiceTest extends CIUnitTestCase
{
    private function createFakeRepo(): RoleNotificationRepositoryInterface
    {
        return new class () implements RoleNotificationRepositoryInterface {
            public function fetchSummary(string $countSql, string $maxSql): array
            {
                return ['count' => 1, 'max_id' => 15];
            }

            public function fetchRows(string $sql, array $binds = []): array
            {
                $sinceId = (int) ($binds[0] ?? 0);
                if ($sinceId >= 15) {
                    return [];
                }

                return [[
                    'id'            => 15,
                    'work_order_id' => 7,
                    'doc_number'    => 'DOC-202612-0015',
                    'item_name'     => 'Keripik Kentang 100g',
                    'status'        => 'Approved',
                    'result_status' => 'TIDAK_LULUS',
                    'spbb_type'     => 'LANJUTAN',
                    'pro_type'      => 'TAMBAHAN_RETUR',
                    'hpp_zone'      => 'BAHAYA',
                    'action'        => 'LOGIN_FAILED',
                    'expired_date'  => '2026-12-25',
                    'event_at'      => '2026-12-21 14:00:00+07',
                    'created_at'    => '2026-12-21 14:00:00+07',
                ]];
            }
        };
    }

    public function testSupportedRolesIncludeAllEightActors(): void
    {
        $expected = [
            'warehouse',
            'logistics',
            'qc_inspector',
            'sales',
            'manager_so',
            'manajemen',
            'production',
            'ppic_manager',
        ];

        $this->assertSame($expected, RoleNotificationService::SUPPORTED_ROLES);
    }

    public function testInitAndPollWorkForAllSevenNonWarehouseRoles(): void
    {
        $service = new RoleNotificationService($this->createFakeRepo());
        $roles   = array_values(array_diff(RoleNotificationService::SUPPORTED_ROLES, ['warehouse']));

        foreach ($roles as $role) {
            $init = $service->pollForRole($role, 1, 'init');
            $this->assertSame('init', $init['mode']);
            $this->assertSame([], $init['new_events'], "mode=init tidak boleh memicu toast untuk {$role}");
            $this->assertGreaterThan(0, $init['counts']['total']);
            $this->assertNotEmpty($init['cursors']);
            $this->assertStringContainsString('+07:00', $init['server_time']);

            $pollCursors = array_fill_keys(array_keys($init['cursors']), 10);
            $poll        = $service->pollForRole($role, 1, 'poll', $pollCursors);
            $this->assertSame('poll', $poll['mode']);
            $this->assertNotEmpty($poll['new_events'], "mode=poll harus mengembalikan new_events untuk {$role}");
            foreach ($poll['new_events'] as $ev) {
                $this->assertNotEmpty($ev['url']);
                $this->assertNotEmpty($ev['title']);
                $this->assertNotEmpty($ev['summary']);
            }
        }
    }

    public function testWarehouseDelegatesToExistingWarehouseNotificationService(): void
    {
        $mockWh = $this->createMock(WarehouseNotificationService::class);
        $mockWh->expects($this->once())
            ->method('poll')
            ->with('init', [], 10)
            ->willReturn([
                'mode'         => 'init',
                'cursors'      => ['spbb_last_id' => 5],
                'counts'       => ['total' => 2],
                'new_events'   => [],
                'recent_items' => [],
                'server_time'  => '2026-12-21T14:00:00+07:00',
            ]);

        $service = new RoleNotificationService($this->createFakeRepo(), $mockWh);
        $result  = $service->pollForRole('warehouse', 2, 'init');

        $this->assertSame('init', $result['mode']);
        $this->assertSame(5, $result['cursors']['spbb_last_id']);
    }

    public function testUnsupportedRoleReturnsSafeEmptyPayload(): void
    {
        $service = new RoleNotificationService($this->createFakeRepo());
        $result  = $service->pollForRole('admin_master', 1, 'poll');

        $this->assertSame([], $result['cursors']);
        $this->assertSame(['total' => 0], $result['counts']);
        $this->assertSame([], $result['new_events']);
        $this->assertSame([], $result['recent_items']);
    }

    public function testAuthFilterTreatsUnifiedAndD2PollEndpointsAsBackgroundJson(): void
    {
        $filter       = new AuthFilter();
        $isBgMethod   = new ReflectionMethod($filter, 'isBackgroundPoll');
        $wantsJsonMtd = new ReflectionMethod($filter, 'wantsJson');
        $isBgMethod->setAccessible(true);
        $wantsJsonMtd->setAccessible(true);

        foreach (['notifications/poll', 'index.php/notifications/poll', 'd2/notifications/poll', 'index.php/d2/notifications/poll'] as $path) {
            $req = new IncomingRequest(new App(), new URI('http://localhost:8080/' . $path), null, new UserAgent());
            $this->assertTrue($isBgMethod->invoke($filter, $req), "{$path} harus dianggap background poll");
            $this->assertTrue($wantsJsonMtd->invoke($filter, $req), "{$path} harus mengembalikan JSON");
        }
    }
}
