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
            'title'       => 'Master Pengguna — PT Jatim Food Nusantara',
            'pageTitle'   => 'Master Pengguna',
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_users',
            'breadcrumbs' => [
                ['label' => 'Akses & Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Master Pengguna'],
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
            'title'       => 'Tambah Pengguna Baru — PT Jatim Food Nusantara',
            'pageTitle'   => 'Tambah Pengguna Baru',
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_users',
            'breadcrumbs' => [
                ['label' => 'Akses & Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Master Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Tambah Pengguna'],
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
            'full_name'        => ['required' => 'Field Nama Lengkap wajib diisi.'],
            'username'         => ['required' => 'Field Username wajib diisi.', 'is_unique' => 'Username sudah digunakan.'],
            'email'            => ['required' => 'Field Alamat Email Aktif wajib diisi.', 'is_unique' => 'Email sudah digunakan.'],
            'role_id'          => ['required' => 'Field Peran / Level wajib diisi.', 'is_not_unique' => 'Level tidak valid.'],
            'password'         => ['required' => 'Field Kata Sandi wajib diisi.', 'min_length' => 'Kata sandi tidak memenuhi ketentuan.'],
            'password_confirm' => ['matches' => 'Konfirmasi kata sandi tidak sesuai.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $result = $this->service->createUser($this->request->getPost());

            return redirect()->to(site_url('admin/users'))
                ->with('success', 'Pengguna baru berhasil ditambahkan. MFA akan aktif otomatis setelah pengguna membuat PIN 6 digit pada login pertama.')
                ->with('new_recovery_codes', $result['recovery_codes']);
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $user = $this->repo->findById($id);
        if ($user === null) {
            return redirect()->to(site_url('admin/users'))->with('error', 'Data pengguna tidak ditemukan.');
        }

        return view('admin/users/form', [
            'title'       => 'Ubah Pengguna — ' . $user['full_name'] . ' — PT Jatim Food Nusantara',
            'pageTitle'   => 'Ubah Pengguna — ' . $user['full_name'],
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_users',
            'breadcrumbs' => [
                ['label' => 'Akses & Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Master Pengguna', 'url' => site_url('admin/users')],
                ['label' => 'Ubah Pengguna'],
            ],
            'mode'  => 'edit',
            'user'  => $user,
            'roles' => $this->repo->getAllRoles(),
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
            'full_name'        => ['required' => 'Field Nama Lengkap wajib diisi.'],
            'email'            => ['required' => 'Field Alamat Email Aktif wajib diisi.', 'is_unique' => 'Email sudah digunakan.'],
            'role_id'          => ['required' => 'Field Peran / Level wajib diisi.', 'is_not_unique' => 'Level tidak valid.'],
            'password'         => ['min_length' => 'Kata sandi tidak memenuhi ketentuan.'],
            'password_confirm' => ['matches' => 'Konfirmasi kata sandi tidak sesuai.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateUser($id, $this->request->getPost());

            return redirect()->to(site_url('admin/users'))->with('success', 'Data pengguna berhasil diperbarui.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleActive($id);

            return redirect()->to(site_url('admin/users'))
                ->with('success', $active ? 'Akun pengguna diaktifkan.' : 'Akun pengguna dinonaktifkan. Riwayat transaksi dan log tetap utuh.');
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/users'))->with('error', $e->getMessage());
        }
    }

    public function unlock(int $id)
    {
        try {
            $this->service->unlockAccount($id);

            return redirect()->to(site_url('admin/users'))->with('success', 'Kunci sementara akun berhasil dibuka.');
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/users'))->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        $filters = [
            'q'       => trim((string) $this->request->getGet('q')),
            'role_id' => trim((string) $this->request->getGet('role_id')),
            'status'  => trim((string) $this->request->getGet('status')),
        ];

        $rows = $this->repo->searchUsers($filters);
        $csvRows = array_map(static fn(array $r): array => [
            (int) $r['id'],
            (string) $r['full_name'],
            (string) $r['username'],
            (string) $r['email'],
            (string) $r['role_code'],
            (string) $r['role_name'],
            $r['mfa_enabled'] ? 'Aktif' : 'Belum Set PIN',
            $r['is_active'] ? 'Aktif' : 'Nonaktif',
            (string) ($r['last_login_at'] ?? '-'),
        ], $rows);

        try {
            $csv = $this->csvExport->buildCsv(
                'users',
                'Export CSV Master Pengguna',
                'master_users',
                ['ID', 'Nama Lengkap', 'Username', 'Email Aktif', 'Kode Peran', 'Nama Peran', 'MFA Aktif', 'Status Akun', 'Login Terakhir'],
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
