<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AdminMasterFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $isAjax  = $request instanceof IncomingRequest && $request->isAJAX();

        if (! $session->get('user_id')) {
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

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi berakhir karena tidak aktif. Silakan login kembali.');
        }

        if ((string) $session->get('role_code') !== 'admin_master') {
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

            return redirect()->to(site_url('dashboard'))
                ->with('error', $msg);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null) {}
}
