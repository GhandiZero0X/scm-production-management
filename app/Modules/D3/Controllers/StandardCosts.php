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
 * Thin Controller for Master Harga Standar Item (RM & JASA) — Domain D3.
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
                'Daftar harga standar item berhasil dimuat.',
                200,
                'D3',
                ['pagination' => $pagination]
            );
        }

        return view('ppic/standard_costs/index', $this->viewData('Master Harga Standar Item (RM & Jasa)') + [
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
                return $this->apiError('VAL-004', 'Data harga standar item tidak ditemukan.', 404);
            }
            throw PageNotFoundException::forPageNotFound();
        }

        $historyData = $this->service->historyByItem((int) $detail['item_id'], $this->actor());
        $detail['history'] = $historyData['history'];

        if ($this->wantsJson()) {
            return $this->apiSuccess($detail, 'Detail harga standar item berhasil dimuat.');
        }

        return view('ppic/standard_costs/detail', $this->viewData('Detail Harga Standar Item') + [
            'detail' => $detail,
        ]);
    }

    public function history(int $itemId): ResponseInterface
    {
        try {
            $data = $this->service->historyByItem($itemId, $this->actor());

            return $this->apiSuccess($data, 'Riwayat perubahan tarif item berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function create(): string
    {
        $items = $this->service->listEligibleItems($this->actor());

        return view('ppic/standard_costs/form', $this->viewData('Atur Harga / Tarif Standar Item') + [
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
                    'Harga standar item berhasil disimpan. Tarif lama otomatis menjadi riwayat.',
                    'D3',
                    ['redirect_url' => site_url('master/standard-costs')]
                ));
            }

            return redirect()->to(site_url('master/standard-costs'))
                ->with('success', 'Harga standar item berhasil disimpan.');
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiFromException($e));
            }

            return redirect()->back()
                ->withInput()
                ->with('errors', $this->extractErrors($e))
                ->with('old', $input)
                ->with('error', $this->safeErrorMessage($e));
        }
    }

    public function edit(int $id): string|ResponseInterface
    {
        $detail = $this->service->find($id, $this->actor());
        if ($detail === null) {
            return redirect()->to(site_url('master/standard-costs'))
                ->with('error', 'Data harga standar item tidak ditemukan.');
        }

        $items = $this->service->listEligibleItems($this->actor());

        return view('ppic/standard_costs/form', $this->viewData('Ubah Harga / Tarif Standar Item') + [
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
                    'Harga standar item berhasil diperbarui.',
                    200,
                    'D3',
                    ['redirect_url' => site_url('master/standard-costs')]
                ));
            }

            return redirect()->to(site_url('master/standard-costs'))
                ->with('success', 'Harga standar item berhasil diperbarui.');
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiFromException($e));
            }

            return redirect()->back()
                ->withInput()
                ->with('errors', $this->extractErrors($e))
                ->with('old', $input)
                ->with('error', $this->safeErrorMessage($e));
        }
    }

    public function toggleStatus(int $id): ResponseInterface
    {
        try {
            $updated = $this->service->toggleStatus($id, $this->actor());
            $msg     = ! empty($updated['is_active'])
                ? 'Harga standar item berhasil diaktifkan.'
                : 'Harga standar item berhasil dinonaktifkan.';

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
            $msg    = 'Harga standar item berhasil dinonaktifkan.';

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

    public function exportCsv(): ResponseInterface
    {
        $rows  = $this->service->list($this->filters(), $this->actor());
        $lines = [['Kode Item', 'Nama Item', 'Tipe', 'Satuan Dasar', 'Harga / Tarif Standar (Rp)', 'Tanggal Berlaku', 'Diperbarui Oleh', 'Status']];

        foreach ($rows as $row) {
            $lines[] = [
                $this->sanitizeCsvCell((string) ($row['item_code'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['item_name'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['item_type'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['unit_code'] ?? '')),
                bcadd((string) ($row['standard_cost'] ?? '0'), '0', 2),
                $this->sanitizeCsvCell((string) ($row['effective_date'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['actor_name'] ?? '-')),
                ! empty($row['is_active']) ? 'Aktif' : 'Riwayat',
            ];
        }

        $this->recordExportAudit('CSV', 'Master Harga Standar Item CSV (' . count($rows) . ' baris)');

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($handle, $line, ';');
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="harga-standar-item.csv"')
            ->setBody((string) $content);
    }

    public function exportPdf(): ResponseInterface
    {
        $rows    = $this->service->list($this->filters(), $this->actor());
        $pdfRows = [];
        foreach ($rows as $row) {
            $pdfRows[] = [
                (string) ($row['item_code'] ?? ''),
                (string) ($row['item_name'] ?? ''),
                (string) ($row['item_type'] ?? ''),
                (string) ($row['unit_code'] ?? ''),
                'Rp ' . number_format((float) ($row['standard_cost'] ?? 0), 2, ',', '.'),
                \App\Libraries\AppClock::formatDisplayWib(isset($row['effective_date']) ? (string) $row['effective_date'] : null, 'd/m/Y', '-'),
                ! empty($row['is_active']) ? 'Aktif' : 'Riwayat',
            ];
        }

        $this->recordExportAudit('PDF', 'Master Harga Standar Item PDF (' . count($pdfRows) . ' baris)');

        $pdf = SimplePdfBuilder::buildTablePdf(
            'Master Harga Standar Item (RM & Jasa) - PT Jatim Food Nusantara',
            'Daftar harga standar bahan baku (RM) dan tarif utilitas non-inventori (JASA).',
            ['Kode Item', 'Nama Item', 'Tipe', 'Satuan', 'Harga / Tarif Standar', 'Berlaku', 'Status'],
            $pdfRows,
            [14, 30, 10, 10, 16, 10, 10],
            ['Total data: ' . count($pdfRows)]
        );

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="harga-standar-item.pdf"')
            ->setBody($pdf);
    }

    private function recordExportAudit(string $format, string $label): void
    {
        $actor = $this->actor();
        if (($actor['user_id'] ?? 0) <= 0) {
            return;
        }

        Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'D3',
            'action'         => 'EXPORT',
            'status'         => 'SUCCESS',
            'entity_type'    => 'item_standard_costs',
            'entity_id'      => null,
            'entity_label'   => $label,
            'payload'        => ['format' => $format],
            'user_id'        => $actor['user_id'],
            'actor_username' => $actor['actor_username'],
            'role_code'      => $actor['role_code'],
            'ip_address'     => $actor['ip_address'],
            'user_agent'     => $actor['user_agent'],
        ]);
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
            'item_type' => in_array($itemType, ['RM', 'JASA'], true) ? $itemType : '',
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
            ? ['label' => 'Master Operasional', 'url' => $dashUrl]
            : ['label' => 'Master BOM', 'url' => $dashUrl];

        return [
            'title'        => $title . ' — PT Jatim Food Nusantara',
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
                ['label' => 'Harga Standar Item (RM & Jasa)', 'url' => site_url('master/standard-costs')],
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

        return ['Terjadi kesalahan saat memproses data. Silakan coba kembali.'];
    }

    private function safeErrorMessage(Throwable $e): string
    {
        return $e instanceof DomainValidationException
            ? $e->getMessage()
            : 'Terjadi kesalahan saat memproses data. Silakan coba kembali.';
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
