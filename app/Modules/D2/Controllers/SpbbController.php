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
 * Web UI & AJAX Controller for SPBB FEFO (warehouse/spbb).
 */
class SpbbController extends BaseController
{
    use ApiResponseTrait;

    private const VALID_TABS = ['queue', 'awal', 'lanjutan', 'wo_qc', 'history'];

    public function index(): string
    {
        $tab = strtolower(trim((string) ($this->request->getGet('tab') ?? 'queue')));
        if (! in_array($tab, self::VALID_TABS, true)) {
            $tab = 'queue';
        }

        $filters = [
            'tab'        => $tab,
            'q'          => trim((string) ($this->request->getGet('q') ?? '')),
            'spbb_type'  => strtoupper(trim((string) ($this->request->getGet('spbb_type') ?? ''))),
            'wo_type'    => strtoupper(trim((string) ($this->request->getGet('wo_type') ?? ''))),
            'pro_id'     => trim((string) ($this->request->getGet('pro_id') ?? '')),
            'start_date' => trim((string) ($this->request->getGet('start_date') ?? '')),
            'end_date'   => trim((string) ($this->request->getGet('end_date') ?? '')),
            'page'       => max(1, (int) ($this->request->getGet('page') ?? 1)),
            'per_page'   => 10,
        ];

        $service     = Services::spbbPosting();
        $filterError = null;
        $queueData   = null;
        $historyData = null;

        if ($tab === 'history') {
            try {
                $historyData = $service->listHistory($filters);
            } catch (DomainValidationException $e) {
                $filterError = $e->getMessage();
                $historyData = [
                    'pro_groups'      => [],
                    'total_spbb_docs' => 0,
                    'pagination'      => ['page' => 1, 'per_page' => 10, 'total' => 0, 'total_pages' => 0, 'from' => 0, 'to' => 0],
                    'pro_options'     => [],
                    'kpi'             => $service->getKpiSummary(),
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

        return view('warehouse/spbb/index', [
            'title'        => 'Pengeluaran Bahan Baku (SPBB FEFO) - PT Jatim Food Nusantara',
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D2',
            'activeMenu'   => 'd2_spbb',
            'dashboardUrl' => $dashUrl,
            'badges'       => $sidebar['badges'],
            'notifCount'   => $sidebar['notif_count'],
            'canProcess'   => $roleCode === 'warehouse',
            'breadcrumbs'  => [
                ['label' => 'Penerimaan & Produksi', 'url' => $dashUrl],
                ['label' => 'SPBB FEFO', 'url' => null],
            ],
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
        $data = Services::spbbPosting()->getProcessFormData($id);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound("Dokumen SPBB #{$id} tidak ditemukan.");
        }

        if (! empty($data['already_posted'])) {
            return redirect()->to(site_url("warehouse/spbb/{$id}?mode=single"))
                ->with('info', "Dokumen {$data['spbb']['spbb_number']} sudah berstatus Posted.");
        }

        $spbb     = $data['spbb'];
        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);

        $typeTitleMap = [
            'AWAL'     => 'Posting SPBB FEFO',
            'LANJUTAN' => 'Posting SPBB Lanjutan',
            'WO_QC'    => 'Posting SPBB WO-QC',
        ];
        $pageTitle = ($typeTitleMap[$spbb['spbb_type']] ?? 'Posting SPBB') . ' — ' . $spbb['spbb_number'];

        return view('warehouse/spbb/process', [
            'title'        => $pageTitle . ' - PT Jatim Food Nusantara',
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D2',
            'activeMenu'   => 'd2_spbb',
            'dashboardUrl' => $dashUrl,
            'badges'       => $sidebar['badges'],
            'notifCount'   => $sidebar['notif_count'],
            'breadcrumbs'  => [
                ['label' => 'SPBB FEFO', 'url' => site_url('warehouse/spbb')],
                ['label' => 'Proses ' . $spbb['spbb_number'], 'url' => null],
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

            $posted = Services::spbbPosting()->postSpbb(
                $id,
                $payload,
                $actorId,
                $idempotencyKey !== '' ? $idempotencyKey : null,
                $context
            );

            $posted['redirect_url'] = site_url("warehouse/spbb/{$id}?mode=single");

            $response = $this->apiSuccess(
                $posted,
                "SPBB {$posted['spbb_number']} berhasil diposting.",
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
        $mode = strtolower(trim((string) ($this->request->getGet('mode') ?? 'single')));
        if (! in_array($mode, ['pro', 'single'], true)) {
            $mode = 'single';
        }

        $preview = Services::spbbPosting()->getPrintPreviewData($id, $mode);
        if ($preview === null) {
            throw PageNotFoundException::forPageNotFound("Dokumen SPBB #{$id} tidak ditemukan.");
        }

        $roleCode = (string) session()->get('role_code');
        if (! empty($preview['is_requested'])) {
            $spbbNum = $preview['spbb']['spbb_number'];
            if ($roleCode === 'warehouse') {
                return redirect()->to(site_url("warehouse/spbb/{$id}/process"))
                    ->with('info', "Dokumen {$spbbNum} masih berstatus Requested dan perlu diposting terlebih dahulu.");
            }

            return redirect()->to(site_url('warehouse/spbb'))
                ->with('info', "Dokumen {$spbbNum} masih berstatus Requested.");
        }

        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);
        $spbb     = $preview['spbb'];
        $pro      = $preview['pro'];

        $crumbLabel = $mode === 'pro' ? 'Rekap ' . $pro['pro_number'] : $spbb['spbb_number'];

        return view('warehouse/spbb/show', [
            'title'        => 'Pratinjau Cetak SPBB ' . $crumbLabel . ' - PT Jatim Food Nusantara',
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D2',
            'activeMenu'   => 'd2_spbb',
            'dashboardUrl' => $dashUrl,
            'badges'       => $sidebar['badges'],
            'notifCount'   => $sidebar['notif_count'],
            'breadcrumbs'  => [
                ['label' => 'SPBB FEFO', 'url' => site_url('warehouse/spbb')],
                ['label' => 'Riwayat SPBB', 'url' => site_url('warehouse/spbb?tab=history')],
                ['label' => $crumbLabel, 'url' => null],
            ],
            'preview'      => $preview,
            'infoMessage'  => session()->getFlashdata('info'),
        ]);
    }

    public function exportPlaceholder(int $id): ResponseInterface
    {
        $mode = strtolower(trim((string) ($this->request->getGet('mode') ?? 'single')));
        if (! in_array($mode, ['pro', 'single'], true)) {
            $mode = 'single';
        }

        $msg = 'Fitur Export PDF SPBB akan tersedia pada modul Ekspor Dokumen (Branch 8).';
        if ($this->request->isAJAX()) {
            return $this->response->setStatusCode(501)->setJSON([
                'status'  => 'error',
                'message' => $msg,
            ]);
        }

        return redirect()->to(site_url("warehouse/spbb/{$id}?mode={$mode}"))
            ->with('info', $msg);
    }

    public function exportProPlaceholder(int $proId): ResponseInterface
    {
        $msg = "Fitur Export PDF Rekap PRO #{$proId} akan tersedia pada modul Ekspor Dokumen (Branch 8).";
        if ($this->request->isAJAX()) {
            return $this->response->setStatusCode(501)->setJSON([
                'status'  => 'error',
                'message' => $msg,
            ]);
        }

        return redirect()->to(site_url('warehouse/spbb?tab=history'))
            ->with('info', $msg);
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
