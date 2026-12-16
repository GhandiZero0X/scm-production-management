<?php

declare(strict_types=1);

namespace Modules\Core\Traits;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Modules\Core\Exceptions\DomainException;

trait TransactionalServiceTrait
{
    protected function runInTransaction(callable $callback, ?BaseConnection $db = null): mixed
    {
        $conn = $db ?? Database::connect();
        $conn->transBegin();

        try {
            $result = $callback($conn);
            if ($conn->transStatus() === false) {
                throw new DomainException(
                    'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                    'VAL-004',
                    500
                );
            }
            $conn->transCommit();
            return $result;
        } catch (\Throwable $e) {
            $conn->transRollback();
            throw $e;
        }
    }
}
