<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Api\V1;

use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Controllers\BaseController;
use App\Libraries\AppClock;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\DocumentSequenceService;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * API-03: POST /api/v1/system/document-sequences/next
 */
class DocumentSequenceApiController extends BaseController
{
    public function __construct(
        private readonly DocumentSequenceServiceInterface $sequenceService = new DocumentSequenceService()
    ) {}

    public function next(): ResponseInterface
    {
        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            $payload = $this->request->getPost();
        }

        $docType  = (string) ($payload['doc_type'] ?? '');
        $periodYm = isset($payload['period_ym']) && $payload['period_ym'] !== '' ? (string) $payload['period_ym'] : null;
        $suffix   = isset($payload['suffix']) && $payload['suffix'] !== '' ? (string) $payload['suffix'] : null;

        try {
            $result = $this->sequenceService->generateNext($docType, $periodYm, $suffix);

            return $this->response->setStatusCode(200)->setJSON([
                'status'  => 'success',
                'message' => 'Operasi berhasil diproses.',
                'data'    => $result,
                'meta'    => [
                    'timestamp' => AppClock::isoNowWib(),
                    'domain'    => 'SYS',
                ],
            ]);
        } catch (DomainValidationException $e) {
            return $this->response->setStatusCode($e->getStatusCode())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'errors'     => $e->getErrors(),
            ]);
        } catch (Throwable $e) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'VAL-004',
                'message'    => 'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                'errors'     => [],
            ]);
        }
    }
}
