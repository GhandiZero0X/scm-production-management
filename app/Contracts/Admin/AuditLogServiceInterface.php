<?php

namespace Modules\Core\Contracts;

interface AuditLogContractInterface
{
    public function record(array $entry): void;
}
