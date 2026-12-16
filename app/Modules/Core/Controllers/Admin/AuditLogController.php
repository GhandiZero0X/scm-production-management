<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Services\AuditLogService;
use Modules\Core\Services\CoreCsvExportService;

class AuditLogController extends BaseController
{
    /**
     * @var list<string>
     */
    private const VIEWER_ROLES = ['admin_master', 'manager_so', 'manajemen'];

    private AuditLogService $auditLog;
    private CoreCsvExportService $csvExport;

    public function __construct(
        ?AuditLogService $auditLog = null,
        ?CoreCsvExportService $csvExport = null
    ) {
        $this->auditLog  = $auditLog ?? (Services::auditLog() instanceof AuditLogService ? Services::auditLog() : new AuditLogService());
        $this->csvExport = $csvExport ?? Services::coreCsvExport();
    }

    public function index()
    {
        $roleCode = (string) session()->get('role_code');
        if (! in_array($roleCode, self::VIEWER_ROLES, true)) {
            return redirect()->to(site_url('dashboard'))
                ->with('error', 'Anda tidak memiliki hak akses untuk melihat Master Log Activity.');
        }

        $isAuditRoute = str_starts_with(trim(uri_string(), '/'), 'audit/');
        $exportUrl    = $isAuditRoute ? site_url('audit/logs/export-csv') : site_url('admin/logs/export-csv');

        return view('admin/logs/index', [
            'title'       => 'Master Log Activity — PT Jatim Food Nusantara',
            'pageTitle'   => 'Master Log Activity',
            'domainCode'  => 'SYS',
            'activeMenu'  => $roleCode === 'admin_master' ? 'audit_log_admin' : 'audit_log_mgmt',
            'breadcrumbs' => [
                ['label' => 'Audit & Monitoring'],
                ['label' => 'Master Log Activity'],
            ],
            'actors'      => $this->auditLog->getActorOptions(),
            'apiBaseUrl'  => site_url('api/v1/logs/activities'),
            'exportUrl'   => $exportUrl,
        ]);
    }

    public function exportCsv()
    {
        $roleCode = (string) session()->get('role_code');
        if (! in_array($roleCode, self::VIEWER_ROLES, true)) {
            return redirect()->to(site_url('dashboard'))
                ->with('error', 'Anda tidak memiliki hak akses untuk melihat Master Log Activity.');
        }

        $filter = [
            'start_date'      => trim((string) $this->request->getGet('start_date')),
            'end_date'        => trim((string) $this->request->getGet('end_date')),
            'domain_code'     => trim((string) $this->request->getGet('domain_code')),
            'event_category'  => trim((string) $this->request->getGet('event_category')),
            'status'          => trim((string) $this->request->getGet('status')),
            'user_id'         => trim((string) $this->request->getGet('user_id')),
            'role_code'       => trim((string) $this->request->getGet('role_code')),
            'document_number' => trim((string) $this->request->getGet('document_number')),
            'parent_spbb_id'  => trim((string) $this->request->getGet('parent_spbb_id')),
            'q'               => trim((string) $this->request->getGet('q')),
        ];

        try {
            $rows    = $this->auditLog->searchForExport($filter);
            $csvRows = array_map(static fn(array $r): array => [
                (int) $r['id'],
                (string) $r['created_at'],
                (string) ($r['actor_username'] ?? '-'),
                (string) ($r['actor_full_name'] ?? '-'),
                (string) ($r['role_name'] ?? '-'),
                (string) $r['domain_code'],
                (string) $r['event_category'],
                (string) $r['action'],
                (string) ($r['document_number'] ?: $r['entity_label']),
                (string) $r['entity_type'],
                (string) $r['status'],
                (string) ($r['ip_address'] ?? '-'),
                (string) ($r['source'] ?? 'app'),
            ], $rows);

            $csv = $this->csvExport->buildCsv(
                'master_log_activities',
                'Export CSV Master Log Activity',
                'master_log_activities',
                ['ID', 'Waktu', 'Username', 'Nama Pelaku', 'Peran', 'Bagian', 'Kategori', 'Aksi', 'Objek / No. Dokumen', 'Entitas', 'Status', 'IP Address', 'Sumber'],
                $csvRows
            );

            return $this->response
                ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $csv['filename'] . '"')
                ->setBody($csv['content']);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
