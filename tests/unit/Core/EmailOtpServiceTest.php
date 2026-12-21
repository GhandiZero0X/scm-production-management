<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Exceptions\MailDeliveryException;
use Modules\Core\Repositories\EmailOtpRepositoryInterface;
use Modules\Core\Services\Contracts\OtpMailerInterface;
use Modules\Core\Services\EmailOtpService;
use Tests\Support\D2\InMemoryAuditLogService;

final class EmailOtpServiceTest extends CIUnitTestCase
{
    private InMemoryEmailOtpRepository $repo;
    private FakeOtpMailer $mailer;
    private InMemoryAuditLogService $audit;
    private int $nowTs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nowTs  = strtotime('2026-12-17 10:00:00+07:00');
        $this->repo   = new InMemoryEmailOtpRepository();
        $this->mailer = new FakeOtpMailer();
        $this->audit  = new InMemoryAuditLogService();
    }

    private function makeService(bool $enabled = true, int $ttlMinutes = 1, int $cooldownSeconds = 60, ?int $ttlSeconds = null): EmailOtpService
    {
        return new EmailOtpService(
            $this->repo,
            $this->mailer,
            $this->audit,
            $enabled,
            fn (): int => $this->nowTs,
            $ttlMinutes,
            $cooldownSeconds,
            $ttlSeconds
        );
    }

    public function testTcSys021RequestAndVerifyOtpSuccess(): void
    {
        // Even if legacy ttlMinutes=5 is passed, TTL must be clamped to max 60 seconds
        $service = $this->makeService(true, 5, 60);

        $res = $service->requestOtp(2, '10.10.0.5', 'PHPUnit-Browser');

        $this->assertTrue($res['enabled']);
        $this->assertTrue($res['sent']);
        $this->assertFalse($res['smtp_failed']);
        $this->assertSame('sa***@gmail.com', $res['masked_email']);
        $this->assertSame(60, $res['expires_in_seconds']);
        $this->assertSame(60, $res['cooldown_seconds']);
        $this->assertSame(60, $res['retry_after_seconds']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+07:00$/', (string) ($res['expires_at'] ?? ''));
        $this->assertSame($this->nowTs, $res['server_now_unix']);
        $this->assertGreaterThanOrEqual(0, $res['server_duration_ms']);

        $this->assertCount(1, $this->mailer->sentOtps);
        $otpCode = $this->mailer->sentOtps[0]['otp_code'];
        $this->assertMatchesRegularExpression('/^\d{6}$/', $otpCode);
        $this->assertSame(1, $this->mailer->sentOtps[0]['ttl_minutes']);

        // Stored as bcrypt hash (not plaintext) with expires_at > created_at
        $this->assertCount(1, $this->repo->otps);
        $stored = $this->repo->otps[0];
        $this->assertNotSame($otpCode, $stored['otp_hash']);
        $this->assertTrue(password_verify($otpCode, $stored['otp_hash']));
        $this->assertGreaterThan(strtotime($stored['created_at']), strtotime($stored['expires_at']));
        $this->assertNull($stored['used_at']);

        // Audit OTP_SENT
        $sentLogs = array_values(array_filter($this->audit->records, static fn (array $r): bool => $r['action'] === 'OTP_SENT'));
        $this->assertCount(1, $sentLogs);
        $this->assertSame('SUCCESS', $sentLogs[0]['status']);
        $this->assertSame('EMAIL_OTP', $sentLogs[0]['payload']['method']);

        // Simulate prior failed attempts before verifying OTP
        $this->repo->users[2]['failed_login_count'] = 2;

        // Verify OTP
        $this->nowTs += 30;
        $verified = $service->verifyOtp(2, $otpCode, '10.10.0.5', 'PHPUnit-Browser');

        $this->assertSame('EMAIL_OTP', $verified['method']);
        $this->assertNotNull($this->repo->otps[0]['used_at']);
        $this->assertSame(0, $this->repo->users[2]['failed_login_count']);
        $this->assertNull($this->repo->users[2]['locked_until']);
        $this->assertNotNull($this->repo->users[2]['last_login_at']);

        $loginLogs = array_values(array_filter($this->audit->records, static fn (array $r): bool => $r['action'] === 'LOGIN_SUCCESS'));
        $this->assertCount(1, $loginLogs);
        $this->assertSame('EMAIL_OTP', $loginLogs[0]['payload']['method']);
    }

    public function testTcSys022AntiReplayAndExpiredOtpRejected(): void
    {
        $service = $this->makeService(true, 5, 60);

        $service->requestOtp(2, '10.10.0.5', 'PHPUnit');
        $otp1 = $this->mailer->sentOtps[0]['otp_code'];

        // First verification succeeds
        $service->verifyOtp(2, $otp1, '10.10.0.5', 'PHPUnit');

        // Replay of the exact same OTP fails with VAL-007
        try {
            $service->verifyOtp(2, $otp1, '10.10.0.5', 'PHPUnit');
            $this->fail('Expected VAL-007 on OTP replay');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Request new OTP after cooldown and let it expire (60 seconds max TTL)
        $this->nowTs += 65;
        $service->requestOtp(2, '10.10.0.5', 'PHPUnit');
        $otp2 = $this->mailer->sentOtps[1]['otp_code'];

        $this->nowTs += 60; // exact expiry boundary (expires_at <= now)
        try {
            $service->verifyOtp(2, $otp2, '10.10.0.5', 'PHPUnit');
            $this->fail('Expected VAL-007 on expired OTP');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
        }
    }

    public function testCooldownEnforcedAndResendInvalidatesPreviousOtp(): void
    {
        $service = $this->makeService(true, 5, 60);

        $service->requestOtp(2, '10.10.0.5', 'PHPUnit');
        $firstOtp = $this->mailer->sentOtps[0]['otp_code'];

        // Advance 30 seconds -> still in cooldown -> HTTP 429 with retry_after_seconds = 30
        $this->nowTs += 30;
        $this->assertSame(30, $service->getRemainingCooldownSeconds(2));

        try {
            $service->requestOtp(2, '10.10.0.5', 'PHPUnit');
            $this->fail('Expected 429 cooldown exception');
        } catch (DomainValidationException $e) {
            $this->assertSame(429, $e->getHttpStatus());
            $this->assertSame('VAL-007', $e->getErrorCode());
            $this->assertSame('30', $e->getErrors()['retry_after_seconds'][0] ?? null);
        }

        // Advance past 60 seconds -> resend succeeds & invalidates previous OTP
        $this->nowTs += 31;
        $res = $service->requestOtp(2, '10.10.0.5', 'PHPUnit');
        $this->assertTrue($res['sent']);
        $secondOtp = $this->mailer->sentOtps[1]['otp_code'];

        $this->assertNotNull($this->repo->otps[0]['used_at']);
        $this->assertNull($this->repo->otps[1]['used_at']);

        // First OTP is no longer accepted
        try {
            $service->verifyOtp(2, $firstOtp, '10.10.0.5', 'PHPUnit');
            $this->fail('Expected VAL-007 for invalidated first OTP');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007', $e->getErrorCode());
        }

        // Second OTP succeeds
        $ok = $service->verifyOtp(2, $secondOtp, '10.10.0.5', 'PHPUnit');
        $this->assertSame('EMAIL_OTP', $ok['method']);
    }

    public function testBruteForceFiveWrongOtpsTriggersLockout(): void
    {
        $service = $this->makeService(true, 5, 60);
        $service->requestOtp(2, '10.10.0.5', 'PHPUnit');
        $validOtp = $this->mailer->sentOtps[0]['otp_code'];
        $wrongOtp = $validOtp === '000000' ? '111111' : '000000';

        // 4 wrong attempts -> VAL-007
        for ($i = 1; $i <= 4; $i++) {
            try {
                $service->verifyOtp(2, $wrongOtp, '10.10.0.5', 'PHPUnit');
                $this->fail('Expected VAL-007 on attempt ' . $i);
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-007', $e->getErrorCode());
            }
            $this->assertSame($i, $this->repo->users[2]['failed_login_count']);
            $this->assertNull($this->repo->users[2]['locked_until']);
        }

        // 5th wrong attempt -> VAL-007c + locked_until set
        try {
            $service->verifyOtp(2, $wrongOtp, '10.10.0.5', 'PHPUnit');
            $this->fail('Expected VAL-007c on 5th wrong attempt');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007c', $e->getErrorCode());
            $this->assertSame(401, $e->getHttpStatus());
        }
        $this->assertSame(5, $this->repo->users[2]['failed_login_count']);
        $this->assertNotNull($this->repo->users[2]['locked_until']);

        $otpFailedLogs = array_values(array_filter($this->audit->records, static fn (array $r): bool => $r['action'] === 'OTP_FAILED'));
        $this->assertCount(5, $otpFailedLogs);
        $this->assertSame('EMAIL_OTP', $otpFailedLogs[4]['payload']['method']);
        $this->assertTrue($otpFailedLogs[4]['payload']['locked']);

        // 6th attempt even with valid OTP is blocked with VAL-007c
        try {
            $service->verifyOtp(2, $validOtp, '10.10.0.5', 'PHPUnit');
            $this->fail('Expected VAL-007c while locked');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007c', $e->getErrorCode());
        }

        // Requesting new OTP while locked is also blocked with VAL-007c
        $this->nowTs += 120;
        try {
            $service->requestOtp(2, '10.10.0.5', 'PHPUnit');
            $this->fail('Expected VAL-007c on requestOtp while locked');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-007c', $e->getErrorCode());
        }
    }

    public function testSmtpFailureHandledGracefullyWithoutLeakingDetailsOrLockingAccount(): void
    {
        $this->mailer->shouldFail = true;
        $service                = $this->makeService(true, 5, 60);

        $res = $service->requestOtp(2, '10.10.0.5', 'PHPUnit');

        $this->assertTrue($res['enabled']);
        $this->assertFalse($res['sent']);
        $this->assertTrue($res['smtp_failed']);
        $this->assertStringContainsString('PIN (Offline)', $res['message']);
        $this->assertStringNotContainsString('SMTP_SECRET', $res['message']);
        $this->assertStringNotContainsString('Stack trace', $res['message']);

        // Generated OTP row is invalidated and account is NOT locked
        $this->assertCount(1, $this->repo->otps);
        $this->assertNotNull($this->repo->otps[0]['used_at']);
        $this->assertSame(0, $this->repo->users[2]['failed_login_count']);
        $this->assertNull($this->repo->users[2]['locked_until']);

        // Audit log records OTP_SEND_FAILED
        $failLogs = array_values(array_filter($this->audit->records, static fn (array $r): bool => $r['action'] === 'OTP_SEND_FAILED'));
        $this->assertCount(1, $failLogs);
        $this->assertSame('FAILED', $failLogs[0]['status']);
    }

    public function testDisabledFlagAndPasswordResetEmailDelivery(): void
    {
        $disabledService = $this->makeService(false);
        $res             = $disabledService->requestOtp(2, '10.10.0.5', 'PHPUnit');

        $this->assertFalse($res['enabled']);
        $this->assertFalse($res['sent']);
        $this->assertStringContainsString('PIN (Offline)', $res['message']);

        // Enabled service sends password reset email via OtpMailerInterface
        $enabledService = $this->makeService(true);
        $sent           = $enabledService->sendPasswordResetLink(
            'sales@gmail.com',
            'Dina Sales',
            'http://localhost/auth/reset-password/1.abc',
            30
        );
        $this->assertTrue($sent);
        $this->assertCount(1, $this->mailer->sentResets);
        $this->assertSame('http://localhost/auth/reset-password/1.abc', $this->mailer->sentResets[0]['reset_url']);

        // SMTP failure on password reset returns false safely without throwing
        $this->mailer->shouldFail = true;
        $this->assertFalse($enabledService->sendPasswordResetLink(
            'sales@gmail.com',
            'Dina Sales',
            'http://localhost/auth/reset-password/1.abc',
            30
        ));
    }

    public function testEmailConfigNormalizesQuotedEnvNewlinesToExactCrlf(): void
    {
        $prevCrlf    = $_ENV['email.CRLF'] ?? null;
        $prevNewline = $_ENV['email.newline'] ?? null;

        try {
            $_ENV['email.CRLF']    = '"\\r\\n"';
            $_ENV['email.newline'] = '"\\r\\n"';
            $_SERVER['email.CRLF']    = '"\\r\\n"';
            $_SERVER['email.newline'] = '"\\r\\n"';

            $cfg = new \Config\Email();
            $this->assertSame('0d0a', bin2hex($cfg->CRLF));
            $this->assertSame('0d0a', bin2hex($cfg->newline));
        } finally {
            if ($prevCrlf === null) {
                unset($_ENV['email.CRLF'], $_SERVER['email.CRLF']);
            } else {
                $_ENV['email.CRLF']    = $prevCrlf;
                $_SERVER['email.CRLF'] = $prevCrlf;
            }

            if ($prevNewline === null) {
                unset($_ENV['email.newline'], $_SERVER['email.newline']);
            } else {
                $_ENV['email.newline']    = $prevNewline;
                $_SERVER['email.newline'] = $prevNewline;
            }
        }
    }

    public function testSanitizeTechnicalMessageStripsInvalidUtf8AndRedactsSecret(): void
    {
        $mailer = new \Modules\Core\Services\Ci4SmtpOtpMailer();
        $raw    = "<b>SMTP TLS Error</b>: \x17\x03\x03\x00\x13\xAF\x9Fzs\xB3K\xB6{I5\xC1\xEFO\x7FOU\x05\xE0_ pass=MY_APP_SECRET";

        $clean = $mailer->sanitizeTechnicalMessage($raw, 'MY_APP_SECRET');

        $this->assertTrue(mb_check_encoding($clean, 'UTF-8'));
        $this->assertStringNotContainsString('MY_APP_SECRET', $clean);
        $this->assertStringContainsString('***', $clean);
        $this->assertNotFalse(json_encode(['detail' => $clean]));
    }

    public function testRequestOtpHandlesNonUtf8SmtpExceptionAndReturnsValidJsonFallback(): void
    {
        $service                     = $this->makeService(true);
        $this->mailer->shouldFail    = true;
        $this->mailer->failureDetail = "TLS raw bytes: \x17\x03\x03\x00\x13\xAF\x9F\xB3\xC1\xEF";

        $res = $service->requestOtp(2, '127.0.0.1', "UA\xFF\xFE");

        $this->assertTrue($res['enabled']);
        $this->assertFalse($res['sent']);
        $this->assertTrue($res['smtp_failed']);
        $this->assertStringContainsString('PIN (Offline)', $res['message']);

        $encoded = json_encode($res);
        $this->assertNotFalse($encoded);
        $this->assertSame(JSON_ERROR_NONE, json_last_error());
    }

    public function testEmailOtpTtlStrictlyClampedToSixtySecondsFromEnvAndConfig(): void
    {
        $prevSec = $_ENV['AUTH_EMAIL_OTP_TTL_SECONDS'] ?? null;
        $prevMin = $_ENV['AUTH_EMAIL_OTP_TTL_MINUTES'] ?? null;

        try {
            $_ENV['AUTH_EMAIL_OTP_TTL_SECONDS']    = '300';
            $_SERVER['AUTH_EMAIL_OTP_TTL_SECONDS'] = '300';
            $emailCfg = new \Config\Email();
            $this->assertSame(60, $emailCfg->otpTtlSeconds);

            $service = new EmailOtpService($this->repo, $this->mailer, $this->audit, true, fn (): int => $this->nowTs);
            $this->assertSame(60, $service->getTtlSeconds());
            $this->assertSame(1, $service->getTtlMinutes());

            unset($_ENV['AUTH_EMAIL_OTP_TTL_SECONDS'], $_SERVER['AUTH_EMAIL_OTP_TTL_SECONDS']);
            $_ENV['AUTH_EMAIL_OTP_TTL_MINUTES']    = '5';
            $_SERVER['AUTH_EMAIL_OTP_TTL_MINUTES'] = '5';
            $emailCfg2 = new \Config\Email();
            $this->assertSame(60, $emailCfg2->otpTtlSeconds);
            $this->assertSame(60, $service->getTtlSeconds());
        } finally {
            if ($prevSec === null) {
                unset($_ENV['AUTH_EMAIL_OTP_TTL_SECONDS'], $_SERVER['AUTH_EMAIL_OTP_TTL_SECONDS']);
            } else {
                $_ENV['AUTH_EMAIL_OTP_TTL_SECONDS']    = $prevSec;
                $_SERVER['AUTH_EMAIL_OTP_TTL_SECONDS'] = $prevSec;
            }
            if ($prevMin === null) {
                unset($_ENV['AUTH_EMAIL_OTP_TTL_MINUTES'], $_SERVER['AUTH_EMAIL_OTP_TTL_MINUTES']);
            } else {
                $_ENV['AUTH_EMAIL_OTP_TTL_MINUTES']    = $prevMin;
                $_SERVER['AUTH_EMAIL_OTP_TTL_MINUTES'] = $prevMin;
            }
        }
    }
}

final class FakeOtpMailer implements OtpMailerInterface
{
    public bool $shouldFail = false;
    public string $failureDetail = 'Simulated connection timeout with SMTP_SECRET_PASSWORD';

    /** @var list<array{to: string, full_name: string, otp_code: string, ttl_minutes: int}> */
    public array $sentOtps = [];

    /** @var list<array{to: string, full_name: string, reset_url: string, ttl_minutes: int}> */
    public array $sentResets = [];

    public function sendOtpCode(string $toEmail, string $fullName, string $otpCode, int $ttlMinutes): void
    {
        if ($this->shouldFail) {
            throw new MailDeliveryException(
                'Gagal mengirim kode OTP ke email. Periksa koneksi internet Anda atau gunakan verifikasi PIN Sandi (Offline).',
                $this->failureDetail
            );
        }

        $this->sentOtps[] = [
            'to'          => $toEmail,
            'full_name'   => $fullName,
            'otp_code'    => $otpCode,
            'ttl_minutes' => $ttlMinutes,
        ];
    }

    public function sendPasswordResetLink(string $toEmail, string $fullName, string $resetUrl, int $ttlMinutes): void
    {
        if ($this->shouldFail) {
            throw new MailDeliveryException(
                'Gagal mengirim email.',
                'Simulated SMTP failure'
            );
        }

        $this->sentResets[] = [
            'to'          => $toEmail,
            'full_name'   => $fullName,
            'reset_url'   => $resetUrl,
            'ttl_minutes' => $ttlMinutes,
        ];
    }
}

final class InMemoryEmailOtpRepository implements EmailOtpRepositoryInterface
{
    /** @var array<int, array<string, mixed>> */
    public array $users = [];

    /** @var list<array<string, mixed>> */
    public array $otps = [];

    private int $nextOtpId = 1;

    public function __construct()
    {
        $this->users = [
            2 => [
                'id'                       => 2,
                'full_name'                => 'Dina Sales',
                'username'                 => 'sales_jfn',
                'email'                    => 'sales@gmail.com',
                'role_id'                  => 2,
                'role_code'                => 'sales',
                'role_name'                => 'Sales Staff',
                'is_active'                => true,
                'mfa_enabled'              => true,
                'failed_login_count'       => 0,
                'locked_until'             => null,
                'last_login_at'            => null,
                'first_login_completed_at' => '2026-10-01 07:30:00+07:00',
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
        return $this->findUserById($userId);
    }

    public function updateUser(int $userId, array $data): void
    {
        if (isset($this->users[$userId])) {
            $this->users[$userId] = array_merge($this->users[$userId], $data);
        }
    }

    public function findLatestByUserId(int $userId): ?array
    {
        $matching = array_values(array_filter($this->otps, static fn (array $row): bool => $row['user_id'] === $userId));

        return $matching === [] ? null : $matching[array_key_last($matching)];
    }

    public function invalidateUnusedByUserId(int $userId, string $usedAt): void
    {
        foreach ($this->otps as &$row) {
            if ($row['user_id'] === $userId && $row['used_at'] === null) {
                $row['used_at'] = $usedAt;
            }
        }
    }

    public function insertOtp(int $userId, string $otpHash, string $expiresAt, string $createdAt): int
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
        foreach ($this->otps as &$row) {
            if ($row['id'] === $otpId) {
                $row['used_at'] = $usedAt;
            }
        }
    }
}
