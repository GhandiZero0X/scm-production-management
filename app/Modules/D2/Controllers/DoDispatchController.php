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
 * Web UI & AJAX Controller for Barang Keluar DO (warehouse/do-dispatch).
 */
class DoDispatchController extends BaseController
{
    use ApiResponseTrait;

    private const VALID_TABS = ['queue', 'history'];

    public function index(): string
    {
        $tab = strtolower(trim((string) ($this->request->getGet('tab') ?? 'queue')));
        if (! in_array($tab, self::VALID_TABS, true)) {
            $tab = 'queue';
        }

        $filters = [
            'tab'            => $tab,
            'q'              => trim((string) ($this->request->getGet('q') ?? '')),
            'do_type'        => strtoupper(trim((string) ($this->request->getGet('do_type') ?? ''))),
            'warehouse_code' => strtoupper(trim((string) ($this->request->getGet('warehouse_code') ?? ''))),
            'status'         => trim((string) ($this->request->getGet('status') ?? '')),
            'start_date'     => trim((string) ($this->request->getGet('start_date') ?? '')),
            'end_date'       => trim((string) ($this->request->getGet('end_date') ?? '')),
            'page'           => max(1, (int) ($this->request->getGet('page') ?? 1)),
            'per_page'       => 10,
        ];

        $service     = Services::doDispatch();
        $filterError = null;
        $queueData   = null;
        $historyData = null;

        if ($tab === 'history') {
            try {
                $historyData = $service->listHistory($filters);
            } catch (DomainValidationException $e) {
                $filterError = $e->getMessage();
                $historyData = [
                    'items'      => [],
                    'pagination' => ['page' => 1, 'per_page' => 10, 'total' => 0, 'total_pages' => 0, 'from' => 0, 'to' => 0],
                    'kpi'        => $service->getKpiSummary(),
                ];
            }
            $kpi = $historyData['kpi'];
        } else {
            $queueData = $service->listQueue($filters);
            $kpi       = $queueData['kpi'];
        }

        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);

        $breadcrumbs = [
            ['label' => 'Pengiriman & Retur', 'url' => $dashUrl],
            [
                'label' => 'Barang Keluar DO',
                'url'   => $tab === 'history' ? site_url('warehouse/do-dispatch?tab=queue') : null,
            ],
        ];
        if ($tab === 'history') {
            $breadcrumbs[] = ['label' => 'Riwayat Pengeluaran DO', 'url' => null];
        }

        return view('warehouse/do_dispatch/index', [
            'title'        => 'Barang Keluar DO - PT Jatim Food Nusantara',
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D2',
            'activeMenu'   => 'd2_do_out',
            'dashboardUrl' => $dashUrl,
            'badges'       => $sidebar['badges'],
            'notifCount'   => $sidebar['notif_count'],
            'canDispatch'  => $roleCode === 'warehouse',
            'breadcrumbs'  => $breadcrumbs,
            'tab'          => $tab,
            'filters'      => $filters,
            'filterError'  => $filterError,
            'kpi'          => $kpi,
            'queueData'    => $queueData,
            'historyData'  => $historyData,
            'infoMessage'  => session()->getFlashdata('info'),
        ]);
    }

    /**
     * @return string|RedirectResponse
     */
    public function process(int $id)
    {
        $data = Services::doDispatch()->getProcessFormData($id);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound("Dokumen Delivery Order #{$id} tidak ditemukan.");
        }

        if (! empty($data['already_dispatched'])) {
            $doNum = (string) ($data['do']['do_number'] ?? '');

            return redirect()->to(site_url("warehouse/do-dispatch/{$id}"))
                ->with('info', "Dokumen {$doNum} sudah berstatus {$data['do']['status']}.");
        }

        $do       = $data['do'];
        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);

        return view('warehouse/do_dispatch/process', [
            'title'        => 'Picking & Posting Barang Keluar DO — ' . $do['do_number'] . ' - PT Jatim Food Nusantara',
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D2',
            'activeMenu'   => 'd2_do_out',
            'dashboardUrl' => $dashUrl,
            'badges'       => $sidebar['badges'],
            'notifCount'   => $sidebar['notif_count'],
            'breadcrumbs'  => [
                ['label' => 'Barang Keluar DO', 'url' => site_url('warehouse/do-dispatch')],
                ['label' => 'Proses ' . $do['do_number'], 'url' => null],
            ],
            'data'         => $data,
        ]);
    }

    public function post(int $id): ResponseInterface
    {
        try {
            $payload = $this->request->getJSON(true);
            if (! is_array($payload)) {
                $post    = $this->request->getPost();
                $payload = is_array($post) ? $post : [];
            }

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

            $posted = Services::doDispatch()->postDispatch(
                $id,
                $payload,
                $actorId,
                $idempotencyKey !== '' ? $idempotencyKey : null,
                $context
            );

            $posted['redirect_url'] = site_url("warehouse/do-dispatch/{$id}");

            $response = $this->apiSuccess(
                $posted,
                "Barang Keluar DO {$posted['do_number']} berhasil diposting.",
                200,
                'D2'
            );

            return $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        } catch (Throwable $e) {
            $response = $this->apiFromException($e);

            return $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        }
    }

    /**
     * @return string|RedirectResponse
     */
    public function show(int $id)
    {
        $detail = Services::doDispatch()->getDispatchDetail($id);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound("Dokumen Delivery Order #{$id} tidak ditemukan.");
        }

        $roleCode = (string) session()->get('role_code');
        if (! empty($detail['is_pending'])) {
            $doNum = (string) ($detail['do']['do_number'] ?? '');
            if ($roleCode === 'warehouse') {
                return redirect()->to(site_url("warehouse/do-dispatch/{$id}/process"))
                    ->with('info', "Dokumen {$doNum} masih berstatus Siap Kirim dan perlu diproses terlebih dahulu.");
            }

            return redirect()->to(site_url('warehouse/do-dispatch'))
                ->with('info', "Dokumen {$doNum} masih berstatus Siap Kirim.");
        }

        $dashUrl = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar = $this->resolveSidebar($roleCode);
        $do      = $detail['do'];

        return view('warehouse/do_dispatch/show', [
            'title'        => 'Detail Pengeluaran DO ' . $do['do_number'] . ' - PT Jatim Food Nusantara',
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D2',
            'activeMenu'   => 'd2_do_out',
            'dashboardUrl' => $dashUrl,
            'badges'       => $sidebar['badges'],
            'notifCount'   => $sidebar['notif_count'],
            'breadcrumbs'  => [
                ['label' => 'Barang Keluar DO', 'url' => site_url('warehouse/do-dispatch')],
                ['label' => 'Riwayat', 'url' => site_url('warehouse/do-dispatch?tab=history')],
                ['label' => $do['do_number'], 'url' => null],
            ],
            'detail'       => $detail,
            'infoMessage'  => session()->getFlashdata('info'),
        ]);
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
