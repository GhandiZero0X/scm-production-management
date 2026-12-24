<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ExcelExportService;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Services\DiscountSchemeService;
use App\Modules\D1\Traits\ApiResponseTrait;
use Config\Services;
use Modules\Core\Services\CoreCsvExportService;
use Throwable;

class DiscountSchemeController extends BaseController
{
    use ApiResponseTrait;

    private DiscountSchemeService $service;
    private ExcelExportService $excelExport;

    public function __construct(
        ?DiscountSchemeService $service = null,
        ?CoreCsvExportService $csvExport = null,
        ?ExcelExportService $excelExport = null
    ) {
        $this->service     = $service ?? Services::discountScheme();
        $this->excelExport = $excelExport ?? new ExcelExportService();
    }

    public function index()
    {
        $filters = [
            'q'      => trim((string) $this->request->getGet('q')),
            'method' => trim((string) $this->request->getGet('method')),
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
                'Daftar skema diskon berhasil dimuat.',
                200,
                'D1',
                ['pagination' => $pagination]
            );
        }

        $roleCode = (string) session('role_code');

        return view('admin/pricing/discount_schemes_index', [
            'title'       => 'Skema Diskon Bertingkat — PT Jatim Food Nusantara',
            'pageTitle'   => 'Skema Diskon Bertingkat',
            'domainCode'  => 'D1',
            'activeMenu'  => $this->resolveActiveMenu($roleCode),
            'breadcrumbs' => [
                ['label' => 'Master Harga & Diskon'],
                ['label' => 'Skema Diskon'],
            ],
            'rows'         => $rows,
            'totalSchemes' => $total,
            'filters'      => $filters,
            'pagination'   => $pagination,
            'canWrite'     => in_array($roleCode, DiscountSchemeService::WRITE_ROLES, true),
            'canDelete'    => in_array($roleCode, DiscountSchemeService::DELETE_ROLES, true),
        ]);
    }

    public function show(int $id)
    {
        $record = $this->service->find($id);
        if ($record === null) {
            if ($this->wantsJson()) {
                return $this->apiError('VAL-004', 'Data skema diskon tidak ditemukan.', 404);
            }

            return redirect()->to(site_url('master/discount-schemes'))
                ->with('error', 'Data skema diskon tidak ditemukan.');
        }

        return $this->apiSuccess($record, 'Detail skema diskon berhasil dimuat.');
    }

    public function create()
    {
        $roleCode = (string) session('role_code');

        return view('admin/pricing/discount_schemes_form', [
            'title'       => 'Tambah Skema Diskon & Tier — PT Jatim Food Nusantara',
            'pageTitle'   => 'Tambah Skema Diskon & Tier',
            'domainCode'  => 'D1',
            'activeMenu'  => $this->resolveActiveMenu($roleCode),
            'breadcrumbs' => [
                ['label' => 'Master Harga & Diskon'],
                ['label' => 'Skema Diskon', 'url' => site_url('master/discount-schemes')],
                ['label' => 'Tambah Skema'],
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
                    'Skema diskon berhasil disimpan.',
                    'D1',
                    ['redirect_url' => site_url('master/discount-schemes')]
                );
            }

            return redirect()->to(site_url('master/discount-schemes'))
                ->with('success', 'Skema diskon berhasil disimpan.');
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
            return redirect()->to(site_url('master/discount-schemes'))
                ->with('error', 'Data skema diskon tidak ditemukan.');
        }

        $roleCode = (string) session('role_code');

        return view('admin/pricing/discount_schemes_form', [
            'title'       => 'Ubah Skema Diskon & Tier — PT Jatim Food Nusantara',
            'pageTitle'   => 'Ubah Skema Diskon — ' . (string) ($record['name'] ?? ''),
            'domainCode'  => 'D1',
            'activeMenu'  => $this->resolveActiveMenu($roleCode),
            'breadcrumbs' => [
                ['label' => 'Master Harga & Diskon'],
                ['label' => 'Skema Diskon', 'url' => site_url('master/discount-schemes')],
                ['label' => 'Ubah Skema'],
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
                    'Skema diskon berhasil diperbarui.',
                    200,
                    'D1',
                    ['redirect_url' => site_url('master/discount-schemes')]
                );
            }

            return redirect()->to(site_url('master/discount-schemes'))
                ->with('success', 'Skema diskon berhasil diperbarui.');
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
            $msg    = $active ? 'Skema diskon diaktifkan.' : 'Skema diskon dinonaktifkan.';

            if ($this->wantsJson()) {
                return $this->apiSuccess(['id' => $id, 'is_active' => $active], $msg);
            }

            return redirect()->to(site_url('master/discount-schemes'))->with('success', $msg);
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->apiFromException($e);
            }

            return redirect()->to(site_url('master/discount-schemes'))->with('error', $this->safeErrorMessage($e));
        }
    }

    public function delete(int $id)
    {
        try {
            $result = $this->service->delete($id);
            $msg    = $result['deactivated']
                ? 'Skema diskon sudah dipakai pada transaksi sehingga dinonaktifkan.'
                : 'Skema diskon berhasil dihapus.';

            if ($this->wantsJson()) {
                return $this->apiSuccess($result, $msg);
            }

            return redirect()->to(site_url('master/discount-schemes'))->with('success', $msg);
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->apiFromException($e);
            }

            return redirect()->to(site_url('master/discount-schemes'))->with('error', $this->safeErrorMessage($e));
        }
    }

    public function simulate()
    {
        $input = $this->extractInput();
        if ($input === []) {
            $input = (array) $this->request->getGet();
        }

        try {
            $result = $this->service->simulate($input);

            return $this->apiSuccess($result, 'Simulasi Floor Price dan Diskon Maksimal Aman berhasil dihitung.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function exportExcel()
    {
        $filters = [
            'q'      => trim((string) $this->request->getGet('q')),
            'method' => trim((string) $this->request->getGet('method')),
            'status' => trim((string) $this->request->getGet('status')),
        ];

        $rows      = $this->service->list($filters);
        $excelRows = array_map(static fn(array $r): array => [
            (int) $r['id'],
            (string) ($r['name'] ?? ''),
            $r['item_id'] !== null ? (string) ($r['item_code'] ?? '') : 'Global - Semua FG',
            (string) ($r['method'] ?? ''),
            count((array) ($r['tiers'] ?? [])),
            (string) ($r['min_margin_pct'] ?? '0.00'),
            ! empty($r['is_active']) ? 'Aktif' : 'Nonaktif',
        ], $rows);

        try {
            if ($excelRows === []) {
                throw DomainValidationException::unprocessable(
                    'VAL-126',
                    'Data tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.'
                );
            }

            if (count($excelRows) > 10000) {
                throw DomainValidationException::unprocessable(
                    'VAL-127',
                    'Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu.'
                );
            }

            $headers  = ['ID', 'Nama Skema', 'Cakupan Item', 'Metode', 'Jumlah Tier', 'Margin Minimum (%)', 'Status'];
            $filename = 'master_skema_diskon_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';
            $content  = $this->excelExport->generate('Skema Diskon Bertingkat', $headers, $excelRows, [0, 4, 5]);

            try {
                Services::auditLog()->record([
                    'event_category' => 'EXPORT',
                    'domain_code'    => 'D1',
                    'action'         => 'EXPORT',
                    'status'         => 'SUCCESS',
                    'entity_type'    => 'discount_schemes',
                    'entity_label'   => 'Export Excel Skema Diskon Bertingkat',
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
            'manager_sales' => 'mso_discount_3zona',
            'sales'      => 'sales_discount',
            default      => 'admin_discounts',
        };
    }

    private function safeErrorMessage(Throwable $e): string
    {
        return $e instanceof DomainValidationException
            ? $e->getMessage()
            : 'Terjadi kesalahan saat memproses data. Silakan coba kembali.';
    }
}
