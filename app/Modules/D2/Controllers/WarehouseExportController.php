<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers;

use App\Controllers\BaseController;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\WarehouseExportService;
use App\Modules\D2\Support\D2ValidationHelper;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Controller ekspor Excel (XLSX) & PDF Domain D2 (Dashboard Gudang, Kartu Stok, Saldo, Master Gudang, & SPBB).
 */
class WarehouseExportController extends BaseController
{
    use ApiResponseTrait;

    public function dashboard(string $format): ResponseInterface
    {
        $query   = $this->getQueryArray();
        $filters = [
            'age_filter' => trim((string) ($query['age_filter'] ?? $query['age_status'] ?? '')),
            'age_status' => trim((string) ($query['age_status'] ?? '')),
            'start_date' => trim((string) ($query['start_date'] ?? '')),
            'end_date'   => trim((string) ($query['end_date'] ?? '')),
        ];

        $qs = $query !== [] ? '?' . http_build_query($query) : '';

        return $this->runExport(
            WarehouseExportService::TYPE_EXPIRY_MONITOR,
            $format,
            $filters,
            'warehouse/dashboard' . $qs
        );
    }

    public function stockCard(string $format): ResponseInterface
    {
        $query   = $this->getQueryArray();
        $tab     = strtolower(trim((string) ($query['tab'] ?? 'ledger')));
        $type    = $tab === 'balances'
            ? WarehouseExportService::TYPE_STOCK_BALANCES
            : WarehouseExportService::TYPE_STOCK_CARD;

        $filters = [
            'item_id'            => trim((string) ($query['item_id'] ?? '')),
            'warehouse_code'     => strtoupper(trim((string) ($query['warehouse_code'] ?? ''))),
            'location_id'        => trim((string) ($query['location_id'] ?? '')),
            'batch_id'           => trim((string) ($query['batch_id'] ?? '')),
            'sales_order_id'     => trim((string) ($query['sales_order_id'] ?? '')),
            'age_status'         => strtoupper(trim((string) ($query['age_status'] ?? ''))),
            'reject_disposition' => strtoupper(trim((string) ($query['reject_disposition'] ?? ''))),
            'start_date'         => trim((string) ($query['start_date'] ?? '')),
            'end_date'           => trim((string) ($query['end_date'] ?? '')),
            'q'                  => trim((string) ($query['q'] ?? '')),
            'include_zero'       => trim((string) ($query['include_zero'] ?? '')),
        ];

        $qs = $query !== [] ? '?' . http_build_query($query) : '';

        return $this->runExport($type, $format, $filters, 'warehouse/stock-card' . $qs);
    }

    public function batchBalances(string $format): ResponseInterface
    {
        $query        = $this->getQueryArray();
        $rawWarehouse = strtoupper(trim((string) ($query['warehouse_code'] ?? '')));
        $rawAgeStatus = strtolower(str_replace('-', '_', trim((string) ($query['age_status'] ?? 'all'))));
        $rawDisp      = trim((string) ($query['reject_disposition'] ?? 'all'));

        $filters = [
            'recap_mode'         => true,
            'warehouse_code'     => $rawWarehouse === 'ALL' ? '' : $rawWarehouse,
            'search'             => trim((string) ($query['search'] ?? $query['q'] ?? '')),
            'age_status'         => $rawAgeStatus === '' ? 'all' : $rawAgeStatus,
            'reject_disposition' => $rawDisp === '' ? 'all' : $rawDisp,
        ];

        $qs = $query !== [] ? '?' . http_build_query($query) : '';

        return $this->runExport(
            WarehouseExportService::TYPE_STOCK_BALANCES,
            $format,
            $filters,
            'warehouse/batch-balances' . $qs
        );
    }

    public function warehouses(string $format): ResponseInterface
    {
        $query   = $this->getQueryArray();
        $filters = [
            'warehouse_code' => strtoupper(trim((string) ($query['warehouse_code'] ?? ''))),
            'is_active'      => $query['is_active'] ?? '',
            'q'              => trim((string) ($query['q'] ?? '')),
            'stock_filter'   => trim((string) ($query['stock_filter'] ?? '')),
        ];

        $qs = $query !== [] ? '?' . http_build_query($query) : '';

        return $this->runExport(
            WarehouseExportService::TYPE_WAREHOUSES,
            $format,
            $filters,
            'master/warehouses' . $qs
        );
    }

    public function spbbSingle(int $id, string $format): ResponseInterface
    {
        $query    = $this->getQueryArray();
        $rawMode  = strtolower(trim((string) ($query['mode'] ?? 'single')));
        $rawScope = strtoupper(trim((string) ($query['scope'] ?? '')));

        if ($rawMode === 'per_spbb' || $rawScope === WarehouseExportService::SCOPE_PER_SPBB_BY_PRO) {
            $scope     = WarehouseExportService::SCOPE_PER_SPBB_BY_PRO;
            $modeQuery = 'single&origin=pro';
        } elseif ($rawMode === 'pro' || $rawScope === WarehouseExportService::SCOPE_RECAP_BY_PRO) {
            $scope     = WarehouseExportService::SCOPE_RECAP_BY_PRO;
            $modeQuery = 'pro&origin=pro';
        } else {
            $scope     = WarehouseExportService::SCOPE_SINGLE_SPBB;
            $modeQuery = 'single';
        }

        $filters = [
            'scope'   => $scope,
            'spbb_id' => $id,
        ];

        return $this->runExport(
            WarehouseExportService::TYPE_SPBB,
            $format,
            $filters,
            "warehouse/spbb/{$id}?mode={$modeQuery}"
        );
    }

    public function spbbProRecap(int $proId, string $format): ResponseInterface
    {
        $query    = $this->getQueryArray();
        $rawMode  = strtolower(trim((string) ($query['mode'] ?? 'pro')));
        $rawScope = strtoupper(trim((string) ($query['scope'] ?? '')));
        $scope    = ($rawMode === 'per_spbb' || $rawScope === WarehouseExportService::SCOPE_PER_SPBB_BY_PRO)
            ? WarehouseExportService::SCOPE_PER_SPBB_BY_PRO
            : WarehouseExportService::SCOPE_RECAP_BY_PRO;

        $filters = [
            'scope'  => $scope,
            'pro_id' => $proId,
        ];

        return $this->runExport(
            WarehouseExportService::TYPE_SPBB,
            $format,
            $filters,
            'warehouse/spbb?tab=history'
        );
    }

    public function apiExport(string $type, string $format): ResponseInterface
    {
        $query = $this->getQueryArray();

        return $this->runExport($type, $format, $query, null, 'api');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function runExport(
        string $type,
        string $format,
        array $filters,
        ?string $fallbackPath,
        string $source = 'app'
    ): ResponseInterface {
        $session = Services::session();
        $actor   = [
            'user_id'        => (int) ($session->get('user_id') ?? 0),
            'username'       => (string) ($session->get('username') ?? ''),
            'actor_username' => (string) ($session->get('username') ?? ''),
            'full_name'      => (string) ($session->get('full_name') ?? ''),
            'role_code'      => (string) ($session->get('role_code') ?? ''),
            'permissions'    => is_array($session->get('permissions')) ? $session->get('permissions') : [],
            'ip_address'     => $this->request->getIPAddress(),
            'user_agent'     => $this->request->getUserAgent()->getAgentString(),
            'source'         => $source,
        ];

        try {
            $result = Services::warehouseExport()->export($type, $format, $filters, $actor);

            return $this->response
                ->setStatusCode(200)
                ->setHeader('Content-Type', $result['mime_type'])
                ->setHeader('Content-Disposition', 'attachment; filename="' . $result['filename'] . '"')
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
                ->setBody($result['content']);
        } catch (DomainValidationException $e) {
            return $this->handleDomainFailure($e, $fallbackPath, $source);
        } catch (Throwable $e) {
            return $this->handleDomainFailure(
                new DomainValidationException(
                    'VAL-129',
                    D2ValidationHelper::msg('export_render_failed', [], 'Gagal membuat berkas ekspor. Silakan coba kembali.'),
                    500,
                    [],
                    $e
                ),
                $fallbackPath,
                $source
            );
        }
    }

    private function handleDomainFailure(
        DomainValidationException $e,
        ?string $fallbackPath,
        string $source
    ): ResponseInterface {
        $wantsJson = $source === 'api'
            || $this->request->isAJAX()
            || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json')
            || str_starts_with(trim($this->request->getUri()->getPath(), '/'), 'api/v1/');

        if ($wantsJson) {
            return $this->apiFromException($e);
        }

        $status = $e->getHttpStatus();
        if (in_array($status, [401, 403], true)) {
            $title      = $status === 401 ? '401 — Autentikasi Diperlukan' : '403 — Akses Ditolak';
            $escapedMsg = htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html       = <<<HTML
            <!DOCTYPE html>
            <html lang="id">
            <head><meta charset="UTF-8"><title>{$title}</title></head>
            <body style="font-family:sans-serif;padding:40px;color:#2B2622;">
              <h1>{$title}</h1>
              <p>{$escapedMsg}</p>
            </body>
            </html>
            HTML;

            return $this->response
                ->setStatusCode($status)
                ->setContentType('text/html', 'utf-8')
                ->setBody($html);
        }

        $target = $fallbackPath !== null ? site_url($fallbackPath) : site_url('warehouse/dashboard');

        return redirect()->to($target)->with('error', $e->getMessage());
    }

    /**
     * @return array<string, mixed>
     */
    private function getQueryArray(): array
    {
        $query = $this->request->getGet();

        return is_array($query) ? $query : [];
    }
}
