<?php

declare(strict_types=1);

namespace App\Contracts\Sys;

/**
 * API-03 (POST /api/v1/system/document-sequences/next).
 * Pemilik: Core System (SYS).
 */
interface DocumentSequenceServiceInterface
{
    /**
     * @return array{doc_type: string, period_ym: string, sequence_number: int, document_number: string}
     */
    public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array;
}
