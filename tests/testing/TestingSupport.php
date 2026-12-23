<?php

declare(strict_types=1);

namespace Tests\Testing;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;
use Config\Filters;
use Config\Security;
use Config\Services;

abstract class TestingSupport extends CIUnitTestCase
{
    protected ?BaseConnection $dbConn = null;

    protected function db(): BaseConnection
    {
        if ($this->dbConn === null) {
            // Grup tests bawaan CodeIgniter adalah SQLite :memory:, sedangkan
            // test case Admin, Warehouse, dan Production (D3) memeriksa
            // skema PostgreSQL hasil migrate dan seeder. Grup tests hanya
            // dipakai bila di .env sudah diarahkan ke PostgreSQL, selain itu
            // pakai koneksi default aplikasi.
            $config = new Database();
            $group  = ($config->tests['DBDriver'] ?? '') === 'Postgre' ? 'tests' : 'default';

            try {
                $this->dbConn = Database::connect($group);
                $this->dbConn->initialize();
            } catch (\Throwable $e) {
                $this->dbConn = Database::connect('default');
                $this->dbConn->initialize();
            }
        }

        return $this->dbConn;
    }

    protected function tableExists(string $table): bool
    {
        $row = $this->db()->query(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = ?",
            [$table]
        )->getRowArray();

        return $row !== null;
    }

    protected function columnExists(string $table, string $column): bool
    {
        $row = $this->db()->query(
            "SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND column_name = ?",
            [$table, $column]
        )->getRowArray();

        return $row !== null;
    }

    protected function constraintExists(string $table, string $constraintName): bool
    {
        $row = $this->db()->query(
            "SELECT 1
             FROM pg_constraint c
             JOIN pg_class t ON t.oid = c.conrelid
             WHERE t.relname = ? AND c.conname = ?",
            [$table, $constraintName]
        )->getRowArray();

        return $row !== null;
    }

    /**
     * Hitung baris hasil query sederhana untuk test case Admin, Warehouse,
     * dan Production (D3). $from boleh nama tabel, join, atau subquery
     * dalam kurung dengan alias, misalnya "(SELECT ...) x".
     *
     * @param list<mixed> $binds
     */
    protected function countRows(string $from, string $where = '1 = 1', array $binds = []): int
    {
        $row = $this->db()->query(
            "SELECT COUNT(*) AS total FROM {$from} WHERE {$where}",
            $binds
        )->getRowArray();

        return (int) ($row['total'] ?? 0);
    }

    /**
     * @return list<string>
     */
    protected function registeredRouteUris(): array
    {
        $routes = Services::routes();
        $routes->loadRoutes();
        $uris   = [];
        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', '*'] as $verb) {
            foreach ($routes->getRoutes($verb) as $from => $to) {
                $uris[] = strtolower((string) $from);
            }
        }

        return array_values(array_unique($uris));
    }

    protected function assertRouteKeywordRegistered(string $keyword, string $message = ''): void
    {
        $needle  = strtolower($keyword);
        $matched = array_filter(
            $this->registeredRouteUris(),
            static fn (string $uri): bool => str_contains($uri, $needle)
        );

        $this->assertNotEmpty(
            $matched,
            $message !== '' ? $message : "Route dengan pola '{$keyword}' harus terdaftar pada konfigurasi Routes."
        );
    }

    /**
     * @return list<string>
     */
    protected function findProjectFiles(string $relativeDir, string $extension = 'php'): array
    {
        $root = ROOTPATH . ltrim($relativeDir, '/\\');
        if (! is_dir($root)) {
            return [];
        }

        $files = [];
        $iter  = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($iter as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === strtolower($extension)) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    protected function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    protected function resolveSafeRedirect(?string $target, string $fallback = '/dashboard'): string
    {
        if ($target === null || trim($target) === '') {
            return $fallback;
        }

        $clean = trim($target);
        if (preg_match('/[\r\n\0\\\\]/', $clean) === 1) {
            return $fallback;
        }
        if (str_starts_with($clean, '//') || ! str_starts_with($clean, '/')) {
            return $fallback;
        }

        return $clean;
    }

    protected function calculateProgressiveDiscount(float $qtyBase, float $unitPrice, array $tiers): float
    {
        $totalDiscount = 0.0;
        foreach ($tiers as $tier) {
            $min = (float) ($tier['min_qty'] ?? 0);
            $max = $tier['max_qty'] !== null ? (float) $tier['max_qty'] : INF;
            $pct = (float) ($tier['discount_pct'] ?? 0);
            if ($qtyBase <= $min) {
                continue;
            }
            $tierQty = min($qtyBase, $max) - $min;
            if ($tierQty > 0) {
                $totalDiscount += ($tierQty * $unitPrice) * ($pct / 100.0);
            }
        }

        return round($totalDiscount, 2);
    }

    protected function assertGlobalCsrfEnabled(): void
    {
        $filters = config(Filters::class);
        $before  = $filters->globals['before'] ?? [];
        $hasCsrf = array_key_exists('csrf', $before) || in_array('csrf', $before, true);
        $this->assertTrue($hasCsrf, 'Filter global CSRF wajib aktif pada app/Config/Filters.php.');

        $security = config(Security::class);
        $this->assertNotEmpty($security->tokenName);
    }
}
