<?php

declare(strict_types=1);

namespace App\Libraries;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Helper terpusat untuk menghasilkan berkas Excel (.xlsx) menggunakan PhpSpreadsheet.
 */
class ExcelExportService
{
    public const MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * Proteksi Excel Formula Injection:
     * awali dengan tanda kutip tunggal (') jika nilai teks dimulai karakter =, @, tab, atau \r,
     * atau karakter +/- yang diikuti ekspresi/angka (nilai tunggal '-' atau '+' dibiarkan bersih).
     */
    public static function sanitizeCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        $first = $str[0];
        if (in_array($first, ['=', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }

        if (($first === '-' || $first === '+') && strlen($str) > 1) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Sanitasi judul worksheet agar valid di Excel (maksimal 31 karakter, tanpa karakter terlarang).
     */
    public static function sanitizeSheetTitle(string $title): string
    {
        $cleaned = preg_replace('/[\\\\\/\?\*\:\[\]]/', ' ', $title) ?? 'Laporan';
        $trimmed = trim($cleaned);

        return mb_substr($trimmed !== '' ? $trimmed : 'Laporan', 0, 31);
    }

    /**
     * Menghasilkan binary string workbook .xlsx dengan formatting rapi & proteksi tipe data.
     *
     * @param string              $sheetTitle  Judul/nama sheet (maks. 31 karakter setelah sanitasi)
     * @param list<string>        $headers     Daftar header kolom
     * @param list<list<mixed>>   $rows        Baris data tabel
     * @param list<int>           $numericCols Indeks kolom 0-based yang ditulis sebagai angka (TYPE_NUMERIC)
     */
    public function generate(
        string $sheetTitle,
        array $headers,
        array $rows,
        array $numericCols = []
    ): string {
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::sanitizeSheetTitle($sheetTitle));

        $numericColMap = array_flip($numericCols);
        $maxCols       = max(1, count($headers));

        // 1. Baris header (Row 1) selalu ditulis eksplisit sebagai teks
        foreach (array_values($headers) as $cIdx => $header) {
            $cellCoord = Coordinate::stringFromColumnIndex($cIdx + 1) . '1';
            $sheet->setCellValueExplicit($cellCoord, self::sanitizeCell($header), DataType::TYPE_STRING);
        }

        // 2. Baris data (Row 2..N)
        foreach (array_values($rows) as $rIdx => $row) {
            $rowNum = $rIdx + 2;
            $values = array_values($row);
            if (count($values) > $maxCols) {
                $maxCols = count($values);
            }

            foreach ($values as $cIdx => $val) {
                $cellCoord = Coordinate::stringFromColumnIndex($cIdx + 1) . $rowNum;

                if (isset($numericColMap[$cIdx])) {
                    $raw = trim((string) ($val ?? ''));
                    if ($raw !== '' && is_numeric($raw)) {
                        if (preg_match('/^-?\d+$/', $raw) === 1) {
                            $sheet->setCellValueExplicit($cellCoord, (int) $raw, DataType::TYPE_NUMERIC);
                            $sheet->getStyle($cellCoord)->getNumberFormat()->setFormatCode('#,##0');
                        } else {
                            $floatVal = (float) $raw;
                            $sheet->setCellValueExplicit($cellCoord, $floatVal, DataType::TYPE_NUMERIC);
                            $numFormat = abs($floatVal - round($floatVal, 2)) < 0.00001
                                ? '#,##0.00'
                                : '#,##0.0000';
                            $sheet->getStyle($cellCoord)->getNumberFormat()->setFormatCode($numFormat);
                        }
                        $sheet->getStyle($cellCoord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        continue;
                    }
                }

                // Kolom teks (no dokumen, batch, kode lokasi, dll.) selalu eksplisit TYPE_STRING
                $sheet->setCellValueExplicit($cellCoord, self::sanitizeCell($val), DataType::TYPE_STRING);
            }
        }

        $lastCol = Coordinate::stringFromColumnIndex($maxCols);
        $lastRow = max(1, 1 + count($rows));

        // 3. Styling header: bold, warna latar lembut, border tipis, tinggi baris 22
        $headerRange = 'A1:' . $lastCol . '1';
        $sheet->getStyle($headerRange)->applyFromArray([
            'font' => [
                'bold'  => true,
                'color' => ['rgb' => '111827'],
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E5E7EB'],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'CBD5E1'],
                ],
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(22);

        // 4. Styling body: border tipis seluruh sel tabel & vertical center
        if ($lastRow > 1) {
            $bodyRange = 'A2:' . $lastCol . $lastRow;
            $sheet->getStyle($bodyRange)->applyFromArray([
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color'       => ['rgb' => 'D1D5DB'],
                    ],
                ],
            ]);
        }

        // 5. Freeze pane pada baris header
        $sheet->freezePane('A2');

        // 6. Auto-size lebar seluruh kolom
        for ($col = 1; $col <= $maxCols; $col++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
        }

        // 7. Tulis ke memory stream agar bersih tanpa stray output/whitespace
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            $spreadsheet->disconnectWorksheets();
            throw new \RuntimeException('Failed to open memory stream for Excel (.xlsx) generation.');
        }

        try {
            $writer = new Xlsx($spreadsheet);
            $writer->save($stream);
            rewind($stream);
            $content = stream_get_contents($stream);

            return $content === false ? '' : $content;
        } finally {
            fclose($stream);
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * Menghasilkan binary string workbook .xlsx dari array baris laporan fleksibel
     * (mendukung baris metadata di bagian atas sebelum header tabel serta baris TOTAL).
     *
     * @param list<list<mixed>> $lines         Seluruh baris laporan (metadata opsional + header + data + total)
     * @param string            $sheetTitle    Judul worksheet
     * @param list<int>         $stringCols    Indeks kolom 0-based yang wajib ditulis eksplisit sebagai TYPE_STRING
     * @param array<int, int>   $decimalScales Peta indeks kolom 0-based => jumlah desimal tampilan (0, 2, atau 4)
     */
    public function buildLines(
        array $lines,
        string $sheetTitle = 'Laporan',
        array $stringCols = [],
        array $decimalScales = []
    ): string {
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::sanitizeSheetTitle($sheetTitle));

        $stringColMap   = array_flip($stringCols);
        $headerRowIndex = 0;
        $maxCols        = 1;

        foreach (array_values($lines) as $i => $row) {
            $rowNum   = $i + 1;
            $values   = array_values($row);
            $colCount = count($values);
            if ($colCount > $maxCols) {
                $maxCols = $colCount;
            }
            if ($headerRowIndex === 0 && $colCount >= 3) {
                $headerRowIndex = $rowNum;
            }

            foreach ($values as $cIdx => $val) {
                $cellCoord = Coordinate::stringFromColumnIndex($cIdx + 1) . $rowNum;
                $raw       = $val === null ? '' : (string) $val;

                $isMetaOrHeader = $headerRowIndex > 0 ? $rowNum <= $headerRowIndex : $rowNum === 1;
                $forceString    = isset($stringColMap[$cIdx]) || $isMetaOrHeader;

                if (! $forceString && $raw !== '' && is_numeric($raw) && ! preg_match('/^0\d+/', $raw)) {
                    $floatVal = (float) $raw;
                    $sheet->setCellValueExplicit($cellCoord, $floatVal, DataType::TYPE_NUMERIC);
                    $sheet->getStyle($cellCoord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                    if (isset($decimalScales[$cIdx])) {
                        $scale = $decimalScales[$cIdx];
                        if ($scale === 0) {
                            $numFormat = '#,##0';
                        } elseif ($scale === 2) {
                            $numFormat = '#,##0.00';
                        } else {
                            $numFormat = abs($floatVal - round($floatVal, 2)) < 0.00001
                                ? '#,##0.00'
                                : '#,##0.0000';
                        }
                        $sheet->getStyle($cellCoord)->getNumberFormat()->setFormatCode($numFormat);
                    }
                    continue;
                }

                // Formula-injection neutralization (termasuk bila ada spasi awal sebelum =, +, -, @, \t, \r)
                $safeText = $raw;
                if ($safeText !== '') {
                    $stripped = ltrim($safeText, " \t\r\n");
                    if (
                        in_array($safeText[0], ['=', '+', '-', '@', "\t", "\r"], true)
                        || ($stripped !== '' && in_array($stripped[0], ['=', '+', '-', '@', "\t", "\r"], true))
                    ) {
                        $safeText = "'" . $safeText;
                    }
                }
                $sheet->setCellValueExplicit($cellCoord, $safeText, DataType::TYPE_STRING);
            }
        }

        $lastCol = Coordinate::stringFromColumnIndex(max(1, $maxCols));
        $lastRow = max(1, count($lines));

        if ($headerRowIndex > 0) {
            $headerRange = 'A' . $headerRowIndex . ':' . $lastCol . $headerRowIndex;
            $sheet->getStyle($headerRange)->applyFromArray([
                'font' => [
                    'bold'  => true,
                    'color' => ['rgb' => '111827'],
                ],
                'fill' => [
                    'fillType'   => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E5E7EB'],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color'       => ['rgb' => 'CBD5E1'],
                    ],
                ],
            ]);
            $sheet->getRowDimension($headerRowIndex)->setRowHeight(22);

            if ($lastRow > $headerRowIndex) {
                $bodyRange = 'A' . ($headerRowIndex + 1) . ':' . $lastCol . $lastRow;
                $sheet->getStyle($bodyRange)->applyFromArray([
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color'       => ['rgb' => 'D1D5DB'],
                        ],
                    ],
                ]);

                // Tebalkan baris TOTAL di bagian bawah tabel bila ada
                $lastLineFirstCell = strtoupper(trim((string) ($lines[$lastRow - 1][0] ?? '')));
                if ($lastLineFirstCell === 'TOTAL') {
                    $totalRange = 'A' . $lastRow . ':' . $lastCol . $lastRow;
                    $sheet->getStyle($totalRange)->applyFromArray([
                        'font' => [
                            'bold'  => true,
                            'color' => ['rgb' => '111827'],
                        ],
                        'fill' => [
                            'fillType'   => Fill::FILL_SOLID,
                            'startColor' => ['rgb' => 'F3F4F6'],
                        ],
                    ]);
                }
            }

            $sheet->freezePane('A' . ($headerRowIndex + 1));
        }

        for ($col = 1; $col <= $maxCols; $col++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
        }

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            $spreadsheet->disconnectWorksheets();
            throw new \RuntimeException('Failed to open memory stream for Excel (.xlsx) generation.');
        }

        try {
            $writer = new Xlsx($spreadsheet);
            $writer->save($stream);
            rewind($stream);
            $content = stream_get_contents($stream);

            return $content === false ? '' : $content;
        } finally {
            fclose($stream);
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * Wrapper helper yang mengembalikan payload lengkap siap dikirim sebagai HTTP download .xlsx.
     *
     * @param string              $sheetTitle
     * @param list<string>        $headers
     * @param list<list<mixed>>   $rows
     * @param string              $filename
     * @param list<int>           $numericCols
     *
     * @return array{filename: string, mime_type: string, content: string}
     */
    public function exportXlsx(
        string $sheetTitle,
        array $headers,
        array $rows,
        string $filename,
        array $numericCols = []
    ): array {
        $safeFilename = trim($filename);
        if ($safeFilename === '') {
            $safeFilename = 'export.xlsx';
        } elseif (! str_ends_with(strtolower($safeFilename), '.xlsx')) {
            $safeFilename .= '.xlsx';
        }

        return [
            'filename'  => $safeFilename,
            'mime_type' => self::MIME_XLSX,
            'content'   => $this->generate($sheetTitle, $headers, $rows, $numericCols),
        ];
    }
}
