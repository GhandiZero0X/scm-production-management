<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ExcelExportService;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Services\ItemSellingPriceService;
use App\Modules\D1\Traits\ApiResponseTrait;
use Config\Services;
use Modules\Core\Services\CoreCsvExportService;
use Throwable;

class SellingPriceController extends BaseController
{
    use ApiResponseTrait;

    private ItemSellingPriceService $service;
    private ExcelExportService $excelExport;

    public function __construct(
        ?ItemSellingPriceService $service = null,
        ?CoreCsvExportService $csvExport = null,
        ?ExcelExportService $excelExport = null
    ) {
        $this->service     = $service ?? Services::itemSellingPrice();
        $this->excelExport = $excelExport ?? new ExcelExportService();
    }

    public function index()
    {
        $rawStatus = $this->request->getGet('status');
        $filters   = [
            'q'      => trim((string) $this->request->getGet('q')),
            'status' => $rawStatus === null ? 'active' : trim((string) $rawStatus),
        ];

        $rows = $this->service->list($filters);

        if ($this->wantsJson()) {
            return $this->apiSuccess(['items' => $rows], lang('Admin.pricing.selling_flash_loaded'));
        }

        return view('admin/pricing/selling_prices_index', [
            'title'       => lang('Admin.pricing.selling_page_title'),
            'pageTitle'   => lang('Admin.pricing.tab_selling'),
            'domainCode'  => 'D1',
            'activeMenu'  => 'admin_margin',
            'breadcrumbs' => [
                ['label' => lang('Admin.pricing.bc_group')],
                ['label' => lang('Admin.pricing.tab_selling')],
            ],
            'rows'     => $rows,
            'filters'  => $filters,
            'canWrite' => $this->canWrite(),
        ]);
    }

    public function create()
    {
        return view('admin/pricing/selling_prices_form', [
            'title'       => lang('Admin.pricing.selling_create_page_title'),
            'pageTitle'   => lang('Admin.pricing.selling_create_title'),
            'domainCode'  => 'D1',
            'activeMenu'  => 'admin_margin',
            'breadcrumbs' => [
                ['label' => lang('Admin.pricing.bc_group')],
                ['label' => lang('Admin.pricing.tab_selling'), 'url' => site_url('master/selling-prices')],
                ['label' => lang('Admin.pricing.bc_selling_create')],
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
                    lang('Admin.pricing.selling_flash_created'),
                    'D1',
                    ['redirect_url' => site_url('master/selling-prices')]
                );
            }

            return redirect()->to(site_url('master/selling-prices'))
                ->with('success', lang('Admin.pricing.selling_flash_created'));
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
            return redirect()->to(site_url('master/selling-prices'))
                ->with('error', lang('Admin.pricing.selling_flash_not_found'));
        }

        return view('admin/pricing/selling_prices_form', [
            'title'       => lang('Admin.pricing.selling_edit_page_title'),
            'pageTitle'   => lang('Admin.pricing.selling_edit_title'),
            'domainCode'  => 'D1',
            'activeMenu'  => 'admin_margin',
            'breadcrumbs' => [
                ['label' => lang('Admin.pricing.bc_group')],
                ['label' => lang('Admin.pricing.tab_selling'), 'url' => site_url('master/selling-prices')],
                ['label' => lang('Admin.pricing.bc_selling_edit')],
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
                    lang('Admin.pricing.selling_flash_updated'),
                    200,
                    'D1',
                    ['redirect_url' => site_url('master/selling-prices')]
                );
            }

            return redirect()->to(site_url('master/selling-prices'))
                ->with('success', lang('Admin.pricing.selling_flash_updated'));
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
                ? lang('Admin.pricing.selling_flash_activated')
                : lang('Admin.pricing.selling_flash_deactivated');

            if ($this->wantsJson()) {
                return $this->apiSuccess(['id' => $id, 'is_active' => $active], $msg);
            }

            return redirect()->to(site_url('master/selling-prices'))->with('success', $msg);
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->apiFromException($e);
            }

            return redirect()->to(site_url('master/selling-prices'))->with('error', $this->safeErrorMessage($e));
        }
    }

    public function deactivate(int $id)
    {
        try {
            $result = $this->service->deactivate($id);
            $msg    = lang('Admin.pricing.selling_flash_deactivated');

            if ($this->wantsJson()) {
                return $this->apiSuccess($result, $msg);
            }

            return redirect()->to(site_url('master/selling-prices'))->with('success', $msg);
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->apiFromException($e);
            }

            return redirect()->to(site_url('master/selling-prices'))->with('error', $this->safeErrorMessage($e));
        }
    }

    public function preview()
    {
        $itemId    = (int) ($this->request->getGet('item_id') ?? 0);
        $marginPct = $this->request->getGet('standard_margin_pct');

        try {
            $preview = $this->service->previewForItem(
                $itemId,
                $marginPct !== null ? (string) $marginPct : null
            );

            return $this->apiSuccess($preview, lang('Admin.pricing.selling_flash_preview_ok'));
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function exportExcel()
    {
        $rawStatus = $this->request->getGet('status');
        $filters   = [
            'q'      => trim((string) $this->request->getGet('q')),
            'status' => $rawStatus === null ? 'active' : trim((string) $rawStatus),
        ];

        $rows      = $this->service->list($filters);
        $excelRows = array_map(static fn(array $r): array => [
            (int) $r['id'],
            (string) ($r['item_code'] ?? ''),
            (string) ($r['item_name'] ?? ''),
            (string) ($r['unit_code'] ?? 'PCS'),
            (string) ($r['standard_margin_pct'] ?? '0.00'),
            (string) ($r['estimated_hpp_unit'] ?? '-'),
            (string) ($r['normal_selling_price'] ?? '-'),
            (string) ($r['effective_date'] ?? ''),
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

            $headers  = ['ID', 'Kode FG', 'Nama Barang Jadi', 'Satuan Dasar', 'Margin Standar (%)', 'Est. HPP Dasar', 'Simulasi Harga Normal', 'Tanggal Berlaku', 'Status'];
            $filename = 'master_margin_jual_standar_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';
            $content  = $this->excelExport->generate('Margin Jual Standar', $headers, $excelRows, [0, 4, 5, 6]);

            try {
                Services::auditLog()->record([
                    'event_category' => 'EXPORT',
                    'domain_code'    => 'D1',
                    'action'         => 'EXPORT',
                    'status'         => 'SUCCESS',
                    'entity_type'    => 'item_selling_prices',
                    'entity_label'   => 'Export Excel Margin Jual Standar',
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
        $json = null;
        if (str_contains((string) $this->request->getHeaderLine('Content-Type'), 'application/json')) {
            $decoded = $this->request->getJSON(true);
            if (is_array($decoded)) {
                $json = $decoded;
            }
        }

        if ($json !== null) {
            return $json;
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

    private function canWrite(): bool
    {
        return in_array((string) session('role_code'), ItemSellingPriceService::WRITE_ROLES, true);
    }

    private function safeErrorMessage(Throwable $e): string
    {
        return $e instanceof DomainValidationException
            ? $e->getMessage()
            : lang('Admin.pricing.generic_error');
    }
}
