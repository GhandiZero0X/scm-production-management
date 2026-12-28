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
                ->setBody(lang('Admin.verify.err_403'));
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
            'title'          => lang('Admin.verify.page_title'),
            'pageTitle'      => lang('Admin.verify.title'),
            'domainCode'     => 'D1',
            'activeMenu'     => 'verify_documents',
            'breadcrumbs'    => [
                ['label' => lang('Admin.verify.bc_reports_audit')],
                ['label' => lang('Admin.verify.title')],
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
            $uploadError = lang('Admin.verify.err_invalid_file');
        } elseif ($file->getSize() > DocumentVerificationService::MAX_UPLOAD_BYTES) {
            $uploadError = lang('Admin.verify.err_max_size');
        } else {
            $ext  = strtolower((string) $file->getClientExtension());
            $mime = strtolower((string) $file->getMimeType());
            $isPdf = $ext === 'pdf' && in_array($mime, ['application/pdf', 'application/x-pdf'], true);

            if (! $isPdf) {
                $uploadError = lang('Admin.verify.err_format_pdf');
            } else {
                // Jangan simpan file upload — langsung hitung hash SHA-256 dari temp file
                $verifyResult = $this->service->verifyByUploadedFile($file->getTempName());
            }
        }

        return view('verify/manage', [
            'title'          => lang('Admin.verify.page_title'),
            'pageTitle'      => lang('Admin.verify.title'),
            'domainCode'     => 'D1',
            'activeMenu'     => 'verify_documents',
            'breadcrumbs'    => [
                ['label' => lang('Admin.verify.bc_reports_audit')],
                ['label' => lang('Admin.verify.title')],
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
                ->with('error', lang('Admin.verify.err_pdf_missing'));
        }

        return D1PdfExportService::streamInlinePdfBytes(
            $this->response,
            $official['bytes'],
            $official['filename']
        );
    }
}
