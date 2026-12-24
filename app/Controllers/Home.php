<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\RoleDashboardService;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Services;
use Modules\Core\Services\AuthService;
use Throwable;

class Home extends BaseController
{
    public function index(): RedirectResponse
    {
        if (
            (int) (session()->get('user_id') ?? 0) > 0
            && session()->get('is_logged_in') === true
            && session()->get('mfa_verified') === true
        ) {
            if (session()->get('screen_locked') === true) {
                return redirect()->to(site_url('auth/lock-screen'));
            }

            return redirect()->to((new RoleDashboardService())->urlForRole((string) session()->get('role_code')));
        }

        $pendingUserId = (int) (session()->get('auth_pending_user_id') ?? 0);
        $pendingStage  = (string) (session()->get('auth_pending_stage') ?? '');
        $expiresAt     = (int) (session()->get('auth_pending_expires_at') ?? 0);

        if ($pendingUserId > 0 && $expiresAt > time()) {
            try {
                $user = Services::authService()->getPendingUser($pendingUserId);
            } catch (Throwable) {
                $user = null;
            }

            if ($user !== null) {
                if ($pendingStage === AuthService::STAGE_SETUP_PIN || Services::authService()->needsFirstLoginPinSetup($user)) {
                    return redirect()->to(site_url('auth/create-pin'));
                }

                return redirect()->to(site_url('auth/verify'));
            }
        }

        return redirect()->to(site_url('login'));
    }
}
