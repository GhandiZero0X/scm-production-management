<?php

namespace App\Controllers;

use App\Libraries\RoleDashboardService;
use App\Models\Core\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

class Home extends BaseController
{
    public function index(): RedirectResponse
    {
        if (session()->get('user_id')) {
            return redirect()->to((new RoleDashboardService())->urlForRole(session()->get('role_code')));
        }

        $pendingUserId = (int) session()->get('pending_user_id');
        $pendingSince = (int) session()->get('pending_since');
        if ($pendingUserId > 0 && $pendingSince > 0 && time() - $pendingSince <= 900) {
            try {
                $user = (new UserModel())->findWithRole($pendingUserId);
            } catch (Throwable) {
                $user = null;
            }

            if ($user !== null && in_array($user['is_active'], [true, 1, '1', 't', 'true'], true)) {
                if (empty($user['pin_hash']) || empty($user['first_login_completed_at'])) {
                    return redirect()->to(site_url('auth/create-pin'));
                }

                return redirect()->to(site_url('auth/verify'));
            }
        }

        return redirect()->to(site_url('login'));
    }
}
