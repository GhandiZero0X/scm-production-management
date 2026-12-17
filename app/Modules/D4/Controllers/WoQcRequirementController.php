<?php

declare(strict_types=1);

namespace App\Modules\D4\Controllers;

use App\Controllers\BaseController;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Config\Services;
use Throwable;

class WoQcRequirementController extends BaseController
{
    public function index(): string
    {
        $actor = $this->resolveActor();
        $data  = $this->buildWorkspaceData();

        return view('qc/wo_requirements/index', [
            'title'          => 'Kebutuhan WO-QC — Quality Control',
            'pageTitle'      => 'Kebutuhan Consumable WO-QC',
            'breadcrumbs'    => [
                ['label' => 'D4 · Quality & Logistics', 'url' => null],
                ['label' => 'Kebutuhan WO-QC', 'url' => null],
            ],
            'domainCode'     => 'D4',
            'activeMenu'     => 'qc_wo_req',
            'roleCode'       => $actor['role_code'],
            'userName'       => $actor['full_name'],
            'canManageWoReq' => $this->canManage($actor['role_code']),
            'workOrders'     => $data['workOrders'],
            'consumables'    => $data['consumables'],
            'kpis'           => $data['kpis'],
            'actor'          => $actor,
        ]);
    }

    public function store(): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canManage($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'     => 'error',
                'error_code' => 'VAL-003',
                'message'    => 'Akses ditolak. Hanya QC Inspector yang berwenang mengubah kebutuhan WO-QC.',
                'csrf_hash'  => csrf_hash(),
            ]);
        }

        $json    = $this->request->getJSON(true);
        $payload = (is_array($json) && $json !== []) ? $json : (array) $this->request->getPost();

        try {
            $saved = Services::qcLineInspection()->saveWoQcRequirements($payload, [
                'id'        => (int) $actor['user_id'],
                'username'  => (string) (session('username') ?? ''),
                'full_name' => (string) $actor['full_name'],
                'role_code' => (string) $actor['role_code'],
            ]);

            $fresh = $this->buildWorkspaceData();

            return $this->response->setStatusCode(200)->setJSON([
                'status'     => 'ok',
                'message'    => 'Kebutuhan consumable WO-QC berhasil disimpan.',
                'data'       => $saved,
                'workOrders' => $fresh['workOrders'],
                'kpis'       => $fresh['kpis'],
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (QcValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'errors'     => $e->getErrors(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (DomainValidationException $e) {
            return $this->response->setStatusCode($e->getStatusCode())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            log_message('error', '[WoQcRequirementController::store] ' . $e->getMessage());

            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => 'Terjadi kesalahan saat menyimpan kebutuhan WO-QC.',
                'csrf_hash'  => csrf_hash(),
            ]);
        }
    }

    /**
     * @return array{
     *     workOrders: list<array<string, mixed>>,
     *     consumables: list<array<string, mixed>>,
     *     kpis: array<string, int>
     * }
     */
    private function buildWorkspaceData(): array
    {
        $db = Database::connect();

        // Daftar item QC_CONSUMABLE aktif beserta harga standar
        $consumableRows = $db->query(
            <<<'SQL'
            SELECT i.id AS item_id, i.code AS item_code, i.name AS item_name,
                   u.code AS unit_code,
                   COALESCE(isc.standard_cost, 0) AS standard_cost
            FROM items i
            INNER JOIN units u ON u.id = i.unit_id
            LEFT JOIN item_standard_costs isc ON isc.item_id = i.id AND isc.is_active = true
            WHERE i.item_type = 'QC_CONSUMABLE'
              AND i.is_active = true
            ORDER BY i.code ASC
            SQL
        )->getResultArray();

        $priceByItem = [];
        $consumables = [];
        foreach ($consumableRows as $c) {
            $itemId               = (int) $c['item_id'];
            $stdCost              = (float) ($c['standard_cost'] ?? 0);
            $priceByItem[$itemId] = $stdCost;
            $consumables[]        = [
                'item_id'       => $itemId,
                'item_code'     => (string) $c['item_code'],
                'item_name'     => (string) $c['item_name'],
                'unit_code'     => (string) $c['unit_code'],
                'standard_cost' => $stdCost,
            ];
        }

        // Daftar WO-QC dari D3 (API-21)
        try {
            $rawWos = Services::workOrderQuery()->listByFilter([
                'wo_types' => ['QC'],
                'limit'    => 200,
            ]);
        } catch (Throwable) {
            $rawWos = [];
        }

        $reqService   = Services::woQcRequirement();
        $workOrders   = [];
        $draftCount   = 0;
        $lockedCount  = 0;
        $emptyReqCount = 0;

        foreach ($rawWos as $wo) {
            $woId   = (int) ($wo['id'] ?? 0);
            $status = (string) ($wo['status'] ?? 'Draft');
            $isDraft = $status === 'Draft';

            if ($isDraft) {
                $draftCount++;
            } else {
                $lockedCount++;
            }

            try {
                $reqData = $reqService->getByWorkOrder($woId);
                $items   = is_array($reqData['items'] ?? null) ? $reqData['items'] : [];
            } catch (Throwable) {
                $items = [];
            }

            if ($items === []) {
                $emptyReqCount++;
            }

            $qtyTarget  = max(0.0, (float) ($wo['qty_target'] ?? 0));
            $totalCost  = 0.0;
            $mappedItems = [];
            foreach ($items as $it) {
                $iid      = (int) ($it['item_id'] ?? 0);
                $qtyReq   = (float) ($it['qty_required'] ?? 0);
                $stdPrice = (float) ($priceByItem[$iid] ?? 0.0);
                $subTotal = $qtyReq * $stdPrice;
                $totalCost += $subTotal;

                $mappedItems[] = [
                    'item_id'       => $iid,
                    'item_code'     => (string) ($it['item_code'] ?? ''),
                    'item_name'     => (string) ($it['item_name'] ?? ''),
                    'unit_code'     => (string) ($it['unit_code'] ?? 'PCS'),
                    'qty_required'  => $qtyReq,
                    'standard_cost' => $stdPrice,
                    'subtotal_cost' => $subTotal,
                ];
            }

            $workOrders[] = [
                'id'           => $woId,
                'wo_number'    => (string) ($wo['wo_number'] ?? ''),
                'pro_id'       => (int) ($wo['pro_id'] ?? 0),
                'pro_number'   => (string) ($wo['pro_number'] ?? '-'),
                'fg_code'      => (string) ($wo['fg_code'] ?? ''),
                'fg_name'      => (string) ($wo['fg_name'] ?? 'Produk Finish Good'),
                'qty_target'   => $qtyTarget,
                'status'       => $status,
                'qc_status'    => (string) ($wo['qc_status'] ?? 'PENDING'),
                'is_editable'  => $isDraft,
                'items'        => $mappedItems,
                'item_count'   => count($mappedItems),
                'total_cost'   => $totalCost,
                'cost_per_pcs' => $qtyTarget > 0 ? ($totalCost / $qtyTarget) : 0.0,
            ];
        }

        return [
            'workOrders'  => $workOrders,
            'consumables' => $consumables,
            'kpis'        => [
                'total_wo_qc' => count($workOrders),
                'draft_count' => $draftCount,
                'locked_count'=> $lockedCount,
                'empty_count' => $emptyReqCount,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveActor(): array
    {
        return [
            'user_id'   => (int) (session('user_id') ?? 7),
            'full_name' => (string) (session('full_name') ?? 'Rina QC'),
            'role_code' => (string) (session('role_code') ?? 'qc_inspector'),
        ];
    }

    private function canManage(string $roleCode): bool
    {
        return strtolower(trim($roleCode)) === 'qc_inspector';
    }
}
