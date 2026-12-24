<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Controllers\Auth;
use App\Filters\AdminMasterFilter;
use App\Filters\AuthFilter;
use App\Filters\D1PricingRbacFilter;
use App\Filters\D3StandardCostRbacFilter;
use App\Filters\D4QcParameterRbacFilter;
use App\Filters\WarehouseRbacFilter;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Security\Security;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Filters;
use Config\Security as SecurityConfig;
use Config\Services;
use Config\Session as SessionConfig;
use Modules\Core\Repositories\AuthRepositoryInterface;
use Modules\Core\Repositories\EmailOtpRepositoryInterface;
use Modules\Core\Services\AuthService;
use Modules\Core\Services\Contracts\OtpMailerInterface;
use Modules\Core\Services\EmailOtpService;
use Tests\Support\D2\InMemoryAuditLogService;

final class SlidingSessionTest extends CIUnitTestCase
{
    private SlidingTestAuthRepository $repo;
    private InMemoryAuditLogService $audit;
    private int $nowTs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nowTs = time();
        $this->repo  = new SlidingTestAuthRepository();
        $this->audit = new InMemoryAuditLogService();
        Services::injectMock('authService', $this->makeService());
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Services::reset(true);
        parent::tearDown();
    }

    private function makeService(): AuthService
    {
        $clock    = fn (): int => $this->nowTs;
        $mailer   = new SlidingNullOtpMailer();
        $emailOtp = new EmailOtpService($this->repo, $mailer, $this->audit, false, $clock);

        return new AuthService($this->repo, $this->audit, $emailOtp, $clock);
    }

    private function makeRequest(string $path, string $method = 'GET', array $headers = [], array $cookies = []): IncomingRequest
    {
        $appConfig = new App();
        $uri       = new SiteURI($appConfig, ltrim($path, '/'));
        $req       = new IncomingRequest($appConfig, $uri, null, new UserAgent());
        $req->setMethod($method);

        foreach ($headers as $name => $value) {
            $req->setHeader($name, $value);
        }

        if ($cookies !== []) {
            $req->setGlobal('cookie', $cookies);
        }

        return $req;
    }

    private function seedActiveSession(int $userId = 2, ?int $startedAt = null, ?int $lastActivity = null): array
    {
        $login = Services::authService()->verifyMfa($userId, 'pin', '123456', false);
        $data  = $login['session_data'];

        if ($startedAt !== null) {
            $data['login_started_at'] = $startedAt;
        }
        if ($lastActivity !== null) {
            $data['last_activity'] = $lastActivity;
        }

        $session = Services::session();
        $session->set($data);

        return $data;
    }

    public function testSessionAndFilterConfigurationSupportsSafeSlidingAndCsrf(): void
    {
        $sessionConfig = new SessionConfig();
        $this->assertSame(86400, $sessionConfig->expiration);
        $this->assertSame(300, $sessionConfig->timeToUpdate);
        $this->assertFalse(
            $sessionConfig->regenerateDestroy,
            'regenerateDestroy must be false so concurrent AJAX/polling requests do not lose active sessions.'
        );

        $filters = new Filters();
        $except  = (array) ($filters->globals['before']['csrf']['except'] ?? []);
        $this->assertNotContains('auth/session/heartbeat', $except);
        $this->assertNotContains('auth/session/keep-alive', $except);
        foreach ($except as $pattern) {
            $this->assertStringStartsWith('api/v1/', (string) $pattern);
        }
    }

    public function testRealUserActivityExtendsLastActivityAndSlidesSessionCookie(): void
    {
        $filter     = new AuthFilter();
        $session    = Services::session();
        $cookieName = config(SessionConfig::class)->cookieName;
        $sid        = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';

        $this->seedActiveSession(2, $this->nowTs, $this->nowTs);

        $cases = [
            ['GET', 'dashboard/sales', []],
            ['POST', 'sales/orders', []],
            ['PUT', 'master/discount-schemes/1', []],
            ['PATCH', 'master/reject-prices/1', []],
            ['DELETE', 'master/reject-prices/1', []],
            ['POST', 'sales/orders/1/submit', ['X-Requested-With' => 'XMLHttpRequest']],
        ];

        foreach ($cases as $idx => [$method, $path, $headers]) {
            $this->nowTs += 200;
            $expectedExp  = $this->nowTs + 86400;

            $req      = $this->makeRequest($path, $method, $headers, [$cookieName => $sid]);
            $response = service('response', null, false);
            Services::injectMock('request', $req);

            $this->assertNull($filter->before($req), "Expected {$method} {$path} to pass AuthFilter.");
            $this->assertSame($this->nowTs, $session->get('last_activity'));
            $this->assertSame($expectedExp, $session->get('session_expires_at'));

            $filter->after($req, $response);
            $store = $response->getCookieStore();
            $this->assertTrue($store->has($cookieName), "Expected {$cookieName} cookie to slide on {$method} {$path}.");
            $cookie = $store->get($cookieName);
            $this->assertSame($sid, $cookie->getValue());
            $this->assertSame($expectedExp, $cookie->getExpiresTimestamp());
        }
    }

    public function testBackgroundPollingDoesNotExtendActivityOrSessionCookie(): void
    {
        $filter     = new AuthFilter();
        $session    = Services::session();
        $cookieName = config(SessionConfig::class)->cookieName;
        $sid        = 'deadbeef0102030405060708090a0b0c';

        $initialTs = $this->nowTs;
        $this->seedActiveSession(2, $initialTs, $initialTs);
        $initialExpiresAt = $session->get('session_expires_at');

        $pollCases = [
            ['notifications/poll', []],
            ['d2/notifications/poll', []],
            ['production/notifications/poll', []],
            ['api/v1/notifications', []],
            ['warehouse/spbb', ['X-Live-Refresh' => '1']],
            ['warehouse/spbb', ['X-Jfn-Background-Poll' => '1']],
        ];

        $this->nowTs += 900; // 15 minutes later, still well within 1 hour idle lock

        foreach ($pollCases as [$path, $headers]) {
            $req      = $this->makeRequest($path, 'GET', $headers, [$cookieName => $sid]);
            $response = service('response', null, false);
            // Simulate CI4 Session::start() queueing a cookie refresh on XHR polls
            $response->setCookie((new Cookie($cookieName, $sid, ['expires' => $this->nowTs + 86400]))->withPrefix(''));

            Services::injectMock('request', $req);

            $this->assertNull($filter->before($req));
            $this->assertSame($initialTs, $session->get('last_activity'), "Polling {$path} must NOT bump last_activity.");
            $this->assertSame($initialExpiresAt, $session->get('session_expires_at'), "Polling {$path} must NOT bump session_expires_at.");

            $filter->after($req, $response);
            $this->assertFalse(
                $response->getCookieStore()->has($cookieName),
                "Polling {$path} must strip session cookie refresh from response."
            );
        }
    }

    public function testAfterPreservesExplicitCookieDeletionOnLogout(): void
    {
        $filter     = new AuthFilter();
        $cookieName = config(SessionConfig::class)->cookieName;

        $req      = $this->makeRequest('logout', 'POST');
        $response = service('response', null, false);
        $response->setCookie((new Cookie($cookieName, '', ['expires' => time() - 3600]))->withPrefix(''));

        $filter->after($req, $response);

        $this->assertTrue($response->getCookieStore()->has($cookieName));
        $cookie = $response->getCookieStore()->get($cookieName);
        $this->assertSame('', $cookie->getValue());
        $this->assertTrue($cookie->isExpired());
    }

    public function testKeepAliveEndpointEnforcesCsrfRotatesTokenAndPreservesFormSubmission(): void
    {
        $cookieName = config(SessionConfig::class)->cookieName;
        $sid        = '0123456789abcdef0123456789abcdef';
        $this->seedActiveSession(2, $this->nowTs, $this->nowTs);

        // 1. Missing CSRF token is rejected by CI4 Security
        $secConfig = new SecurityConfig();
        $initialReq = $this->makeRequest('auth/session/keep-alive', 'POST', [
            'X-Requested-With' => 'XMLHttpRequest',
        ], [$cookieName => $sid]);
        Services::injectMock('request', $initialReq);
        $security = new Security($secConfig);

        $rejected = false;
        try {
            $security->verify($initialReq);
        } catch (SecurityException) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'Keep-alive endpoint must reject POST requests without a valid CSRF token.');

        // 2. Valid CSRF token passes verification, rotates hash, and controller returns the new token
        $this->nowTs += 180; // 3 minutes into filling a long form
        $tokenName    = $security->getTokenName();
        $validToken   = $security->getHash();

        $keepAliveReq = $this->makeRequest('auth/session/keep-alive', 'POST', [
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept'           => 'application/json',
            'X-CSRF-TOKEN'     => $validToken,
        ], [$cookieName => $sid]);
        $keepAliveReq->setGlobal('post', [$tokenName => $validToken]);

        Services::injectMock('request', $keepAliveReq);
        Services::injectMock('security', $security);

        $security->verify($keepAliveReq);
        $rotatedHash = $security->getHash();
        $this->assertNotSame($validToken, $rotatedHash, 'CSRF token should rotate after valid POST keep-alive.');

        $filter = new AuthFilter();
        $this->assertNull($filter->before($keepAliveReq));

        $controller = new Auth(Services::authService());
        $controller->initController($keepAliveReq, service('response', null, false), service('logger'));
        $res = $controller->sessionKeepAlive();
        $filter->after($keepAliveReq, $res);

        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame($rotatedHash, $res->getHeaderLine('X-CSRF-TOKEN'));
        $this->assertStringContainsString('no-store', $res->getHeaderLine('Cache-Control'));

        $payload = json_decode((string) $res->getBody(), true);
        $this->assertSame('success', $payload['status']);
        $this->assertFalse($payload['locked']);
        $this->assertSame($rotatedHash, $payload['csrf_token']);
        $this->assertSame($rotatedHash, $payload['csrf_hash']);
        $this->assertSame($rotatedHash, $payload['csrf']['hash']);
        $this->assertSame($this->nowTs, $payload['last_activity']);
        $this->assertSame($this->nowTs + 86400, $payload['session_expires_at']);
        $this->assertTrue($res->getCookieStore()->has($cookieName));
        $this->assertSame($this->nowTs + 86400, $res->getCookieStore()->get($cookieName)->getExpiresTimestamp());

        // 3. Subsequent form submission using the token returned by keep-alive succeeds
        $formSubmitReq = $this->makeRequest('sales/orders', 'POST', [], [$cookieName => $sid]);
        $formSubmitReq->setGlobal('post', [$tokenName => $payload['csrf']['hash']]);
        Services::injectMock('request', $formSubmitReq);

        $security->verify($formSubmitReq);
        $this->assertNotSame($rotatedHash, $security->getHash());
    }

    public function testKeepAliveRejectsLockedAndConcurrentSessions(): void
    {
        $filter  = new AuthFilter();
        $session = Services::session();

        // Locked screen returns 423 and does not bump last_activity
        $this->seedActiveSession(2, $this->nowTs, $this->nowTs - 120);
        $oldActivity = $session->get('last_activity');
        $session->set('screen_locked', true);

        $lockedReq = $this->makeRequest('auth/session/keep-alive', 'POST', [
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept'           => 'application/json',
        ]);
        Services::injectMock('request', $lockedReq);
        $lockedResp = $filter->before($lockedReq);
        $this->assertInstanceOf(ResponseInterface::class, $lockedResp);
        $this->assertSame(423, $lockedResp->getStatusCode());
        $this->assertSame($oldActivity, $session->get('last_activity'));

        // Superseded single active session returns 401 VAL-009
        $oldLogin = Services::authService()->verifyMfa(2, 'pin', '123456', false);
        Services::authService()->verifyMfa(2, 'pin', '123456', false); // device 2 supersedes device 1
        $session->set($oldLogin['session_data']);

        $staleReq = $this->makeRequest('auth/session/keep-alive', 'POST', [
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept'           => 'application/json',
        ]);
        Services::injectMock('request', $staleReq);
        $staleResp = $filter->before($staleReq);
        $this->assertInstanceOf(ResponseInterface::class, $staleResp);
        $this->assertSame(401, $staleResp->getStatusCode());
        $body = json_decode((string) $staleResp->getBody(), true);
        $this->assertSame('VAL-009', $body['error_code']);
    }

    public function testAllRbacFiltersSlideSessionExcludePollingAndEnforceSingleSession(): void
    {
        $cookieName = config(SessionConfig::class)->cookieName;
        $sid        = 'fedcba9876543210fedcba9876543210';
        $session    = Services::session();

        $filtersToCheck = [
            [new AdminMasterFilter(), 1, 'admin/users', null],
            [new D1PricingRbacFilter(), 2, 'sales/orders', ['sales']],
            [new D3StandardCostRbacFilter(), 1, 'master/standard-costs', ['admin_master']],
            [new D4QcParameterRbacFilter(), 1, 'qc/parameters', ['admin_master']],
            [new WarehouseRbacFilter(), 6, 'warehouse/spbb', ['warehouse']],
        ];

        foreach ($filtersToCheck as [$filter, $userId, $path, $args]) {
            $class = $filter::class;
            $this->seedActiveSession($userId, $this->nowTs, $this->nowTs);

            // Real request slides activity & cookie
            $this->nowTs += 120;
            $realReq      = $this->makeRequest($path, 'GET', [], [$cookieName => $sid]);
            $realResp     = service('response', null, false);
            Services::injectMock('request', $realReq);

            $this->assertNull($filter->before($realReq, $args), "{$class} should allow valid active session.");
            $this->assertSame($this->nowTs, $session->get('last_activity'), "{$class} must update last_activity.");
            $filter->after($realReq, $realResp, $args);
            $this->assertTrue($realResp->getCookieStore()->has($cookieName), "{$class} must slide session cookie.");

            // Background poll does NOT slide activity or cookie
            $beforePollTs = $session->get('last_activity');
            $this->nowTs += 120;
            $pollReq      = $this->makeRequest($path, 'GET', ['X-Live-Refresh' => '1'], [$cookieName => $sid]);
            $pollResp     = service('response', null, false);
            $pollResp->setCookie((new Cookie($cookieName, $sid, ['expires' => $this->nowTs + 86400]))->withPrefix(''));
            Services::injectMock('request', $pollReq);

            $this->assertNull($filter->before($pollReq, $args));
            $this->assertSame($beforePollTs, $session->get('last_activity'), "{$class} must not bump last_activity on X-Live-Refresh.");
            $filter->after($pollReq, $pollResp, $args);
            $this->assertFalse($pollResp->getCookieStore()->has($cookieName), "{$class} must not slide cookie on X-Live-Refresh.");

            // Concurrent login kicks out old session
            $oldLogin = Services::authService()->verifyMfa($userId, 'pin', '123456', false);
            Services::authService()->verifyMfa($userId, 'pin', '123456', false);
            $session->set($oldLogin['session_data']);
            $staleReq = $this->makeRequest($path, 'GET', ['X-Requested-With' => 'XMLHttpRequest'], [$cookieName => $sid]);
            Services::injectMock('request', $staleReq);

            $staleResp = $filter->before($staleReq, $args);
            $this->assertInstanceOf(ResponseInterface::class, $staleResp, "{$class} must reject superseded single active session.");
            $this->assertSame(401, $staleResp->getStatusCode());
        }
    }
}

final class SlidingNullOtpMailer implements OtpMailerInterface
{
    public function sendOtpCode(string $toEmail, string $fullName, string $otpCode, int $ttlMinutes): void
    {
    }

    public function sendPasswordResetLink(string $toEmail, string $fullName, string $resetUrl, int $ttlMinutes): void
    {
    }
}

final class SlidingTestAuthRepository implements AuthRepositoryInterface, EmailOtpRepositoryInterface
{
    /** @var array<int, array<string, mixed>> */
    public array $users = [];

    public function __construct()
    {
        $passHash = password_hash('Password123!', PASSWORD_BCRYPT);
        $pinHash  = password_hash('123456', PASSWORD_BCRYPT);

        $base = [
            'password_hash'             => $passHash,
            'is_active'                 => true,
            'pin_hash'                  => $pinHash,
            'pin_set_at'                => '2026-10-01 07:30:00+07',
            'first_login_completed_at'  => '2026-10-01 07:30:00+07',
            'mfa_enabled'               => true,
            'failed_login_count'        => 0,
            'locked_until'              => null,
            'last_login_at'             => null,
            'active_session_token'      => null,
            'active_session_updated_at' => null,
        ];

        $this->users = [
            1 => array_merge($base, [
                'id'        => 1,
                'full_name' => 'Andi Pratama',
                'username'  => 'admin_jfn',
                'email'     => 'admin@jfn.co.id',
                'role_id'   => 1,
                'role_code' => 'admin_master',
                'role_name' => 'Admin Master Data',
            ]),
            2 => array_merge($base, [
                'id'        => 2,
                'full_name' => 'Dina Sales',
                'username'  => 'sales_jfn',
                'email'     => 'sales@jfn.co.id',
                'role_id'   => 2,
                'role_code' => 'sales',
                'role_name' => 'Sales Staff',
            ]),
            6 => array_merge($base, [
                'id'        => 6,
                'full_name' => 'Agus Gudang',
                'username'  => 'wh_jfn',
                'email'     => 'warehouse@jfn.co.id',
                'role_id'   => 6,
                'role_code' => 'warehouse',
                'role_name' => 'Warehouse Staff',
            ]),
        ];
    }

    public function transaction(callable $callback): mixed
    {
        return $callback();
    }

    public function findUserByIdentity(string $identity): ?array
    {
        $needle = strtolower(trim($identity));
        foreach ($this->users as $user) {
            if (strtolower($user['username']) === $needle || strtolower($user['email']) === $needle) {
                return $user;
            }
        }

        return null;
    }

    public function findUserById(int $userId): ?array
    {
        return $this->users[$userId] ?? null;
    }

    public function findUserByIdForUpdate(int $userId): ?array
    {
        return $this->findUserById($userId);
    }

    public function updateUser(int $userId, array $data): void
    {
        if (isset($this->users[$userId])) {
            $this->users[$userId] = array_merge($this->users[$userId], $data);
        }
    }

    public function getPermissionsForRole(int $roleId): array
    {
        return match ($roleId) {
            1 => ['sys.master.manage', 'sys.export.report'],
            2 => ['d1.so.create'],
            6 => ['d2.inventory.post'],
            default => [],
        };
    }

    public function countActiveRecoveryCodes(int $userId): int
    {
        return 0;
    }

    public function insertRecoveryCodes(int $userId, array $codeHashes, string $createdAt): void
    {
    }

    public function findActiveRecoveryCodesForUpdate(int $userId): array
    {
        return [];
    }

    public function markRecoveryCodeUsed(int $codeId, string $usedAt): void
    {
    }

    public function invalidateUnusedRecoveryCodes(int $userId, string $usedAt): void
    {
    }

    public function findLatestEmailOtp(int $userId): ?array
    {
        return null;
    }

    public function invalidateUnusedEmailOtps(int $userId, string $usedAt): void
    {
    }

    public function insertEmailOtp(int $userId, string $otpHash, string $expiresAt, string $createdAt): int
    {
        return 1;
    }

    public function findActiveEmailOtpForUpdate(int $userId, string $now): ?array
    {
        return null;
    }

    public function markEmailOtpUsed(int $otpId, string $usedAt): void
    {
    }

    public function findLatestByUserId(int $userId): ?array
    {
        return null;
    }

    public function invalidateUnusedByUserId(int $userId, string $usedAt): void
    {
    }

    public function insertOtp(int $userId, string $otpHash, string $expiresAt, string $createdAt): int
    {
        return 1;
    }

    public function findLatestUnusedForUpdate(int $userId): ?array
    {
        return null;
    }

    public function markOtpUsed(int $otpId, string $usedAt): void
    {
    }

    public function insertAuthToken(int $userId, string $tokenType, string $tokenHash, string $expiresAt, string $createdAt): int
    {
        return 1;
    }

    public function findValidAuthToken(int $tokenId, string $tokenType, string $now): ?array
    {
        return null;
    }

    public function findValidAuthTokenForUpdate(int $tokenId, string $tokenType, string $now): ?array
    {
        return null;
    }

    public function markAuthTokenUsed(int $tokenId, string $usedAt): void
    {
    }

    public function revokeAuthToken(int $tokenId, string $revokedAt): void
    {
    }

    public function revokeUserAuthTokens(int $userId, string $tokenType, string $revokedAt): void
    {
    }
}
