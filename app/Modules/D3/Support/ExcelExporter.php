<?php

declare(strict_types=1);

namespace App\Modules\D3\Support;

use App\Libraries\ExcelExportService;

/**
 * Facade tipis Domain D3 yang mendelegasikan pembuatan berkas Excel (.xlsx)
 * ke helper terpusat App\Libraries\ExcelExportService agar seragam lintas domain.
 */
class ExcelExporter
{
    public const MIME_XLSX = ExcelExportService::MIME_XLSX;

    /**
     * Build a styled .xlsx workbook binary from report rows.
     *
     * @param list<list<mixed>> $lines
     * @param list<int>         $stringCols
     * @param array<int, int>   $decimalScales
     */
    public static function build(
        array $lines,
        string $sheetTitle = 'Laporan',
        array $stringCols = [],
        array $decimalScales = []
    ): string {
        return (new ExcelExportService())->buildLines($lines, $sheetTitle, $stringCols, $decimalScales);
    }
}
