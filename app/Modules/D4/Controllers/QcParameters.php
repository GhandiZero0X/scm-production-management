<?php

declare(strict_types=1);

namespace App\Modules\D4\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ExcelExportService;
use App\Libraries\RoleDashboardService;
use App\Modules\D3\Services\SimplePdfBuilder;
use App\Modules\D4\Exceptions\DomainValidationException;
use App\Modules\D4\Services\QcParameterService;
use App\Modules\D4\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Thin Controller for Master Parameter QC — Domain D4 (UC-31, FR-D4-14*).
 */
class QcParameters extends BaseController
{
    use ApiResponseTrait;

    private QcParameterService $service;

    public function __construct(?QcParameterService $service = null)
    {
        $this->service = $service ?? Services::qcParameter();
    }

    public function index(): string|ResponseInterface
    {
        $filters = $this->filters();
        $actor   = $this->actor();
        $allRows = $this->service->list($filters, $actor);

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
                lang('Admin.qc_parameters.flash_loaded'),
                200,
                'D4',
                ['pagination' => $pagination]
            );
        }

        $stageCounts = $this->service->stageCounts($actor);

        return view('qc/parameters/index', $this->viewData(lang('Admin.qc_parameters.title')) + [
            'filters'     => $filters,
            'rows'        => $rows,
            'stageCounts' => $stageCounts,
            'pagination'  => $pagination,
        ]);
    }

    public function show(int $id): ResponseInterface
    {
        try {
            $detail = $this->service->find($id, $this->actor());
            if ($detail === null) {
                return $this->apiError('VAL-004', lang('Admin.qc_parameters.flash_not_found'), 404);
            }

            return $this->apiSuccess($detail, lang('Admin.qc_parameters.flash_detail_loaded'), 200, 'D4');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function create(): string
    {
        $actor          = $this->actor();
        $suggestedCodes = $this->service->suggestNextCodes($actor);

        return view('qc/parameters/form', $this->viewData(lang('Admin.qc_parameters.create_title')) + [
            'mode'           => 'create',
            'detail'         => null,
            'suggestedCodes' => $suggestedCodes,
            'units'          => $this->activeUnits(),
            'old'            => session()->getFlashdata('old') ?? [],
            'errors'         => session()->getFlashdata('errors') ?? [],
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
                    lang('Admin.qc_parameters.flash_created'),
                    'D4',
                    ['redirect_url' => site_url('qc/parameters')]
                ));
            }

            return redirect()->to(site_url('qc/parameters'))
                ->with('success', lang('Admin.qc_parameters.flash_created'));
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
            return redirect()->to(site_url('qc/parameters'))
                ->with('error', lang('Admin.qc_parameters.flash_not_found'));
        }

        return view('qc/parameters/form', $this->viewData(lang('Admin.qc_parameters.edit_title')) + [
            'mode'           => 'edit',
            'detail'         => $detail,
            'suggestedCodes' => [],
            'units'          => $this->activeUnits(),
            'old'            => session()->getFlashdata('old') ?? [],
            'errors'         => session()->getFlashdata('errors') ?? [],
        ]);
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    private function activeUnits(): array
    {
        return \Config\Database::connect()
            ->table('units')
            ->select('code, name')
            ->where('is_active', true)
            ->orderBy('code', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function update(int $id): ResponseInterface
    {
        $input = $this->extractInput();

        try {
            $updated = $this->service->update($id, $input, $this->actor());

            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiSuccess(
                    $updated,
                    lang('Admin.qc_parameters.flash_updated'),
                    200,
                    'D4',
                    ['redirect_url' => site_url('qc/parameters')]
                ));
            }

            return redirect()->to(site_url('qc/parameters'))
                ->with('success', lang('Admin.qc_parameters.flash_updated'));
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
                ? lang('Admin.qc_parameters.flash_activated')
                : lang('Admin.qc_parameters.flash_deactivated');

            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiSuccess($updated, $msg, 200, 'D4'));
            }

            return redirect()->to(site_url('qc/parameters'))->with('success', $msg);
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiFromException($e));
            }

            return redirect()->to(site_url('qc/parameters'))->with('error', $this->safeErrorMessage($e));
        }
    }

    public function deactivate(int $id): ResponseInterface
    {
        try {
            $result = $this->service->deactivate($id, $this->actor());
            $msg    = lang('Admin.qc_parameters.flash_deactivated');

            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiSuccess($result, $msg, 200, 'D4'));
            }

            return redirect()->to(site_url('qc/parameters'))->with('success', $msg);
        } catch (Throwable $e) {
            if ($this->wantsJson()) {
                return $this->withCsrfHeader($this->apiFromException($e));
            }

            return redirect()->to(site_url('qc/parameters'))->with('error', $this->safeErrorMessage($e));
        }
    }

    public function exportExcel(): ResponseInterface
    {
        $filters = $this->filters();
        $rows    = $this->service->list($filters, $this->actor());
        $headers = [
            'Kode',
            'Nama Parameter',
            'Tahap Inspeksi',
            'Tipe Uji',
            'Standar Batas',
            'Label Lulus',
            'Label Gagal',
            'Wajib',
            'Status',
        ];
        $dataRows = [];

        foreach ($rows as $row) {
            $dataRows[] = [
                (string) ($row['code'] ?? ''),
                (string) ($row['name'] ?? ''),
                (string) ($row['stage_short_label'] ?? ''),
                (string) ($row['data_type_label'] ?? ''),
                (string) ($row['standard_limit_display'] ?? ''),
                (string) ($row['pass_label'] ?? ''),
                (string) ($row['fail_label'] ?? ''),
                ! empty($row['is_mandatory']) ? 'Wajib' : 'Opsional',
                ! empty($row['is_active']) ? 'Aktif' : 'Nonaktif',
            ];
        }

        $this->recordExportAudit('XLSX', 'Master Parameter QC Excel (' . count($rows) . ' baris)');

        $excel   = new ExcelExportService();
        $content = $excel->generate('Master Parameter QC', $headers, $dataRows, []);

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', ExcelExportService::MIME_XLSX)
            ->setHeader('Content-Disposition', 'attachment; filename="master-parameter-qc.xlsx"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->setBody($content);
    }

    public function exportCsv(): ResponseInterface
    {
        return $this->exportExcel();
    }

    public function exportPdf(): ResponseInterface
    {
        $filters = $this->filters();
        $rows    = $this->service->list($filters, $this->actor());
        $pdfRows = [];

        foreach ($rows as $row) {
            $pdfRows[] = [
                (string) ($row['code'] ?? ''),
                (string) ($row['name'] ?? ''),
                (string) ($row['stage_short_label'] ?? ''),
                (string) ($row['data_type_label'] ?? ''),
                (string) ($row['standard_limit_display'] ?? ''),
                (string) ($row['pass_label'] ?? '') . ' / ' . (string) ($row['fail_label'] ?? ''),
                ! empty($row['is_mandatory']) ? 'Wajib' : 'Opsional',
                ! empty($row['is_active']) ? 'Aktif' : 'Nonaktif',
            ];
        }

        $this->recordExportAudit('PDF', 'Master Parameter QC PDF (' . count($pdfRows) . ' baris)');

        $actor     = $this->actor();
        $printedBy = trim((string) (session()->get('full_name') ?? $actor['actor_username'] ?? 'Pengguna'));
        $printedAt = \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i') . ' WIB';

        $pdf = SimplePdfBuilder::buildTablePdf(
            'Master Parameter Mutu QC - PT Jatim Food Nusantara',
            'Daftar standar parameter pengujian mutu per tahap inspeksi Work Order dan QC Akhir.',
            ['Kode', 'Nama Parameter', 'Tahap', 'Tipe Uji', 'Standar Batas', 'Label Lulus / Tidak Lulus', 'Sifat', 'Status'],
            $pdfRows,
            [11, 22, 11, 13, 15, 16, 6, 6],
            [
                'Dicetak oleh: ' . $printedBy . ' • ' . $printedAt,
                'Total parameter: ' . count($pdfRows),
            ]
        );

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="master-parameter-qc.pdf"')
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
            'domain_code'    => 'D4',
            'action'         => 'EXPORT',
            'status'         => 'SUCCESS',
            'entity_type'    => 'qc_parameters',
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
        $stage     = strtoupper(trim((string) $this->request->getGet('stage')));
        $dataType  = strtoupper(trim((string) $this->request->getGet('data_type')));
        $rawStatus = $this->request->getGet('status');
        $status    = $rawStatus === null ? 'active' : strtolower(trim((string) $rawStatus));

        return [
            'q'                => trim((string) $this->request->getGet('q')),
            'inspection_stage' => in_array($stage, QcParameterService::INSPECTION_STAGES, true) ? $stage : '',
            'data_type'        => in_array($dataType, QcParameterService::DATA_TYPES, true) ? $dataType : '',
            'status'           => in_array($status, ['active', 'inactive', 'all'], true) ? $status : 'active',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(string $title): array
    {
        $roleCode  = (string) session()->get('role_code');
        $dashUrl   = (new RoleDashboardService())->urlForRole($roleCode);
        $rootCrumb = $roleCode === 'admin_master'
            ? ['label' => lang('Admin.qc_parameters.bc_group_admin'), 'url' => $dashUrl]
            : ['label' => lang('Admin.qc_parameters.bc_group_qc'), 'url' => $dashUrl];

        return [
            'title'         => $title . ' — PT Jatim Food Nusantara',
            'pageTitle'     => $title,
            'userName'      => session()->get('full_name'),
            'roleCode'      => $roleCode,
            'userRole'      => session()->get('role_name'),
            'domainCode'    => 'D4',
            'activeMenu'    => 'd4_qc_params',
            'dashboardUrl'  => $dashUrl,
            'canWrite'      => in_array($roleCode, QcParameterService::WRITE_ROLES, true),
            'canDeactivate' => in_array($roleCode, QcParameterService::DEACTIVATE_ROLES, true),
            'canExportExcel' => in_array($roleCode, ['admin_master', 'qc_inspector'], true),
            'canExportCsv'   => in_array($roleCode, ['admin_master', 'qc_inspector'], true),
            'canExportPdf'   => $roleCode === 'qc_inspector',
            'success'       => session()->getFlashdata('success'),
            'error'         => session()->getFlashdata('error'),
            'breadcrumbs'   => [
                $rootCrumb,
                ['label' => lang('Admin.qc_parameters.bc_label'), 'url' => site_url('qc/parameters')],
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

        return [lang('Admin.qc_parameters.generic_error')];
    }

    private function safeErrorMessage(Throwable $e): string
    {
        return $e instanceof DomainValidationException
            ? $e->getMessage()
            : lang('Admin.qc_parameters.generic_error');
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
