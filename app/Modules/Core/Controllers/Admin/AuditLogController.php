<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\AuditLogRepository;
use Modules\Core\Traits\CsvSanitizerTrait;

class AuditLogController extends BaseController
{
    use CsvSanitizerTrait;

    /**
     * @var list<string>
     */
    private const VIEWER_ROLES = ['admin_master', 'manager_so', 'manajemen'];

    public function __construct(
        private readonly AuditLogRepository $repo = new AuditLogRepository()
    ) {}

    public function index()
    {
        $roleCode = (string) session()->get('role_code');
        if (! in_array($roleCode, self::VIEWER_ROLES, true)) {
            return redirect()->to(site_url('dashboard'))
                ->with('error', 'Anda tidak memiliki hak akses untuk membuka Master Log Activity.');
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
            'actors'      => $this->repo->getActorOptions(),
            'apiBaseUrl'  => site_url('api/v1/logs/activities'),
            'exportUrl'   => $exportUrl,
        ]);
    }

    public function exportCsv()
    {
        $roleCode = (string) session()->get('role_code');
        if (! in_array($roleCode, self::VIEWER_ROLES, true)) {
            return redirect()->to(site_url('dashboard'))
                ->with('error', 'Anda tidak memiliki hak akses untuk mengekspor Master Log Activity.');
        }

        $filter = [
            'start_date'     => trim((string) $this->request->getGet('start_date')),
            'end_date'       => trim((string) $this->request->getGet('end_date')),
            'domain_code'    => trim((string) $this->request->getGet('domain_code')),
            'event_category' => trim((string) $this->request->getGet('event_category')),
            'status'         => trim((string) $this->request->getGet('status')),
            'user_id'        => trim((string) $this->request->getGet('user_id')),
            'q'              => trim((string) $this->request->getGet('q')),
            'page'           => 1,
            'per_page'       => 200,
        ];

        $result = $this->repo->searchWithActors($filter);
        $rows   = $result['items'];

        if ($rows === []) {
            return redirect()->back()->with('error', 'Data log tidak ditemukan untuk filter yang dipilih sehingga berkas ekspor tidak dapat dibuat.');
        }

        $session = session();
        Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'SYS',
            'action'         => 'EXPORT',
            'status'         => 'SUCCESS',
            'entity_type'    => 'master_log_activities',
            'entity_label'   => 'Export CSV Master Log Activity',
            'user_id'        => $session->get('user_id'),
            'actor_username' => $session->get('username'),
            'role_code'      => $session->get('role_code'),
            'payload'        => ['format' => 'CSV', 'row_count' => count($rows)],
        ]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="master_log_activities_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        if ($out === false) {
            return redirect()->back()->with('error', 'Gagal membuat berkas ekspor CSV.');
        }

        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['ID', 'Waktu', 'Username', 'Nama Pelaku', 'Peran', 'Bagian', 'Kategori', 'Aksi', 'Objek / No. Dokumen', 'Entitas', 'Status', 'IP Address', 'Sumber']);

        foreach ($rows as $r) {
            fputcsv($out, [
                $r['id'],
                $r['created_at'],
                $this->sanitizeCsvValue((string) ($r['actor_username'] ?? '-')),
                $this->sanitizeCsvValue((string) ($r['actor_full_name'] ?? '-')),
                $this->sanitizeCsvValue((string) ($r['role_name'] ?? '-')),
                $this->sanitizeCsvValue((string) $r['domain_code']),
                $this->sanitizeCsvValue((string) $r['event_category']),
                $this->sanitizeCsvValue((string) $r['action']),
                $this->sanitizeCsvValue((string) ($r['document_number'] ?: $r['entity_label'])),
                $this->sanitizeCsvValue((string) $r['entity_type']),
                $this->sanitizeCsvValue((string) $r['status']),
                $this->sanitizeCsvValue((string) ($r['ip_address'] ?? '-')),
                $this->sanitizeCsvValue((string) ($r['source'] ?? 'app')),
            ]);
        }
        fclose($out);
        exit;
    }
}
