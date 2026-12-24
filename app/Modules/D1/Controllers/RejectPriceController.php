<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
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
    private CoreCsvExportService $csvExport;

    public function __construct(
        ?RejectPriceSchemeService $service = null,
        ?CoreCsvExportService $csvExport = null
    ) {
        $this->service   = $service ?? Services::rejectPriceScheme();
        $this->csvExport = $csvExport ?? Services::coreCsvExport();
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
                'Daftar harga khusus reject berhasil dimuat.',
                200,
                'D1',
                ['pagination' => $pagination]
            );
        }

        $roleCode = (string) session('role_code');

        return view('admin/pricing/reject_prices_index', [
            'title'       => 'Master Harga Khusus Reject — PT Jatim Food Nusantara',
            'pageTitle'   => 'Master Harga Khusus Reject',
            'domainCode'  => 'D1',
            'activeMenu'  => $this->resolveActiveMenu($roleCode),
            'breadcrumbs' => [
                ['label' => 'Master Harga & Diskon'],
                ['label' => 'Harga Khusus Reject'],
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
            'title'       => 'Tambah Harga Khusus Reject — PT Jatim Food Nusantara',
            'pageTitle'   => 'Tambah Harga Khusus Reject',
            'domainCode'  => 'D1',
            'activeMenu'  => $this->resolveActiveMenu($roleCode),
            'breadcrumbs' => [
                ['label' => 'Master Harga & Diskon'],
                ['label' => 'Harga Khusus Reject', 'url' => site_url('master/reject-prices')],
                ['label' => 'Tambah Harga Reject'],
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
                    'Harga khusus reject berhasil disimpan.',
                    'D1',
                    ['redirect_url' => site_url('master/reject-prices')]
                );
            }

            return redirect()->to(site_url('master/reject-prices'))
                ->with('success', 'Harga khusus reject berhasil disimpan.');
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
                ->with('error', 'Data harga khusus reject tidak ditemukan.');
        }

        $roleCode = (string) session('role_code');

        return view('admin/pricing/reject_prices_form', [
            'title'       => 'Ubah Harga Khusus Reject — PT Jatim Food Nusantara',
            'pageTitle'   => 'Ubah Harga Khusus Reject',
            'domainCode'  => 'D1',
            'activeMenu'  => $this->resolveActiveMenu($roleCode),
            'breadcrumbs' => [
                ['label' => 'Master Harga & Diskon'],
                ['label' => 'Harga Khusus Reject', 'url' => site_url('master/reject-prices')],
                ['label' => 'Ubah Harga Reject'],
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
                    'Harga khusus reject berhasil diperbarui.',
                    200,
                    'D1',
                    ['redirect_url' => site_url('master/reject-prices')]
                );
            }

            return redirect()->to(site_url('master/reject-prices'))
                ->with('success', 'Harga khusus reject berhasil diperbarui.');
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
            $msg    = $active ? 'Harga khusus reject diaktifkan.' : 'Harga khusus reject dinonaktifkan.';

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
                ? 'Harga khusus reject sudah dipakai pada transaksi sehingga dinonaktifkan.'
                : 'Harga khusus reject berhasil dihapus.';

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

    public function exportCsv()
    {
        $filters = [
            'q'      => trim((string) $this->request->getGet('q')),
            'status' => trim((string) $this->request->getGet('status')),
        ];

        $rows    = $this->service->list($filters);
        $csvRows = array_map(static fn(array $r): array => [
            (int) $r['id'],
            (string) ($r['item_code'] ?? ''),
            (string) ($r['item_name'] ?? ''),
            (string) ($r['unit_code'] ?? 'PCS'),
            (string) ($r['reject_price'] ?? '0.00'),
            (string) ($r['updated_at'] ?? ''),
            ! empty($r['is_active']) ? 'Aktif' : 'Nonaktif',
        ], $rows);

        try {
            $csv = $this->csvExport->buildCsv(
                'reject_price_schemes',
                'Export CSV Harga Khusus Reject',
                'master_harga_reject',
                ['ID', 'Kode FG', 'Nama Barang Jadi', 'Satuan Dasar', 'Harga Reject (Rp/PCS)', 'Diperbarui', 'Status'],
                $csvRows
            );

            return $this->response
                ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $csv['filename'] . '"')
                ->setBody($csv['content']);
        } catch (Throwable $e) {
            return redirect()->back()->with('error', $this->safeErrorMessage($e));
        }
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
            : 'Terjadi kesalahan saat memproses data. Silakan coba kembali.';
    }
}
