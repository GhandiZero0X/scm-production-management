<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Filters\AuthFilter;
use App\Filters\LiveAwareDebugToolbar;
use App\Modules\D2\Services\WarehouseNotificationService;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Services;
use Modules\Core\Repositories\LiveSyncRepositoryInterface;
use Modules\Core\Repositories\RoleNotificationRepositoryInterface;
use Modules\Core\Services\AuthService;
use Modules\Core\Services\LiveSyncService;
use Modules\Core\Services\RoleNotificationService;

final class LiveSyncServiceTest extends CIUnitTestCase
{
    public function testPollReturnsSidebarBadgesAndDomainSignaturesForAllRoles(): void
    {
        $notifRepo = new class () implements RoleNotificationRepositoryInterface {
            public function fetchSummary(string $countSql, string $maxSql): array
            {
                return ['count' => 2, 'max_id' => 10];
            }

            public function fetchRows(string $sql, array $binds = []): array
            {
                return [];
            }
        };

        $liveRepo = new class () implements LiveSyncRepositoryInterface {
            public function fetchCount(string $sql): int
            {
                return 3;
            }

            public function fetchSignaturePart(string $sql): string
            {
                return '5:12:2026-12-22 10:00:00+07';
            }
        };

        $mockWh = $this->createMock(WarehouseNotificationService::class);
        $mockWh->method('poll')->willReturn([
            'mode'         => 'poll',
            'cursors'      => ['spbb_last_id' => 1],
            'counts'       => ['total' => 1],
            'new_events'   => [],
            'recent_items' => [],
            'server_time'  => '2026-12-22T10:00:00+07:00',
        ]);

        $liveService = new LiveSyncService($liveRepo);
        $service     = new RoleNotificationService($notifRepo, $mockWh, $liveService);

        $expectedBadges = [
            'sales'        => ['d1.so_revision', 'd1.return_active'],
            'manager_so'   => ['d1.so_approval', 'd1.return_approval'],
            'warehouse'    => ['d2.spbb', 'd2.ir_receipt', 'd2.do_dispatch', 'd2.return_receipt'],
            'production'   => ['d3.pro_queue', 'd3.wo_action'],
            'ppic_manager' => ['d3.wo_rework', 'd3.spbb_lanjutan'],
            'qc_inspector' => ['d4.wo_qc_line', 'd4.ir_pending', 'd4.return_qc'],
            'logistics'    => ['d4.do_ready', 'd4.do_in_transit'],
        ];

        foreach ($expectedBadges as $role => $keys) {
            $payload = $service->pollForRole($role, 1, 'poll');
            $this->assertArrayHasKey('sidebar_badges', $payload, "sidebar_badges wajib ada untuk {$role}");
            $this->assertArrayHasKey('domain_signatures', $payload, "domain_signatures wajib ada untuk {$role}");

            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $payload['sidebar_badges'], "Key {$key} wajib ada untuk {$role}");
                $this->assertIsInt($payload['sidebar_badges'][$key]);
                $this->assertGreaterThanOrEqual(0, $payload['sidebar_badges'][$key]);
            }

            $this->assertNotEmpty($payload['domain_signatures']);
            foreach ($payload['domain_signatures'] as $domain => $sig) {
                $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $sig, "Signature {$domain} harus md5 hex 32 karakter");
            }
        }
    }

    public function testDomainSignaturesChangeWhenDataChangesForD1ToD4(): void
    {
        $state = ['rev' => 1];
        $repo  = new class ($state) implements LiveSyncRepositoryInterface {
            /** @param array{rev: int} $state */
            public function __construct(private array &$state)
            {
            }

            public function fetchCount(string $sql): int
            {
                return $this->state['rev'];
            }

            public function fetchSignaturePart(string $sql): string
            {
                return $this->state['rev'] . ':' . ($this->state['rev'] * 10) . ':2026-12-22 10:0' . $this->state['rev'] . ':00+07';
            }
        };

        $service = new LiveSyncService($repo);
        $before  = $service->getDomainSignatures('admin_master');

        $state['rev'] = 2;
        $after        = $service->getDomainSignatures('admin_master');

        foreach (['D1', 'D2', 'D3', 'D4'] as $domain) {
            $this->assertArrayHasKey($domain, $before);
            $this->assertArrayHasKey($domain, $after);
            $this->assertNotSame($before[$domain], $after[$domain], "Signature {$domain} harus berubah saat data berubah");
        }
    }

    public function testAuthFilterDoesNotRefreshLastActivityForLiveRefreshHeader(): void
    {
        $authMock = $this->createMock(AuthService::class);
        $authMock->method('getSessionMaxLifetimeSeconds')->willReturn(86400);
        $authMock->method('getIdleLockSeconds')->willReturn(60);
        Services::injectMock('authService', $authMock);

        $session        = Services::session();
        $now            = time();
        $initialLastAct = $now - 10;

        $session->set([
            'user_id'          => 10,
            'username'         => 'sales_jfn',
            'role_code'        => 'sales',
            'is_logged_in'     => true,
            'mfa_verified'     => true,
            'login_started_at' => $now - 120,
            'last_activity'    => $initialLastAct,
            'screen_locked'    => false,
        ]);

        $request = new IncomingRequest(
            new App(),
            new URI('http://localhost:8080/sales/orders'),
            null,
            new UserAgent()
        );
        $request->setMethod('GET');
        $request->setHeader('X-Live-Refresh', '1');
        $request->setHeader('X-Requested-With', 'XMLHttpRequest');

        $filter   = new AuthFilter();
        $response = $filter->before($request);

        $this->assertNull($response);
        $this->assertSame($initialLastAct, (int) $session->get('last_activity'));
    }

    public function testAuthFilterReturns423OnLiveRefreshWhenIdleLockExceeded(): void
    {
        $idleLock = 60;
        $authMock = $this->createMock(AuthService::class);
        $authMock->method('getSessionMaxLifetimeSeconds')->willReturn(86400);
        $authMock->method('getIdleLockSeconds')->willReturn($idleLock);
        $authMock->method('formatIdleDurationLabel')->willReturn('1 menit');
        Services::injectMock('authService', $authMock);

        $session = Services::session();
        $now     = time();

        $session->set([
            'user_id'          => 10,
            'username'         => 'sales_jfn',
            'role_code'        => 'sales',
            'is_logged_in'     => true,
            'mfa_verified'     => true,
            'login_started_at' => $now - ($idleLock + 180),
            'last_activity'    => $now - ($idleLock + 20),
            'screen_locked'    => false,
        ]);

        $request = new IncomingRequest(
            new App(),
            new URI('http://localhost:8080/sales/orders'),
            null,
            new UserAgent()
        );
        $request->setMethod('GET');
        $request->setHeader('X-Live-Refresh', '1');
        $request->setHeader('X-Requested-With', 'XMLHttpRequest');

        $filter   = new AuthFilter();
        $response = $filter->before($request);

        $this->assertNotNull($response);
        $this->assertSame(423, $response->getStatusCode());
        $this->assertTrue($session->get('screen_locked'));
        $this->assertSame(10, (int) $session->get('user_id'));

        $body = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($body);
        $this->assertSame('error', $body['status'] ?? null);
        $this->assertTrue($body['locked'] ?? false);
    }

    public function testLiveAwareDebugToolbarSkipsInjectionOnLiveRefreshHeader(): void
    {
        $request = new IncomingRequest(
            new App(),
            new URI('http://localhost:8080/warehouse/spbb'),
            null,
            new UserAgent()
        );
        $request->setHeader('X-Live-Refresh', '1');

        $response = new Response(new App());
        $response->setBody('<div data-live-refresh-zone="d2-spbb-list">ok</div>');

        $toolbar = new LiveAwareDebugToolbar();
        $result  = $toolbar->after($request, $response);

        $this->assertNull($result);
        $this->assertSame('<div data-live-refresh-zone="d2-spbb-list">ok</div>', $response->getBody());
    }
}
