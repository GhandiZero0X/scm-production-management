<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * API-03: Generates atomic sequential document & batch numbers per YYYYMM using SELECT ... FOR UPDATE.
 */
class DocumentSequenceService implements DocumentSequenceServiceInterface
{
    /**
     * @var list<string>
     */
    private const VALID_DOC_TYPES = [
        'SO',
        'SO-REJ',
        'RET',
        'RR',
        'PRO',
        'WO',
        'SPBB',
        'QCI',
        'IR',
        'IRR',
        'IRR-RCV',
        'DO',
        'DO-REJ',
        'RCV',
        'BTH-RM',
        'BTH-FG',
        'BTH-DEF',
        'BTH-RET',
    ];

    /**
     * @var list<string>
     */
    private const BATCH_DOC_TYPES = [
        'BTH-RM',
        'BTH-FG',
        'BTH-DEF',
        'BTH-RET',
    ];

    private BaseConnection $db;

    /** @var (callable(): DateTimeImmutable)|null */
    private $clock;

    /**
     * @param (callable(): DateTimeImmutable)|null $clock
     */
    public function __construct(?BaseConnection $db = null, ?callable $clock = null)
    {
        $this->db    = $db ?? Database::connect();
        $this->clock = $clock;
    }

    private function nowWib(): DateTimeImmutable
    {
        if ($this->clock !== null) {
            return ($this->clock)()->setTimezone(\App\Libraries\AppClock::timezone());
        }

        return \App\Libraries\AppClock::nowWib();
    }

    /**
     * @return array{doc_type: string, period_ym: string, sequence_number: int, document_number: string}
     */
    public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array
    {
        $docType = strtoupper(trim($docType));
        if (! in_array($docType, self::VALID_DOC_TYPES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Tipe dokumen untuk penomoran otomatis tidak terdaftar.',
                ['doc_type' => ["doc_type '{$docType}' tidak valid."]]
            );
        }

        $wibNow = $this->nowWib();
        $period = $periodYm !== null && trim($periodYm) !== '' ? trim($periodYm) : $wibNow->format('Ym');

        if (! preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $period)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Format period_ym harus YYYYMM yang valid.',
                ['period_ym' => ["period_ym '{$period}' tidak sesuai format YYYYMM."]]
            );
        }

        $nowStr = $wibNow->format('Y-m-d H:i:sP');

        $this->db->transBegin();

        try {
            $this->db->query(
                'INSERT INTO document_sequences (doc_type, period_ym, last_number, updated_at) VALUES (?, ?, 0, ?) ON CONFLICT (doc_type, period_ym) DO NOTHING',
                [$docType, $period, $nowStr]
            );

            $row = $this->db->query(
                'SELECT id, last_number FROM document_sequences WHERE doc_type = ? AND period_ym = ? FOR UPDATE',
                [$docType, $period]
            )->getRowArray();

            if ($row === null) {
                throw DomainValidationException::unprocessable(
                    'VAL-004',
                    'Gagal mengunci baris document_sequences.'
                );
            }

            $baseNumber = max((int) $row['last_number'], $this->resolveExistingFloor($docType, $period));
            $nextNumber = $baseNumber + 1;

            $this->db->query(
                'UPDATE document_sequences SET last_number = ?, updated_at = ? WHERE id = ?',
                [$nextNumber, $nowStr, (int) $row['id']]
            );

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return $this->formatSequenceResult($docType, $period, $nextNumber, $suffix);
    }

    /**
     * Read-only preview of the next document or batch number without mutating document_sequences.
     *
     * @return array{doc_type: string, period_ym: string, sequence_number: int, document_number: string}
     */
    public function previewNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array
    {
        $docType = strtoupper(trim($docType));
        if (! in_array($docType, self::VALID_DOC_TYPES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Tipe dokumen untuk penomoran otomatis tidak terdaftar.',
                ['doc_type' => ["doc_type '{$docType}' tidak valid."]]
            );
        }

        $wibNow = $this->nowWib();
        $period = $periodYm !== null && trim($periodYm) !== '' ? trim($periodYm) : $wibNow->format('Ym');

        if (! preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $period)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Format period_ym harus YYYYMM yang valid.',
                ['period_ym' => ["period_ym '{$period}' tidak sesuai format YYYYMM."]]
            );
        }

        $row = $this->db->query(
            'SELECT last_number FROM document_sequences WHERE doc_type = ? AND period_ym = ? LIMIT 1',
            [$docType, $period]
        )->getRowArray();

        $baseNumber = max(
            (int) ($row['last_number'] ?? 0),
            $this->resolveExistingFloor($docType, $period)
        );

        return $this->formatSequenceResult($docType, $period, $baseNumber + 1, $suffix);
    }

    /**
     * Syncs sequence against existing rows (e.g. seeded batches/receivings without sequence rows).
     */
    private function resolveExistingFloor(string $docType, string $period): int
    {
        if (in_array($docType, self::BATCH_DOC_TYPES, true)) {
            $row = $this->db->query(
                "SELECT COALESCE(MAX(CAST(substring(batch_number FROM '([0-9]+)$') AS INTEGER)), 0) AS max_seq FROM batches WHERE batch_number LIKE ?",
                ["{$docType}-{$period}-%"]
            )->getRowArray();

            return (int) ($row['max_seq'] ?? 0);
        }

        if ($docType === 'RCV') {
            $row = $this->db->query(
                "SELECT COALESCE(MAX(CAST(substring(receiving_number FROM '([0-9]+)$') AS INTEGER)), 0) AS max_seq FROM rm_receivings WHERE receiving_number LIKE ?",
                ["RCV-{$period}-%"]
            )->getRowArray();

            return (int) ($row['max_seq'] ?? 0);
        }

        if ($docType === 'SPBB') {
            $row = $this->db->query(
                "SELECT COALESCE(MAX(CAST(substring(spbb_number FROM '([0-9]+)$') AS INTEGER)), 0) AS max_seq FROM spbb_documents WHERE spbb_number LIKE ?",
                ["SPBB-{$period}-%"]
            )->getRowArray();

            return (int) ($row['max_seq'] ?? 0);
        }

        if ($docType === 'IRR-RCV') {
            $row = $this->db->query(
                "SELECT COALESCE(MAX(CAST(substring(ir_receipt_number FROM '([0-9]+)$') AS INTEGER)), 0) AS max_seq FROM ir_receipts WHERE ir_receipt_number LIKE ?",
                ["IRR-RCV-{$period}-%"]
            )->getRowArray();

            return (int) ($row['max_seq'] ?? 0);
        }

        if ($docType === 'RR') {
            $row = $this->db->query(
                "SELECT COALESCE(MAX(CAST(substring(rr_number FROM '([0-9]+)$') AS INTEGER)), 0) AS max_seq FROM return_receipts WHERE rr_number LIKE ?",
                ["RR-{$period}-%"]
            )->getRowArray();

            return (int) ($row['max_seq'] ?? 0);
        }

        return 0;
    }

    /**
     * @return array{doc_type: string, period_ym: string, sequence_number: int, document_number: string}
     */
    private function formatSequenceResult(string $docType, string $period, int $sequenceNumber, ?string $suffix = null): array
    {
        $padLength      = in_array($docType, self::BATCH_DOC_TYPES, true) ? 3 : 4;
        $padded         = str_pad((string) $sequenceNumber, $padLength, '0', STR_PAD_LEFT);
        $documentNumber = "{$docType}-{$period}-{$padded}";

        $cleanSuffix = $suffix !== null ? trim($suffix) : '';
        if ($cleanSuffix !== '') {
            $documentNumber .= '-' . $cleanSuffix;
        }

        return [
            'doc_type'        => $docType,
            'period_ym'       => $period,
            'sequence_number' => $sequenceNumber,
            'document_number' => $documentNumber,
        ];
    }
}
