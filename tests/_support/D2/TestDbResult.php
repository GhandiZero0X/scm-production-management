<?php

declare(strict_types=1);

namespace Tests\Support\D2;

use CodeIgniter\Database\BaseResult;

final class TestDbResult extends BaseResult
{
    /**
     * @param list<array<string, mixed>> $rows
     */
    public function __construct(private array $rows)
    {
    }

    public function getNumRows(): int
    {
        return count($this->rows);
    }

    protected function fetchAssoc()
    {
        return false;
    }

    protected function fetchObject(string $className = 'stdClass')
    {
        return false;
    }

    public function getFieldData(): array
    {
        return [];
    }

    public function getFieldCount(): int
    {
        return 0;
    }

    public function getFieldNames(): array
    {
        return [];
    }

    public function dataSeek(int $n = 0): bool
    {
        return true;
    }

    public function freeResult(): void
    {
    }

    public function getResultArray(): array
    {
        return $this->rows;
    }

    public function getRowArray(?int $n = 0): ?array
    {
        return $this->rows[$n ?? 0] ?? null;
    }
}
