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
                ->setBody('403 Forbidden: Halaman khusus Manager Sales atau Direksi/Pimpinan.');
        }

        $queue = $this->repo->searchOrders(['status' => ['Submitted', 'Pending Approval']]);

        return view('D1/sales_orders/approval', [
            'pageTitle'   => 'Antrean Approval Sales Order',
            'roleCode'    => $role,
            'activeMenu'  => 'mso_so_approval',
            'breadcrumbs' => [
                ['label' => $role === 'manajemen' ? 'Direksi' : 'Manager Sales', 'url' => site_url('dashboard/manager-so')],
                ['label' => 'Antrean Approval SO'],
            ],
            'orders'      => $queue,
        ]);
    }

    public function decide(int $id)
    {
        $role = strtolower(trim((string) session()->get('role_code')));
        if (! in_array($role, ['manager_sales', 'manajemen'], true)) {
            return $this->response->setStatusCode(403)
                ->setBody('403 Forbidden: Hanya Manager Sales atau Direksi/Pimpinan yang dapat menyetujui SO.');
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
                ->with('success', "Status Sales Order berhasil diperbarui menjadi {$newStatus}.");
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
