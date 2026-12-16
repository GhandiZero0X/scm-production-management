<?php

declare(strict_types=1);

namespace App\Modules\D1\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Structured business/validation exception mapped to Kontrak_API_v3.docx Tabel C.2.
 */
class DomainValidationException extends RuntimeException
{
    protected string $errorCode;

    protected int $httpStatus;

    /**
     * @var array<string, list<string>|string>
     */
    protected array $errors;

    /**
     * @param array<string, list<string>|string> $errors
     */
    public function __construct(
        string $errorCode,
        string $message,
        int $httpStatus = 422,
        array $errors = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $httpStatus, $previous);
        $this->errorCode  = $errorCode;
        $this->httpStatus = $httpStatus;
        $this->errors     = $errors;
    }

    /**
     * @param array<string, list<string>|string> $errors
     */
    public static function badRequest(string $code, string $message, array $errors = []): self
    {
        return new self($code, $message, 400, $errors);
    }

    /**
     * @param array<string, list<string>|string> $errors
     */
    public static function unauthorized(string $code, string $message, array $errors = []): self
    {
        return new self($code, $message, 401, $errors);
    }

    /**
     * @param array<string, list<string>|string> $errors
     */
    public static function forbidden(string $code, string $message, array $errors = []): self
    {
        return new self($code, $message, 403, $errors);
    }

    /**
     * Kompatibel dengan pemanggilan:
     * - notFound()
     * - notFound('Pesan error')
     * - notFound('VAL-004', 'Pesan error', $errors)
     *
     * @param array<string, list<string>|string> $errors
     */
    public static function notFound(
        string $codeOrMessage = 'Data dokumen atau referensi yang diminta tidak ditemukan.',
        ?string $message = null,
        array $errors = []
    ): self {
        if ($message === null) {
            return new self('VAL-404', $codeOrMessage, 404, $errors);
        }

        return new self($codeOrMessage, $message, 404, $errors);
    }

    /**
     * @param array<string, list<string>|string> $errors
     */
    public static function conflict(string $code, string $message, array $errors = []): self
    {
        return new self($code, $message, 409, $errors);
    }

    /**
     * @param array<string, list<string>|string> $errors
     */
    public static function unprocessable(string $code, string $message, array $errors = []): self
    {
        return new self($code, $message, 422, $errors);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * @return array<string, list<string>|string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @return array{status: string, error_code: string, message: string, errors: object|array<string, list<string>|string>}
     */
    public function toArray(): array
    {
        return [
            'status'     => 'error',
            'error_code' => $this->errorCode,
            'message'    => $this->getMessage(),
            'errors'     => $this->errors === [] ? (object) [] : $this->errors,
        ];
    }
}