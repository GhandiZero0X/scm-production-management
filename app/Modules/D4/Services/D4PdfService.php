<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use CodeIgniter\HTTP\ResponseInterface;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Helper bersama Domain D4 (QC & Logistics) untuk merender HTML menjadi dokumen PDF via Dompdf.
 */
final class D4PdfService
{
    public static function renderHtml(string $html, string $paper = 'A4', string $orientation = 'portrait'): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($paper, $orientation);
        $dompdf->render();

        return $dompdf->output();
    }

    public static function responseInline(
        ResponseInterface $response,
        string $html,
        string $filename,
        string $paper = 'A4',
        string $orientation = 'portrait'
    ): ResponseInterface {
        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?? 'dokumen.pdf';
        if (! str_ends_with(strtolower($safeFilename), '.pdf')) {
            $safeFilename .= '.pdf';
        }

        $pdf = self::renderHtml($html, $paper, $orientation);

        return $response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $safeFilename . '"')
            ->setHeader('Cache-Control', 'private, max-age=0, must-revalidate')
            ->setBody($pdf);
    }

    public static function logoDataUri(): string
    {
        $logoPath = FCPATH . 'assets/img/logo-snack-kentang.png';
        if (! is_file($logoPath)) {
            return '';
        }

        $raw = @file_get_contents($logoPath);
        if ($raw === false || $raw === '') {
            return '';
        }

        return 'data:image/png;base64,' . base64_encode($raw);
    }
}
