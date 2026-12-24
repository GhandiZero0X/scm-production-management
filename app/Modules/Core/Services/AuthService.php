<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\AuthRepositoryInterface;
use Modules\Core\Security\SafeRedirect;

class AuthService
{
    public const MAX_FAILED_ATTEMPTS          = 5;
    public const LOCKOUT_SECONDS              = 900;
    public const PENDING_TTL_SECONDS          = 600;
    public const SESSION_MAX_LIFETIME_SECONDS = 86400;
    public const IDLE_LOCK_SECONDS            = 3600;
    public const RESET_TOKEN_TTL_SECONDS      = 1800;
    public const REMEMBER_TOKEN_TTL_SECONDS   = 86400;
    public const BEARER_TOKEN_TTL_SECONDS     = 86400;
    public const RECOVERY_CODE_COUNT          = 8;
    public const RECOVERY_ALLOWED_ROLE        = 'admin_master';

    public const STAGE_SETUP_PIN  = 'SETUP_PIN';
    public const STAGE_MFA_VERIFY = 'MFA_VERIFY';

    private AuthRepositoryInterface $repo;
    private AuditLogServiceInterface $audit;
    private EmailOtpService $emailOtp;
    private ?TotpService $totp;
    /** @var callable(): int */
    private $clock;

    /**
     * @param (callable(): int)|null $clock
     */
    public function __construct(
        ?AuthRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $audit = null,
        ?EmailOtpService $emailOtp = null,
        ?callable $clock = null,
        ?TotpService $totp = null
    ) {
        $this->repo     = $repo ?? Services::authRepository();
        $this->audit    = $audit ?? Services::auditLog();
        $this->clock    = $clock ?? static fn (): int => time();
        $this->emailOtp = $emailOtp ?? Services::emailOtpService();
        $this->totp     = $totp;
    }

    public function isEmailOtpEnabled(): bool
    {
        return $this->emailOtp->isEnabled();
    }

    public function getOtpTtlSeconds(): int
    {
        return $this->emailOtp->getTtlSeconds();
    }

    public function getOtpTtlMinutes(): int
    {
        return $this->emailOtp->getTtlMinutes();
    }

    /**
     * @return array{expires_at: string, expires_in_seconds: int, server_now_unix: int}|null
     */
    public function getActiveEmailOtpMeta(int $userId): ?array
    {
        return $this->emailOtp->getActiveOtpMeta($userId);
    }

    public function now(): int
    {
        return ($this->clock)();
    }

    public function getSessionSlidingExpirationSeconds(): int
    {
        $sessionConfig = config('Session');
        $expiration    = (int) ($sessionConfig->expiration ?? self::SESSION_MAX_LIFETIME_SECONDS);

        return max(60, $expiration > 0 ? $expiration : self::SESSION_MAX_LIFETIME_SECONDS);
    }

    public function getSessionMaxLifetimeSeconds(): int
    {
        $raw = env('AUTH_SESSION_MAX_LIFETIME_SECONDS', self::SESSION_MAX_LIFETIME_SECONDS);

        return max(60, (int) $raw);
    }

    public function getIdleLockSeconds(): int
    {
        $raw = env('auth.idleLockSeconds');
        if ($raw === null || $raw === '') {
            $raw = env('AUTH_IDLE_LOCK_SECONDS');
        }
        if ($raw === null || $raw === '') {
            $raw = self::IDLE_LOCK_SECONDS;
        }

        return max(5, (int) $raw);
    }

    public function isIdleLockExceeded(int $lastActivity): bool
    {
        if ($lastActivity <= 0) {
            return false;
        }

        return (($this->clock)() - $lastActivity) > $this->getIdleLockSeconds();
    }

    public function formatIdleDurationLabel(?int $seconds = null): string
    {
        $sec = max(5, $seconds ?? $this->getIdleLockSeconds());
        if ($sec < 60) {
            return "{$sec} detik";
        }

        if ($sec % 3600 === 0) {
            return ((int) ($sec / 3600)) . ' jam';
        }

        return max(1, (int) round($sec / 60)) . ' menit';
    }

    public function isRecoveryCodeAllowedForRole(?string $roleCode): bool
    {
        return trim((string) $roleCode) === self::RECOVERY_ALLOWED_ROLE;
    }

    public function countActiveRecoveryCodes(int $userId): int
    {
        return $this->repo->countActiveRecoveryCodes($userId);
    }

    public function getOtpCooldownSeconds(): int
    {
        return $this->emailOtp->getCooldownSeconds();
    }

    public function getOtpCooldownRemaining(int $userId): int
    {
        return $this->emailOtp->getRemainingCooldownSeconds($userId);
    }

    /**
     * Stage 1: Credential authentication (username/email + password).
     * Never creates a full login session; returns pending MFA/Setup-PIN state.
     *
     * @param array<string, mixed> $context
     *
     * @return array{
     *     stage: string,
     *     user: array<string, mixed>,
     *     pending_session: array<string, mixed>,
     *     email_otp_enabled: bool
     * }
     */
    public function attemptCredentialLogin(
        string $identity,
        string $password,
        bool $remember = false,
        array $context = []
    ): array {
        $identity = trim($identity);
        if ($identity === '' || $password === '' || strlen($identity) > 120) {
            throw DomainValidationException::unprocessable(
                'VAL-005',
                'Username dan kata sandi wajib diisi.'
            );
        }

        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);
        $user   = $this->repo->findUserByIdentity($identity);

        if ($user === null || ! $this->isUserActive($user)) {
            $this->recordAuthAudit(
                'AUTH',
                'LOGIN_FAILED',
                'FAILED',
                'auth_session',
                $user !== null ? (int) $user['id'] : null,
                $user !== null ? (string) $user['username'] : $identity,
                [
                    'user_id'    => $user['id'] ?? null,
                    'username'   => $user['username'] ?? $identity,
                    'role_code'  => $user['role_code'] ?? null,
                    'ip_address' => $context['ip_address'] ?? null,
                    'user_agent' => $context['user_agent'] ?? null,
                ],
                ['reason' => $user === null ? 'USER_NOT_FOUND' : 'USER_INACTIVE']
            );

            throw DomainValidationException::unauthorized(
                'VAL-006',
                'Username atau kata sandi salah.'
            );
        }

        if ($this->isUserLocked($user, $nowTs)) {
            $this->recordAuthAudit(
                'AUTH',
                'LOGIN_FAILED',
                'FAILED',
                'auth_session',
                (int) $user['id'],
                (string) $user['username'],
                $this->actorContext($user, $context),
                ['reason' => 'ACCOUNT_LOCKED']
            );

            throw DomainValidationException::unauthorized(
                'VAL-007c',
                'Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi nanti atau hubungi Admin Master Data.'
            );
        }

        if (! password_verify($password, (string) $user['password_hash'])) {
            $this->repo->transaction(function () use ($user, $nowTs, $nowStr, $context): void {
                $lockedUser = $this->repo->findUserByIdForUpdate((int) $user['id']);
                if ($lockedUser === null) {
                    return;
                }

                $newCount = (int) ($lockedUser['failed_login_count'] ?? 0) + 1;
                $update   = ['failed_login_count' => $newCount];
                $isLocked = $newCount >= self::MAX_FAILED_ATTEMPTS;
                if ($isLocked) {
                    $update['locked_until'] = $this->formatTimestamp($nowTs + self::LOCKOUT_SECONDS);
                }

                $this->repo->updateUser((int) $lockedUser['id'], $update);

                $this->recordAuthAudit(
                    'AUTH',
                    'LOGIN_FAILED',
                    'FAILED',
                    'auth_session',
                    (int) $lockedUser['id'],
                    (string) $lockedUser['username'],
                    $this->actorContext($lockedUser, $context),
                    [
                        'reason'             => 'INVALID_PASSWORD',
                        'failed_login_count' => $newCount,
                        'locked'             => $isLocked,
                    ]
                );
            });

            throw DomainValidationException::unauthorized(
                'VAL-006',
                'Username atau kata sandi salah.'
            );
        }

        $stage = $this->needsFirstLoginPinSetup($user) ? self::STAGE_SETUP_PIN : self::STAGE_MFA_VERIFY;

        return [
            'stage'             => $stage,
            'user'              => $user,
            'pending_session'   => $this->buildPendingSession((int) $user['id'], $stage, $remember, $nowTs),
            'email_otp_enabled' => $this->emailOtp->isEnabled(),
        ];
    }

    /**
     * Stage 2A: First-login mandatory 6-digit PIN setup + recovery code generation.
     *
     * @param array<string, mixed> $context
     *
     * @return array{
     *     user: array<string, mixed>,
     *     session_data: array<string, mixed>,
     *     recovery_codes: list<string>,
     *     remember_token: string|null
     * }
     */
    public function completeFirstLoginPinSetup(
        int $userId,
        string $pin,
        string $pinConfirmation,
        bool $remember = false,
        array $context = []
    ): array {
        if (preg_match('/^\d{6}$/', $pin) !== 1 || $pin !== $pinConfirmation) {
            throw DomainValidationException::unprocessable(
                'VAL-007b',
                'PIN wajib berupa 6 digit angka dan konfirmasi PIN harus sesuai.'
            );
        }

        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);

        return $this->repo->transaction(function () use ($userId, $pin, $remember, $nowTs, $nowStr, $context): array {
            $user = $this->repo->findUserByIdForUpdate($userId);
            if ($user === null || ! $this->isUserActive($user)) {
                throw DomainValidationException::unauthorized(
                    'VAL-009',
                    'Sesi verifikasi berakhir. Silakan masuk kembali.'
                );
            }

            if (! $this->needsFirstLoginPinSetup($user)) {
                throw DomainValidationException::forbidden(
                    'VAL-003',
                    'Akun ini sudah menyelesaikan pengaturan PIN awal.'
                );
            }

            $this->repo->updateUser($userId, [
                'pin_hash'                 => password_hash($pin, PASSWORD_BCRYPT),
                'pin_set_at'               => $nowStr,
                'first_login_completed_at' => $nowStr,
                'mfa_enabled'              => true,
                'failed_login_count'       => 0,
                'locked_until'             => null,
                'last_login_at'            => $nowStr,
            ]);

            $plaintextCodes = [];
            if ($this->isRecoveryCodeAllowedForRole((string) ($user['role_code'] ?? '')) && $this->repo->countActiveRecoveryCodes($userId) === 0) {
                $hashes = [];
                for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
                    $plain            = 'JFN-' . strtoupper(bin2hex(random_bytes(2))) . '-' . strtoupper(bin2hex(random_bytes(2)));
                    $plaintextCodes[] = $plain;
                    $hashes[]         = password_hash($plain, PASSWORD_BCRYPT);
                }
                $this->repo->insertRecoveryCodes($userId, $hashes, $nowStr);
            }

            $freshUser = $this->repo->findUserById($userId) ?? $user;
            $actor     = $this->actorContext($freshUser, $context);

            $this->recordAuthAudit(
                'AUTH',
                'PIN_SETUP',
                'SUCCESS',
                'users',
                $userId,
                (string) $freshUser['username'],
                $actor,
                ['method' => 'FIRST_LOGIN', 'mfa_enabled' => true]
            );

            $this->recordAuthAudit(
                'AUTH',
                'LOGIN_SUCCESS',
                'SUCCESS',
                'auth_session',
                $userId,
                (string) $freshUser['username'],
                $actor,
                ['method' => 'FIRST_LOGIN']
            );

            $rememberToken = $remember ? $this->issueToken($userId, 'remember', self::REMEMBER_TOKEN_TTL_SECONDS, $nowTs, $nowStr) : null;

            return [
                'user'           => $freshUser,
                'session_data'   => $this->issueActiveSession($userId, $freshUser, $nowTs, $nowStr),
                'recovery_codes' => $plaintextCodes,
                'remember_token' => $rememberToken,
            ];
        });
    }

    /**
     * Stage 2B: MFA Hybrid verification (Offline PIN, Recovery Code, or Email OTP).
     *
     * @param array<string, mixed> $context
     *
     * @return array{
     *     user: array<string, mixed>,
     *     session_data: array<string, mixed>,
     *     remember_token: string|null,
     *     method: string
     * }
     */
    public function verifyMfa(
        int $userId,
        string $method,
        string $code,
        bool $remember = false,
        array $context = []
    ): array {
        $method = strtolower(trim($method));
        $code   = trim($code);

        if (! in_array($method, ['pin', 'recovery', 'otp', 'email_otp', 'totp'], true)) {
            throw DomainValidationException::unprocessable(
                'VAL-007',
                'Metode verifikasi tidak valid.'
            );
        }

        if ($method === 'totp') {
            $totpService = $this->totp ?? Services::totpService();
            $verified    = $totpService->verifyLoginTotp(
                $userId,
                $code,
                (string) ($context['ip_address'] ?? ''),
                (string) ($context['user_agent'] ?? '')
            );

            $nowTs         = ($this->clock)();
            $nowStr        = $this->formatTimestamp($nowTs);
            $freshUser     = $verified['user'];
            $rememberToken = $remember ? $this->issueToken($userId, 'remember', self::REMEMBER_TOKEN_TTL_SECONDS, $nowTs, $nowStr) : null;

            return [
                'user'           => $freshUser,
                'session_data'   => $this->issueActiveSession($userId, $freshUser, $nowTs, $nowStr),
                'remember_token' => $rememberToken,
                'method'         => $verified['method'],
            ];
        }

        if ($method === 'otp' || $method === 'email_otp') {
            $verified = $this->emailOtp->verifyOtp(
                $userId,
                $code,
                (string) ($context['ip_address'] ?? ''),
                (string) ($context['user_agent'] ?? '')
            );

            $nowTs         = ($this->clock)();
            $nowStr        = $this->formatTimestamp($nowTs);
            $freshUser     = $verified['user'];
            $rememberToken = $remember ? $this->issueToken($userId, 'remember', self::REMEMBER_TOKEN_TTL_SECONDS, $nowTs, $nowStr) : null;

            return [
                'user'           => $freshUser,
                'session_data'   => $this->issueActiveSession($userId, $freshUser, $nowTs, $nowStr),
                'remember_token' => $rememberToken,
                'method'         => $verified['method'],
            ];
        }

        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);

        $txResult = $this->repo->transaction(function () use ($userId, $method, $code, $remember, $nowTs, $nowStr, $context): array {
            $user = $this->repo->findUserByIdForUpdate($userId);
            if ($user === null || ! $this->isUserActive($user)) {
                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unauthorized(
                        'VAL-009',
                        'Sesi verifikasi berakhir. Silakan masuk kembali.'
                    ),
                ];
            }

            if ($method === 'recovery' && ! $this->isRecoveryCodeAllowedForRole((string) ($user['role_code'] ?? ''))) {
                $this->recordAuthAudit(
                    'SECURITY',
                    'ACCESS_DENIED',
                    'FAILED',
                    'user_recovery_codes',
                    $userId,
                    (string) $user['username'],
                    $this->actorContext($user, $context),
                    [
                        'method'    => 'RECOVERY_CODE',
                        'reason'    => 'RECOVERY_CODE_ADMIN_ONLY',
                        'role_code' => (string) ($user['role_code'] ?? ''),
                    ]
                );

                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::forbidden(
                        'VAL-014',
                        'Fitur Kode Pemulihan hanya tersedia untuk peran Admin Master Data.'
                    ),
                ];
            }

            if ($this->isUserLocked($user, $nowTs)) {
                $this->recordAuthAudit(
                    'AUTH',
                    'LOGIN_FAILED',
                    'FAILED',
                    'auth_session',
                    $userId,
                    (string) $user['username'],
                    $this->actorContext($user, $context),
                    ['reason' => 'ACCOUNT_LOCKED', 'method' => $method]
                );

                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unauthorized(
                        'VAL-007c',
                        'Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi nanti atau hubungi Admin Master Data.'
                    ),
                ];
            }

            $valid = false;
            if ($method === 'pin') {
                $valid = preg_match('/^\d{6}$/', $code) === 1
                    && ! empty($user['pin_hash'])
                    && password_verify($code, (string) $user['pin_hash']);
            } else {
                if ($code !== '') {
                    $normalizedCode = strtoupper($code);
                    $codes          = $this->repo->findActiveRecoveryCodesForUpdate($userId);
                    foreach ($codes as $row) {
                        if (password_verify($normalizedCode, $row['code_hash'])) {
                            $this->repo->markRecoveryCodeUsed($row['id'], $nowStr);
                            $valid = true;
                            break;
                        }
                    }
                }
            }

            $actor = $this->actorContext($user, $context);

            if (! $valid) {
                $newCount = (int) ($user['failed_login_count'] ?? 0) + 1;
                $update   = ['failed_login_count' => $newCount];
                $isLocked = $newCount >= self::MAX_FAILED_ATTEMPTS;
                if ($isLocked) {
                    $update['locked_until'] = $this->formatTimestamp($nowTs + self::LOCKOUT_SECONDS);
                }
                $this->repo->updateUser($userId, $update);

                $failAction = $method === 'pin' ? 'PIN_FAILED' : 'OTP_FAILED';
                $failMethod = $method === 'pin' ? 'OFFLINE_PIN' : 'RECOVERY_CODE';

                $this->recordAuthAudit(
                    'AUTH',
                    $failAction,
                    'FAILED',
                    'auth_session',
                    $userId,
                    (string) $user['username'],
                    $actor,
                    [
                        'method'             => $failMethod,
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

                $exception = $method === 'pin'
                    ? DomainValidationException::unprocessable(
                        'VAL-007',
                        'PIN tidak valid. Silakan coba kembali.'
                    )
                    : DomainValidationException::unprocessable(
                        'VAL-008',
                        'Recovery code tidak valid atau sudah digunakan.'
                    );

                return [
                    'ok'        => false,
                    'exception' => $exception,
                ];
            }

            $this->repo->updateUser($userId, [
                'failed_login_count' => 0,
                'locked_until'       => null,
                'last_login_at'      => $nowStr,
            ]);

            $auditMethod = $method === 'pin' ? 'OFFLINE_PIN' : 'RECOVERY_CODE';

            $freshUser = $this->repo->findUserById($userId) ?? $user;

            $this->recordAuthAudit(
                'AUTH',
                'LOGIN_SUCCESS',
                'SUCCESS',
                'auth_session',
                $userId,
                (string) $freshUser['username'],
                $this->actorContext($freshUser, $context),
                ['method' => $auditMethod]
            );

            $rememberToken = $remember ? $this->issueToken($userId, 'remember', self::REMEMBER_TOKEN_TTL_SECONDS, $nowTs, $nowStr) : null;

            return [
                'ok'             => true,
                'user'           => $freshUser,
                'session_data'   => $this->issueActiveSession($userId, $freshUser, $nowTs, $nowStr),
                'remember_token' => $rememberToken,
                'method'         => $auditMethod,
            ];
        });

        if (! $txResult['ok']) {
            throw $txResult['exception'];
        }

        unset($txResult['ok']);

        return $txResult;
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public function resendOtpForPendingUser(int $userId, array $context = []): array
    {
        $user = $this->getPendingUser($userId);
        if ($user === null) {
            throw DomainValidationException::unauthorized(
                'VAL-009',
                'Sesi verifikasi berakhir. Silakan masuk kembali.'
            );
        }

        return $this->emailOtp->requestOtp(
            $userId,
            (string) ($context['ip_address'] ?? ''),
            (string) ($context['user_agent'] ?? '')
        );
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array{message: string, processed: bool}
     */
    public function requestPasswordReset(string $identity, string $resetBaseUrl, array $context = []): array
    {
        $genericMessage = 'Jika akun terdaftar, instruksi reset kata sandi telah diproses.';
        $identity       = trim($identity);
        if ($identity === '') {
            return ['message' => $genericMessage, 'processed' => false];
        }

        $user = $this->repo->findUserByIdentity($identity);
        if ($user === null || ! $this->isUserActive($user)) {
            return ['message' => $genericMessage, 'processed' => false];
        }

        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);
        $userId = (int) $user['id'];

        $rawToken = $this->repo->transaction(function () use ($userId, $user, $nowTs, $nowStr, $context): string {
            $this->repo->revokeUserAuthTokens($userId, 'reset', $nowStr);
            $token = $this->issueToken($userId, 'reset', self::RESET_TOKEN_TTL_SECONDS, $nowTs, $nowStr);

            $this->recordAuthAudit(
                'SECURITY',
                'PASSWORD_RESET_REQUESTED',
                'SUCCESS',
                'users',
                $userId,
                (string) $user['username'],
                $this->actorContext($user, $context),
                ['channel' => 'forgot_password']
            );

            return $token;
        });

        $link = rtrim($resetBaseUrl, '/') . '/' . $rawToken;
        $this->emailOtp->sendPasswordResetLink(
            (string) $user['email'],
            (string) ($user['full_name'] ?? $user['username'] ?? 'Pengguna'),
            $link,
            (int) (self::RESET_TOKEN_TTL_SECONDS / 60)
        );

        return ['message' => $genericMessage, 'processed' => true];
    }

    public function validateResetToken(string $rawToken): ?array
    {
        $parsed = $this->parseToken($rawToken);
        if ($parsed === null) {
            return null;
        }

        $nowStr = $this->formatTimestamp(($this->clock)());
        $row    = $this->repo->findValidAuthToken($parsed['id'], 'reset', $nowStr);
        if ($row === null || ! hash_equals((string) $row['token_hash'], hash('sha256', $parsed['secret']))) {
            return null;
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array{user_id: int, username: string}
     */
    public function resetPassword(
        string $rawToken,
        string $newPassword,
        string $passwordConfirmation,
        array $context = []
    ): array {
        if (! $this->isStrongPassword($newPassword) || $newPassword !== $passwordConfirmation) {
            throw DomainValidationException::unprocessable(
                'VAL-013',
                'Kata sandi tidak memenuhi ketentuan.',
                ['password' => ['Kata sandi baru minimal 8 karakter kombinasi huruf dan angka serta konfirmasi harus sesuai.']]
            );
        }

        $parsed = $this->parseToken($rawToken);
        if ($parsed === null) {
            throw DomainValidationException::unprocessable(
                'VAL-013',
                'Tautan atur ulang kata sandi tidak valid atau sudah kedaluwarsa.'
            );
        }

        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);

        return $this->repo->transaction(function () use ($parsed, $newPassword, $nowStr, $context): array {
            $row = $this->repo->findValidAuthTokenForUpdate($parsed['id'], 'reset', $nowStr);
            if ($row === null || ! hash_equals((string) $row['token_hash'], hash('sha256', $parsed['secret']))) {
                throw DomainValidationException::unprocessable(
                    'VAL-013',
                    'Tautan atur ulang kata sandi tidak valid atau sudah kedaluwarsa.'
                );
            }

            $userId = (int) $row['user_id'];
            $user   = $this->repo->findUserByIdForUpdate($userId);
            if ($user === null || ! $this->isUserActive($user)) {
                throw DomainValidationException::unprocessable(
                    'VAL-013',
                    'Akun pengguna tidak aktif atau tidak ditemukan.'
                );
            }

            $this->repo->updateUser($userId, [
                'password_hash'             => password_hash($newPassword, PASSWORD_BCRYPT),
                'failed_login_count'        => 0,
                'locked_until'              => null,
                'active_session_token'      => null,
                'active_session_updated_at' => null,
            ]);
            $this->repo->markAuthTokenUsed((int) $row['id'], $nowStr);
            $this->repo->revokeUserAuthTokens($userId, 'remember', $nowStr);

            $this->recordAuthAudit(
                'SECURITY',
                'PASSWORD_RESET',
                'SUCCESS',
                'users',
                $userId,
                (string) $user['username'],
                $this->actorContext($user, $context),
                ['method' => 'RESET_TOKEN']
            );

            return [
                'user_id'  => $userId,
                'username' => (string) $user['username'],
            ];
        });
    }

    /**
     * Regenerates single-use recovery codes. Strictly restricted to admin_master role.
     *
     * @param array<string, mixed> $context
     *
     * @return array{recovery_codes: list<string>, count: int}
     */
    public function regenerateRecoveryCodes(int $userId, array $context = []): array
    {
        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);

        $txResult = $this->repo->transaction(function () use ($userId, $nowStr, $context): array {
            $user = $this->repo->findUserByIdForUpdate($userId);
            if ($user === null || ! $this->isUserActive($user)) {
                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unauthorized(
                        'VAL-009',
                        'Sesi pengguna tidak valid. Silakan masuk kembali.'
                    ),
                ];
            }

            if (! $this->isRecoveryCodeAllowedForRole((string) ($user['role_code'] ?? ''))) {
                $this->recordAuthAudit(
                    'SECURITY',
                    'ACCESS_DENIED',
                    'FAILED',
                    'user_recovery_codes',
                    $userId,
                    (string) $user['username'],
                    $this->actorContext($user, $context),
                    [
                        'action'    => 'REGENERATE_RECOVERY_CODES',
                        'reason'    => 'RECOVERY_CODE_ADMIN_ONLY',
                        'role_code' => (string) ($user['role_code'] ?? ''),
                    ]
                );

                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::forbidden(
                        'VAL-014',
                        'Fitur Kode Pemulihan hanya tersedia untuk peran Admin Master Data.'
                    ),
                ];
            }

            $this->repo->invalidateUnusedRecoveryCodes($userId, $nowStr);

            $plaintextCodes = [];
            $hashes         = [];
            for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
                $plain            = 'JFN-' . strtoupper(bin2hex(random_bytes(2))) . '-' . strtoupper(bin2hex(random_bytes(2)));
                $plaintextCodes[] = $plain;
                $hashes[]         = password_hash($plain, PASSWORD_BCRYPT);
            }
            $this->repo->insertRecoveryCodes($userId, $hashes, $nowStr);

            $this->recordAuthAudit(
                'SECURITY',
                'RECOVERY_CODES_REGENERATED',
                'SUCCESS',
                'user_recovery_codes',
                $userId,
                (string) $user['username'],
                $this->actorContext($user, $context),
                ['count' => count($plaintextCodes)]
            );

            return [
                'ok'             => true,
                'recovery_codes' => $plaintextCodes,
                'count'          => count($plaintextCodes),
            ];
        });

        if (! $txResult['ok']) {
            throw $txResult['exception'];
        }

        unset($txResult['ok']);

        return $txResult;
    }

    /**
     * Checks 24-hour absolute session lifetime. Records LOGOUT (SESSION_EXPIRED_24H) and throws VAL-009 on expiry.
     *
     * @param array<string, mixed>|null $sessionUser
     * @param array<string, mixed>      $context
     */
    public function checkAbsoluteSessionLifetime(int $loginStartedAt, ?array $sessionUser = null, array $context = []): void
    {
        if ($loginStartedAt <= 0) {
            return;
        }

        $nowTs = ($this->clock)();
        if (($nowTs - $loginStartedAt) <= $this->getSessionMaxLifetimeSeconds()) {
            return;
        }

        if ($sessionUser !== null && (int) ($sessionUser['user_id'] ?? 0) > 0) {
            $userId = (int) $sessionUser['user_id'];
            $this->clearActiveSessionIfMatches($userId, (string) ($sessionUser['session_token'] ?? ''));

            $this->recordAuthAudit(
                'AUTH',
                'LOGOUT',
                'SUCCESS',
                'auth_session',
                $userId,
                (string) ($sessionUser['username'] ?? ''),
                [
                    'user_id'    => $userId,
                    'username'   => (string) ($sessionUser['username'] ?? ''),
                    'role_code'  => (string) ($sessionUser['role_code'] ?? ''),
                    'ip_address' => $context['ip_address'] ?? null,
                    'user_agent' => $context['user_agent'] ?? null,
                ],
                ['reason' => 'SESSION_EXPIRED_24H']
            );
        }

        throw DomainValidationException::unauthorized(
            'VAL-009',
            'Sesi masuk Anda telah mencapai batas maksimal 1 hari. Silakan masuk kembali.'
        );
    }

    /**
     * Records an audit entry when a user's session is locked due to inactivity.
     *
     * @param array<string, mixed> $sessionUser
     * @param array<string, mixed> $context
     */
    public function recordScreenLocked(array $sessionUser, array $context = [], string $reason = 'IDLE_LOCK'): void
    {
        $userId = (int) ($sessionUser['user_id'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        $this->recordAuthAudit(
            'AUTH',
            'SCREEN_LOCKED',
            'SUCCESS',
            'auth_session',
            $userId,
            (string) ($sessionUser['username'] ?? ''),
            [
                'user_id'    => $userId,
                'username'   => (string) ($sessionUser['username'] ?? ''),
                'role_code'  => (string) ($sessionUser['role_code'] ?? ''),
                'ip_address' => $context['ip_address'] ?? null,
                'user_agent' => $context['user_agent'] ?? null,
            ],
            [
                'reason'       => $reason,
                'idle_seconds' => $this->getIdleLockSeconds(),
            ]
        );
    }

    /**
     * Verifies the currently authenticated user's 6-digit PIN to unlock a locked screen.
     * Increments failed_login_count and applies locked_until lockout on repeated failures.
     * Never logs raw PINs or hashes.
     *
     * @param array<string, mixed> $context
     *
     * @return array{user: array<string, mixed>, unlocked_at: int}
     */
    public function verifyUnlockPin(
        int $userId,
        string $pin,
        array $context = [],
        int $lockedAt = 0
    ): array {
        $pin = trim($pin);
        if (preg_match('/^\d{6}$/', $pin) !== 1) {
            throw DomainValidationException::unprocessable(
                'VAL-007b',
                'PIN wajib terdiri dari 6 digit angka.'
            );
        }

        $nowTs = ($this->clock)();

        $txResult = $this->repo->transaction(function () use ($userId, $pin, $nowTs, $context, $lockedAt): array {
            $user = $this->repo->findUserByIdForUpdate($userId);
            if ($user === null || ! $this->isUserActive($user)) {
                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unauthorized(
                        'VAL-009',
                        'Akun tidak aktif atau sesi tidak valid. Silakan masuk kembali.'
                    ),
                ];
            }

            $actor = $this->actorContext($user, $context);

            if ($this->isUserLocked($user, $nowTs)) {
                $this->recordAuthAudit(
                    'AUTH',
                    'SCREEN_UNLOCK_FAILED',
                    'FAILED',
                    'auth_session',
                    $userId,
                    (string) $user['username'],
                    $actor,
                    ['reason' => 'ACCOUNT_LOCKED', 'method' => 'OFFLINE_PIN']
                );

                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unauthorized(
                        'VAL-007c',
                        'Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi nanti atau hubungi Admin Master Data.'
                    ),
                ];
            }

            $pinHash = (string) ($user['pin_hash'] ?? '');
            if ($pinHash === '') {
                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unauthorized(
                        'VAL-009',
                        'PIN 6 digit belum diatur pada akun Anda. Silakan keluar dan masuk kembali.'
                    ),
                ];
            }

            if (! password_verify($pin, $pinHash)) {
                $newCount = (int) ($user['failed_login_count'] ?? 0) + 1;
                $update   = ['failed_login_count' => $newCount];
                $isLocked = $newCount >= self::MAX_FAILED_ATTEMPTS;
                if ($isLocked) {
                    $update['locked_until']              = $this->formatTimestamp($nowTs + self::LOCKOUT_SECONDS);
                    $update['active_session_token']      = null;
                    $update['active_session_updated_at'] = null;
                }

                $this->repo->updateUser($userId, $update);

                $this->recordAuthAudit(
                    'AUTH',
                    'SCREEN_UNLOCK_FAILED',
                    'FAILED',
                    'auth_session',
                    $userId,
                    (string) $user['username'],
                    $actor,
                    [
                        'reason'             => 'INVALID_PIN',
                        'method'             => 'OFFLINE_PIN',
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

                $remaining = max(0, self::MAX_FAILED_ATTEMPTS - $newCount);

                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unprocessable(
                        'VAL-007',
                        "PIN salah. Sisa percobaan: {$remaining}."
                    ),
                ];
            }

            $this->repo->updateUser($userId, [
                'failed_login_count' => 0,
                'locked_until'       => null,
            ]);

            $lockedDuration = $lockedAt > 0 ? max(0, $nowTs - $lockedAt) : null;

            $this->recordAuthAudit(
                'AUTH',
                'SCREEN_UNLOCK',
                'SUCCESS',
                'auth_session',
                $userId,
                (string) $user['username'],
                $actor,
                [
                    'method'                  => 'OFFLINE_PIN',
                    'locked_duration_seconds' => $lockedDuration,
                ]
            );

            return [
                'ok'          => true,
                'user'        => $user,
                'unlocked_at' => $nowTs,
            ];
        });

        if (! $txResult['ok']) {
            throw $txResult['exception'];
        }

        unset($txResult['ok']);

        return $txResult;
    }

    /**
     * Allows an authenticated user to change (or set) their own 6-digit PIN after verifying current password.
     *
     * @return array{pin_set_at: string}
     */
    public function changePinBySelf(
        int $userId,
        string $currentPassword,
        string $newPin,
        string $confirmPin,
        string $ip = '',
        string $ua = ''
    ): array {
        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);

        $txResult = $this->repo->transaction(function () use ($userId, $currentPassword, $newPin, $confirmPin, $nowStr, $ip, $ua): array {
            $user = $this->repo->findUserByIdForUpdate($userId);
            if ($user === null || ! $this->isUserActive($user)) {
                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unauthorized(
                        'VAL-009',
                        'Sesi pengguna tidak valid. Silakan masuk kembali.'
                    ),
                ];
            }

            $existingPinHash = (string) ($user['pin_hash'] ?? '');
            if ($existingPinHash !== '' && (preg_match('/^\d{6}$/', $currentPassword) !== 1 || ! password_verify($currentPassword, $existingPinHash))) {
                try {
                    $this->audit->record([
                        'event_category' => 'SECURITY',
                        'domain_code'    => 'SYS',
                        'action'         => 'PIN_UPDATE',
                        'status'         => 'FAILED',
                        'entity_type'    => 'users',
                        'entity_id'      => $userId,
                        'entity_label'   => (string) ($user['username'] ?? 'unknown'),
                        'payload'        => ['reason' => 'INVALID_CURRENT_PIN'],
                        'source'         => 'app',
                        'user_id'        => $userId,
                        'actor_username' => (string) ($user['username'] ?? ''),
                        'role_code'      => (string) ($user['role_code'] ?? ''),
                        'ip_address'     => $ip !== '' ? $ip : null,
                        'user_agent'     => $ua !== '' ? $ua : null,
                    ]);
                } catch (\Throwable $e) {
                    log_message('error', 'Audit log PIN_UPDATE gagal dicatat: {message}', ['message' => $e->getMessage()]);
                }

                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unprocessable(
                        'VAL-006',
                        'PIN saat ini tidak sesuai.'
                    ),
                ];
            }

            if (preg_match('/^\d{6}$/', $newPin) !== 1 || $newPin !== $confirmPin) {
                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unprocessable(
                        'VAL-007b',
                        'PIN baru wajib berupa 6 digit angka dan konfirmasi PIN harus sesuai.'
                    ),
                ];
            }

            if (! empty($user['pin_hash']) && password_verify($newPin, (string) $user['pin_hash'])) {
                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unprocessable(
                        'VAL-007b',
                        'PIN baru tidak boleh sama dengan PIN saat ini.'
                    ),
                ];
            }

            $this->repo->updateUser($userId, [
                'pin_hash'   => password_hash($newPin, PASSWORD_BCRYPT),
                'pin_set_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            try {
                $this->audit->record([
                    'event_category' => 'SECURITY',
                    'domain_code'    => 'SYS',
                    'action'         => 'PIN_UPDATE',
                    'status'         => 'SUCCESS',
                    'entity_type'    => 'users',
                    'entity_id'      => $userId,
                    'entity_label'   => (string) ($user['username'] ?? 'unknown'),
                    'new_values'     => [
                        'pin_updated' => true,
                        'pin_set_at'  => $nowStr,
                    ],
                    'payload'        => ['method' => 'SELF_SERVICE'],
                    'source'         => 'app',
                    'user_id'        => $userId,
                    'actor_username' => (string) ($user['username'] ?? ''),
                    'role_code'      => (string) ($user['role_code'] ?? ''),
                    'ip_address'     => $ip !== '' ? $ip : null,
                    'user_agent'     => $ua !== '' ? $ua : null,
                ]);
            } catch (\Throwable $e) {
                log_message('error', 'Audit log PIN_UPDATE gagal dicatat: {message}', ['message' => $e->getMessage()]);
            }

            return [
                'ok'         => true,
                'pin_set_at' => $nowStr,
            ];
        });

        if (! $txResult['ok']) {
            throw $txResult['exception'];
        }

        unset($txResult['ok']);

        return $txResult;
    }

    /**
     * Updates the authenticated user's own Lock Screen preference (stored in users.auto_logout_enabled
     * to avoid any database schema migration) and records a SECURITY/UPDATE audit entry.
     *
     * @param array<string, mixed> $context
     *
     * @return array{lock_screen_enabled: bool, previous: bool}
     */
    public function updateLockScreenSetting(int $userId, bool $enabled, array $context = []): array
    {
        return $this->repo->transaction(function () use ($userId, $enabled, $context): array {
            $user = $this->repo->findUserByIdForUpdate($userId);
            if ($user === null || ! $this->isUserActive($user)) {
                throw DomainValidationException::unauthorized(
                    'VAL-009',
                    'Sesi pengguna tidak valid. Silakan masuk kembali.'
                );
            }

            $previous = $this->isLockScreenEnabled($user);
            $nowStr   = $this->formatTimestamp(($this->clock)());

            $this->repo->updateUser($userId, [
                'auto_logout_enabled' => $enabled,
                'updated_at'          => $nowStr,
            ]);

            try {
                $this->audit->record([
                    'event_category' => 'SECURITY',
                    'domain_code'    => 'SYS',
                    'action'         => 'UPDATE',
                    'status'         => 'SUCCESS',
                    'entity_type'    => 'users',
                    'entity_id'      => $userId,
                    'entity_label'   => (string) ($user['username'] ?? 'unknown'),
                    'old_values'     => ['lock_screen_enabled' => $previous],
                    'new_values'     => ['lock_screen_enabled' => $enabled],
                    'payload'        => [
                        'setting'           => 'lock_screen_enabled',
                        'idle_lock_seconds' => $this->getIdleLockSeconds(),
                    ],
                    'source'         => 'app',
                    'user_id'        => $userId,
                    'actor_username' => (string) ($user['username'] ?? ''),
                    'role_code'      => (string) ($user['role_code'] ?? ''),
                    'ip_address'     => $context['ip_address'] ?? null,
                    'user_agent'     => $context['user_agent'] ?? null,
                ]);
            } catch (\Throwable $e) {
                log_message('error', 'Audit log lock_screen_enabled gagal dicatat: {message}', ['message' => $e->getMessage()]);
            }

            return [
                'lock_screen_enabled' => $enabled,
                'previous'            => $previous,
            ];
        });
    }

    /**
     * @param array<string, mixed> $user
     */
    public function isLockScreenEnabled(array $user): bool
    {
        if (! array_key_exists('auto_logout_enabled', $user) || $user['auto_logout_enabled'] === null) {
            return true;
        }

        return in_array($user['auto_logout_enabled'], [true, 1, '1', 't', 'true'], true);
    }

    /**
     * Validates that the session token held by the client matches the single active session stored for the user.
     *
     * @return array{valid: bool, reason: string|null}
     */
    public function validateActiveSession(int $userId, ?string $sessionToken): array
    {
        if ($userId <= 0 || $sessionToken === null || trim($sessionToken) === '') {
            return ['valid' => false, 'reason' => 'MISSING_SESSION_TOKEN'];
        }

        $user = $this->repo->findUserById($userId);
        if ($user === null || ! $this->isUserActive($user)) {
            return ['valid' => false, 'reason' => 'ACCOUNT_INACTIVE'];
        }

        $storedHash = (string) ($user['active_session_token'] ?? '');
        if ($storedHash === '') {
            return ['valid' => false, 'reason' => 'SESSION_REVOKED'];
        }

        if (! hash_equals($storedHash, hash('sha256', $sessionToken))) {
            return ['valid' => false, 'reason' => 'CONCURRENT_LOGIN'];
        }

        return ['valid' => true, 'reason' => null];
    }

    /**
     * @param array<string, mixed> $sessionUser
     * @param array<string, mixed> $context
     */
    public function recordSessionInvalidated(array $sessionUser, string $reason, array $context = []): void
    {
        $userId = (int) ($sessionUser['user_id'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        $this->recordAuthAudit(
            'AUTH',
            'LOGOUT',
            'SUCCESS',
            'auth_session',
            $userId,
            (string) ($sessionUser['username'] ?? ''),
            [
                'user_id'    => $userId,
                'username'   => (string) ($sessionUser['username'] ?? ''),
                'role_code'  => (string) ($sessionUser['role_code'] ?? ''),
                'ip_address' => $context['ip_address'] ?? null,
                'user_agent' => $context['user_agent'] ?? null,
            ],
            ['reason' => $reason]
        );
    }

    /**
     * @param array<string, mixed>|null $sessionUser
     * @param array<string, mixed>      $context
     */
    public function logout(?array $sessionUser, ?string $rememberCookie = null, array $context = [], string $reason = 'USER_LOGOUT'): void
    {
        $nowStr = $this->formatTimestamp(($this->clock)());

        if (is_string($rememberCookie) && $rememberCookie !== '') {
            $parsed = $this->parseToken($rememberCookie);
            if ($parsed !== null) {
                $row = $this->repo->findValidAuthToken($parsed['id'], 'remember', $nowStr);
                if ($row !== null && hash_equals((string) $row['token_hash'], hash('sha256', $parsed['secret']))) {
                    $this->repo->revokeAuthToken((int) $row['id'], $nowStr);
                }
            }
        }

        $userId = (int) ($sessionUser['user_id'] ?? 0);
        if ($userId > 0) {
            $this->clearActiveSessionIfMatches($userId, (string) ($sessionUser['session_token'] ?? ''));
            $this->repo->revokeUserAuthTokens($userId, 'remember', $nowStr);
            $this->recordAuthAudit(
                'AUTH',
                'LOGOUT',
                'SUCCESS',
                'auth_session',
                $userId,
                (string) ($sessionUser['username'] ?? ''),
                [
                    'user_id'    => $userId,
                    'username'   => (string) ($sessionUser['username'] ?? ''),
                    'role_code'  => (string) ($sessionUser['role_code'] ?? ''),
                    'ip_address' => $context['ip_address'] ?? null,
                    'user_agent' => $context['user_agent'] ?? null,
                ],
                ['reason' => $reason]
            );
        }
    }

    /**
     * Resolves a valid remember-me cookie WITHOUT bypassing MFA.
     */
    public function resolveRememberedUser(?string $rememberCookie): ?array
    {
        if (! is_string($rememberCookie) || $rememberCookie === '') {
            return null;
        }

        $parsed = $this->parseToken($rememberCookie);
        if ($parsed === null) {
            return null;
        }

        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);
        $row    = $this->repo->findValidAuthToken($parsed['id'], 'remember', $nowStr);
        if ($row === null || ! hash_equals((string) $row['token_hash'], hash('sha256', $parsed['secret']))) {
            return null;
        }

        $user = $this->repo->findUserById((int) $row['user_id']);
        if ($user === null || ! $this->isUserActive($user) || $this->isUserLocked($user, $nowTs)) {
            $this->repo->revokeAuthToken((int) $row['id'], $nowStr);

            return null;
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $user
     *
     * @return array<string, mixed>
     */
    public function createPendingSessionForRememberedUser(array $user): array
    {
        $nowTs = ($this->clock)();
        $stage = $this->needsFirstLoginPinSetup($user) ? self::STAGE_SETUP_PIN : self::STAGE_MFA_VERIFY;

        return $this->buildPendingSession((int) $user['id'], $stage, true, $nowTs);
    }

    /**
     * @param array<string, mixed> $sessionData
     */
    public function assertPendingStage(array $sessionData, string $expectedStage): int
    {
        $userId    = (int) ($sessionData['auth_pending_user_id'] ?? 0);
        $stage     = (string) ($sessionData['auth_pending_stage'] ?? '');
        $expiresAt = (int) ($sessionData['auth_pending_expires_at'] ?? 0);
        $nowTs     = ($this->clock)();

        if ($userId <= 0 || $stage !== $expectedStage || $expiresAt <= $nowTs) {
            throw DomainValidationException::unauthorized(
                'VAL-009',
                'Sesi verifikasi berakhir. Silakan masuk kembali.'
            );
        }

        return $userId;
    }

    public function getPendingUser(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $user = $this->repo->findUserById($userId);

        return ($user !== null && $this->isUserActive($user)) ? $user : null;
    }

    public function sanitizeRedirectPath(?string $target): ?string
    {
        return SafeRedirect::validate($target);
    }

    public function domainForRole(string $roleCode): string
    {
        return match ($roleCode) {
            'sales', 'manager_sales' => 'D1',
            'warehouse' => 'D2',
            'ppic_manager', 'production' => 'D3',
            'qc_inspector', 'logistics' => 'D4',
            default => 'SYS',
        };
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
     * @param array<string, mixed> $user
     */
    public function needsFirstLoginPinSetup(array $user): bool
    {
        $mfaEnabled = in_array($user['mfa_enabled'] ?? false, [true, 1, '1', 't', 'true'], true);
        $hasPin     = ! empty($user['pin_hash']);
        $hasTotp    = ! empty($user['totp_secret_encrypted']) && ! empty($user['totp_enabled_at']);

        return ! $mfaEnabled
            || empty($user['first_login_completed_at'])
            || (! $hasPin && ! $hasTotp);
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
    private function isUserLocked(array $user, int $nowTs): bool
    {
        if (empty($user['locked_until'])) {
            return false;
        }

        $lockedTs = strtotime((string) $user['locked_until']);

        return $lockedTs !== false && $lockedTs > $nowTs;
    }

    private function isStrongPassword(string $password): bool
    {
        return mb_strlen($password) >= 8
            && preg_match('/[A-Za-z]/', $password) === 1
            && preg_match('/\d/', $password) === 1;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPendingSession(int $userId, string $stage, bool $remember, int $nowTs): array
    {
        return [
            'is_logged_in'            => false,
            'mfa_verified'            => false,
            'auth_pending_user_id'    => $userId,
            'auth_pending_stage'      => $stage,
            'auth_pending_remember'   => $remember,
            'auth_pending_expires_at' => $nowTs + self::PENDING_TTL_SECONDS,
        ];
    }

    /**
     * Issues a new single-active-session token, overwrites any previous active session hash on users,
     * and returns the full PHP session payload containing the raw client token.
     *
     * @param array<string, mixed> $user
     *
     * @return array<string, mixed>
     */
    private function issueActiveSession(int $userId, array $user, int $nowTs, string $nowStr): array
    {
        $rawToken  = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $this->repo->updateUser($userId, [
            'active_session_token'      => $tokenHash,
            'active_session_updated_at' => $nowStr,
        ]);

        $user['active_session_token']      = $tokenHash;
        $user['active_session_updated_at'] = $nowStr;

        return $this->buildFullSessionData($user, $nowTs, $rawToken);
    }

    private function clearActiveSessionIfMatches(int $userId, string $sessionToken): void
    {
        $currentUser = $this->repo->findUserById($userId);
        if ($currentUser === null) {
            return;
        }

        $storedHash = (string) ($currentUser['active_session_token'] ?? '');
        if ($storedHash === '') {
            return;
        }

        if ($sessionToken === '' || hash_equals($storedHash, hash('sha256', $sessionToken))) {
            $this->repo->updateUser($userId, [
                'active_session_token'      => null,
                'active_session_updated_at' => null,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $user
     *
     * @return array<string, mixed>
     */
    private function buildFullSessionData(array $user, int $nowTs, ?string $sessionToken = null): array
    {
        $roleId   = (int) ($user['role_id'] ?? 0);
        $roleCode = (string) ($user['role_code'] ?? '');

        return [
            'user_id'       => (int) $user['id'],
            'full_name'     => (string) ($user['full_name'] ?? ''),
            'username'      => (string) ($user['username'] ?? ''),
            'email'         => (string) ($user['email'] ?? ''),
            'role_id'       => $roleId,
            'role_code'     => $roleCode,
            'role_name'     => (string) ($user['role_name'] ?? ''),
            'domain_code'   => $this->domainForRole($roleCode),
            'permissions'   => $this->repo->getPermissionsForRole($roleId),
            'is_logged_in'        => true,
            'mfa_verified'        => true,
            'login_started_at'    => $nowTs,
            'last_activity'       => $nowTs,
            'session_expires_at'  => $nowTs + $this->getSessionSlidingExpirationSeconds(),
            'lock_screen_enabled' => $this->isLockScreenEnabled($user),
            'screen_locked'       => false,
            'session_token'       => $sessionToken,
        ];
    }

    private function issueToken(int $userId, string $type, int $ttlSeconds, int $nowTs, string $nowStr): string
    {
        $secret  = bin2hex(random_bytes(32));
        $expires = $this->formatTimestamp($nowTs + $ttlSeconds);
        $tokenId = $this->repo->insertAuthToken($userId, $type, hash('sha256', $secret), $expires, $nowStr);

        return $tokenId . '.' . $secret;
    }

    /**
     * @return array{id: int, secret: string}|null
     */
    private function parseToken(string $rawToken): ?array
    {
        if (preg_match('/^(\d+)\.([a-f0-9]{64})$/', trim($rawToken), $matches) !== 1) {
            return null;
        }

        return [
            'id'     => (int) $matches[1],
            'secret' => $matches[2],
        ];
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function actorContext(array $user, array $context): array
    {
        return [
            'user_id'    => (int) $user['id'],
            'username'   => (string) ($user['username'] ?? ''),
            'role_code'  => (string) ($user['role_code'] ?? ''),
            'ip_address' => $context['ip_address'] ?? null,
            'user_agent' => $context['user_agent'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $payload
     */
    private function recordAuthAudit(
        string $category,
        string $action,
        string $status,
        string $entityType,
        ?int $entityId,
        string $entityLabel,
        array $actor,
        array $payload = []
    ): void {
        try {
            $userId   = isset($actor['user_id']) && (int) $actor['user_id'] > 0 ? (int) $actor['user_id'] : null;
            $roleCode = isset($actor['role_code']) && trim((string) $actor['role_code']) !== '' ? (string) $actor['role_code'] : null;

            $this->audit->record([
                'event_category' => $category,
                'domain_code'    => 'SYS',
                'action'         => $action,
                'status'         => $status,
                'entity_type'    => $entityType,
                'entity_id'      => $entityId,
                'entity_label'   => $entityLabel !== '' ? $entityLabel : 'unknown',
                'payload'        => $payload,
                'source'         => 'app',
                'user_id'        => $userId,
                'actor_username' => $actor['username'] ?? null,
                'role_code'      => $roleCode,
                'ip_address'     => $actor['ip_address'] ?? null,
                'user_agent'     => $actor['user_agent'] ?? null,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Audit log auth gagal dicatat: {message}', ['message' => $e->getMessage()]);
        }
    }

    private function formatTimestamp(int $timestamp): string
    {
        return \App\Libraries\AppClock::dbFromTimestampWib($timestamp);
    }
}
