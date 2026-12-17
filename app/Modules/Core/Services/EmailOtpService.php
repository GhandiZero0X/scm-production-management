<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\AuthRepositoryInterface;

class EmailOtpService
{
    public const OTP_TTL_SECONDS         = 300;
    public const RESEND_COOLDOWN_SECONDS = 60;

    private AuthRepositoryInterface $repo;
    private AuditLogServiceInterface $audit;
    private ?bool $enabledOverride;
    /** @var callable(): int */
    private $clock;
    /** @var (callable(string, string, string): bool)|null */
    private $mailSender;

    /**
     * @param (callable(): int)|null                         $clock
     * @param (callable(string, string, string): bool)|null $mailSender
     */
    public function __construct(
        ?AuthRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $audit = null,
        ?bool $enabled = null,
        ?callable $clock = null,
        ?callable $mailSender = null
    ) {
        $this->repo            = $repo ?? Services::authRepository();
        $this->audit           = $audit ?? Services::auditLog();
        $this->enabledOverride = $enabled;
        $this->clock           = $clock ?? static fn (): int => time();
        $this->mailSender      = $mailSender;
    }

    public function isEnabled(): bool
    {
        if ($this->enabledOverride !== null) {
            return $this->enabledOverride;
        }

        return filter_var(env('AUTH_EMAIL_OTP_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $context
     *
     * @return array{enabled: bool, sent: bool, message: string}
     */
    public function sendOtp(array $user, array $context = []): array
    {
        if (! $this->isEnabled()) {
            return [
                'enabled' => false,
                'sent'    => false,
                'message' => 'Fitur Email OTP online sedang dalam tahap integrasi SMTP. Silakan gunakan PIN Sandi 6 digit atau Recovery Code.',
            ];
        }

        $userId = (int) ($user['id'] ?? 0);
        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);

        $latest = $this->repo->findLatestEmailOtp($userId);
        if ($latest !== null) {
            $createdTs = strtotime((string) ($latest['created_at'] ?? ''));
            if ($createdTs !== false && ($nowTs - $createdTs) < self::RESEND_COOLDOWN_SECONDS) {
                throw DomainValidationException::unprocessable(
                    'VAL-007',
                    'Tunggu 60 detik sebelum meminta kode OTP baru.'
                );
            }
        }

        $code    = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpHash = password_hash($code, PASSWORD_BCRYPT);
        $expStr  = $this->formatTimestamp($nowTs + self::OTP_TTL_SECONDS);

        $this->repo->transaction(function () use ($userId, $otpHash, $expStr, $nowStr, $user, $context): void {
            $this->repo->invalidateUnusedEmailOtps($userId, $nowStr);
            $this->repo->insertEmailOtp($userId, $otpHash, $expStr, $nowStr);

            $this->audit->record([
                'event_category' => 'AUTH',
                'domain_code'    => 'SYS',
                'action'         => 'OTP_SENT',
                'status'         => 'SUCCESS',
                'entity_type'    => 'email_otp_codes',
                'entity_id'      => $userId,
                'entity_label'   => (string) ($user['username'] ?? ''),
                'payload'        => ['method' => 'EMAIL_OTP'],
                'source'         => 'app',
                'user_id'        => $userId,
                'actor_username' => (string) ($user['username'] ?? ''),
                'role_code'      => (string) ($user['role_code'] ?? ''),
                'ip_address'     => $context['ip_address'] ?? null,
                'user_agent'     => $context['user_agent'] ?? null,
            ]);
        });

        $fullName = (string) ($user['full_name'] ?? $user['username'] ?? 'Pengguna');
        $email    = (string) ($user['email'] ?? '');
        $body     = "Halo {$fullName},\n\nKode OTP login Anda: {$code}\nKode berlaku 5 menit dan hanya bisa dipakai sekali.\n\nAbaikan email ini bila Anda tidak sedang masuk ke sistem.";

        $this->sendMailSafe(
            $email,
            'Kode OTP Login SCM PT Jatim Food Nusantara',
            $body,
            'Kode OTP login untuk ' . $email . ': ' . $code
        );

        return [
            'enabled' => true,
            'sent'    => true,
            'message' => 'Kode OTP baru sudah dikirim ke email Anda.',
        ];
    }

    /**
     * Must be called inside caller's DB transaction.
     */
    public function verifyLocked(int $userId, string $code, string $now): bool
    {
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        $row = $this->repo->findActiveEmailOtpForUpdate($userId, $now);
        if ($row === null || ! password_verify($code, (string) $row['otp_hash'])) {
            return false;
        }

        $this->repo->markEmailOtpUsed((int) $row['id'], $now);

        return true;
    }

    public function sendMailSafe(string $to, string $subject, string $body, string $devLogMessage): bool
    {
        if ($this->mailSender !== null) {
            try {
                $sent = (bool) ($this->mailSender)($to, $subject, $body);
                if ($sent) {
                    return true;
                }
            } catch (\Throwable $e) {
                log_message('error', 'Pengiriman email auth gagal: {message}', ['message' => $e->getMessage()]);
            }
        } else {
            try {
                $emailConfig = config('Email');
                $configured  = $emailConfig->fromEmail !== ''
                    && ($emailConfig->protocol !== 'smtp' || $emailConfig->SMTPHost !== '');

                if ($configured) {
                    $email = Services::email();
                    $email->setFrom($emailConfig->fromEmail, $emailConfig->fromName ?: 'PT Jatim Food Nusantara');
                    $email->setTo($to);
                    $email->setSubject($subject);
                    $email->setMessage($body);
                    if ($email->send()) {
                        return true;
                    }
                    log_message('error', 'Email auth gagal dikirim ke {to}', ['to' => $to]);
                }
            } catch (\Throwable $e) {
                log_message('error', 'SMTP auth gagal: {message}', ['message' => $e->getMessage()]);
            }
        }

        if (ENVIRONMENT === 'development') {
            log_message('info', '[AUTH DEV MAIL] {message}', ['message' => $devLogMessage]);
        }

        return false;
    }

    private function formatTimestamp(int $timestamp): string
    {
        return date('Y-m-d H:i:sP', $timestamp);
    }
}
