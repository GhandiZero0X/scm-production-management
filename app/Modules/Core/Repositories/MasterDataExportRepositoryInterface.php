<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

interface MasterDataExportRepositoryInterface
{
    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    public function fetchRows(string $type, array $filters = [], int $limit = 10001): array;
}
