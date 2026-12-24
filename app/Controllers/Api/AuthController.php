<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\RoleDashboardService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Services\AuthService;
use Modules\Core\Traits\ApiResponseTrait;

class AuthController extends BaseController
{
    use ApiResponseTrait;

    private AuthService $auth;
    private RoleDashboardService $dashboards;

    public function __construct(?AuthService $auth = null, ?RoleDashboardService $dashboards = null)
    {
        $this->auth       = $auth ?? Services::authService();
        $this->dashboards = $dashboards ?? new RoleDashboardService();
    }

    public function login(): ResponseInterface
    {
        try {
            $input    = $this->readInput();
            $identity = trim((string) ($input['username'] ?? $input['identity'] ?? ''));
            $password = (string) ($input['password'] ?? '');
            $remember = filter_var($input['remember'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $result = $this->auth->attemptCredentialLogin($identity, $password, $remember, $this->requestContext());

            $session = session();
            $session->regenerate(true);
            $session->set($result['pending_session']);

            $totpEnabled = ! empty($result['user']['totp_enabled_at']) && ! empty($result['user']['totp_secret_encrypted']);
            $hasPin      = ! empty($result['user']['pin_hash']);
            $totpTiming  = Services::totpService()->getTimingMeta();
            $roleCode    = (string) $result['user']['role_code'];

            return $this->jsonSuccess([
                'next_stage'                    => $result['stage'],
                'is_logged_in'                  => false,
                'mfa_verified'                  => false,
                'totp_enabled'                  => $totpEnabled,
                'has_pin'                       => $hasPin,
                'email_otp_enabled'             => $result['email_otp_enabled'],
                'can_use_recovery'              => $this->auth->isRecoveryCodeAllowedForRole($roleCode),
                'otp_ttl_seconds'               => $this->auth->getOtpTtlSeconds(),
                'server_now_unix'               => $totpTiming['server_now_unix'],
                'totp_period_remaining_seconds' => $totpTiming['totp_period_remaining_seconds'],
                'totp_max_window_seconds'       => $totpTiming['totp_max_window_seconds'],
                'user'                          => [
                    'id'        => (int) $result['user']['id'],
                    'username'  => (string) $result['user']['username'],
                    'full_name' => (string) $result['user']['full_name'],
                    'role_code' => $roleCode,
                ],
            ], 'Kredensial valid. Silakan lanjutkan verifikasi keamanan.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    public function setupPin(): ResponseInterface
    {
        try {
            $session = session();
            $userId  = $this->auth->assertPendingStage([
                'auth_pending_user_id'    => $session->get('auth_pending_user_id'),
                'auth_pending_stage'      => $session->get('auth_pending_stage'),
                'auth_pending_expires_at' => $session->get('auth_pending_expires_at'),
            ], AuthService::STAGE_SETUP_PIN);

            $input           = $this->readInput();
            $pin             = (string) ($input['pin'] ?? '');
            $pinConfirmation = (string) ($input['pin_confirmation'] ?? $input['pin_confirm'] ?? '');
            $remember        = (bool) ($session->get('auth_pending_remember') ?? false);

            $result = $this->auth->completeFirstLoginPinSetup(
                $userId,
                $pin,
                $pinConfirmation,
                $remember,
                $this->requestContext()
            );

            $session->regenerate(true);
            $session->remove(['auth_pending_user_id', 'auth_pending_stage', 'auth_pending_remember', 'auth_pending_expires_at', 'auth_pending_redirect']);
            $session->set($result['session_data']);

            $roleCode = (string) ($result['user']['role_code'] ?? '');

            return $this->jsonSuccess([
                'is_logged_in'   => true,
                'mfa_verified'   => true,
                'recovery_codes' => $result['recovery_codes'],
                'dashboard_path' => $this->dashboards->pathForRole($roleCode),
                'dashboard_url'  => $this->dashboards->urlForRole($roleCode),
            ], 'PIN berhasil dibuat dan proses masuk selesai.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    public function verify(): ResponseInterface
    {
        try {
            $session = session();
            $userId  = $this->auth->assertPendingStage([
                'auth_pending_user_id'    => $session->get('auth_pending_user_id'),
                'auth_pending_stage'      => $session->get('auth_pending_stage'),
                'auth_pending_expires_at' => $session->get('auth_pending_expires_at'),
            ], AuthService::STAGE_MFA_VERIFY);

            $input    = $this->readInput();
            $method   = (string) ($input['method'] ?? 'pin');
            $code     = (string) ($input['code'] ?? '');
            $remember = (bool) ($session->get('auth_pending_remember') ?? false);

            $result = $this->auth->verifyMfa($userId, $method, $code, $remember, $this->requestContext());

            $session->regenerate(true);
            $session->remove(['auth_pending_user_id', 'auth_pending_stage', 'auth_pending_remember', 'auth_pending_expires_at', 'auth_pending_redirect']);
            $session->set($result['session_data']);

            $roleCode = (string) ($result['user']['role_code'] ?? '');

            return $this->jsonSuccess([
                'is_logged_in'   => true,
                'mfa_verified'   => true,
                'method'         => $result['method'],
                'dashboard_path' => $this->dashboards->pathForRole($roleCode),
                'dashboard_url'  => $this->dashboards->urlForRole($roleCode),
            ], 'Verifikasi MFA berhasil.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    public function sendOtp(): ResponseInterface
    {
        $startedAt = microtime(true);

        try {
            $session = session();
            $userId  = $this->auth->assertPendingStage([
                'auth_pending_user_id'    => $session->get('auth_pending_user_id'),
                'auth_pending_stage'      => $session->get('auth_pending_stage'),
                'auth_pending_expires_at' => $session->get('auth_pending_expires_at'),
            ], AuthService::STAGE_MFA_VERIFY);

            $result = $this->auth->resendOtpForPendingUser($userId, $this->requestContext());
            $result['server_now_unix']    = (int) ($result['server_now_unix'] ?? time());
            $result['server_duration_ms'] = (int) round((microtime(true) - $startedAt) * 1000);

            if (! empty($result['smtp_failed'])) {
                return $this->jsonError(
                    $result['message'],
                    'VAL-007',
                    503,
                    ['smtp_failed' => ['true']]
                );
            }

            return $this->jsonSuccess($result, $result['message'], 200, 'SYS');
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                session()->remove(['auth_pending_user_id', 'auth_pending_stage', 'auth_pending_remember', 'auth_pending_expires_at', 'auth_pending_redirect']);
            }

            return $this->handleApiException($e);
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    public function verifyTotp(): ResponseInterface
    {
        $startedAt = microtime(true);

        try {
            $session = session();
            $userId  = $this->auth->assertPendingStage([
                'auth_pending_user_id'    => $session->get('auth_pending_user_id'),
                'auth_pending_stage'      => $session->get('auth_pending_stage'),
                'auth_pending_expires_at' => $session->get('auth_pending_expires_at'),
            ], AuthService::STAGE_MFA_VERIFY);

            $input    = $this->readInput();
            $code     = (string) ($input['code'] ?? $input['totp'] ?? $input['totp_code'] ?? '');
            $remember = (bool) ($session->get('auth_pending_remember') ?? false);

            $result = $this->auth->verifyMfa($userId, 'totp', $code, $remember, $this->requestContext());

            $session->regenerate(true);
            $session->remove(['auth_pending_user_id', 'auth_pending_stage', 'auth_pending_remember', 'auth_pending_expires_at', 'auth_pending_redirect']);
            $session->set($result['session_data']);

            $roleCode   = (string) ($result['user']['role_code'] ?? '');
            $totpTiming = Services::totpService()->getTimingMeta();

            return $this->jsonSuccess([
                'is_logged_in'                  => true,
                'mfa_verified'                  => true,
                'method'                        => $result['method'],
                'server_now_unix'               => $totpTiming['server_now_unix'],
                'totp_period_remaining_seconds' => $totpTiming['totp_period_remaining_seconds'],
                'server_duration_ms'            => (int) round((microtime(true) - $startedAt) * 1000),
                'dashboard_path'                => $this->dashboards->pathForRole($roleCode),
                'dashboard_url'                 => $this->dashboards->urlForRole($roleCode),
            ], 'Verifikasi Authenticator (TOTP) berhasil.', 200, 'SYS');
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                session()->remove(['auth_pending_user_id', 'auth_pending_stage', 'auth_pending_remember', 'auth_pending_expires_at', 'auth_pending_redirect']);
            }

            return $this->handleApiException($e);
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    public function verifyOtp(): ResponseInterface
    {
        $startedAt = microtime(true);

        try {
            $session = session();
            $userId  = $this->auth->assertPendingStage([
                'auth_pending_user_id'    => $session->get('auth_pending_user_id'),
                'auth_pending_stage'      => $session->get('auth_pending_stage'),
                'auth_pending_expires_at' => $session->get('auth_pending_expires_at'),
            ], AuthService::STAGE_MFA_VERIFY);

            $input    = $this->readInput();
            $code     = (string) ($input['code'] ?? $input['otp'] ?? $input['otp_code'] ?? '');
            $remember = (bool) ($session->get('auth_pending_remember') ?? false);

            $result = $this->auth->verifyMfa($userId, 'email_otp', $code, $remember, $this->requestContext());

            $session->regenerate(true);
            $session->remove(['auth_pending_user_id', 'auth_pending_stage', 'auth_pending_remember', 'auth_pending_expires_at', 'auth_pending_redirect']);
            $session->set($result['session_data']);

            $roleCode = (string) ($result['user']['role_code'] ?? '');

            return $this->jsonSuccess([
                'is_logged_in'       => true,
                'mfa_verified'       => true,
                'method'             => $result['method'],
                'server_now_unix'    => time(),
                'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'dashboard_path'     => $this->dashboards->pathForRole($roleCode),
                'dashboard_url'      => $this->dashboards->urlForRole($roleCode),
            ], 'Verifikasi Email OTP berhasil.', 200, 'SYS');
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                session()->remove(['auth_pending_user_id', 'auth_pending_stage', 'auth_pending_remember', 'auth_pending_expires_at', 'auth_pending_redirect']);
            }

            return $this->handleApiException($e);
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    public function verifyRecovery(): ResponseInterface
    {
        $startedAt = microtime(true);

        try {
            $session = session();
            $userId  = $this->auth->assertPendingStage([
                'auth_pending_user_id'    => $session->get('auth_pending_user_id'),
                'auth_pending_stage'      => $session->get('auth_pending_stage'),
                'auth_pending_expires_at' => $session->get('auth_pending_expires_at'),
            ], AuthService::STAGE_MFA_VERIFY);

            $input    = $this->readInput();
            $code     = (string) ($input['code'] ?? $input['recovery_code'] ?? '');
            $remember = (bool) ($session->get('auth_pending_remember') ?? false);

            $result = $this->auth->verifyMfa($userId, 'recovery', $code, $remember, $this->requestContext());

            $session->regenerate(true);
            $session->remove(['auth_pending_user_id', 'auth_pending_stage', 'auth_pending_remember', 'auth_pending_expires_at', 'auth_pending_redirect']);
            $session->set($result['session_data']);

            $roleCode = (string) ($result['user']['role_code'] ?? '');

            return $this->jsonSuccess([
                'is_logged_in'       => true,
                'mfa_verified'       => true,
                'method'             => $result['method'],
                'server_now_unix'    => time(),
                'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'dashboard_path'     => $this->dashboards->pathForRole($roleCode),
                'dashboard_url'      => $this->dashboards->urlForRole($roleCode),
            ], 'Verifikasi Kode Pemulihan berhasil.', 200, 'SYS');
        } catch (DomainValidationException $e) {
            if ($e->getErrorCode() === 'VAL-007c') {
                session()->remove(['auth_pending_user_id', 'auth_pending_stage', 'auth_pending_remember', 'auth_pending_expires_at', 'auth_pending_redirect']);
            }

            return $this->handleApiException($e);
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    public function logout(): ResponseInterface
    {
        try {
            $session     = session();
            $sessionUser = [
                'user_id'       => (int) ($session->get('user_id') ?? 0),
                'username'      => (string) ($session->get('username') ?? ''),
                'role_code'     => (string) ($session->get('role_code') ?? ''),
                'session_token' => (string) ($session->get('session_token') ?? ''),
            ];
            $rememberCookie = $this->request->getCookie('jfn_remember');

            $this->auth->logout(
                $sessionUser['user_id'] > 0 ? $sessionUser : null,
                is_string($rememberCookie) ? $rememberCookie : null,
                $this->requestContext()
            );

            $_SESSION = [];
            $session->destroy();

            return $this->jsonSuccess(null, 'Berhasil keluar.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    public function me(): ResponseInterface
    {
        $roleCode = session()->get('role_code');

        return $this->jsonSuccess([
            'id'             => (int) session()->get('user_id'),
            'full_name'      => session()->get('full_name'),
            'username'       => session()->get('username'),
            'email'          => session()->get('email'),
            'role_code'      => $roleCode,
            'role_name'      => session()->get('role_name'),
            'domain_code'    => session()->get('domain_code'),
            'permissions'    => session()->get('permissions') ?? [],
            'dashboard_path' => $this->dashboards->pathForRole($roleCode),
            'dashboard_url'  => $this->dashboards->urlForRole($roleCode),
        ], 'Operasi berhasil diproses.', 200, 'SYS');
    }

    /**
     * @return array<string, mixed>
     */
    private function readInput(): array
    {
        $raw = (string) $this->request->getBody();
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $post = $this->request->getPost();

        return is_array($post) ? $post : [];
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
}
