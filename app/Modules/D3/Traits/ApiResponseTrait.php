<?php

declare(strict_types=1);

namespace App\Modules\D3\Traits;

use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Support\D3FieldErrors;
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
        string $domain = 'D3',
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
        string $domain = 'D3',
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
        if ($e instanceof DomainValidationException) {
            // Satu pesan per field, kunci field adalah nama input persis
            // (misalnya rm[12][qty_consumed]) supaya klien AJAX/API bisa
            // menunjuk field dan tab yang benar.
            return $this->apiError($e->getErrorCode(), $e->getMessage(), $e->getHttpStatus(), D3FieldErrors::forApi($e));
        }
        if (method_exists($e, 'getErrorCode') && method_exists($e, 'getHttpStatus')) {
            return $this->apiError(
                (string) $e->getErrorCode(),
                $e->getMessage(),
                (int) $e->getHttpStatus(),
                method_exists($e, 'getErrors') ? (array) $e->getErrors() : []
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
            'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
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
