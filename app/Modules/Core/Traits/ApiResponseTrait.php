<?php

declare(strict_types=1);

namespace Modules\Core\Traits;

use App\Libraries\AppClock;
use App\Modules\D2\Exceptions\DomainValidationException as D2DomainValidationException;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Core\Exceptions\DomainException;
use Modules\Core\Exceptions\DomainValidationException;

/**
 * @property ResponseInterface $response
 */
trait ApiResponseTrait
{
    protected function jsonSuccess(mixed $data = null, string $message = 'Operasi berhasil diproses.', int $statusCode = 200, string $domain = 'SYS'): ResponseInterface
    {
        return $this->response
            ->setStatusCode($statusCode)
            ->setJSON([
                'status'  => 'success',
                'message' => $message,
                'data'    => $data,
                'meta'    => [
                    'timestamp' => AppClock::isoNowWib(),
                    'domain'    => $domain,
                ],
            ]);
    }

    protected function jsonError(string $message, string $errorCode = 'VAL-004', int $statusCode = 422, array $errors = []): ResponseInterface
    {
        return $this->response
            ->setStatusCode($statusCode)
            ->setJSON([
                'status'     => 'error',
                'error_code' => $errorCode,
                'message'    => $message,
                'errors'     => $errors === [] ? (object) [] : $errors,
            ]);
    }

    protected function handleApiException(\Throwable $e): ResponseInterface
    {
        if ($e instanceof DomainValidationException || $e instanceof D2DomainValidationException) {
            return $this->jsonError(
                $e->getMessage(),
                $e->getErrorCode(),
                $e->getHttpStatus(),
                $e->getErrors()
            );
        }

        if ($e instanceof DomainException) {
            return $this->jsonError(
                $e->getMessage(),
                $e->errorCode,
                $e->httpStatus,
                []
            );
        }

        return $this->jsonError(
            'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
            'VAL-004',
            500,
            []
        );
    }
}
