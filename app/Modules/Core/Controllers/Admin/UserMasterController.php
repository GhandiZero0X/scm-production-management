<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\UserRepository;
use Modules\Core\Services\CoreCsvExportService;
use Modules\Core\Services\UserMasterService;

class UserMasterController extends BaseController
{
    private UserRepository $repo;
    private UserMasterService $service;
    private CoreCsvExportService $csvExport;

    public function __construct(
        ?UserRepository $repo = null,
        ?UserMasterService $service = null,
        ?CoreCsvExportService $csvExport = null
    ) {
        $this->repo      = $repo ?? new UserRepository();
        $this->service   = $service ?? Services::userMaster();
        $this->csvExport = $csvExport ?? Services::coreCsvExport();
    }

    public function index()
    {
        $filters = [
            'q'       => trim((string) $this->request->getGet('q')),
            'role_id' => trim((string) $this->request->getGet('role_id')),
            'status'  => trim((string) $this->request->getGet('status')),
        ];

        return view('admin/users/index', [
            'title'       => lang('Admin.users.page_title'),
            'pageTitle'   => lang('Admin.users.title'),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_users',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.access_users'), 'url' => site_url('admin/users')],
                ['label' => lang('Nav.items.admin_users')],
            ],
            'users'   => $this->repo->searchUsers($filters),
            'roles'   => $this->repo->getAllRoles(),
            'stats'   => $this->repo->getStats(),
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        return view('admin/users/form', [
            'title'       => lang('Admin.users.create_page_title'),
            'pageTitle'   => lang('Admin.users.create_title'),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_users',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.access_users'), 'url' => site_url('admin/users')],
                ['label' => lang('Nav.items.admin_users'), 'url' => site_url('admin/users')],
                ['label' => lang('Admin.users.add_btn')],
            ],
            'mode'  => 'create',
            'user'  => null,
            'roles' => $this->repo->getAllRoles(),
        ]);
    }

    public function store()
    {
        $rules = [
            'full_name'        => 'required|max_length[100]',
            'username'         => 'required|alpha_dash|min_length[4]|max_length[50]|is_unique[users.username]',
            'email'            => 'required|valid_email|max_length[120]|is_unique[users.email]',
            'role_id'          => 'required|is_not_unique[roles.id]',
            'password'         => 'required|min_length[8]',
            'password_confirm' => 'required|matches[password]',
        ];

        $messages = [
            'full_name'        => ['required' => lang('Admin.users.val_full_name_req')],
            'username'         => ['required' => lang('Admin.users.val_username_req'), 'is_unique' => lang('Admin.users.val_username_unique')],
            'email'            => ['required' => lang('Admin.users.val_email_req'), 'is_unique' => lang('Admin.users.val_email_unique')],
            'role_id'          => ['required' => lang('Admin.users.val_role_req'), 'is_not_unique' => lang('Admin.users.val_role_invalid')],
            'password'         => ['required' => lang('Admin.users.val_password_req'), 'min_length' => lang('Admin.users.val_password_min')],
            'password_confirm' => ['matches' => lang('Admin.users.val_password_confirm')],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $result = $this->service->createUser($this->request->getPost());

            $redirect = redirect()->to(site_url('admin/users'))
                ->with('success', lang('Admin.users.flash_created'));

            if ($result['recovery_codes'] !== []) {
                $redirect->with('new_recovery_codes', $result['recovery_codes']);
            }

            return $redirect;
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $user = $this->repo->findById($id);
        if ($user === null) {
            return redirect()->to(site_url('admin/users'))->with('error', lang('Admin.users.flash_not_found'));
        }

        $targetIsAdminMaster = ((string) ($user['role_code'] ?? '')) === 'admin_master';
        $activeRecoveryCodes = $targetIsAdminMaster
            ? Services::authService()->countActiveRecoveryCodes($id)
            : 0;

        return view('admin/users/form', [
            'title'       => lang('Admin.users.edit_meta_title', ['name' => (string) $user['full_name']]),
            'pageTitle'   => lang('Admin.users.edit_page_title', ['name' => (string) $user['full_name']]),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_users',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.access_users'), 'url' => site_url('admin/users')],
                ['label' => lang('Nav.items.admin_users'), 'url' => site_url('admin/users')],
                ['label' => lang('Admin.users.edit_title')],
            ],
            'mode'                => 'edit',
            'user'                => $user,
            'roles'               => $this->repo->getAllRoles(),
            'activeRecoveryCodes' => $activeRecoveryCodes,
        ]);
    }

    public function update(int $id)
    {
        $rules = [
            'full_name'        => 'required|max_length[100]',
            'email'            => "required|valid_email|max_length[120]|is_unique[users.email,id,{$id}]",
            'role_id'          => 'required|is_not_unique[roles.id]',
            'password'         => 'permit_empty|min_length[8]',
            'password_confirm' => 'matches[password]',
        ];

        $messages = [
            'full_name'        => ['required' => lang('Admin.users.val_full_name_req')],
            'email'            => ['required' => lang('Admin.users.val_email_req'), 'is_unique' => lang('Admin.users.val_email_unique')],
            'role_id'          => ['required' => lang('Admin.users.val_role_req'), 'is_not_unique' => lang('Admin.users.val_role_invalid')],
            'password'         => ['min_length' => lang('Admin.users.val_password_min')],
            'password_confirm' => ['matches' => lang('Admin.users.val_password_confirm')],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateUser($id, $this->request->getPost());

            return redirect()->to(site_url('admin/users'))->with('success', lang('Admin.users.flash_updated'));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleActive($id);

            return redirect()->to(site_url('admin/users'))
                ->with('success', $active ? lang('Admin.users.flash_activated') : lang('Admin.users.flash_deactivated'));
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/users'))->with('error', $e->getMessage());
        }
    }

    public function unlock(int $id)
    {
        try {
            $this->service->unlockAccount($id);

            return redirect()->to(site_url('admin/users'))->with('success', lang('Admin.users.flash_unlocked'));
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/users'))->with('error', $e->getMessage());
        }
    }

    public function resetTotp(int $id)
    {
        try {
            $adminUserId = (int) (session()->get('user_id') ?? 0);
            Services::totpService()->resetTotpByAdmin(
                $id,
                $adminUserId,
                $this->request->getIPAddress(),
                (string) $this->request->getUserAgent()->getAgentString()
            );

            return redirect()->to(site_url('admin/users/' . $id . '/edit'))
                ->with('success', lang('Admin.users.flash_totp_reset'));
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/users/' . $id . '/edit'))
                ->with('error', $e->getMessage());
        }
    }

    public function regenerateRecoveryCodes(int $id)
    {
        try {
            $result = Services::authService()->regenerateRecoveryCodes($id, [
                'ip_address' => $this->request->getIPAddress(),
                'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
            ]);

            return redirect()->to(site_url('admin/users/' . $id . '/edit'))
                ->with('success', lang('Admin.users.flash_recovery_regen'))
                ->with('new_recovery_codes', $result['recovery_codes']);
        } catch (\Modules\Core\Exceptions\DomainValidationException $e) {
            if ($e->getHttpStatus() === 403) {
                return $this->response->setStatusCode(403)
                    ->setContentType('text/html', 'utf-8')
                    ->setBody('<h1>' . esc(lang('Common.errors.access_denied_title')) . '</h1><p>' . esc($e->getMessage()) . '</p>');
            }

            return redirect()->to(site_url('admin/users/' . $id . '/edit'))
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/users/' . $id . '/edit'))
                ->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        return (new MasterDataExportController())->export('users');
    }
}
