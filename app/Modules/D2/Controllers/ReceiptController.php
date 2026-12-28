<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RoleDashboardService;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Web UI & AJAX Controller for IR Receipt & Return Receipt (warehouse/receipts).
 */
class ReceiptController extends BaseController
{
    use ApiResponseTrait;

    private const VALID_TABS = ['ir_queue', 'ir_history', 'return_queue', 'return_history'];

    public function index(): string
    {
        $tab = strtolower(trim((string) ($this->request->getGet('tab') ?? 'ir_queue')));
        if (! in_array($tab, self::VALID_TABS, true)) {
            $tab = 'ir_queue';
        }

        $filters = [
            'tab'           => $tab,
            'q'             => trim((string) ($this->request->getGet('q') ?? '')),
            'queue_type'    => strtoupper(trim((string) ($this->request->getGet('queue_type') ?? ''))),
            'receipt_type'  => strtolower(trim((string) ($this->request->getGet('receipt_type') ?? ''))),
            'qc_category'   => strtoupper(trim((string) ($this->request->getGet('qc_category') ?? ''))),
            'approved_date' => trim((string) ($this->request->getGet('approved_date') ?? '')),
            'return_status' => trim((string) ($this->request->getGet('return_status') ?? '')),
            'location_code' => trim((string) ($this->request->getGet('location_code') ?? '')),
            'start_date'    => trim((string) ($this->request->getGet('start_date') ?? '')),
            'end_date'      => trim((string) ($this->request->getGet('end_date') ?? '')),
            'page'          => max(1, (int) ($this->request->getGet('page') ?? 1)),
            'per_page'      => 10,
        ];

        $irService  = Services::irReceiptPosting();
        $retService = Services::returnReceiptPosting();

        $irKpi  = $irService->getKpiSummary();
        $retKpi = $retService->getKpiSummary();

        $isReturnTab        = in_array($tab, ['return_queue', 'return_history'], true);
        $whDefectLocations  = $isReturnTab ? $retService->getWhDefectLocations() : [];
        $filterError        = null;
        $tabData            = [];

        try {
            if ($tab === 'ir_queue') {
                $tabData = $irService->listQueue($filters);
            } elseif ($tab === 'ir_history') {
                $tabData = $irService->listHistory($filters);
            } elseif ($tab === 'return_queue') {
                $tabData = $retService->listQueue($filters);
            } else {
                $tabData = $retService->listHistory($filters);
            }
        } catch (DomainValidationException $e) {
            $filterError = $e->getMessage();
            $tabData     = [
                'rows'       => [],
                'items'      => [],
                'total_rows' => 0,
                'pagination' => ['page' => 1, 'per_page' => 10, 'total' => 0, 'total_pages' => 0, 'from' => 0, 'to' => 0],
            ];
        }

        $roleCode       = (string) session()->get('role_code');
        $dashUrl        = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar        = $this->resolveSidebar($roleCode);
        $receiptSection = $isReturnTab ? 'return' : 'ir';

        $breadcrumbs = [
            ['label' => $isReturnTab ? lang('Warehouse.receipts.bc_group_return') : lang('Warehouse.receipts.bc_group_ir'), 'url' => $dashUrl],
            [
                'label' => $isReturnTab ? lang('Warehouse.receipts.bc_return') : lang('Warehouse.receipts.bc_ir'),
                'url'   => $tab === 'return_history' ? site_url('warehouse/receipts?tab=return_queue') : null,
            ],
        ];
        if ($tab === 'return_history') {
            $breadcrumbs[] = ['label' => lang('Warehouse.receipts.bc_history'), 'url' => null];
        }

        return view('warehouse/receipts/index', [
            'title'             => $isReturnTab ? lang('Warehouse.receipts.return_page_title') : lang('Warehouse.receipts.ir_page_title'),
            'userName'          => session()->get('full_name'),
            'roleCode'          => $roleCode,
            'userRole'          => session()->get('role_name'),
            'domainCode'        => 'D2',
            'activeMenu'        => $isReturnTab ? 'wh_return_receipt' : 'd2_receipts',
            'receiptSection'    => $receiptSection,
            'dashboardUrl'      => $dashUrl,
            'badges'            => $sidebar['badges'],
            'notifCount'        => $sidebar['notif_count'],
            'canPost'           => $roleCode === 'warehouse',
            'breadcrumbs'       => $breadcrumbs,
            'tab'               => $tab,
            'filters'           => $filters,
            'filterError'       => $filterError,
            'irKpi'             => $irKpi,
            'retKpi'            => $retKpi,
            'whDefectLocations' => $whDefectLocations,
            'tabData'           => $tabData,
            'infoMessage'       => session()->getFlashdata('info'),
        ]);
    }

    /**
     * @return string|RedirectResponse
     */
    public function irForm(int $irId)
    {
        $holdResolutionId = $this->request->getGet('hold_resolution_id');
        $holdResInt       = ($holdResolutionId !== null && $holdResolutionId !== '')
            ? (int) $holdResolutionId
            : null;

        try {
            $data = Services::irReceiptPosting()->getFormData($irId, $holdResInt);
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('warehouse/receipts?tab=ir_queue'))
                ->with('info', $e->getMessage());
        }

        if ($data === null) {
            throw PageNotFoundException::forPageNotFound(lang('Warehouse.receipts.flash_ir_not_found', ['id' => $irId]));
        }

        if (! empty($data['already_posted'])) {
            $existingId = (int) $data['existing_receipt_id'];

            return redirect()->to(site_url("warehouse/receipts/ir/{$existingId}"))
                ->with('info', lang('Warehouse.receipts.flash_already_posted', ['doc' => $data['ir_receipt_number']]));
        }

        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);
        $ir       = $data['ir'] ?? [];

        return view('warehouse/receipts/ir_form', [
            'title'          => lang('Warehouse.receipts.ir_form_page_title', ['doc' => (string) ($data['preview_ir_receipt_no'] ?? '')]),
            'userName'       => session()->get('full_name'),
            'roleCode'       => $roleCode,
            'userRole'       => session()->get('role_name'),
            'domainCode'     => 'D2',
            'activeMenu'     => 'd2_receipts',
            'receiptSection' => 'ir',
            'dashboardUrl'   => $dashUrl,
            'badges'         => $sidebar['badges'],
            'notifCount'     => $sidebar['notif_count'],
            'breadcrumbs'    => [
                ['label' => lang('Warehouse.receipts.bc_ir'), 'url' => site_url('warehouse/receipts?tab=ir_queue')],
                ['label' => lang('Warehouse.receipts.bc_post_ir', ['doc' => (string) ($ir['ir_number'] ?? '')]), 'url' => null],
            ],
            'data' => $data,
        ]);
    }

    public function irPost(int $irId): ResponseInterface
    {
        try {
            $payload = $this->request->getJSON(true);
            if (! is_array($payload)) {
                $post    = $this->request->getPost();
                $payload = is_array($post) ? $post : [];
            }

            $payload['inspection_report_id'] = $irId;

            $idempotencyKey = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
            if ($idempotencyKey === '' && isset($payload['idempotency_key'])) {
                $idempotencyKey = trim((string) $payload['idempotency_key']);
            }

            $actorId = (int) (session()->get('user_id') ?? 0);
            $context = [
                'actor_username' => session()->get('username'),
                'role_code'      => session()->get('role_code'),
                'ip_address'     => $this->request->getIPAddress(),
                'user_agent'     => $this->request->getUserAgent()->getAgentString(),
            ];

            $posted = Services::irReceiptPosting()->postIrReceipt(
                $payload,
                $actorId,
                $idempotencyKey !== '' ? $idempotencyKey : null,
                $context
            );

            $posted['redirect_url'] = site_url('warehouse/receipts/ir/' . $posted['id']);

            $response = $this->apiCreated(
                $posted,
                lang('Warehouse.receipts.flash_ir_posted', ['doc' => $posted['ir_receipt_number']]),
                'D2'
            );

            return $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        } catch (Throwable $e) {
            $response = $this->apiFromException($e);

            return $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        }
    }

    public function irShow(int $irReceiptId): string
    {
        $detail = Services::irReceiptPosting()->getReceiptDetail($irReceiptId);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound(lang('Warehouse.receipts.flash_ir_rec_not_found', ['id' => $irReceiptId]));
        }

        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);
        $receipt  = $detail['receipt'];

        return view('warehouse/receipts/ir_show', [
            'title'          => lang('Warehouse.receipts.ir_show_page_title', ['doc' => $receipt['ir_receipt_number']]),
            'userName'       => session()->get('full_name'),
            'roleCode'       => $roleCode,
            'userRole'       => session()->get('role_name'),
            'domainCode'     => 'D2',
            'activeMenu'     => 'd2_receipts',
            'receiptSection' => 'ir',
            'dashboardUrl'   => $dashUrl,
            'badges'         => $sidebar['badges'],
            'notifCount'     => $sidebar['notif_count'],
            'breadcrumbs'    => [
                ['label' => lang('Warehouse.receipts.bc_ir'), 'url' => site_url('warehouse/receipts?tab=ir_history')],
                ['label' => lang('Warehouse.receipts.bc_detail', ['doc' => $receipt['ir_receipt_number']]), 'url' => null],
            ],
            'detail'      => $detail,
            'infoMessage' => session()->getFlashdata('info'),
        ]);
    }

    /**
     * @return string|RedirectResponse
     */
    public function returnForm(int $salesReturnId)
    {
        try {
            $data = Services::returnReceiptPosting()->getFormData($salesReturnId);
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('warehouse/receipts?tab=return_queue'))
                ->with('info', $e->getMessage());
        }

        if ($data === null) {
            throw PageNotFoundException::forPageNotFound(lang('Warehouse.receipts.flash_ret_not_found', ['id' => $salesReturnId]));
        }

        if (! empty($data['already_posted'])) {
            $existingId = (int) $data['existing_receipt_id'];

            return redirect()->to(site_url("warehouse/receipts/return/{$existingId}"))
                ->with('info', lang('Warehouse.receipts.flash_already_posted', ['doc' => $data['rr_number']]));
        }

        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);
        $ret      = $data['sales_return'] ?? [];

        return view('warehouse/receipts/return_form', [
            'title'          => lang('Warehouse.receipts.return_form_page_title', ['doc' => (string) ($data['preview_rr_number'] ?? '')]),
            'userName'       => session()->get('full_name'),
            'roleCode'       => $roleCode,
            'userRole'       => session()->get('role_name'),
            'domainCode'     => 'D2',
            'activeMenu'     => 'wh_return_receipt',
            'receiptSection' => 'return',
            'dashboardUrl'   => $dashUrl,
            'badges'         => $sidebar['badges'],
            'notifCount'     => $sidebar['notif_count'],
            'breadcrumbs'    => [
                ['label' => lang('Warehouse.receipts.bc_return'), 'url' => site_url('warehouse/receipts?tab=return_queue')],
                ['label' => lang('Warehouse.receipts.bc_queue'), 'url' => site_url('warehouse/receipts?tab=return_queue')],
                ['label' => lang('Warehouse.receipts.bc_return_form'), 'url' => null],
            ],
            'data' => $data,
        ]);
    }

    public function returnPost(int $salesReturnId): ResponseInterface
    {
        try {
            $payload = $this->request->getJSON(true);
            if (! is_array($payload)) {
                $post    = $this->request->getPost();
                $payload = is_array($post) ? $post : [];
            }

            $payload['sales_return_id'] = $salesReturnId;

            $idempotencyKey = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
            if ($idempotencyKey === '' && isset($payload['idempotency_key'])) {
                $idempotencyKey = trim((string) $payload['idempotency_key']);
            }

            $actorId = (int) (session()->get('user_id') ?? 0);
            $context = [
                'actor_username' => session()->get('username'),
                'role_code'      => session()->get('role_code'),
                'ip_address'     => $this->request->getIPAddress(),
                'user_agent'     => $this->request->getUserAgent()->getAgentString(),
            ];

            $posted = Services::returnReceiptPosting()->postReturnReceipt(
                $payload,
                $actorId,
                $idempotencyKey !== '' ? $idempotencyKey : null,
                $context
            );

            $posted['redirect_url'] = site_url('warehouse/receipts/return/' . $posted['id']);

            $response = $this->apiCreated(
                $posted,
                lang('Warehouse.receipts.flash_rr_posted', ['doc' => $posted['rr_number']]),
                'D2'
            );

            return $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        } catch (Throwable $e) {
            $response = $this->apiFromException($e);

            return $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        }
    }

    public function returnShow(int $rrId): string
    {
        $detail = Services::returnReceiptPosting()->getReceiptDetail($rrId);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound(lang('Warehouse.receipts.flash_rr_not_found', ['id' => $rrId]));
        }

        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);
        $receipt  = $detail['receipt'];

        return view('warehouse/receipts/return_show', [
            'title'          => lang('Warehouse.receipts.return_show_page_title', ['doc' => $receipt['rr_number']]),
            'userName'       => session()->get('full_name'),
            'roleCode'       => $roleCode,
            'userRole'       => session()->get('role_name'),
            'domainCode'     => 'D2',
            'activeMenu'     => 'wh_return_receipt',
            'receiptSection' => 'return',
            'dashboardUrl'   => $dashUrl,
            'badges'         => $sidebar['badges'],
            'notifCount'     => $sidebar['notif_count'],
            'breadcrumbs'    => [
                ['label' => lang('Warehouse.receipts.bc_return'), 'url' => site_url('warehouse/receipts?tab=return_queue')],
                ['label' => lang('Warehouse.receipts.bc_history'), 'url' => site_url('warehouse/receipts?tab=return_history')],
                ['label' => lang('Warehouse.receipts.bc_detail', ['doc' => $receipt['rr_number']]), 'url' => null],
            ],
            'detail'      => $detail,
            'infoMessage' => session()->getFlashdata('info'),
        ]);
    }

    public function redirectIr(): RedirectResponse
    {
        return redirect()->to(site_url('warehouse/receipts?tab=ir_queue'));
    }

    public function redirectReturn(): RedirectResponse
    {
        return redirect()->to(site_url('warehouse/receipts?tab=return_queue'));
    }

    /**
     * @return array{badges: array<string, int>, notif_count: int}
     */
    private function resolveSidebar(string $roleCode): array
    {
        if ($roleCode === 'warehouse') {
            return Services::warehouseDashboard()->getSidebarSummary();
        }

        return ['badges' => [], 'notif_count' => 0];
    }
}
