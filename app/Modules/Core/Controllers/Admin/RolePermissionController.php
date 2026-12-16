<?php

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use App\Contracts\Admin\AuditLogContractInterface;
use App\Contracts\Admin\RbacContractInterface;
use Modules\Core\Repositories\RolePermissionRepository;
use Modules\Core\Services\AuditLogService;
use Modules\Core\Services\RolePermissionService;
use Modules\Core\Traits\CsvSanitizerTrait;

class RolePermissionController extends BaseController
{
    use CsvSanitizerTrait;

    public function __construct(
        private readonly RolePermissionRepository $repo = new RolePermissionRepository(),
        private readonly RbacContractInterface $rbacService = new RolePermissionService(),
        private readonly AuditLogContractInterface $audit = new AuditLogService()
    ) {}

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
        if (!$role) {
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
            $code = $perm['domain_code'];
            $grouped[$code]['label']   = $domainLabels[$code] ?? $code;
            $grouped[$code]['items'][] = $perm;
        }

        return view('admin/roles/permissions', [
            'title'       => 'Atur Hak Akses — ' . $role['name'] . ' — PT Jatim Food Nusantara',
            'pageTitle'   => 'Atur Hak Akses — ' . $role['name'],
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_roles',
            'breadcrumbs' => [
                ['label' => 'Akses & Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Level & Hak Akses', 'url' => site_url('admin/roles')],
                ['label' => 'Atur Hak Akses — ' . $role['name']],
            ],
            'role'        => $role,
            'grouped'     => $grouped,
            'assignedIds' => $this->repo->getPermissionIdsByRole($roleId),
            'totalPerms'  => count($permissions),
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
        $rows = $this->repo->getRolesWithSummary('');

        $this->audit->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'SYS',
            'action'         => 'EXPORT',
            'entity_type'    => 'roles',
            'entity_label'   => 'Export CSV Master Level & Hak Akses',
            'payload'        => ['format' => 'CSV', 'row_count' => count($rows)],
        ]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="master_roles_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['ID', 'Kode Peran', 'Nama Peran', 'Deskripsi', 'Jumlah Pengguna', 'Jumlah Hak Akses Aktif']);

        foreach ($rows as $r) {
            fputcsv($out, [
                $r['id'],
                $this->sanitizeCsvValue($r['code']),
                $this->sanitizeCsvValue($r['name']),
                $this->sanitizeCsvValue($r['description'] ?? '-'),
                $r['user_count'],
                $r['perm_count'],
            ]);
        }
        fclose($out);
        exit;
    }
}
