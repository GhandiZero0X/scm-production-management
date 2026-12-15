<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RoleDashboardService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Web UI Controller for Master Warehouse & Location (GET master/warehouses).
 * Strictly Read-Only for warehouse and ppic_manager; write attempts return 403.
 */
class MasterWarehouseController extends BaseController
{
    public function index(): string
    {
        $warehouses = Services::warehouseQuery()->listWithLocations(['include_locations' => true]);

        $selectedCode = strtoupper(trim((string) ($this->request->getGet('warehouse_code') ?? '')));
        $validCodes   = array_column($warehouses, 'code');
        if ($selectedCode === '' || ! in_array($selectedCode, $validCodes, true)) {
            $selectedCode = $warehouses[0]['code'] ?? 'WH-RM';
        }

        $roleCode         = (string) session()->get('role_code');
        $dashUrl          = (new RoleDashboardService())->urlForRole($roleCode);
        $canViewStockCard = in_array($roleCode, ['warehouse', 'ppic_manager', 'production'], true);
        $sidebar          = $roleCode === 'warehouse'
            ? Services::warehouseDashboard()->getSidebarSummary()
            : ['badges' => [], 'notif_count' => 0];

        return view('d2/warehouses/index', [
            'title'             => 'Master Gudang & Lokasi - PT Jatim Food Nusantara',
            'userName'          => session()->get('full_name'),
            'roleCode'          => $roleCode,
            'userRole'          => session()->get('role_name'),
            'domainCode'        => 'D2',
            'activeMenu'        => $roleCode === 'admin_master' ? 'admin_warehouses' : 'wh_master_ref',
            'dashboardUrl'      => $dashUrl,
            'badges'            => $sidebar['badges'],
            'notifCount'        => $sidebar['notif_count'],
            'breadcrumbs'       => [
                ['label' => 'Master Data', 'url' => $dashUrl],
                ['label' => 'Warehouse & Location', 'url' => null],
            ],
            'warehouses'        => $warehouses,
            'selectedCode'      => $selectedCode,
            'canViewStockCard'  => $canViewStockCard,
            'isReadOnly'        => in_array($roleCode, ['warehouse', 'ppic_manager'], true),
            'infoMessage'       => session()->getFlashdata('info'),
        ]);
    }

    public function writeForbidden(): ResponseInterface
    {
        $message = 'Anda tidak memiliki hak akses untuk aksi ini.';
        if ($this->request->isAJAX() || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json')) {
            return $this->response
                ->setStatusCode(403)
                ->setContentType('application/json', 'utf-8')
                ->setJSON([
                    'status'     => 'error',
                    'error_code' => 'VAL-023',
                    'message'    => $message,
                    'errors'     => (object) [],
                ]);
        }

        return $this->response
            ->setStatusCode(403)
            ->setContentType('text/html', 'utf-8')
            ->setBody('<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>403 Akses Ditolak</title></head><body style="font-family:sans-serif;padding:40px;color:#2B2622;"><h1>403 — Akses Ditolak</h1><p>' . esc($message) . '</p></body></html>');
    }

    public function exportPlaceholder(string $format): ResponseInterface
    {
        $fmt = strtoupper(trim($format));
        if ($this->request->isAJAX()) {
            return $this->response->setStatusCode(501)->setJSON([
                'status'  => 'error',
                'message' => "Fitur ekspor {$fmt} Master Gudang & Lokasi akan tersedia pada modul ekspor laporan.",
            ]);
        }

        return redirect()->to(site_url('master/warehouses'))
            ->with('info', "Fitur ekspor {$fmt} Master Gudang & Lokasi akan tersedia pada modul ekspor laporan.");
    }
}
