<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

/**
 * Kontrak repository read-only untuk perhitungan badge sidebar dan signature transaksi lintas domain.
 */
interface LiveSyncRepositoryInterface
{
    public function fetchCount(string $sql): int;

    public function fetchSignaturePart(string $sql): string;
}
