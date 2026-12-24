<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\RoleDashboardService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Services\AuthService;

class Auth extends BaseController
{
    private AuthService $auth;
    private RoleDashboardService $dashboards;

    public function __construct(?AuthService $auth = null, ?RoleDashboardService $dashboards = null)
    {
        $this->auth       = $auth ?? Services::authService();
        $this->dashboards = $dashboards ?? new RoleDashboardService();
    }

    public function login()
    {
        if ($this->isFullyLoggedIn()) {
            $session = session();
            if ($session->get('screen_locked') === true) {
                return redirect()->to(site_url('auth/lock-screen'));
            }
            if ($session->get('lock_screen_enabled') !== false && $this->auth->isIdleLockExceeded((int) ($session->get('last_activity') ?? 0))) {
                $this->activateScreenLock($session);

                return redirect()->to(site_url('auth/lock-screen'));
            }

            return redirect()->to($this->dashboards->urlForRole((string) $session->get('role_code')));
        }

        if ($this->hasValidPendingStage()) {
            return $this->redirectToPendingStage();
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->attemptLogin();
        }

        $oldIdentity     = (string) (session()->getFlashdata('old_identity') ?? '');
        $rememberChecked = false;
        $expireRemember  = false;

        $rememberCookie = $this->request->getCookie('jfn_remember');
        if ($oldIdentity === '' && is_string($rememberCookie) && $rememberCookie !== '') {
            $rememberedUser = $this->auth->resolveRememberedUser($rememberCookie);
            if ($rememberedUser !== null) {
                $oldIdentity     = (string) ($rememberedUser['username'] ?? '');
                $rememberChecked = true;
            } else {
                $expireRemember = true;
            }
        }

        $redirectTarget = $this->auth->sanitizeRedirectPath($this->request->getGet('redirect'));
        $errorMessage   = session()->getFlashdata('error');
        if (empty($errorMessage)) {
            $notice = (string) ($this->request->getGet('session_notice') ?? '');
            if ($notice === 'expired_24h') {
                $errorMessage = 'Sesi masuk Anda telah mencapai batas maksimal 1 hari. Silakan masuk kembali.';
            }
        }

        $response = $this->response->setBody(view('auth/login', [
            'title'           => 'Masuk - PT Jatim Food Nusantara',
            'error'           => $errorMessage,
            'success'         => session()->getFlashdata('success'),
            'oldIdentity'     => $oldIdentity,
            'rememberChecked' => $rememberChecked,
            'redirectTarget'  => $redirectTarget,
        ]));

        if ($expireRemember) {
            $response->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
        }

        return $response;
    }

    private function attemptLogin(): RedirectResponse
    {
        $identity = trim((string) ($this->request->getPost('identity') ?? $this->request->getPost('username') ?? ''));
        $password = (string) $this->request->getPost('password');
        $remember = $this->request->getPost('remember') === '1';
        $redirect = $this->auth->sanitizeRedirectPath($this->request->getPost('redirect'));

        try {
            $result = $this->auth->attemptCredentialLogin($identity, $password, $remember, $this->requestContext());
        } catch (DomainValidationException $e) {
            return redirect()->back()->withInput()
                ->with('old_identity', $identity)
                ->with('error', $e->getMessage());
        }

        $session = session();
        $session->regenerate(true);
        $session->set($result['pending_session']);
        if ($redirect !== null) {
            $session->set('auth_pending_redirect', $redirect);
        } else {
            $session->remove('auth_pending_redirect');
        }

        if ($result['stage'] === AuthService::STAGE_SETUP_PIN) {
            return redirect()->to(site_url('auth/create-pin'));
        }

        return redirect()->to(site_url('auth/verify'));
    }

    public function createPin()
    {
        try {
            $userId = $this->auth->assertPendingStage($this->pendingSessionArray(), AuthService::STAGE_SETUP_PIN);
        } catch (DomainValidationException $e) {
            if ((string) session()->get('auth_pending_stage') === AuthService::STAGE_MFA_VERIFY) {
                return redirect()->to(site_url('auth/verify'));
            }
            $this->clearPendingSession();

            return redirect()->to(site_url('login'))->with('error', $e->getMessage());
        }

        $user = $this->auth->getPendingUser($userId);
        if ($user === null) {
            $this->clearPendingSession();

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi verifikasi berakhir. Silakan masuk kembali.');
        }

        if ($this->request->getMethod() === 'POST') {
            $pin             = (string) $this->request->getPost('pin');
            $pinConfirmation = (string) ($this->request->getPost('pin_confirmation') ?? $this->request->getPost('pin_confirm') ?? '');
            $remember        = (bool) session()->get('auth_pending_remember');

            try {
                $result = $this->auth->completeFirstLoginPinSetup(
                    $userId,
                    $pin,
                    $pinConfirmation,
                    $remember,
                    $this->requestContext()
                );
            } catch (DomainValidationException $e) {
                return redirect()->back()->with('error', $e->getMessage());
            }

            $redirectTarget = $this->auth->sanitizeRedirectPath(session()->get('auth_pending_redirect'));
            $this->finalizeFullSession($result['session_data']);

            if ($result['recovery_codes'] !== []) {
                session()->setTempdata('auth_setup_recovery_codes', $result['recovery_codes'], 600);
                if ($redirectTarget !== null) {
                    session()->setTempdata('auth_post_setup_redirect', $redirectTarget, 600);
                }
                $response = redirect()->to(site_url('auth/recovery-code'));
            } else {
                $response = redirect()->to(site_url('account/security?onboarding=1'))
                    ->with('success', 'PIN 6 digit berhasil dibuat. Anda dapat langsung mengaktifkan Authenticator (TOTP) atau melanjutkan ke Dashboard.');
            }

            if ($result['remember_token'] !== null) {
                $response->setCookie(
                    'jfn_remember',
                    $result['remember_token'],
                    AuthService::REMEMBER_TOKEN_TTL_SECONDS,
                    '',
                    '/',
                    '',
                    $this->isHttps(),
                    true,
                    'Lax'
                );
            }

            return $response;
        }

        return view('auth/create_pin', [
            'title' => 'Buat PIN - PT Jatim Food Nusantara',
            'user'  => $user,
            'error' => session()->getFlashdata('error'),
        ]);
    }

    public function verify()
    {
        try {
            $userId = $this->auth->assertPendingStage($this->pendingSessionArray(), AuthService::STAGE_MFA_VERIFY);
        } catch (DomainValidationException $e) {
            if ((string) session()->get('auth_pending_stage') === AuthService::STAGE_SETUP_PIN) {
                return redirect()->to(site_url('auth/create-pin'));
            }
            $this->clearPendingSession();

            return redirect()->to(site_url('login'))->with('error', $e->getMessage());
        }

        $user = $this->auth->getPendingUser($userId);
        if ($user === null) {
            $this->clearPendingSession();

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi verifikasi berakhir. Silakan masuk kembali.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->attemptVerify($userId);
        }

        $totpEnabled     = ! empty($user['totp_enabled_at']) && ! empty($user['totp_secret_encrypted']);
        $hasPin          = ! empty($user['pin_hash']);
        $emailOtpEnabled = $this->auth->isEmailOtpEnabled();
        $canUseRecovery  = $this->auth->isRecoveryCodeAllowedForRole((string) ($user['role_code'] ?? ''));

        $rawMethod = $this->request->getGet('method');
        $method    = $rawMethod !== null ? strtolower(trim((string) $rawMethod)) : '';
        if ($method === 'otp') {
            $method = 'email_otp';
        }
        $flashError = session()->getFlashdata('error');

        if ($method === 'recovery' && ! $canUseRecovery) {
            $method     = '';
            $flashError = 'Fitur Kode Pemulihan hanya tersedia untuk peran Admin Master Data.';
        }

        if ($method === '' || ! in_array($method, ['totp', 'pin', 'recovery', 'email_otp'], true)) {
            if ($totpEnabled) {
                $method = 'totp';
            } elseif ($hasPin) {
                $method = 'pin';
            } elseif ($emailOtpEnabled) {
                $method = 'email_otp';
            } elseif ($canUseRecovery) {
                $method = 'recovery';
            } else {
                $method = 'pin';
            }
        }
        if ($method === 'totp' && ! $totpEnabled) {
            $method = $hasPin ? 'pin' : ($emailOtpEnabled ? 'email_otp' : ($canUseRecovery ? 'recovery' : 'pin'));
        }
        if ($method === 'pin' && ! $hasPin) {
            $method = $totpEnabled ? 'totp' : ($emailOtpEnabled ? 'email_otp' : ($canUseRecovery ? 'recovery' : 'totp'));
        }

        $nowTs                  = time();
        $totpTiming             = Services::totpService()->getTimingMeta();
        $totpChallengeExpiresAt = $nowTs + 60;
        if ($method === 'totp' && $totpEnabled) {
            session()->set('totp_challenge_expires_at', $totpChallengeExpiresAt);
        }

        $activeOtpMeta = $emailOtpEnabled ? $this->auth->getActiveEmailOtpMeta($userId) : null;

        return view('auth/verify', [
            'title'                    => 'Verifikasi Masuk - PT Jatim Food Nusantara',
            'user'                     => $user,
            'method'                   => $method,
            'totpEnabled'              => $totpEnabled,
            'hasPin'                   => $hasPin,
            'emailOtpEnabled'          => $emailOtpEnabled,
            'canUseRecovery'           => $canUseRecovery,
            'maskedEmail'              => $this->auth->maskEmail((string) $user['email']),
            'otpTtlSeconds'            => $this->auth->getOtpTtlSeconds(),
            'otpTtlMinutes'            => $this->auth->getOtpTtlMinutes(),
            'otpCooldownSeconds'       => $this->auth->getOtpCooldownSeconds(),
            'initialCooldownRemaining' => $this->auth->getOtpCooldownRemaining($userId),
            'activeOtpMeta'            => $activeOtpMeta,
            'totpTiming'               => $totpTiming,
            'totpChallengeExpiresAt'   => $totpChallengeExpiresAt,
            'error'                    => $flashError,
            'success'                  => session()->getFlashdata('success'),
        ]);
    }

    private function attemptVerify(int $userId): ResponseInterface
    {
        $startedAt = microtime(true);
        $isAjax    = $this->wantsJson();
        $method    = strtolower((string) ($this->request->getPost('method') ?? 'pin'));
        if ($method === 'otp') {
            $method = 'email_otp';
        }
        $code     = (string) ($this->request->getPost('code') ?? '');
        $remember = (bool) session()->get('auth_pending_remember');

        try {
            $result = $this->auth->verifyMfa($userId, $method, $code, $remember, $this->requestContext());
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                $this->clearPendingSession();

                if ($isAjax) {
                    return $this->authJsonResponse(401, 'error', $e->getMessage(), [
                        'error_code'         => $e->getErrorCode(),
                        'redirect_url'       => site_url('login'),
                        'server_now_unix'    => time(),
                        'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                    ]);
                }

                return redirect()->to(site_url('login'))
                    ->with('error', $e->getMessage());
            }

            if ($isAjax) {
                return $this->authJsonResponse($e->getHttpStatus(), 'error', $e->getMessage(), [
                    'error_code'         => $e->getErrorCode(),
                    'server_now_unix'    => time(),
                    'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ]);
            }

            if ($e->getHttpStatus() === 403) {
                return $this->response->setStatusCode(403)->setBody(view('auth/login', [
                    'title'           => 'Akses Ditolak - PT Jatim Food Nusantara',
                    'error'           => $e->getMessage(),
                    'success'         => null,
                    'oldIdentity'     => '',
                    'rememberChecked' => false,
                    'redirectTarget'  => null,
                ]));
            }

            return redirect()->to(site_url('auth/verify?method=' . urlencode($method)))
                ->with('error', $e->getMessage());
        }

        $redirectTarget = $this->auth->sanitizeRedirectPath(session()->get('auth_pending_redirect'));
        $this->finalizeFullSession($result['session_data']);

        $targetUrl = $redirectTarget !== null
            ? site_url(ltrim($redirectTarget, '/'))
            : $this->dashboards->urlForRole((string) ($result['user']['role_code'] ?? ''));

        if ($isAjax) {
            $response = $this->authJsonResponse(200, 'success', 'Verifikasi berhasil. Mengalihkan...', [
                'redirect_url'       => $targetUrl,
                'method'             => $result['method'],
                'server_now_unix'    => time(),
                'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        } else {
            $response = redirect()->to($targetUrl);
        }

        if ($result['remember_token'] !== null) {
            $response->setCookie(
                'jfn_remember',
                $result['remember_token'],
                AuthService::REMEMBER_TOKEN_TTL_SECONDS,
                '',
                '/',
                '',
                $this->isHttps(),
                true,
                'Lax'
            );
        }

        return $response;
    }

    public function sendOtp(): ResponseInterface
    {
        $startedAt = microtime(true);

        try {
            $userId = $this->auth->assertPendingStage($this->pendingSessionArray(), AuthService::STAGE_MFA_VERIFY);
        } catch (DomainValidationException $e) {
            $this->clearPendingSession();

            return $this->authJsonResponse(401, 'error', $e->getMessage(), [
                'error_code'         => $e->getErrorCode(),
                'redirect_url'       => site_url('login'),
                'server_now_unix'    => time(),
                'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        }

        try {
            $res = $this->auth->resendOtpForPendingUser($userId, $this->requestContext());
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                $this->clearPendingSession();
            }

            $errors       = $e->getErrors();
            $retrySeconds = isset($errors['retry_after_seconds'][0]) ? (int) $errors['retry_after_seconds'][0] : 0;

            return $this->authJsonResponse($e->getHttpStatus(), 'error', $e->getMessage(), [
                'error_code'          => $e->getErrorCode(),
                'retry_after_seconds' => $retrySeconds,
                'server_now_unix'     => time(),
                'server_duration_ms'  => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Kesalahan tidak terduga saat mengirim OTP: {message}', [
                'message' => \Modules\Core\Services\Ci4SmtpOtpMailer::sanitizeUtf8($e->getMessage()),
            ]);

            return $this->authJsonResponse(500, 'error', 'Terjadi kesalahan saat memproses permintaan OTP. Silakan coba lagi.', [
                'error_code'         => 'VAL-004',
                'server_now_unix'    => time(),
                'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        }

        $serverDurationMs          = (int) round((microtime(true) - $startedAt) * 1000);
        $serverNowUnix             = (int) ($res['server_now_unix'] ?? time());
        $res['server_now_unix']    = $serverNowUnix;
        $res['server_duration_ms'] = $serverDurationMs;

        if (! empty($res['smtp_failed'])) {
            return $this->authJsonResponse(503, 'error', $res['message'], [
                'error_code'         => 'VAL-007',
                'smtp_failed'        => true,
                'expires_at'         => null,
                'expires_in_seconds' => 0,
                'cooldown_seconds'   => 0,
                'server_now_unix'    => $serverNowUnix,
                'server_duration_ms' => $serverDurationMs,
                'data'               => $res,
            ]);
        }

        return $this->authJsonResponse(200, 'success', $res['message'], [
            'expires_at'         => $res['expires_at'] ?? null,
            'expires_in_seconds' => (int) ($res['expires_in_seconds'] ?? 0),
            'cooldown_seconds'   => (int) ($res['cooldown_seconds'] ?? 60),
            'server_now_unix'    => $serverNowUnix,
            'server_duration_ms' => $serverDurationMs,
            'data'               => $res,
        ]);
    }

    public function verifyTotp(): ResponseInterface
    {
        $startedAt  = microtime(true);
        $isAjax     = $this->wantsJson();
        $totpTiming = Services::totpService()->getTimingMeta();

        try {
            $userId = $this->auth->assertPendingStage($this->pendingSessionArray(), AuthService::STAGE_MFA_VERIFY);
        } catch (DomainValidationException $e) {
            if ((string) session()->get('auth_pending_stage') === AuthService::STAGE_SETUP_PIN) {
                return $isAjax
                    ? $this->authJsonResponse(401, 'error', $e->getMessage(), ['error_code' => $e->getErrorCode(), 'redirect_url' => site_url('auth/create-pin')])
                    : redirect()->to(site_url('auth/create-pin'));
            }
            $this->clearPendingSession();

            return $isAjax
                ? $this->authJsonResponse(401, 'error', $e->getMessage(), ['error_code' => $e->getErrorCode(), 'redirect_url' => site_url('login')])
                : redirect()->to(site_url('login'))->with('error', $e->getMessage());
        }

        $cycleExp = (int) (session()->get('totp_challenge_expires_at') ?? 0);
        if ($cycleExp > 0 && time() > $cycleExp) {
            $newCycleExp = time() + 60;
            session()->set('totp_challenge_expires_at', $newCycleExp);
            $msg = 'Siklus verifikasi Authenticator (60 detik) telah berakhir. Masukkan kode terbaru dari aplikasi Anda.';

            if ($isAjax) {
                return $this->authJsonResponse(422, 'error', $msg, array_merge($totpTiming, [
                    'error_code'                => 'VAL-007',
                    'cycle_expired'             => true,
                    'totp_challenge_expires_at' => $newCycleExp,
                    'server_duration_ms'        => (int) round((microtime(true) - $startedAt) * 1000),
                ]));
            }

            return redirect()->to(site_url('auth/verify?method=totp'))->with('error', $msg);
        }

        $code     = (string) ($this->request->getPost('code') ?? '');
        $remember = (bool) session()->get('auth_pending_remember');

        try {
            $result = $this->auth->verifyMfa($userId, 'totp', $code, $remember, $this->requestContext());
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                $this->clearPendingSession();

                return $isAjax
                    ? $this->authJsonResponse(401, 'error', $e->getMessage(), ['error_code' => $e->getErrorCode(), 'redirect_url' => site_url('login')])
                    : redirect()->to(site_url('login'))->with('error', $e->getMessage());
            }

            if ($isAjax) {
                return $this->authJsonResponse($e->getHttpStatus(), 'error', $e->getMessage(), array_merge($totpTiming, [
                    'error_code'         => $e->getErrorCode(),
                    'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ]));
            }

            return redirect()->to(site_url('auth/verify?method=totp'))
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'Kesalahan tidak terduga saat verifikasi TOTP: {message}', [
                'message' => \Modules\Core\Services\Ci4SmtpOtpMailer::sanitizeUtf8($e->getMessage()),
            ]);

            if ($isAjax) {
                return $this->authJsonResponse(500, 'error', 'Terjadi kesalahan saat memverifikasi kode Authenticator. Silakan coba lagi.', array_merge($totpTiming, [
                    'error_code'         => 'VAL-004',
                    'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ]));
            }

            return redirect()->to(site_url('auth/verify?method=totp'))
                ->with('error', 'Terjadi kesalahan saat memverifikasi kode Authenticator. Silakan coba lagi.');
        }

        session()->remove('totp_challenge_expires_at');
        $redirectTarget = $this->auth->sanitizeRedirectPath(session()->get('auth_pending_redirect'));
        $this->finalizeFullSession($result['session_data']);

        $targetUrl = $redirectTarget !== null
            ? site_url(ltrim($redirectTarget, '/'))
            : $this->dashboards->urlForRole((string) ($result['user']['role_code'] ?? ''));

        if ($isAjax) {
            $response = $this->authJsonResponse(200, 'success', 'Verifikasi Authenticator berhasil. Mengalihkan...', array_merge($totpTiming, [
                'redirect_url'       => $targetUrl,
                'method'             => $result['method'],
                'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]));
        } else {
            $response = redirect()->to($targetUrl);
        }

        if ($result['remember_token'] !== null) {
            $response->setCookie(
                'jfn_remember',
                $result['remember_token'],
                AuthService::REMEMBER_TOKEN_TTL_SECONDS,
                '',
                '/',
                '',
                $this->isHttps(),
                true,
                'Lax'
            );
        }

        return $response;
    }

    public function verifyOtp(): ResponseInterface
    {
        $startedAt = microtime(true);
        $isAjax    = $this->wantsJson();

        try {
            $userId = $this->auth->assertPendingStage($this->pendingSessionArray(), AuthService::STAGE_MFA_VERIFY);
        } catch (DomainValidationException $e) {
            if ((string) session()->get('auth_pending_stage') === AuthService::STAGE_SETUP_PIN) {
                return $isAjax
                    ? $this->authJsonResponse(401, 'error', $e->getMessage(), ['error_code' => $e->getErrorCode(), 'redirect_url' => site_url('auth/create-pin')])
                    : redirect()->to(site_url('auth/create-pin'));
            }
            $this->clearPendingSession();

            return $isAjax
                ? $this->authJsonResponse(401, 'error', $e->getMessage(), ['error_code' => $e->getErrorCode(), 'redirect_url' => site_url('login')])
                : redirect()->to(site_url('login'))->with('error', $e->getMessage());
        }

        $code     = (string) ($this->request->getPost('code') ?? '');
        $remember = (bool) session()->get('auth_pending_remember');

        try {
            $result = $this->auth->verifyMfa($userId, 'email_otp', $code, $remember, $this->requestContext());
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                $this->clearPendingSession();

                return $isAjax
                    ? $this->authJsonResponse(401, 'error', $e->getMessage(), ['error_code' => $e->getErrorCode(), 'redirect_url' => site_url('login')])
                    : redirect()->to(site_url('login'))->with('error', $e->getMessage());
            }

            if ($isAjax) {
                return $this->authJsonResponse($e->getHttpStatus(), 'error', $e->getMessage(), [
                    'error_code'         => $e->getErrorCode(),
                    'server_now_unix'    => time(),
                    'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ]);
            }

            return redirect()->to(site_url('auth/verify?method=email_otp'))
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'Kesalahan tidak terduga saat verifikasi Email OTP: {message}', [
                'message' => \Modules\Core\Services\Ci4SmtpOtpMailer::sanitizeUtf8($e->getMessage()),
            ]);

            if ($isAjax) {
                return $this->authJsonResponse(500, 'error', 'Terjadi kesalahan saat memverifikasi kode OTP. Silakan coba lagi.', [
                    'error_code'         => 'VAL-004',
                    'server_now_unix'    => time(),
                    'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ]);
            }

            return redirect()->to(site_url('auth/verify?method=email_otp'))
                ->with('error', 'Terjadi kesalahan saat memverifikasi kode OTP. Silakan coba lagi.');
        }

        $redirectTarget = $this->auth->sanitizeRedirectPath(session()->get('auth_pending_redirect'));
        $this->finalizeFullSession($result['session_data']);

        $targetUrl = $redirectTarget !== null
            ? site_url(ltrim($redirectTarget, '/'))
            : $this->dashboards->urlForRole((string) ($result['user']['role_code'] ?? ''));

        if ($isAjax) {
            $response = $this->authJsonResponse(200, 'success', 'Verifikasi Email OTP berhasil. Mengalihkan...', [
                'redirect_url'       => $targetUrl,
                'method'             => $result['method'],
                'server_now_unix'    => time(),
                'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        } else {
            $response = redirect()->to($targetUrl);
        }

        if ($result['remember_token'] !== null) {
            $response->setCookie(
                'jfn_remember',
                $result['remember_token'],
                AuthService::REMEMBER_TOKEN_TTL_SECONDS,
                '',
                '/',
                '',
                $this->isHttps(),
                true,
                'Lax'
            );
        }

        return $response;
    }

    public function verifyRecovery(): ResponseInterface
    {
        $startedAt = microtime(true);
        $isAjax    = $this->wantsJson();

        try {
            $userId = $this->auth->assertPendingStage($this->pendingSessionArray(), AuthService::STAGE_MFA_VERIFY);
        } catch (DomainValidationException $e) {
            $this->clearPendingSession();

            return $isAjax
                ? $this->authJsonResponse(401, 'error', $e->getMessage(), ['error_code' => $e->getErrorCode(), 'redirect_url' => site_url('login')])
                : redirect()->to(site_url('login'))->with('error', $e->getMessage());
        }

        $code     = (string) ($this->request->getPost('code') ?? '');
        $remember = (bool) session()->get('auth_pending_remember');

        try {
            $result = $this->auth->verifyMfa($userId, 'recovery', $code, $remember, $this->requestContext());
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                $this->clearPendingSession();

                return $isAjax
                    ? $this->authJsonResponse(401, 'error', $e->getMessage(), ['error_code' => $e->getErrorCode(), 'redirect_url' => site_url('login')])
                    : redirect()->to(site_url('login'))->with('error', $e->getMessage());
            }

            if ($isAjax) {
                return $this->authJsonResponse($e->getHttpStatus(), 'error', $e->getMessage(), [
                    'error_code'         => $e->getErrorCode(),
                    'server_now_unix'    => time(),
                    'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ]);
            }

            if ($e->getHttpStatus() === 403) {
                return $this->response->setStatusCode(403)->setBody(view('auth/login', [
                    'title'           => 'Akses Ditolak - PT Jatim Food Nusantara',
                    'error'           => $e->getMessage(),
                    'success'         => null,
                    'oldIdentity'     => '',
                    'rememberChecked' => false,
                    'redirectTarget'  => null,
                ]));
            }

            return redirect()->to(site_url('auth/verify?method=recovery'))
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'Kesalahan tidak terduga saat verifikasi Kode Pemulihan: {message}', [
                'message' => \Modules\Core\Services\Ci4SmtpOtpMailer::sanitizeUtf8($e->getMessage()),
            ]);

            if ($isAjax) {
                return $this->authJsonResponse(500, 'error', 'Terjadi kesalahan saat memverifikasi kode pemulihan. Silakan coba lagi.', [
                    'error_code'         => 'VAL-004',
                    'server_now_unix'    => time(),
                    'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ]);
            }

            return redirect()->to(site_url('auth/verify?method=recovery'))
                ->with('error', 'Terjadi kesalahan saat memverifikasi kode pemulihan. Silakan coba lagi.');
        }

        $redirectTarget = $this->auth->sanitizeRedirectPath(session()->get('auth_pending_redirect'));
        $this->finalizeFullSession($result['session_data']);

        $targetUrl = $redirectTarget !== null
            ? site_url(ltrim($redirectTarget, '/'))
            : $this->dashboards->urlForRole((string) ($result['user']['role_code'] ?? ''));

        if ($isAjax) {
            $response = $this->authJsonResponse(200, 'success', 'Verifikasi Kode Pemulihan berhasil. Mengalihkan...', [
                'redirect_url'       => $targetUrl,
                'method'             => $result['method'],
                'server_now_unix'    => time(),
                'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        } else {
            $response = redirect()->to($targetUrl);
        }

        if ($result['remember_token'] !== null) {
            $response->setCookie(
                'jfn_remember',
                $result['remember_token'],
                AuthService::REMEMBER_TOKEN_TTL_SECONDS,
                '',
                '/',
                '',
                $this->isHttps(),
                true,
                'Lax'
            );
        }

        return $response;
    }

    public function resendOtp()
    {
        if ($this->request->isAJAX()) {
            return $this->sendOtp();
        }

        try {
            $userId = $this->auth->assertPendingStage($this->pendingSessionArray(), AuthService::STAGE_MFA_VERIFY);
        } catch (DomainValidationException $e) {
            $this->clearPendingSession();

            return redirect()->to(site_url('login'))->with('error', $e->getMessage());
        }

        try {
            $res = $this->auth->resendOtpForPendingUser($userId, $this->requestContext());
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                $this->clearPendingSession();

                return redirect()->to(site_url('login'))
                    ->with('error', $e->getMessage());
            }

            return redirect()->to(site_url('auth/verify?method=email_otp'))
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            log_message('error', 'Kesalahan tidak terduga saat verifikasi Email OTP: {message}', [
                'message' => \Modules\Core\Services\Ci4SmtpOtpMailer::sanitizeUtf8($e->getMessage()),
            ]);

            if ($isAjax) {
                return $this->authJsonResponse(500, 'error', 'Terjadi kesalahan saat memverifikasi kode OTP. Silakan coba lagi.', [
                    'error_code'         => 'VAL-004',
                    'server_now_unix'    => time(),
                    'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                ]);
            }

            return redirect()->to(site_url('auth/verify?method=email_otp'))
                ->with('error', 'Terjadi kesalahan saat memverifikasi kode OTP. Silakan coba lagi.');
        }

        $flashType = ! empty($res['sent']) ? 'success' : 'error';

        return redirect()->to(site_url('auth/verify?method=email_otp'))
            ->with($flashType, $res['message']);
    }

    public function recoveryCode()
    {
        if ($this->isFullyLoggedIn()) {
            $roleCode = (string) session()->get('role_code');
            if (! $this->auth->isRecoveryCodeAllowedForRole($roleCode)) {
                return redirect()->to($this->dashboards->urlForRole($roleCode));
            }

            $codes = session()->getTempdata('auth_setup_recovery_codes');
            if (! is_array($codes) || $codes === []) {
                return redirect()->to($this->dashboards->urlForRole($roleCode));
            }

            $postRedirect = $this->auth->sanitizeRedirectPath(session()->getTempdata('auth_post_setup_redirect'));
            session()->removeTempdata('auth_setup_recovery_codes');
            session()->removeTempdata('auth_post_setup_redirect');

            $dashboardUrl = $postRedirect !== null
                ? site_url(ltrim($postRedirect, '/'))
                : $this->dashboards->urlForRole($roleCode);

            return view('auth/recovery_code', [
                'title'         => 'Simpan Kode Pemulihan - PT Jatim Food Nusantara',
                'recoveryCodes' => $codes,
                'dashboardUrl'  => $dashboardUrl,
            ]);
        }

        if ((string) session()->get('auth_pending_stage') === AuthService::STAGE_MFA_VERIFY) {
            if ($this->request->getMethod() === 'POST') {
                return $this->verifyRecovery();
            }

            return redirect()->to(site_url('auth/verify?method=recovery'));
        }

        return redirect()->to(site_url('login'));
    }

    public function sessionKeepAlive(): ResponseInterface
    {
        $session         = session();
        $nowTs           = $this->auth->now();
        $loginStartedAt  = (int) ($session->get('login_started_at') ?? $nowTs);
        $lastActivity    = (int) ($session->get('last_activity') ?? $nowTs);
        $slidingTtl      = $this->auth->getSessionSlidingExpirationSeconds();
        $sessionExpires  = (int) ($session->get('session_expires_at') ?? ($nowTs + $slidingTtl));
        $maxLifetime     = $this->auth->getSessionMaxLifetimeSeconds();
        $idleLockSeconds = $this->auth->getIdleLockSeconds();
        $remainingSess   = max(0, $maxLifetime - ($nowTs - $loginStartedAt));
        $csrfName        = csrf_token();
        $csrfHash        = csrf_hash();

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('X-CSRF-TOKEN', $csrfHash)
            ->setJSON([
                'status'                    => 'success',
                'locked'                    => false,
                'last_activity'             => $lastActivity,
                'session_expires_at'        => $sessionExpires,
                'session_ttl_seconds'       => $slidingTtl,
                'idle_lock_seconds'         => $idleLockSeconds,
                'remaining_idle_seconds'    => $idleLockSeconds,
                'remaining_session_seconds' => $remainingSess,
                'server_now_unix'           => $nowTs,
                'csrf_token'                => $csrfHash,
                'csrf_hash'                 => $csrfHash,
                'csrf'                      => [
                    'name' => $csrfName,
                    'hash' => $csrfHash,
                ],
            ]);
    }

    public function sessionHeartbeat(): ResponseInterface
    {
        return $this->sessionKeepAlive();
    }

    public function expireSession(): ResponseInterface
    {
        $msg = 'Sesi masuk Anda telah mencapai batas maksimal 1 hari. Silakan masuk kembali.';

        $sessionUser = [
            'user_id'       => (int) (session()->get('user_id') ?? 0),
            'username'      => (string) (session()->get('username') ?? ''),
            'role_code'     => (string) (session()->get('role_code') ?? ''),
            'session_token' => (string) (session()->get('session_token') ?? ''),
        ];
        $rememberCookie = $this->request->getCookie('jfn_remember');

        if ($sessionUser['user_id'] > 0) {
            $this->auth->logout(
                $sessionUser,
                is_string($rememberCookie) ? $rememberCookie : null,
                $this->requestContext(),
                'SESSION_EXPIRED_24H'
            );
        }

        $sessionCookieName = config('Session')->cookieName;
        $_SESSION          = [];
        session()->destroy();

        $redirectUrl = site_url('login?session_notice=expired_24h');
        if ($this->wantsJson()) {
            return $this->response->setStatusCode(200)
                ->setJSON([
                    'status'       => 'success',
                    'reason'       => 'SESSION_EXPIRED_24H',
                    'message'      => $msg,
                    'redirect_url' => $redirectUrl,
                ])
                ->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax')
                ->setCookie($sessionCookieName, '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
        }

        return redirect()->to($redirectUrl)
            ->with('error', $msg)
            ->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax')
            ->setCookie($sessionCookieName, '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
    }

    public function lockScreen()
    {
        $session = session();
        if (! $this->isFullyLoggedIn()) {
            $sessionCookieName = config('Session')->cookieName;

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi Anda telah berakhir. Silakan masuk kembali.')
                ->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax')
                ->setCookie($sessionCookieName, '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
        }

        if ($session->get('screen_locked') !== true) {
            if ($session->get('lock_screen_enabled') !== false && $this->auth->isIdleLockExceeded((int) ($session->get('last_activity') ?? 0))) {
                $this->activateScreenLock($session);
            } else {
                return redirect()->to($this->dashboards->urlForRole((string) $session->get('role_code')));
            }
        }

        $idleLockSeconds = $this->auth->getIdleLockSeconds();

        return $this->response
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setBody(view('auth/lock_screen', [
                'title'             => 'Layar Terkunci - PT Jatim Food Nusantara',
                'fullName'          => (string) ($session->get('full_name') ?? ''),
                'username'          => (string) ($session->get('username') ?? ''),
                'roleName'          => (string) ($session->get('role_name') ?? ''),
                'lockedAt'          => (int) ($session->get('locked_at') ?? time()),
                'idleLockSeconds'   => $idleLockSeconds,
                'idleDurationLabel' => $this->auth->formatIdleDurationLabel($idleLockSeconds),
                'error'             => $session->getFlashdata('error'),
                'unlockUrl'         => site_url('auth/lock-screen/unlock'),
                'logoutUrl'         => site_url('logout'),
            ]));
    }

    public function lockSession(): ResponseInterface
    {
        $session = session();
        if (! $this->isFullyLoggedIn()) {
            return $this->authJsonResponse(401, 'error', 'Sesi Anda telah berakhir. Silakan masuk kembali.', [
                'error_code'   => 'VAL-009',
                'redirect_url' => site_url('login'),
            ]);
        }

        $rawReturn = '';
        $body      = (string) $this->request->getBody();
        if ($body !== '') {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                $rawReturn = (string) ($decoded['return_url'] ?? '');
            }
        }
        if ($rawReturn === '') {
            $rawReturn = (string) ($this->request->getPost('return_url') ?? '');
        }

        $safeReturn = $this->auth->sanitizeRedirectPath($rawReturn);
        if ($session->get('screen_locked') !== true) {
            $this->activateScreenLock($session, $safeReturn);
        } elseif ($safeReturn !== null && empty($session->get('lock_return_url'))) {
            $session->set('lock_return_url', $safeReturn);
        }

        return $this->authJsonResponse(200, 'success', 'Layar telah dikunci.', [
            'locked'   => true,
            'lock_url' => site_url('auth/lock-screen'),
        ]);
    }

    public function unlockScreen(): ResponseInterface
    {
        $isAjax  = $this->wantsJson();
        $session = session();

        if (! $this->isFullyLoggedIn()) {
            $sessionCookieName = config('Session')->cookieName;
            $message           = 'Sesi Anda telah berakhir. Silakan masuk kembali.';

            if ($isAjax) {
                return $this->authJsonResponse(401, 'error', $message, [
                    'error_code'   => 'VAL-009',
                    'redirect_url' => site_url('login'),
                ])
                    ->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax')
                    ->setCookie($sessionCookieName, '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
            }

            return redirect()->to(site_url('login'))
                ->with('error', $message)
                ->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax')
                ->setCookie($sessionCookieName, '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
        }

        $pin  = '';
        $body = (string) $this->request->getBody();
        if ($body !== '' && str_contains((string) $this->request->getHeaderLine('Content-Type'), 'application/json')) {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                $pin = (string) ($decoded['pin'] ?? $decoded['code'] ?? '');
            }
        } else {
            $pin = (string) ($this->request->getPost('pin') ?? $this->request->getPost('code') ?? '');
        }

        $userId   = (int) ($session->get('user_id') ?? 0);
        $lockedAt = (int) ($session->get('locked_at') ?? 0);

        try {
            $this->auth->verifyUnlockPin($userId, $pin, $this->requestContext(), $lockedAt);
        } catch (DomainValidationException $e) {
            if (in_array($e->getErrorCode(), ['VAL-007c', 'VAL-009'], true)) {
                $sessionCookieName = config('Session')->cookieName;
                $this->clearAuthSessionKeys($session);
                $session->destroy();

                if ($isAjax) {
                    return $this->authJsonResponse(401, 'error', $e->getMessage(), [
                        'error_code'   => $e->getErrorCode(),
                        'redirect_url' => site_url('login'),
                    ])
                        ->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax')
                        ->setCookie($sessionCookieName, '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
                }

                return redirect()->to(site_url('login'))
                    ->with('error', $e->getMessage())
                    ->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax')
                    ->setCookie($sessionCookieName, '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
            }

            if ($isAjax) {
                return $this->authJsonResponse($e->getHttpStatus(), 'error', $e->getMessage(), [
                    'error_code' => $e->getErrorCode(),
                ]);
            }

            return redirect()->to(site_url('auth/lock-screen'))
                ->with('error', $e->getMessage());
        }

        $returnUrl = $this->auth->sanitizeRedirectPath((string) ($session->get('lock_return_url') ?? ''));
        $roleCode  = (string) $session->get('role_code');
        $nowTs     = time();

        $session->regenerate(true);
        $session->set([
            'screen_locked'      => false,
            'last_activity'      => $nowTs,
            'session_expires_at' => $nowTs + $this->auth->getSessionSlidingExpirationSeconds(),
        ]);
        $session->remove(['locked_at', 'lock_return_url']);

        $targetUrl = $returnUrl !== null
            ? site_url(ltrim($returnUrl, '/'))
            : $this->dashboards->urlForRole($roleCode);

        if ($isAjax) {
            return $this->authJsonResponse(200, 'success', 'Layar berhasil dibuka.', [
                'unlocked'     => true,
                'redirect_url' => $targetUrl,
            ]);
        }

        return redirect()->to($targetUrl);
    }

    public function cancelPending(): RedirectResponse
    {
        $this->clearPendingSession();

        return redirect()->to(site_url('login'));
    }

    public function forgotPassword()
    {
        if ($this->request->getMethod() === 'POST') {
            $identity = trim((string) $this->request->getPost('identity'));
            $result   = $this->auth->requestPasswordReset(
                $identity,
                site_url('auth/reset-password'),
                $this->requestContext()
            );

            return redirect()->to(site_url('auth/forgot-password'))
                ->with('success', $result['message']);
        }

        return view('auth/forgot_password', [
            'title'   => 'Lupa Kata Sandi - PT Jatim Food Nusantara',
            'error'   => session()->getFlashdata('error'),
            'success' => session()->getFlashdata('success'),
        ]);
    }

    public function resetPassword(string $token = '')
    {
        $row = $this->auth->validateResetToken($token);
        if ($row === null) {
            return view('auth/reset_password', [
                'title'   => 'Atur Ulang Kata Sandi - PT Jatim Food Nusantara',
                'token'   => '',
                'invalid' => true,
                'error'   => 'Tautan atur ulang tidak berlaku atau sudah kedaluwarsa.',
            ]);
        }

        if ($this->request->getMethod() === 'POST') {
            $password             = (string) $this->request->getPost('password');
            $passwordConfirmation = (string) ($this->request->getPost('password_confirmation') ?? $this->request->getPost('password_confirm') ?? '');

            try {
                $this->auth->resetPassword($token, $password, $passwordConfirmation, $this->requestContext());
            } catch (DomainValidationException $e) {
                return redirect()->back()->with('error', $e->getMessage());
            }

            return redirect()->to(site_url('login'))
                ->with('success', 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.');
        }

        return view('auth/reset_password', [
            'title'   => 'Atur Ulang Kata Sandi - PT Jatim Food Nusantara',
            'token'   => $token,
            'invalid' => false,
            'error'   => session()->getFlashdata('error'),
        ]);
    }

    public function google(): RedirectResponse
    {
        return redirect()->to(site_url('login'))
            ->with('error', 'Masuk dengan Google belum digunakan. Silakan masuk dengan username atau email dan kata sandi.');
    }

    public function googleCallback(): RedirectResponse
    {
        return redirect()->to(site_url('login'))
            ->with('error', 'Masuk dengan Google belum digunakan. Silakan masuk dengan username atau email dan kata sandi.');
    }

    public function rememberLogin(): RedirectResponse
    {
        if ($this->isFullyLoggedIn()) {
            $session = session();
            if ($session->get('screen_locked') === true) {
                return redirect()->to(site_url('auth/lock-screen'));
            }
            if ($session->get('lock_screen_enabled') !== false && $this->auth->isIdleLockExceeded((int) ($session->get('last_activity') ?? 0))) {
                $this->activateScreenLock($session);

                return redirect()->to(site_url('auth/lock-screen'));
            }

            return redirect()->to($this->dashboards->urlForRole((string) $session->get('role_code')));
        }

        $cookie = $this->request->getCookie('jfn_remember');
        $user   = $this->auth->resolveRememberedUser(is_string($cookie) ? $cookie : null);
        if ($user === null) {
            return redirect()->to(site_url('login'))
                ->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
        }

        $pending = $this->auth->createPendingSessionForRememberedUser($user);
        session()->regenerate(true);
        session()->set($pending);

        if ($pending['auth_pending_stage'] === AuthService::STAGE_SETUP_PIN) {
            return redirect()->to(site_url('auth/create-pin'));
        }

        return redirect()->to(site_url('auth/verify'));
    }

    public function logoutGet(): RedirectResponse
    {
        if ($this->isFullyLoggedIn()) {
            if (session()->get('screen_locked') === true) {
                return redirect()->to(site_url('auth/lock-screen'));
            }

            return redirect()->to($this->dashboards->urlForRole((string) session()->get('role_code')))
                ->with('error', 'Gunakan tombol Keluar di kanan atas untuk keluar dari sistem.');
        }

        if ($this->hasValidPendingStage()) {
            return $this->redirectToPendingStage()
                ->with('error', 'Selesaikan verifikasi masuk atau kembali ke halaman masuk.');
        }

        return redirect()->to(site_url('login'));
    }

    public function logout(): RedirectResponse
    {
        $sessionUser = [
            'user_id'       => (int) (session()->get('user_id') ?? 0),
            'username'      => (string) (session()->get('username') ?? ''),
            'role_code'     => (string) (session()->get('role_code') ?? ''),
            'session_token' => (string) (session()->get('session_token') ?? ''),
        ];
        $rememberCookie = $this->request->getCookie('jfn_remember');

        $this->auth->logout(
            $sessionUser['user_id'] > 0 ? $sessionUser : null,
            is_string($rememberCookie) ? $rememberCookie : null,
            $this->requestContext()
        );

        $sessionCookieName = config('Session')->cookieName;
        $_SESSION          = [];
        session()->destroy();

        return redirect()->to(site_url('login'))
            ->with('success', 'Anda berhasil keluar. Sampai jumpa lagi.')
            ->setCookie('jfn_remember', '', -3600, '', '/', '', $this->isHttps(), true, 'Lax')
            ->setCookie($sessionCookieName, '', -3600, '', '/', '', $this->isHttps(), true, 'Lax');
    }

    private function isFullyLoggedIn(): bool
    {
        $session = session();
        $userId  = (int) ($session->get('user_id') ?? 0);
        if ($userId <= 0 || $session->get('is_logged_in') !== true || $session->get('mfa_verified') !== true) {
            return false;
        }

        $nowTs          = time();
        $loginStartedAt = (int) ($session->get('login_started_at') ?? 0);
        $expired24h     = $loginStartedAt > 0 && ($nowTs - $loginStartedAt) > $this->auth->getSessionMaxLifetimeSeconds();
        if ($expired24h) {
            $this->clearAuthSessionKeys($session);

            return false;
        }

        if ($session->get('is_dev_fallback') !== true && (ENVIRONMENT !== 'testing' || $session->get('session_token') !== null)) {
            $check = $this->auth->validateActiveSession($userId, (string) ($session->get('session_token') ?? ''));
            if (! $check['valid']) {
                $this->clearAuthSessionKeys($session);

                return false;
            }
        }

        return true;
    }

    private function activateScreenLock(object $session, ?string $returnUrl = null): void
    {
        $lockData = [
            'screen_locked' => true,
            'locked_at'     => time(),
        ];
        if ($returnUrl !== null && empty($session->get('lock_return_url'))) {
            $lockData['lock_return_url'] = $returnUrl;
        }
        $session->set($lockData);

        $sessionUser = [
            'user_id'   => (int) ($session->get('user_id') ?? 0),
            'username'  => (string) ($session->get('username') ?? ''),
            'role_code' => (string) ($session->get('role_code') ?? ''),
        ];
        try {
            $this->auth->recordScreenLocked($sessionUser, $this->requestContext(), 'IDLE_LOCK');
        } catch (\Throwable) {
            // Do not block screen lock if audit DB is unavailable
        }
    }

    private function clearAuthSessionKeys(object $session): void
    {
        $session->remove([
            'user_id',
            'full_name',
            'username',
            'email',
            'role_id',
            'role_code',
            'role_name',
            'domain_code',
            'permissions',
            'is_logged_in',
            'mfa_verified',
            'login_started_at',
            'last_activity',
            'session_expires_at',
            'lock_screen_enabled',
            'screen_locked',
            'locked_at',
            'lock_return_url',
            'session_token',
            'is_dev_fallback',
        ]);
    }

    private function hasValidPendingStage(): bool
    {
        $userId    = (int) (session()->get('auth_pending_user_id') ?? 0);
        $stage     = (string) (session()->get('auth_pending_stage') ?? '');
        $expiresAt = (int) (session()->get('auth_pending_expires_at') ?? 0);

        return $userId > 0
            && in_array($stage, [AuthService::STAGE_SETUP_PIN, AuthService::STAGE_MFA_VERIFY], true)
            && $expiresAt > time();
    }

    private function redirectToPendingStage(): RedirectResponse
    {
        if ((string) session()->get('auth_pending_stage') === AuthService::STAGE_SETUP_PIN) {
            return redirect()->to(site_url('auth/create-pin'));
        }

        return redirect()->to(site_url('auth/verify'));
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingSessionArray(): array
    {
        return [
            'auth_pending_user_id'    => session()->get('auth_pending_user_id'),
            'auth_pending_stage'      => session()->get('auth_pending_stage'),
            'auth_pending_expires_at' => session()->get('auth_pending_expires_at'),
        ];
    }

    private function clearPendingSession(): void
    {
        session()->remove([
            'auth_pending_user_id',
            'auth_pending_stage',
            'auth_pending_remember',
            'auth_pending_expires_at',
            'auth_pending_redirect',
            'is_logged_in',
            'mfa_verified',
            'session_token',
        ]);
        session()->regenerate(true);
    }

    /**
     * @param array<string, mixed> $sessionData
     */
    private function finalizeFullSession(array $sessionData): void
    {
        $session = session();
        $session->regenerate(true);
        $session->remove([
            'auth_pending_user_id',
            'auth_pending_stage',
            'auth_pending_remember',
            'auth_pending_expires_at',
            'auth_pending_redirect',
            'locked_at',
            'lock_return_url',
            'is_dev_fallback',
        ]);
        $session->set($sessionData);
    }

    /**
     * @return array<string, mixed>
     */
    private function requestContext(): array
    {
        return [
            'ip_address' => $this->request->getIPAddress(),
            'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
        ];
    }

    private function isHttps(): bool
    {
        return $this->request->isSecure()
            || strtolower((string) $this->request->getHeaderLine('X-Forwarded-Proto')) === 'https';
    }

    private function wantsJson(): bool
    {
        return $this->request->isAJAX()
            || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json');
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function authJsonResponse(int $statusCode, string $status, string $message, array $extra = []): ResponseInterface
    {
        $csrfHash = csrf_hash();
        $payload  = array_merge([
            'status'     => $status,
            'message'    => $message,
            'csrf_token' => $csrfHash,
            'csrf_hash'  => $csrfHash,
            'csrf'       => [
                'name' => csrf_token(),
                'hash' => $csrfHash,
            ],
        ], $extra);

        return $this->response
            ->setStatusCode($statusCode)
            ->setHeader('X-CSRF-TOKEN', $csrfHash)
            ->setJSON($payload);
    }
}
