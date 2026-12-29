<?php

declare(strict_types=1);

namespace App\Modules\D2\Traits;

use App\Modules\D1\Exceptions\DomainValidationException as D1DomainValidationException;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Standard JSON envelope formatter per Kontrak_API_v3.docx Tabel C.2 (NFR-REL-01).
 */
trait ApiResponseTrait
{
    /**
     * @param array<string, mixed> $extraMeta
     */
    protected function apiSuccess(
        mixed $data,
        string $message = 'Operasi berhasil diproses.',
        int $statusCode = 200,
        string $domain = 'D2',
        array $extraMeta = []
    ): ResponseInterface {
        $timestamp = \App\Libraries\AppClock::isoNowWib();

        $payload = [
            'status'  => 'success',
            'message' => $message,
            'data'    => $data,
            'meta'    => array_merge([
                'timestamp' => $timestamp,
                'domain'    => $domain,
            ], $extraMeta),
        ];

        return $this->resolveJsonResponse($statusCode, $payload);
    }

    /**
     * @param array<string, mixed> $extraMeta
     */
    protected function apiCreated(
        mixed $data,
        string $message = 'Operasi berhasil diproses.',
        string $domain = 'D2',
        array $extraMeta = []
    ): ResponseInterface {
        return $this->apiSuccess($data, $message, 201, $domain, $extraMeta);
    }

    /**
     * @param array<string, list<string>|string> $errors
     */
    protected function apiError(
        string $errorCode,
        string $message,
        int $statusCode = 422,
        array $errors = []
    ): ResponseInterface {
        $payload = [
            'status'     => 'error',
            'error_code' => $errorCode,
            'message'    => $message,
            'errors'     => $errors === [] ? (object) [] : $errors,
        ];

        return $this->resolveJsonResponse($statusCode, $payload);
    }

    protected function apiFromException(Throwable $e): ResponseInterface
    {
        if ($e instanceof DomainValidationException || $e instanceof D1DomainValidationException) {
            return $this->apiError(
                $e->getErrorCode(),
                $e->getMessage(),
                $e->getHttpStatus(),
                $e->getErrors()
            );
        }

        if (function_exists('log_message')) {
            log_message('error', '[{class}] {message}', [
                'class'   => $e::class,
                'message' => $e->getMessage(),
            ]);
        }

        return $this->apiError(
            'VAL-004',
            D2ValidationHelper::msg('tx_failed', [], 'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.'),
            500,
            []
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function resolveJsonResponse(int $statusCode, array $payload): ResponseInterface
    {
        $response = property_exists($this, 'response') && $this->response instanceof ResponseInterface
            ? $this->response
            : Services::response();

        return $response
            ->setStatusCode($statusCode)
            ->setContentType('application/json', 'utf-8')
            ->setJSON($payload);
    }
}
