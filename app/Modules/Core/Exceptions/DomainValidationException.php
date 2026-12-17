<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use RuntimeException;
use Throwable;

class DomainValidationException extends RuntimeException
{
    /**
     * @param array<string, list<string>|string> $errors
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 422,
        public readonly array $errors = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $httpStatus, $previous);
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
     * @param array<string, list<string>|string> $errors
     */
    public static function notFound(string $code, string $message, array $errors = []): self
    {
        return new self($code, $message, 404, $errors);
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
    public static function tooManyRequests(string $code, string $message, array $errors = []): self
    {
        return new self($code, $message, 429, $errors);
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
