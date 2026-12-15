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

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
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

        $wibNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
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

            $nextNumber = (int) $row['last_number'] + 1;

            $this->db->query(
                'UPDATE document_sequences SET last_number = ?, updated_at = ? WHERE id = ?',
                [$nextNumber, $nowStr, (int) $row['id']]
            );

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $padLength      = in_array($docType, self::BATCH_DOC_TYPES, true) ? 3 : 4;
        $padded         = str_pad((string) $nextNumber, $padLength, '0', STR_PAD_LEFT);
        $documentNumber = "{$docType}-{$period}-{$padded}";

        $cleanSuffix = $suffix !== null ? trim($suffix) : '';
        if ($cleanSuffix !== '') {
            $documentNumber .= '-' . $cleanSuffix;
        }

        return [
            'doc_type'        => $docType,
            'period_ym'       => $period,
            'sequence_number' => $nextNumber,
            'document_number' => $documentNumber,
        ];
    }
}
