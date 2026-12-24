<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Services\AuditLogService;
use Modules\Core\Services\MasterLogExportService;
use Modules\Core\Traits\ApiResponseTrait;
use Throwable;

class AuditLogController extends BaseController
{
    use ApiResponseTrait;

    /**
     * @var list<string>
     */
    private const VIEWER_ROLES = ['admin_master', 'manager_sales', 'manajemen'];

    private AuditLogService $auditLog;
    private MasterLogExportService $logExport;

    public function __construct(
        ?AuditLogService $auditLog = null,
        ?MasterLogExportService $logExport = null
    ) {
        $this->auditLog  = $auditLog ?? (Services::auditLog() instanceof AuditLogService ? Services::auditLog() : new AuditLogService());
        $this->logExport = $logExport ?? Services::masterLogExport();
    }

    public function index()
    {
        $roleCode = strtolower(trim((string) session()->get('role_code')));
        if (! in_array($roleCode, self::VIEWER_ROLES, true)) {
            return redirect()->to(site_url('dashboard'))
                ->with('error', lang('Admin.logs.flash_no_access'));
        }

        $isAuditRoute   = str_starts_with(trim(uri_string(), '/'), 'audit/');
        $exportExcelUrl = $isAuditRoute ? site_url('audit/logs/export/xlsx') : site_url('admin/logs/export/xlsx');
        $exportPdfUrl   = $isAuditRoute ? site_url('audit/logs/export/pdf') : site_url('admin/logs/export/pdf');

        return view('admin/logs/index', [
            'title'          => lang('Admin.logs.page_title'),
            'pageTitle'      => lang('Admin.logs.title'),
            'domainCode'     => 'SYS',
            'activeMenu'     => $roleCode === 'admin_master' ? 'audit_log_admin' : 'audit_log_mgmt',
            'breadcrumbs'    => [
                ['label' => lang('Admin.logs.breadcrumb_group')],
                ['label' => lang('Admin.logs.title')],
            ],
            'actors'         => $this->auditLog->getActorOptions(),
            'apiBaseUrl'     => site_url('api/v1/logs/activities'),
            'exportUrl'      => $exportExcelUrl,
            'exportExcelUrl' => $exportExcelUrl,
            'exportCsvUrl'   => $exportExcelUrl,
            'exportPdfUrl'   => $exportPdfUrl,
            'canExportExcel' => in_array($roleCode, MasterLogExportService::ALLOWED_XLSX_ROLES, true),
            'canExportCsv'   => in_array($roleCode, MasterLogExportService::ALLOWED_XLSX_ROLES, true),
            'canExportPdf'   => in_array($roleCode, MasterLogExportService::ALLOWED_PDF_ROLES, true),
        ]);
    }

    public function export(): ResponseInterface
    {
        $format = trim((string) ($this->request->getGet('format') ?? 'xlsx'));

        return $this->runExport($format);
    }

    public function exportExcel(): ResponseInterface
    {
        return $this->runExport('xlsx');
    }

    public function exportCsv(): ResponseInterface
    {
        return $this->runExport('xlsx');
    }

    public function exportPdf(): ResponseInterface
    {
        return $this->runExport('pdf');
    }

    private function runExport(string $format): ResponseInterface
    {
        $filters = [
            'start_date'      => trim((string) $this->request->getGet('start_date')),
            'end_date'        => trim((string) $this->request->getGet('end_date')),
            'domain_code'     => trim((string) $this->request->getGet('domain_code')),
            'event_category'  => trim((string) $this->request->getGet('event_category')),
            'action'          => trim((string) $this->request->getGet('action')),
            'status'          => trim((string) $this->request->getGet('status')),
            'user_id'         => trim((string) $this->request->getGet('user_id')),
            'role_code'       => trim((string) $this->request->getGet('role_code')),
            'actor_username'  => trim((string) $this->request->getGet('actor_username')),
            'document_number' => trim((string) $this->request->getGet('document_number')),
            'parent_spbb_id'  => trim((string) $this->request->getGet('parent_spbb_id')),
            'search'          => trim((string) $this->request->getGet('search')),
            'q'               => trim((string) $this->request->getGet('q')),
        ];

        $actor = [
            'user_id'        => session()->get('user_id') !== null ? (int) session()->get('user_id') : null,
            'actor_username' => session()->get('username') !== null ? (string) session()->get('username') : null,
            'full_name'      => session()->get('full_name') !== null ? (string) session()->get('full_name') : null,
            'role_code'      => (string) (session()->get('role_code') ?? ''),
            'role_name'      => session()->get('role_name') !== null ? (string) session()->get('role_name') : null,
            'ip_address'     => $this->request->getIPAddress(),
            'user_agent'     => substr((string) $this->request->getUserAgent(), 0, 255),
        ];

        try {
            $result = $this->logExport->export($format, $filters, $actor);

            return $this->response
                ->setStatusCode(200)
                ->setHeader('Content-Type', $result['mime'])
                ->setHeader('Content-Disposition', 'attachment; filename="' . $result['filename'] . '"')
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
                ->setBody($result['content']);
        } catch (DomainValidationException $e) {
            if ($this->wantsJson()) {
                return $this->handleApiException($e);
            }

            if ($e->getHttpStatus() === 403) {
                $escapedMsg   = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
                $escapedTitle = htmlspecialchars(lang('Common.errors.access_denied_title'), ENT_QUOTES, 'UTF-8');
                $htmlLang     = function_exists('ui_html_lang') ? ui_html_lang() : 'id';
                $html         = <<<HTML
                <!DOCTYPE html>
                <html lang="{$htmlLang}">
                <head><meta charset="UTF-8"><title>{$escapedTitle}</title></head>
                <body style="font-family:sans-serif;padding:40px;color:#2B2622;">
                  <h1>{$escapedTitle}</h1>
                  <p>{$escapedMsg}</p>
                </body>
                </html>
                HTML;

                return $this->response
                    ->setStatusCode(403)
                    ->setContentType('text/html', 'utf-8')
                    ->setBody($html);
            }

            return redirect()->to($this->buildLogIndexRedirectUrl($filters))
                ->with('error', $e->getMessage());
        } catch (Throwable) {
            if ($this->wantsJson()) {
                return $this->jsonError(lang('Admin.logs.flash_export_failed'), 'VAL-129', 500);
            }

            return redirect()->to($this->buildLogIndexRedirectUrl($filters))
                ->with('error', lang('Admin.logs.flash_export_failed'));
        }
    }

    /**
     * @param array<string, string> $filters
     */
    private function buildLogIndexRedirectUrl(array $filters): string
    {
        $isAuditRoute = str_starts_with(trim(uri_string(), '/'), 'audit/');
        $baseUrl      = $isAuditRoute ? site_url('audit/logs') : site_url('admin/logs');
        $cleanFilters = array_filter($filters, static fn(string $v): bool => $v !== '');

        return $cleanFilters === [] ? $baseUrl : $baseUrl . '?' . http_build_query($cleanFilters);
    }

    private function wantsJson(): bool
    {
        $path = trim($this->request->getUri()->getPath(), '/');
        if (str_starts_with($path, 'api/v1/') || str_starts_with($path, 'index.php/api/v1/')) {
            return true;
        }

        if ($this->request->isAJAX()) {
            return true;
        }

        return str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json');
    }
}
