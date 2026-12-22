<?php

declare(strict_types=1);

namespace Modules\Core\Controllers;

use App\Controllers\BaseController;
use App\Services\DocumentQrSignatureService;

/**
 * Endpoint verifikasi publik tanda tangan QR pada dokumen PDF (D1, D2, D4).
 * Tidak memerlukan login agar dapat langsung dibuka saat QR di-scan dari HP.
 */
class DocumentVerifyController extends BaseController
{
    public function verify(string $entityType, int $entityId, string $signRole)
    {
        $sig    = (string) ($this->request->getGet('sig') ?? '');
        $result = DocumentQrSignatureService::verify($entityType, $entityId, $signRole, $sig);

        return view('verify/document', [
            'result' => $result,
        ]);
    }
}
