<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Core\Services\AuditLogService;

class AdminMasterFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $isAjax  = $request instanceof IncomingRequest && $request->isAJAX();

        if (!$session->get('is_logged_in') || !$session->get('mfa_verified')) {
            if ($isAjax) {
                return service('response')
                    ->setStatusCode(401)
                    ->setJSON([
                        'status'     => 'error',
                        'error_code' => 'VAL-009',
                        'message'    => 'Sesi berakhir karena tidak aktif. Silakan login kembali.',
                        'errors'     => [],
                    ]);
            }

            return redirect()->to('/login')->with('error', 'Sesi berakhir karena tidak aktif. Silakan login kembali.');
        }

        $roleCode = (string) $session->get('role_code');
        if ($roleCode !== 'admin_master') {
            (new AuditLogService())->record([
                'event_category' => 'SECURITY',
                'domain_code'    => 'SYS',
                'action'         => 'ACCESS_DENIED',
                'status'         => 'FAILED',
                'entity_type'    => 'admin_route',
                'entity_label'   => (string) $request->getUri()->getPath(),
                'payload'        => ['attempted_role' => $roleCode],
            ]);

            $msg = 'Anda tidak memiliki hak akses untuk aksi ini.';
            if ($isAjax) {
                return service('response')
                    ->setStatusCode(403)
                    ->setJSON([
                        'status'     => 'error',
                        'error_code' => 'VAL-014',
                        'message'    => $msg,
                        'errors'     => [],
                    ]);
            }

            return redirect()->to('/dashboard')->with('error', $msg);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Tidak ada aksi tambahan
    }
}
