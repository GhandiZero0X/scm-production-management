<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

class UnauthorizedActionException extends DomainException
{
    public function __construct(string $message = 'Anda tidak memiliki hak akses untuk aksi ini.')
    {
        parent::__construct($message, 'VAL-014', 403);
    }
}
