<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

interface MasterLogExportRepositoryInterface
{
    /**
     * @param array<string, mixed> $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function fetchForExport(array $filters, int $limit): array;
}
