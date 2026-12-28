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

        $canvas = $dompdf->getCanvas();
        $font   = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $w      = $canvas->get_width();
        $h      = $canvas->get_height();
        $y      = $h - 22;
        $color  = [0.39, 0.45, 0.55];

        $canvas->line(28, $y - 5, $w - 28, $y - 5, [0.80, 0.84, 0.88], 0.5);
        $canvas->page_text(28, $y, 'PT Jatim Food Nusantara — Sistem SCM & Production', $font, 7.2, $color);
        $canvas->page_text($w - 110, $y, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.2, $color);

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

        return self::responseInlineBytes($response, self::renderHtml($html, $paper, $orientation), $filename);
    }

    public static function responseInlineBytes(
        ResponseInterface $response,
        string $pdfBytes,
        string $filename
    ): ResponseInterface {
        $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?? 'dokumen.pdf';
        if (! str_ends_with(strtolower($safeFilename), '.pdf')) {
            $safeFilename .= '.pdf';
        }

        return $response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $safeFilename . '"')
            ->setHeader('Cache-Control', 'private, max-age=0, must-revalidate')
            ->setBody($pdfBytes);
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

    /**
     * Ambil tanda tangan QR Production untuk dokumen QC (IR/QCI/IRR).
     * Identitas QR memakai dokumen asli (entityType, entityId, docNumber, status) dengan role PRODUCTION,
     * sementara nama/user penanda tangan diambil dari Production Staff (SPBB terkait).
     *
     * @return array{html: string, name: string}|null
     */
    public static function resolveProductionSignature(
        string $entityType,
        int $entityId,
        string $docNumber = '',
        string $status = '',
        int $sizePx = 60
    ): ?array {
        if ($entityId <= 0) {
            return null;
        }
        try {
            $db = \Config\Database::connect();
            $signer = \App\Services\DocumentQrSignatureService::findLinkedProductionSigner($db, $entityType, $entityId);
            if ($signer === null) {
                return null;
            }

            $qrHtml = \App\Services\DocumentQrSignatureService::renderPdfSignatureHtml(
                $entityType,
                $entityId,
                'PRODUCTION',
                $signer['signer_user_id'],
                $signer['signed_at'],
                $docNumber,
                $status,
                $sizePx
            );

            return [
                'html' => $qrHtml,
                'name' => $signer['signer_name'],
            ];
        } catch (\Throwable) {
            return null;
        }
    }
}
