<?php

declare(strict_types=1);

namespace Modules\Core\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RoleDashboardService;
use CodeIgniter\HTTP\RedirectResponse;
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
                ->with('error', 'Sesi berakhir karena tidak aktif. Silakan login kembali.');
        }

        $totpActive   = ! empty($user['totp_enabled_at']) && ! empty($user['totp_secret_encrypted']);
        $enrollment   = $totpActive ? null : $this->totp->getPendingEnrollment($userId);
        $isOnboarding = $this->request->getGet('onboarding') === '1';
        $roleCode     = (string) ($user['role_code'] ?? session()->get('role_code') ?? '');

        return view('account/security', [
            'title'        => 'Keamanan Akun — PT Jatim Food Nusantara',
            'pageTitle'    => 'Keamanan Akun',
            'domainCode'   => 'SYS',
            'activeMenu'   => '',
            'breadcrumbs'  => [
                ['label' => 'Dashboard', 'url' => $this->dashboards->urlForRole($roleCode)],
                ['label' => 'Keamanan Akun'],
            ],
            'user'         => $user,
            'hasPin'       => ! empty($user['pin_hash']),
            'totpActive'   => $totpActive,
            'enrollment'   => $enrollment,
            'isOnboarding' => $isOnboarding,
            'dashboardUrl' => $this->dashboards->urlForRole($roleCode),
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

    public function confirmTotp(): RedirectResponse
    {
        $userId = (int) (session()->get('user_id') ?? 0);
        $code   = (string) ($this->request->getPost('code') ?? '');
        $query  = $this->request->getPost('onboarding') === '1' ? '?onboarding=1' : '';

        try {
            $this->totp->confirmEnrollment(
                $userId,
                $code,
                $this->request->getIPAddress(),
                (string) $this->request->getUserAgent()->getAgentString()
            );

            return redirect()->to(site_url('account/security' . $query))
                ->with('success', 'Authenticator (TOTP) berhasil diaktifkan pada akun Anda.');
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('account/security' . $query))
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
}
