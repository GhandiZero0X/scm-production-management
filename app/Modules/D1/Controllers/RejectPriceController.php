<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ExcelExportService;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Services\RejectPriceSchemeService;
use App\Modules\D1\Traits\ApiResponseTrait;
use Config\Services;
use Modules\Core\Services\CoreCsvExportService;
use Throwable;

class RejectPriceController extends BaseController
{
    use ApiResponseTrait;

    private RejectPriceSchemeService $service;
    private ExcelExportService $excelExport;

    public function __construct(
        ?RejectPriceSchemeService $service = null,
        ?CoreCsvExportService $csvExport = null,
        ?ExcelExportService $excelExport = null
    ) {
        $this->service     = $service ?? Services::rejectPriceScheme();
        $this->excelExport = $excelExport ?? new ExcelExportService();
    }

    public function index()
    {
        $filters = [
            'q'      => trim((string) $this->request->getGet('q')),
            'status' => trim((string) $this->request->getGet('status')),
        ];

        $allRows    = $this->service->list($filters);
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
                lang('Admin.pricing.reject_flash_loaded'),
                200,
                'D1',
                ['pagination' => $pagination]
            );
        }

        $roleCode = (string) session('role_code');

        return view('admin/pricing/reject_prices_index', [
            'title'       => lang('Admin.pricing.reject_page_title'),
            'pageTitle'   => lang('Admin.pricing.reject_title'),
            'domainCode'  => 'D1',
            'activeMenu'  => $this->resolveActiveMenu($roleCode),
            'breadcrumbs' => [
                ['label' => lang('Admin.pricing.bc_group')],
                ['label' => lang('Admin.pricing.tab_reject')],
            ],
            'rows'       => $rows,
            'filters'    => $filters,
            'pagination' => $pagination,
            'canWrite'   => in_array($roleCode, RejectPriceSchemeService::WRITE_ROLES, true),
            'canDelete'  => in_array($roleCode, RejectPriceSchemeService::DELETE_ROLES, true),
        ]);
    }

    public function create()
    {
        $roleCode = (string) session('role_code');

        return view('admin/pricing/reject_prices_form', [
            'title'       => lang('Admin.pricing.reject_create_page_title'),
            'pageTitle'   => lang('Admin.pricing.reject_create_title'),
            'domainCode'  => 'D1',
            'activeMenu'  => $this->resolveActiveMenu($roleCode),
            'breadcrumbs' => [
                ['label' => lang('Admin.pricing.bc_group')],
                ['label' => lang('Admin.pricing.tab_reject'), 'url' => site_url('master/reject-prices')],
                ['label' => lang('Admin.pricing.bc_reject_create')],
            ],
            'mode'    => 'create',
            'record'  => null,
            'fgItems' => $this->service->listActiveFgItems(),
        ]);
    }

    public function store()
    {
        $input = $this->extractInput();

        try {
            $created = $this->service->create($input);

            if ($this->wantsJson()) {
                return $this->apiCreated(
                    $created,
                    lang('Admin.pricing.reject_flash_created'),
                    'D1',
                    ['redirect_url' => site_url('master/reject-prices')]
                );
            }

            return redirect()->to(site_url('master/reject-prices'))
                ->with('success', lang('Admin.pricing.reject_flash_created'));
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->apiFromException($e);
            }

            return redirect()->back()->withInput()->with('error', $this->safeErrorMessage($e));
        }
    }

    public function edit(int $id)
    {
        $record = $this->service->find($id);
        if ($record === null) {
            return redirect()->to(site_url('master/reject-prices'))
                ->with('error', lang('Admin.pricing.reject_flash_not_found'));
        }

        $roleCode = (string) session('role_code');

        return view('admin/pricing/reject_prices_form', [
            'title'       => lang('Admin.pricing.reject_edit_page_title'),
            'pageTitle'   => lang('Admin.pricing.reject_edit_title'),
            'domainCode'  => 'D1',
            'activeMenu'  => $this->resolveActiveMenu($roleCode),
            'breadcrumbs' => [
                ['label' => lang('Admin.pricing.bc_group')],
                ['label' => lang('Admin.pricing.tab_reject'), 'url' => site_url('master/reject-prices')],
                ['label' => lang('Admin.pricing.bc_reject_edit')],
            ],
            'mode'    => 'edit',
            'record'  => $record,
            'fgItems' => $this->service->listActiveFgItems(),
        ]);
    }

    public function update(int $id)
    {
        $input = $this->extractInput();

        try {
            $updated = $this->service->update($id, $input);

            if ($this->wantsJson()) {
                return $this->apiSuccess(
                    $updated,
                    lang('Admin.pricing.reject_flash_updated'),
                    200,
                    'D1',
                    ['redirect_url' => site_url('master/reject-prices')]
                );
            }

            return redirect()->to(site_url('master/reject-prices'))
                ->with('success', lang('Admin.pricing.reject_flash_updated'));
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->apiFromException($e);
            }

            return redirect()->back()->withInput()->with('error', $this->safeErrorMessage($e));
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleStatus($id);
            $msg    = $active
                ? lang('Admin.pricing.reject_flash_activated')
                : lang('Admin.pricing.reject_flash_deactivated');

            if ($this->wantsJson()) {
                return $this->apiSuccess(['id' => $id, 'is_active' => $active], $msg);
            }

            return redirect()->to(site_url('master/reject-prices'))->with('success', $msg);
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->apiFromException($e);
            }

            return redirect()->to(site_url('master/reject-prices'))->with('error', $this->safeErrorMessage($e));
        }
    }

    public function delete(int $id)
    {
        try {
            $result = $this->service->delete($id);
            $msg    = $result['deactivated']
                ? lang('Admin.pricing.reject_flash_deleted_used')
                : lang('Admin.pricing.reject_flash_deleted');

            if ($this->wantsJson()) {
                return $this->apiSuccess($result, $msg);
            }

            return redirect()->to(site_url('master/reject-prices'))->with('success', $msg);
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->apiFromException($e);
            }

            return redirect()->to(site_url('master/reject-prices'))->with('error', $this->safeErrorMessage($e));
        }
    }

    public function exportExcel()
    {
        $filters = [
            'q'      => trim((string) $this->request->getGet('q')),
            'status' => trim((string) $this->request->getGet('status')),
        ];

        $rows      = $this->service->list($filters);
        $excelRows = array_map(static fn(array $r): array => [
            (int) $r['id'],
            (string) ($r['item_code'] ?? ''),
            (string) ($r['item_name'] ?? ''),
            (string) ($r['unit_code'] ?? 'PCS'),
            (string) ($r['reject_price'] ?? '0.00'),
            (string) ($r['updated_at'] ?? ''),
            ! empty($r['is_active']) ? 'Aktif' : 'Nonaktif',
        ], $rows);

        try {
            if ($excelRows === []) {
                throw DomainValidationException::unprocessable(
                    'VAL-126',
                    lang('Admin.pricing.export_empty')
                );
            }

            if (count($excelRows) > 10000) {
                throw DomainValidationException::unprocessable(
                    'VAL-127',
                    lang('Admin.pricing.export_max_rows')
                );
            }

            $headers  = ['ID', 'Kode FG', 'Nama Barang Jadi', 'Satuan Dasar', 'Harga Reject (Rp/PCS)', 'Diperbarui', 'Status'];
            $filename = 'master_harga_reject_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';
            $content  = $this->excelExport->generate('Harga Khusus Reject', $headers, $excelRows, [0, 4]);

            try {
                Services::auditLog()->record([
                    'event_category' => 'EXPORT',
                    'domain_code'    => 'D1',
                    'action'         => 'EXPORT',
                    'status'         => 'SUCCESS',
                    'entity_type'    => 'reject_price_schemes',
                    'entity_label'   => 'Export Excel Harga Khusus Reject',
                    'user_id'        => (int) (session()->get('user_id') ?? 0) ?: null,
                    'actor_username' => (string) (session()->get('username') ?? ''),
                    'role_code'      => (string) (session()->get('role_code') ?? ''),
                    'ip_address'     => (string) $this->request->getIPAddress(),
                    'user_agent'     => substr((string) $this->request->getUserAgent()->getAgentString(), 0, 255),
                    'source'         => 'app',
                    'payload'        => ['format' => 'XLSX', 'row_count' => count($excelRows), 'filename' => $filename],
                ]);
            } catch (Throwable) {
            }

            return $this->response
                ->setStatusCode(200)
                ->setHeader('Content-Type', ExcelExportService::MIME_XLSX)
                ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
                ->setBody($content);
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $this->safeErrorMessage($e));
        }
    }

    public function exportCsv()
    {
        return $this->exportExcel();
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

        return (array) $this->request->getPost();
    }

    private function wantsJson(): bool
    {
        return $this->request->isAJAX()
            || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json');
    }

    private function resolveActiveMenu(string $roleCode): string
    {
        return match ($roleCode) {
            'manager_sales' => 'mso_rej_price',
            'sales'      => 'sales_rej_price',
            default      => 'admin_rej_price',
        };
    }

    private function safeErrorMessage(Throwable $e): string
    {
        return $e instanceof DomainValidationException
            ? $e->getMessage()
            : lang('Admin.pricing.generic_error');
    }
}
