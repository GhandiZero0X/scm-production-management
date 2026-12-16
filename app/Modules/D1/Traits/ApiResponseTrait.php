<?php

declare(strict_types=1);

namespace App\Modules\D1\Traits;

use App\Modules\D1\Exceptions\DomainValidationException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * @property ResponseInterface $response
 */
trait ApiResponseTrait
{
    protected function apiSuccess(mixed $data, string $message = 'Operasi berhasil diproses.', int $status = 200): ResponseInterface
    {
        return $this->response
            ->setStatusCode($status)
            ->setJSON([
                'status'  => 'success',
                'message' => $message,
                'data'    => $data,
                'meta'    => [
                    'timestamp' => date('c'),
                    'domain'    => 'D1',
                ],
            ]);
    }

    protected function apiError(\Throwable $e): ResponseInterface
    {
        if ($e instanceof DomainValidationException) {
            return $this->response
                ->setStatusCode($e->getHttpStatus())
                ->setJSON([
                    'status'     => 'error',
                    'error_code' => $e->getErrorCode(),
                    'message'    => $e->getMessage(),
                    'errors'     => $e->getErrors(),
                ]);
        }

        return $this->response
            ->setStatusCode(500)
            ->setJSON([
                'status'     => 'error',
                'error_code' => 'VAL-004',
                'message'    => 'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                'errors'     => [],
            ]);
    }
}
