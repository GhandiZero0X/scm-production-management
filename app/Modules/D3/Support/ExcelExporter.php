<?php

declare(strict_types=1);

namespace App\Modules\D3\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExcelExporter
{
    public const MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * Build a styled .xlsx workbook binary from rows.
     *
     * @param list<list<mixed>> $lines
     */
    public static function build(array $lines, string $sheetTitle = 'Laporan'): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $cleanTitle = preg_replace('/[\\\\\/\?\*\:\[\]]/', ' ', $sheetTitle) ?? 'Laporan';
        $sheet->setTitle(mb_substr(trim($cleanTitle) !== '' ? trim($cleanTitle) : 'Laporan', 0, 31));

        $headerRowIndex = 0;
        $maxCols = 1;
        foreach ($lines as $i => $row) {
            $rowNum = $i + 1;
            $colCount = count($row);
            if ($colCount > $maxCols) {
                $maxCols = $colCount;
            }
            if ($headerRowIndex === 0 && $colCount >= 3) {
                $headerRowIndex = $rowNum;
            }
            foreach (array_values($row) as $cIdx => $val) {
                $cellCoord = Coordinate::stringFromColumnIndex($cIdx + 1) . $rowNum;
                $raw = $val === null ? '' : (string) $val;
                if ($raw !== '' && is_numeric($raw) && ! preg_match('/^0\d+/', $raw)) {
                    $sheet->setCellValueExplicit($cellCoord, (float) $raw, DataType::TYPE_NUMERIC);
                    if ($rowNum > $headerRowIndex) {
                        $sheet->getStyle($cellCoord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    }
                } else {
                    $stripped = ltrim($raw, " \t\r\n");
                    if ($stripped !== '' && in_array($stripped[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                        $raw = "'" . $raw;
                    }
                    $sheet->setCellValueExplicit($cellCoord, $raw, DataType::TYPE_STRING);
                }
            }
        }

        $lastCol = Coordinate::stringFromColumnIndex(max(1, $maxCols));
        $lastRow = max(1, count($lines));

        if ($headerRowIndex > 0) {
            $headerRange = 'A' . $headerRowIndex . ':' . $lastCol . $headerRowIndex;
            $sheet->getStyle($headerRange)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '111827']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E5E7EB']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D1D5DB']]],
            ]);
            $sheet->getRowDimension($headerRowIndex)->setRowHeight(22);

            if ($lastRow > $headerRowIndex) {
                $bodyRange = 'A' . ($headerRowIndex + 1) . ':' . $lastCol . $lastRow;
                $sheet->getStyle($bodyRange)->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E5E7EB']]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
            }

            $sheet->freezePane('A' . ($headerRowIndex + 1));
        }

        for ($col = 1; $col <= $maxCols; $col++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
        }

        $stream = fopen('php://temp', 'r+');
        $writer = new Xlsx($spreadsheet);
        $writer->save($stream);
        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);
        $spreadsheet->disconnectWorksheets();

        return $content;
    }
}
