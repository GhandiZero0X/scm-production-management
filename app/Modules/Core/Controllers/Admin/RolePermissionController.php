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
    private const DOMAIN_LABELS = [
        'SYS' => 'Sistem Inti, Master Data & Ekspor (SYS)',
        'D1'  => 'Penjualan, Diskon, Retur & Laporan Keuangan (D1)',
        'D2'  => 'Gudang & Manajemen Inventori FEFO (D2)',
        'D3'  => 'Produksi, BOM, Work Order & HPP (D3)',
        'D4'  => 'Quality Control & Logistik Pengiriman (D4)',
    ];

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
            'title'            => 'Master Role & Hak Akses — PT Jatim Food Nusantara',
            'pageTitle'        => 'Level & Hak Akses',
            'domainCode'       => 'SYS',
            'activeMenu'       => 'admin_roles',
            'breadcrumbs'      => [
                ['label' => 'Akses & Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Level & Hak Akses'],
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
            'title'             => 'Tambah Role Baru — PT Jatim Food Nusantara',
            'pageTitle'         => 'Tambah Role Baru',
            'domainCode'        => 'SYS',
            'activeMenu'        => 'admin_roles',
            'breadcrumbs'       => [
                ['label' => 'Akses & Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Level & Hak Akses', 'url' => site_url('admin/roles')],
                ['label' => 'Tambah Role'],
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
                'required'    => 'Kode role wajib diisi.',
                'max_length'  => 'Kode role maksimal 30 karakter.',
                'regex_match' => 'Kode role hanya boleh menggunakan huruf kecil, angka, dan garis bawah (_).',
            ],
            'name' => [
                'required'   => 'Nama role wajib diisi.',
                'max_length' => 'Nama role maksimal 60 karakter.',
            ],
            'description' => [
                'max_length' => 'Deskripsi role maksimal 255 karakter.',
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
                ->with('success', 'Role baru beserta hak aksesnya berhasil ditambahkan.');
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
            return redirect()->to(site_url('admin/roles'))->with('error', 'Data role tidak ditemukan.');
        }

        $permissions = $this->repo->getAllPermissions();
        $roleCode    = (string) ($role['code'] ?? '');

        return view('admin/roles/form', [
            'title'             => 'Ubah Role — ' . $role['name'] . ' — PT Jatim Food Nusantara',
            'pageTitle'         => 'Ubah Role — ' . $role['name'],
            'domainCode'        => 'SYS',
            'activeMenu'        => 'admin_roles',
            'breadcrumbs'       => [
                ['label' => 'Akses & Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Level & Hak Akses', 'url' => site_url('admin/roles')],
                ['label' => 'Ubah Role — ' . $role['name']],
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
            return redirect()->to(site_url('admin/roles'))->with('error', 'Data role tidak ditemukan.');
        }

        $isCoreRole = RolePermissionService::isSystemCoreRole((string) ($existing['code'] ?? ''));

        $rules = [
            'name'        => 'required|max_length[60]',
            'description' => 'permit_empty|max_length[255]',
        ];

        $messages = [
            'code' => [
                'required'    => 'Kode role wajib diisi.',
                'max_length'  => 'Kode role maksimal 30 karakter.',
                'regex_match' => 'Kode role hanya boleh menggunakan huruf kecil, angka, dan garis bawah (_).',
            ],
            'name' => [
                'required'   => 'Nama role wajib diisi.',
                'max_length' => 'Nama role maksimal 60 karakter.',
            ],
            'description' => [
                'max_length' => 'Deskripsi role maksimal 255 karakter.',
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
                ->with('success', 'Data role dan hak akses berhasil diperbarui.');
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
                ->with('success', 'Role kustom berhasil dihapus.');
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/roles'))
                ->with('error', $e->getMessage());
        }
    }

    public function editPermissions(int $roleId)
    {
        $role = $this->repo->getRoleById($roleId);
        if ($role === null) {
            return redirect()->to(site_url('admin/roles'))->with('error', 'Level tidak valid.');
        }

        $permissions = $this->repo->getAllPermissions();

        return view('admin/roles/permissions', [
            'title'             => 'Atur Hak Akses — ' . $role['name'] . ' — PT Jatim Food Nusantara',
            'pageTitle'         => 'Atur Hak Akses — ' . $role['name'],
            'domainCode'        => 'SYS',
            'activeMenu'        => 'admin_roles',
            'breadcrumbs'       => [
                ['label' => 'Akses & Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Level & Hak Akses', 'url' => site_url('admin/roles')],
                ['label' => 'Atur Hak Akses — ' . $role['name']],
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
                ->with('success', 'Pembagian hak akses berhasil disimpan dan berlaku pada sesi masuk berikutnya milik pengguna terkait.');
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
        $orderedDomains = ['SYS', 'D1', 'D2', 'D3', 'D4'];
        $grouped        = [];

        foreach ($orderedDomains as $dom) {
            $grouped[$dom] = [
                'label' => self::DOMAIN_LABELS[$dom] ?? $dom,
                'items' => [],
            ];
        }

        foreach ($permissions as $perm) {
            $code = strtoupper((string) ($perm['domain_code'] ?? 'SYS'));
            if (! isset($grouped[$code])) {
                $grouped[$code] = [
                    'label' => self::DOMAIN_LABELS[$code] ?? $code,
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
