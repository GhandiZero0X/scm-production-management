<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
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

    private ?BaseConnection $db = null;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db;
    }

    private function db(): BaseConnection
    {
        return $this->db ??= Database::connect();
    }

    private function isPostgre(): bool
    {
        $driver = (string) ($this->db()->DBDriver ?? '');

        return $driver === '' || str_contains(strtolower($driver), 'postgre');
    }

    public function requireKey(?string $key): string
    {
        $normalized = trim((string) $key);
        $maxLen     = D2ValidationHelper::MAX_IDEMPOTENCY_KEY_LENGTH;

        if ($normalized === '' || mb_strlen($normalized) > $maxLen) {
            throw DomainValidationException::badRequest(
                'VAL-002',
                D2ValidationHelper::msg('idempotency_required', ['max' => $maxLen], 'Header Idempotency-Key wajib diisi dan maksimal 80 karakter.'),
                ['idempotency_key' => [D2ValidationHelper::msg('idempotency_required_short', ['max' => $maxLen], 'Wajib diisi (maks 80 karakter).')]]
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
            $msg = D2ValidationHelper::msg('idempotency_table_invalid', [], 'Tabel target idempotency tidak valid.');
            throw DomainValidationException::badRequest(
                'VAL-002',
                $msg,
                ['table' => [$msg]]
            );
        }

        $normalized = trim((string) $key);
        if ($normalized === '') {
            return;
        }

        $row = $this->db()->query(
            "SELECT id FROM {$table} WHERE idempotency_key = ? LIMIT 1",
            [$normalized]
        )->getRowArray();

        if ($row !== null) {
            throw DomainValidationException::conflict(
                $errorCode,
                $message ?? D2ValidationHelper::msg('idempotency_duplicate', [], 'Permintaan dengan Idempotency-Key ini sudah pernah diproses sebelumnya.'),
                ['idempotency_key' => [D2ValidationHelper::msg('idempotency_duplicate_short', [], 'Permintaan duplikat ditolak.')]]
            );
        }
    }

    /**
     * Klaim atomik di dalam transaksi pemanggil: advisory lock per
     * domain+action+key menahan request bersamaan sampai transaksi
     * pertama commit atau rollback, lalu keunikan audit dicek ulang.
     * Audit sukses dengan key yang sama juga dijaga indeks unik parsial.
     */
    public function claimInAuditLog(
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
        if ($this->isPostgre()) {
            $this->db()->query(
                'SELECT pg_advisory_xact_lock(hashtext(?))',
                ['idempotency-' . $domainCode . '-' . $action . '-' . $normalized]
            );
        }
        $this->assertUniqueInAuditLog($domainCode, $action, $normalized, $errorCode, $message);
    }

    /**
     * Klaim untuk operasi multi-transaksi (misalnya release-all per WO):
     * advisory lock sesi ditahan selama operasi dan wajib dilepas dengan
     * releaseSessionClaim() di finally.
     */
    public function claimSessionInAuditLog(string $domainCode, string $action, ?string $key): ?string
    {
        $normalized = trim((string) $key);
        if ($normalized === '') {
            return null;
        }
        $lockName = 'idempotency-' . $domainCode . '-' . $action . '-' . $normalized;
        if ($this->isPostgre()) {
            $this->db()->query('SELECT pg_advisory_lock(hashtext(?))', [$lockName]);
        }
        try {
            $this->assertUniqueInAuditLog($domainCode, $action, $normalized);
        } catch (\Throwable $e) {
            $this->releaseSessionClaim($lockName);
            throw $e;
        }
        return $lockName;
    }

    public function releaseSessionClaim(?string $lockName): void
    {
        if ($lockName !== null && $lockName !== '' && $this->isPostgre()) {
            $this->db()->query('SELECT pg_advisory_unlock(hashtext(?))', [$lockName]);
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

        $row = $this->db()->query(
            "SELECT id FROM master_log_activities WHERE domain_code = ? AND action = ? AND status = 'SUCCESS' AND payload->>'idempotency_key' = ? LIMIT 1",
            [$domainCode, $action, $normalized]
        )->getRowArray();

        if ($row !== null) {
            throw DomainValidationException::conflict(
                $errorCode,
                $message ?? D2ValidationHelper::msg('idempotency_duplicate', [], 'Permintaan dengan Idempotency-Key ini sudah pernah diproses sebelumnya.'),
                ['idempotency_key' => [D2ValidationHelper::msg('idempotency_duplicate_short', [], 'Permintaan duplikat ditolak.')]]
            );
        }
    }
}
