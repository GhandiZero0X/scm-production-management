<?php

declare(strict_types=1);

namespace App\Modules\D1\Traits;

use App\Modules\D1\Exceptions\DomainValidationException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Standard JSON envelope formatter per Kontrak_API_v3.docx Tabel C.2 (NFR-REL-01).
 *
 * @property ResponseInterface $response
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
        string $domain = 'D1',
        array $extraMeta = []
    ): ResponseInterface {
        $timestamp = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))
            ->format(DateTimeInterface::ATOM);

        $payload = [
            'status'  => 'success',
            'message' => $message,
            'data'    => $data,
            'meta'    => array_merge([
                'timestamp' => $timestamp,
                'domain'    => $domain,
            ], $extraMeta),
        ];

        $csrfHash = $this->resolveCsrfHash();
        if ($csrfHash !== null) {
            $payload['csrf_hash'] = $csrfHash;
        }

        return $this->resolveJsonResponse($statusCode, $payload, $csrfHash);
    }

    /**
     * @param array<string, mixed> $extraMeta
     */
    protected function apiCreated(
        mixed $data,
        string $message = 'Operasi berhasil diproses.',
        string $domain = 'D1',
        array $extraMeta = []
    ): ResponseInterface {
        return $this->apiSuccess($data, $message, 201, $domain, $extraMeta);
    }

    /**
     * Kompatibel dengan:
     * - apiError(Throwable $e) (dipakai di SalesOrderApiController pada main)
     * - apiError(string $errorCode, string $message, int $statusCode, array $errors)
     *
     * @param array<string, list<string>|string> $errors
     */
    protected function apiError(
        Throwable|string $errorOrCode,
        string $message = 'Terjadi kesalahan saat memproses permintaan.',
        int $statusCode = 422,
        array $errors = []
    ): ResponseInterface {
        if ($errorOrCode instanceof Throwable) {
            return $this->apiFromException($errorOrCode);
        }

        $payload = [
            'status'     => 'error',
            'error_code' => $errorOrCode,
            'message'    => $message,
            'errors'     => $errors === [] ? (object) [] : $errors,
        ];

        $csrfHash = $this->resolveCsrfHash();
        if ($csrfHash !== null) {
            $payload['csrf_hash'] = $csrfHash;
        }

        return $this->resolveJsonResponse($statusCode, $payload, $csrfHash);
    }

    protected function apiFromException(Throwable $e): ResponseInterface
    {
        if ($e instanceof DomainValidationException) {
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
            'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
            500,
            []
        );
    }

    private function resolveCsrfHash(): ?string
    {
        if (! function_exists('csrf_hash')) {
            return null;
        }

        try {
            $hash = csrf_hash();

            return is_string($hash) && $hash !== '' ? $hash : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function resolveJsonResponse(int $statusCode, array $payload, ?string $csrfHash = null): ResponseInterface
    {
        $response = property_exists($this, 'response') && $this->response instanceof ResponseInterface
            ? $this->response
            : Services::response();

        if ($csrfHash !== null) {
            $response->setHeader('X-CSRF-TOKEN', $csrfHash);
        }

        return $response
            ->setStatusCode($statusCode)
            ->setContentType('application/json', 'utf-8')
            ->setJSON($payload);
    }
}