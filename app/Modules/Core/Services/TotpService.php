<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use CodeIgniter\Encryption\EncrypterInterface;
use Config\Encryption;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\UserMfaRepositoryInterface;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;

class TotpService
{
    public const ISSUER                            = 'PT Jatim Food Nusantara';
    public const PERIOD                            = 30;
    public const DIGITS                            = 6;
    public const MAX_VALID_PAST_STEPS              = 1;
    public const MAX_VERIFICATION_WINDOW_SECONDS   = 60;
    public const ENROLLMENT_CONFIRM_WINDOW_SECONDS = 60;
    public const MAX_FAILED_ATTEMPTS               = 5;
    public const LOCKOUT_SECONDS                   = 900;
    public const SESSION_PENDING_SECRET            = 'totp_pending_secret';
    public const SESSION_PENDING_USER_ID           = 'totp_pending_user_id';
    public const SESSION_PENDING_EXPIRES_AT        = 'totp_pending_expires_at';

    private UserMfaRepositoryInterface $repo;
    private AuditLogServiceInterface $audit;
    /** @var callable(): int */
    private $clock;
    private ?EncrypterInterface $encrypter;
    /** @var callable(string): mixed */
    private $sessionGet;
    /** @var callable(string, mixed): void */
    private $sessionSet;
    /** @var callable(list<string>): void */
    private $sessionRemove;

    /**
     * @param (callable(): int)|null             $clock
     * @param (callable(string): mixed)|null     $sessionGet
     * @param (callable(string, mixed): void)|null $sessionSet
     * @param (callable(list<string>): void)|null  $sessionRemove
     */
    public function __construct(
        ?UserMfaRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $audit = null,
        ?callable $clock = null,
        ?EncrypterInterface $encrypter = null,
        ?callable $sessionGet = null,
        ?callable $sessionSet = null,
        ?callable $sessionRemove = null
    ) {
        $this->repo      = $repo ?? Services::userMfaRepository();
        $this->audit     = $audit ?? Services::auditLog();
        $this->clock     = $clock ?? static fn (): int => time();
        $this->encrypter = $encrypter;

        $this->sessionGet = $sessionGet ?? static function (string $key): mixed {
            return Services::session()->get($key);
        };
        $this->sessionSet = $sessionSet ?? static function (string $key, mixed $val): void {
            Services::session()->set($key, $val);
        };
        $this->sessionRemove = $sessionRemove ?? static function (array $keys): void {
            Services::session()->remove($keys);
        };
    }

    /**
     * Returns server-synchronized TOTP timing metadata for countdown UI.
     *
     * @return array{
     *     server_now_unix: int,
     *     totp_period_seconds: int,
     *     totp_period_remaining_seconds: int,
     *     totp_max_window_seconds: int
     * }
     */
    public function getTimingMeta(): array
    {
        $nowTs     = ($this->clock)();
        $remaining = self::PERIOD - ($nowTs % self::PERIOD);

        return [
            'server_now_unix'               => $nowTs,
            'totp_period_seconds'           => self::PERIOD,
            'totp_period_remaining_seconds' => $remaining,
            'totp_max_window_seconds'       => self::MAX_VERIFICATION_WINDOW_SECONDS,
        ];
    }

    /**
     * Generates a fresh 160-bit Base32 secret in session without activating TOTP in DB.
     *
     * @return array{
     *     otpauth_uri: string,
     *     secret_formatted: string,
     *     qr_svg: string,
     *     server_now_unix: int,
     *     totp_period_seconds: int,
     *     totp_period_remaining_seconds: int,
     *     totp_max_window_seconds: int,
     *     enrollment_expires_at_unix: int,
     *     enrollment_expires_at: string,
     *     enrollment_remaining_seconds: int
     * }
     */
    public function beginEnrollment(int $userId): array
    {
        $this->resolveEncrypter();

        $user = $this->repo->findUserById($userId);
        if ($user === null || ! $this->isUserActive($user)) {
            throw DomainValidationException::unauthorized(
                'VAL-009',
                'Sesi pengguna tidak valid. Silakan login kembali.'
            );
        }

        $nowTs       = ($this->clock)();
        $expiresAtTs = $nowTs + self::ENROLLMENT_CONFIRM_WINDOW_SECONDS;
        $plainSecret = $this->generateBase32Secret();

        ($this->sessionSet)(self::SESSION_PENDING_SECRET, $plainSecret);
        ($this->sessionSet)(self::SESSION_PENDING_USER_ID, $userId);
        ($this->sessionSet)(self::SESSION_PENDING_EXPIRES_AT, $expiresAtTs);

        return array_merge(
            $this->buildEnrollmentPayload($plainSecret, (string) $user['username']),
            $this->getTimingMeta(),
            [
                'enrollment_expires_at_unix'   => $expiresAtTs,
                'enrollment_expires_at'        => \App\Libraries\AppClock::fromTimestampWib($expiresAtTs)->format(\DateTimeInterface::ATOM),
                'enrollment_remaining_seconds' => max(0, $expiresAtTs - $nowTs),
            ]
        );
    }

    /**
     * Returns the current pending enrollment QR/secret for the user if present in session.
     *
     * @return array{
     *     otpauth_uri: string,
     *     secret_formatted: string,
     *     qr_svg: string,
     *     server_now_unix: int,
     *     totp_period_seconds: int,
     *     totp_period_remaining_seconds: int,
     *     totp_max_window_seconds: int,
     *     enrollment_expires_at_unix: int,
     *     enrollment_expires_at: string,
     *     enrollment_remaining_seconds: int
     * }|null
     */
    public function getPendingEnrollment(int $userId): ?array
    {
        $pendingSecret = ($this->sessionGet)(self::SESSION_PENDING_SECRET);
        $pendingUserId = (int) (($this->sessionGet)(self::SESSION_PENDING_USER_ID) ?? 0);
        $expiresAtRaw  = ($this->sessionGet)(self::SESSION_PENDING_EXPIRES_AT);

        if (! is_string($pendingSecret) || $pendingSecret === '' || $pendingUserId !== $userId) {
            return null;
        }

        $nowTs = ($this->clock)();
        if ($expiresAtRaw !== null && $nowTs > (int) $expiresAtRaw) {
            $this->cancelEnrollment();

            return null;
        }

        $user = $this->repo->findUserById($userId);
        if ($user === null || ! $this->isUserActive($user)) {
            return null;
        }

        $expiresAtTs = $expiresAtRaw !== null ? (int) $expiresAtRaw : ($nowTs + self::ENROLLMENT_CONFIRM_WINDOW_SECONDS);

        return array_merge(
            $this->buildEnrollmentPayload($pendingSecret, (string) $user['username']),
            $this->getTimingMeta(),
            [
                'enrollment_expires_at_unix'   => $expiresAtTs,
                'enrollment_expires_at'        => \App\Libraries\AppClock::fromTimestampWib($expiresAtTs)->format(\DateTimeInterface::ATOM),
                'enrollment_remaining_seconds' => max(0, $expiresAtTs - $nowTs),
            ]
        );
    }

    public function cancelEnrollment(): void
    {
        ($this->sessionRemove)([
            self::SESSION_PENDING_SECRET,
            self::SESSION_PENDING_USER_ID,
            self::SESSION_PENDING_EXPIRES_AT,
        ]);
    }

    /**
     * Verifies the first 6-digit TOTP code and atomically activates TOTP in DB.
     *
     * @return array{user: array<string, mixed>, totp_enabled_at: string, timestep: int}
     */
    public function confirmEnrollment(
        int $userId,
        string $code,
        string $ipAddress = '',
        string $userAgent = ''
    ): array {
        $pendingSecret = ($this->sessionGet)(self::SESSION_PENDING_SECRET);
        $pendingUserId = (int) (($this->sessionGet)(self::SESSION_PENDING_USER_ID) ?? 0);
        $expiresAtRaw  = ($this->sessionGet)(self::SESSION_PENDING_EXPIRES_AT);

        if (! is_string($pendingSecret) || $pendingSecret === '' || $pendingUserId !== $userId) {
            throw DomainValidationException::unprocessable(
                'VAL-007',
                'Sesi aktivasi Authenticator belum dimulai atau sudah kedaluwarsa. Silakan mulai ulang.'
            );
        }

        $nowTs = ($this->clock)();
        if ($expiresAtRaw !== null && $nowTs > (int) $expiresAtRaw) {
            $this->cancelEnrollment();

            throw DomainValidationException::unprocessable(
                'VAL-007',
                'Batas waktu konfirmasi aktivasi Authenticator (60 detik) telah habis. Silakan mulai ulang aktivasi QR.'
            );
        }

        $code = trim($code);
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            throw DomainValidationException::unprocessable(
                'VAL-007',
                'Kode Authenticator harus berupa 6 digit angka.'
            );
        }

        $nowStr          = $this->formatTimestamp($nowTs);
        $matchedTimestep = $this->matchTimestep($pendingSecret, $code, $nowTs);

        if ($matchedTimestep === null) {
            throw DomainValidationException::unprocessable(
                'VAL-007',
                'Kode Authenticator 6 digit tidak valid atau sudah kedaluwarsa. Pastikan waktu perangkat Anda sinkron.'
            );
        }

        $encryptedSecret = $this->encryptSecret($pendingSecret);

        $result = $this->repo->transaction(function () use (
            $userId,
            $encryptedSecret,
            $matchedTimestep,
            $nowStr,
            $ipAddress,
            $userAgent
        ): array {
            $user = $this->repo->findUserByIdForUpdate($userId);
            if ($user === null || ! $this->isUserActive($user)) {
                throw DomainValidationException::unauthorized(
                    'VAL-009',
                    'Sesi pengguna tidak valid. Silakan login kembali.'
                );
            }

            $update = [
                'totp_secret_encrypted'   => $encryptedSecret,
                'totp_enabled_at'         => $nowStr,
                'totp_last_used_timestep' => $matchedTimestep,
                'mfa_enabled'             => true,
            ];
            if (empty($user['first_login_completed_at'])) {
                $update['first_login_completed_at'] = $nowStr;
            }

            $this->repo->updateUserMfa($userId, $update);
            $freshUser = $this->repo->findUserById($userId) ?? array_merge($user, $update);

            $this->recordAudit(
                'AUTH',
                'TOTP_SETUP',
                'SUCCESS',
                'users',
                $userId,
                (string) $freshUser['username'],
                $freshUser,
                $ipAddress,
                $userAgent,
                ['method' => 'TOTP', 'timestep' => $matchedTimestep]
            );

            return [
                'user'            => $freshUser,
                'totp_enabled_at' => $nowStr,
                'timestep'        => $matchedTimestep,
            ];
        });

        $this->cancelEnrollment();

        return $result;
    }

    /**
     * Verifies a 6-digit TOTP code during login with strict anti-replay & lockout protection.
     *
     * @return array{user: array<string, mixed>, method: string, timestep: int, verified_at: string}
     */
    public function verifyLoginTotp(
        int $userId,
        string $code,
        string $ipAddress = '',
        string $userAgent = ''
    ): array {
        $code   = trim($code);
        $nowTs  = ($this->clock)();
        $nowStr = $this->formatTimestamp($nowTs);

        $txResult = $this->repo->transaction(function () use (
            $userId,
            $code,
            $nowTs,
            $nowStr,
            $ipAddress,
            $userAgent
        ): array {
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
                    (string) $user['username'],
                    $user,
                    $ipAddress,
                    $userAgent,
                    ['reason' => 'ACCOUNT_LOCKED', 'method' => 'TOTP']
                );

                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unauthorized(
                        'VAL-007c',
                        'Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi nanti atau hubungi Admin Master Data.'
                    ),
                ];
            }

            if (empty($user['totp_enabled_at']) || empty($user['totp_secret_encrypted'])) {
                return [
                    'ok'        => false,
                    'exception' => DomainValidationException::unprocessable(
                        'VAL-007',
                        'Authenticator (TOTP) belum diaktifkan pada akun ini.'
                    ),
                ];
            }

            $plainSecret     = $this->decryptSecret((string) $user['totp_secret_encrypted']);
            $matchedTimestep = preg_match('/^\d{6}$/', $code) === 1
                ? $this->matchTimestep($plainSecret, $code, $nowTs)
                : null;

            $lastUsed = $user['totp_last_used_timestep'] !== null
                ? (int) $user['totp_last_used_timestep']
                : null;

            $isReplay = $matchedTimestep !== null && $lastUsed !== null && $matchedTimestep <= $lastUsed;
            $isValid  = $matchedTimestep !== null && ! $isReplay;

            if (! $isValid) {
                $newCount = (int) ($user['failed_login_count'] ?? 0) + 1;
                $update   = ['failed_login_count' => $newCount];
                $isLocked = $newCount >= self::MAX_FAILED_ATTEMPTS;
                if ($isLocked) {
                    $update['locked_until'] = $this->formatTimestamp($nowTs + self::LOCKOUT_SECONDS);
                }

                $this->repo->updateUserMfa($userId, $update);

                $this->recordAudit(
                    'AUTH',
                    'TOTP_FAILED',
                    'FAILED',
                    'auth_session',
                    $userId,
                    (string) $user['username'],
                    $user,
                    $ipAddress,
                    $userAgent,
                    [
                        'method'             => 'TOTP',
                        'reason'             => $isReplay ? 'REPLAY' : 'INVALID_CODE',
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

            $this->repo->updateUserMfa($userId, [
                'totp_last_used_timestep' => $matchedTimestep,
                'failed_login_count'      => 0,
                'locked_until'            => null,
                'last_login_at'           => $nowStr,
            ]);

            $freshUser = $this->repo->findUserById($userId) ?? $user;

            $this->recordAudit(
                'AUTH',
                'LOGIN_SUCCESS',
                'SUCCESS',
                'auth_session',
                $userId,
                (string) $freshUser['username'],
                $freshUser,
                $ipAddress,
                $userAgent,
                ['method' => 'TOTP', 'timestep' => $matchedTimestep]
            );

            return [
                'ok'          => true,
                'user'        => $freshUser,
                'method'      => 'TOTP',
                'timestep'    => $matchedTimestep,
                'verified_at' => $nowStr,
            ];
        });

        if (! $txResult['ok']) {
            throw $txResult['exception'];
        }

        unset($txResult['ok']);

        return $txResult;
    }

    /**
     * Allows a logged-in user to disable their own TOTP after verifying current password,
     * provided they already have a 6-digit PIN configured (to satisfy chk_users_mfa_after_first_login).
     */
    public function disableTotpBySelf(
        int $userId,
        string $currentPassword,
        string $ipAddress = '',
        string $userAgent = ''
    ): void {
        if ($currentPassword === '') {
            throw DomainValidationException::unprocessable(
                'VAL-006',
                'Kata sandi saat ini wajib diisi untuk menonaktifkan Authenticator.'
            );
        }

        $this->repo->transaction(function () use ($userId, $currentPassword, $ipAddress, $userAgent): void {
            $user = $this->repo->findUserByIdForUpdate($userId);
            if ($user === null || ! $this->isUserActive($user)) {
                throw DomainValidationException::unauthorized(
                    'VAL-009',
                    'Sesi pengguna tidak valid. Silakan login kembali.'
                );
            }

            if (! password_verify($currentPassword, (string) ($user['password_hash'] ?? ''))) {
                throw DomainValidationException::unprocessable(
                    'VAL-006',
                    'Kata sandi saat ini tidak sesuai.'
                );
            }

            if (empty($user['totp_enabled_at'])) {
                throw DomainValidationException::unprocessable(
                    'VAL-007',
                    'Authenticator (TOTP) saat ini tidak aktif.'
                );
            }

            if (empty($user['pin_hash'])) {
                throw DomainValidationException::unprocessable(
                    'VAL-007',
                    'Atur PIN 6 digit terlebih dahulu sebelum menonaktifkan Authenticator agar akun tetap terlindungi MFA.'
                );
            }

            $this->repo->updateUserMfa($userId, [
                'totp_secret_encrypted'   => null,
                'totp_enabled_at'         => null,
                'totp_last_used_timestep' => null,
            ]);

            $this->recordAudit(
                'SECURITY',
                'TOTP_DISABLED',
                'SUCCESS',
                'users',
                $userId,
                (string) $user['username'],
                $user,
                $ipAddress,
                $userAgent,
                ['method' => 'TOTP', 'disabled_by' => 'self']
            );
        });

        $this->cancelEnrollment();
    }

    /**
     * Allows Admin Master Data to reset TOTP for a target user, keeping chk_users_mfa_after_first_login valid.
     */
    public function resetTotpByAdmin(
        int $targetUserId,
        int $adminUserId,
        string $ipAddress = '',
        string $userAgent = ''
    ): void {
        $this->repo->transaction(function () use ($targetUserId, $adminUserId, $ipAddress, $userAgent): void {
            $admin = $this->repo->findUserById($adminUserId);
            if ($admin === null || ! $this->isUserActive($admin) || (string) ($admin['role_code'] ?? '') !== 'admin_master') {
                throw DomainValidationException::forbidden(
                    'VAL-014',
                    'Anda tidak memiliki hak akses untuk aksi ini.'
                );
            }

            $target = $this->repo->findUserByIdForUpdate($targetUserId);
            if ($target === null) {
                throw DomainValidationException::notFound(
                    'VAL-004',
                    'Data pengguna tidak ditemukan.'
                );
            }

            $hasPin = ! empty($target['pin_hash']);
            $update = [
                'totp_secret_encrypted'   => null,
                'totp_enabled_at'         => null,
                'totp_last_used_timestep' => null,
            ];

            if (! $hasPin) {
                $update['mfa_enabled']              = false;
                $update['first_login_completed_at'] = null;
            }

            $this->repo->updateUserMfa($targetUserId, $update);

            $this->recordAudit(
                'SECURITY',
                'TOTP_DISABLED',
                'SUCCESS',
                'users',
                $targetUserId,
                (string) $target['username'],
                $admin,
                $ipAddress,
                $userAgent,
                [
                    'method'                  => 'TOTP',
                    'reset_by_admin_id'       => $adminUserId,
                    'mfa_reset_to_onboarding' => ! $hasPin,
                ]
            );
        });
    }

    public function computeTotpAtTimestep(string $base32Secret, int $timestep): string
    {
        $totp = TOTP::createFromSecret($base32Secret);
        $totp->setPeriod(self::PERIOD);
        $totp->setDigits(self::DIGITS);
        $totp->setDigest('sha1');

        return $totp->at($timestep * self::PERIOD);
    }

    /**
     * @return array{otpauth_uri: string, secret_formatted: string, qr_svg: string}
     */
    private function buildEnrollmentPayload(string $plainSecret, string $username): array
    {
        $label = rawurlencode(self::ISSUER) . ':' . rawurlencode($username);
        $uri   = sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            $label,
            rawurlencode($plainSecret),
            rawurlencode(self::ISSUER),
            self::DIGITS,
            self::PERIOD
        );

        $renderer = new ImageRenderer(
            new RendererStyle(220, 2),
            new SvgImageBackEnd()
        );
        $writer = new Writer($renderer);
        $svg    = $writer->writeString($uri);
        $svg    = preg_replace('/^<\?xml[^>]*\?>\s*/i', '', trim($svg)) ?? $svg;

        return [
            'otpauth_uri'      => $uri,
            'secret_formatted' => trim(chunk_split($plainSecret, 4, ' ')),
            'qr_svg'           => $svg,
        ];
    }

    private function generateBase32Secret(): string
    {
        return strtoupper(Base32::encodeUpperUnpadded(random_bytes(20)));
    }

    private function matchTimestep(string $base32Secret, string $code, int $nowTs): ?int
    {
        // Strict RFC 6238 Unix epoch (no WIB offset shift), max 60 seconds window:
        // only accept currentTimestep (0) and previous timestep (-1).
        $currentStep = (int) floor($nowTs / self::PERIOD);
        for ($offset = 0; $offset >= -self::MAX_VALID_PAST_STEPS; $offset--) {
            $candidateStep = $currentStep + $offset;
            if ($candidateStep < 0) {
                continue;
            }
            $expected = $this->computeTotpAtTimestep($base32Secret, $candidateStep);
            if (hash_equals($expected, $code)) {
                return $candidateStep;
            }
        }

        return null;
    }

    private function encryptSecret(string $plainBase32): string
    {
        $encrypter = $this->resolveEncrypter();
        try {
            return base64_encode($encrypter->encrypt($plainBase32));
        } catch (\Throwable) {
            throw new DomainValidationException(
                'VAL-004',
                'Layanan keamanan Authenticator belum dikonfigurasi atau gagal memproses kunci keamanan. Hubungi Admin Master Data.',
                500
            );
        }
    }

    private function decryptSecret(string $cipherBase64): string
    {
        $encrypter = $this->resolveEncrypter();
        $raw       = base64_decode($cipherBase64, true);
        if ($raw === false || $raw === '') {
            throw new DomainValidationException(
                'VAL-004',
                'Gagal memverifikasi konfigurasi Authenticator. Hubungi Admin Master Data.',
                500
            );
        }

        try {
            $plain = $encrypter->decrypt($raw);
            if (! is_string($plain) || $plain === '') {
                throw new \RuntimeException('Empty decrypted secret');
            }

            return $plain;
        } catch (\Throwable) {
            throw new DomainValidationException(
                'VAL-004',
                'Gagal memverifikasi konfigurasi Authenticator. Hubungi Admin Master Data.',
                500
            );
        }
    }

    private function resolveEncrypter(): EncrypterInterface
    {
        if ($this->encrypter !== null) {
            return $this->encrypter;
        }

        $encConfig = clone config(Encryption::class);
        $key       = trim((string) (($encConfig->key ?? '') !== '' ? $encConfig->key : env('encryption.key', '')));
        if ($key === '') {
            throw new DomainValidationException(
                'VAL-004',
                'Kunci enkripsi sistem belum dikonfigurasi. Hubungi Admin Master Data.',
                500
            );
        }
        if ($encConfig->key === '') {
            $encConfig->key = $key;
        }

        try {
            $this->encrypter = Services::encrypter($encConfig, false);

            return $this->encrypter;
        } catch (\Throwable) {
            throw new DomainValidationException(
                'VAL-004',
                'Layanan enkripsi sistem belum siap. Hubungi Admin Master Data.',
                500
            );
        }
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

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $payload
     */
    private function recordAudit(
        string $category,
        string $action,
        string $status,
        string $entityType,
        int $entityId,
        string $entityLabel,
        array $actor,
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
                'entity_label'   => $entityLabel !== '' ? $entityLabel : 'unknown',
                'payload'        => $payload,
                'source'         => 'app',
                'user_id'        => (int) ($actor['id'] ?? 0) ?: null,
                'actor_username' => (string) ($actor['username'] ?? ''),
                'role_code'      => (string) ($actor['role_code'] ?? ''),
                'ip_address'     => $ipAddress !== '' ? $ipAddress : null,
                'user_agent'     => $userAgent !== '' ? $userAgent : null,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Audit log TOTP gagal dicatat: {message}', ['message' => $e->getMessage()]);
        }
    }

    private function formatTimestamp(int $timestamp): string
    {
        return \App\Libraries\AppClock::dbFromTimestampWib($timestamp);
    }
}
