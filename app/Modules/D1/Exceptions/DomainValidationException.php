<?php

declare(strict_types=1);

namespace App\Modules\D1\Exceptions;

use RuntimeException;

class DomainValidationException extends RuntimeException
{
    /**
     * @param array<string, array<int, string>> $errors
     */
    public function __construct(
        private readonly string $errorCode,
        string $message,
        private readonly int $httpStatus = 422,
        private readonly array $errors = []
    ) {
        parent::__construct($message, $httpStatus);
    }

    public static function badRequest(string $code, string $message, array $errors = []): self
    {
        return new self($code, $message, 400, $errors);
    }

    public static function unauthorized(string $code, string $message): self
    {
        return new self($code, $message, 401);
    }

    public static function forbidden(string $code, string $message): self
    {
        return new self($code, $message, 403);
    }

    public static function notFound(string $message = 'Data dokumen atau referensi yang diminta tidak ditemukan.'): self
    {
        return new self('VAL-404', $message, 404);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self($code, $message, 409);
    }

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
     * @return array<string, array<int, string>>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
