<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\ProductionReportService;
use App\Modules\D3\Services\SimplePdfBuilder;
use Config\Services;

class ProductionReports extends BaseController
{
    private ProductionReportService $service;

    public function __construct()
    {
        $this->service = Services::productionReport();
    }

    public function productionHpp(): string
    {
        $filters = $this->hppFilters();
        $data    = $this->service->getProductionHppReport($filters);

        return view('d3/reports/production_hpp', $this->viewData('Laporan Produksi & Rekap HPP', 'rep_prod_hpp') + [
            'filters' => $filters,
            'kpis'    => $data['kpis'],
            'rows'    => $data['pro_rows'],
            'fgItems' => $data['fg_items'],
        ]);
    }

    public function exportProductionHppCsv()
    {
        $data  = $this->service->getProductionHppReport($this->hppFilters());
        $lines = [['No. PRO', 'Tipe', 'Kode FG', 'Produk Jadi', 'Target', 'Output', 'Bahan Fisik', 'Jasa Utilitas', 'SPBB Lanjutan', 'Pengurang Sisa', 'Total HPP', 'HPP/Unit']];
        foreach ($data['pro_rows'] as $r) {
            $lines[] = [
                (string) $r['pro_number'],
                (string) $r['pro_type'],
                (string) $r['item_code'],
                (string) $r['item_name'],
                PpicMasterService::decimal($r['qty_target'], 4),
                PpicMasterService::decimal($r['qty_produced'], 4),
                PpicMasterService::decimal($r['total_hpp_material'], 2),
                PpicMasterService::decimal($r['total_hpp_overhead'], 2),
                PpicMasterService::decimal($r['total_hpp_spbb_lanjutan'], 2),
                PpicMasterService::decimal($r['total_hpp_leftover_deduction'], 2),
                PpicMasterService::decimal($r['effective_total_hpp'], 2),
                PpicMasterService::decimal($r['effective_hpp_per_unit'], 2),
            ];
        }

        $this->recordAudit('EXPORT_CSV', 'Laporan Produksi & HPP CSV (' . count($data['pro_rows']) . ' baris)');

        return $this->csvResponse('laporan-produksi-hpp.csv', $lines);
    }

    public function exportProductionHppPdf()
    {
        $data = $this->service->getProductionHppReport($this->hppFilters());
        $rows = [];
        foreach ($data['pro_rows'] as $r) {
            $rows[] = [
                (string) $r['pro_number'],
                ! empty($r['created_at']) ? date('d/m/Y', strtotime((string) $r['created_at'])) : '-',
                (string) $r['pro_type'],
                (string) $r['item_name'],
                number_format((float) ($r['qty_produced'] > 0 ? $r['qty_produced'] : $r['qty_target']), 0, ',', '.') . ' pcs',
                'Rp ' . number_format((float) $r['total_hpp_material'], 0, ',', '.'),
                'Rp ' . number_format((float) $r['total_hpp_overhead'], 0, ',', '.'),
                'Rp ' . number_format((float) $r['effective_total_hpp'], 0, ',', '.'),
                'Rp ' . number_format((float) $r['effective_hpp_per_unit'], 2, ',', '.'),
            ];
        }

        $kpis = $data['kpis'];
        $this->recordAudit('EXPORT_PDF', 'Laporan Produksi & HPP PDF (' . count($rows) . ' baris)');
        $pdf = SimplePdfBuilder::buildTablePdf(
            'Laporan Produksi & Rekap HPP - PT Jatim Food Nusantara',
            'Rekapitulasi berbasis snapshot historis: Bahan Fisik, Jasa Utilitas, SPBB Lanjutan, dan Pengurang Sisa WH-PROD.',
            ['No. PRO', 'Tanggal', 'Tipe', 'Produk Jadi', 'Output', 'Bahan Fisik', 'Utilitas', 'Total HPP', 'HPP/Unit'],
            $rows,
            [13, 9, 10, 21, 8, 10, 9, 10, 10],
            [
                'Total PRO: ' . $kpis['total_pro'],
                'Total HPP: Rp ' . number_format((float) $kpis['total_hpp'], 2, ',', '.'),
                'Rata-rata HPP/Unit: Rp ' . number_format((float) $kpis['avg_hpp_per_unit'], 2, ',', '.'),
            ]
        );

        return $this->response->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="laporan-produksi-hpp.pdf"')
            ->setBody($pdf);
    }

    public function materialUsage(): string
    {
        $filters = $this->usageFilters();
        $data    = $this->service->getMaterialUsageReport($filters);

        return view('d3/reports/material_usage', $this->viewData('Laporan Pemakaian Bahan & Utilitas', 'rep_mat_usage') + [
            'filters' => $filters,
            'kpis'    => $data['kpis'],
            'rows'    => $data['rows'],
        ]);
    }

    public function exportMaterialUsageCsv()
    {
        $data  = $this->service->getMaterialUsageReport($this->usageFilters());
        $lines = [['No. WO', 'No. PRO', 'Tahap', 'Kode Item', 'Nama Item', 'Jenis', 'Satuan', 'Resep', 'Dari WH-PROD', 'Sisa Akhir', 'Meter Awal', 'Meter Akhir', 'Terpakai', 'Subtotal Biaya']];
        foreach ($data['rows'] as $r) {
            $lines[] = [
                (string) $r['wo_number'],
                (string) $r['pro_number'],
                $r['wo_type'] . ' - ' . $r['level_name'],
                (string) $r['item_code'],
                (string) $r['item_name'],
                (string) $r['item_type_snapshot'],
                (string) $r['unit_code'],
                PpicMasterService::decimal($r['qty_required'], 4),
                PpicMasterService::decimal($r['qty_from_wh_prod'], 4),
                PpicMasterService::decimal($r['qty_leftover'], 4),
                (string) ($r['meter_start'] ?? ''),
                (string) ($r['meter_end'] ?? ''),
                PpicMasterService::decimal($r['qty_consumed'], 4),
                PpicMasterService::decimal($r['subtotal_cost'], 2),
            ];
        }

        $this->recordAudit('EXPORT_CSV', 'Laporan Pemakaian Bahan CSV (' . count($data['rows']) . ' baris)');

        return $this->csvResponse('laporan-pemakaian-bahan.csv', $lines);
    }

    public function exportMaterialUsagePdf()
    {
        $data = $this->service->getMaterialUsageReport($this->usageFilters());
        $rows = [];
        foreach ($data['rows'] as $r) {
            $isJasa = ($r['item_type_snapshot'] ?? '') === 'JASA';
            $woDate = ! empty($r['wo_date'] ?? $r['pro_date'] ?? null) ? date('d/m/Y', strtotime((string) ($r['wo_date'] ?? $r['pro_date']))) : '-';
            $rows[] = [
                (string) $r['wo_number'],
                $woDate,
                (string) $r['item_name'],
                (string) $r['item_type_snapshot'],
                number_format((float) $r['qty_required'], 2, ',', '.') . ' ' . $r['unit_code'],
                $isJasa && $r['meter_start'] !== null ? number_format((float) $r['meter_start'], 2, ',', '.') : '0',
                $isJasa && $r['meter_end'] !== null ? number_format((float) $r['meter_end'], 2, ',', '.') : '0',
                ! $isJasa ? number_format((float) $r['qty_leftover'], 2, ',', '.') . ' ' . $r['unit_code'] : '0',
                number_format((float) $r['qty_consumed'], 2, ',', '.') . ' ' . $r['unit_code'],
                'Rp ' . number_format((float) $r['subtotal_cost'], 0, ',', '.'),
            ];
        }

        $kpis = $data['kpis'];
        $this->recordAudit('EXPORT_PDF', 'Laporan Pemakaian Bahan PDF (' . count($rows) . ' baris)');
        $pdf = SimplePdfBuilder::buildTablePdf(
            'Laporan Pemakaian Bahan & Utilitas - PT Jatim Food Nusantara',
            'Rincian pemakaian bahan fisik (RM) dan meter utilitas (JASA) per Work Order berdasarkan snapshot harga standar.',
            ['No. WO', 'Tanggal', 'Nama Bahan / Utilitas', 'Jenis', 'Resep', 'Meter Awal', 'Meter Akhir', 'Sisa Akhir', 'Terpakai', 'Biaya'],
            $rows,
            [13, 8, 20, 8, 9, 8, 8, 8, 9, 9],
            [
                'Total Biaya Bahan (RM): Rp ' . number_format((float) $kpis['total_rm_cost'], 2, ',', '.'),
                'Total Biaya Utilitas (JASA): Rp ' . number_format((float) $kpis['total_jasa_cost'], 2, ',', '.'),
            ]
        );

        return $this->response->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="laporan-pemakaian-bahan.pdf"')
            ->setBody($pdf);
    }

    /** @return array<string, string> */
    private function hppFilters(): array
    {
        return [
            'q'          => trim((string) $this->request->getGet('q')),
            'date_from'  => (string) $this->request->getGet('date_from'),
            'date_to'    => (string) $this->request->getGet('date_to'),
            'item_fg_id' => (string) $this->request->getGet('item_fg_id'),
            'pro_type'   => (string) $this->request->getGet('pro_type'),
        ];
    }

    /** @return array<string, string> */
    private function usageFilters(): array
    {
        return [
            'q'         => trim((string) $this->request->getGet('q')),
            'date_from' => (string) $this->request->getGet('date_from'),
            'date_to'   => (string) $this->request->getGet('date_to'),
            'wo_type'   => (string) $this->request->getGet('wo_type'),
            'item_type' => (string) $this->request->getGet('item_type'),
        ];
    }

    private function csvResponse(string $filename, array $lines)
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($handle, $line, ';');
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $this->response->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody((string) $content);
    }

    private function recordAudit(string $action, string $label): void
    {
        $userId = (int) session()->get('user_id');
        if ($userId <= 0) {
            return;
        }
        Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'D3',
            'action'         => $action,
            'status'         => 'SUCCESS',
            'entity_type'    => 'production_reports',
            'entity_label'   => $label,
            'user_id'        => $userId,
            'username'       => (string) session()->get('username'),
            'role_code'      => (string) session()->get('role_code'),
            'ip_address'     => $this->request->getIPAddress(),
            'user_agent'     => $this->request->getUserAgent()->getAgentString(),
        ]);
    }

    /** @return array<string, mixed> */
    private function viewData(string $title, string $activeMenu): array
    {
        $roleCode = (string) session()->get('role_code');
        $dashUrl  = $roleCode === 'ppic_manager' ? site_url('dashboard/ppic') : site_url('dashboard/production');

        return [
            'title'       => $title . ' - PT Jatim Food Nusantara',
            'userName'    => session()->get('full_name'),
            'roleCode'    => $roleCode,
            'userRole'    => session()->get('role_name'),
            'domainCode'  => 'D3',
            'activeMenu'  => $activeMenu,
            'breadcrumbs' => [
                ['label' => 'Laporan', 'url' => $dashUrl],
                ['label' => $title, 'url' => null],
            ],
        ];
    }
}
