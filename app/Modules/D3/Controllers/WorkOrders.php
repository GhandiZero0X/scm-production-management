<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\SimplePdfBuilder;
use App\Modules\D3\Services\WorkOrderService;
use CodeIgniter\Exceptions\PageNotFoundException;
use App\Modules\D3\Support\D3FieldErrors;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;

class WorkOrders extends BaseController
{
    private WorkOrderService $service;

    public function __construct()
    {
        $this->service = Services::workOrderService();
    }

    public function index(): string
    {
        $filters = $this->filters();
        $result  = FinancialVisibility::sanitize($this->service->listWorkOrders($filters));
        $kpis    = array_filter($filters, static fn (string $value): bool => $value !== '') === [] ? $result['kpis'] : FinancialVisibility::sanitize($this->service->listWorkOrders([]))['kpis'];

        return view('d3/wo/index', $this->viewData(lang('Production.wo.index_title')) + [
            'filters' => $filters,
            'rows'    => $result['rows'],
            'kpis'    => $kpis,
        ]);
    }

    public function detail(int $id): string
    {
        $detail = FinancialVisibility::sanitize($this->service->getWorkOrderDetail($id));
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return view('d3/wo/detail', $this->viewData('WO ' . $detail['wo']['wo_number']) + [
            'detail' => $detail,
            'old'         => FinancialVisibility::sanitize(session()->getFlashdata('old') ?? []),
            'errors'      => session()->getFlashdata('errors') ?? [],
            'fieldErrors' => session()->getFlashdata('field_errors') ?? [],
        ]);
    }

    public function release(int $id)
    {
        try {
            $res = $this->service->releaseWorkOrder($id, $this->actor());

            return redirect()->to(site_url('production/work-orders/' . $id))
                ->with($res['released'] ? 'success' : 'error', $res['message'])
                ->with('success_link', ['url' => site_url('production/work-orders/' . $id), 'label' => lang('Production.wo.view_wo')]);
        } catch (DomainValidationException $e) {
            if ($this->wantsJson()) {
                return $this->jsonError($e);
            }
            return redirect()->to(site_url('production/work-orders/' . $id))->with('error', $e->getMessage());
        }
    }

    public function execute(int $id)
    {
        try {
            $input = $this->request->getPost();
            if (! FinancialVisibility::canViewCurrent() && FinancialVisibility::financialInputKeys($input) !== []) {
                throw new DomainValidationException('VAL-003', lang('Production.pro.err_no_financial'), 403, ['validation' => [lang('Production.pro.err_no_financial')]]);
            }
            $this->service->executeWorkOrder($id, $input, $this->actor());

            return redirect()->to(site_url('production/work-orders/' . $id))
                ->with('success', lang('Production.wo.flash_saved'))
                ->with('success_link', ['url' => site_url('production/work-orders/' . $id), 'label' => lang('Production.wo.view_wo')]);
        } catch (DomainValidationException $e) {
            if ($this->wantsJson()) {
                return $this->jsonError($e);
            }
            ['fields' => $fieldErrors, 'general' => $generalErrors] = D3FieldErrors::fromException($e);

            return redirect()->back()->withInput()
                ->with('errors', $generalErrors)
                ->with('field_errors', $fieldErrors)
                ->with('old', $this->request->getPost());
        }
    }




    private function wantsJson(): bool
    {
        return $this->request->isAJAX()
            || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json');
    }

    /** Error AJAX berkunci field, satu pesan per field. */
    private function jsonError(DomainValidationException $e)
    {
        ['fields' => $fieldErrors, 'general' => $generalErrors] = D3FieldErrors::fromException($e);

        return $this->response
            ->setStatusCode($e->getHttpStatus())
            ->setContentType('application/json', 'utf-8')
            ->setJSON([
                'status'       => 'error',
                'error_code'   => $e->getErrorCode(),
                'message'      => $e->getMessage(),
                'errors'       => D3FieldErrors::forApi($e),
                'field_errors' => $fieldErrors === [] ? (object) [] : $fieldErrors,
                'general'      => $generalErrors,
            ]);
    }

    /** @return array<string, string> */
    private function filters(): array
    {
        $woType = (string) $this->request->getGet('wo_type');
        $status = (string) $this->request->getGet('status');
        $qcStatus = (string) $this->request->getGet('qc_status');
        return [
            'q'         => mb_substr(trim(is_scalar($this->request->getGet('q')) ? (string) $this->request->getGet('q') : ''), 0, 100),
            'wo_type'   => in_array($woType, ['L1', 'L2', 'L3'], true) ? $woType : '',
            'status'    => implode(',', array_values(array_intersect(
                array_map('trim', explode(',', $status)),
                ['Draft', 'Pending Material', 'Released', 'In Progress', 'Rework', 'Completed']
            ))),
            'qc_status' => in_array($qcStatus, ['PENDING', 'LULUS', 'TIDAK_LULUS'], true) ? $qcStatus : '',
        ];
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
            'activeMenu'  => 'd3_wo',
            'canManage'   => $this->hasPermission('d3.production.manage'),
            'canQcInspect' => $this->hasPermission('d4.qc.inspect'),
            'canExport'   => $this->hasPermission('d3.production.manage', 'd3.ppic.manage'),
            'canView'     => $this->hasPermission('d3.production.manage', 'd3.ppic.manage', 'd4.qc.inspect'),
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'success'     => session()->getFlashdata('success'),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? lang('Production.bom.crumb_ppic') : lang('Production.notifications.crumb_production'), 'url' => $dashUrl],
                ['label' => lang('Production.wo.crumb_wo'), 'url' => site_url('production/work-orders')],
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
