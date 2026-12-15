<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

class AuthController extends BaseController
{
    public function me(): ResponseInterface
    {
        return $this->response->setJSON([
            'data' => [
                'id' => (int) session()->get('user_id'),
                'full_name' => session()->get('full_name'),
                'username' => session()->get('username'),
                'email' => session()->get('email'),
                'role_code' => session()->get('role_code'),
                'role_name' => session()->get('role_name'),
                'domain_code' => session()->get('domain_code'),
                'permissions' => session()->get('permissions') ?? [],
            ],
        ]);
    }
}
