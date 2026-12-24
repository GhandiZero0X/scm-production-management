<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Repositories\PgRejectPriceSchemeRepository;
use App\Modules\D1\Repositories\RejectPriceSchemeRepositoryInterface;
use Config\Services;

class RejectPriceSchemeService
{
    /**
     * SRS Tabel 2.3 (UC-05): admin_master (CRUD), manager_sales (CRU), sales (R).
     *
     * @var list<string>
     */
    public const READ_ROLES = ['admin_master', 'manager_sales', 'sales'];

    /**
     * @var list<string>
     */
    public const WRITE_ROLES = ['admin_master', 'manager_sales'];

    /**
     * @var list<string>
     */
    public const DELETE_ROLES = ['admin_master'];

    private RejectPriceSchemeRepositoryInterface $repo;
    private AuditLogServiceInterface $auditLog;

    public function __construct(
        ?RejectPriceSchemeRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->repo     = $repo ?? new PgRejectPriceSchemeRepository();
        $this->auditLog = $auditLog ?? Services::auditLog();
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $actor
     *
     * @return list<array<string, mixed>>
     */
    public function list(array $filters = [], array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        return $this->repo->search($filters);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listActiveFgItems(array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        return $this->repo->listActiveFgItems();
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id, array $actor = []): ?array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        return $this->repo->findById($id);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function create(array $input, array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanWrite($resolved['role_code']);

        $validated = $this->validatePayload($input);

        return $this->repo->transaction(function () use ($validated, $resolved): array {
            $itemId = (int) $validated['item_id'];
            $this->repo->lockItemRejectRows($itemId);

            $oldActive = $this->repo->findActiveByItemId($itemId);
            if ($validated['is_active'] && $oldActive !== null) {
                $this->repo->deactivateActiveByItemId($itemId);
            }

            $newId = $this->repo->insert([
                'item_id'      => $itemId,
                'reject_price' => $validated['reject_price'],
                'is_active'    => $validated['is_active'],
            ]);

            $created = $this->repo->findById($newId) ?? [
                'id'           => $newId,
                'item_id'      => $itemId,
                'reject_price' => $validated['reject_price'],
                'is_active'    => $validated['is_active'],
            ];

            $label = trim((string) ($created['item_code'] ?? ('FG#' . $itemId))) . ' (Rp ' . $validated['reject_price'] . ')';
            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'CREATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'reject_price_schemes',
                'entity_id'      => $newId,
                'entity_label'   => $label,
                'old_values'     => $oldActive,
                'new_values'     => $created,
                'payload'        => ['unit_basis' => 'PCS', 'replaced_active_id' => $oldActive['id'] ?? null],
                'user_id'        => $resolved['user_id'] > 0 ? $resolved['user_id'] : null,
                'actor_username' => $resolved['actor_username'],
                'role_code'      => $resolved['role_code'] !== '' ? $resolved['role_code'] : null,
            ]);

            return $created;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function update(int $id, array $input, array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanWrite($resolved['role_code']);

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data harga khusus reject tidak ditemukan.');
        }

        if (! isset($input['item_id']) || (int) $input['item_id'] <= 0) {
            $input['item_id'] = (int) $existing['item_id'];
        }

        $validated = $this->validatePayload($input);

        return $this->repo->transaction(function () use ($id, $existing, $validated, $resolved): array {
            $itemId = (int) $validated['item_id'];
            $this->repo->lockItemRejectRows($itemId);

            if ($validated['is_active']) {
                $this->repo->deactivateActiveByItemId($itemId, $id);
            }

            $this->repo->update($id, [
                'item_id'      => $itemId,
                'reject_price' => $validated['reject_price'],
                'is_active'    => $validated['is_active'],
            ]);

            $updated = $this->repo->findById($id) ?? array_merge($existing, $validated);
            $label   = trim((string) ($updated['item_code'] ?? ('FG#' . $itemId))) . ' (Rp ' . $validated['reject_price'] . ')';

            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'UPDATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'reject_price_schemes',
                'entity_id'      => $id,
                'entity_label'   => $label,
                'old_values'     => $existing,
                'new_values'     => $updated,
                'payload'        => ['unit_basis' => 'PCS'],
                'user_id'        => $resolved['user_id'] > 0 ? $resolved['user_id'] : null,
                'actor_username' => $resolved['actor_username'],
                'role_code'      => $resolved['role_code'] !== '' ? $resolved['role_code'] : null,
            ]);

            return $updated;
        });
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function toggleStatus(int $id, array $actor = []): bool
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanDeleteOrDeactivate($resolved['role_code']);

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data harga khusus reject tidak ditemukan.');
        }

        $targetActive = ! PricingMathHelper::toBool($existing['is_active'] ?? false);

        return $this->repo->transaction(function () use ($id, $existing, $targetActive, $resolved): bool {
            $itemId = (int) $existing['item_id'];
            $this->repo->lockItemRejectRows($itemId);

            if ($targetActive) {
                $this->repo->deactivateActiveByItemId($itemId, $id);
            }

            $this->repo->update($id, [
                'item_id'      => $itemId,
                'reject_price' => (string) $existing['reject_price'],
                'is_active'    => $targetActive,
            ]);

            $updated = $this->repo->findById($id) ?? array_merge($existing, ['is_active' => $targetActive]);
            $label   = trim((string) ($existing['item_code'] ?? ('FG#' . $itemId))) . ' (Rp ' . $existing['reject_price'] . ')';

            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => $targetActive ? 'UPDATE' : 'DEACTIVATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'reject_price_schemes',
                'entity_id'      => $id,
                'entity_label'   => $label,
                'old_values'     => $existing,
                'new_values'     => $updated,
                'user_id'        => $resolved['user_id'] > 0 ? $resolved['user_id'] : null,
                'actor_username' => $resolved['actor_username'],
                'role_code'      => $resolved['role_code'] !== '' ? $resolved['role_code'] : null,
            ]);

            return $targetActive;
        });
    }

    /**
     * BR-01: Data terpakai di sales_order_items hanya dinonaktifkan, tidak di-hard-delete.
     *
     * @param array<string, mixed> $actor
     *
     * @return array{id: int, deleted: bool, deactivated: bool, used_in_transactions: bool}
     */
    public function delete(int $id, array $actor = []): array
    {
        $resolved = PricingMathHelper::resolveActor($actor);
        $this->assertCanDeleteOrDeactivate($resolved['role_code']);

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data harga khusus reject tidak ditemukan.');
        }

        return $this->repo->transaction(function () use ($id, $existing, $resolved): array {
            $usedInSo = $this->repo->isReferencedInSalesOrderItems($id);
            $label    = trim((string) ($existing['item_code'] ?? ('FG#' . $existing['item_id']))) . ' (Rp ' . $existing['reject_price'] . ')';

            if ($usedInSo) {
                $this->repo->update($id, [
                    'item_id'      => (int) $existing['item_id'],
                    'reject_price' => (string) $existing['reject_price'],
                    'is_active'    => false,
                ]);

                $updated = $this->repo->findById($id) ?? array_merge($existing, ['is_active' => false]);
                $this->auditLog->record([
                    'event_category' => 'MASTER',
                    'domain_code'    => 'D1',
                    'action'         => 'DEACTIVATE',
                    'status'         => 'SUCCESS',
                    'entity_type'    => 'reject_price_schemes',
                    'entity_id'      => $id,
                    'entity_label'   => $label,
                    'old_values'     => $existing,
                    'new_values'     => $updated,
                    'payload'        => ['reason' => 'used_in_sales_order_items'],
                    'user_id'        => $resolved['user_id'] > 0 ? $resolved['user_id'] : null,
                    'actor_username' => $resolved['actor_username'],
                    'role_code'      => $resolved['role_code'] !== '' ? $resolved['role_code'] : null,
                ]);

                return [
                    'id'                   => $id,
                    'deleted'              => false,
                    'deactivated'          => true,
                    'used_in_transactions' => true,
                ];
            }

            $this->repo->delete($id);
            $this->auditLog->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'D1',
                'action'         => 'DEACTIVATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'reject_price_schemes',
                'entity_id'      => $id,
                'entity_label'   => $label,
                'old_values'     => $existing,
                'new_values'     => null,
                'payload'        => ['hard_deleted' => true],
                'user_id'        => $resolved['user_id'] > 0 ? $resolved['user_id'] : null,
                'actor_username' => $resolved['actor_username'],
                'role_code'      => $resolved['role_code'] !== '' ? $resolved['role_code'] : null,
            ]);

            return [
                'id'                   => $id,
                'deleted'              => true,
                'deactivated'          => false,
                'used_in_transactions' => false,
            ];
        });
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{item_id: int, reject_price: string, is_active: bool}
     */
    private function validatePayload(array $input): array
    {
        $itemId = (int) ($input['item_id'] ?? 0);
        if ($itemId <= 0) {
            throw DomainValidationException::unprocessable('VAL-028', 'Item Barang Jadi (FG) wajib dipilih.');
        }

        $item = $this->repo->findItemById($itemId);
        if ($item === null || ! PricingMathHelper::toBool($item['is_active'] ?? false) || ($item['item_type'] ?? '') !== 'FG') {
            throw DomainValidationException::unprocessable(
                'VAL-028',
                'Harga khusus Reject hanya dapat diatur untuk item aktif bertipe Barang Jadi (FG).'
            );
        }

        $price = PricingMathHelper::normalizeDecimal(
            $input['reject_price'] ?? '',
            2,
            'VAL-028',
            'Harga khusus Reject harus lebih dari 0.'
        );

        if (bccomp($price, '0.00', 2) <= 0 || bccomp($price, '9999999999999.99', 2) > 0) {
            throw DomainValidationException::unprocessable(
                'VAL-028',
                'Harga khusus Reject harus lebih dari 0.'
            );
        }

        return [
            'item_id'      => $itemId,
            'reject_price' => $price,
            'is_active'    => PricingMathHelper::toBool($input['is_active'] ?? true),
        ];
    }

    private function assertCanRead(string $roleCode): void
    {
        if (! in_array($roleCode, self::READ_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-029',
                'Anda tidak memiliki hak akses untuk aksi ini.'
            );
        }
    }

    private function assertCanWrite(string $roleCode): void
    {
        if (! in_array($roleCode, self::WRITE_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-029',
                'Anda tidak memiliki hak akses untuk aksi ini.'
            );
        }
    }

    private function assertCanDeleteOrDeactivate(string $roleCode): void
    {
        if (! in_array($roleCode, self::DELETE_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-029',
                'Anda tidak memiliki hak akses untuk aksi ini.'
            );
        }
    }
}
