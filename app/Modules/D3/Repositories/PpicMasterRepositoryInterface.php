<?php

declare(strict_types=1);

namespace App\Modules\D3\Repositories;

use CodeIgniter\Database\BaseConnection;

interface PpicMasterRepositoryInterface
{
    public function connection(): BaseConnection;

    public function lockStandardCostsForItem(int $itemId): void;

    public function lockStandardCost(int $id): void;

    public function lockBomHeadersForProduct(int $itemFgId): void;

    public function lockBomHeader(int $id): void;
}
