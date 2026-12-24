<?php

declare(strict_types=1);

namespace Modules\Core\Controllers;

use App\Controllers\BaseController;
use App\Filters\LocaleFilter;
use App\Libraries\RoleDashboardService;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Cookie as CookieConfig;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\UserMfaRepositoryInterface;
use Modules\Core\Services\TotpService;

class AccountSecurityController extends BaseController
{
    private TotpService $totp;
    private UserMfaRepositoryInterface $userRepo;
    private RoleDashboardService $dashboards;

    public function __construct(
        ?TotpService $totp = null,
        ?UserMfaRepositoryInterface $userRepo = null,
        ?RoleDashboardService $dashboards = null
    ) {
        $this->totp       = $totp ?? Services::totpService();
        $this->userRepo   = $userRepo ?? Services::userMfaRepository();
        $this->dashboards = $dashboards ?? new RoleDashboardService();
    }

    public function index()
    {
        $userId = (int) (session()->get('user_id') ?? 0);
        $user   = $this->userRepo->findUserById($userId);

        if ($user === null) {
            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi berakhir karena tidak aktif. Silakan masuk kembali.');
        }

        $totpActive              = ! empty($user['totp_enabled_at']) && ! empty($user['totp_secret_encrypted']);
        $enrollment              = $totpActive ? null : $this->totp->getPendingEnrollment($userId);
        $isOnboarding            = $this->request->getGet('onboarding') === '1';
        $roleCode                = (string) ($user['role_code'] ?? session()->get('role_code') ?? '');
        $isAdminMaster           = $roleCode === 'admin_master';
        $authSvc                 = Services::authService();
        $activeRecoveryCodeCount = $isAdminMaster ? $authSvc->countActiveRecoveryCodes($userId) : 0;
        $lockScreenEnabled       = $authSvc->isLockScreenEnabled($user);
        $idleLockSeconds         = $authSvc->getIdleLockSeconds();
        $idleLockLabel           = $authSvc->formatIdleDurationLabel($idleLockSeconds);

        return view('account/security', [
            'title'                   => lang('Common.settings.meta_title'),
            'pageTitle'               => lang('Common.settings.page_title'),
            'domainCode'              => 'SYS',
            'activeMenu'              => '',
            'breadcrumbs'             => [
                ['label' => lang('Nav.topbar.dashboard'), 'url' => $this->dashboards->urlForRole($roleCode)],
                ['label' => lang('Common.settings.page_title')],
            ],
            'user'                    => $user,
            'hasPin'                  => ! empty($user['pin_hash']),
            'totpActive'              => $totpActive,
            'enrollment'              => $enrollment,
            'isOnboarding'            => $isOnboarding,
            'isAdminMaster'           => $isAdminMaster,
            'activeRecoveryCodeCount' => $activeRecoveryCodeCount,
            'lockScreenEnabled'       => $lockScreenEnabled,
            'idleLockLabel'           => $idleLockLabel,
            'totpTiming'              => $this->totp->getTimingMeta(),
            'dashboardUrl'            => $this->dashboards->urlForRole($roleCode),
            'activeLocale'            => ui_locale(),
        ]);
    }

    public function startTotp(): RedirectResponse
    {
        $userId = (int) (session()->get('user_id') ?? 0);
        $query  = $this->request->getPost('onboarding') === '1' ? '?onboarding=1' : '';

        try {
            $this->totp->beginEnrollment($userId);

            return redirect()->to(site_url('account/security' . $query))
                ->with('info', 'Pindai kode QR di aplikasi Authenticator Anda, lalu masukkan kode 6 digit untuk mengaktifkan.');
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('account/security' . $query))
                ->with('error', $e->getMessage());
        }
    }

    public function confirmTotp(): ResponseInterface
    {
        $startedAt  = microtime(true);
        $isAjax     = $this->request->isAJAX() || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json');
        $userId     = (int) (session()->get('user_id') ?? 0);
        $code       = (string) ($this->request->getPost('code') ?? '');
        $query      = $this->request->getPost('onboarding') === '1' ? '?onboarding=1' : '';
        $totpTiming = $this->totp->getTimingMeta();

        try {
            $this->totp->confirmEnrollment(
                $userId,
                $code,
                $this->request->getIPAddress(),
                (string) $this->request->getUserAgent()->getAgentString()
            );

            $targetUrl = site_url('account/security' . $query);
            $msg       = 'Authenticator (TOTP) berhasil diaktifkan pada akun Anda.';
            if ($isAjax) {
                $csrfHash = csrf_hash();

                return $this->response->setStatusCode(200)
                    ->setHeader('X-CSRF-TOKEN', $csrfHash)
                    ->setJSON(array_merge($totpTiming, [
                        'status'             => 'success',
                        'message'            => $msg,
                        'redirect_url'       => $targetUrl,
                        'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                        'csrf_hash'          => $csrfHash,
                        'csrf'               => ['name' => csrf_token(), 'hash' => $csrfHash],
                    ]));
            }

            return redirect()->to($targetUrl)->with('success', $msg);
        } catch (DomainValidationException $e) {
            if ($isAjax) {
                $csrfHash = csrf_hash();

                return $this->response->setStatusCode($e->getHttpStatus())
                    ->setHeader('X-CSRF-TOKEN', $csrfHash)
                    ->setJSON(array_merge($totpTiming, [
                        'status'             => 'error',
                        'error_code'         => $e->getErrorCode(),
                        'message'            => $e->getMessage(),
                        'server_duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                        'csrf_hash'          => $csrfHash,
                        'csrf'               => ['name' => csrf_token(), 'hash' => $csrfHash],
                    ]));
            }

            return redirect()->to(site_url('account/security' . $query))
                ->with('error', $e->getMessage());
        }
    }

    public function regenerateRecoveryCodes(): ResponseInterface
    {
        $isAjax = $this->request->isAJAX() || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json');
        $userId = (int) (session()->get('user_id') ?? 0);

        try {
            $result = Services::authService()->regenerateRecoveryCodes($userId, [
                'ip_address' => $this->request->getIPAddress(),
                'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
            ]);

            if ($isAjax) {
                $csrfHash = csrf_hash();

                return $this->response->setStatusCode(200)
                    ->setHeader('X-CSRF-TOKEN', $csrfHash)
                    ->setJSON([
                        'status'         => 'success',
                        'message'        => 'Kode Pemulihan baru berhasil dibuat.',
                        'recovery_codes' => $result['recovery_codes'],
                        'csrf_hash'      => $csrfHash,
                        'csrf'           => ['name' => csrf_token(), 'hash' => $csrfHash],
                    ]);
            }

            return redirect()->to(site_url('account/security'))
                ->with('success', 'Kode Pemulihan baru berhasil dibuat. Segera catat dan simpan di tempat aman.')
                ->with('new_recovery_codes', $result['recovery_codes']);
        } catch (DomainValidationException $e) {
            if ($isAjax) {
                $csrfHash = csrf_hash();

                return $this->response->setStatusCode($e->getHttpStatus())
                    ->setHeader('X-CSRF-TOKEN', $csrfHash)
                    ->setJSON([
                        'status'     => 'error',
                        'error_code' => $e->getErrorCode(),
                        'message'    => $e->getMessage(),
                        'csrf_hash'  => $csrfHash,
                        'csrf'       => ['name' => csrf_token(), 'hash' => $csrfHash],
                    ]);
            }

            if ($e->getHttpStatus() === 403) {
                return $this->response->setStatusCode(403)
                    ->setContentType('text/html', 'utf-8')
                    ->setBody('<h1>403 — Akses Ditolak</h1><p>' . esc($e->getMessage()) . '</p>');
            }

            return redirect()->to(site_url('account/security'))
                ->with('error', $e->getMessage());
        }
    }

    public function cancelTotp(): RedirectResponse
    {
        $this->totp->cancelEnrollment();
        $query = $this->request->getPost('onboarding') === '1' ? '?onboarding=1' : '';

        return redirect()->to(site_url('account/security' . $query))
            ->with('info', 'Aktivasi Authenticator dibatalkan.');
    }

    public function disableTotp(): RedirectResponse
    {
        $userId          = (int) (session()->get('user_id') ?? 0);
        $currentPassword = (string) ($this->request->getPost('current_password') ?? '');

        try {
            $this->totp->disableTotpBySelf(
                $userId,
                $currentPassword,
                $this->request->getIPAddress(),
                (string) $this->request->getUserAgent()->getAgentString()
            );

            return redirect()->to(site_url('account/security'))
                ->with('success', 'Authenticator (TOTP) berhasil dinonaktifkan dari akun Anda.');
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('account/security'))
                ->with('error', $e->getMessage());
        }
    }

    public function updateLockScreen(): RedirectResponse
    {
        $userId = (int) (session()->get('user_id') ?? 0);
        $raw    = $this->request->getPost('lock_screen_enabled');

        if (! in_array($raw, ['0', '1', 0, 1], true)) {
            return redirect()->to(site_url('account/security'))
                ->with('error', 'Pilihan status kunci layar otomatis tidak valid.');
        }

        $enabled = ((string) $raw) === '1';

        try {
            $authSvc = Services::authService();
            $result  = $authSvc->updateLockScreenSetting($userId, $enabled, [
                'ip_address' => $this->request->getIPAddress(),
                'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
            ]);

            session()->set([
                'lock_screen_enabled' => $result['lock_screen_enabled'],
                'screen_locked'       => false,
                'last_activity'       => time(),
            ]);
            session()->remove(['locked_at', 'lock_return_url']);

            $label   = $authSvc->formatIdleDurationLabel($authSvc->getIdleLockSeconds());
            $message = $result['lock_screen_enabled']
                ? "Kunci layar otomatis (Lock Screen) setelah {$label} tidak aktif telah diaktifkan."
                : 'Kunci layar otomatis (Lock Screen) telah dinonaktifkan. Batas sesi masuk maksimal 1 hari tetap berlaku.';

            return redirect()->to(site_url('account/security'))
                ->with('success', $message);
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('account/security'))
                ->with('error', $e->getMessage());
        }
    }

    public function updatePin(): ResponseInterface
    {
        $isAjax          = $this->request->isAJAX() || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json');
        $userId          = (int) (session()->get('user_id') ?? 0);
        $currentPin      = trim((string) ($this->request->getPost('current_pin') ?? $this->request->getPost('current_password') ?? ''));
        $newPin          = trim((string) ($this->request->getPost('new_pin') ?? ''));
        $confirmPin      = trim((string) ($this->request->getPost('confirm_pin') ?? ''));

        try {
            $result = Services::authService()->changePinBySelf(
                $userId,
                $currentPin,
                $newPin,
                $confirmPin,
                $this->request->getIPAddress(),
                (string) $this->request->getUserAgent()->getAgentString()
            );

            session()->set('last_activity', time());

            $message = 'PIN berhasil diperbarui.';
            if ($isAjax) {
                $csrfHash = csrf_hash();

                return $this->response->setStatusCode(200)
                    ->setHeader('X-CSRF-TOKEN', $csrfHash)
                    ->setJSON([
                        'status'     => 'success',
                        'message'    => $message,
                        'pin_set_at' => $result['pin_set_at'],
                        'csrf_hash'  => $csrfHash,
                        'csrf'       => ['name' => csrf_token(), 'hash' => $csrfHash],
                    ]);
            }

            return redirect()->to(site_url('account/security'))
                ->with('success', $message);
        } catch (DomainValidationException $e) {
            if ($isAjax) {
                $csrfHash = csrf_hash();

                return $this->response->setStatusCode($e->getHttpStatus())
                    ->setHeader('X-CSRF-TOKEN', $csrfHash)
                    ->setJSON([
                        'status'    => 'error',
                        'message'   => $e->getMessage(),
                        'csrf_hash' => $csrfHash,
                        'csrf'      => ['name' => csrf_token(), 'hash' => $csrfHash],
                    ]);
            }

            return redirect()->to(site_url('account/security'))
                ->with('error', $e->getMessage());
        }
    }

    public function updateLocale(): RedirectResponse
    {
        $rawLocale = strtolower(trim((string) ($this->request->getPost('ui_locale') ?? '')));

        if (! LocaleFilter::isSupported($rawLocale)) {
            return redirect()->to(site_url('account/security#bahasa-antarmuka'))
                ->with('error', lang('Common.language.invalid_error'));
        }

        session()->set(LocaleFilter::SESSION_KEY, $rawLocale);
        LocaleFilter::applyLocale($rawLocale, $this->request);

        $cookieConfig = config(CookieConfig::class);
        $isHttps      = $this->request->isSecure()
            || strtolower((string) $this->request->getHeaderLine('X-Forwarded-Proto')) === 'https'
            || $cookieConfig->secure;

        $localeCookie = (new Cookie(LocaleFilter::COOKIE_NAME, $rawLocale, [
            'expires'  => time() + LocaleFilter::COOKIE_TTL,
            'path'     => '/',
            'domain'   => $cookieConfig->domain,
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => Cookie::SAMESITE_LAX,
            'raw'      => false,
        ]))->withPrefix('');

        $languageLabel = lang('Common.language.option_' . $rawLocale . '_title');
        $toastMessage  = lang('Common.language.saved_toast', ['language' => $languageLabel]);

        return redirect()->to(site_url('account/security#bahasa-antarmuka'))
            ->setCookie($localeCookie)
            ->with('success', $toastMessage);
    }
}
