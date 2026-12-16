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
                'VAL-001',
                'Header Idempotency-Key wajib disertakan pada operasi tulis.',
                ['Idempotency-Key' => ['Wajib diisi.']]
            );
        }

        $cacheKey = 'idemp_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $scope) . '_' . hash('sha256', $key);
        if ($this->store()->get($cacheKey)) {
            throw DomainValidationException::conflict(
                'VAL-086',
                'Dokumen atau transaksi ini sudah diproses sebelumnya.'
            );
        }

        $this->store()->save($cacheKey, 1, $ttlSeconds);
    }
}
