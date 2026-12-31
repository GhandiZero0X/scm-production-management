<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\ProResultService;
use App\Modules\D3\Services\SimplePdfBuilder;
use CodeIgniter\Exceptions\PageNotFoundException;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;

class ProResults extends BaseController
{
    private ProResultService $service;

    public function __construct()
    {
        $this->service = Services::proResult();
    }

    public function index(): string
    {
        $filters = $this->filters();
        $data    = FinancialVisibility::sanitize($this->service->indexData($filters));

        return view('d3/pro_results/index', $this->viewData(lang('Production.pro_results.index_title')) + [
            'filters'   => $filters,
            'rows'      => $data['rows'],
            'readyPros' => $data['ready_pros'],
        ]);
    }

    public function create(): string
    {
        $data      = FinancialVisibility::sanitize($this->service->indexData());
        $selProId  = (int) ($this->request->getGet('pro_id') ?: 0);

        return view('d3/pro_results/create', $this->viewData(lang('Production.pro_results.create_title')) + [
            'readyPros'     => $data['ready_pros'],
            'selectedProId' => $selProId,
            'old'           => FinancialVisibility::sanitize(session()->getFlashdata('old') ?? []),
            'errors'        => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function store()
    {
        try {
            $input = $this->request->getPost();
            if (! FinancialVisibility::canViewCurrent() && FinancialVisibility::financialInputKeys($input) !== []) {
                throw new DomainValidationException('VAL-003', lang('Production.pro.err_no_financial'), 403, ['validation' => [lang('Production.pro.err_no_financial')]]);
            }
            $detail = $this->service->recordResult($input, $this->actor(), 'web');
            $resId  = (int) ($detail['result']['id'] ?? 0);

            return redirect()->to(site_url('production/results/' . $resId))
                ->with('success', FinancialVisibility::canViewCurrent() ? lang('Production.pro_results.flash_saved_hpp') : lang('Production.pro_results.flash_saved'))
                ->with('success_link', ['url' => site_url('production/results/' . $resId), 'label' => lang('Production.pro_results.flash_view')]);
        } catch (DomainValidationException $e) {
            $errors = $e->getErrors()['validation'] ?? [$e->getMessage()];

            return redirect()->back()->withInput()
                ->with('errors', is_array($errors) ? $errors : [$e->getMessage()])
                ->with('old', $this->request->getPost());
        }
    }

    public function detail(int $id): string
    {
        $detail = FinancialVisibility::sanitize($this->service->getDetail($id));
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return view('d3/pro_results/detail', $this->viewData(lang('Production.pro_results.detail_title', ['pro' => $detail['result']['pro_number']])) + [
            'detail' => $detail,
        ]);
    }




    /** @return array<string, string> */
    private function filters(): array
    {
        $status = (string) $this->request->getGet('status');
        return [
            'q'         => mb_substr(trim(is_scalar($this->request->getGet('q')) ? (string) $this->request->getGet('q') : ''), 0, 100),
            'status'    => in_array($status, ['Pending QC', 'Inspected'], true) ? $status : '',
            'date_from' => $this->validDate((string) $this->request->getGet('date_from')),
            'date_to'   => $this->validDate((string) $this->request->getGet('date_to')),
        ];
    }

    private function validDate(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', trim($value));

        return $date !== false && $date->format('Y-m-d') === trim($value) ? trim($value) : '';
    }

    private function hasPermission(string ...$codes): bool
    {
        return array_intersect($codes, session()->get('permissions') ?? []) !== [];
    }

    /** @return array<string, mixed> */
    private function viewData(string $title): array
    {
        $roleCode = (string) session()->get('role_code');
        $dashUrl  = $roleCode === 'ppic_manager' ? site_url('dashboard/ppic') : site_url('dashboard/production');

        return [
            'title'       => $title . ' - PT Jatim Food Nusantara',
            'userName'    => session()->get('full_name'),
            'roleCode'    => $roleCode,
            'userRole'    => session()->get('role_name'),
            'domainCode'  => 'D3',
            'activeMenu'  => 'd3_pro_result',
            'canManage'   => $this->hasPermission('d3.production.manage'),
            'canQcInspect' => $this->hasPermission('d4.qc.inspect'),
            'canExport'   => $this->hasPermission('d3.production.manage', 'd3.ppic.manage'),
            'canView'     => $this->hasPermission('d3.production.manage', 'd3.ppic.manage', 'd4.qc.inspect'),
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'success'     => session()->getFlashdata('success'),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? lang('Production.bom.crumb_ppic') : lang('Production.notifications.crumb_production'), 'url' => $dashUrl],
                ['label' => lang('Production.pro_results.index_title'), 'url' => site_url('production/results')],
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
            'full_name'  => (string) (session()->get('full_name') ?? ''),
            'role_code'  => (string) session()->get('role_code'),
            'ip'         => $this->request->getIPAddress(),
            'user_agent' => $this->request->getUserAgent()->getAgentString(),
        ];
    }
}
