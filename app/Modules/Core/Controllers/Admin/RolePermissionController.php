<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Contracts\Sys\RbacServiceInterface;
use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\RolePermissionRepository;
use Modules\Core\Services\CoreCsvExportService;

class RolePermissionController extends BaseController
{
    private RolePermissionRepository $repo;
    private RbacServiceInterface $rbacService;
    private CoreCsvExportService $csvExport;

    public function __construct(
        ?RolePermissionRepository $repo = null,
        ?RbacServiceInterface $rbacService = null,
        ?CoreCsvExportService $csvExport = null
    ) {
        $this->repo        = $repo ?? new RolePermissionRepository();
        $this->rbacService = $rbacService ?? Services::rbacService();
        $this->csvExport   = $csvExport ?? Services::coreCsvExport();
    }

    public function index()
    {
        $q        = trim((string) $this->request->getGet('q'));
        $allPerms = $this->repo->getAllPermissions();

        return view('admin/roles/index', [
            'title'            => 'Level & Hak Akses — PT Jatim Food Nusantara',
            'pageTitle'        => 'Level & Hak Akses',
            'domainCode'       => 'SYS',
            'activeMenu'       => 'admin_roles',
            'breadcrumbs'      => [
                ['label' => 'Akses & Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Level & Hak Akses'],
            ],
            'roles'            => $this->repo->getRolesWithSummary($q),
            'totalPermissions' => count($allPerms),
            'filters'          => ['q' => $q],
        ]);
    }

    public function editPermissions(int $roleId)
    {
        $role = $this->repo->getRoleById($roleId);
        if ($role === null) {
            return redirect()->to(site_url('admin/roles'))->with('error', 'Level tidak valid.');
        }

        $permissions  = $this->repo->getAllPermissions();
        $domainLabels = [
            'SYS' => 'Sistem Inti, Master Data & Ekspor (SYS)',
            'D1'  => 'Penjualan, Diskon, Retur & Laporan Keuangan (D1)',
            'D2'  => 'Gudang & Manajemen Inventori FEFO (D2)',
            'D3'  => 'Produksi, BOM, Work Order & HPP (D3)',
            'D4'  => 'Quality Control & Logistik Pengiriman (D4)',
        ];

        $grouped = [];
        foreach ($permissions as $perm) {
            $code                      = (string) $perm['domain_code'];
            $grouped[$code]['label']   = $domainLabels[$code] ?? $code;
            $grouped[$code]['items'][] = $perm;
        }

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
            'grouped'           => $grouped,
            'assignedIds'       => $this->repo->getPermissionIdsByRole($roleId),
            'totalPerms'        => count($permissions),
        ]);
    }

    public function updatePermissions(int $roleId)
    {
        try {
            $this->rbacService->syncRolePermissions($roleId, (array) ($this->request->getPost('permission_ids') ?? []));

            return redirect()->to(site_url('admin/roles/' . $roleId . '/permissions'))
                ->with('success', 'Pembagian hak akses berhasil disimpan dan berlaku pada sesi login berikutnya milik pengguna terkait.');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        $q       = trim((string) $this->request->getGet('q'));
        $rows    = $this->repo->getRolesWithSummary($q);
        $csvRows = array_map(static fn(array $r): array => [
            (int) $r['id'],
            (string) $r['code'],
            (string) $r['name'],
            (string) ($r['description'] ?? '-'),
            (int) $r['user_count'],
            (int) $r['perm_count'],
        ], $rows);

        try {
            $csv = $this->csvExport->buildCsv(
                'roles',
                'Export CSV Master Level & Hak Akses',
                'master_roles',
                ['ID', 'Kode Peran', 'Nama Peran', 'Deskripsi', 'Jumlah Pengguna', 'Jumlah Hak Akses Aktif'],
                $csvRows
            );

            return $this->response
                ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $csv['filename'] . '"')
                ->setBody($csv['content']);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
