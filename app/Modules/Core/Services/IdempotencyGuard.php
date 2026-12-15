<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use CodeIgniter\Cache\CacheInterface;
use Modules\Core\Exceptions\DomainValidationException;

class IdempotencyGuard
{
    public function __construct(
        private readonly ?CacheInterface $cache = null
    ) {}

    private function store(): CacheInterface
    {
        return $this->cache ?? cache();
    }

    /**
     * Memastikan operasi tulis/posting tidak diproses ganda pada kunci yang sama.
     */
    public function ensureUnique(string $scope, string $idempotencyKey, int $ttlSeconds = 300): void
    {
        $key = trim($idempotencyKey);
        if ($key === '') {
            throw DomainValidationException::badRequest(
                'Header Idempotency-Key wajib disertakan pada operasi tulis.',
                'VAL-001',
                ['Idempotency-Key' => ['Wajib diisi.']]
            );
        }

        $cacheKey = 'idemp_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $scope) . '_' . hash('sha256', $key);
        if ($this->store()->get($cacheKey)) {
            throw DomainValidationException::conflict(
                'Dokumen atau transaksi ini sudah diproses sebelumnya.',
                'VAL-086'
            );
        }

        $this->store()->save($cacheKey, 1, $ttlSeconds);
    }
}
