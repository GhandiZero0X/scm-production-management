<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

use RuntimeException;

class DomainException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'VAL-004',
        public readonly int $httpStatus = 422,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }
}
