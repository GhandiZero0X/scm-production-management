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
            return redirect()->to($this->dashboards->urlForRole((string) session()->get('role_code')));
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

        $response = $this->response->setBody(view('auth/login', [
            'title'           => 'Masuk - PT Jatim Food Nusantara',
            'error'           => session()->getFlashdata('error'),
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
                ->with('error', 'Sesi verifikasi berakhir. Silakan login kembali.');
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
                    ->with('success', 'PIN Sandi 6 digit berhasil dibuat. Anda dapat langsung mengaktifkan Authenticator (TOTP) atau melanjutkan ke Dashboard.');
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
            'title' => 'Buat PIN Sandi - PT Jatim Food Nusantara',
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
                ->with('error', 'Sesi verifikasi berakhir. Silakan login kembali.');
        }

        if ($this->request->getMethod() === 'POST') {
            return $this->attemptVerify($userId);
        }

        $totpEnabled     = ! empty($user['totp_enabled_at']) && ! empty($user['totp_secret_encrypted']);
        $hasPin          = ! empty($user['pin_hash']);
        $emailOtpEnabled = $this->auth->isEmailOtpEnabled();

        $rawMethod = $this->request->getGet('method');
        $method    = $rawMethod !== null ? strtolower(trim((string) $rawMethod)) : '';
        if ($method === 'otp') {
            $method = 'email_otp';
        }
        if ($method === '' || ! in_array($method, ['totp', 'pin', 'recovery', 'email_otp'], true)) {
            if ($totpEnabled) {
                $method = 'totp';
            } elseif ($hasPin) {
                $method = 'pin';
            } elseif ($emailOtpEnabled) {
                $method = 'email_otp';
            } else {
                $method = 'recovery';
            }
        }
        if ($method === 'totp' && ! $totpEnabled) {
            $method = $hasPin ? 'pin' : ($emailOtpEnabled ? 'email_otp' : 'recovery');
        }
        if ($method === 'pin' && ! $hasPin) {
            $method = $totpEnabled ? 'totp' : ($emailOtpEnabled ? 'email_otp' : 'recovery');
        }

        return view('auth/verify', [
            'title'                    => 'Verifikasi Login - PT Jatim Food Nusantara',
            'user'                     => $user,
            'method'                   => $method,
            'totpEnabled'              => $totpEnabled,
            'hasPin'                   => $hasPin,
            'emailOtpEnabled'          => $emailOtpEnabled,
            'maskedEmail'              => $this->auth->maskEmail((string) $user['email']),
            'otpTtlMinutes'            => $this->auth->getOtpTtlMinutes(),
            'otpCooldownSeconds'       => $this->auth->getOtpCooldownSeconds(),
            'initialCooldownRemaining' => $this->auth->getOtpCooldownRemaining($userId),
            'error'                    => session()->getFlashdata('error'),
            'success'                  => session()->getFlashdata('success'),
        ]);
    }

    private function attemptVerify(int $userId): RedirectResponse
    {
        $method   = strtolower((string) ($this->request->getPost('method') ?? 'pin'));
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

                return redirect()->to(site_url('login'))
                    ->with('error', $e->getMessage());
            }

            return redirect()->to(site_url('auth/verify?method=' . urlencode($method)))
                ->with('error', $e->getMessage());
        }

        $redirectTarget = $this->auth->sanitizeRedirectPath(session()->get('auth_pending_redirect'));
        $this->finalizeFullSession($result['session_data']);

        $targetUrl = $redirectTarget !== null
            ? site_url(ltrim($redirectTarget, '/'))
            : $this->dashboards->urlForRole((string) ($result['user']['role_code'] ?? ''));

        $response = redirect()->to($targetUrl);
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
        try {
            $userId = $this->auth->assertPendingStage($this->pendingSessionArray(), AuthService::STAGE_MFA_VERIFY);
        } catch (DomainValidationException $e) {
            $this->clearPendingSession();

            return $this->response->setStatusCode(401)->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'csrf'       => [
                    'name' => csrf_token(),
                    'hash' => csrf_hash(),
                ],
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

            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'              => 'error',
                'error_code'          => $e->getErrorCode(),
                'message'             => $e->getMessage(),
                'retry_after_seconds' => $retrySeconds,
                'csrf'                => [
                    'name' => csrf_token(),
                    'hash' => csrf_hash(),
                ],
            ]);
        }

        if (! empty($res['smtp_failed'])) {
            return $this->response->setStatusCode(503)->setJSON([
                'status'      => 'error',
                'error_code'  => 'VAL-007',
                'smtp_failed' => true,
                'message'     => $res['message'],
                'data'        => $res,
                'csrf'        => [
                    'name' => csrf_token(),
                    'hash' => csrf_hash(),
                ],
            ]);
        }

        return $this->response->setStatusCode(200)->setJSON([
            'status'  => 'success',
            'message' => $res['message'],
            'data'    => $res,
            'csrf'    => [
                'name' => csrf_token(),
                'hash' => csrf_hash(),
            ],
        ]);
    }

    public function verifyTotp(): RedirectResponse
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

        $code     = (string) ($this->request->getPost('code') ?? '');
        $remember = (bool) session()->get('auth_pending_remember');

        try {
            $result = $this->auth->verifyMfa($userId, 'totp', $code, $remember, $this->requestContext());
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                $this->clearPendingSession();

                return redirect()->to(site_url('login'))
                    ->with('error', $e->getMessage());
            }

            return redirect()->to(site_url('auth/verify?method=totp'))
                ->with('error', $e->getMessage());
        }

        $redirectTarget = $this->auth->sanitizeRedirectPath(session()->get('auth_pending_redirect'));
        $this->finalizeFullSession($result['session_data']);

        $targetUrl = $redirectTarget !== null
            ? site_url(ltrim($redirectTarget, '/'))
            : $this->dashboards->urlForRole((string) ($result['user']['role_code'] ?? ''));

        $response = redirect()->to($targetUrl);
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

    public function verifyOtp(): RedirectResponse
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

        $code     = (string) ($this->request->getPost('code') ?? '');
        $remember = (bool) session()->get('auth_pending_remember');

        try {
            $result = $this->auth->verifyMfa($userId, 'email_otp', $code, $remember, $this->requestContext());
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                $this->clearPendingSession();

                return redirect()->to(site_url('login'))
                    ->with('error', $e->getMessage());
            }

            return redirect()->to(site_url('auth/verify?method=email_otp'))
                ->with('error', $e->getMessage());
        }

        $redirectTarget = $this->auth->sanitizeRedirectPath(session()->get('auth_pending_redirect'));
        $this->finalizeFullSession($result['session_data']);

        $targetUrl = $redirectTarget !== null
            ? site_url(ltrim($redirectTarget, '/'))
            : $this->dashboards->urlForRole((string) ($result['user']['role_code'] ?? ''));

        $response = redirect()->to($targetUrl);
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
        }

        $flashType = ! empty($res['sent']) ? 'success' : 'error';

        return redirect()->to(site_url('auth/verify?method=email_otp'))
            ->with($flashType, $res['message']);
    }

    public function recoveryCode()
    {
        if ($this->isFullyLoggedIn()) {
            $codes = session()->getTempdata('auth_setup_recovery_codes');
            if (! is_array($codes) || $codes === []) {
                return redirect()->to($this->dashboards->urlForRole((string) session()->get('role_code')));
            }

            $postRedirect = $this->auth->sanitizeRedirectPath(session()->getTempdata('auth_post_setup_redirect'));
            session()->removeTempdata('auth_setup_recovery_codes');
            session()->removeTempdata('auth_post_setup_redirect');

            $dashboardUrl = $postRedirect !== null
                ? site_url(ltrim($postRedirect, '/'))
                : $this->dashboards->urlForRole((string) session()->get('role_code'));

            return view('auth/recovery_code', [
                'title'         => 'Simpan Kode Pemulihan - PT Jatim Food Nusantara',
                'recoveryCodes' => $codes,
                'dashboardUrl'  => $dashboardUrl,
            ]);
        }

        if ((string) session()->get('auth_pending_stage') === AuthService::STAGE_MFA_VERIFY) {
            if ($this->request->getMethod() === 'POST') {
                $userId = (int) session()->get('auth_pending_user_id');

                return $this->attemptVerify($userId);
            }

            return redirect()->to(site_url('auth/verify?method=recovery'));
        }

        return redirect()->to(site_url('login'));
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
            ->with('error', 'Login Google belum dipakai. Silakan masuk dengan username atau email dan kata sandi.');
    }

    public function googleCallback(): RedirectResponse
    {
        return redirect()->to(site_url('login'))
            ->with('error', 'Login Google belum dipakai. Silakan masuk dengan username atau email dan kata sandi.');
    }

    public function rememberLogin(): RedirectResponse
    {
        if ($this->isFullyLoggedIn()) {
            return redirect()->to($this->dashboards->urlForRole((string) session()->get('role_code')));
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
            return redirect()->to($this->dashboards->urlForRole((string) session()->get('role_code')))
                ->with('error', 'Gunakan tombol Keluar di kanan atas untuk keluar dari sistem.');
        }

        if ($this->hasValidPendingStage()) {
            return $this->redirectToPendingStage()
                ->with('error', 'Selesaikan verifikasi login atau kembali ke halaman masuk.');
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

        if ($session->get('is_dev_fallback') !== true && (ENVIRONMENT !== 'testing' || $session->get('session_token') !== null)) {
            $check = $this->auth->validateActiveSession($userId, (string) ($session->get('session_token') ?? ''));
            if (! $check['valid']) {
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
                    'last_activity',
                    'session_token',
                    'is_dev_fallback',
                ]);

                return false;
            }
        }

        return true;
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
}
