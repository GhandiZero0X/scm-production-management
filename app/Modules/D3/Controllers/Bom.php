<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\SimplePdfBuilder;
use App\Modules\D3\Support\D3FieldErrors;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;

class Bom extends BaseController
{
    private PpicMasterService $service;

    public function __construct()
    {
        $this->service = Services::ppicMaster();
    }

    public function index()
    {
        $filters = $this->filters();
        $result = FinancialVisibility::sanitize($this->service->listBom($filters, 1, 10, true));
        $allRows = array_filter($filters, static fn (string $value): bool => $value !== '') === [] ? ($result['rows'] ?? []) : (FinancialVisibility::sanitize($this->service->listBom([], 1, 10, true))['rows'] ?? []);
        $activeCount = count(array_filter($allRows, static fn (array $r): bool => ! empty($r['is_active'])));
        return view('ppic/bom/index', $this->viewData(lang('Production.bom.index_title')) + [
            'filters' => $filters,
            'versions' => $this->service->bomVersions(),
            'result' => $result,
            'kpis' => [
                'active' => $activeCount,
                'inactive' => count($allRows) - $activeCount,
                'products' => count(array_unique(array_map(static fn (array $r): int => (int) ($r['item_fg_id'] ?? 0), $allRows))),
            ],
        ]);
    }

    public function detail(int $id)
    {
        $qty = (string) ($this->request->getGet('qty') ?: '1.0000');
        $detail = FinancialVisibility::sanitize($this->service->bomDetail($id, $qty));
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }
        return view('ppic/bom/detail', $this->viewData(lang('Production.bom.detail_title')) + [
            'detail'        => $detail,
            'previousDetail' => FinancialVisibility::sanitize($this->service->previousBomDetail($detail, $qty)),
            'errors'        => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function create()
    {
        return view('ppic/bom/form', $this->viewData(lang('Production.bom.create_title')) + $this->formData(null));
    }

    public function store()
    {
        try {
            $detail = $this->service->createBom($this->request->getPost(), $this->actor(), 'web');
            return redirect()->to(site_url('production/bom/' . $detail['id']))
                ->with('success', lang('Production.bom.flash_created', ['ver' => $detail['version']]))
                ->with('success_link', ['url' => site_url('production/bom/' . $detail['id']), 'label' => lang('Production.bom.flash_view_bom')]);
        } catch (DomainValidationException $e) {
            if ($this->wantsJson()) {
                return $this->jsonError($e);
            }
            ['fields' => $fieldErrors, 'general' => $generalErrors] = D3FieldErrors::fromException($e);
            return redirect()->back()->withInput()->with('errors', $generalErrors)->with('field_errors', $fieldErrors)->with('old', $this->request->getPost());
        }
    }

    public function edit(int $id)
    {
        $detail = $this->service->bomDetail($id);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }
        return view('ppic/bom/form', $this->viewData(lang('Production.bom.new_ver_title')) + $this->formData($detail));
    }

    public function update(int $id)
    {
        try {
            $detail = $this->service->updateBom($id, $this->request->getPost(), $this->actor(), 'web');
            $message = lang('Production.bom.flash_updated', ['ver' => $detail['version']]);
            return redirect()->to(site_url('production/bom/' . $detail['id']))->with('success', $message)
                ->with('success_link', ['url' => site_url('production/bom/' . $detail['id']), 'label' => lang('Production.bom.flash_view_bom')]);
        } catch (DomainValidationException $e) {
            if ($this->wantsJson()) {
                return $this->jsonError($e);
            }
            ['fields' => $fieldErrors, 'general' => $generalErrors] = D3FieldErrors::fromException($e);
            return redirect()->back()->withInput()->with('errors', $generalErrors)->with('field_errors', $fieldErrors)->with('old', $this->request->getPost());
        }
    }

    public function toggle(int $id)
    {
        try {
            $active = PpicMasterService::boolValue($this->request->getPost('is_active'));
            $detail = $this->service->toggleBom($id, $active, $this->actor(), 'web');
            return redirect()->to(site_url('production/bom/' . $detail['id']))
                ->with('success', lang('Production.bom.flash_toggled', ['ver' => $detail['version']]))
                ->with('success_link', ['url' => site_url('production/bom/' . $detail['id']), 'label' => lang('Production.bom.flash_view_bom')]);
        } catch (DomainValidationException $e) {
            if ($this->wantsJson()) {
                return $this->jsonError($e);
            }
            return redirect()->back()->with('error', implode(' ', $this->errors($e)));
        }
    }




    private function formData(?array $detail): array
    {
        return [
            'detail' => $detail,
            'products' => $this->service->bomProducts($detail === null),
            'components' => FinancialVisibility::sanitize($this->service->bomComponentItems()),
            'levelNames' => PpicMasterService::LEVEL_NAMES,
            'old' => session()->getFlashdata('old') ?? [],
            'errors' => session()->getFlashdata('errors') ?? [],
            'fieldErrors' => session()->getFlashdata('field_errors') ?? [],
        ];
    }

    private function filters(): array
    {
        $status = (string) $this->request->getGet('status');
        $version = (int) $this->request->getGet('version');
        return [
            'q' => mb_substr(trim(is_scalar($this->request->getGet('q')) ? (string) $this->request->getGet('q') : ''), 0, 100),
            'status' => in_array($status, ['active', 'inactive', 'belum_default'], true) ? $status : '',
            'version' => $version > 0 ? (string) $version : '',
        ];
    }

    private function hasPermission(string ...$codes): bool
    {
        return array_intersect($codes, session()->get('permissions') ?? []) !== [];
    }

    private function viewData(string $title): array
    {
        return [
            'title' => $title . ' - PT Jatim Food Nusantara',
            'userName' => session()->get('full_name'), 'roleCode' => session()->get('role_code'),
            'userRole' => session()->get('role_name'), 'domainCode' => 'D3',
            'activeMenu' => 'ppic_bom',
            'canManage' => $this->hasPermission('d3.ppic.manage'),
            'canExport' => $this->hasPermission('d3.ppic.manage', 'd3.production.manage'),
            'canView' => $this->hasPermission('d3.ppic.manage', 'd3.production.manage'),
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'success' => session()->getFlashdata('success'), 'error' => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => lang('Production.bom.crumb_ppic'), 'url' => site_url('dashboard/ppic')],
                ['label' => lang('Production.bom.index_title'), 'url' => site_url('production/bom')],
                ['label' => $title, 'url' => null],
            ],
        ];
    }

    private function actor(): array
    {
        return ['id' => (int) session()->get('user_id'), 'username' => session()->get('username'), 'full_name' => (string) (session()->get('full_name') ?? ''), 'role_code' => session()->get('role_code'), 'ip' => $this->request->getIPAddress(), 'user_agent' => $this->request->getUserAgent()->getAgentString()];
    }

    private function errors(DomainValidationException $e): array
    {
        ['fields' => $fieldErrors, 'general' => $generalErrors] = D3FieldErrors::fromException($e);
        return $generalErrors !== [] ? $generalErrors : array_values($fieldErrors);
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
}
