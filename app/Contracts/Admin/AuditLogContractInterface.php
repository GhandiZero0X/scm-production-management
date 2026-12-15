<?php

declare(strict_types=1);

namespace App\Contracts\Admin;

interface AuditLogContractInterface
{
    public function record(array $entry): void;
}
