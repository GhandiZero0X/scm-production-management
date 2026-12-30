<?php

declare(strict_types=1);

use App\Filters\AuthFilter;
use App\Modules\D2\Repositories\WarehouseNotificationRepositoryInterface;
use App\Modules\D2\Services\WarehouseNotificationService;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;
use Modules\Core\Services\AuthService;

final class WarehouseNotificationServiceTest extends CIUnitTestCase
{
    public function testInitModeReturnsLatestCursorsAndCountsWithoutNewEvents(): void
    {
        $repo    = $this->createSeededRepository();
        $service = new WarehouseNotificationService($repo);

        $result = $service->poll('init');

        $this->assertSame('init', $result['mode']);
        $this->assertSame([], $result['new_events']);
        $this->assertSame([
            'spbb'           => 2,
            'ir_receipt'     => 4,
            'delivery_order' => 2,
            'return_receipt' => 2,
            'total'          => 10,
        ], $result['counts']);
        $this->assertSame([
            'spbb_last_id' => 12,
            'ir_last_id'   => 22,
            'hold_last_id' => 32,
            'do_last_id'   => 42,
            'ret_last_id'  => 52,
        ], $result['cursors']);
        $this->assertStringEndsWith('+07:00', $result['server_time']);
        $this->assertNotEmpty($result['recent_items']);
    }

    public function testPollModeReturnsOnlyDocumentsNewerThanCursors(): void
    {
        $repo    = $this->createSeededRepository();
        $service = new WarehouseNotificationService($repo);

        $result = $service->poll('poll', [
            'spbb_last_id' => 11,
            'ir_last_id'   => 21,
            'hold_last_id' => 31,
            'do_last_id'   => 41,
            'ret_last_id'  => 51,
        ]);

        $this->assertSame('poll', $result['mode']);
        $this->assertCount(5, $result['new_events']);

        $eventKeys = array_column($result['new_events'], 'event_key');
        sort($eventKeys);
        $this->assertSame([
            'do:42',
            'ir_hold:32',
            'ir_initial:22',
            'return:52',
            'spbb:12',
        ], $eventKeys);

        $byKey = [];
        foreach ($result['new_events'] as $event) {
            $byKey[$event['event_key']] = $event;
        }

        $this->assertSame('spbb', $byKey['spbb:12']['category']);
        $this->assertSame('LANJUTAN', $byKey['spbb:12']['spbb_type']);
        $this->assertStringContainsString('warehouse/spbb/12/process', $byKey['spbb:12']['url']);

        $this->assertSame('ir_receipt', $byKey['ir_initial:22']['category']);
        $this->assertSame('INITIAL', $byKey['ir_initial:22']['subtype']);
        $this->assertStringContainsString('warehouse/receipts/ir/22/form', $byKey['ir_initial:22']['url']);

        $this->assertSame('ir_receipt', $byKey['ir_hold:32']['category']);
        $this->assertSame('HOLD_RESOLUTION', $byKey['ir_hold:32']['subtype']);
        $this->assertStringContainsString('hold_resolution_id=32', $byKey['ir_hold:32']['url']);

        $this->assertSame('delivery_order', $byKey['do:42']['category']);
        $this->assertStringContainsString('warehouse/do-dispatch/42/process', $byKey['do:42']['url']);

        $this->assertSame('return_receipt', $byKey['return:52']['category']);
        $this->assertStringContainsString('warehouse/receipts/return/52/form', $byKey['return:52']['url']);

        $this->assertSame([
            'spbb_last_id' => 12,
            'ir_last_id'   => 22,
            'hold_last_id' => 32,
            'do_last_id'   => 42,
            'ret_last_id'  => 52,
        ], $result['cursors']);
        $this->assertStringEndsWith('+07:00', $result['server_time']);
    }

    public function testPollModeCapsEventsAtTenItems(): void
    {
        $spbbRows = [];
        for ($i = 1; $i <= 15; $i++) {
            $spbbRows[] = [
                'id'          => $i,
                'spbb_number' => sprintf('SPBB-202612-%04d', $i),
                'spbb_type'   => 'AWAL',
                'created_at'  => sprintf('2026-12-21T10:%02d:00+07:00', $i),
            ];
        }

        $repo    = new InMemoryWarehouseNotificationRepository($spbbRows, [], [], [], []);
        $service = new WarehouseNotificationService($repo);

        $result = $service->poll('poll', ['spbb_last_id' => 0]);

        $this->assertCount(10, $result['new_events']);
        $this->assertSame(15, $result['cursors']['spbb_last_id']);
    }

    public function testAuthFilterDoesNotRefreshLastActivityForPollingEndpoint(): void
    {
        $now      = time();
        $authMock = $this->createMock(AuthService::class);
        $authMock->method('now')->willReturn($now);
        $authMock->method('getSessionMaxLifetimeSeconds')->willReturn(86400);
        $authMock->method('getIdleLockSeconds')->willReturn(60);
        Services::injectMock('authService', $authMock);

        $session        = Services::session();
        $initialLastAct = $now - 5;

        $session->set([
            'user_id'          => 6,
            'username'         => 'wh_jfn',
            'role_code'        => 'warehouse',
            'is_logged_in'     => true,
            'mfa_verified'     => true,
            'login_started_at' => $now - 60,
            'last_activity'    => $initialLastAct,
            'screen_locked'    => false,
        ]);

        $request = new IncomingRequest(
            config('App'),
            new URI('http://localhost:8080/d2/notifications/poll?mode=poll'),
            null,
            new UserAgent()
        );
        $request->setMethod('GET');
        $request->setHeader('Accept', 'application/json');

        $filter   = new AuthFilter();
        $response = $filter->before($request);

        $this->assertNull($response);
        $this->assertSame($initialLastAct, (int) $session->get('last_activity'));
    }

    public function testAuthFilterReturns423JsonWhenIdleLockExceededOnPoll(): void
    {
        $idleLock = 60;
        $now      = time();
        $authMock = $this->createMock(AuthService::class);
        $authMock->method('now')->willReturn($now);
        $authMock->method('getSessionMaxLifetimeSeconds')->willReturn(86400);
        $authMock->method('getIdleLockSeconds')->willReturn($idleLock);
        $authMock->method('formatIdleDurationLabel')->willReturn('1 menit');
        Services::injectMock('authService', $authMock);

        $session = Services::session();

        $session->set([
            'user_id'          => 6,
            'username'         => 'wh_jfn',
            'role_code'        => 'warehouse',
            'is_logged_in'     => true,
            'mfa_verified'     => true,
            'login_started_at' => $now - ($idleLock + 120),
            'last_activity'    => $now - ($idleLock + 15),
            'screen_locked'    => false,
        ]);

        $request = new IncomingRequest(
            config('App'),
            new URI('http://localhost:8080/d2/notifications/poll?mode=poll'),
            null,
            new UserAgent()
        );
        $request->setMethod('GET');

        $filter   = new AuthFilter();
        $response = $filter->before($request);

        $this->assertNotNull($response);
        $this->assertSame(423, $response->getStatusCode());
        $this->assertTrue($session->get('screen_locked'));

        $body = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($body);
        $this->assertSame('error', $body['status'] ?? null);
        $this->assertTrue($body['locked'] ?? false);
        $this->assertArrayNotHasKey('data', $body);
    }

    private function createSeededRepository(): InMemoryWarehouseNotificationRepository
    {
        return new InMemoryWarehouseNotificationRepository(
            [
                ['id' => 11, 'spbb_number' => 'SPBB-202612-0011', 'spbb_type' => 'AWAL', 'created_at' => '2026-12-21T09:00:00+07:00'],
                ['id' => 12, 'spbb_number' => 'SPBB-202612-0012', 'spbb_type' => 'LANJUTAN', 'created_at' => '2026-12-21T10:00:00+07:00'],
            ],
            [
                ['id' => 21, 'ir_number' => 'IR-202612-0021', 'qty_accepted' => '100', 'qty_rejected' => '0', 'event_at' => '2026-12-21T09:10:00+07:00'],
                ['id' => 22, 'ir_number' => 'IR-202612-0022', 'qty_accepted' => '80', 'qty_rejected' => '5', 'event_at' => '2026-12-21T10:10:00+07:00'],
            ],
            [
                ['id' => 31, 'inspection_report_id' => 21, 'ir_number' => 'IR-202612-0021', 'resolution_type' => 'RELEASE_ACCEPTED', 'qty_resolved' => '10', 'event_at' => '2026-12-21T09:20:00+07:00'],
                ['id' => 32, 'inspection_report_id' => 22, 'ir_number' => 'IR-202612-0022', 'resolution_type' => 'CONFIRM_REJECTED', 'qty_resolved' => '4', 'event_at' => '2026-12-21T10:20:00+07:00'],
            ],
            [
                ['id' => 41, 'do_number' => 'DO-202612-0041', 'do_type' => 'REGULER', 'created_at' => '2026-12-21T09:30:00+07:00'],
                ['id' => 42, 'do_number' => 'DO-202612-0042', 'do_type' => 'PENGGANTI', 'created_at' => '2026-12-21T10:30:00+07:00'],
            ],
            [
                ['id' => 51, 'return_number' => 'RET-202612-0051', 'event_at' => '2026-12-21T09:40:00+07:00'],
                ['id' => 52, 'return_number' => 'RET-202612-0052', 'event_at' => '2026-12-21T10:40:00+07:00'],
            ]
        );
    }
}

final class InMemoryWarehouseNotificationRepository implements WarehouseNotificationRepositoryInterface
{
    /**
     * @param list<array<string, mixed>> $spbb
     * @param list<array<string, mixed>> $initialIr
     * @param list<array<string, mixed>> $holdResolutions
     * @param list<array<string, mixed>> $deliveryOrders
     * @param list<array<string, mixed>> $salesReturns
     */
    public function __construct(
        private array $spbb,
        private array $initialIr,
        private array $holdResolutions,
        private array $deliveryOrders,
        private array $salesReturns,
    ) {
    }

    public function fetchQueueSummary(): array
    {
        $spbbCount = count($this->spbb);
        $irCount   = count($this->initialIr) + count($this->holdResolutions);
        $doCount   = count($this->deliveryOrders);
        $retCount  = count($this->salesReturns);

        return [
            'counts' => [
                'spbb'           => $spbbCount,
                'ir_receipt'     => $irCount,
                'delivery_order' => $doCount,
                'return_receipt' => $retCount,
                'total'          => $spbbCount + $irCount + $doCount + $retCount,
            ],
            'max_ids' => [
                'spbb_last_id' => $this->maxId($this->spbb),
                'ir_last_id'   => $this->maxId($this->initialIr),
                'hold_last_id' => $this->maxId($this->holdResolutions),
                'do_last_id'   => $this->maxId($this->deliveryOrders),
                'ret_last_id'  => $this->maxId($this->salesReturns),
            ],
        ];
    }

    public function fetchPendingSpbb(int $afterId = 0, int $limit = 10): array
    {
        return $this->filterAfter($this->spbb, $afterId, $limit);
    }

    public function fetchPendingInitialIr(int $afterId = 0, int $limit = 10): array
    {
        return $this->filterAfter($this->initialIr, $afterId, $limit);
    }

    public function fetchPendingHoldResolutions(int $afterId = 0, int $limit = 10): array
    {
        return $this->filterAfter($this->holdResolutions, $afterId, $limit);
    }

    public function fetchReadyDeliveryOrders(int $afterId = 0, int $limit = 10): array
    {
        return $this->filterAfter($this->deliveryOrders, $afterId, $limit);
    }

    public function fetchPendingSalesReturns(int $afterId = 0, int $limit = 10): array
    {
        return $this->filterAfter($this->salesReturns, $afterId, $limit);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function filterAfter(array $rows, int $afterId, int $limit): array
    {
        $filtered = array_values(array_filter(
            $rows,
            static fn (array $r): bool => (int) ($r['id'] ?? 0) > $afterId
        ));

        usort($filtered, static fn (array $a, array $b): int => ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0)));

        return array_slice($filtered, 0, max(1, $limit));
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function maxId(array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        return max(array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $rows));
    }
}
