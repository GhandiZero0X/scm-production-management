<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Exceptions\MailDeliveryException;
use Modules\Core\Repositories\EmailOtpRepositoryInterface;
use Modules\Core\Services\Contracts\OtpMailerInterface;

class EmailOtpService
{
    public const DEFAULT_TTL_MINUTES      = 5;
    public const DEFAULT_COOLDOWN_SECONDS = 60;
    public const MAX_FAILED_ATTEMPTS      = 5;
    public const LOCKOUT_SECONDS          = 900;

    private EmailOtpRepositoryInterface $repo;
    private OtpMailerInterface $mailer;
    private AuditLogServiceInterface $audit;
    private ?bool $enabledOverride;
    private ?int $ttlMinutesOverride;
    private ?int $cooldownSecondsOverride;
    /** @var callable(): int */
    private $clock;

    /**
     * @param (callable(): int)|null $clock
     */
    public function __construct(
        ?EmailOtpRepositoryInterface $repo = null,
        ?OtpMailerInterface $mailer = null,
        ?AuditLogServiceInterface $audit = null,
        ?bool $enabled = null,
        ?callable $clock = null,
        ?int $ttlMinutes = null,
        ?int $cooldownSeconds = null
    ) {
        $this->repo                    = $repo ?? Services::emailOtpRepository();
        $this->mailer                  = $mailer ?? Services::otpMailer();
        $this->audit                   = $audit ?? Services::auditLog();
        $this->enabledOverride         = $enabled;
        $this->clock                   = $clock ?? static fn (): int => time();
        $this->ttlMinutesOverride      = $ttlMinutes;
        $this->cooldownSecondsOverride = $cooldownSeconds;
    }

    public function isEnabled(): bool
    {
        if ($this->enabledOverride !== null) {
            return $this->enabledOverride;
        }

        return filter_var(env('AUTH_EMAIL_OTP_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function getTtlMinutes(): int
    {
        if ($this->ttlMinutesOverride !== null) {
            return max(1, $this->ttlMinutesOverride);
        }

        return max(1, (int) env('AUTH_EMAIL_OTP_TTL_MINUTES', self::DEFAULT_TTL_MINUTES));
    }

    public function getCooldownSeconds(): int
    {
        if ($this->cooldownSecondsOverride !== null) {
            return max(1, $this->cooldownSecondsOverride);
        }

        return max(1, (int) env('AUTH_EMAIL_OTP_COOLDOWN_SECONDS', self::DEFAULT_COOLDOWN_SECONDS));
    }

    public function getRemainingCooldownSeconds(int $userId): int
    {
        if ($userId <= 0 || ! $this->isEnabled()) {
            return 0;
        }

        $latest = $this->repo->findLatestByUserId($userId);
        if ($latest === null || $latest['used_at'] !== null) {
            return 0;
        }

        $createdTs = strtotime((string) ($latest['created_at'] ?? ''));
        if ($createdTs === false) {
            return 0;
        }

        $elapsed  = ($this->clock)() - $createdTs;
        $cooldown = $this->getCooldownSeconds();

        return $elapsed < $cooldown ? max(1, $cooldown - $elapsed) : 0;
    }

    public function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return $email;
        }

        $name    = $parts[0];
        $visible = strlen($name) > 2 ? substr($name, 0, 2) : substr($name, 0, 1);

        return $visible . str_repeat('*', max(3, strlen($name) - strlen($visible))) . '@' . $parts[1];
    }

    /**
     * @return array{
     *     enabled: bool,
     *     sent: bool,
     *     smtp_failed: bool,
     *     message: string,
     *     masked_email: string,
     *     expires_in_seconds: int,
     *     cooldown_seconds: int,
     *     retry_after_seconds: int
     * }
     */
    public function requestOtp(int $userId, string $ipAddress = '', string $userAgent = ''): array
    {
        if (! $this->isEnabled()) {
            return [
                'enabled'             => false,
                'sent'                => false,
                'smtp_failed'         => false,
                'message'             => 'Mode Email OTP online belum diaktifkan. Silakan gunakan verifikasi PIN Sandi (Offline) atau Recovery Code.',
                'masked_email'        => '',
                'expires_in_seconds'  => 0,
                'cooldown_seconds'    => 0,
                'retry_after_seconds' => 0,
            ];
        }

        $user = $this->repo->findUserById($userId);
        if ($user === null || ! $this->isUserActive($user)) {
            throw DomainValidationException::unauthorized(
                'VAL-009',
                'Sesi verifikasi berakhir. Silakan login kembali.'
            );
        }

        if (! $this->isMfaEnabled($user)) {
            throw DomainValidationException::unprocessable(
                'VAL-007',
                'Akun belum mengaktifkan verifikasi MFA. Selesaikan pengaturan PIN terlebih dahulu.'
            );
        }

        $email = trim((string) ($user['email'] ?? ''));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw DomainValidationException::unprocessable(
                'VAL-007',
                'Alamat email akun tidak valid untuk pengiriman kode OTP.'
            );
        }

        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);

        if ($this->isUserLocked($user, $nowTs)) {
            $this->recordAudit(
                'AUTH',
                'OTP_SEND_FAILED',
                'FAILED',
                'email_otp_codes',
                $userId,
                $user,
                $ipAddress,
                $userAgent,
                ['method' => 'EMAIL_OTP', 'reason' => 'ACCOUNT_LOCKED']
            );

            throw DomainValidationException::unauthorized(
                'VAL-007c',
                'Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi nanti atau hubungi Admin Master Data.'
            );
        }

        $cooldownSeconds = $this->getCooldownSeconds();
        $latest          = $this->repo->findLatestByUserId($userId);
        if ($latest !== null && $latest['used_at'] === null) {
            $createdTs = strtotime((string) ($latest['created_at'] ?? ''));
            if ($createdTs !== false && ($nowTs - $createdTs) < $cooldownSeconds) {
                $retryAfter = max(1, $cooldownSeconds - ($nowTs - $createdTs));

                throw DomainValidationException::tooManyRequests(
                    'VAL-007',
                    "Mohon tunggu {$retryAfter} detik sebelum meminta kode OTP baru.",
                    ['retry_after_seconds' => [(string) $retryAfter]]
                );
            }
        }

        $ttlMinutes = $this->getTtlMinutes();
        $ttlSeconds = $ttlMinutes * 60;
        $otpCode    = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpHash    = password_hash($otpCode, PASSWORD_BCRYPT);
        $expiresAt  = $this->formatTimestamp($nowTs + $ttlSeconds);

        $otpId = (int) $this->repo->transaction(function () use ($userId, $otpHash, $expiresAt, $nowStr): int {
            $this->repo->invalidateUnusedByUserId($userId, $nowStr);

            return $this->repo->insertOtp($userId, $otpHash, $expiresAt, $nowStr);
        });

        $fullName    = (string) ($user['full_name'] ?? $user['username'] ?? 'Pengguna');
        $maskedEmail = $this->maskEmail($email);

        try {
            $this->mailer->sendOtpCode($email, $fullName, $otpCode, $ttlMinutes);
        } catch (MailDeliveryException|\Throwable $e) {
            $this->repo->markOtpUsed($otpId, $nowStr);

            $this->recordAudit(
                'AUTH',
                'OTP_SEND_FAILED',
                'FAILED',
                'email_otp_codes',
                $otpId,
                $user,
                $ipAddress,
                $userAgent,
                ['method' => 'EMAIL_OTP', 'reason' => 'SMTP_DELIVERY_FAILED']
            );

            return [
                'enabled'             => true,
                'sent'                => false,
                'smtp_failed'         => true,
                'message'             => 'Gagal mengirim kode OTP ke email. Periksa koneksi internet Anda atau gunakan verifikasi PIN Sandi (Offline).',
                'masked_email'        => $maskedEmail,
                'expires_in_seconds'  => 0,
                'cooldown_seconds'    => 0,
                'retry_after_seconds' => 0,
            ];
        }

        $this->recordAudit(
            'AUTH',
            'OTP_SENT',
            'SUCCESS',
            'email_otp_codes',
            $otpId,
            $user,
            $ipAddress,
            $userAgent,
            [
                'method'       => 'EMAIL_OTP',
                'masked_email' => $maskedEmail,
                'ttl_minutes'  => $ttlMinutes,
            ]
        );

        return [
            'enabled'             => true,
            'sent'                => true,
            'smtp_failed'         => false,
            'message'             => "Kode OTP 6 digit telah dikirim ke {$maskedEmail}.",
            'masked_email'        => $maskedEmail,
            'expires_in_seconds'  => $ttlSeconds,
            'cooldown_seconds'    => $cooldownSeconds,
            'retry_after_seconds' => $cooldownSeconds,
        ];
    }

    /**
     * @return array{
     *     user: array<string, mixed>,
     *     method: string,
     *     verified_at: string
     * }
     */
    public function verifyOtp(int $userId, string $inputOtp, string $ipAddress = '', string $userAgent = ''): array
    {
        if (! $this->isEnabled()) {
            throw DomainValidationException::unprocessable(
                'VAL-007',
                'Fitur Email OTP online belum diaktifkan. Silakan gunakan PIN Sandi (Offline) atau Recovery Code.'
            );
        }

        $code   = trim($inputOtp);
        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);

        $txResult = $this->repo->transaction(function () use ($userId, $code, $nowTs, $nowStr, $ipAddress, $userAgent): array {
            $user = $this->repo->findUserByIdForUpdate($userId);
            if ($user === null || ! $this->isUserActive($user)) {
                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unauthorized(
                        'VAL-009',
                        'Sesi verifikasi berakhir. Silakan login kembali.'
                    ),
                ];
            }

            if ($this->isUserLocked($user, $nowTs)) {
                $this->recordAudit(
                    'AUTH',
                    'LOGIN_FAILED',
                    'FAILED',
                    'auth_session',
                    $userId,
                    $user,
                    $ipAddress,
                    $userAgent,
                    ['reason' => 'ACCOUNT_LOCKED', 'method' => 'EMAIL_OTP']
                );

                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unauthorized(
                        'VAL-007c',
                        'Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi nanti atau hubungi Admin Master Data.'
                    ),
                ];
            }

            $row   = $this->repo->findLatestUnusedForUpdate($userId);
            $valid = preg_match('/^\d{6}$/', $code) === 1
                && $row !== null
                && $this->isOtpUnexpired($row, $nowTs)
                && password_verify($code, (string) $row['otp_hash']);

            if (! $valid) {
                $newCount = (int) ($user['failed_login_count'] ?? 0) + 1;
                $update   = ['failed_login_count' => $newCount];
                $isLocked = $newCount >= self::MAX_FAILED_ATTEMPTS;
                if ($isLocked) {
                    $update['locked_until'] = $this->formatTimestamp($nowTs + self::LOCKOUT_SECONDS);
                }
                $this->repo->updateUser($userId, $update);

                $this->recordAudit(
                    'AUTH',
                    'OTP_FAILED',
                    'FAILED',
                    'auth_session',
                    $userId,
                    $user,
                    $ipAddress,
                    $userAgent,
                    [
                        'method'             => 'EMAIL_OTP',
                        'failed_login_count' => $newCount,
                        'locked'             => $isLocked,
                    ]
                );

                if ($isLocked) {
                    return [
                        'ok'        => false,
                        'exception' => DomainValidationException::unauthorized(
                            'VAL-007c',
                            'Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi nanti atau hubungi Admin Master Data.'
                        ),
                    ];
                }

                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unprocessable(
                        'VAL-007',
                        'Kode OTP tidak valid, sudah kedaluwarsa, atau sudah digunakan.'
                    ),
                ];
            }

            $this->repo->markOtpUsed((int) $row['id'], $nowStr);
            $this->repo->updateUser($userId, [
                'failed_login_count' => 0,
                'locked_until'       => null,
                'last_login_at'      => $nowStr,
            ]);

            $freshUser = $this->repo->findUserById($userId) ?? $user;

            $this->recordAudit(
                'AUTH',
                'LOGIN_SUCCESS',
                'SUCCESS',
                'auth_session',
                $userId,
                $freshUser,
                $ipAddress,
                $userAgent,
                ['method' => 'EMAIL_OTP']
            );

            return [
                'ok'          => true,
                'user'        => $freshUser,
                'method'      => 'EMAIL_OTP',
                'verified_at' => $nowStr,
            ];
        });

        if (! $txResult['ok']) {
            throw $txResult['exception'];
        }

        unset($txResult['ok']);

        return $txResult;
    }

    public function sendPasswordResetLink(string $toEmail, string $fullName, string $resetUrl, int $ttlMinutes = 30): bool
    {
        if ($this->isEnabled()) {
            try {
                $this->mailer->sendPasswordResetLink($toEmail, $fullName, $resetUrl, $ttlMinutes);

                return true;
            } catch (MailDeliveryException|\Throwable $e) {
                log_message('error', 'Gagal mengirim tautan reset kata sandi ke {email}', ['email' => $toEmail]);
            }
        }

        if (ENVIRONMENT === 'development') {
            log_message('info', '[AUTH DEV MAIL] Tautan reset kata sandi untuk {email}: {url}', [
                'email' => $toEmail,
                'url'   => $resetUrl,
            ]);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function isOtpUnexpired(array $row, int $nowTs): bool
    {
        $expiresTs = strtotime((string) ($row['expires_at'] ?? ''));

        return $expiresTs !== false && $expiresTs > $nowTs;
    }

    /**
     * @param array<string, mixed> $user
     */
    private function isUserActive(array $user): bool
    {
        return in_array($user['is_active'] ?? false, [true, 1, '1', 't', 'true'], true);
    }

    /**
     * @param array<string, mixed> $user
     */
    private function isMfaEnabled(array $user): bool
    {
        return in_array($user['mfa_enabled'] ?? false, [true, 1, '1', 't', 'true'], true);
    }

    /**
     * @param array<string, mixed> $user
     */
    private function isUserLocked(array $user, int $nowTs): bool
    {
        if (empty($user['locked_until'])) {
            return false;
        }

        $lockedTs = strtotime((string) $user['locked_until']);

        return $lockedTs !== false && $lockedTs > $nowTs;
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $payload
     */
    private function recordAudit(
        string $category,
        string $action,
        string $status,
        string $entityType,
        int $entityId,
        array $user,
        string $ipAddress,
        string $userAgent,
        array $payload = []
    ): void {
        try {
            $this->audit->record([
                'event_category' => $category,
                'domain_code'    => 'SYS',
                'action'         => $action,
                'status'         => $status,
                'entity_type'    => $entityType,
                'entity_id'      => $entityId,
                'entity_label'   => (string) ($user['username'] ?? ''),
                'payload'        => $payload,
                'source'         => 'app',
                'user_id'        => (int) ($user['id'] ?? 0) ?: null,
                'actor_username' => (string) ($user['username'] ?? ''),
                'role_code'      => (string) ($user['role_code'] ?? ''),
                'ip_address'     => $ipAddress !== '' ? Ci4SmtpOtpMailer::sanitizeUtf8($ipAddress) : null,
                'user_agent'     => $userAgent !== '' ? Ci4SmtpOtpMailer::sanitizeUtf8($userAgent) : null,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Audit log OTP gagal dicatat: {message}', [
                'message' => Ci4SmtpOtpMailer::sanitizeUtf8($e->getMessage()),
            ]);
        }
    }

    private function formatTimestamp(int $timestamp): string
    {
        return \App\Libraries\AppClock::dbFromTimestampWib($timestamp);
    }
}
