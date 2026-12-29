<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Traits\TransactionalServiceTrait;

class CoreMasterDataService
{
    use TransactionalServiceTrait;

    private CoreMasterDataRepository $repo;
    private AuditLogServiceInterface $audit;
    private BaseConnection $db;

    public function __construct(
        ?CoreMasterDataRepository $repo = null,
        ?AuditLogServiceInterface $audit = null,
        ?BaseConnection $db = null
    ) {
        $this->repo  = $repo ?? new CoreMasterDataRepository($db);
        $this->db    = $db ?? $this->repo->connection();
        $this->audit = $audit ?? Services::auditLog();
    }

    /**
     * Normalisasi angka desimal ke skala 4 menggunakan bcmath (tanpa float).
     */
    public static function normalizeDecimalScale4(mixed $raw): string
    {
        $str = str_replace(',', '.', trim((string) $raw));
        if ($str === '' || preg_match('/^[+-]?\d+(?:\.\d+)?$/', $str) !== 1) {
            throw DomainValidationException::unprocessable(
                'VAL-018b',
                'Faktor konversi satuan jual harus lebih dari 0 dan kombinasi item-satuan tidak boleh duplikat.'
            );
        }

        $normalized = bcadd($str, '0', 4);
        if (bccomp($normalized, '0.0000', 4) <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-018b',
                'Faktor konversi satuan jual harus lebih dari 0 dan kombinasi item-satuan tidak boleh duplikat.'
            );
        }

        return $normalized;
    }

    // =========================================================================
    // 1. MASTER SATUAN (units)
    // =========================================================================

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function createUnit(array $input, ?array $actor = null): int
    {
        $code        = strtoupper(trim((string) ($input['code'] ?? '')));
        $name        = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $isActive    = $this->toBool($input['is_active'] ?? true);

        if ($code === '') {
            throw DomainValidationException::unprocessable('VAL-018b', 'Kode satuan wajib diisi.');
        }
        if ($name === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Nama wajib diisi.');
        }

        return $this->runInTransaction(function (BaseConnection $db) use ($code, $name, $description, $isActive, $actor): int {
            $dup = $db->query('SELECT id FROM units WHERE LOWER(code) = LOWER(?) LIMIT 1', [$code])->getRowArray();
            if ($dup !== null) {
                throw DomainValidationException::unprocessable('VAL-018b', "Kode satuan '{$code}' sudah terdaftar.");
            }

            $now = \App\Libraries\AppClock::dbNowWib();
            $row = $db->query(
                'INSERT INTO units (code, name, description, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?) RETURNING id',
                [$code, $name, $description !== '' ? $description : null, $isActive, $now, $now]
            )->getRowArray();

            $id = (int) ($row['id'] ?? 0);
            $this->recordAudit('CREATE', 'units', $id, "{$code} - {$name}", null, [
                'code'        => $code,
                'name'        => $name,
                'description' => $description !== '' ? $description : null,
                'is_active'   => $isActive,
            ], $actor);

            return $id;
        }, $this->db);
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function updateUnit(int $id, array $input, ?array $actor = null): void
    {
        $existing = $this->repo->findUnit($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data satuan tidak ditemukan.');
        }

        $code        = strtoupper(trim((string) ($input['code'] ?? '')));
        $name        = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $isActive    = $this->toBool($input['is_active'] ?? true);

        if ($code === '') {
            throw DomainValidationException::unprocessable('VAL-018b', 'Kode satuan wajib diisi.');
        }
        if ($name === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Nama wajib diisi.');
        }

        $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $code, $name, $description, $isActive, $actor): void {
            $dup = $db->query('SELECT id FROM units WHERE LOWER(code) = LOWER(?) AND id <> ? LIMIT 1', [$code, $id])->getRowArray();
            if ($dup !== null) {
                throw DomainValidationException::unprocessable('VAL-018b', "Kode satuan '{$code}' sudah digunakan satuan lain.");
            }

            $db->query(
                'UPDATE units SET code = ?, name = ?, description = ?, is_active = ?, updated_at = ? WHERE id = ?',
                [$code, $name, $description !== '' ? $description : null, $isActive, \App\Libraries\AppClock::dbNowWib(), $id]
            );

            $this->recordAudit('UPDATE', 'units', $id, "{$code} - {$name}", [
                'code'        => $existing['code'],
                'name'        => $existing['name'],
                'description' => $existing['description'],
                'is_active'   => $this->toBool($existing['is_active']),
            ], [
                'code'        => $code,
                'name'        => $name,
                'description' => $description !== '' ? $description : null,
                'is_active'   => $isActive,
            ], $actor);
        }, $this->db);
    }

    /**
     * @param array<string, mixed>|null $actor
     */
    public function toggleUnit(int $id, ?array $actor = null): bool
    {
        $existing = $this->repo->findUnit($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data satuan tidak ditemukan.');
        }

        $currentlyActive = $this->toBool($existing['is_active']);
        $newStatus       = ! $currentlyActive;

        return $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $currentlyActive, $newStatus, $actor): bool {
            $db->query('UPDATE units SET is_active = ?, updated_at = ? WHERE id = ?', [$newStatus, \App\Libraries\AppClock::dbNowWib(), $id]);

            $this->recordAudit(
                $newStatus ? 'UPDATE' : 'DEACTIVATE',
                'units',
                $id,
                "{$existing['code']} - {$existing['name']}",
                ['is_active' => $currentlyActive],
                ['is_active' => $newStatus],
                $actor
            );

            return $newStatus;
        }, $this->db);
    }

    // =========================================================================
    // 2. MASTER CUSTOMER (customers)
    // =========================================================================

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function createCustomer(array $input, ?array $actor = null): int
    {
        $code            = strtoupper(trim((string) ($input['code'] ?? '')));
        $name            = trim((string) ($input['name'] ?? ''));
        $contactInfo     = trim((string) ($input['contact_info'] ?? ''));
        $shippingAddress = trim((string) ($input['shipping_address'] ?? ''));
        $isActive        = $this->toBool($input['is_active'] ?? true);

        if ($name === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Nama wajib diisi.');
        }
        if ($shippingAddress === '' || $contactInfo === '') {
            throw DomainValidationException::unprocessable('VAL-017', 'Alamat pengiriman dan kontak wajib diisi.');
        }

        return $this->runInTransaction(function (BaseConnection $db) use ($code, $name, $contactInfo, $shippingAddress, $isActive, $actor): int {
            $finalCode = $code !== '' ? $code : $this->repo->nextCustomerCode();
            if ($finalCode === '') {
                throw DomainValidationException::unprocessable('VAL-015', 'Kode sudah digunakan atau belum diisi.');
            }

            $dup = $db->query('SELECT id FROM customers WHERE LOWER(code) = LOWER(?) LIMIT 1', [$finalCode])->getRowArray();
            if ($dup !== null) {
                throw DomainValidationException::unprocessable('VAL-015', 'Kode sudah digunakan atau belum diisi.');
            }

            $now = \App\Libraries\AppClock::dbNowWib();
            // ERD v3: Abaikan input credit_limit saat create; default credit_limit = 0 & payment_term_days = 14
            $row = $db->query(
                'INSERT INTO customers (code, name, shipping_address, contact_info, credit_limit, payment_term_days, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 0.00, 14, ?, ?, ?) RETURNING id',
                [$finalCode, $name, $shippingAddress, $contactInfo, $isActive, $now, $now]
            )->getRowArray();

            $id = (int) ($row['id'] ?? 0);
            $this->recordAudit('CREATE', 'customers', $id, "{$finalCode} - {$name}", null, [
                'code'              => $finalCode,
                'name'              => $name,
                'contact_info'      => $contactInfo,
                'shipping_address'  => $shippingAddress,
                'credit_limit'      => '0.00',
                'payment_term_days' => 14,
                'is_active'         => $isActive,
            ], $actor);

            return $id;
        }, $this->db);
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function updateCustomer(int $id, array $input, ?array $actor = null): void
    {
        $existing = $this->repo->findCustomer($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data customer tidak ditemukan.');
        }

        $name            = trim((string) ($input['name'] ?? ''));
        $contactInfo     = trim((string) ($input['contact_info'] ?? ''));
        $shippingAddress = trim((string) ($input['shipping_address'] ?? ''));
        $isActive        = $this->toBool($input['is_active'] ?? true);

        if ($name === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Nama wajib diisi.');
        }
        if ($shippingAddress === '' || $contactInfo === '') {
            throw DomainValidationException::unprocessable('VAL-017', 'Alamat pengiriman dan kontak wajib diisi.');
        }

        $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $name, $contactInfo, $shippingAddress, $isActive, $actor): void {
            $db->query(
                'UPDATE customers SET name = ?, shipping_address = ?, contact_info = ?, is_active = ?, updated_at = ? WHERE id = ?',
                [$name, $shippingAddress, $contactInfo, $isActive, \App\Libraries\AppClock::dbNowWib(), $id]
            );

            $this->recordAudit('UPDATE', 'customers', $id, "{$existing['code']} - {$name}", [
                'name'             => $existing['name'],
                'contact_info'     => $existing['contact_info'],
                'shipping_address' => $existing['shipping_address'],
                'is_active'        => $this->toBool($existing['is_active']),
            ], [
                'name'             => $name,
                'contact_info'     => $contactInfo,
                'shipping_address' => $shippingAddress,
                'is_active'        => $isActive,
            ], $actor);
        }, $this->db);
    }

    /**
     * Ubah batas kredit (credit_limit) customer — khusus Manager Sales dan Direksi/Pimpinan.
     *
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function updateCustomerCreditLimit(int $id, array $input, ?array $actor = null): void
    {
        $roleCode = strtolower(trim((string) ($actor['role_code'] ?? session()->get('role_code') ?? '')));
        if (! in_array($roleCode, ['manajemen'], true)) {
            throw new \Modules\Core\Exceptions\UnauthorizedActionException(
                'Hanya Direksi/Manajemen Pimpinan yang berhak mengubah batas kredit customer.'
            );
        }

        $existing = $this->repo->findCustomer($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data customer tidak ditemukan.');
        }

        $rawLimit = str_replace(' ', '', trim((string) ($input['credit_limit'] ?? '')));
        if (str_contains($rawLimit, ',')) {
            $rawLimit = str_replace('.', '', $rawLimit);
            $rawLimit = str_replace(',', '.', $rawLimit);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $rawLimit) === 1) {
            $rawLimit = str_replace('.', '', $rawLimit);
        }
        if ($rawLimit === '' || ! is_numeric($rawLimit) || bccomp($rawLimit, '0.00', 2) < 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'Batas kredit harus berupa angka >= 0.');
        }
        $newLimit = bcadd($rawLimit, '0', 2);

        $reason = trim((string) ($input['reason'] ?? ''));
        if ($reason === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Alasan perubahan batas kredit wajib diisi.');
        }

        $oldLimit = bcadd((string) ($existing['credit_limit'] ?? '0'), '0', 2);

        $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $oldLimit, $newLimit, $reason, $actor, $roleCode): void {
            $db->query(
                'UPDATE customers SET credit_limit = ?, updated_at = ? WHERE id = ?',
                [$newLimit, \App\Libraries\AppClock::dbNowWib(), $id]
            );

            $userId   = $actor['user_id'] ?? session()->get('user_id');
            $username = $actor['actor_username'] ?? session()->get('username');

            $this->audit->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'CREDIT_LIMIT_UPDATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'customers',
                'entity_id'      => $id,
                'entity_label'   => "{$existing['code']} - {$existing['name']}",
                'old_values'     => ['credit_limit' => $oldLimit],
                'new_values'     => ['credit_limit' => $newLimit],
                'payload'        => [
                    'old_credit_limit' => $oldLimit,
                    'new_credit_limit' => $newLimit,
                    'reason'           => $reason,
                ],
                'user_id'        => $userId !== null ? (int) $userId : null,
                'actor_username' => $username !== null ? (string) $username : null,
                'role_code'      => $roleCode !== '' ? $roleCode : null,
            ]);
        }, $this->db);
    }

    /**
     * Buat atau perbarui Credit Limit Sementara customer (khusus Manager Sales/SO dan Direksi).
     * Tidak pernah menimpa kolom credit_limit (limit normal).
     *
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function updateTempCreditLimit(int $id, array $input, ?array $actor = null): void
    {
        $roleCode = strtolower(trim((string) ($actor['role_code'] ?? session()->get('role_code') ?? '')));
        if (! in_array($roleCode, \App\Modules\D1\Services\CreditExposureService::TEMP_CREDIT_LIMIT_ROLES, true)) {
            throw new \Modules\Core\Exceptions\UnauthorizedActionException(
                'Hanya Manager Sales/SO atau Direksi/Manajemen Pimpinan yang berhak mengatur batas kredit sementara.'
            );
        }

        $existing = $this->repo->findCustomer($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data customer tidak ditemukan.');
        }

        $rawTemp = str_replace(' ', '', trim((string) ($input['temp_credit_limit'] ?? '')));
        if (str_contains($rawTemp, ',')) {
            $rawTemp = str_replace('.', '', $rawTemp);
            $rawTemp = str_replace(',', '.', $rawTemp);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $rawTemp) === 1) {
            $rawTemp = str_replace('.', '', $rawTemp);
        }

        if ($rawTemp === '' || ! is_numeric($rawTemp)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Nominal batas kredit sementara wajib berupa angka valid.');
        }

        $normalLimit = bcadd((string) ($existing['credit_limit'] ?? '0'), '0', 2);
        $tempLimit   = bcadd($rawTemp, '0', 2);
        if (bccomp($tempLimit, $normalLimit, 2) <= 0) {
            $normFmt = number_format((float) $normalLimit, 0, ',', '.');
            throw DomainValidationException::unprocessable(
                'VAL-002',
                "Batas kredit sementara harus lebih besar dari batas kredit normal (Rp {$normFmt})."
            );
        }

        $startDate = trim((string) ($input['temp_limit_start'] ?? ''));
        $endDate   = trim((string) ($input['temp_limit_end'] ?? ''));
        $reason    = trim((string) ($input['temp_limit_reason'] ?? ''));
        $todayWib  = \App\Libraries\AppClock::todayWib();

        $startDt = \DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
        $endDt   = \DateTimeImmutable::createFromFormat('Y-m-d', $endDate);
        if ($startDt === false || $startDt->format('Y-m-d') !== $startDate) {
            throw DomainValidationException::unprocessable('VAL-016', 'Tanggal mulai limit sementara wajib diisi dengan format YYYY-MM-DD.');
        }
        if ($endDt === false || $endDt->format('Y-m-d') !== $endDate) {
            throw DomainValidationException::unprocessable('VAL-016', 'Tanggal selesai limit sementara wajib diisi dengan format YYYY-MM-DD.');
        }
        if ($endDate < $startDate) {
            throw DomainValidationException::unprocessable('VAL-016', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }
        if ($endDate < $todayWib) {
            throw DomainValidationException::unprocessable('VAL-016', 'Tanggal selesai tidak boleh sebelum hari ini.');
        }
        if ($reason === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Alasan limit kredit sementara wajib diisi.');
        }

        $currentMeta = \App\Modules\D1\Services\CreditExposureService::resolveEffectiveCreditLimit($existing, $todayWib);
        if (in_array($currentMeta['temp_limit_status'], ['AKTIF', 'TERJADWAL'], true) && empty($input['confirm_replace'])) {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                'Customer masih memiliki limit sementara berstatus ' . $currentMeta['temp_limit_status_label'] . '. Centang konfirmasi untuk menggantinya.'
            );
        }

        $userId   = $actor['user_id'] ?? session()->get('user_id');
        $username = $actor['actor_username'] ?? session()->get('username');
        $nowWib   = \App\Libraries\AppClock::dbNowWib();

        $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $tempLimit, $startDate, $endDate, $reason, $userId, $username, $roleCode, $nowWib): void {
            $db->query(
                'UPDATE customers
                 SET temp_credit_limit = ?, temp_limit_start = ?, temp_limit_end = ?,
                     temp_limit_reason = ?, temp_limit_set_by = ?, temp_limit_set_at = ?, updated_at = ?
                 WHERE id = ?',
                [$tempLimit, $startDate, $endDate, $reason, $userId !== null ? (int) $userId : null, $nowWib, $nowWib, $id]
            );

            $this->audit->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'TEMP_CREDIT_LIMIT_SET',
                'status'         => 'SUCCESS',
                'entity_type'    => 'customers',
                'entity_id'      => $id,
                'entity_label'   => "{$existing['code']} - {$existing['name']}",
                'old_values'     => [
                    'temp_credit_limit' => $existing['temp_credit_limit'] ?? null,
                    'temp_limit_start'  => $existing['temp_limit_start'] ?? null,
                    'temp_limit_end'    => $existing['temp_limit_end'] ?? null,
                ],
                'new_values'     => [
                    'temp_credit_limit' => $tempLimit,
                    'temp_limit_start'  => $startDate,
                    'temp_limit_end'    => $endDate,
                    'temp_limit_reason' => $reason,
                ],
                'payload'        => ['reason' => $reason],
                'user_id'        => $userId !== null ? (int) $userId : null,
                'actor_username' => $username !== null ? (string) $username : null,
                'role_code'      => $roleCode !== '' ? $roleCode : null,
            ]);
        }, $this->db);
    }

    /**
     * Akhiri Credit Limit Sementara sekarang juga (khusus Manager Sales/SO dan Direksi).
     *
     * @param array<string, mixed>|null $actor
     */
    public function endTempCreditLimit(int $id, string $endReason = '', ?array $actor = null): void
    {
        $roleCode = strtolower(trim((string) ($actor['role_code'] ?? session()->get('role_code') ?? '')));
        if (! in_array($roleCode, \App\Modules\D1\Services\CreditExposureService::TEMP_CREDIT_LIMIT_ROLES, true)) {
            throw new \Modules\Core\Exceptions\UnauthorizedActionException(
                'Hanya Manager Sales/SO atau Direksi/Manajemen Pimpinan yang berhak mengakhiri batas kredit sementara.'
            );
        }

        $existing = $this->repo->findCustomer($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data customer tidak ditemukan.');
        }

        $nowWib    = \App\Libraries\AppClock::dbNowWib();
        $yesterday = \App\Libraries\AppClock::nowWib()->modify('-1 day')->format('Y-m-d');
        $startDate = isset($existing['temp_limit_start']) && $existing['temp_limit_start'] !== null
            ? substr((string) $existing['temp_limit_start'], 0, 10)
            : $yesterday;
        $newStart  = $startDate > $yesterday ? $yesterday : $startDate;
        $userId    = $actor['user_id'] ?? session()->get('user_id');
        $username  = $actor['actor_username'] ?? session()->get('username');

        $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $newStart, $yesterday, $endReason, $userId, $username, $roleCode, $nowWib): void {
            $db->query(
                'UPDATE customers SET temp_limit_start = ?, temp_limit_end = ?, updated_at = ? WHERE id = ?',
                [$newStart, $yesterday, $nowWib, $id]
            );

            $this->audit->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'TEMP_CREDIT_LIMIT_ENDED',
                'status'         => 'SUCCESS',
                'entity_type'    => 'customers',
                'entity_id'      => $id,
                'entity_label'   => "{$existing['code']} - {$existing['name']}",
                'old_values'     => [
                    'temp_credit_limit' => $existing['temp_credit_limit'] ?? null,
                    'temp_limit_end'    => $existing['temp_limit_end'] ?? null,
                ],
                'new_values'     => ['temp_limit_end' => $yesterday],
                'payload'        => ['reason' => $endReason !== '' ? $endReason : 'Diakhiri manual'],
                'user_id'        => $userId !== null ? (int) $userId : null,
                'actor_username' => $username !== null ? (string) $username : null,
                'role_code'      => $roleCode !== '' ? $roleCode : null,
            ]);
        }, $this->db);
    }

    /**
     * @param array<string, mixed>|null $actor
     */
    public function toggleCustomer(int $id, ?array $actor = null): bool
    {
        $existing = $this->repo->findCustomer($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data customer tidak ditemukan.');
        }

        $currentlyActive = $this->toBool($existing['is_active']);
        $newStatus       = ! $currentlyActive;

        return $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $currentlyActive, $newStatus, $actor): bool {
            $db->query('UPDATE customers SET is_active = ?, updated_at = ? WHERE id = ?', [$newStatus, \App\Libraries\AppClock::dbNowWib(), $id]);

            $this->recordAudit(
                $newStatus ? 'UPDATE' : 'DEACTIVATE',
                'customers',
                $id,
                "{$existing['code']} - {$existing['name']}",
                ['is_active' => $currentlyActive],
                ['is_active' => $newStatus],
                $actor
            );

            return $newStatus;
        }, $this->db);
    }

    // =========================================================================
    // 3. MASTER ITEM (items)
    // =========================================================================

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function createItem(array $input, ?array $actor = null): int
    {
        $itemType = strtoupper(trim((string) ($input['item_type'] ?? '')));
        $code     = strtoupper(trim((string) ($input['code'] ?? '')));
        $name     = trim((string) ($input['name'] ?? ''));
        $unitId   = (int) ($input['unit_id'] ?? 0);
        $isActive = $this->toBool($input['is_active'] ?? true);

        if (! in_array($itemType, ['FG', 'RM', 'JASA', 'QC_CONSUMABLE'], true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Tipe item tidak valid.');
        }
        if ($name === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Nama wajib diisi.');
        }

        $shelfLifeMonths = $this->resolveItemShelfLifeMonths($itemType, $input);

        $this->assertActiveUnit($unitId);

        return $this->runInTransaction(function (BaseConnection $db) use ($itemType, $code, $name, $unitId, $shelfLifeMonths, $isActive, $actor): int {
            $finalCode = $code !== '' ? $code : $this->repo->nextItemCode($itemType);
            if ($finalCode === '') {
                throw DomainValidationException::unprocessable('VAL-015', 'Kode sudah digunakan atau belum diisi.');
            }

            $dup = $db->query('SELECT id FROM items WHERE LOWER(code) = LOWER(?) LIMIT 1', [$finalCode])->getRowArray();
            if ($dup !== null) {
                throw DomainValidationException::unprocessable('VAL-015', 'Kode sudah digunakan atau belum diisi.');
            }

            $now = \App\Libraries\AppClock::dbNowWib();
            $row = $db->query(
                'INSERT INTO items (code, name, item_type, unit_id, shelf_life_months, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?) RETURNING id',
                [$finalCode, $name, $itemType, $unitId, $shelfLifeMonths, $isActive, $now, $now]
            )->getRowArray();

            $id = (int) ($row['id'] ?? 0);
            $this->recordAudit('CREATE', 'items', $id, "{$finalCode} - {$name}", null, [
                'code'              => $finalCode,
                'name'              => $name,
                'item_type'         => $itemType,
                'unit_id'           => $unitId,
                'shelf_life_months' => $shelfLifeMonths,
                'is_active'         => $isActive,
            ], $actor);

            return $id;
        }, $this->db);
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function updateItem(int $id, array $input, ?array $actor = null): void
    {
        $existing = $this->repo->findItem($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data item tidak ditemukan.');
        }

        $name     = trim((string) ($input['name'] ?? ''));
        $itemType = strtoupper(trim((string) ($input['item_type'] ?? (string) $existing['item_type'])));
        $unitId   = (int) ($input['unit_id'] ?? $existing['unit_id']);
        $isActive = $this->toBool($input['is_active'] ?? true);

        if (! in_array($itemType, ['FG', 'RM', 'JASA', 'QC_CONSUMABLE'], true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Tipe item tidak valid.');
        }
        if ($name === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Nama wajib diisi.');
        }

        $existingShelfLife = isset($existing['shelf_life_months']) && $existing['shelf_life_months'] !== null
            ? (int) $existing['shelf_life_months']
            : null;
        $shelfLifeMonths = $this->resolveItemShelfLifeMonths($itemType, $input, $existingShelfLife);

        $this->assertActiveUnit($unitId);

        $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $name, $itemType, $unitId, $shelfLifeMonths, $existingShelfLife, $isActive, $actor): void {
            $db->query(
                'UPDATE items SET name = ?, item_type = ?, unit_id = ?, shelf_life_months = ?, is_active = ?, updated_at = ? WHERE id = ?',
                [$name, $itemType, $unitId, $shelfLifeMonths, $isActive, \App\Libraries\AppClock::dbNowWib(), $id]
            );

            $this->recordAudit('UPDATE', 'items', $id, "{$existing['code']} - {$name}", [
                'name'              => $existing['name'],
                'item_type'         => $existing['item_type'],
                'unit_id'           => (int) $existing['unit_id'],
                'shelf_life_months' => $existingShelfLife,
                'is_active'         => $this->toBool($existing['is_active']),
            ], [
                'name'              => $name,
                'item_type'         => $itemType,
                'unit_id'           => $unitId,
                'shelf_life_months' => $shelfLifeMonths,
                'is_active'         => $isActive,
            ], $actor);
        }, $this->db);
    }

    /**
     * Validasi & normalisasi shelf_life_months:
     * - FG: wajib bilangan bulat >= 1 (default 6 jika tidak dikirim saat pembuatan baru).
     * - Non-FG (RM, JASA, QC_CONSUMABLE): dipaksa NULL.
     *
     * @param array<string, mixed> $input
     */
    private function resolveItemShelfLifeMonths(string $itemType, array $input, ?int $existing = null): ?int
    {
        if ($itemType !== 'FG') {
            return null;
        }

        if (! array_key_exists('shelf_life_months', $input)) {
            return ($existing !== null && $existing >= 1) ? $existing : 6;
        }

        $raw = $input['shelf_life_months'];
        if (is_bool($raw) || is_array($raw) || is_object($raw)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Masa simpan (bulan) untuk Barang Jadi (FG) wajib berupa bilangan bulat minimal 1 bulan.',
                ['shelf_life_months' => ['Masa simpan (bulan) wajib berupa bilangan bulat minimal 1.']]
            );
        }

        $str = trim((string) $raw);
        if ($str === '' || preg_match('/^\d+$/', $str) !== 1 || (int) $str < 1) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Masa simpan (bulan) untuk Barang Jadi (FG) wajib berupa bilangan bulat minimal 1 bulan.',
                ['shelf_life_months' => ['Masa simpan (bulan) wajib berupa bilangan bulat minimal 1.']]
            );
        }

        return (int) $str;
    }

    /**
     * @param array<string, mixed>|null $actor
     */
    public function toggleItem(int $id, ?array $actor = null): bool
    {
        $existing = $this->repo->findItem($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data item tidak ditemukan.');
        }

        $currentlyActive = $this->toBool($existing['is_active']);
        $newStatus       = ! $currentlyActive;

        return $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $currentlyActive, $newStatus, $actor): bool {
            $db->query('UPDATE items SET is_active = ?, updated_at = ? WHERE id = ?', [$newStatus, \App\Libraries\AppClock::dbNowWib(), $id]);

            $this->recordAudit(
                $newStatus ? 'UPDATE' : 'DEACTIVATE',
                'items',
                $id,
                "{$existing['code']} - {$existing['name']}",
                ['is_active' => $currentlyActive],
                ['is_active' => $newStatus],
                $actor
            );

            return $newStatus;
        }, $this->db);
    }

    // =========================================================================
    // 4. KONVERSI SATUAN JUAL (item_unit_conversions)
    // =========================================================================

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function createConversion(array $input, ?array $actor = null): int
    {
        $itemId         = (int) ($input['item_id'] ?? 0);
        $unitId         = (int) ($input['unit_id'] ?? 0);
        $factor         = self::normalizeDecimalScale4($input['conversion_factor'] ?? '');
        $isDefaultSales = $this->toBool($input['is_default_sales'] ?? false);
        $isActive       = $this->toBool($input['is_active'] ?? true);

        $item = $this->repo->findItem($itemId);
        if ($item === null || $item['item_type'] !== 'FG') {
            throw DomainValidationException::unprocessable(
                'VAL-018b',
                'Konversi satuan jual hanya berlaku untuk item Barang Jadi (FG).'
            );
        }

        $this->assertActiveUnit($unitId);

        return $this->runInTransaction(function (BaseConnection $db) use ($itemId, $unitId, $factor, $isDefaultSales, $isActive, $item, $actor): int {
            $dup = $db->query('SELECT id FROM item_unit_conversions WHERE item_id = ? AND unit_id = ? LIMIT 1', [$itemId, $unitId])->getRowArray();
            if ($dup !== null) {
                throw DomainValidationException::unprocessable(
                    'VAL-018b',
                    'Faktor konversi satuan jual harus lebih dari 0 dan kombinasi item-satuan tidak boleh duplikat.'
                );
            }

            $now = \App\Libraries\AppClock::dbNowWib();
            if ($isDefaultSales) {
                $db->query('UPDATE item_unit_conversions SET is_default_sales = FALSE, updated_at = ? WHERE item_id = ?', [$now, $itemId]);
            }

            $row = $db->query(
                'INSERT INTO item_unit_conversions (item_id, unit_id, conversion_factor, is_default_sales, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id',
                [$itemId, $unitId, $factor, $isDefaultSales, $isActive, $now, $now]
            )->getRowArray();

            $id = (int) ($row['id'] ?? 0);
            $this->recordAudit('CREATE', 'item_unit_conversions', $id, "{$item['code']} - {$item['name']}", null, [
                'item_id'           => $itemId,
                'unit_id'           => $unitId,
                'conversion_factor' => $factor,
                'is_default_sales'  => $isDefaultSales,
                'is_active'         => $isActive,
            ], $actor);

            return $id;
        }, $this->db);
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function updateConversion(int $id, array $input, ?array $actor = null): void
    {
        $existing = $this->repo->findConversion($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data konversi satuan jual tidak ditemukan.');
        }

        $unitId         = (int) ($input['unit_id'] ?? $existing['unit_id']);
        $factor         = self::normalizeDecimalScale4($input['conversion_factor'] ?? '');
        $isDefaultSales = $this->toBool($input['is_default_sales'] ?? false);
        $isActive       = $this->toBool($input['is_active'] ?? true);

        $this->assertActiveUnit($unitId);

        $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $unitId, $factor, $isDefaultSales, $isActive, $actor): void {
            $itemId = (int) $existing['item_id'];
            $dup    = $db->query('SELECT id FROM item_unit_conversions WHERE item_id = ? AND unit_id = ? AND id <> ? LIMIT 1', [$itemId, $unitId, $id])->getRowArray();
            if ($dup !== null) {
                throw DomainValidationException::unprocessable(
                    'VAL-018b',
                    'Faktor konversi satuan jual harus lebih dari 0 dan kombinasi item-satuan tidak boleh duplikat.'
                );
            }

            $now = \App\Libraries\AppClock::dbNowWib();
            if ($isDefaultSales) {
                $db->query('UPDATE item_unit_conversions SET is_default_sales = FALSE, updated_at = ? WHERE item_id = ? AND id <> ?', [$now, $itemId, $id]);
            }

            $db->query(
                'UPDATE item_unit_conversions SET unit_id = ?, conversion_factor = ?, is_default_sales = ?, is_active = ?, updated_at = ? WHERE id = ?',
                [$unitId, $factor, $isDefaultSales, $isActive, $now, $id]
            );

            $this->recordAudit('UPDATE', 'item_unit_conversions', $id, "{$existing['item_code']} ({$existing['sales_unit_code']})", [
                'unit_id'           => (int) $existing['unit_id'],
                'conversion_factor' => bcadd((string) $existing['conversion_factor'], '0', 4),
                'is_default_sales'  => $this->toBool($existing['is_default_sales']),
                'is_active'         => $this->toBool($existing['is_active']),
            ], [
                'unit_id'           => $unitId,
                'conversion_factor' => $factor,
                'is_default_sales'  => $isDefaultSales,
                'is_active'         => $isActive,
            ], $actor);
        }, $this->db);
    }

    /**
     * @param array<string, mixed>|null $actor
     */
    public function toggleConversion(int $id, ?array $actor = null): bool
    {
        $existing = $this->repo->findConversion($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data konversi satuan jual tidak ditemukan.');
        }

        $currentlyActive = $this->toBool($existing['is_active']);
        $newStatus       = ! $currentlyActive;

        return $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $currentlyActive, $newStatus, $actor): bool {
            $db->query('UPDATE item_unit_conversions SET is_active = ?, updated_at = ? WHERE id = ?', [$newStatus, \App\Libraries\AppClock::dbNowWib(), $id]);

            $this->recordAudit(
                $newStatus ? 'UPDATE' : 'DEACTIVATE',
                'item_unit_conversions',
                $id,
                "{$existing['item_code']} ({$existing['sales_unit_code']})",
                ['is_active' => $currentlyActive],
                ['is_active' => $newStatus],
                $actor
            );

            return $newStatus;
        }, $this->db);
    }

    private function assertActiveUnit(int $unitId): void
    {
        if ($unitId <= 0) {
            throw DomainValidationException::unprocessable('VAL-018b', 'Satuan wajib dipilih dari daftar Master Satuan yang aktif.');
        }

        $unit = $this->repo->findUnit($unitId);
        if ($unit === null || ! $this->toBool($unit['is_active'] ?? false)) {
            throw DomainValidationException::unprocessable('VAL-018b', 'Satuan wajib dipilih dari daftar Master Satuan yang aktif.');
        }
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 't', 'true', 'y', 'on', 'yes'], true);
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     * @param array<string, mixed>|null $actor
     */
    private function recordAudit(
        string $action,
        string $entityType,
        int $entityId,
        string $entityLabel,
        ?array $oldValues,
        ?array $newValues,
        ?array $actor = null
    ): void {
        $userId   = $actor['user_id'] ?? null;
        $username = $actor['actor_username'] ?? null;
        $roleCode = $actor['role_code'] ?? null;

        if ($userId === null) {
            try {
                $session  = session();
                $userId   = $session->get('user_id');
                $username = $session->get('username');
                $roleCode = $session->get('role_code');
            } catch (\Throwable) {
                // CLI or isolated test context
            }
        }

        $this->audit->record([
            'event_category' => 'MASTER',
            'domain_code'    => 'SYS',
            'action'         => $action,
            'status'         => 'SUCCESS',
            'entity_type'    => $entityType,
            'entity_id'      => $entityId,
            'entity_label'   => $entityLabel,
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'user_id'        => $userId,
            'actor_username' => $username,
            'role_code'      => $roleCode,
        ]);
    }
}
