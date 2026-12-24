<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Contracts\Sys\RbacServiceInterface;
use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\RolePermissionRepository;
use Modules\Core\Services\CoreCsvExportService;
use Modules\Core\Services\RolePermissionService;

class RolePermissionController extends BaseController
{
    private RolePermissionRepository $repo;
    private RbacServiceInterface $rbacService;
    private RolePermissionService $roleService;
    private CoreCsvExportService $csvExport;

    public function __construct(
        ?RolePermissionRepository $repo = null,
        ?RbacServiceInterface $rbacService = null,
        ?CoreCsvExportService $csvExport = null
    ) {
        $this->repo        = $repo ?? new RolePermissionRepository();
        $this->rbacService = $rbacService ?? Services::rbacService();
        $this->roleService = $this->rbacService instanceof RolePermissionService
            ? $this->rbacService
            : new RolePermissionService($this->repo);
        $this->csvExport   = $csvExport ?? Services::coreCsvExport();
    }

    public function index()
    {
        $q        = trim((string) $this->request->getGet('q'));
        $allPerms = $this->repo->getAllPermissions();

        return view('admin/roles/index', [
            'title'            => lang('Admin.roles.page_title'),
            'pageTitle'        => lang('Admin.roles.title'),
            'domainCode'       => 'SYS',
            'activeMenu'       => 'admin_roles',
            'breadcrumbs'      => [
                ['label' => lang('Nav.groups.access_users'), 'url' => site_url('admin/users')],
                ['label' => lang('Nav.items.admin_roles')],
            ],
            'roles'            => $this->repo->getRolesWithSummary($q),
            'totalPermissions' => count($allPerms),
            'coreRoleCodes'    => RolePermissionService::SYSTEM_CORE_ROLE_CODES,
            'filters'          => ['q' => $q],
        ]);
    }

    public function create()
    {
        $permissions = $this->repo->getAllPermissions();

        return view('admin/roles/form', [
            'title'             => lang('Admin.roles.create_page_title'),
            'pageTitle'         => lang('Admin.roles.create_title'),
            'domainCode'        => 'SYS',
            'activeMenu'        => 'admin_roles',
            'breadcrumbs'       => [
                ['label' => lang('Nav.groups.access_users'), 'url' => site_url('admin/users')],
                ['label' => lang('Nav.items.admin_roles'), 'url' => site_url('admin/roles')],
                ['label' => lang('Admin.roles.add_btn')],
            ],
            'mode'              => 'create',
            'role'              => null,
            'isCoreRole'        => false,
            'isAdminMasterRole' => false,
            'grouped'           => $this->groupPermissions($permissions),
            'assignedIds'       => [],
            'totalPerms'        => count($permissions),
        ]);
    }

    public function store()
    {
        $rules = [
            'code'        => 'required|max_length[30]|regex_match[/^[a-z0-9_]+$/]',
            'name'        => 'required|max_length[60]',
            'description' => 'permit_empty|max_length[255]',
        ];

        $messages = [
            'code' => [
                'required'    => lang('Admin.roles.val_code_req'),
                'max_length'  => lang('Admin.roles.val_code_max'),
                'regex_match' => lang('Admin.roles.val_code_format'),
            ],
            'name' => [
                'required'   => lang('Admin.roles.val_name_req'),
                'max_length' => lang('Admin.roles.val_name_max'),
            ],
            'description' => [
                'max_length' => lang('Admin.roles.val_desc_max'),
            ],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $post                   = (array) $this->request->getPost();
            $post['permission_ids'] = (array) ($this->request->getPost('permission_ids') ?? []);

            $this->roleService->createRole($post);

            return redirect()->to(site_url('admin/roles'))
                ->with('success', lang('Admin.roles.flash_created'));
        } catch (DomainValidationException $e) {
            $redirect = redirect()->back()->withInput()->with('error', $e->getMessage());
            $flatErrs = $this->flattenErrors($e->getErrors());
            if ($flatErrs !== []) {
                $redirect->with('errors', $flatErrs);
            }

            return $redirect;
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $roleId)
    {
        $role = $this->repo->getRoleById($roleId);
        if ($role === null) {
            return redirect()->to(site_url('admin/roles'))->with('error', lang('Admin.roles.flash_not_found'));
        }

        $permissions     = $this->repo->getAllPermissions();
        $roleCode        = (string) ($role['code'] ?? '');
        $roleDisplayName = ui_role_label($roleCode, (string) ($role['name'] ?? ''));

        return view('admin/roles/form', [
            'title'             => lang('Admin.roles.edit_meta_title', ['role' => $roleDisplayName]),
            'pageTitle'         => lang('Admin.roles.edit_page_title', ['role' => $roleDisplayName]),
            'domainCode'        => 'SYS',
            'activeMenu'        => 'admin_roles',
            'breadcrumbs'       => [
                ['label' => lang('Nav.groups.access_users'), 'url' => site_url('admin/users')],
                ['label' => lang('Nav.items.admin_roles'), 'url' => site_url('admin/roles')],
                ['label' => lang('Admin.roles.edit_page_title', ['role' => $roleDisplayName])],
            ],
            'mode'              => 'edit',
            'role'              => $role,
            'isCoreRole'        => RolePermissionService::isSystemCoreRole($roleCode),
            'isAdminMasterRole' => $roleCode === 'admin_master',
            'grouped'           => $this->groupPermissions($permissions),
            'assignedIds'       => $this->repo->getPermissionIdsByRole($roleId),
            'totalPerms'        => count($permissions),
        ]);
    }

    public function update(int $roleId)
    {
        $existing = $this->repo->getRoleById($roleId);
        if ($existing === null) {
            return redirect()->to(site_url('admin/roles'))->with('error', lang('Admin.roles.flash_not_found'));
        }

        $isCoreRole = RolePermissionService::isSystemCoreRole((string) ($existing['code'] ?? ''));

        $rules = [
            'name'        => 'required|max_length[60]',
            'description' => 'permit_empty|max_length[255]',
        ];

        $messages = [
            'code' => [
                'required'    => lang('Admin.roles.val_code_req'),
                'max_length'  => lang('Admin.roles.val_code_max'),
                'regex_match' => lang('Admin.roles.val_code_format'),
            ],
            'name' => [
                'required'   => lang('Admin.roles.val_name_req'),
                'max_length' => lang('Admin.roles.val_name_max'),
            ],
            'description' => [
                'max_length' => lang('Admin.roles.val_desc_max'),
            ],
        ];

        if (! $isCoreRole) {
            $rules['code'] = 'required|max_length[30]|regex_match[/^[a-z0-9_]+$/]';
        }

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $post                   = (array) $this->request->getPost();
            $post['permission_ids'] = (array) ($this->request->getPost('permission_ids') ?? []);

            $this->roleService->updateRole($roleId, $post);
            $this->refreshCurrentSessionIfRoleMatches($roleId);

            return redirect()->to(site_url('admin/roles'))
                ->with('success', lang('Admin.roles.flash_updated'));
        } catch (DomainValidationException $e) {
            $redirect = redirect()->back()->withInput()->with('error', $e->getMessage());
            $flatErrs = $this->flattenErrors($e->getErrors());
            if ($flatErrs !== []) {
                $redirect->with('errors', $flatErrs);
            }

            return $redirect;
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function delete(int $roleId)
    {
        try {
            $this->roleService->deleteRole($roleId);

            return redirect()->to(site_url('admin/roles'))
                ->with('success', lang('Admin.roles.flash_deleted'));
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/roles'))
                ->with('error', $e->getMessage());
        }
    }

    public function editPermissions(int $roleId)
    {
        $role = $this->repo->getRoleById($roleId);
        if ($role === null) {
            return redirect()->to(site_url('admin/roles'))->with('error', lang('Admin.roles.flash_invalid'));
        }

        $permissions     = $this->repo->getAllPermissions();
        $roleDisplayName = ui_role_label((string) ($role['code'] ?? ''), (string) ($role['name'] ?? ''));

        return view('admin/roles/permissions', [
            'title'             => lang('Admin.roles.permissions_meta_title', ['role' => $roleDisplayName]),
            'pageTitle'         => lang('Admin.roles.permissions_title', ['role' => $roleDisplayName]),
            'domainCode'        => 'SYS',
            'activeMenu'        => 'admin_roles',
            'breadcrumbs'       => [
                ['label' => lang('Nav.groups.access_users'), 'url' => site_url('admin/users')],
                ['label' => lang('Nav.items.admin_roles'), 'url' => site_url('admin/roles')],
                ['label' => lang('Admin.roles.permissions_title', ['role' => $roleDisplayName])],
            ],
            'role'              => $role,
            'isAdminMasterRole' => (string) $role['code'] === 'admin_master',
            'grouped'           => $this->groupPermissions($permissions),
            'assignedIds'       => $this->repo->getPermissionIdsByRole($roleId),
            'totalPerms'        => count($permissions),
        ]);
    }

    public function updatePermissions(int $roleId)
    {
        try {
            $this->rbacService->syncRolePermissions($roleId, (array) ($this->request->getPost('permission_ids') ?? []));
            $this->refreshCurrentSessionIfRoleMatches($roleId);

            return redirect()->to(site_url('admin/roles/' . $roleId . '/permissions'))
                ->with('success', lang('Admin.roles.flash_saved'));
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        return (new MasterDataExportController())->export('roles');
    }

    /**
     * @param list<array<string, mixed>> $permissions
     *
     * @return array<string, array{label: string, items: list<array<string, mixed>>}>
     */
    private function groupPermissions(array $permissions): array
    {
        $domainLabels = [
            'SYS' => lang('Admin.roles.domain_sys'),
            'D1'  => lang('Admin.roles.domain_d1'),
            'D2'  => lang('Admin.roles.domain_d2'),
            'D3'  => lang('Admin.roles.domain_d3'),
            'D4'  => lang('Admin.roles.domain_d4'),
        ];

        $orderedDomains = ['SYS', 'D1', 'D2', 'D3', 'D4'];
        $grouped        = [];

        foreach ($orderedDomains as $dom) {
            $grouped[$dom] = [
                'label' => $domainLabels[$dom] ?? $dom,
                'items' => [],
            ];
        }

        foreach ($permissions as $perm) {
            $code = strtoupper((string) ($perm['domain_code'] ?? 'SYS'));
            if (! isset($grouped[$code])) {
                $grouped[$code] = [
                    'label' => $domainLabels[$code] ?? $code,
                    'items' => [],
                ];
            }
            $grouped[$code]['items'][] = $perm;
        }

        return array_filter(
            $grouped,
            static fn(array $group): bool => $group['items'] !== []
        );
    }

    private function refreshCurrentSessionIfRoleMatches(int $roleId): void
    {
        try {
            $session = session();
            if ((int) ($session->get('role_id') ?? 0) !== $roleId) {
                return;
            }
            $freshRole = $this->repo->getRoleById($roleId);
            if ($freshRole === null) {
                return;
            }
            $permCodes = array_column($this->rbacService->getPermissionsByRole($roleId), 'code');
            $session->set([
                'role_code'   => (string) $freshRole['code'],
                'role_name'   => (string) $freshRole['name'],
                'permissions' => $permCodes,
            ]);
        } catch (\Throwable) {
            // Ignore in isolated CLI/test contexts
        }
    }

    /**
     * @param array<string, list<string>|string> $errors
     *
     * @return array<string, string>
     */
    private function flattenErrors(array $errors): array
    {
        $flat = [];
        foreach ($errors as $field => $messages) {
            if (is_array($messages)) {
                $flat[$field] = (string) ($messages[0] ?? '');
            } else {
                $flat[$field] = (string) $messages;
            }
        }

        return array_filter($flat, static fn(string $v): bool => $v !== '');
    }
}
