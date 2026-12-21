<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Encryption\EncrypterInterface;
use CodeIgniter\Encryption\Encryption;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Encryption as EncryptionConfig;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\UserMfaRepositoryInterface;
use Modules\Core\Services\TotpService;
use Tests\Support\D2\InMemoryAuditLogService;

final class TotpServiceTest extends CIUnitTestCase
{
    private InMemoryUserMfaRepository $repo;
    private InMemoryAuditLogService $audit;
    private EncrypterInterface $encrypter;
    /** @var array<string, mixed> */
    private array $sessionStore = [];
    private int $nowTs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nowTs        = 1700000010; // timestep = floor(1700000010 / 30) = 56666667
        $this->repo         = new InMemoryUserMfaRepository();
        $this->audit        = new InMemoryAuditLogService();
        $this->sessionStore = [];

        $cfg         = new EncryptionConfig();
        $cfg->key    = str_repeat('JfnTotpTestKey32BytesForOpenSSL!', 1);
        $cfg->driver = 'OpenSSL';
        $this->encrypter = (new Encryption($cfg))->initialize($cfg);
    }

    private function makeService(?EncrypterInterface $overrideEncrypter = null): TotpService
    {
        $clock   = fn (): int => $this->nowTs;
        $store   = &$this->sessionStore;
        $get     = static function (string $key) use (&$store): mixed {
            return $store[$key] ?? null;
        };
        $set     = static function (string $key, mixed $val) use (&$store): void {
            $store[$key] = $val;
        };
        $remove  = static function (array $keys) use (&$store): void {
            foreach ($keys as $k) {
                unset($store[$k]);
            }
        };

        return new TotpService(
            $this->repo,
            $this->audit,
            $clock,
            $overrideEncrypter ?? $this->encrypter,
            $get,
            $set,
            $remove
        );
    }

    public function testRfc6238Sha1Vectors(): void
    {
        $service = $this->makeService();
        // RFC 6238 Appendix B SHA-1 secret "12345678901234567890" -> Base32: GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', $service->computeTotpAtTimestep($secret, (int) floor(59 / 30)));
        $this->assertSame('081804', $service->computeTotpAtTimestep($secret, (int) floor(1111111109 / 30)));
        $this->assertSame('005924', $service->computeTotpAtTimestep($secret, (int) floor(1234567890 / 30)));
        $this->assertSame('279037', $service->computeTotpAtTimestep($secret, (int) floor(2000000000 / 30)));
    }

    public function testBeginAndConfirmEnrollmentEncryptsSecretAndLogsTotpSetup(): void
    {
        $service = $this->makeService();

        $enroll = $service->beginEnrollment(2);

        $this->assertStringStartsWith('otpauth://totp/', $enroll['otpauth_uri']);
        $this->assertStringContainsString('PT%20Jatim%20Food%20Nusantara', $enroll['otpauth_uri']);
        $this->assertStringContainsString('sales_jfn', $enroll['otpauth_uri']);
        $this->assertStringContainsString('<svg', $enroll['qr_svg']);
        $svgBodyWithoutXmlns = str_replace('xmlns="http://www.w3.org/2000/svg"', '', $enroll['qr_svg']);
        $this->assertStringNotContainsString('http://', $svgBodyWithoutXmlns);
        $this->assertStringNotContainsString('https://', $enroll['qr_svg']);

        // Not active in DB yet before confirmation
        $this->assertNull($this->repo->users[2]['totp_enabled_at']);
        $this->assertNull($this->repo->users[2]['totp_secret_encrypted']);
        $this->assertArrayHasKey(TotpService::SESSION_PENDING_SECRET, $this->sessionStore);

        $plainSecret = (string) $this->sessionStore[TotpService::SESSION_PENDING_SECRET];
        $currentStep = (int) floor($this->nowTs / 30);
        $validCode   = $service->computeTotpAtTimestep($plainSecret, $currentStep);

        $confirmed = $service->confirmEnrollment(2, $validCode, '127.0.0.1', 'PHPUnit');

        $this->assertNotNull($confirmed['totp_enabled_at']);
        $this->assertSame($currentStep, $confirmed['timestep']);
        $this->assertTrue($this->repo->users[2]['mfa_enabled']);
        $this->assertNotNull($this->repo->users[2]['totp_enabled_at']);
        $this->assertSame($currentStep, $this->repo->users[2]['totp_last_used_timestep']);
        $this->assertNotSame($plainSecret, $this->repo->users[2]['totp_secret_encrypted']);
        $this->assertSame(
            $plainSecret,
            $this->encrypter->decrypt(base64_decode((string) $this->repo->users[2]['totp_secret_encrypted'], true))
        );
        $this->assertArrayNotHasKey(TotpService::SESSION_PENDING_SECRET, $this->sessionStore);

        $lastLog = end($this->audit->records);
        $this->assertSame('AUTH', $lastLog['event_category']);
        $this->assertSame('TOTP_SETUP', $lastLog['action']);
        $this->assertSame('SUCCESS', $lastLog['status']);
        $this->assertSame('TOTP', $lastLog['payload']['method'] ?? null);

        // Verify timing metadata and 60s enrollment confirmation expiry
        $enroll2 = $service->beginEnrollment(2);
        $this->assertSame($this->nowTs, $enroll2['server_now_unix']);
        $this->assertGreaterThanOrEqual(1, $enroll2['totp_period_remaining_seconds']);
        $this->assertLessThanOrEqual(30, $enroll2['totp_period_remaining_seconds']);
        $this->assertSame(60, $enroll2['totp_max_window_seconds']);
        $secret2 = (string) $this->sessionStore[TotpService::SESSION_PENDING_SECRET];

        $this->nowTs += 61;
        $code2 = $service->computeTotpAtTimestep($secret2, (int) floor($this->nowTs / 30));
        try {
            $service->confirmEnrollment(2, $code2, '127.0.0.1', 'PHPUnit');
            $this->fail('Expected VAL-007 when enrollment confirmation exceeds 60 seconds');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
        }
    }

    public function testVerifyLoginTotpEnforcesAntiReplayDriftAndLockout(): void
    {
        $service     = $this->makeService();
        $plainSecret = 'JBSWY3DPEHPK3PXP';
        $this->repo->users[2]['totp_secret_encrypted']   = base64_encode($this->encrypter->encrypt($plainSecret));
        $this->repo->users[2]['totp_enabled_at']         = '2026-12-01 08:00:00+07';
        $this->repo->users[2]['totp_last_used_timestep'] = null;

        $step0 = (int) floor($this->nowTs / 30);
        $code0 = $service->computeTotpAtTimestep($plainSecret, $step0);

        // 1. Valid code succeeds
        $res = $service->verifyLoginTotp(2, $code0, '10.0.0.1', 'PHPUnit');
        $this->assertSame('TOTP', $res['method']);
        $this->assertSame($step0, $res['timestep']);
        $this->assertSame($step0, $this->repo->users[2]['totp_last_used_timestep']);
        $this->assertSame(0, $this->repo->users[2]['failed_login_count']);

        $lastLog = end($this->audit->records);
        $this->assertSame('LOGIN_SUCCESS', $lastLog['action']);
        $this->assertSame('TOTP', $lastLog['payload']['method'] ?? null);

        // 2. Anti-replay: reusing same code in same timestep fails with VAL-007 & logs TOTP_FAILED
        try {
            $service->verifyLoginTotp(2, $code0, '10.0.0.1', 'PHPUnit');
            $this->fail('Expected VAL-007 for TOTP replay');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
        }
        $this->assertSame(1, $this->repo->users[2]['failed_login_count']);
        $replayLog = end($this->audit->records);
        $this->assertSame('TOTP_FAILED', $replayLog['action']);
        $this->assertSame('REPLAY', $replayLog['payload']['reason'] ?? null);

        // 3. Strict 60s window: previous timestep (-1) is accepted when > last_used_timestep
        $stepFuture = $step0 + 1;
        $codeFuture = $service->computeTotpAtTimestep($plainSecret, $stepFuture);
        try {
            $service->verifyLoginTotp(2, $codeFuture, '10.0.0.1', 'PHPUnit');
            $this->fail('Expected VAL-007 for future timestep (+1)');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
        }

        // Advance time by 30s so step0 + 1 is now previous timestep (-1), and step0 is -2 (> 60s old)
        $this->nowTs += 60;
        $stepNow      = (int) floor($this->nowTs / 30); // step0 + 2
        $codeMinus2   = $service->computeTotpAtTimestep($plainSecret, $stepNow - 2);
        try {
            $service->verifyLoginTotp(2, $codeMinus2, '10.0.0.1', 'PHPUnit');
            $this->fail('Expected VAL-007 for timestep older than 60s (-2)');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
        }

        $codeMinus1 = $service->computeTotpAtTimestep($plainSecret, $stepNow - 1);
        $resPrev    = $service->verifyLoginTotp(2, $codeMinus1, '10.0.0.1', 'PHPUnit');
        $this->assertSame($stepNow - 1, $resPrev['timestep']);
        $this->assertSame(0, $this->repo->users[2]['failed_login_count']);

        // 4. Five consecutive wrong codes lock the account (VAL-007c)
        for ($i = 1; $i <= 4; $i++) {
            try {
                $service->verifyLoginTotp(2, '999999', '10.0.0.1', 'PHPUnit');
                $this->fail('Expected VAL-007');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-007', $e->getErrorCode());
            }
            $this->assertSame($i, $this->repo->users[2]['failed_login_count']);
            $this->assertNull($this->repo->users[2]['locked_until']);
        }

        try {
            $service->verifyLoginTotp(2, '999999', '10.0.0.1', 'PHPUnit');
            $this->fail('Expected VAL-007c on 5th failed attempt');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007c', $e->getErrorCode());
        }
        $this->assertSame(5, $this->repo->users[2]['failed_login_count']);
        $this->assertNotNull($this->repo->users[2]['locked_until']);
    }

    public function testResetTotpByAdminEnforcesRbacAndCheckConstraint(): void
    {
        $service     = $this->makeService();
        $plainSecret = 'JBSWY3DPEHPK3PXP';

        // Non-admin rejected with VAL-014
        try {
            $service->resetTotpByAdmin(2, 2, '10.0.0.1', 'PHPUnit');
            $this->fail('Expected VAL-014 for non-admin');
        } catch (DomainValidationException $e) {
            $this->assertSame(403, $e->getHttpStatus());
            $this->assertSame('VAL-014', $e->getErrorCode());
        }

        // Target WITH pin_hash keeps mfa_enabled = true
        $this->repo->users[2]['totp_secret_encrypted']   = base64_encode($this->encrypter->encrypt($plainSecret));
        $this->repo->users[2]['totp_enabled_at']         = '2026-12-01 08:00:00+07';
        $this->repo->users[2]['totp_last_used_timestep'] = 500;

        $service->resetTotpByAdmin(2, 1, '10.0.0.1', 'PHPUnit');
        $this->assertNull($this->repo->users[2]['totp_secret_encrypted']);
        $this->assertNull($this->repo->users[2]['totp_enabled_at']);
        $this->assertNull($this->repo->users[2]['totp_last_used_timestep']);
        $this->assertTrue($this->repo->users[2]['mfa_enabled']);

        // Target WITHOUT pin_hash drops mfa_enabled = false & first_login_completed_at = null (chk_users_mfa_after_first_login)
        $this->repo->users[3]['pin_hash']                = null;
        $this->repo->users[3]['totp_secret_encrypted']   = base64_encode($this->encrypter->encrypt($plainSecret));
        $this->repo->users[3]['totp_enabled_at']         = '2026-12-01 08:00:00+07';
        $this->repo->users[3]['totp_last_used_timestep'] = 500;
        $this->repo->users[3]['mfa_enabled']             = true;

        $service->resetTotpByAdmin(3, 1, '10.0.0.1', 'PHPUnit');
        $this->assertNull($this->repo->users[3]['totp_secret_encrypted']);
        $this->assertNull($this->repo->users[3]['totp_enabled_at']);
        $this->assertFalse($this->repo->users[3]['mfa_enabled']);
        $this->assertNull($this->repo->users[3]['first_login_completed_at']);

        $lastLog = end($this->audit->records);
        $this->assertSame('SECURITY', $lastLog['event_category']);
        $this->assertSame('TOTP_DISABLED', $lastLog['action']);
        $this->assertSame(1, $lastLog['payload']['reset_by_admin_id'] ?? null);
    }

    public function testDisableTotpBySelfRequiresValidPasswordAndExistingPin(): void
    {
        $service     = $this->makeService();
        $plainSecret = 'JBSWY3DPEHPK3PXP';
        $this->repo->users[2]['totp_secret_encrypted']   = base64_encode($this->encrypter->encrypt($plainSecret));
        $this->repo->users[2]['totp_enabled_at']         = '2026-12-01 08:00:00+07';
        $this->repo->users[2]['totp_last_used_timestep'] = 500;

        // Wrong password -> VAL-006
        try {
            $service->disableTotpBySelf(2, 'WrongPassword!', '10.0.0.1', 'PHPUnit');
            $this->fail('Expected VAL-006');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-006', $e->getErrorCode());
        }

        // No PIN configured -> rejected with VAL-007 so user isn't left without MFA
        $this->repo->users[2]['pin_hash'] = null;
        try {
            $service->disableTotpBySelf(2, 'Password123!', '10.0.0.1', 'PHPUnit');
            $this->fail('Expected VAL-007 when pin_hash is null');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
        }

        // Valid password + existing PIN -> disabled & logged
        $this->repo->users[2]['pin_hash'] = password_hash('123456', PASSWORD_BCRYPT);
        $service->disableTotpBySelf(2, 'Password123!', '10.0.0.1', 'PHPUnit');
        $this->assertNull($this->repo->users[2]['totp_secret_encrypted']);
        $this->assertNull($this->repo->users[2]['totp_enabled_at']);
        $this->assertNull($this->repo->users[2]['totp_last_used_timestep']);

        $lastLog = end($this->audit->records);
        $this->assertSame('SECURITY', $lastLog['event_category']);
        $this->assertSame('TOTP_DISABLED', $lastLog['action']);
    }
}

final class InMemoryUserMfaRepository implements UserMfaRepositoryInterface
{
    /** @var array<int, array<string, mixed>> */
    public array $users;

    public function __construct()
    {
        $pwHash  = password_hash('Password123!', PASSWORD_BCRYPT);
        $pinHash = password_hash('123456', PASSWORD_BCRYPT);

        $this->users = [
            1 => [
                'id'                       => 1,
                'full_name'                => 'Andi Pratama',
                'username'                 => 'admin_jfn',
                'email'                    => 'admin@jfn.co.id',
                'password_hash'            => $pwHash,
                'role_id'                  => 1,
                'role_code'                => 'admin_master',
                'role_name'                => 'Admin Master Data',
                'is_active'                => true,
                'pin_hash'                 => $pinHash,
                'pin_set_at'               => '2026-10-01 07:30:00+07',
                'totp_secret_encrypted'    => null,
                'totp_enabled_at'          => null,
                'totp_last_used_timestep'  => null,
                'first_login_completed_at' => '2026-10-01 07:30:00+07',
                'mfa_enabled'              => true,
                'failed_login_count'       => 0,
                'locked_until'             => null,
                'last_login_at'            => null,
            ],
            2 => [
                'id'                       => 2,
                'full_name'                => 'Dina Sales',
                'username'                 => 'sales_jfn',
                'email'                    => 'sales@jfn.co.id',
                'password_hash'            => $pwHash,
                'role_id'                  => 2,
                'role_code'                => 'sales',
                'role_name'                => 'Sales Staff',
                'is_active'                => true,
                'pin_hash'                 => $pinHash,
                'pin_set_at'               => '2026-10-01 07:30:00+07',
                'totp_secret_encrypted'    => null,
                'totp_enabled_at'          => null,
                'totp_last_used_timestep'  => null,
                'first_login_completed_at' => '2026-10-01 07:30:00+07',
                'mfa_enabled'              => true,
                'failed_login_count'       => 0,
                'locked_until'             => null,
                'last_login_at'            => null,
            ],
            3 => [
                'id'                       => 3,
                'full_name'                => 'Hendra Wijaya',
                'username'                 => 'mgr_so',
                'email'                    => 'managerso@jfn.co.id',
                'password_hash'            => $pwHash,
                'role_id'                  => 3,
                'role_code'                => 'manager_so',
                'role_name'                => 'Manager SO',
                'is_active'                => true,
                'pin_hash'                 => null,
                'pin_set_at'               => null,
                'totp_secret_encrypted'    => null,
                'totp_enabled_at'          => null,
                'totp_last_used_timestep'  => null,
                'first_login_completed_at' => '2026-10-01 07:30:00+07',
                'mfa_enabled'              => true,
                'failed_login_count'       => 0,
                'locked_until'             => null,
                'last_login_at'            => null,
            ],
        ];
    }

    public function transaction(callable $callback): mixed
    {
        return $callback();
    }

    public function findUserById(int $userId): ?array
    {
        return $this->users[$userId] ?? null;
    }

    public function findUserByIdForUpdate(int $userId): ?array
    {
        return $this->users[$userId] ?? null;
    }

    public function updateUserMfa(int $userId, array $data): void
    {
        if (isset($this->users[$userId])) {
            $this->users[$userId] = array_merge($this->users[$userId], $data);
        }
    }
}
