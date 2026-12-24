<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\ItemStandardCostRepositoryInterface;
use App\Modules\D3\Repositories\PgItemStandardCostRepository;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Master Harga Standar Item (RM, JASA, dan Perlengkapan QC) Service (UC-30, FR-D3-02, VAL-130..VAL-133).
 *
 * Item bertipe JASA (listrik, air, gas) bersifat non-inventori dan tidak pernah
 * menyentuh tabel gudang D2 (batches, stock_balances, stock_ledger).
 */
class ItemStandardCostService
{
    /**
     * UC-30 dan VAL-133: admin_master (CRUD), ppic_manager (CRU). Production tidak melihat harga standar.
     *
     * @var list<string>
     */
    public const READ_ROLES = ['admin_master', 'ppic_manager'];

    /**
     * @var list<string>
     */
    public const WRITE_ROLES = ['admin_master', 'ppic_manager'];

    /**
     * @var list<string>
     */
    public const DELETE_ROLES = ['admin_master'];

    /**
     * @var list<string>
     */
    public const ALLOWED_ITEM_TYPES = ['RM', 'JASA', 'QC_CONSUMABLE'];

    private ItemStandardCostRepositoryInterface $repo;
    private AuditLogServiceInterface $auditLog;
    private ?IdempotencyGuard $idempotency;
    private ?BaseConnection $db;

    public function __construct(
        ?ItemStandardCostRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?BaseConnection $db = null
    ) {
        $this->repo        = $repo ?? new PgItemStandardCostRepository();
        $this->auditLog    = $auditLog ?? Services::auditLog();
        $this->idempotency = $idempotency;
        $this->db          = $db;
    }

    private function claimIdempotency(string $action, ?string $key): void
    {
        if ($key === null) {
            return;
        }
        $guard = $this->idempotency ?? new IdempotencyGuard($this->db ?? Database::connect());
        $guard->claimInAuditLog('D3', $action, $key);
    }

    private function requireApiKey(array $resolved, ?string $key): ?string
    {
        if (($resolved['source'] ?? 'app') !== 'api') {
            return null;
        }
        $guard = $this->idempotency ?? new IdempotencyGuard($this->db ?? Database::connect());
        return $guard->requireKey($key);
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $actor
     *
     * @return list<array<string, mixed>>
     */
    public function list(array $filters = [], array $actor = []): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        return $this->repo->search($filters);
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return list<array<string, mixed>>
     */
    public function listEligibleItems(array $actor = []): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        return $this->repo->listActiveEligibleItems();
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id, array $actor = []): ?array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        $row = $this->repo->findById($id);
        if ($row === null || ! in_array((string) ($row['item_type'] ?? ''), self::ALLOWED_ITEM_TYPES, true)) {
            return null;
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array{item: array<string, mixed>, active: array<string, mixed>|null, history: list<array<string, mixed>>}
     */
    public function historyByItem(int $itemId, array $actor = []): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        $item = $this->repo->findItemById($itemId);
        if ($item === null) {
            throw DomainValidationException::notFound('VAL-004', 'Item tidak ditemukan.');
        }

        if (! in_array((string) ($item['item_type'] ?? ''), self::ALLOWED_ITEM_TYPES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-130',
                'Item bahan baku, jasa utilitas, atau Perlengkapan QC tidak ditemukan atau tidak aktif.',
                ['item_id' => ['Item harus bertipe RM, JASA, atau QC_CONSUMABLE.']]
            );
        }

        $history = $this->repo->findHistoryByItemId($itemId);
        $active  = null;
        foreach ($history as $row) {
            if (! empty($row['is_active'])) {
                $active = $row;
                break;
            }
        }

        return [
            'item'    => $item,
            'active'  => $active,
            'history' => $history,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function create(array $input, array $actor = [], ?string $idempotencyKey = null): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanWrite($resolved['role_code']);

        $cleanKey = $this->requireApiKey($resolved, $idempotencyKey);

        return $this->repo->transaction(function () use ($input, $resolved, $cleanKey): array {
            $this->claimIdempotency('CREATE', $cleanKey);
            $validated = $this->validatePayload($input, false);
            $itemId  = (int) $validated['item_id'];
            $actorId = $resolved['user_id'] > 0 ? $resolved['user_id'] : 1;

            $this->repo->lockItemStandardCostRows($itemId);
            $oldActive = $this->repo->findActiveByItemId($itemId);

            // Nonaktifkan tarif aktif lama terlebih dahulu sebelum menyimpan tarif aktif baru (VAL-132)
            if ($validated['is_active'] && $oldActive !== null) {
                $this->repo->deactivateActiveByItemId($itemId, null, $actorId);
            }

            $newId = $this->repo->insert([
                'item_id'        => $itemId,
                'standard_cost'  => $validated['standard_cost'],
                'effective_date' => $validated['effective_date'],
                'is_active'      => $validated['is_active'],
                'created_by'     => $actorId,
                'updated_by'     => null,
            ]);

            $created = $this->repo->findById($newId) ?? [
                'id'             => $newId,
                'item_id'        => $itemId,
                'item_code'      => $validated['item']['code'] ?? ('ITEM#' . $itemId),
                'item_name'      => $validated['item']['name'] ?? '',
                'item_type'      => $validated['item']['item_type'] ?? '',
                'unit_code'      => $validated['item']['unit_code'] ?? '',
                'standard_cost'  => $validated['standard_cost'],
                'effective_date' => $validated['effective_date'],
                'is_active'      => $validated['is_active'],
            ];

            $label = trim((string) ($created['item_code'] ?? ('ITEM#' . $itemId)))
                . ' - ' . trim((string) ($created['item_name'] ?? ''))
                . ' (Rp ' . $validated['standard_cost'] . ')';

            $this->recordAudit(
                'CREATE',
                $newId,
                $label,
                $oldActive,
                $created,
                [
                    'item_type'          => $validated['item']['item_type'] ?? null,
                    'replaced_active_id' => $oldActive['id'] ?? null,
                    'idempotency_key'    => $cleanKey,
                ],
                $resolved
            );

            return $created;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function update(int $id, array $input, array $actor = [], ?string $idempotencyKey = null): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanWrite($resolved['role_code']);
        $cleanKey = $this->requireApiKey($resolved, $idempotencyKey);

        return $this->repo->transaction(function () use ($id, $input, $resolved, $cleanKey): array {
            $this->claimIdempotency('UPDATE', $cleanKey);
            // Existing dibaca dan dikunci di dalam transaksi yang sama.
            $existing = $this->repo->findById($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Data harga standar item tidak ditemukan.');
            }
            $this->repo->lockItemStandardCostRows((int) $existing['item_id']);
            $existing = $this->repo->findById($id) ?? $existing;

            if (isset($input['item_id']) && (int) $input['item_id'] > 0
                && (int) $input['item_id'] !== (int) $existing['item_id']) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Harga standar tidak dapat dipindah ke item lain. Tambah harga standar baru untuk item tersebut.',
                    ['item_id' => ['Item harga standar tidak dapat diubah.']]
                );
            }
            $input['item_id'] = (int) $existing['item_id'];
            $validated = $this->validatePayload($input, true, $existing);

            if ($this->toBool($existing['is_active'] ?? false) && ! $validated['is_active']
                && $validated['effective_date'] <= (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d')) {
                $this->assertCanDeactivate($resolved['role_code']);
            }

            $itemId  = (int) $validated['item_id'];
            $actorId = $resolved['user_id'] > 0 ? $resolved['user_id'] : 1;

            if ($validated['is_active']) {
                $this->repo->deactivateActiveByItemId($itemId, $id, $actorId);
            }

            $this->repo->update($id, [
                'item_id'        => $itemId,
                'standard_cost'  => $validated['standard_cost'],
                'effective_date' => $validated['effective_date'],
                'is_active'      => $validated['is_active'],
                'updated_by'     => $actorId,
            ]);

            $updated = $this->repo->findById($id) ?? array_merge($existing, [
                'item_id'        => $itemId,
                'standard_cost'  => $validated['standard_cost'],
                'effective_date' => $validated['effective_date'],
                'is_active'      => $validated['is_active'],
                'updated_by'     => $actorId,
            ]);

            $label = trim((string) ($updated['item_code'] ?? ('ITEM#' . $itemId)))
                . ' - ' . trim((string) ($updated['item_name'] ?? ''))
                . ' (Rp ' . $validated['standard_cost'] . ')';

            $this->recordAudit(
                'UPDATE',
                $id,
                $label,
                $existing,
                $updated,
                ['item_type' => $updated['item_type'] ?? null, 'idempotency_key' => $cleanKey],
                $resolved
            );

            return $updated;
        });
    }

    /**
     * Soft-deactivate tarif standar (tidak hard delete agar snapshot HPP tetap terjaga).
     * Hanya admin_master yang diizinkan (VAL-133).
     *
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function deactivate(int $id, array $actor = [], ?string $idempotencyKey = null): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanDeactivate($resolved['role_code']);
        $cleanKey = $this->requireApiKey($resolved, $idempotencyKey);

        return $this->repo->transaction(function () use ($id, $resolved, $cleanKey): array {
            $this->claimIdempotency('DEACTIVATE', $cleanKey);
            $existing = $this->repo->findById($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Data harga standar item tidak ditemukan.');
            }
            $itemId  = (int) $existing['item_id'];
            $actorId = $resolved['user_id'] > 0 ? $resolved['user_id'] : 1;

            $this->repo->lockItemStandardCostRows($itemId);
            $existing = $this->repo->findById($id) ?? $existing;
            if (! $this->toBool($existing['is_active'] ?? false)) {
                return [
                    'id'          => $id,
                    'is_active'   => false,
                    'deactivated' => true,
                ];
            }

            $this->repo->update($id, [
                'is_active'  => false,
                'updated_by' => $actorId,
            ]);

            $updated = $this->repo->findById($id) ?? array_merge($existing, [
                'is_active'  => false,
                'updated_by' => $actorId,
            ]);

            $label = trim((string) ($existing['item_code'] ?? ('ITEM#' . $itemId)))
                . ' - ' . trim((string) ($existing['item_name'] ?? ''))
                . ' (Rp ' . $existing['standard_cost'] . ')';

            $this->recordAudit(
                'DEACTIVATE',
                $id,
                $label,
                $existing,
                $updated,
                ['referenced_in_snapshots' => $this->repo->isReferencedInSnapshots($id), 'idempotency_key' => $cleanKey],
                $resolved
            );

            return [
                'id'          => $id,
                'is_active'   => false,
                'deactivated' => true,
            ];
        });
    }

    /**
     * Toggle status aktif/nonaktif (khusus admin_master per VAL-133 & Tabel 2.3).
     *
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function toggleStatus(int $id, array $actor = [], ?string $idempotencyKey = null): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanDeactivate($resolved['role_code']);
        $cleanKey = $this->requireApiKey($resolved, $idempotencyKey);

        return $this->repo->transaction(function () use ($id, $resolved, $cleanKey): array {
            // Toggle dapat berakhir sebagai UPDATE atau DEACTIVATE,
            // keduanya diklaim agar key yang sama tidak memutar status lagi.
            $this->claimIdempotency('UPDATE', $cleanKey);
            $this->claimIdempotency('DEACTIVATE', $cleanKey);
            $existing = $this->repo->findById($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Data harga standar item tidak ditemukan.');
            }
            $itemId = (int) $existing['item_id'];
            $this->repo->lockItemStandardCostRows($itemId);
            $existing = $this->repo->findById($id) ?? $existing;
            $actorId = $resolved['user_id'] > 0 ? $resolved['user_id'] : 1;

            if ($this->toBool($existing['is_active'] ?? false)) {
                $this->repo->update($id, ['is_active' => false, 'updated_by' => $actorId]);
                $updated = $this->repo->findById($id) ?? array_merge($existing, ['is_active' => false, 'updated_by' => $actorId]);
                $label = trim((string) ($existing['item_code'] ?? ('ITEM#' . $itemId)))
                    . ' - ' . trim((string) ($existing['item_name'] ?? ''))
                    . ' (Rp ' . $existing['standard_cost'] . ')';
                $this->recordAudit('DEACTIVATE', $id, $label, $existing, $updated,
                    ['idempotency_key' => $cleanKey], $resolved);
                return $updated;
            }

            $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
            if ((string) ($existing['effective_date'] ?? '') > $today) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Harga standar terjadwal belum dapat diaktifkan sebelum tanggal berlakunya.',
                    ['effective_date' => ['Tanggal berlaku masih di masa depan.']]
                );
            }
            $item = $this->repo->findItemById($itemId);
            if ($item === null || ! $this->toBool($item['is_active'] ?? false) || ! in_array((string) ($item['item_type'] ?? ''), self::ALLOWED_ITEM_TYPES, true)) {
                throw DomainValidationException::unprocessable(
                    'VAL-130',
                    'Item bahan baku, jasa utilitas, atau Perlengkapan QC tidak ditemukan atau tidak aktif.',
                    ['item_id' => ['Item bahan baku, jasa utilitas, atau Perlengkapan QC tidak ditemukan atau tidak aktif.']]
                );
            }

            $this->repo->deactivateActiveByItemId($itemId, $id, $actorId);
            $this->repo->update($id, [
                'is_active'  => true,
                'updated_by' => $actorId,
            ]);

            $updated = $this->repo->findById($id) ?? array_merge($existing, [
                'is_active'  => true,
                'updated_by' => $actorId,
            ]);

            $label = trim((string) ($existing['item_code'] ?? ('ITEM#' . $itemId)))
                . ' - ' . trim((string) ($existing['item_name'] ?? ''))
                . ' (Rp ' . $existing['standard_cost'] . ')';

            $this->recordAudit(
                'UPDATE',
                $id,
                $label,
                $existing,
                $updated,
                ['activated_from_history' => true, 'idempotency_key' => $cleanKey],
                $resolved
            );

            return $updated;
        });
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $existing
     *
     * @return array{item_id: int, item: array<string, mixed>, standard_cost: string, effective_date: string, is_active: bool}
     */
    private function validatePayload(array $input, bool $isUpdate, ?array $existing = null): array
    {
        $itemId = (int) ($input['item_id'] ?? 0);
        if ($itemId <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-130',
                'Item bahan baku, jasa utilitas, atau Perlengkapan QC tidak ditemukan atau tidak aktif.',
                ['item_id' => ['Item RM, JASA, atau Perlengkapan QC wajib dipilih.']]
            );
        }

        $item = $this->repo->findItemById($itemId);
        if (
            $item === null
            || ! $this->toBool($item['is_active'] ?? false)
            || ! in_array((string) ($item['item_type'] ?? ''), self::ALLOWED_ITEM_TYPES, true)
        ) {
            throw DomainValidationException::unprocessable(
                'VAL-130',
                'Item bahan baku, jasa utilitas, atau Perlengkapan QC tidak ditemukan atau tidak aktif.',
                ['item_id' => ['Item bahan baku, jasa utilitas, atau Perlengkapan QC tidak ditemukan atau tidak aktif.']]
            );
        }

        $rawCost      = $input['standard_cost'] ?? ($isUpdate && $existing !== null ? ($existing['standard_cost'] ?? null) : null);
        $standardCost = $this->parseMoney($rawCost);
        if (
            $standardCost === null
            || bccomp($standardCost, '0.00', 2) < 0
            || bccomp($standardCost, '9999999999999.99', 2) > 0
        ) {
            throw DomainValidationException::unprocessable(
                'VAL-131',
                'Harga atau tarif standar harus berupa angka dan tidak boleh negatif.',
                ['standard_cost' => ['Harga atau tarif standar harus berupa angka dan tidak boleh negatif.']]
            );
        }

        if (array_key_exists('effective_date', $input)) {
            $effectiveDate = trim((string) $input['effective_date']);
        } elseif ($isUpdate && $existing !== null) {
            $effectiveDate = trim((string) ($existing['effective_date'] ?? ''));
        } else {
            $effectiveDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        }

        $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $effectiveDate);
        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $effectiveDate) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Format tanggal berlaku harus YYYY-MM-DD.',
                ['effective_date' => ['Format tanggal berlaku harus YYYY-MM-DD.']]
            );
        }

        $isActive = array_key_exists('is_active', $input)
            ? $this->toBool($input['is_active'])
            : ($isUpdate && $existing !== null ? $this->toBool($existing['is_active'] ?? true) : true);
        // Harga terjadwal masa depan tidak langsung aktif dan tidak
        // menonaktifkan harga yang sedang berlaku.
        $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        if ($effectiveDate > $today) {
            $isActive = false;
        }

        return [
            'item_id'        => $itemId,
            'item'           => $item,
            'standard_cost'  => $standardCost,
            'effective_date' => $effectiveDate,
            'is_active'      => $isActive,
        ];
    }

    private function parseMoney(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return bcadd((string) $value, '0', 2);
        }

        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $raw = str_replace(' ', '', trim((string) $value));
        if ($raw === '') {
            return null;
        }

        if (str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        }

        if (! is_numeric($raw)) {
            return null;
        }

        return bcadd($raw, '0', 2);
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array{user_id: int, actor_username: string, role_code: string, ip_address: string|null, user_agent: string|null, source: string}
     */
    private function resolveActor(array $actor): array
    {
        if ($actor !== []) {
            $userId   = (int) ($actor['user_id'] ?? $actor['id'] ?? 0);
            $username = trim((string) ($actor['actor_username'] ?? $actor['username'] ?? ''));
            $roleCode = trim((string) ($actor['role_code'] ?? ''));
            $ip       = isset($actor['ip_address']) ? (string) $actor['ip_address'] : (isset($actor['ip']) ? (string) $actor['ip'] : null);
            $ua       = isset($actor['user_agent']) ? substr((string) $actor['user_agent'], 0, 255) : null;
            $source   = trim((string) ($actor['source'] ?? 'app')) === 'api' ? 'api' : 'app';

            return [
                'user_id'        => $userId,
                'actor_username' => $username,
                'role_code'      => $roleCode,
                'ip_address'     => $ip,
                'user_agent'     => $ua,
                'source'         => $source,
            ];
        }

        try {
            $session = Services::session();

            return [
                'user_id'        => (int) ($session->get('user_id') ?? 0),
                'actor_username' => (string) ($session->get('username') ?? ''),
                'role_code'      => (string) ($session->get('role_code') ?? ''),
                'ip_address'     => null,
                'user_agent'     => null,
                'source'         => 'app',
            ];
        } catch (\Throwable) {
            return [
                'user_id'        => 0,
                'actor_username' => '',
                'role_code'      => '',
                'ip_address'     => null,
                'user_agent'     => null,
                'source'         => 'app',
            ];
        }
    }

    private function assertCanRead(string $roleCode): void
    {
        if (! in_array($roleCode, self::READ_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-133',
                'Anda tidak memiliki hak untuk mengubah Master Harga Standar Item.'
            );
        }
    }

    private function assertCanWrite(string $roleCode): void
    {
        if (! in_array($roleCode, self::WRITE_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-133',
                'Anda tidak memiliki hak untuk mengubah Master Harga Standar Item.'
            );
        }
    }

    private function assertCanDeactivate(string $roleCode): void
    {
        if (! in_array($roleCode, self::DELETE_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-133',
                'Anda tidak memiliki hak untuk mengubah Master Harga Standar Item.'
            );
        }
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     * @param array<string, mixed>      $payload
     * @param array<string, mixed>      $resolved
     */
    private function recordAudit(
        string $action,
        int $entityId,
        string $label,
        ?array $oldValues,
        ?array $newValues,
        array $payload,
        array $resolved
    ): void {
        $this->auditLog->record([
            'event_category' => 'MASTER',
            'domain_code'    => 'D3',
            'action'         => $action,
            'status'         => 'SUCCESS',
            'entity_type'    => 'item_standard_costs',
            'entity_id'      => $entityId,
            'entity_label'   => substr($label, 0, 150),
            'document_number'=> null,
            'parent_spbb_id' => null,
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'payload'        => $payload,
            'source'         => $resolved['source'] ?? 'app',
            'user_id'        => ($resolved['user_id'] ?? 0) > 0 ? $resolved['user_id'] : null,
            'actor_username' => ($resolved['actor_username'] ?? '') !== '' ? $resolved['actor_username'] : null,
            'role_code'      => ($resolved['role_code'] ?? '') !== '' ? $resolved['role_code'] : null,
            'ip_address'     => $resolved['ip_address'] ?? null,
            'user_agent'     => $resolved['user_agent'] ?? null,
        ]);
    }

    private function toBool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
    }
}
