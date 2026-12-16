<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Config\Services;
use Modules\Core\Exceptions\DomainException;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Traits\TransactionalServiceTrait;

class CoreMasterDataService
{
    use TransactionalServiceTrait;

    public function __construct(
        private readonly CoreMasterDataRepository $repo = new CoreMasterDataRepository()
    ) {}

    // =========================================================================
    // 1. MASTER SATUAN (units)
    // =========================================================================

    public function createUnit(array $input): int
    {
        $code        = strtoupper(trim((string) ($input['code'] ?? '')));
        $name        = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $isActive    = $this->toBool($input['is_active'] ?? true);

        return $this->runInTransaction(function ($db) use ($code, $name, $description, $isActive) {
            $dup = $db->query('SELECT id FROM units WHERE LOWER(code) = LOWER(?) LIMIT 1', [$code])->getRowArray();
            if ($dup !== null) {
                throw new DomainException("Kode satuan '{$code}' sudah terdaftar.", 'VAL-005', 422);
            }

            $now = date('Y-m-d H:i:sP');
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
            ]);

            return $id;
        });
    }

    public function updateUnit(int $id, array $input): void
    {
        $existing = $this->repo->findUnit($id);
        if ($existing === null) {
            throw new DomainException('Data satuan tidak ditemukan.', 'VAL-004', 404);
        }

        $code        = strtoupper(trim((string) ($input['code'] ?? '')));
        $name        = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $isActive    = $this->toBool($input['is_active'] ?? true);

        $this->runInTransaction(function ($db) use ($id, $existing, $code, $name, $description, $isActive) {
            $dup = $db->query('SELECT id FROM units WHERE LOWER(code) = LOWER(?) AND id <> ? LIMIT 1', [$code, $id])->getRowArray();
            if ($dup !== null) {
                throw new DomainException("Kode satuan '{$code}' sudah digunakan satuan lain.", 'VAL-005', 422);
            }

            $db->query(
                'UPDATE units SET code = ?, name = ?, description = ?, is_active = ?, updated_at = ? WHERE id = ?',
                [$code, $name, $description !== '' ? $description : null, $isActive, date('Y-m-d H:i:sP'), $id]
            );

            $this->recordAudit('UPDATE', 'units', $id, "{$code} - {$name}", [
                'code'        => $existing['code'],
                'name'        => $existing['name'],
                'description' => $existing['description'],
                'is_active'   => (bool) $existing['is_active'],
            ], [
                'code'        => $code,
                'name'        => $name,
                'description' => $description !== '' ? $description : null,
                'is_active'   => $isActive,
            ]);
        });
    }

    public function toggleUnit(int $id): bool
    {
        $existing = $this->repo->findUnit($id);
        if ($existing === null) {
            throw new DomainException('Data satuan tidak ditemukan.', 'VAL-004', 404);
        }

        $newStatus = ! (bool) $existing['is_active'];

        return $this->runInTransaction(function ($db) use ($id, $existing, $newStatus) {
            $db->query('UPDATE units SET is_active = ?, updated_at = ? WHERE id = ?', [$newStatus, date('Y-m-d H:i:sP'), $id]);

            $this->recordAudit(
                $newStatus ? 'UPDATE' : 'DEACTIVATE',
                'units',
                $id,
                "{$existing['code']} - {$existing['name']}",
                ['is_active' => (bool) $existing['is_active']],
                ['is_active' => $newStatus]
            );

            return $newStatus;
        });
    }

    // =========================================================================
    // 2. MASTER CUSTOMER (customers)
    // =========================================================================

    public function createCustomer(array $input): int
    {
        $code            = strtoupper(trim((string) ($input['code'] ?? '')));
        $name            = trim((string) ($input['name'] ?? ''));
        $contactInfo     = trim((string) ($input['contact_info'] ?? ''));
        $shippingAddress = trim((string) ($input['shipping_address'] ?? ''));
        $isActive        = $this->toBool($input['is_active'] ?? true);

        return $this->runInTransaction(function ($db) use ($code, $name, $contactInfo, $shippingAddress, $isActive) {
            $finalCode = $code !== '' ? $code : $this->repo->nextCustomerCode();
            $dup       = $db->query('SELECT id FROM customers WHERE LOWER(code) = LOWER(?) LIMIT 1', [$finalCode])->getRowArray();
            if ($dup !== null) {
                throw new DomainException("Kode customer '{$finalCode}' sudah terdaftar.", 'VAL-005', 422);
            }

            $now = date('Y-m-d H:i:sP');
            $row = $db->query(
                'INSERT INTO customers (code, name, shipping_address, contact_info, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id',
                [$finalCode, $name, $shippingAddress, $contactInfo, $isActive, $now, $now]
            )->getRowArray();

            $id = (int) ($row['id'] ?? 0);
            $this->recordAudit('CREATE', 'customers', $id, "{$finalCode} - {$name}", null, [
                'code'             => $finalCode,
                'name'             => $name,
                'contact_info'     => $contactInfo,
                'shipping_address' => $shippingAddress,
                'is_active'        => $isActive,
            ]);

            return $id;
        });
    }

    public function updateCustomer(int $id, array $input): void
    {
        $existing = $this->repo->findCustomer($id);
        if ($existing === null) {
            throw new DomainException('Data customer tidak ditemukan.', 'VAL-004', 404);
        }

        $name            = trim((string) ($input['name'] ?? ''));
        $contactInfo     = trim((string) ($input['contact_info'] ?? ''));
        $shippingAddress = trim((string) ($input['shipping_address'] ?? ''));
        $isActive        = $this->toBool($input['is_active'] ?? true);

        $this->runInTransaction(function ($db) use ($id, $existing, $name, $contactInfo, $shippingAddress, $isActive) {
            $db->query(
                'UPDATE customers SET name = ?, shipping_address = ?, contact_info = ?, is_active = ?, updated_at = ? WHERE id = ?',
                [$name, $shippingAddress, $contactInfo, $isActive, date('Y-m-d H:i:sP'), $id]
            );

            $this->recordAudit('UPDATE', 'customers', $id, "{$existing['code']} - {$name}", [
                'name'             => $existing['name'],
                'contact_info'     => $existing['contact_info'],
                'shipping_address' => $existing['shipping_address'],
                'is_active'        => (bool) $existing['is_active'],
            ], [
                'name'             => $name,
                'contact_info'     => $contactInfo,
                'shipping_address' => $shippingAddress,
                'is_active'        => $isActive,
            ]);
        });
    }

    public function toggleCustomer(int $id): bool
    {
        $existing = $this->repo->findCustomer($id);
        if ($existing === null) {
            throw new DomainException('Data customer tidak ditemukan.', 'VAL-004', 404);
        }

        $newStatus = ! (bool) $existing['is_active'];

        return $this->runInTransaction(function ($db) use ($id, $existing, $newStatus) {
            $db->query('UPDATE customers SET is_active = ?, updated_at = ? WHERE id = ?', [$newStatus, date('Y-m-d H:i:sP'), $id]);

            $this->recordAudit(
                $newStatus ? 'UPDATE' : 'DEACTIVATE',
                'customers',
                $id,
                "{$existing['code']} - {$existing['name']}",
                ['is_active' => (bool) $existing['is_active']],
                ['is_active' => $newStatus]
            );

            return $newStatus;
        });
    }

    // =========================================================================
    // 3. MASTER ITEM (items)
    // =========================================================================

    public function createItem(array $input): int
    {
        $itemType = strtoupper(trim((string) ($input['item_type'] ?? '')));
        $code     = strtoupper(trim((string) ($input['code'] ?? '')));
        $name     = trim((string) ($input['name'] ?? ''));
        $unitId   = (int) ($input['unit_id'] ?? 0);
        $isActive = $this->toBool($input['is_active'] ?? true);

        if (! in_array($itemType, ['FG', 'RM', 'JASA', 'QC_CONSUMABLE'], true)) {
            throw new DomainException('Tipe item tidak valid.', 'VAL-002', 422);
        }

        return $this->runInTransaction(function ($db) use ($itemType, $code, $name, $unitId, $isActive) {
            $finalCode = $code !== '' ? $code : $this->repo->nextItemCode($itemType);
            $dup       = $db->query('SELECT id FROM items WHERE LOWER(code) = LOWER(?) LIMIT 1', [$finalCode])->getRowArray();
            if ($dup !== null) {
                throw new DomainException("Kode item '{$finalCode}' sudah terdaftar.", 'VAL-005', 422);
            }

            $now = date('Y-m-d H:i:sP');
            $row = $db->query(
                'INSERT INTO items (code, name, item_type, unit_id, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id',
                [$finalCode, $name, $itemType, $unitId, $isActive, $now, $now]
            )->getRowArray();

            $id = (int) ($row['id'] ?? 0);
            $this->recordAudit('CREATE', 'items', $id, "{$finalCode} - {$name}", null, [
                'code'      => $finalCode,
                'name'      => $name,
                'item_type' => $itemType,
                'unit_id'   => $unitId,
                'is_active' => $isActive,
            ]);

            return $id;
        });
    }

    public function updateItem(int $id, array $input): void
    {
        $existing = $this->repo->findItem($id);
        if ($existing === null) {
            throw new DomainException('Data item tidak ditemukan.', 'VAL-004', 404);
        }

        $name     = trim((string) ($input['name'] ?? ''));
        $itemType = strtoupper(trim((string) ($input['item_type'] ?? (string) $existing['item_type'])));
        $unitId   = (int) ($input['unit_id'] ?? $existing['unit_id']);
        $isActive = $this->toBool($input['is_active'] ?? true);

        $this->runInTransaction(function ($db) use ($id, $existing, $name, $itemType, $unitId, $isActive) {
            $db->query(
                'UPDATE items SET name = ?, item_type = ?, unit_id = ?, is_active = ?, updated_at = ? WHERE id = ?',
                [$name, $itemType, $unitId, $isActive, date('Y-m-d H:i:sP'), $id]
            );

            $this->recordAudit('UPDATE', 'items', $id, "{$existing['code']} - {$name}", [
                'name'      => $existing['name'],
                'item_type' => $existing['item_type'],
                'unit_id'   => (int) $existing['unit_id'],
                'is_active' => (bool) $existing['is_active'],
            ], [
                'name'      => $name,
                'item_type' => $itemType,
                'unit_id'   => $unitId,
                'is_active' => $isActive,
            ]);
        });
    }

    public function toggleItem(int $id): bool
    {
        $existing = $this->repo->findItem($id);
        if ($existing === null) {
            throw new DomainException('Data item tidak ditemukan.', 'VAL-004', 404);
        }

        $newStatus = ! (bool) $existing['is_active'];

        return $this->runInTransaction(function ($db) use ($id, $existing, $newStatus) {
            $db->query('UPDATE items SET is_active = ?, updated_at = ? WHERE id = ?', [$newStatus, date('Y-m-d H:i:sP'), $id]);

            $this->recordAudit(
                $newStatus ? 'UPDATE' : 'DEACTIVATE',
                'items',
                $id,
                "{$existing['code']} - {$existing['name']}",
                ['is_active' => (bool) $existing['is_active']],
                ['is_active' => $newStatus]
            );

            return $newStatus;
        });
    }

    // =========================================================================
    // 4. KONVERSI SATUAN JUAL (item_unit_conversions)
    // =========================================================================

    public function createConversion(array $input): int
    {
        $itemId         = (int) ($input['item_id'] ?? 0);
        $unitId         = (int) ($input['unit_id'] ?? 0);
        $factor         = number_format((float) ($input['conversion_factor'] ?? 0), 4, '.', '');
        $isDefaultSales = $this->toBool($input['is_default_sales'] ?? false);
        $isActive       = $this->toBool($input['is_active'] ?? true);

        if (bccomp($factor, '0', 4) <= 0) {
            throw new DomainException('Faktor konversi harus lebih besar dari 0.', 'VAL-002', 422);
        }

        $item = $this->repo->findItem($itemId);
        if ($item === null || $item['item_type'] !== 'FG') {
            throw new DomainException('Konversi satuan jual hanya berlaku untuk item Barang Jadi (FG).', 'VAL-002', 422);
        }

        return $this->runInTransaction(function ($db) use ($itemId, $unitId, $factor, $isDefaultSales, $isActive, $item) {
            $dup = $db->query('SELECT id FROM item_unit_conversions WHERE item_id = ? AND unit_id = ? LIMIT 1', [$itemId, $unitId])->getRowArray();
            if ($dup !== null) {
                throw new DomainException('Kombinasi item dan satuan jual tersebut sudah terdaftar.', 'VAL-005', 422);
            }

            $now = date('Y-m-d H:i:sP');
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
            ]);

            return $id;
        });
    }

    public function updateConversion(int $id, array $input): void
    {
        $existing = $this->repo->findConversion($id);
        if ($existing === null) {
            throw new DomainException('Data konversi satuan jual tidak ditemukan.', 'VAL-004', 404);
        }

        $unitId         = (int) ($input['unit_id'] ?? $existing['unit_id']);
        $factor         = number_format((float) ($input['conversion_factor'] ?? 0), 4, '.', '');
        $isDefaultSales = $this->toBool($input['is_default_sales'] ?? false);
        $isActive       = $this->toBool($input['is_active'] ?? true);

        if (bccomp($factor, '0', 4) <= 0) {
            throw new DomainException('Faktor konversi harus lebih besar dari 0.', 'VAL-002', 422);
        }

        $this->runInTransaction(function ($db) use ($id, $existing, $unitId, $factor, $isDefaultSales, $isActive) {
            $itemId = (int) $existing['item_id'];
            $dup    = $db->query('SELECT id FROM item_unit_conversions WHERE item_id = ? AND unit_id = ? AND id <> ? LIMIT 1', [$itemId, $unitId, $id])->getRowArray();
            if ($dup !== null) {
                throw new DomainException('Kombinasi item dan satuan jual tersebut sudah terdaftar.', 'VAL-005', 422);
            }

            $now = date('Y-m-d H:i:sP');
            if ($isDefaultSales) {
                $db->query('UPDATE item_unit_conversions SET is_default_sales = FALSE, updated_at = ? WHERE item_id = ? AND id <> ?', [$now, $itemId, $id]);
            }

            $db->query(
                'UPDATE item_unit_conversions SET unit_id = ?, conversion_factor = ?, is_default_sales = ?, is_active = ?, updated_at = ? WHERE id = ?',
                [$unitId, $factor, $isDefaultSales, $isActive, $now, $id]
            );

            $this->recordAudit('UPDATE', 'item_unit_conversions', $id, "{$existing['item_code']} ({$existing['sales_unit_code']})", [
                'unit_id'           => (int) $existing['unit_id'],
                'conversion_factor' => (string) $existing['conversion_factor'],
                'is_default_sales'  => (bool) $existing['is_default_sales'],
                'is_active'         => (bool) $existing['is_active'],
            ], [
                'unit_id'           => $unitId,
                'conversion_factor' => $factor,
                'is_default_sales'  => $isDefaultSales,
                'is_active'         => $isActive,
            ]);
        });
    }

    public function toggleConversion(int $id): bool
    {
        $existing = $this->repo->findConversion($id);
        if ($existing === null) {
            throw new DomainException('Data konversi satuan jual tidak ditemukan.', 'VAL-004', 404);
        }

        $newStatus = ! (bool) $existing['is_active'];

        return $this->runInTransaction(function ($db) use ($id, $existing, $newStatus) {
            $db->query('UPDATE item_unit_conversions SET is_active = ?, updated_at = ? WHERE id = ?', [$newStatus, date('Y-m-d H:i:sP'), $id]);

            $this->recordAudit(
                $newStatus ? 'UPDATE' : 'DEACTIVATE',
                'item_unit_conversions',
                $id,
                "{$existing['item_code']} ({$existing['sales_unit_code']})",
                ['is_active' => (bool) $existing['is_active']],
                ['is_active' => $newStatus]
            );

            return $newStatus;
        });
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
     */
    private function recordAudit(
        string $action,
        string $entityType,
        int $entityId,
        string $entityLabel,
        ?array $oldValues,
        ?array $newValues
    ): void {
        $session = session();
        Services::auditLog()->record([
            'event_category' => 'MASTER',
            'domain_code'    => 'SYS',
            'action'         => $action,
            'status'         => 'SUCCESS',
            'entity_type'    => $entityType,
            'entity_id'      => $entityId,
            'entity_label'   => $entityLabel,
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'user_id'        => $session->get('user_id'),
            'actor_username' => $session->get('username'),
            'role_code'      => $session->get('role_code'),
        ]);
    }
}
