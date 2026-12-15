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

        $isApi = str_starts_with(trim($request->getPath(), '/'), 'api/v1/');
        if (! $session->get('user_id')) {
            if ($isApi) {
                return service('response')->setStatusCode(401)->setJSON(['message' => 'Belum login.', 'errors' => ['Belum login.']]);
            }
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
            $any = ($arguments[0] ?? '') === 'any';
            $required = $any ? array_slice($arguments, 1) : $arguments;
            $allowed = $any
                ? array_intersect($required, $permissions) !== []
                : array_diff($required, $permissions) === [];
            if (! $allowed) {
                if ($isApi) {
                    return service('response')->setStatusCode(403)->setJSON(['message' => 'Anda tidak punya hak akses.', 'errors' => ['Anda tidak punya hak akses.']]);
                }
                return redirect()->to((new RoleDashboardService())->urlForRole($session->get('role_code')))
                    ->with('error', 'Anda tidak punya hak akses ke halaman itu.');
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
