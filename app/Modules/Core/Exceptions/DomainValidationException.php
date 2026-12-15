<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use RuntimeException;

class DomainValidationException extends RuntimeException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'VAL-004',
        public readonly int $httpStatus = 422,
        public readonly array $errors = [],
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function badRequest(string $message, string $errorCode = 'VAL-001', array $errors = []): self
    {
        return new self($message, $errorCode, 400, $errors);
    }

    public static function forbidden(string $message = 'Anda tidak memiliki hak akses untuk aksi ini.', string $errorCode = 'VAL-003'): self
    {
        return new self($message, $errorCode, 403);
    }

    public static function conflict(string $message, string $errorCode = 'VAL-086'): self
    {
        return new self($message, $errorCode, 409);
    }

    public static function unprocessable(string $message, string $errorCode = 'VAL-002', array $errors = []): self
    {
        return new self($message, $errorCode, 422, $errors);
    }
}
