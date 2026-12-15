<?php

namespace App\Filters;

use App\Libraries\RoleDashboardService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();

        if (! $session->get('user_id')) {
            $remember = $request->getCookie('jfn_remember');
            if (is_string($remember) && $remember !== '') {
                return redirect()->to(site_url('auth/remember'));
            }

            return redirect()->to(site_url('login'));
        }

        $lastActivity = (int) $session->get('last_activity');
        if ($lastActivity > 0 && time() - $lastActivity > 1800) {
            $session->destroy();

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi berakhir karena 30 menit tidak aktif. Silakan masuk lagi.');
        }

        $session->set('last_activity', time());

        if (! empty($arguments)) {
            $permissions = $session->get('permissions') ?? [];
            foreach ($arguments as $permission) {
                if (! in_array($permission, $permissions, true)) {
                    return redirect()->to((new RoleDashboardService())->urlForRole($session->get('role_code')))
                        ->with('error', 'Anda tidak punya hak akses ke halaman itu.');
                }
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
