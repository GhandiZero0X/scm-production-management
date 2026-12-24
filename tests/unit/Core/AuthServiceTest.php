<?php

declare(strict_types=1);

use App\Filters\AuthFilter;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\AuthRepositoryInterface;
use Modules\Core\Repositories\EmailOtpRepositoryInterface;
use Modules\Core\Services\AuthService;
use Modules\Core\Services\Contracts\OtpMailerInterface;
use Modules\Core\Services\EmailOtpService;
use Tests\Support\D2\InMemoryAuditLogService;

final class AuthServiceTest extends CIUnitTestCase
{
    private InMemoryAuthRepository $repo;
    private InMemoryAuditLogService $audit;
    private int $nowTs;
    /** @var list<array{to: string, subject: string, body: string}> */
    private array $sentMails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->nowTs     = strtotime('2026-12-17 10:00:00+07:00');
        $this->repo      = new InMemoryAuthRepository();
        $this->audit     = new InMemoryAuditLogService();
        $this->sentMails = [];
    }

    protected function tearDown(): void
    {
        Services::reset(true);
        parent::tearDown();
    }

    private function makeService(bool $emailOtpEnabled = false): AuthService
    {
        $clock  = fn (): int => $this->nowTs;
        $mailer = new FakeAuthOtpMailer($this->sentMails);

        $emailOtp = new EmailOtpService($this->repo, $mailer, $this->audit, $emailOtpEnabled, $clock);

        return new AuthService($this->repo, $this->audit, $emailOtp, $clock);
    }

    public function testLoginValidationWrongPasswordLockoutAndInactiveAccount(): void
    {
        $service = $this->makeService();

        // Empty input -> VAL-005
        try {
            $service->attemptCredentialLogin('', '');
            $this->fail('Expected VAL-005');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-005', $e->getErrorCode());
        }

        // Inactive user -> VAL-006 without leaking status
        try {
            $service->attemptCredentialLogin('inactive_user', 'Password123!');
            $this->fail('Expected VAL-006');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-006', $e->getErrorCode());
        }

        // 4 failed password attempts -> VAL-006 each time, not locked yet
        for ($i = 1; $i <= 4; $i++) {
            try {
                $service->attemptCredentialLogin('sales_jfn', 'WrongPass!');
                $this->fail('Expected VAL-006');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-006', $e->getErrorCode());
            }
            $this->assertSame($i, $this->repo->users[2]['failed_login_count']);
            $this->assertNull($this->repo->users[2]['locked_until']);
        }

        // 5th failed password attempt -> sets locked_until = now + 15 min
        try {
            $service->attemptCredentialLogin('sales_jfn', 'WrongPass!');
            $this->fail('Expected VAL-006');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-006', $e->getErrorCode());
        }
        $this->assertSame(5, $this->repo->users[2]['failed_login_count']);
        $this->assertNotNull($this->repo->users[2]['locked_until']);

        // 6th attempt even with CORRECT password -> immediately rejected with VAL-007c
        try {
            $service->attemptCredentialLogin('sales_jfn', 'Password123!');
            $this->fail('Expected VAL-007c');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007c', $e->getErrorCode());
        }

        // Advance time 16 minutes -> lockout expires, valid password enters MFA_VERIFY (not logged in yet)
        $this->nowTs += 960;
        $res = $service->attemptCredentialLogin('sales_jfn', 'Password123!', true);
        $this->assertSame(AuthService::STAGE_MFA_VERIFY, $res['stage']);
        $this->assertFalse($res['pending_session']['is_logged_in']);
        $this->assertFalse($res['pending_session']['mfa_verified']);
        $this->assertSame(2, $res['pending_session']['auth_pending_user_id']);
        $this->assertSame($this->nowTs + 600, $res['pending_session']['auth_pending_expires_at']);
    }

    public function testFirstLoginSetupPinGeneratesRecoveryCodesOnlyForAdminMaster(): void
    {
        $service = $this->makeService();

        // Non-admin onboarding (sales_baru)
        $login = $service->attemptCredentialLogin('sales_baru', 'Password123!', true);
        $this->assertSame(AuthService::STAGE_SETUP_PIN, $login['stage']);
        $this->assertFalse($login['pending_session']['is_logged_in']);

        // Invalid PIN formats -> VAL-007b
        foreach ([['12345', '12345'], ['abcdef', 'abcdef'], ['123456', '654321']] as [$p, $c]) {
            try {
                $service->completeFirstLoginPinSetup(10, $p, $c);
                $this->fail('Expected VAL-007b');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-007b', $e->getErrorCode());
            }
        }

        $res = $service->completeFirstLoginPinSetup(10, '654321', '654321', true, [
            'ip_address' => '10.0.0.5',
            'user_agent' => 'PHPUnit',
        ]);

        $this->assertTrue($res['user']['mfa_enabled']);
        $this->assertNotNull($res['user']['pin_hash']);
        $this->assertNotNull($res['user']['first_login_completed_at']);
        // Non-admin must NOT receive recovery codes
        $this->assertSame([], $res['recovery_codes']);
        $this->assertCount(0, $this->repo->recoveryCodesForUser(10));
        $this->assertTrue($res['session_data']['is_logged_in']);
        $this->assertTrue($res['session_data']['mfa_verified']);
        $this->assertSame($this->nowTs, $res['session_data']['login_started_at']);
        $this->assertNotNull($res['remember_token']);

        // Admin onboarding (admin_baru, role_code = admin_master) MUST generate 8 recovery codes
        $adminRes = $service->completeFirstLoginPinSetup(12, '654321', '654321', false, [
            'ip_address' => '10.0.0.6',
            'user_agent' => 'PHPUnit',
        ]);
        $this->assertCount(8, $adminRes['recovery_codes']);
        $this->assertCount(8, $this->repo->recoveryCodesForUser(12));

        // Audit log contains PIN_SETUP + LOGIN_SUCCESS
        $actions = array_column($this->audit->records, 'action');
        $this->assertContains('PIN_SETUP', $actions);
        $this->assertContains('LOGIN_SUCCESS', $actions);

        $pinSetupLog = array_values(array_filter($this->audit->records, static fn ($r) => $r['action'] === 'PIN_SETUP'))[0];
        $this->assertSame('FIRST_LOGIN', $pinSetupLog['payload']['method']);
        $this->assertTrue($pinSetupLog['payload']['mfa_enabled']);
    }

    public function testAntiBypassMfaPendingStageAndAuthFilter(): void
    {
        $service = $this->makeService();

        // assertPendingStage rejects wrong stage & expired pending state
        try {
            $service->assertPendingStage([
                'auth_pending_user_id'    => 2,
                'auth_pending_stage'      => AuthService::STAGE_MFA_VERIFY,
                'auth_pending_expires_at' => $this->nowTs + 300,
            ], AuthService::STAGE_SETUP_PIN);
            $this->fail('Expected VAL-009');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-009', $e->getErrorCode());
        }

        try {
            $service->assertPendingStage([
                'auth_pending_user_id'    => 2,
                'auth_pending_stage'      => AuthService::STAGE_MFA_VERIFY,
                'auth_pending_expires_at' => $this->nowTs - 1,
            ], AuthService::STAGE_MFA_VERIFY);
            $this->fail('Expected VAL-009 for expired pending session');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-009', $e->getErrorCode());
        }

        // AuthFilter blocks pending SETUP_PIN from web dashboard -> redirects to auth/create-pin
        $session = Services::session();
        $session->set([
            'auth_pending_user_id'    => 10,
            'auth_pending_stage'      => AuthService::STAGE_SETUP_PIN,
            'auth_pending_expires_at' => time() + 600,
            'is_logged_in'            => false,
            'mfa_verified'            => false,
        ]);

        $filter      = new AuthFilter();
        $appConfig   = new App();
        $webUri      = new SiteURI($appConfig, 'dashboard/sales');
        $webRequest  = new IncomingRequest($appConfig, $webUri, null, new UserAgent());
        Services::injectMock('request', $webRequest);
        $webResponse = $filter->before($webRequest);
        $this->assertInstanceOf(ResponseInterface::class, $webResponse);
        $this->assertStringContainsString('auth/create-pin', $webResponse->getHeaderLine('Location'));

        // AuthFilter blocks pending MFA_VERIFY from /api/v1/auth/me -> 401 VAL-009 JSON
        $session->set([
            'auth_pending_user_id'    => 2,
            'auth_pending_stage'      => AuthService::STAGE_MFA_VERIFY,
            'auth_pending_expires_at' => time() + 600,
            'is_logged_in'            => false,
            'mfa_verified'            => false,
        ]);
        $apiUri      = new SiteURI($appConfig, 'api/v1/auth/me');
        $apiRequest  = new IncomingRequest($appConfig, $apiUri, null, new UserAgent());
        Services::injectMock('request', $apiRequest);
        $apiResponse = $filter->before($apiRequest);
        $this->assertInstanceOf(ResponseInterface::class, $apiResponse);
        $this->assertSame(401, $apiResponse->getStatusCode());
        $body = json_decode((string) $apiResponse->getBody(), true);
        $this->assertSame('VAL-009', $body['error_code']);
    }

    public function testOfflinePinVerificationSuccessAndLockout(): void
    {
        $service = $this->makeService();

        // 4 wrong PINs -> VAL-007 + PIN_FAILED audit
        for ($i = 1; $i <= 4; $i++) {
            try {
                $service->verifyMfa(2, 'pin', '000000');
                $this->fail('Expected VAL-007');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-007', $e->getErrorCode());
            }
        }
        $this->assertSame(4, $this->repo->users[2]['failed_login_count']);

        // 5th wrong PIN -> VAL-007c lockout
        try {
            $service->verifyMfa(2, 'pin', '000000');
            $this->fail('Expected VAL-007c');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007c', $e->getErrorCode());
        }
        $this->assertNotNull($this->repo->users[2]['locked_until']);

        // Reset clock past lockout -> valid PIN succeeds with OFFLINE_PIN
        $this->nowTs += 1000;
        $res = $service->verifyMfa(2, 'pin', '123456', false, ['ip_address' => '10.0.0.10']);
        $this->assertSame('OFFLINE_PIN', $res['method']);
        $this->assertTrue($res['session_data']['is_logged_in']);
        $this->assertTrue($res['session_data']['mfa_verified']);
        $this->assertSame(0, $this->repo->users[2]['failed_login_count']);
        $this->assertNull($this->repo->users[2]['locked_until']);

        $actions = array_column($this->audit->records, 'action');
        $this->assertContains('PIN_FAILED', $actions);
        $this->assertContains('LOGIN_SUCCESS', $actions);
    }

    public function testRecoveryCodeAdminMasterOnlyAndSingleUseAntiReplay(): void
    {
        $service = $this->makeService();

        // admin_master first use succeeds
        $res = $service->verifyMfa(1, 'recovery', 'REC-ADMIN-001');
        $this->assertSame('RECOVERY_CODE', $res['method']);
        $this->assertTrue($res['session_data']['is_logged_in']);

        // Second use of the exact same code fails with VAL-008
        try {
            $service->verifyMfa(1, 'recovery', 'REC-ADMIN-001');
            $this->fail('Expected VAL-008 on replay');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-008', $e->getErrorCode());
        }

        // admin_master can regenerate recovery codes
        $regen = $service->regenerateRecoveryCodes(1);
        $this->assertCount(8, $regen['recovery_codes']);
        $this->assertCount(8, $this->repo->recoveryCodesForUser(1));

        // Non-admin (sales & warehouse) MUST be rejected with 403 and SECURITY/ACCESS_DENIED audit
        foreach ([2, 6] as $nonAdminId) {
            try {
                $service->verifyMfa($nonAdminId, 'recovery', 'REC-ADMIN-001');
                $this->fail('Expected 403 for non-admin recovery verification');
            } catch (DomainValidationException $e) {
                $this->assertSame(403, $e->getHttpStatus());
                $this->assertSame('VAL-014', $e->getErrorCode());
            }

            try {
                $service->regenerateRecoveryCodes($nonAdminId);
                $this->fail('Expected 403 for non-admin recovery regeneration');
            } catch (DomainValidationException $e) {
                $this->assertSame(403, $e->getHttpStatus());
                $this->assertSame('VAL-014', $e->getErrorCode());
            }
        }

        $deniedLogs = array_values(array_filter(
            $this->audit->records,
            static fn ($r) => $r['event_category'] === 'SECURITY' && $r['action'] === 'ACCESS_DENIED' && $r['status'] === 'FAILED'
        ));
        $this->assertCount(4, $deniedLogs);
    }

    public function testEmailOtpDisabledStubAndEnabledAntiReplay(): void
    {
        // Disabled mode: sendOtp returns graceful disabled result, never 500
        $disabledService = $this->makeService(false);
        $stubRes         = $disabledService->resendOtpForPendingUser(2);
        $this->assertFalse($stubRes['enabled']);
        $this->assertFalse($stubRes['sent']);

        try {
            $disabledService->verifyMfa(2, 'otp', '123456');
            $this->fail('Expected VAL-007');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
        }
        $this->assertSame(0, $this->repo->users[2]['failed_login_count']);

        // Enabled mode: sends OTP, enforces 60s cooldown, verifies once, blocks replay
        $enabledService = $this->makeService(true);
        $sendRes        = $enabledService->resendOtpForPendingUser(2);
        $this->assertTrue($sendRes['sent']);
        $this->assertCount(1, $this->sentMails);

        preg_match('/Kode OTP login Anda: (\d{6})/', $this->sentMails[0]['body'], $m);
        $otp = $m[1] ?? '';
        $this->assertMatchesRegularExpression('/^\d{6}$/', $otp);

        // Cooldown blocks immediate resend
        try {
            $enabledService->resendOtpForPendingUser(2);
            $this->fail('Expected cooldown VAL-007');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
        }

        // First verify succeeds
        $ok = $enabledService->verifyMfa(2, 'otp', $otp);
        $this->assertSame('EMAIL_OTP', $ok['method']);

        // Replay fails with VAL-007
        try {
            $enabledService->verifyMfa(2, 'otp', $otp);
            $this->fail('Expected VAL-007 on OTP replay');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
        }
    }

    public function testIdleLockThirtySecondsAndAbsoluteLifetime24Hours(): void
    {
        $prevIdle = getenv('auth.idleLockSeconds');
        unset($_ENV['auth.idleLockSeconds'], $_SERVER['auth.idleLockSeconds']);
        putenv('auth.idleLockSeconds');

        // Default is 3600 seconds (1 hour)
        $defaultService = $this->makeService();
        $this->assertSame(3600, $defaultService->getIdleLockSeconds());

        $_ENV['auth.idleLockSeconds']    = '30';
        $_SERVER['auth.idleLockSeconds'] = '30';
        putenv('auth.idleLockSeconds=30');

        try {
            $service = $this->makeService();
            $this->assertSame(30, $service->getIdleLockSeconds());
            $login   = $service->verifyMfa(2, 'pin', '123456', false);
            $token   = (string) $login['session_data']['session_token'];
            $this->assertNotNull($this->repo->users[2]['active_session_token']);
            $this->assertFalse($login['session_data']['screen_locked']);

            // Exactly 30s idle is NOT locked yet
            $this->assertFalse($service->isIdleLockExceeded($this->nowTs - 30));

            // 31s triggers lock (session token stays intact)
            $this->assertTrue($service->isIdleLockExceeded($this->nowTs - 31));
            $this->assertNotNull($this->repo->users[2]['active_session_token']);

            // recordScreenLocked logs AUTH / SCREEN_LOCKED / SUCCESS without destroying token
            $service->recordScreenLocked([
                'user_id'   => 2,
                'username'  => 'sales_jfn',
                'role_code' => 'sales',
            ], ['ip_address' => '10.0.0.10']);
            $this->assertNotNull($this->repo->users[2]['active_session_token']);

            // Absolute 24h lifetime: 86400s valid, 86401s throws VAL-009 and clears active_session_token
            $service->checkAbsoluteSessionLifetime($this->nowTs - 86400, [
                'user_id'       => 2,
                'username'      => 'sales_jfn',
                'role_code'     => 'sales',
                'session_token' => $token,
            ]);

            try {
                $service->checkAbsoluteSessionLifetime($this->nowTs - 86401, [
                    'user_id'       => 2,
                    'username'      => 'sales_jfn',
                    'role_code'     => 'sales',
                    'session_token' => $token,
                ]);
                $this->fail('Expected VAL-009 for 24h absolute lifetime');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-009', $e->getErrorCode());
            }
            $this->assertNull($this->repo->users[2]['active_session_token']);
            $this->assertNull($this->repo->users[2]['active_session_updated_at']);

            $lockLogs = array_values(array_filter($this->audit->records, static fn ($r) => $r['action'] === 'SCREEN_LOCKED'));
            $this->assertCount(1, $lockLogs);
            $this->assertSame('IDLE_LOCK', $lockLogs[0]['payload']['reason']);
            $this->assertSame(30, $lockLogs[0]['payload']['idle_seconds']);

            $logoutLogs = array_values(array_filter($this->audit->records, static fn ($r) => $r['action'] === 'LOGOUT'));
            $this->assertCount(1, $logoutLogs);
            $this->assertSame('SESSION_EXPIRED_24H', $logoutLogs[0]['payload']['reason']);
        } finally {
            if ($prevIdle === false) {
                unset($_ENV['auth.idleLockSeconds'], $_SERVER['auth.idleLockSeconds']);
                putenv('auth.idleLockSeconds');
            } else {
                $_ENV['auth.idleLockSeconds']    = $prevIdle;
                $_SERVER['auth.idleLockSeconds'] = $prevIdle;
                putenv('auth.idleLockSeconds=' . $prevIdle);
            }
        }
    }

    public function testAuthFilterIdleLockScreenAndAbsoluteLifetime(): void
    {
        $prevIdle = getenv('auth.idleLockSeconds');
        $_ENV['auth.idleLockSeconds']    = '30';
        $_SERVER['auth.idleLockSeconds'] = '30';
        putenv('auth.idleLockSeconds=30');

        $this->nowTs = time();
        $service     = $this->makeService();
        Services::injectMock('authService', $service);
        $session   = Services::session();
        $filter    = new AuthFilter();
        $appConfig = new App();

        try {
            // 1. Background poll (api/v1/notifications) must NOT bump last_activity
            $login1      = $service->verifyMfa(2, 'pin', '123456', false);
            $oldActivity = time() - 10;
            $session->set(array_merge($login1['session_data'], [
                'login_started_at' => time() - 60,
                'last_activity'    => $oldActivity,
                'screen_locked'    => false,
            ]));
            $pollReq = new IncomingRequest($appConfig, new SiteURI($appConfig, 'api/v1/notifications'), null, new UserAgent());
            Services::injectMock('request', $pollReq);
            $this->assertNull($filter->before($pollReq));
            $this->assertSame($oldActivity, $session->get('last_activity'));

            // 2. Idle > 30s with lock_screen_enabled = true -> API 423 Locked, keeps session & active_session_token
            $session->set(array_merge($login1['session_data'], [
                'login_started_at'    => $this->nowTs - 120,
                'last_activity'       => $this->nowTs - 35,
                'lock_screen_enabled' => true,
                'screen_locked'       => false,
            ]));
            $apiReq = new IncomingRequest($appConfig, new SiteURI($appConfig, 'api/v1/auth/me'), null, new UserAgent());
            Services::injectMock('request', $apiReq);
            $respLocked = $filter->before($apiReq);
            $this->assertInstanceOf(ResponseInterface::class, $respLocked);
            $this->assertSame(423, $respLocked->getStatusCode());
            $lockedBody = json_decode((string) $respLocked->getBody(), true);
            $this->assertTrue($lockedBody['locked'] ?? false);
            $this->assertTrue($session->get('screen_locked'));
            $this->assertGreaterThan(0, (int) $session->get('locked_at'));
            $this->assertSame(2, (int) $session->get('user_id'));
            $this->assertNotNull($this->repo->users[2]['active_session_token']);

            // 2b. Idle > 30s with lock_screen_enabled = false -> STILL ALLOWED (no automatic lock)
            $session->set(array_merge($login1['session_data'], [
                'login_started_at'    => time() - 120,
                'last_activity'       => time() - 600,
                'lock_screen_enabled' => false,
                'screen_locked'       => false,
            ]));
            $allowReq = new IncomingRequest($appConfig, new SiteURI($appConfig, 'dashboard/sales'), null, new UserAgent());
            Services::injectMock('request', $allowReq);
            $this->assertNull($filter->before($allowReq));
            $this->assertFalse($session->get('screen_locked'));
            $this->assertNotNull($this->repo->users[2]['active_session_token']);

            // Restore locked state for step 3
            $session->set(array_merge($login1['session_data'], [
                'login_started_at'    => $this->nowTs - 120,
                'last_activity'       => $this->nowTs - 35,
                'lock_screen_enabled' => true,
                'screen_locked'       => true,
                'locked_at'           => $this->nowTs - 5,
            ]));
            $session->remove('lock_return_url');

            // 3. Web request while screen_locked === true -> redirects to auth/lock-screen and stores lock_return_url
            $webLockedReq = new IncomingRequest($appConfig, new SiteURI($appConfig, 'dashboard/sales'), null, new UserAgent());
            $webLockedReq->setMethod('GET');
            Services::injectMock('request', $webLockedReq);
            $respWebLocked = $filter->before($webLockedReq);
            $this->assertInstanceOf(ResponseInterface::class, $respWebLocked);
            $this->assertStringContainsString('auth/lock-screen', $respWebLocked->getHeaderLine('Location'));
            $this->assertSame('/dashboard/sales', $session->get('lock_return_url'));

            // 4. Polling while screen_locked === true -> 423 Locked with no sensitive data
            $pollLockedReq = new IncomingRequest($appConfig, new SiteURI($appConfig, 'api/v1/notifications'), null, new UserAgent());
            Services::injectMock('request', $pollLockedReq);
            $respPollLocked = $filter->before($pollLockedReq);
            $this->assertInstanceOf(ResponseInterface::class, $respPollLocked);
            $this->assertSame(423, $respPollLocked->getStatusCode());

            // 5. Absolute > 86400s even while screen_locked === true -> LOGGED OUT & clears active_session_token
            $session->set(array_merge($login1['session_data'], [
                'login_started_at' => $this->nowTs - 86401,
                'last_activity'    => $this->nowTs - 10,
                'screen_locked'    => true,
            ]));
            $webReq = new IncomingRequest($appConfig, new SiteURI($appConfig, 'dashboard/sales'), null, new UserAgent());
            Services::injectMock('request', $webReq);
            $respExp = $filter->before($webReq);
            $this->assertInstanceOf(ResponseInterface::class, $respExp);
            $this->assertStringContainsString('session_notice=expired_24h', $respExp->getHeaderLine('Location'));
            $this->assertNull($this->repo->users[2]['active_session_token']);

            // 6. Single Active Session: concurrent login while screen_locked === true kicks out old session
            $loginOld = $service->verifyMfa(2, 'pin', '123456', false);
            $service->verifyMfa(2, 'pin', '123456', false); // device 2 supersedes device 1
            $session->set(array_merge($loginOld['session_data'], [
                'login_started_at' => $this->nowTs - 60,
                'last_activity'    => $this->nowTs - 50,
                'screen_locked'    => true,
            ]));
            $concurrentReq = new IncomingRequest($appConfig, new SiteURI($appConfig, 'dashboard/sales'), null, new UserAgent());
            Services::injectMock('request', $concurrentReq);
            $respConcurrent = $filter->before($concurrentReq);
            $this->assertInstanceOf(ResponseInterface::class, $respConcurrent);
            $this->assertStringContainsString('login', $respConcurrent->getHeaderLine('Location'));
        } finally {
            Services::resetSingle('authService');
            if ($prevIdle === false) {
                unset($_ENV['auth.idleLockSeconds'], $_SERVER['auth.idleLockSeconds']);
                putenv('auth.idleLockSeconds');
            } else {
                $_ENV['auth.idleLockSeconds']    = $prevIdle;
                $_SERVER['auth.idleLockSeconds'] = $prevIdle;
                putenv('auth.idleLockSeconds=' . $prevIdle);
            }
        }
    }

    public function testUpdateLockScreenSettingPersistsAndLogsSecurityAudit(): void
    {
        $service = $this->makeService();
        $this->assertTrue($this->repo->users[2]['auto_logout_enabled'] ?? true);

        $resOff = $service->updateLockScreenSetting(2, false, [
            'ip_address' => '10.0.0.50',
            'user_agent' => 'PHPUnit',
        ]);
        $this->assertFalse($resOff['lock_screen_enabled']);
        $this->assertTrue($resOff['previous']);
        $this->assertFalse($this->repo->users[2]['auto_logout_enabled']);

        $loginAfterToggle = $service->verifyMfa(2, 'pin', '123456', false);
        $this->assertFalse($loginAfterToggle['session_data']['lock_screen_enabled']);

        $resOn = $service->updateLockScreenSetting(2, true, [
            'ip_address' => '10.0.0.50',
            'user_agent' => 'PHPUnit',
        ]);
        $this->assertTrue($resOn['lock_screen_enabled']);
        $this->assertFalse($resOn['previous']);
        $this->assertTrue($this->repo->users[2]['auto_logout_enabled']);

        $auditLogs = array_values(array_filter(
            $this->audit->records,
            static fn ($r) => $r['event_category'] === 'SECURITY' && $r['action'] === 'UPDATE' && $r['entity_type'] === 'users'
        ));
        $this->assertCount(2, $auditLogs);
        $this->assertSame(['lock_screen_enabled' => true], $auditLogs[0]['old_values']);
        $this->assertSame(['lock_screen_enabled' => false], $auditLogs[0]['new_values']);
        $this->assertSame(['lock_screen_enabled' => false], $auditLogs[1]['old_values']);
        $this->assertSame(['lock_screen_enabled' => true], $auditLogs[1]['new_values']);
    }

    public function testVerifyUnlockPinSuccessWrongAttemptsAndLockout(): void
    {
        $service = $this->makeService();
        $login   = $service->verifyMfa(2, 'pin', '123456', false);
        $this->assertNotNull($login['session_data']['session_token']);

        // 1. Empty or non-6-digit PIN -> VAL-007b
        foreach (['', '12345', '12ab56'] as $invalidFormat) {
            try {
                $service->verifyUnlockPin(2, $invalidFormat, ['ip_address' => '10.0.0.50']);
                $this->fail('Expected VAL-007b for invalid PIN format');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-007b', $e->getErrorCode());
            }
        }

        // 2. Wrong PIN twice -> increments failed_login_count, does not lock yet
        for ($i = 1; $i <= 2; $i++) {
            try {
                $service->verifyUnlockPin(2, '999999', ['ip_address' => '10.0.0.50']);
                $this->fail('Expected VAL-007 for wrong PIN');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-007', $e->getErrorCode());
            }
            $this->assertSame($i, $this->repo->users[2]['failed_login_count']);
            $this->assertNull($this->repo->users[2]['locked_until']);
        }

        // 3. Valid 6-digit PIN -> resets failed_login_count = 0, logs SCREEN_UNLOCK without PIN leak
        $ok = $service->verifyUnlockPin(2, '123456', ['ip_address' => '10.0.0.50'], $this->nowTs - 120);
        $this->assertSame(2, $ok['user']['id']);
        $this->assertSame(0, $this->repo->users[2]['failed_login_count']);
        $this->assertNull($this->repo->users[2]['locked_until']);

        $unlockLogs = array_values(array_filter(
            $this->audit->records,
            static fn ($r) => $r['event_category'] === 'AUTH' && $r['action'] === 'SCREEN_UNLOCK' && $r['status'] === 'SUCCESS'
        ));
        $this->assertCount(1, $unlockLogs);
        $this->assertSame('OFFLINE_PIN', $unlockLogs[0]['payload']['method'] ?? null);
        $this->assertStringNotContainsString('123456', (string) json_encode($unlockLogs[0]));
        $this->assertStringNotContainsString('999999', (string) json_encode($this->audit->records));

        // 4. 5 consecutive wrong PINs -> locks account (locked_until set), clears token, throws VAL-007c
        for ($i = 1; $i <= 4; $i++) {
            try {
                $service->verifyUnlockPin(2, '00000' . $i, ['ip_address' => '10.0.0.50']);
                $this->fail('Expected VAL-007');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-007', $e->getErrorCode());
            }
        }
        try {
            $service->verifyUnlockPin(2, '000005', ['ip_address' => '10.0.0.50']);
            $this->fail('Expected VAL-007c on 5th failed attempt');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007c', $e->getErrorCode());
        }
        $this->assertSame(5, $this->repo->users[2]['failed_login_count']);
        $this->assertNotNull($this->repo->users[2]['locked_until']);
        $this->assertNull($this->repo->users[2]['active_session_token']);
    }

    public function testChangePinBySelfSuccessValidationAndAuditLogWithoutLeak(): void
    {
        $service = $this->makeService();
        $login   = $service->verifyMfa(2, 'pin', '123456', false);
        $token   = (string) ($login['session_data']['session_token'] ?? '');
        $oldHash = (string) $this->repo->users[2]['pin_hash'];
        $this->assertNotEmpty($token);

        // 1. Wrong current password -> rejected & logs SECURITY/PIN_UPDATE/FAILED
        try {
            $service->changePinBySelf(2, 'WrongPassword!', '654321', '654321', '10.0.0.60', 'PHPUnit');
            $this->fail('Expected VAL-006 for wrong password');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-006', $e->getErrorCode());
        }

        $failedLogs = array_values(array_filter(
            $this->audit->records,
            static fn ($r) => $r['event_category'] === 'SECURITY' && $r['action'] === 'PIN_UPDATE' && $r['status'] === 'FAILED'
        ));
        $this->assertCount(1, $failedLogs);
        $this->assertSame('INVALID_PASSWORD', $failedLogs[0]['payload']['reason'] ?? null);

        // 2. Invalid format (non-6-digit) & mismatch confirmation -> rejected
        foreach ([['12345', '12345'], ['12ab56', '12ab56'], ['654321', '111111']] as [$np, $cp]) {
            try {
                $service->changePinBySelf(2, 'Password123!', $np, $cp, '10.0.0.60', 'PHPUnit');
                $this->fail('Expected VAL-007b for invalid PIN input');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-007b', $e->getErrorCode());
            }
        }

        // 3. Same as current PIN -> rejected
        try {
            $service->changePinBySelf(2, 'Password123!', '123456', '123456', '10.0.0.60', 'PHPUnit');
            $this->fail('Expected VAL-007b for reusing current PIN');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007b', $e->getErrorCode());
            $this->assertSame('PIN baru tidak boleh sama dengan PIN saat ini.', $e->getMessage());
        }

        // 4. Valid PIN update -> updates hash & pin_set_at, keeps active_session_token, logs SUCCESS without leaking PIN/hash
        $newPin = '789012';
        $result = $service->changePinBySelf(2, 'Password123!', $newPin, $newPin, '10.0.0.60', 'PHPUnit');
        $this->assertNotEmpty($result['pin_set_at']);
        $this->assertSame($result['pin_set_at'], $this->repo->users[2]['pin_set_at']);
        $updatedHash = (string) $this->repo->users[2]['pin_hash'];
        $this->assertNotSame($newPin, $updatedHash);
        $this->assertNotSame($oldHash, $updatedHash);
        $this->assertTrue(password_verify($newPin, $updatedHash));
        $this->assertTrue($service->validateActiveSession(2, $token)['valid']);

        $successLogs = array_values(array_filter(
            $this->audit->records,
            static fn ($r) => $r['event_category'] === 'SECURITY' && $r['action'] === 'PIN_UPDATE' && $r['status'] === 'SUCCESS'
        ));
        $this->assertCount(1, $successLogs);
        $this->assertTrue($successLogs[0]['new_values']['pin_updated'] ?? false);
        $encoded = (string) json_encode($successLogs[0]);
        $this->assertStringNotContainsString($newPin, $encoded);
        $this->assertStringNotContainsString($updatedHash, $encoded);
        $this->assertStringNotContainsString($oldHash, $encoded);
    }

    public function testForgotAndResetPasswordSingleUseAndRememberRevocation(): void
    {
        $service = $this->makeService(true);

        // Issue a remember token first
        $login = $service->verifyMfa(2, 'pin', '123456', true);
        $this->assertNotNull($service->resolveRememberedUser($login['remember_token']));

        // Non-existent vs existing user both return identical generic message
        $r1 = $service->requestPasswordReset('nobody@jfn.co.id', 'http://localhost/auth/reset-password');
        $r2 = $service->requestPasswordReset('sales_jfn', 'http://localhost/auth/reset-password');
        $this->assertSame($r1['message'], $r2['message']);
        $this->assertFalse($r1['processed']);
        $this->assertTrue($r2['processed']);
        $this->assertCount(1, $this->sentMails);

        preg_match('#http://localhost/auth/reset-password/(\d+\.[a-f0-9]{64})#', $this->sentMails[0]['body'], $m);
        $rawToken = $m[1] ?? '';
        $this->assertNotSame('', $rawToken);
        $this->assertNotNull($service->validateResetToken($rawToken));

        // Weak passwords fail VAL-013
        foreach ([['short1', 'short1'], ['onlyletters', 'onlyletters'], ['12345678', '12345678'], ['ValidPass1', 'Mismatch1']] as [$pw, $cf]) {
            try {
                $service->resetPassword($rawToken, $pw, $cf);
                $this->fail('Expected VAL-013');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-013', $e->getErrorCode());
            }
        }

        // Valid password reset succeeds, revokes remember tokens, logs SECURITY PASSWORD_RESET
        $service->resetPassword($rawToken, 'NewPass123', 'NewPass123');
        $this->assertTrue(password_verify('NewPass123', $this->repo->users[2]['password_hash']));
        $this->assertNull($service->resolveRememberedUser($login['remember_token']));
        $this->assertNull($service->validateResetToken($rawToken));

        // Reusing reset token fails VAL-013
        try {
            $service->resetPassword($rawToken, 'Another123', 'Another123');
            $this->fail('Expected VAL-013 on token reuse');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-013', $e->getErrorCode());
        }

        $secLogs = array_values(array_filter($this->audit->records, static fn ($r) => $r['action'] === 'PASSWORD_RESET'));
        $this->assertCount(1, $secLogs);
        $this->assertSame('SECURITY', $secLogs[0]['event_category']);
        $this->assertSame('SUCCESS', $secLogs[0]['status']);
    }

    public function testLogoutAndAntiOpenRedirectWhitelistAndAuditDtoShape(): void
    {
        $service = $this->makeService();

        $login = $service->verifyMfa(2, 'pin', '123456', true);
        $service->logout(['user_id' => 2, 'username' => 'sales_jfn', 'role_code' => 'sales'], $login['remember_token']);
        $this->assertNull($service->resolveRememberedUser($login['remember_token']));

        // Anti open redirect
        $this->assertSame('/dashboard/sales', $service->sanitizeRedirectPath('/dashboard/sales'));
        $this->assertNull($service->sanitizeRedirectPath('https://evil.example/phish'));
        $this->assertNull($service->sanitizeRedirectPath('//evil.example/phish'));
        $this->assertNull($service->sanitizeRedirectPath('/\\evil.example'));
        $this->assertNull($service->sanitizeRedirectPath('/login'));
        $this->assertNull($service->sanitizeRedirectPath('/auth/verify'));

        // Verify all audit records follow API-01 DTO shape
        foreach ($this->audit->records as $dto) {
            $this->assertArrayHasKey('event_category', $dto);
            $this->assertArrayHasKey('domain_code', $dto);
            $this->assertArrayHasKey('action', $dto);
            $this->assertArrayHasKey('status', $dto);
            $this->assertArrayHasKey('entity_type', $dto);
            $this->assertArrayHasKey('entity_label', $dto);
            $this->assertArrayHasKey('payload', $dto);
            $this->assertSame('SYS', $dto['domain_code']);
        }
    }

    public function testSingleActiveSessionEnforcedAcrossDevices(): void
    {
        $service = $this->makeService(true);
        Services::injectMock('authService', $service);

        try {
            // 1. Device 1 login issues a 64-char session_token and persists its SHA-256 hash in users
            $device1Login = $service->verifyMfa(2, 'pin', '123456', false, ['ip_address' => '10.0.0.11']);
            $device1Token = (string) ($device1Login['session_data']['session_token'] ?? '');
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $device1Token);
            $this->assertSame(hash('sha256', $device1Token), $this->repo->users[2]['active_session_token']);
            $this->assertNotNull($this->repo->users[2]['active_session_updated_at']);

            // 2. validateActiveSession passes for Device 1
            $check1 = $service->validateActiveSession(2, $device1Token);
            $this->assertTrue($check1['valid']);
            $this->assertNull($check1['reason']);

            // 3. Device 2 login for the same user overwrites active_session_token with a new hash
            $this->nowTs += 30;
            $device2Login = $service->verifyMfa(2, 'pin', '123456', false, ['ip_address' => '10.0.0.22']);
            $device2Token = (string) ($device2Login['session_data']['session_token'] ?? '');
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $device2Token);
            $this->assertNotSame($device1Token, $device2Token);
            $this->assertSame(hash('sha256', $device2Token), $this->repo->users[2]['active_session_token']);

            // 4. validateActiveSession rejects Device 1 with CONCURRENT_LOGIN and accepts Device 2
            $staleCheck = $service->validateActiveSession(2, $device1Token);
            $this->assertFalse($staleCheck['valid']);
            $this->assertSame('CONCURRENT_LOGIN', $staleCheck['reason']);

            $activeCheck = $service->validateActiveSession(2, $device2Token);
            $this->assertTrue($activeCheck['valid']);
            $this->assertNull($activeCheck['reason']);

            // 5. AuthFilter rejects Device 1 (web redirect + API 401 VAL-009) and allows Device 2
            $session   = Services::session();
            $filter    = new AuthFilter();
            $appConfig = new App();

            $device1Session                     = $device1Login['session_data'];
            $device1Session['login_started_at'] = time();
            $device1Session['last_activity']    = time();
            $session->set($device1Session);

            $webRequest = new IncomingRequest($appConfig, new SiteURI($appConfig, 'dashboard/sales'), null, new UserAgent());
            Services::injectMock('request', $webRequest);
            $webResp = $filter->before($webRequest);
            $this->assertInstanceOf(ResponseInterface::class, $webResp);
            $this->assertStringContainsString('login', $webResp->getHeaderLine('Location'));

            // Re-seed Device 1 session for API check since webResp cleared local session
            $session->set($device1Session);
            $apiRequest = new IncomingRequest($appConfig, new SiteURI($appConfig, 'api/v1/auth/me'), null, new UserAgent());
            Services::injectMock('request', $apiRequest);
            $apiResp = $filter->before($apiRequest);
            $this->assertInstanceOf(ResponseInterface::class, $apiResp);
            $this->assertSame(401, $apiResp->getStatusCode());
            $apiBody = json_decode((string) $apiResp->getBody(), true);
            $this->assertSame('VAL-009', $apiBody['error_code']);

            // Device 2 session passes AuthFilter cleanly
            $device2Session                     = $device2Login['session_data'];
            $device2Session['login_started_at'] = time();
            $device2Session['last_activity']    = time();
            $session->set($device2Session);
            $okRequest = new IncomingRequest($appConfig, new SiteURI($appConfig, 'dashboard/sales'), null, new UserAgent());
            Services::injectMock('request', $okRequest);
            $this->assertNull($filter->before($okRequest));

            // 6. Device 1 calling logout() with its stale token must NOT invalidate Device 2's active session
            $service->logout([
                'user_id'       => 2,
                'username'      => 'sales_jfn',
                'role_code'     => 'sales',
                'session_token' => $device1Token,
            ]);
            $this->assertSame(hash('sha256', $device2Token), $this->repo->users[2]['active_session_token']);
            $this->assertTrue($service->validateActiveSession(2, $device2Token)['valid']);

            // 7. Device 2 calling logout() with its active token clears active_session_token to null
            $service->logout([
                'user_id'       => 2,
                'username'      => 'sales_jfn',
                'role_code'     => 'sales',
                'session_token' => $device2Token,
            ]);
            $this->assertNull($this->repo->users[2]['active_session_token']);
            $revokedCheck = $service->validateActiveSession(2, $device2Token);
            $this->assertFalse($revokedCheck['valid']);
            $this->assertSame('SESSION_REVOKED', $revokedCheck['reason']);

            // 8. resetPassword() clears active_session_token to null
            $reLogin = $service->verifyMfa(2, 'pin', '123456', false, ['ip_address' => '10.0.0.33']);
            $this->assertNotNull($this->repo->users[2]['active_session_token']);
            $this->assertNotNull($reLogin['session_data']['session_token']);

            $req = $service->requestPasswordReset('sales@jfn.co.id', 'http://localhost/auth/reset-password');
            $this->assertTrue($req['processed']);
            $this->assertNotEmpty($this->sentMails);
            preg_match('#http://localhost/auth/reset-password/(\d+\.[a-f0-9]{64})#', $this->sentMails[array_key_last($this->sentMails)]['body'], $matches);
            $resetToken = $matches[1] ?? '';
            $this->assertNotSame('', $resetToken);

            $service->resetPassword($resetToken, 'NewPassword123!', 'NewPassword123!');
            $this->assertNull($this->repo->users[2]['active_session_token']);
            $this->assertNull($this->repo->users[2]['active_session_updated_at']);
        } finally {
            Services::resetSingle('authService');
        }
    }
}

final class FakeAuthOtpMailer implements OtpMailerInterface
{
    /** @var list<array{to: string, subject: string, body: string}> */
    private array $sentMails;

    /**
     * @param list<array{to: string, subject: string, body: string}> $sentMails
     */
    public function __construct(array &$sentMails)
    {
        $this->sentMails = &$sentMails;
    }

    public function sendOtpCode(string $toEmail, string $fullName, string $otpCode, int $ttlMinutes): void
    {
        $this->sentMails[] = [
            'to'      => $toEmail,
            'subject' => 'Kode OTP Login SCM PT Jatim Food Nusantara',
            'body'    => "Kode OTP login Anda: {$otpCode}",
        ];
    }

    public function sendPasswordResetLink(string $toEmail, string $fullName, string $resetUrl, int $ttlMinutes): void
    {
        $this->sentMails[] = [
            'to'      => $toEmail,
            'subject' => 'Atur Ulang Kata Sandi SCM PT Jatim Food Nusantara',
            'body'    => "Tautan reset: {$resetUrl}",
        ];
    }
}

final class InMemoryAuthRepository implements AuthRepositoryInterface, EmailOtpRepositoryInterface
{
    /** @var array<int, array<string, mixed>> */
    public array $users = [];
    /** @var array<int, list<string>> */
    public array $rolePermissions = [
        2 => ['d1.so.create', 'sys.export.report'],
    ];
    /** @var list<array{id: int, user_id: int, code_hash: string, used_at: string|null, created_at: string}> */
    public array $recoveryCodes = [];
    /** @var list<array<string, mixed>> */
    public array $otps = [];
    /** @var array<int, array<string, mixed>> */
    public array $tokens = [];
    private int $nextRecoveryId = 10;
    private int $nextOtpId = 1;
    private int $nextTokenId = 1;

    public function __construct()
    {
        $passHash = password_hash('Password123!', PASSWORD_BCRYPT);
        $pinHash  = password_hash('123456', PASSWORD_BCRYPT);

        $this->users = [
            1 => [
                'id'                        => 1,
                'full_name'                 => 'Andi Pratama',
                'username'                  => 'admin_jfn',
                'email'                     => 'admin@jfn.co.id',
                'password_hash'             => $passHash,
                'role_id'                   => 1,
                'role_code'                 => 'admin_master',
                'role_name'                 => 'Admin Master Data',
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
            ],
            2 => [
                'id'                       => 2,
                'full_name'                => 'Dina Sales',
                'username'                 => 'sales_jfn',
                'email'                    => 'sales@jfn.co.id',
                'password_hash'            => $passHash,
                'role_id'                  => 2,
                'role_code'                => 'sales',
                'role_name'                => 'Sales Staff',
                'is_active'                => true,
                'pin_hash'                 => $pinHash,
                'pin_set_at'               => '2026-10-01 07:30:00+07',
                'first_login_completed_at' => '2026-10-01 07:30:00+07',
                'mfa_enabled'              => true,
                'failed_login_count'        => 0,
                'locked_until'              => null,
                'last_login_at'             => null,
                'active_session_token'      => null,
                'active_session_updated_at' => null,
            ],
            6 => [
                'id'                        => 6,
                'full_name'                 => 'Agus Gudang',
                'username'                  => 'wh_jfn',
                'email'                     => 'warehouse@jfn.co.id',
                'password_hash'             => $passHash,
                'role_id'                   => 6,
                'role_code'                 => 'warehouse',
                'role_name'                 => 'Warehouse Staff',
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
            ],
            10 => [
                'id'                       => 10,
                'full_name'                => 'Nadia Staff Baru',
                'username'                 => 'sales_baru',
                'email'                    => 'nadia.sales@jfn.co.id',
                'password_hash'            => $passHash,
                'role_id'                  => 2,
                'role_code'                => 'sales',
                'role_name'                => 'Sales Staff',
                'is_active'                => true,
                'pin_hash'                 => null,
                'pin_set_at'               => null,
                'first_login_completed_at' => null,
                'mfa_enabled'              => false,
                'failed_login_count'        => 0,
                'locked_until'              => null,
                'last_login_at'             => null,
                'active_session_token'      => null,
                'active_session_updated_at' => null,
            ],
            11 => [
                'id'                       => 11,
                'full_name'                => 'User Nonaktif',
                'username'                 => 'inactive_user',
                'email'                    => 'inactive@jfn.co.id',
                'password_hash'            => $passHash,
                'role_id'                  => 2,
                'role_code'                => 'sales',
                'role_name'                => 'Sales Staff',
                'is_active'                => false,
                'pin_hash'                 => $pinHash,
                'pin_set_at'               => '2026-10-01 07:30:00+07',
                'first_login_completed_at' => '2026-10-01 07:30:00+07',
                'mfa_enabled'              => true,
                'failed_login_count'        => 0,
                'locked_until'              => null,
                'last_login_at'             => null,
                'active_session_token'      => null,
                'active_session_updated_at' => null,
            ],
            12 => [
                'id'                        => 12,
                'full_name'                 => 'Admin Baru',
                'username'                  => 'admin_baru',
                'email'                     => 'admin.baru@jfn.co.id',
                'password_hash'             => $passHash,
                'role_id'                   => 1,
                'role_code'                 => 'admin_master',
                'role_name'                 => 'Admin Master Data',
                'is_active'                 => true,
                'pin_hash'                  => null,
                'pin_set_at'                => null,
                'first_login_completed_at'  => null,
                'mfa_enabled'               => false,
                'failed_login_count'        => 0,
                'locked_until'              => null,
                'last_login_at'             => null,
                'active_session_token'      => null,
                'active_session_updated_at' => null,
            ],
        ];

        $this->recoveryCodes[] = [
            'id'         => 1,
            'user_id'    => 1,
            'code_hash'  => password_hash('REC-ADMIN-001', PASSWORD_BCRYPT),
            'used_at'    => null,
            'created_at' => '2026-10-01 07:30:00+07',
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
        return $this->rolePermissions[$roleId] ?? [];
    }

    public function countActiveRecoveryCodes(int $userId): int
    {
        return count($this->recoveryCodesForUser($userId));
    }

    /**
     * @return list<array{id: int, code_hash: string}>
     */
    public function recoveryCodesForUser(int $userId): array
    {
        $out = [];
        foreach ($this->recoveryCodes as $row) {
            if ($row['user_id'] === $userId && $row['used_at'] === null) {
                $out[] = ['id' => $row['id'], 'code_hash' => $row['code_hash']];
            }
        }

        return $out;
    }

    public function insertRecoveryCodes(int $userId, array $codeHashes, string $createdAt): void
    {
        foreach ($codeHashes as $hash) {
            $this->recoveryCodes[] = [
                'id'         => $this->nextRecoveryId++,
                'user_id'    => $userId,
                'code_hash'  => $hash,
                'used_at'    => null,
                'created_at' => $createdAt,
            ];
        }
    }

    public function findActiveRecoveryCodesForUpdate(int $userId): array
    {
        return $this->recoveryCodesForUser($userId);
    }

    public function markRecoveryCodeUsed(int $codeId, string $usedAt): void
    {
        foreach ($this->recoveryCodes as &$row) {
            if ($row['id'] === $codeId) {
                $row['used_at'] = $usedAt;
            }
        }
    }

    public function invalidateUnusedRecoveryCodes(int $userId, string $usedAt): void
    {
        foreach ($this->recoveryCodes as &$row) {
            if ($row['user_id'] === $userId && $row['used_at'] === null) {
                $row['used_at'] = $usedAt;
            }
        }
    }

    public function findLatestEmailOtp(int $userId): ?array
    {
        $matching = array_values(array_filter($this->otps, static fn (array $o): bool => $o['user_id'] === $userId));

        return $matching === [] ? null : $matching[array_key_last($matching)];
    }

    public function invalidateUnusedEmailOtps(int $userId, string $usedAt): void
    {
        foreach ($this->otps as &$row) {
            if ($row['user_id'] === $userId && $row['used_at'] === null) {
                $row['used_at'] = $usedAt;
            }
        }
    }

    public function insertEmailOtp(int $userId, string $otpHash, string $expiresAt, string $createdAt): int
    {
        $id           = $this->nextOtpId++;
        $this->otps[] = [
            'id'         => $id,
            'user_id'    => $userId,
            'otp_hash'   => $otpHash,
            'expires_at' => $expiresAt,
            'used_at'    => null,
            'created_at' => $createdAt,
        ];

        return $id;
    }

    public function findActiveEmailOtpForUpdate(int $userId, string $now): ?array
    {
        $nowTs = strtotime($now);
        for ($i = count($this->otps) - 1; $i >= 0; $i--) {
            $row = $this->otps[$i];
            if ($row['user_id'] === $userId && $row['used_at'] === null && strtotime((string) $row['expires_at']) > $nowTs) {
                return $row;
            }
        }

        return null;
    }

    public function markEmailOtpUsed(int $otpId, string $usedAt): void
    {
        foreach ($this->otps as &$row) {
            if ($row['id'] === $otpId) {
                $row['used_at'] = $usedAt;
            }
        }
    }

    public function findLatestByUserId(int $userId): ?array
    {
        return $this->findLatestEmailOtp($userId);
    }

    public function invalidateUnusedByUserId(int $userId, string $usedAt): void
    {
        $this->invalidateUnusedEmailOtps($userId, $usedAt);
    }

    public function insertOtp(int $userId, string $otpHash, string $expiresAt, string $createdAt): int
    {
        return $this->insertEmailOtp($userId, $otpHash, $expiresAt, $createdAt);
    }

    public function findLatestUnusedForUpdate(int $userId): ?array
    {
        for ($i = count($this->otps) - 1; $i >= 0; $i--) {
            $row = $this->otps[$i];
            if ($row['user_id'] === $userId && $row['used_at'] === null) {
                return $row;
            }
        }

        return null;
    }

    public function markOtpUsed(int $otpId, string $usedAt): void
    {
        $this->markEmailOtpUsed($otpId, $usedAt);
    }

    public function insertAuthToken(int $userId, string $tokenType, string $tokenHash, string $expiresAt, string $createdAt): int
    {
        $id                = $this->nextTokenId++;
        $this->tokens[$id] = [
            'id'         => $id,
            'user_id'    => $userId,
            'token_type' => $tokenType,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
            'used_at'    => null,
            'revoked_at' => null,
            'created_at' => $createdAt,
        ];

        return $id;
    }

    public function findValidAuthToken(int $tokenId, string $tokenType, string $now): ?array
    {
        $row = $this->tokens[$tokenId] ?? null;
        if ($row === null) {
            return null;
        }
        if ($row['token_type'] !== $tokenType || $row['used_at'] !== null || $row['revoked_at'] !== null) {
            return null;
        }
        if (strtotime((string) $row['expires_at']) <= strtotime($now)) {
            return null;
        }

        return $row;
    }

    public function findValidAuthTokenForUpdate(int $tokenId, string $tokenType, string $now): ?array
    {
        return $this->findValidAuthToken($tokenId, $tokenType, $now);
    }

    public function markAuthTokenUsed(int $tokenId, string $usedAt): void
    {
        if (isset($this->tokens[$tokenId])) {
            $this->tokens[$tokenId]['used_at'] = $usedAt;
        }
    }

    public function revokeAuthToken(int $tokenId, string $revokedAt): void
    {
        if (isset($this->tokens[$tokenId]) && $this->tokens[$tokenId]['revoked_at'] === null) {
            $this->tokens[$tokenId]['revoked_at'] = $revokedAt;
        }
    }

    public function revokeUserAuthTokens(int $userId, string $tokenType, string $revokedAt): void
    {
        foreach ($this->tokens as &$row) {
            if ($row['user_id'] === $userId && $row['token_type'] === $tokenType && $row['revoked_at'] === null) {
                $row['revoked_at'] = $revokedAt;
            }
        }
    }
}
