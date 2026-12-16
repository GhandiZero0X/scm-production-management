<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\SpbbLanjutanService;
use Config\Services;

class SpbbRequests extends BaseController
{
    private SpbbLanjutanService $service;

    public function __construct()
    {
        $this->service = Services::spbbLanjutan();
    }

    public function index(): string
    {
        return view('d3/spbb_requests/index', $this->viewData('Request SPBB Lanjutan', 'd3_spbb_lanjutan') + [
            'rows' => $this->service->listSpbbLanjutan(),
        ]);
    }

    public function create(): string
    {
        $selectedWoId = (int) ($this->request->getGet('wo_id') ?: 0);

        return view('d3/spbb_requests/create', $this->viewData('Ajukan Request SPBB Lanjutan', 'd3_spbb_lanjutan') + [
            'eligibleWos'  => $this->service->getEligibleWorkOrders(),
            'selectedWoId' => $selectedWoId,
            'old'          => session()->getFlashdata('old') ?? [],
            'errors'       => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function store()
    {
        try {
            $res = $this->service->submitRequest($this->request->getPost(), $this->actor());
            $doc = (string) ($res['spbb_number'] ?? $res['doc_number'] ?? '');

            return redirect()->to(site_url('production/spbb-requests'))
                ->with('success', 'Request SPBB Lanjutan ' . $doc . ' berhasil dikirim ke Gudang dan notifikasi dikirim ke PPIC Manager.');
        } catch (DomainValidationException $e) {
            $errors = $e->getErrors()['validation'] ?? [$e->getMessage()];

            return redirect()->back()->withInput()
                ->with('errors', is_array($errors) ? $errors : [$e->getMessage()])
                ->with('old', $this->request->getPost());
        }
    }

    public function notifications(): string
    {
        $data = $this->service->getPpicNotifications();

        return view('d3/notifications/index', $this->viewData('Notifikasi Produksi (PPIC)', 'd3_ppic_notif') + [
            'notifData'  => $data,
            'notifCount' => (int) ($data['total_count'] ?? 0),
        ]);
    }

    /** @return array<string, mixed> */
    private function viewData(string $title, string $activeMenu): array
    {
        $roleCode = (string) session()->get('role_code');
        $dashUrl  = $roleCode === 'ppic_manager' ? site_url('dashboard/ppic') : site_url('dashboard/production');

        return [
            'title'       => $title . ' - PT Jatim Food Nusantara',
            'userName'    => session()->get('full_name'),
            'roleCode'    => $roleCode,
            'userRole'    => session()->get('role_name'),
            'domainCode'  => 'D3',
            'activeMenu'  => $activeMenu,
            'success'     => session()->getFlashdata('success'),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? 'PPIC' : 'Production', 'url' => $dashUrl],
                ['label' => $title, 'url' => null],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function actor(): array
    {
        return [
            'id'         => (int) session()->get('user_id'),
            'username'   => (string) session()->get('username'),
            'role_code'  => (string) session()->get('role_code'),
            'ip'         => $this->request->getIPAddress(),
            'user_agent' => $this->request->getUserAgent()->getAgentString(),
        ];
    }
}
