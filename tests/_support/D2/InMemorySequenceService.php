<?php

declare(strict_types=1);

namespace Tests\Support\D2;

use App\Contracts\Sys\DocumentSequenceServiceInterface;

final class InMemorySequenceService implements DocumentSequenceServiceInterface
{
    /** @var array<string, int> */
    private array $counters;

    /**
     * @param array<string, int> $counters
     */
    public function __construct(array $counters = [])
    {
        $this->counters = $counters;
    }

    public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array
    {
        $period = $periodYm ?: '202612';
        $next   = ($this->counters[$docType] ?? 0) + 1;
        $this->counters[$docType] = $next;

        $pad    = str_starts_with($docType, 'BTH-') ? 3 : 4;
        $number = $docType . '-' . $period . '-' . str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
        if ($suffix !== null && $suffix !== '') {
            $number .= '-' . $suffix;
        }

        return [
            'doc_type'        => $docType,
            'period_ym'       => $period,
            'sequence_number' => $next,
            'document_number' => $number,
        ];
    }
}
