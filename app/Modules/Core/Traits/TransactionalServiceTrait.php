<?php

namespace Modules\Core\Traits;

use Config\Database;
use Modules\Core\Exceptions\DomainException;

trait TransactionalServiceTrait
{
    protected function runInTransaction(callable $callback): mixed
    {
        $db = Database::connect();
        $db->transBegin();

        try {
            $result = $callback($db);
            if ($db->transStatus() === false) {
                throw new DomainException(
                    'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                    'VAL-004',
                    500
                );
            }
            $db->transCommit();
            return $result;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }
}
