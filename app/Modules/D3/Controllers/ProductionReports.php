<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\ProductionReportService;
use App\Modules\D3\Services\SimplePdfBuilder;
use App\Modules\D3\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class ProductionReports extends BaseController
{
    use ApiResponseTrait;

    private ProductionReportService $service;

    public function __construct()
    {
        $this->service = Services::productionReport();
    }

    public function productionHpp(): string|RedirectResponse
    {
        $filters = $this->hppFilters();
        try {
            $data = $this->service->getProductionHppReport($filters);
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('reports/production-hpp'))->with('error', $e->getMessage());
        }

        return view('d3/reports/production_hpp', $this->viewData('Laporan Produksi & Rekap HPP', 'rep_prod_hpp') + [
            'filters'   => $filters,
            'kpis'      => $data['kpis'],
            'rows'      => $data['pro_rows'],
            'fgItems'   => $data['fg_items'],
            'truncated' => $data['truncated'],
            'rowLimit'  => $data['row_limit'],
        ]);
    }

    public function exportProductionHppCsv(): ResponseInterface
    {
        try {
            $data = $this->service->getProductionHppReport($this->hppFilters());
        } catch (DomainValidationException $e) {
            return $this->apiError($e->getErrorCode(), $e->getMessage(), $e->getHttpStatus(), $e->getErrors());
        }
        $filters = $this->hppFilters();
        $lines = [];
        foreach ($this->reportMetaLines('Laporan Produksi dan HPP', $filters) as $meta) {
            $lines[] = [$meta];
        }
        $lines[] = [];
        $lines[] = ['No. PRO', 'Batch', 'Dibuat', 'Tipe', 'Kode FG', 'Produk Jadi', 'Target (PCS)', 'Qty Bagus (PCS)', 'Reject (PCS)', 'Selisih Variansi (PCS)', 'Alasan Variansi', 'Bahan Fisik', 'Jasa Utilitas', 'SPBB Lanjutan', 'Pengurang Sisa', 'Total HPP', 'HPP per Qty Bagus'];
        foreach ($data['pro_rows'] as $r) {
            $qtyGood = PpicMasterService::decimal($r['qty_good'] ?? $r['qty_produced'] ?? '0', 4);
            $lines[] = [
                (string) $r['pro_number'],
                (string) ($r['batch_number'] ?? ''),
                self::formatDateTimeWib($r['created_at'] ?? null),
                (string) $r['pro_type'],
                (string) $r['item_code'],
                (string) $r['item_name'],
                PpicMasterService::decimal($r['qty_target'], 4),
                $qtyGood,
                PpicMasterService::decimal($r['qty_reject'] ?? '0', 4),
                bcsub($qtyGood, PpicMasterService::decimal($r['qty_target'], 4), 4),
                (string) ($r['variance_reason'] ?? ''),
                PpicMasterService::decimal($r['total_hpp_material'], 2),
                PpicMasterService::decimal($r['total_hpp_overhead'], 2),
                PpicMasterService::decimal($r['total_hpp_spbb_lanjutan'], 2),
                PpicMasterService::decimal($r['total_hpp_leftover_deduction'], 2),
                PpicMasterService::decimal($r['effective_total_hpp'], 2),
                PpicMasterService::decimal($r['effective_hpp_per_unit'], 2),
            ];
        }

        $kpis = $data['kpis'];
        $lines[] = ['TOTAL', '', '', '', '', '', '', '', '', '', '',
            PpicMasterService::decimal($kpis['total_material'], 2),
            PpicMasterService::decimal($kpis['total_overhead'], 2),
            PpicMasterService::decimal($kpis['total_spbb_lanjutan'], 2),
            PpicMasterService::decimal($kpis['total_leftover_deduction'], 2),
            PpicMasterService::decimal($kpis['total_hpp'], 2),
            PpicMasterService::decimal($kpis['avg_hpp_per_unit'], 2)];
        $content = self::buildCsv($lines);
        $this->recordAudit('EXPORT_CSV', 'Laporan Produksi & HPP CSV (' . count($data['pro_rows']) . ' baris' . self::truncatedNote($data) . ')');

        return $this->downloadResponse($this->reportFilename('Laporan_Produksi_Hpp', $filters, 'csv'), 'text/csv; charset=UTF-8', $content);
    }

    public function exportProductionHppPdf(): ResponseInterface
    {
        try {
            $data = $this->service->getProductionHppReport($this->hppFilters());
        } catch (DomainValidationException $e) {
            return $this->apiError($e->getErrorCode(), $e->getMessage(), $e->getHttpStatus(), $e->getErrors());
        }
        $rows = [];
        foreach ($data['pro_rows'] as $r) {
            $output = bccomp(PpicMasterService::decimal($r['qty_produced'] ?? '0', 4), '0.0000', 4) > 0
                ? $r['qty_produced']
                : $r['qty_target'];
            $qtyGood = PpicMasterService::decimal($r['qty_good'] ?? $output, 4);
            $variance = bcsub($qtyGood, PpicMasterService::decimal($r['qty_target'], 4), 4);
            $rows[] = [
                (string) $r['pro_number'],
                (string) ($r['batch_number'] ?? '-'),
                (string) $r['item_name'],
                self::formatDecimal($r['qty_target'], 0) . ' pcs',
                self::formatDecimal($qtyGood, 0) . ' pcs',
                (bccomp($variance, '0.0000', 4) > 0 ? '+' : '') . self::formatDecimal($variance, 0),
                'Rp ' . self::formatDecimal($r['total_hpp_material'], 0),
                'Rp ' . self::formatDecimal($r['total_hpp_overhead'], 0),
                'Rp ' . self::formatDecimal($r['effective_total_hpp'], 0),
                'Rp ' . self::formatDecimal($r['effective_hpp_per_unit'], 2),
            ];
        }

        $filters = $this->hppFilters();
        $kpis    = $data['kpis'];
        $summary = array_merge($this->reportMetaLines('Laporan Produksi dan HPP', $filters), [
            'Total PRO: ' . $kpis['total_pro'],
            'Total HPP: Rp ' . self::formatDecimal($kpis['total_hpp'], 2),
            'Rata-rata HPP per Qty Bagus: Rp ' . self::formatDecimal($kpis['avg_hpp_per_unit'], 2),
        ]);
        if ($data['truncated']) {
            $summary[] = 'Menampilkan ' . $data['row_limit'] . ' baris pertama, persempit filter untuk data lengkap.';
        }
        $pdf = SimplePdfBuilder::buildTablePdf(
            'Laporan Produksi & Rekap HPP - PT Jatim Food Nusantara',
            'Rekapitulasi berbasis snapshot historis: Bahan Fisik, Jasa Utilitas, SPBB Lanjutan, dan Pengurang Sisa WH-PROD.',
            ['No. PRO', 'Batch', 'Produk Jadi', 'Target', 'Qty Bagus', 'Selisih', 'Bahan Fisik', 'Utilitas', 'Total HPP', 'HPP/Qty Bagus'],
            $rows,
            [11, 14, 16, 7, 8, 7, 9, 8, 10, 10],
            $summary
        );
        $this->recordAudit('EXPORT_PDF', 'Laporan Produksi & HPP PDF (' . count($rows) . ' baris' . self::truncatedNote($data) . ')');

        return $this->downloadResponse($this->reportFilename('Laporan_Produksi_Hpp', $filters, 'pdf'), 'application/pdf', $pdf);
    }

    public function materialUsage(): string|RedirectResponse
    {
        $filters = $this->usageFilters();
        try {
            $data = FinancialVisibility::sanitize($this->materialUsageData($filters));
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('reports/material-usage'))->with('error', $e->getMessage());
        }

        return view('d3/reports/material_usage', $this->viewData('Laporan Pemakaian Bahan & Utilitas', 'rep_mat_usage') + [
            'filters'   => $filters,
            'kpis'      => $data['kpis'],
            'rows'      => $data['rows'],
            'truncated' => $data['truncated'],
            'rowLimit'  => $data['row_limit'],
        ]);
    }

    public function exportMaterialUsageCsv(): ResponseInterface
    {
        try {
            $data = $this->materialUsageData($this->usageFilters());
        } catch (DomainValidationException $e) {
            return $this->apiError($e->getErrorCode(), $e->getMessage(), $e->getHttpStatus(), $e->getErrors());
        }
        $canViewFinancials = FinancialVisibility::canViewCurrent();
        $filters = $this->usageFilters();
        $lines = [];
        foreach ($this->reportMetaLines('Laporan Pemakaian Bahan Baku', $filters) as $meta) {
            $lines[] = [$meta];
        }
        $lines[] = [];
        $lines[] = $canViewFinancials ? ['No. WO', 'Waktu WO', 'No. PRO', 'Batch', 'Tahap', 'Kode Item', 'Nama Item', 'Jenis', 'Satuan', 'Takaran Resep', 'Cadangan Awal', 'Cadangan Terpakai', 'Cadangan Sisa', 'Dari WH-PROD', 'Sisa Akhir', 'Meter Awal', 'Meter Akhir', 'Terpakai', 'Subtotal Biaya'] : ['No. WO', 'Waktu WO', 'No. PRO', 'Batch', 'Tahap', 'Kode Item', 'Nama Item', 'Jenis', 'Satuan', 'Takaran Resep', 'Cadangan Awal', 'Cadangan Terpakai', 'Cadangan Sisa', 'Dari WH-PROD', 'Sisa Akhir', 'Meter Awal', 'Meter Akhir', 'Terpakai'];
        foreach ($data['rows'] as $r) {
            $reserveInitial = PpicMasterService::decimal($r['qty_reserve'] ?? '0', 4);
            $reserveUsed = PpicMasterService::decimal($r['qty_reserve_used'] ?? '0', 4);
            $line = [
                (string) $r['wo_number'],
                self::formatDateTimeWib($r['wo_date'] ?? $r['pro_date'] ?? null),
                (string) $r['pro_number'],
                (string) ($r['batch_number'] ?? ''),
                $r['wo_type'] . ' - ' . $r['level_name'],
                (string) $r['item_code'],
                (string) $r['item_name'],
                self::usageItemTypeLabel((string) $r['item_type_snapshot']),
                (string) $r['unit_code'],
                PpicMasterService::decimal($r['qty_recipe'] ?? $r['qty_required'], 4),
                $reserveInitial,
                $reserveUsed,
                bccomp($reserveInitial, $reserveUsed, 4) > 0 ? bcsub($reserveInitial, $reserveUsed, 4) : '0.0000',
                PpicMasterService::decimal($r['qty_from_wh_prod'], 4),
                PpicMasterService::decimal($r['qty_leftover'], 4),
                $r['meter_start'] !== null ? PpicMasterService::decimal($r['meter_start'], 4) : '',
                $r['meter_end'] !== null ? PpicMasterService::decimal($r['meter_end'], 4) : '',
                PpicMasterService::decimal($r['qty_consumed'], 4),
            ];
            if ($canViewFinancials) { $line[] = PpicMasterService::decimal($r['subtotal_cost'], 2); }
            $lines[] = $line;
        }

        $content = self::buildCsv($lines);
        $this->recordAudit('EXPORT_CSV', 'Laporan Pemakaian Bahan CSV (' . count($data['rows']) . ' baris' . self::truncatedNote($data) . ')');

        return $this->downloadResponse($this->reportFilename('Laporan_Pemakaian_Bahan_Baku', $filters, 'csv'), 'text/csv; charset=UTF-8', $content);
    }

    public function exportMaterialUsagePdf(): ResponseInterface
    {
        try {
            $data = $this->materialUsageData($this->usageFilters());
        } catch (DomainValidationException $e) {
            return $this->apiError($e->getErrorCode(), $e->getMessage(), $e->getHttpStatus(), $e->getErrors());
        }
        $canViewFinancials = FinancialVisibility::canViewCurrent();
        $rows = [];
        foreach ($data['rows'] as $r) {
            $isJasa = ($r['item_type_snapshot'] ?? '') === 'JASA';
            $pdfRow = [
                (string) $r['wo_number'],
                (string) ($r['pro_number'] ?? '-'),
                self::formatDateTimeWib($r['wo_date'] ?? $r['pro_date'] ?? null),
                (string) $r['item_name'],
                self::usageItemTypeLabel((string) $r['item_type_snapshot']),
                self::formatDecimal($r['qty_required'], 2) . ' ' . $r['unit_code'],
                $isJasa && $r['meter_start'] !== null ? self::formatDecimal($r['meter_start'], 2) : '0',
                $isJasa && $r['meter_end'] !== null ? self::formatDecimal($r['meter_end'], 2) : '0',
                ! $isJasa ? self::formatDecimal($r['qty_leftover'], 2) . ' ' . $r['unit_code'] : '0',
                self::formatDecimal($r['qty_consumed'], 2) . ' ' . $r['unit_code'],
            ];
            if ($canViewFinancials) { $pdfRow[] = 'Rp ' . self::formatDecimal($r['subtotal_cost'], 0); }
            $rows[] = $pdfRow;
        }

        $filters = $this->usageFilters();
        $kpis    = $data['kpis'];
        $summary = array_merge($this->reportMetaLines('Laporan Pemakaian Bahan Baku', $filters), $canViewFinancials ? [
            'Total Biaya Bahan Baku: Rp ' . self::formatDecimal($kpis['total_rm_cost'], 2),
            'Total Biaya Perlengkapan QC: Rp ' . self::formatDecimal($kpis['total_qc_cost'] ?? '0', 2),
            'Total Biaya Utilitas: Rp ' . self::formatDecimal($kpis['total_jasa_cost'], 2),
        ] : ['Laporan qty pemakaian bahan, Perlengkapan QC, dan meter utilitas.']);
        if ($data['truncated']) {
            $summary[] = 'Menampilkan ' . $data['row_limit'] . ' baris pertama, persempit filter untuk data lengkap.';
        }
        $pdf = SimplePdfBuilder::buildTablePdf(
            'Laporan Pemakaian Bahan & Utilitas - PT Jatim Food Nusantara',
            $canViewFinancials ? 'Rincian pemakaian bahan fisik (RM) dan meter utilitas (JASA) per Work Order berdasarkan snapshot harga standar.' : 'Rincian qty pemakaian bahan fisik (RM) dan meter utilitas (JASA) per Work Order.',
            $canViewFinancials ? ['No. WO', 'No. PRO', 'Waktu WO', 'Nama Bahan / Utilitas', 'Jenis', 'Resep', 'Meter Awal', 'Meter Akhir', 'Sisa Akhir', 'Terpakai', 'Biaya'] : ['No. WO', 'No. PRO', 'Waktu WO', 'Nama Bahan / Utilitas', 'Jenis', 'Resep', 'Meter Awal', 'Meter Akhir', 'Sisa Akhir', 'Terpakai'],
            $rows,
            $canViewFinancials ? [11, 11, 14, 15, 7, 7, 7, 7, 7, 7, 7] : [12, 12, 15, 17, 8, 8, 8, 8, 7, 8],
            $summary
        );
        $this->recordAudit('EXPORT_PDF', 'Laporan Pemakaian Bahan PDF (' . count($rows) . ' baris' . self::truncatedNote($data) . ')');

        return $this->downloadResponse($this->reportFilename('Laporan_Pemakaian_Bahan_Baku', $filters, 'pdf'), 'application/pdf', $pdf);
    }

    /**
     * Data laporan pemakaian. Baris Perlengkapan QC sudah ada di snapshot
     * WO, filter jenisnya diterapkan di sini agar tampilan dan ekspor
     * memakai data yang sama.
     *
     * @param array<string, string> $filters
     * @return array<string, mixed>
     */
    private function materialUsageData(array $filters): array
    {
        $serviceFilters = $filters;
        $onlyQc = ($filters['item_type'] ?? '') === 'QC_CONSUMABLE';
        if ($onlyQc) {
            $serviceFilters['item_type'] = '';
        }
        $data = $this->service->getMaterialUsageReport($serviceFilters);
        $rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
        if ($onlyQc) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => ($row['item_type_snapshot'] ?? '') === 'QC_CONSUMABLE'));
            $data['rows'] = $rows;
            $data['kpis']['total_rows'] = count($rows);
        }
        if (! isset($data['kpis']['total_qc_cost'])) {
            $totalQcCost = '0.00';
            foreach ($rows as $row) {
                if (($row['item_type_snapshot'] ?? '') === 'QC_CONSUMABLE') {
                    $totalQcCost = bcadd($totalQcCost, PpicMasterService::decimal($row['subtotal_cost'] ?? '0', 2), 2);
                }
            }
            $data['kpis']['total_qc_cost'] = $totalQcCost;
        }

        return $data;
    }

    private static function usageItemTypeLabel(string $itemType): string
    {
        return match ($itemType) {
            'RM' => 'Bahan Baku',
            'JASA' => 'Jasa Utilitas',
            'QC_CONSUMABLE' => 'Perlengkapan QC',
            default => $itemType,
        };
    }

    /**
     * Nama file seperti dokumen perusahaan: jenis laporan, periode filter,
     * lalu tanggal jam menit detik WIB saat dibuat.
     *
     * @param array<string, mixed> $filters
     */
    private function reportFilename(string $jenis, array $filters, string $ext): string
    {
        $from = trim((string) ($filters['date_from'] ?? ''));
        $to = trim((string) ($filters['date_to'] ?? ''));
        $periode = ($from !== '' && $to !== '') ? "_{$from}_sampai_{$to}"
            : ($from !== '' ? "_mulai_{$from}" : ($to !== '' ? "_sampai_{$to}" : '_Semua_Periode'));
        $dibuat = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d_H-i-s');
        return "{$jenis}{$periode}_Dibuat_{$dibuat}_WIB.{$ext}";
    }

    /** @param array<string, mixed> $filters @return list<string> */
    private function reportMetaLines(string $judul, array $filters): array
    {
        $from = trim((string) ($filters['date_from'] ?? ''));
        $to = trim((string) ($filters['date_to'] ?? ''));
        $periode = ($from !== '' || $to !== '')
            ? trim(($from !== '' ? $from : 'awal') . ' sampai ' . ($to !== '' ? $to : 'akhir'))
            : 'Semua periode';
        $filterText = [];
        foreach (['q' => 'Pencarian', 'pro_type' => 'Tipe PRO', 'wo_type' => 'Tahap WO', 'item_type' => 'Jenis item'] as $key => $label) {
            if (trim((string) ($filters[$key] ?? '')) !== '') {
                $filterText[] = $label . ': ' . trim((string) $filters[$key]);
            }
        }
        $dibuat = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('d/m/Y H:i:s') . ' WIB';
        $pembuat = trim((string) (session()->get('full_name') ?? session()->get('username') ?? ''));
        $role = trim((string) (session()->get('role_code') ?? ''));
        return [
            $judul,
            'PT Jatim Food Nusantara',
            'Periode: ' . $periode,
            'Dibuat: ' . $dibuat,
            'Pembuat: ' . ($pembuat !== '' ? $pembuat : '-') . ($role !== '' ? ' (' . $role . ')' : ''),
            'Filter: ' . ($filterText !== [] ? implode(', ', $filterText) : 'tanpa filter tambahan'),
        ];
    }

    /** @param array<string, mixed> $data */
    private static function truncatedNote(array $data): string
    {
        return ! empty($data['truncated']) ? ', terpotong pada batas ' . (int) $data['row_limit'] . ' baris' : '';
    }

    /**
     * Format desimal Indonesia (ribuan titik, desimal koma) murni string
     * bcmath dengan pembulatan setengah menjauhi nol, tanpa float.
     */
    private static function formatDecimal(mixed $value, int $scale): string
    {
        $normalized = str_replace(',', '.', trim((string) ($value ?? '0')));
        if (! is_numeric($normalized)) {
            $normalized = '0';
        }
        $half    = '0.' . str_repeat('0', $scale) . '5';
        $rounded = bccomp($normalized, '0', 10) < 0
            ? bcsub($normalized, $half, $scale)
            : bcadd($normalized, $half, $scale);

        $negative = str_starts_with($rounded, '-');
        $digits   = $negative ? substr($rounded, 1) : $rounded;
        [$intPart, $fracPart] = array_pad(explode('.', $digits, 2), 2, '');
        $grouped = '';
        while (strlen($intPart) > 3) {
            $grouped = '.' . substr($intPart, -3) . $grouped;
            $intPart = substr($intPart, 0, -3);
        }
        $grouped = $intPart . $grouped;

        return ($negative ? '-' : '') . $grouped . ($scale > 0 ? ',' . str_pad($fracPart, $scale, '0') : '');
    }

    /** Tanggal dan jam tampil dalam WIB sampai detik. */
    private static function formatDateTimeWib(mixed $value): string
    {
        return \App\Modules\D3\Support\D3Presenter::dateTimeSeconds(is_string($value) ? $value : null);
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

    /**
     * Sel teks yang diawali karakter formula spreadsheet (=, +, -, @, tab,
     * carriage return, termasuk sesudah spasi) diberi awalan apostrof agar
     * tidak dieksekusi sebagai formula saat dibuka di Excel/Sheets. Nilai
     * numerik murni, termasuk negatif, dibiarkan apa adanya.
     */
    private function hasPermission(string ...$codes): bool
    {
        return array_intersect($codes, session()->get('permissions') ?? []) !== [];
    }

    private static function csvCell(string $value): string
    {
        if (is_numeric(trim($value))) {
            return $value;
        }
        $stripped = ltrim($value, " \t\r\n");
        if ($stripped !== '' && in_array($stripped[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }

    /** @param list<list<string>> $lines */
    private static function buildCsv(array $lines): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($handle, array_map(static fn (string $cell): string => self::csvCell($cell), $line), ';');
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return (string) $content;
    }

    private function downloadResponse(string $filename, string $contentType, string $content): ResponseInterface
    {
        return $this->response->setHeader('Content-Type', $contentType)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($content);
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
            'canExportHpp' => $this->hasPermission('d3.ppic.manage', 'd1.so.approve', 'd1.report.laba_rugi'),
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'canExportMaterial' => $this->hasPermission('d3.ppic.manage', 'd3.production.manage'),
            'canViewPro' => $this->hasPermission('d3.ppic.manage', 'd3.production.manage'),
            'breadcrumbs' => [
                ['label' => 'Laporan', 'url' => $dashUrl],
                ['label' => $title, 'url' => null],
            ],
        ];
    }
}
