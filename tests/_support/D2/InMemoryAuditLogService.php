<?php

declare(strict_types=1);

namespace Tests\Support\D2;

use App\Contracts\Sys\AuditLogServiceInterface;
use RuntimeException;

final class InMemoryAuditLogService implements AuditLogServiceInterface
{
    /** @var list<array<string, mixed>> */
    public array $records = [];

    public function __construct(private bool $shouldThrow = false)
    {
    }

    public function record(array $dto): array
    {
        if ($this->shouldThrow) {
            throw new RuntimeException('Simulated audit log persistence failure.');
        }

        $this->records[] = $dto;

        return [
            'log_id'     => count($this->records),
            'created_at' => '2026-12-15T10:00:00+07:00',
        ];
    }

    public function search(array $filter = []): array
    {
        return [
            'items'      => $this->records,
            'pagination' => [
                'page'     => 1,
                'per_page' => 50,
                'total'    => count($this->records),
            ],
        ];
    }
}
