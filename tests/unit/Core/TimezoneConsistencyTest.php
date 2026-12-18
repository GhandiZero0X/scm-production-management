<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Libraries\AppClock;
use App\Modules\D1\Traits\ApiResponseTrait as D1ApiResponseTrait;
use App\Modules\D2\Services\DocumentSequenceService;
use App\Modules\D2\Traits\ApiResponseTrait as D2ApiResponseTrait;
use App\Modules\D3\Traits\ApiResponseTrait as D3ApiResponseTrait;
use App\Modules\D4\Traits\ApiResponseTrait as D4ApiResponseTrait;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Modules\Core\Repositories\UserMfaRepositoryInterface;
use Modules\Core\Services\TotpService;
use Modules\Core\Traits\ApiResponseTrait as CoreApiResponseTrait;
use Tests\Support\D2\InMemoryAuditLogService;

final class TimezoneConsistencyTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        AppClock::resetTestNow();
        AppClock::syncPhpTimezone();
        parent::tearDown();
    }

    public function testAppConfigAndPhpDefaultTimezoneAreAsiaJakarta(): void
    {
        $appConfig = config(App::class);
        $this->assertInstanceOf(App::class, $appConfig);
        $this->assertSame('Asia/Jakarta', $appConfig->appTimezone);
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
    }

    public function testPostgresDatabaseConfigAppliesAsiaJakartaSessionTimezone(): void
    {
        $dbConfig = new class () extends Database {
            public array $default = [
                'DSN'      => '',
                'hostname' => 'localhost',
                'username' => 'postgres',
                'password' => '',
                'database' => 'scm_test',
                'DBDriver' => 'Postgre',
                'port'     => 5432,
            ];

            public array $tests = [
                'DSN'      => 'pgsql:host=localhost;port=5432;dbname=scm_test',
                'DBDriver' => 'Postgre',
            ];
        };

        $this->assertStringContainsString('-c timezone=Asia/Jakarta', (string) ($dbConfig->default['options'] ?? ''));
        $this->assertStringContainsString('timezone=Asia/Jakarta', (string) ($dbConfig->tests['DSN'] ?? ''));
    }

    public function testClockAndHelpersConvertUtcToWibAcrossMidnightBoundary(): void
    {
        $this->assertSame('2026-12-18T03:00:00+07:00', toIsoWib('2026-12-17T20:00:00Z'));
        $this->assertSame('2026-12-18', formatDisplayWib('2026-12-17T20:00:00Z', 'Y-m-d'));
        $this->assertSame('18/12/2026 03:00', formatDisplayWib('2026-12-17T20:00:00Z', 'd/m/Y H:i'));
        $this->assertSame('18/12/2026', formatDisplayWib('2026-12-18', 'd/m/Y'));

        AppClock::setTestNow('2026-11-30T18:00:00Z');

        $this->assertSame('2026-12-01', todayWib());
        $this->assertSame('202612', currentPeriodYmWib());
        $this->assertSame('20261201_010000', fileTimestampWib());
    }

    public function testApiResponseTraitsEmitMetaTimestampWithPlus07Offset(): void
    {
        $previousTz = date_default_timezone_get();
        date_default_timezone_set('UTC');

        try {
            $coreController = new class () {
                use CoreApiResponseTrait;

                public ResponseInterface $response;

                public function __construct()
                {
                    $this->response = Services::response(null, false);
                }

                public function ok(): ResponseInterface
                {
                    return $this->jsonSuccess(['ok' => true]);
                }
            };

            $d1Controller = new class () {
                use D1ApiResponseTrait;

                public ResponseInterface $response;

                public function __construct()
                {
                    $this->response = Services::response(null, false);
                }

                public function ok(): ResponseInterface
                {
                    return $this->apiSuccess(['ok' => true]);
                }
            };

            $d2Controller = new class () {
                use D2ApiResponseTrait;

                public ResponseInterface $response;

                public function __construct()
                {
                    $this->response = Services::response(null, false);
                }

                public function ok(): ResponseInterface
                {
                    return $this->apiSuccess(['ok' => true]);
                }
            };

            $d3Controller = new class () {
                use D3ApiResponseTrait;

                public ResponseInterface $response;

                public function __construct()
                {
                    $this->response = Services::response(null, false);
                }

                public function ok(): ResponseInterface
                {
                    return $this->apiSuccess(['ok' => true]);
                }
            };

            $d4Controller = new class () {
                use D4ApiResponseTrait;

                public ResponseInterface $response;

                public function __construct()
                {
                    $this->response = Services::response(null, false);
                }

                public function ok(): ResponseInterface
                {
                    return $this->apiSuccess(['ok' => true]);
                }
            };

            foreach ([$coreController, $d1Controller, $d2Controller, $d3Controller, $d4Controller] as $controller) {
                $body = json_decode((string) $controller->ok()->getBody(), true, 512, JSON_THROW_ON_ERROR);
                $this->assertMatchesRegularExpression(
                    '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+07:00$/',
                    (string) ($body['meta']['timestamp'] ?? '')
                );
            }
        } finally {
            date_default_timezone_set($previousTz);
        }
    }

    public function testDocumentSequenceServiceComputesPeriodYmInWibAtMonthBoundary(): void
    {
        $fakeDb = new InMemorySequenceConnection();
        $clock  = static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-30T18:00:00Z');
        $svc    = new DocumentSequenceService($fakeDb, $clock);

        $preview = $svc->previewNext('SO');
        $this->assertSame('202612', $preview['period_ym']);
        $this->assertSame('SO-202612-0001', $preview['document_number']);

        $next = $svc->generateNext('SO');
        $this->assertSame('202612', $next['period_ym']);
        $this->assertSame('SO-202612-0001', $next['document_number']);
        $this->assertSame('2026-12-01 01:00:00+07:00', $fakeDb->lastUpdatedAt);
    }

    public function testTotpServiceRemainsRfc6238EpochCompliantWithoutWibOffsetShift(): void
    {
        $repo  = new class () implements UserMfaRepositoryInterface {
            public function transaction(callable $callback): mixed { return $callback(); }
            public function findUserById(int $userId): ?array { return null; }
            public function findUserByIdForUpdate(int $userId): ?array { return null; }
            public function updateUserMfa(int $userId, array $data): void {}
        };
        $audit = new InMemoryAuditLogService();
        $nowTs = 1700000010;
        $clock = static fn (): int => $nowTs;

        $service = new TotpService(
            $repo,
            $audit,
            $clock,
            null,
            static fn (): mixed => null,
            static function (): void {},
            static function (): void {}
        );

        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', $service->computeTotpAtTimestep($secret, (int) floor(59 / 30)));
        $this->assertSame('081804', $service->computeTotpAtTimestep($secret, (int) floor(1111111109 / 30)));
        $this->assertSame('005924', $service->computeTotpAtTimestep($secret, (int) floor(1234567890 / 30)));
        $this->assertSame('279037', $service->computeTotpAtTimestep($secret, (int) floor(2000000000 / 30)));

        $epochStep   = (int) floor($nowTs / 30);
        $shiftedStep = (int) floor(($nowTs + 7 * 3600) / 30);
        $validCode   = $service->computeTotpAtTimestep($secret, $epochStep);
        $shiftedCode = $service->computeTotpAtTimestep($secret, $shiftedStep);

        $this->assertNotSame($validCode, $shiftedCode);
    }
}

final class InMemorySequenceConnection extends BaseConnection
{
    public ?string $lastUpdatedAt = null;
    /** @var array<string, array{id: int, last_number: int}> */
    private array $rows = [];
    private int $nextId = 1;

    public function __construct()
    {
        parent::__construct(['database' => 'in_memory', 'DBDriver' => 'Postgre']);
    }

    public function initialize(): bool { return true; }
    public function connect(bool $persistent = false) { return true; }
    public function reconnect(): bool { return true; }
    public function setDatabase(string $databaseName): bool { return true; }
    public function getVersion(): string { return '18.0'; }
    public function _close(): void {}
    public function affectedRows(): int { return 1; }
    public function error(): array { return ['code' => 0, 'message' => '']; }
    public function insertID() { return 0; }
    protected function execute(string $sql) { return true; }
    protected function prepQuery(string $sql) { return $sql; }
    protected function _transBegin(): bool { return true; }
    protected function _transCommit(): bool { return true; }
    protected function _transRollback(): bool { return true; }
    protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): array|string { return []; }
    protected function _listColumns($table = ''): array|string { return []; }
    protected function _fieldData(string $table): array { return []; }
    protected function _indexData(string $table): array { return []; }
    protected function _foreignKeyData(string $table): array { return []; }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $b    = is_array($binds) ? $binds : [];
        $rows = [];

        if (str_contains($sql, 'INSERT INTO document_sequences')) {
            $key = $b[0] . ':' . $b[1];
            if (! isset($this->rows[$key])) {
                $this->rows[$key] = ['id' => $this->nextId++, 'last_number' => 0];
            }
            $this->lastUpdatedAt = (string) ($b[2] ?? '');
        } elseif (str_contains($sql, 'SELECT id, last_number FROM document_sequences')) {
            $key = $b[0] . ':' . $b[1];
            if (isset($this->rows[$key])) {
                $rows = [$this->rows[$key]];
            }
        } elseif (str_contains($sql, 'SELECT last_number FROM document_sequences')) {
            $key = $b[0] . ':' . $b[1];
            if (isset($this->rows[$key])) {
                $rows = [['last_number' => $this->rows[$key]['last_number']]];
            }
        } elseif (str_contains($sql, 'UPDATE document_sequences')) {
            $nextNumber          = (int) $b[0];
            $this->lastUpdatedAt = (string) $b[1];
            $id                  = (int) $b[2];
            foreach ($this->rows as &$row) {
                if ($row['id'] === $id) {
                    $row['last_number'] = $nextNumber;
                }
            }
            unset($row);
        }

        return new class ($rows) extends BaseResult {
            public function __construct(private array $rows)
            {
                $c = true;
                $r = null;
                parent::__construct($c, $r);
            }

            public function getNumRows(): int { return count($this->rows); }
            public function getResultArray(): array { return $this->rows; }
            public function getRowArray(int $n = 0): ?array { return $this->rows[$n] ?? null; }
            public function getFieldCount(): int { return 0; }
            public function getFieldNames(): array { return []; }
            public function getFieldData(): array { return []; }
            public function freeResult(): void {}
            public function dataSeek(int $n = 0): bool { return true; }
            protected function fetchAssoc() { return false; }
            protected function fetchObject(string $className = 'stdClass') { return false; }
        };
    }
}
