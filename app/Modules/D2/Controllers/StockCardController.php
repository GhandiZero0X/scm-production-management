<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RoleDashboardService;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Web UI Controller for Kartu Stok & Mutasi + Rekap Saldo Batch (GET warehouse/stock-card).
 */
class StockCardController extends BaseController
{
    public function index(): string
    {
        $tab = trim((string) ($this->request->getGet('tab') ?? 'ledger'));
        if (! in_array($tab, ['ledger', 'balances'], true)) {
            $tab = 'ledger';
        }

        $filters = [
            'tab'                => $tab,
            'item_id'            => trim((string) ($this->request->getGet('item_id') ?? '')),
            'warehouse_code'     => strtoupper(trim((string) ($this->request->getGet('warehouse_code') ?? ''))),
            'location_id'        => trim((string) ($this->request->getGet('location_id') ?? '')),
            'batch_id'           => trim((string) ($this->request->getGet('batch_id') ?? '')),
            'sales_order_id'     => trim((string) ($this->request->getGet('sales_order_id') ?? '')),
            'age_status'         => strtoupper(trim((string) ($this->request->getGet('age_status') ?? ''))),
            'reject_disposition' => strtoupper(trim((string) ($this->request->getGet('reject_disposition') ?? ''))),
            'start_date'         => trim((string) ($this->request->getGet('start_date') ?? '')),
            'end_date'           => trim((string) ($this->request->getGet('end_date') ?? '')),
            'q'                  => trim((string) ($this->request->getGet('q') ?? '')),
            'include_zero'       => trim((string) ($this->request->getGet('include_zero') ?? '')),
            'page'               => max(1, (int) ($this->request->getGet('page') ?? 1)),
            'per_page'           => 25,
        ];

        $filterError = null;
        $ledgerData  = [
            'item_id'    => null,
            'unit_base'  => null,
            'movements'  => [],
            'pagination' => ['page' => 1, 'per_page' => 25, 'total' => 0, 'total_pages' => 0],
        ];
        $balanceData = [
            'warehouse_code'    => null,
            'item_id'           => null,
            'unit_base'         => null,
            'sales_order_id'    => null,
            'total_qty_on_hand' => '0.0000',
            'details'           => [],
            'pagination'        => ['page' => 1, 'per_page' => 25, 'total' => 0, 'total_pages' => 0],
        ];

        try {
            $ledgerFilter = [
                'item_id'        => $filters['item_id'],
                'warehouse_code' => $filters['warehouse_code'],
                'location_id'    => $filters['location_id'],
                'batch_id'       => $filters['batch_id'],
                'sales_order_id' => $filters['sales_order_id'],
                'age_status'     => $filters['age_status'],
                'start_date'     => $filters['start_date'],
                'end_date'       => $filters['end_date'],
                'q'              => $filters['q'],
                'page'           => $tab === 'ledger' ? $filters['page'] : 1,
                'per_page'       => $filters['per_page'],
            ];
            $ledgerData = Services::stockLedgerQuery()->getStockCard($ledgerFilter);
        } catch (DomainValidationException $e) {
            $filterError = $e->getMessage();
        }

        try {
            $balanceFilter = [
                'item_id'               => $filters['item_id'],
                'warehouse_code'        => $filters['warehouse_code'],
                'location_id'           => $filters['location_id'],
                'batch_id'              => $filters['batch_id'],
                'sales_order_id'        => $filters['sales_order_id'],
                'age_status'            => $filters['age_status'],
                'reject_disposition'    => $filters['reject_disposition'],
                'q'                     => $filters['q'],
                'include_zero'          => $filters['include_zero'] === '1',
                'include_expiry_status' => true,
                'page'                  => $tab === 'balances' ? $filters['page'] : 1,
                'per_page'              => $filters['per_page'],
            ];
            $balanceData = Services::stockBalanceQuery()->getAvailableBalances($balanceFilter);
        } catch (DomainValidationException $e) {
            $filterError = $filterError ?? $e->getMessage();
        }

        $warehouses = Services::warehouseQuery()->listWithLocations(['include_locations' => true]);
        $lookups    = $this->loadLookups();
        $kpi        = $this->loadKpiSummary();

        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $roleCode === 'warehouse'
            ? Services::warehouseDashboard()->getSidebarSummary()
            : ['badges' => [], 'notif_count' => 0];

        return view('d2/stock_card/index', [
            'title'       => 'Kartu Stok & Umur Batch - PT Jatim Food Nusantara',
            'userName'    => session()->get('full_name'),
            'roleCode'    => $roleCode,
            'userRole'    => session()->get('role_name'),
            'domainCode'  => 'D2',
            'activeMenu'  => 'wh_stock_card',
            'dashboardUrl'=> $dashUrl,
            'badges'      => $sidebar['badges'],
            'notifCount'  => $sidebar['notif_count'],
            'breadcrumbs' => [
                ['label' => 'Gudang & Inventaris', 'url' => $dashUrl],
                ['label' => 'Kartu Stok & Mutasi', 'url' => null],
            ],
            'filters'     => $filters,
            'filterError' => $filterError,
            'ledgerData'  => $ledgerData,
            'balanceData' => $balanceData,
            'warehouses'  => $warehouses,
            'lookups'     => $lookups,
            'kpi'         => $kpi,
            'infoMessage' => session()->getFlashdata('info'),
        ]);
    }

    public function exportPlaceholder(string $format): ResponseInterface
    {
        $fmt = strtoupper(trim($format));
        if ($this->request->isAJAX()) {
            return $this->response->setStatusCode(501)->setJSON([
                'status'  => 'error',
                'message' => "Fitur ekspor {$fmt} Kartu Stok akan tersedia pada modul ekspor laporan.",
            ]);
        }

        $query = $this->request->getGet();
        $qs    = is_array($query) && $query !== [] ? '?' . http_build_query($query) : '';

        return redirect()->to(site_url('warehouse/stock-card' . $qs))
            ->with('info', "Fitur ekspor {$fmt} Kartu Stok akan tersedia pada modul ekspor laporan.");
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function loadLookups(): array
    {
        $db = Database::connect();

        $items = $db->query(
            <<<'SQL'
            SELECT i.id, i.code, i.name, i.item_type, u.code AS unit_code
            FROM items i
            INNER JOIN units u ON u.id = i.unit_id
            WHERE i.item_type <> 'JASA'
            ORDER BY i.code ASC
            SQL
        )->getResultArray();

        $batches = $db->query(
            <<<'SQL'
            SELECT id, batch_number, expired_date
            FROM batches
            ORDER BY expired_date ASC, id DESC
            LIMIT 200
            SQL
        )->getResultArray();

        $salesOrders = $db->query(
            <<<'SQL'
            SELECT id, so_number, so_type
            FROM sales_orders
            ORDER BY id DESC
            LIMIT 100
            SQL
        )->getResultArray();

        return [
            'items'        => $items,
            'batches'      => $batches,
            'sales_orders' => $salesOrders,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function loadKpiSummary(): array
    {
        $db         = Database::connect();
        $tz         = new DateTimeZone('Asia/Jakarta');
        $todayStr   = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $nearEndStr = (DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz))
            ->modify('+' . StockMutationService::NEAR_EXPIRY_DAYS . ' days')
            ->format('Y-m-d');

        $ledgerRow = $db->query('SELECT COUNT(*) AS total FROM stock_ledger')->getRowArray();

        $batchRow = $db->query(
            <<<'SQL'
            SELECT
                COUNT(DISTINCT CASE WHEN b.expired_date > ? THEN sb.batch_id END) AS active_batches,
                COUNT(DISTINCT CASE WHEN b.expired_date > ? AND b.expired_date <= ? THEN sb.batch_id END) AS near_expiry_batches,
                COUNT(DISTINCT CASE WHEN b.expired_date <= ? THEN sb.batch_id END) AS expired_batches
            FROM stock_balances sb
            INNER JOIN batches b ON b.id = sb.batch_id
            WHERE sb.qty_on_hand > 0
            SQL,
            [$nearEndStr, $todayStr, $nearEndStr, $todayStr]
        )->getRowArray();

        return [
            'total_mutations'     => (int) ($ledgerRow['total'] ?? 0),
            'active_batches'      => (int) ($batchRow['active_batches'] ?? 0),
            'near_expiry_batches' => (int) ($batchRow['near_expiry_batches'] ?? 0),
            'expired_batches'     => (int) ($batchRow['expired_batches'] ?? 0),
        ];
    }
}
