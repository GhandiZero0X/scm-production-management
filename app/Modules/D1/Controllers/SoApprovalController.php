<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Modules\D1\Repositories\SalesOrderRepository;
use App\Modules\D1\Services\SalesOrderApprovalService;

class SoApprovalController extends BaseController
{
    public function __construct(
        private readonly SalesOrderRepository $repo = new SalesOrderRepository(),
        private readonly SalesOrderApprovalService $approval = new SalesOrderApprovalService()
    ) {}

    public function index()
    {
        $role = strtolower(trim((string) session()->get('role_code')));
        if (! in_array($role, ['manager_sales', 'manajemen'], true)) {
            return $this->response->setStatusCode(403)
                ->setBody(lang('Sales.so.flash_approval_403'));
        }

        $queue = $this->repo->searchOrders(['status' => ['Submitted', 'Pending Approval']]);

        return view('D1/sales_orders/approval', [
            'pageTitle'   => lang('Sales.so.approval_title'),
            'roleCode'    => $role,
            'activeMenu'  => 'mso_so_approval',
            'breadcrumbs' => [
                ['label' => $role === 'manajemen' ? lang('Sales.so.bc_direksi') : lang('Sales.so.bc_manager_so'), 'url' => site_url('dashboard/manager-so')],
                ['label' => lang('Sales.so.bc_approval_so')],
            ],
            'orders'      => $queue,
        ]);
    }

    public function decide(int $id)
    {
        $role = strtolower(trim((string) session()->get('role_code')));
        if (! in_array($role, ['manager_sales', 'manajemen'], true)) {
            return $this->response->setStatusCode(403)
                ->setBody(lang('Sales.so.flash_decide_403'));
        }

        try {
            $approverId      = (int) (session()->get('user_id') ?? 0);
            $rawDecision     = strtoupper(trim((string) ($this->request->getPost('decision') ?? $this->request->getPost('action') ?? '')));
            $decision        = match ($rawDecision) {
                'APPROVE', 'SETUJUI', 'APPROVED'       => 'APPROVE',
                'REVISE', 'REVISI', 'RETURN_REVISION' => 'REVISE',
                default                               => $rawDecision,
            };
            $notes           = trim((string) $this->request->getPost('notes'));
            $guaranteeStatus = $this->request->getPost('guarantee_status');
            $guaranteeStatus = is_string($guaranteeStatus) ? trim($guaranteeStatus) : null;

            $newStatus = $this->approval->decide($id, $decision, $notes, $approverId, $role, $guaranteeStatus);

            return redirect()->to(site_url('manager-so/so-approval'))
                ->with('success', lang('Sales.so.flash_decide_ok', ['status' => $newStatus]));
        } catch (\App\Modules\D1\Exceptions\DomainValidationException $e) {
            if ($e->getCode() === 403) {
                return $this->response->setStatusCode(403)->setBody($e->getMessage());
            }

            return redirect()->back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }
}
