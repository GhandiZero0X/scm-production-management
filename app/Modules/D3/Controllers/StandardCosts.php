<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RoleDashboardService;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\ItemStandardCostService;
use App\Modules\D3\Services\SimplePdfBuilder;
use App\Modules\D3\Traits\ApiResponseTrait;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Controller Harga Standar D3.
 */
class StandardCosts extends BaseController
{
    use ApiResponseTrait;

    private ItemStandardCostService $service;

    public function __construct(?ItemStandardCostService $service = null)
    {
        $this->service = $service ?? Services::itemStandardCost();
    }

    public function index(): string|ResponseInterface
    {
        $filters = $this->filters();
        $allRows = $this->service->list($filters, $this->actor());

        $perPage    = 10;
        $total      = count($allRows);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page       = max(1, min($totalPages, (int) ($this->request->getGet('page') ?? 1)));
        $offset     = ($page - 1) * $perPage;
        $rows       = array_slice($allRows, $offset, $perPage);
        $from       = $total > 0 ? $offset + 1 : 0;
        $to         = $total > 0 ? $offset + count($rows) : 0;

        $pagination = [
            'page'        => $page,
            'per_page'    => $perPage,
            'total'       => $total,
            'total_pages' => $totalPages,
            'from'        => $from,
            'to'          => $to,
        ];

        if ($this->wantsJson()) {
            return $this->apiSuccess(
                ['items' => $rows],
                lang('Production.standard_costs.api_loaded'),
                200,
                'D3',
                ['pagination' => $pagination]
            );
        }

        return view('ppic/standard_costs/index', $this->viewData(lang('Production.standard_costs.index_title')) + [
            'filters'    => $filters,
            'rows'       => $rows,
            'pagination' => $pagination,
        ]);
    }

    public function detail(int $id): string|ResponseInterface
    {
        $detail = $this->service->find($id, $this->actor());
        if ($detail === null) {
            if ($this->wantsJson()) {
                return $this->apiError('VAL-004', lang('Production.standard_costs.flash_not_found'), 404);
            }
            throw PageNotFoundException::forPageNotFound();
        }

        $historyData = $this->service->historyByItem((int) $detail['item_id'], $this->actor());
        $detail['history'] = $historyData['history'];

        if ($this->wantsJson()) {
            return $this->apiSuccess($detail, lang('Production.standard_costs.api_detail_loaded'));
        }

        return view('ppic/standard_costs/detail', $this->viewData(lang('Production.standard_costs.detail_title')) + [
            'detail' => $detail,
        ]);
    }

    public function history(int $itemId): ResponseInterface
    {
        try {
            $data = $this->service->historyByItem($itemId, $this->actor());

            return $this->apiSuccess($data, lang('Production.standard_costs.api_history_loaded'));
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function create(): string
    {
        $items = $this->service->listEligibleItems($this->actor());

        return view('ppic/standard_costs/form', $this->viewData(lang('Production.standard_costs.create_title')) + [
            'mode'   => 'create',
            'items'  => $items,
            'detail' => null,
            'old'    => session()->getFlashdata('old') ?? [],
            'errors' => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function store(): ResponseInterface
    {
        $input = $this->extractInput();

        try {
            $created = $this->service->create($input, $this->actor());

            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiCreated(
                    $created,
                    lang('Production.standard_costs.flash_created_api'),
                    'D3',
                    ['redirect_url' => site_url('master/standard-costs')]
                ));
            }

            return redirect()->to(site_url('master/standard-costs'))
                ->with('success', lang('Production.standard_costs.flash_created'));
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiFromException($e));
            }

            return redirect()->back()
                ->withInput()
                ->with('errors', $this->extractErrors($e))
                ->with('old', $input);
        }
    }

    public function edit(int $id): string|ResponseInterface
    {
        $detail = $this->service->find($id, $this->actor());
        if ($detail === null) {
            return redirect()->to(site_url('master/standard-costs'))
                ->with('error', lang('Production.standard_costs.flash_not_found'));
        }

        $items = $this->service->listEligibleItems($this->actor());

        return view('ppic/standard_costs/form', $this->viewData(lang('Production.standard_costs.edit_title')) + [
            'mode'   => 'edit',
            'items'  => $items,
            'detail' => $detail,
            'old'    => session()->getFlashdata('old') ?? [],
            'errors' => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function update(int $id): ResponseInterface
    {
        $input = $this->extractInput();

        try {
            $updated = $this->service->update($id, $input, $this->actor());

            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiSuccess(
                    $updated,
                    lang('Production.standard_costs.flash_updated'),
                    200,
                    'D3',
                    ['redirect_url' => site_url('master/standard-costs')]
                ));
            }

            return redirect()->to(site_url('master/standard-costs'))
                ->with('success', lang('Production.standard_costs.flash_updated'));
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiFromException($e));
            }

            return redirect()->back()
                ->withInput()
                ->with('errors', $this->extractErrors($e))
                ->with('old', $input);
        }
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        try {
            $updated = $this->service->toggleStatus($id, $this->actor());
            $msg     = ! empty($updated['is_active'])
                ? lang('Production.standard_costs.flash_active')
                : lang('Production.standard_costs.flash_inactive');

            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiSuccess($updated, $msg));
            }

            return redirect()->to(site_url('master/standard-costs'))->with('success', $msg);
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiFromException($e));
            }

            return redirect()->to(site_url('master/standard-costs'))->with('error', $this->safeErrorMessage($e));
        }
    }

    public function deactivate(int $id): ResponseInterface
    {
        try {
            $result = $this->service->deactivate($id, $this->actor());
            $msg    = lang('Production.standard_costs.flash_inactive');

            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiSuccess($result, $msg));
            }

            return redirect()->to(site_url('master/standard-costs'))->with('success', $msg);
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiFromException($e));
            }

            return redirect()->to(site_url('master/standard-costs'))->with('error', $this->safeErrorMessage($e));
        }
    }




    /**
     * @return array<string, string>
     */
    private function filters(): array
    {
        $itemType  = strtoupper(trim((string) $this->request->getGet('item_type')));
        $rawStatus = $this->request->getGet('status');
        $status    = $rawStatus === null ? 'active' : strtolower(trim((string) $rawStatus));

        return [
            'q'         => trim((string) $this->request->getGet('q')),
            'item_type' => in_array($itemType, ['RM', 'JASA', 'QC_CONSUMABLE'], true) ? $itemType : '',
            'status'    => in_array($status, ['active', 'inactive', 'all'], true) ? $status : 'active',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(string $title): array
    {
        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $rootCrumb = $roleCode === 'admin_master'
            ? ['label' => lang('Production.standard_costs.crumb_master_ops'), 'url' => $dashUrl]
            : ['label' => lang('Production.bom.index_title'), 'url' => $dashUrl];

        return [
            'title'        => $title . ' - PT Jatim Food Nusantara',
            'pageTitle'    => $title,
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D3',
            'activeMenu'   => 'd3_standard_costs',
            'dashboardUrl' => $dashUrl,
            'canWrite'     => in_array($roleCode, ItemStandardCostService::WRITE_ROLES, true),
            'canDelete'    => in_array($roleCode, ItemStandardCostService::DELETE_ROLES, true),
            'canManage'    => in_array($roleCode, ItemStandardCostService::WRITE_ROLES, true),
            'canExportCsv' => in_array($roleCode, ['admin_master', 'ppic_manager'], true),
            'canExportPdf' => $roleCode === 'ppic_manager',
            'success'      => session()->getFlashdata('success'),
            'error'        => session()->getFlashdata('error'),
            'breadcrumbs'  => [
                $rootCrumb,
                ['label' => lang('Production.standard_costs.index_title'), 'url' => site_url('master/standard-costs')],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractInput(): array
    {
        if (str_contains((string) $this->request->getHeaderLine('Content-Type'), 'application/json')) {
            $decoded = $this->request->getJSON(true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $raw = $this->request->getRawInput();
        if ($raw !== []) {
            return $raw;
        }

        $post = $this->request->getPost();

        return is_array($post) ? $post : [];
    }

    private function wantsJson(): bool
    {
        return $this->request->isAJAX()
            || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json');
    }

    /**
     * @return array<string, mixed>
     */
    private function actor(): array
    {
        return [
            'user_id'        => (int) session()->get('user_id'),
            'actor_username' => (string) session()->get('username'),
            'role_code'      => (string) session()->get('role_code'),
            'ip_address'     => $this->request->getIPAddress(),
            'user_agent'     => substr((string) $this->request->getUserAgent()->getAgentString(), 0, 255),
            'source'         => 'app',
        ];
    }

    /**
     * @return list<string>
     */
    private function extractErrors(Throwable $e): array
    {
        if ($e instanceof DomainValidationException) {
            $errs = $e->getErrors();
            $flat = [];
            foreach ($errs as $val) {
                if (is_array($val)) {
                    foreach ($val as $msg) {
                        $flat[] = (string) $msg;
                    }
                } elseif (is_string($val)) {
                    $flat[] = $val;
                }
            }

            return $flat !== [] ? $flat : [$e->getMessage()];
        }

        return [lang('Production.standard_costs.err_generic')];
    }

    private function safeErrorMessage(Throwable $e): string
    {
        return $e instanceof DomainValidationException
            ? $e->getMessage()
            : lang('Production.standard_costs.err_generic');
    }

    private function withCsrfHeader(ResponseInterface $response): ResponseInterface
    {
        if (function_exists('csrf_hash')) {
            $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        }

        return $response;
    }

    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            return "'" . $value;
        }

        return $value;
    }
}
