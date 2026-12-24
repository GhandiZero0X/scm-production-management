<?php

declare(strict_types=1);

namespace Modules\Core\Controllers;

use App\Controllers\BaseController;
use App\Modules\D1\Services\D1PdfExportService;
use App\Services\DocumentVerificationService;

/**
 * Halaman "Verifikasi Dokumen" internal khusus Direksi/Manajemen dan Manager Sales.
 * - Upload PDF (maks 5 MB, tidak disimpan ke disk) -> cek SHA-256 terhadap arsip resmi DB.
 * - Pencarian nomor dokumen -> tampilkan data asli & tautan buka PDF resmi pembanding.
 */
class DocumentVerificationPageController extends BaseController
{
    private DocumentVerificationService $service;

    public function __construct(?DocumentVerificationService $service = null)
    {
        $this->service = $service ?? new DocumentVerificationService();
    }

    private function guardRole()
    {
        $roleCode = strtolower(trim((string) (session()->get('role_code') ?? '')));
        if (! DocumentVerificationService::isAuthorizedRole($roleCode)) {
            return $this->response
                ->setStatusCode(403)
                ->setBody('403 Forbidden: Halaman Verifikasi Dokumen hanya dapat diakses oleh Manager Sales dan Direksi/Manajemen.');
        }

        return null;
    }

    public function index()
    {
        if (($deny = $this->guardRole()) !== null) {
            return $deny;
        }

        $docQuery     = trim((string) ($this->request->getGet('doc') ?? ''));
        $searchResult = null;
        $searchNotFound = false;

        if ($docQuery !== '') {
            $searchResult = $this->service->searchByDocumentNumber($docQuery);
            if ($searchResult === null) {
                $searchNotFound = true;
            }
        }

        return view('verify/manage', [
            'title'          => 'Verifikasi Dokumen — PT Jatim Food Nusantara',
            'pageTitle'      => 'Verifikasi Dokumen',
            'domainCode'     => 'D1',
            'activeMenu'     => 'verify_documents',
            'breadcrumbs'    => [
                ['label' => 'Laporan & Audit'],
                ['label' => 'Verifikasi Dokumen'],
            ],
            'docQuery'       => $docQuery,
            'searchResult'   => $searchResult,
            'searchNotFound' => $searchNotFound,
            'verifyResult'   => null,
            'uploadError'    => null,
        ]);
    }

    public function checkUpload()
    {
        if (($deny = $this->guardRole()) !== null) {
            return $deny;
        }

        $file        = $this->request->getFile('pdf_file');
        $uploadError = null;
        $verifyResult = null;

        if ($file === null || ! $file->isValid()) {
            $uploadError = 'Silakan pilih file PDF yang valid untuk diverifikasi.';
        } elseif ($file->getSize() > DocumentVerificationService::MAX_UPLOAD_BYTES) {
            $uploadError = 'Ukuran file melebihi batas maksimal 5 MB.';
        } else {
            $ext  = strtolower((string) $file->getClientExtension());
            $mime = strtolower((string) $file->getMimeType());
            $isPdf = $ext === 'pdf' && in_array($mime, ['application/pdf', 'application/x-pdf'], true);

            if (! $isPdf) {
                $uploadError = 'Format file wajib PDF (.pdf).';
            } else {
                // Jangan simpan file upload — langsung hitung hash SHA-256 dari temp file
                $verifyResult = $this->service->verifyByUploadedFile($file->getTempName());
            }
        }

        return view('verify/manage', [
            'title'          => 'Verifikasi Dokumen — PT Jatim Food Nusantara',
            'pageTitle'      => 'Verifikasi Dokumen',
            'domainCode'     => 'D1',
            'activeMenu'     => 'verify_documents',
            'breadcrumbs'    => [
                ['label' => 'Laporan & Audit'],
                ['label' => 'Verifikasi Dokumen'],
            ],
            'docQuery'       => '',
            'searchResult'   => null,
            'searchNotFound' => false,
            'verifyResult'   => $verifyResult,
            'uploadError'    => $uploadError,
        ]);
    }

    public function officialPdf(string $entityType, int $entityId)
    {
        if (($deny = $this->guardRole()) !== null) {
            return $deny;
        }

        $official = $this->service->getOfficialPdfForPreview($entityType, $entityId);
        if ($official === null) {
            return redirect()->to(site_url('verify-documents'))
                ->with('error', 'PDF resmi untuk dokumen tersebut belum diterbitkan atau file arsip tidak ditemukan.');
        }

        return D1PdfExportService::streamInlinePdfBytes(
            $this->response,
            $official['bytes'],
            $official['filename']
        );
    }
}
