<?php

declare(strict_types=1);

namespace App\Contracts\D1;

/**
 * API-06 (GET /api/v1/returns).
 * Pemilik: Domain D1 (Sales & Procurement).
 */
interface SalesReturnQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listByStatus(array $filter = []): array;

    /**
     * @return array<string, mixed>
     */
    public function getById(int $retId): array;
}
