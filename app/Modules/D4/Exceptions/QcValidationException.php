<?php

declare(strict_types=1);

namespace App\Modules\D4\Exceptions;

use InvalidArgumentException;

class QcValidationException extends InvalidArgumentException
{
    /** @var array<string, string> */
    private array $errors;
    private string $errorCode;
    private int $httpStatus;

    /**
     * Dua bentuk pemanggilan yang sudah beredar di D4:
     * - baru: (message, errors, errorCode, httpStatus)
     * - lama: (errorCode, message, errors, httpStatus)
     *
     * @param array<string, string>|string $errorsOrMessage
     * @param array<string, string>|string $codeOrErrors
     */
    public function __construct(
        string $messageOrCode,
        array|string $errorsOrMessage = [],
        array|string $codeOrErrors = 'VAL-002',
        int $httpStatus = 422
    ) {
        if (is_string($errorsOrMessage) && preg_match('/^(VAL|ST)-\d{3}$/', $messageOrCode) === 1) {
            $this->errorCode  = $messageOrCode;
            $message          = $errorsOrMessage;
            $this->errors     = is_array($codeOrErrors) ? $codeOrErrors : [];
            $this->httpStatus = $httpStatus !== 422 ? $httpStatus : $this->defaultStatus($this->errorCode);
        } else {
            $message          = $messageOrCode;
            $this->errors     = is_array($errorsOrMessage) ? $errorsOrMessage : [];
            $this->errorCode  = is_string($codeOrErrors) ? $codeOrErrors : 'VAL-002';
            $this->httpStatus = $httpStatus;
        }

        parent::__construct($message);
    }

    /** @param array<string, string> $errors */
    public static function forbidden(string $message, array $errors = []): self
    {
        return new self($message, $errors, 'VAL-003', 403);
    }

    private function defaultStatus(string $code): int
    {
        return match ($code) {
            'VAL-003' => 403,
            'VAL-004' => 404,
            'ST-001', 'VAL-086', 'VAL-136' => 409,
            default => 422,
        };
    }

    /** @return array<string, string> */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
