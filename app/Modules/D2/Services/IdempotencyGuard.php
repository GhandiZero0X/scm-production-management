<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Prevents duplicate submissions via Idempotency-Key checks (NFR-INT-02, BR-S09).
 */
class IdempotencyGuard
{
    /**
     * @var list<string>
     */
    private const ALLOWED_TABLES = [
        'rm_receivings',
        'spbb_documents',
        'ir_receipts',
        'return_receipts',
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function requireKey(?string $key): string
    {
        $normalized = trim((string) $key);

        if ($normalized === '' || mb_strlen($normalized) > 80) {
            throw DomainValidationException::badRequest(
                'VAL-002',
                'Header Idempotency-Key wajib diisi dan maksimal 80 karakter.',
                ['idempotency_key' => ['Wajib diisi (maks 80 karakter).']]
            );
        }

        return $normalized;
    }

    public function assertUniqueKey(
        string $table,
        ?string $key,
        string $errorCode = 'VAL-086',
        ?string $message = null
    ): void {
        if (! in_array($table, self::ALLOWED_TABLES, true)) {
            throw DomainValidationException::badRequest(
                'VAL-002',
                'Tabel target idempotency tidak valid.',
                ['table' => ["Tabel {$table} tidak terdaftar."]]
            );
        }

        $normalized = trim((string) $key);
        if ($normalized === '') {
            return;
        }

        $row = $this->db->query(
            "SELECT id FROM {$table} WHERE idempotency_key = ? LIMIT 1",
            [$normalized]
        )->getRowArray();

        if ($row !== null) {
            throw DomainValidationException::conflict(
                $errorCode,
                $message ?? 'Dokumen atau permintaan dengan Idempotency-Key ini sudah pernah diproses sebelumnya.',
                ['idempotency_key' => ['Permintaan duplikat ditolak.']]
            );
        }
    }

    public function assertUniqueInAuditLog(
        string $domainCode,
        string $action,
        ?string $key,
        string $errorCode = 'VAL-086',
        ?string $message = null
    ): void {
        $normalized = trim((string) $key);
        if ($normalized === '') {
            return;
        }

        $row = $this->db->query(
            "SELECT id FROM master_log_activities WHERE domain_code = ? AND action = ? AND status = 'SUCCESS' AND payload->>'idempotency_key' = ? LIMIT 1",
            [$domainCode, $action, $normalized]
        )->getRowArray();

        if ($row !== null) {
            throw DomainValidationException::conflict(
                $errorCode,
                $message ?? 'Permintaan dengan Idempotency-Key ini sudah pernah diproses sebelumnya.',
                ['idempotency_key' => ['Permintaan duplikat ditolak.']]
            );
        }
    }
}
