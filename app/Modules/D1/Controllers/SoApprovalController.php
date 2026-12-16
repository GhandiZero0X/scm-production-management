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
        if ((string) session()->get('role_code') !== 'manager_so') {
            return redirect()->to(site_url('sales/orders'))->with('error', 'VAL-003: Halaman khusus Manager SO.');
        }

        $queue = $this->repo->searchOrders(['status' => ['Submitted', 'Pending Approval']]);

        return view('D1/sales_orders/approval', [
            'pageTitle'   => 'Antrean Approval Sales Order',
            'roleCode'    => 'manager_so',
            'activeMenu'  => 'mso_so_approval',
            'breadcrumbs' => [
                ['label' => 'Manager SO', 'url' => site_url('dashboard/manager-so')],
                ['label' => 'Antrean Approval SO'],
            ],
            'orders'      => $queue,
        ]);
    }

    public function decide(int $id)
    {
        if ((string) session()->get('role_code') !== 'manager_so') {
            return redirect()->to(site_url('sales/orders'))->with('error', 'VAL-003: Hanya Manager SO yang dapat menyetujui SO.');
        }

        try {
            $managerId   = (int) (session()->get('user_id') ?? 0);
            $rawDecision = strtoupper(trim((string) ($this->request->getPost('decision') ?? $this->request->getPost('action') ?? '')));
            $decision    = match ($rawDecision) {
                'APPROVE', 'SETUJUI', 'APPROVED'       => 'APPROVE',
                'REVISE', 'REVISI', 'RETURN_REVISION' => 'REVISE',
                default                               => $rawDecision,
            };
            $notes = trim((string) $this->request->getPost('notes'));

            $newStatus = $this->approval->decide($id, $decision, $notes, $managerId);

            return redirect()->to(site_url('manager-so/so-approval'))
                ->with('success', "Status Sales Order berhasil diperbarui menjadi {$newStatus}.");
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }
}
