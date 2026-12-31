<?php

declare(strict_types=1);

use App\Contracts\D2\InventoryAvailabilityServiceInterface;
use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\InventoryAvailabilityService;
use App\Modules\D3\Repositories\PgWorkOrderRepository;
use App\Modules\D3\Services\WorkOrderService;
use CodeIgniter\Database\Config as DatabaseConfig;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Bukti konkurensi reservasi WH-PROD saat rilis WO.
 *
 * Dua proses merilis dua WO dari PRO berbeda pada saat yang sama, saldo
 * WH-PROD hanya cukup untuk satu WO. Total qty_from_wh_prod tidak boleh
 * melebihi saldo itu, WO yang kalah harus meminta kekurangannya lewat
 * SPBB Awal.
 *
 * Tes ini butuh PostgreSQL uji terisolasi dan hanya jalan bila env
 * SCM_WH_PROD_TEST_DSN (mis. pgsql:host=127.0.0.1;port=55432;dbname=scm_test),
 * SCM_WH_PROD_TEST_USER, dan SCM_WH_PROD_TEST_PASS diisi. Skema mini
 * khusus tes dibuat dan dihapus di database uji itu, skema aplikasi
 * tidak disentuh.
 */
final class WorkOrderReleaseWhProdConcurrencyTest extends CIUnitTestCase
{
    private const SCHEMA = 'wh_prod_release_concurrency';

    public function testConcurrentReleasesDoNotReserveSameWhProdLeftoverTwice(): void
    {
        $dsn  = (string) (getenv('SCM_WH_PROD_TEST_DSN') ?: '');
        $user = (string) (getenv('SCM_WH_PROD_TEST_USER') ?: '');
        $pass = (string) (getenv('SCM_WH_PROD_TEST_PASS') ?: '');
        if ($dsn === '' || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Isi SCM_WH_PROD_TEST_DSN/USER/PASS ke PostgreSQL uji terisolasi untuk menjalankan tes konkurensi ini.');
        }

        $this->setUpIsolatedSchema($dsn, $user, $pass);

        $dir = sys_get_temp_dir() . '/wh-prod-release-' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);

        try {
            $pids = [];
            foreach ([1, 2] as $woId) {
                $pid = pcntl_fork();
                $this->assertNotSame(-1, $pid, 'pcntl_fork gagal.');
                if ($pid === 0) {
                    // Proses anak: jangan mencetak apa pun, hasil lewat file.
                    $this->runReleaseChild($woId, $dsn, $user, $pass, $dir);
                    exit(0);
                }
                $pids[$woId] = $pid;
            }

            $deadline = microtime(true) + 15;
            while (! (file_exists($dir . '/ready-1') && file_exists($dir . '/ready-2'))) {
                if (microtime(true) > $deadline) {
                    $this->fail('Proses rilis tidak siap bersamaan.');
                }
                usleep(5000);
            }
            file_put_contents($dir . '/go', '1');

            foreach ($pids as $woId => $pid) {
                pcntl_waitpid($pid, $status);
                $this->assertTrue(pcntl_wifexited($status), "Proses rilis WO {$woId} tidak selesai normal.");
                $this->assertSame(0, pcntl_wexitstatus($status), "Proses rilis WO {$woId} gagal: " . (string) @file_get_contents($dir . '/result-' . $woId . '.json'));
            }

            $results = [];
            foreach ([1, 2] as $woId) {
                $results[$woId] = json_decode((string) file_get_contents($dir . '/result-' . $woId . '.json'), true);
                $this->assertTrue($results[$woId]['released'] ?? false, "WO {$woId} harus tetap terilis.");
            }

            $pdo = $this->connect($dsn, $user, $pass);
            $reserved = $pdo->query(
                'SELECT qty_from_wh_prod::text AS qty FROM ' . self::SCHEMA . '.wo_bom_snapshots ORDER BY qty_from_wh_prod ASC'
            )->fetchAll(PDO::FETCH_COLUMN);
            $statuses = $pdo->query(
                'SELECT status FROM ' . self::SCHEMA . '.work_orders ORDER BY id ASC'
            )->fetchAll(PDO::FETCH_COLUMN);
            $pdo->exec('DROP SCHEMA ' . self::SCHEMA . ' CASCADE');
            $pdo = null;

            // Saldo WH-PROD 10 hanya boleh terambil sekali. Tanpa kunci
            // reservasi kedua WO membaca sisa 10 yang sama dan totalnya 20.
            $this->assertSame(['0.0000', '10.0000'], $reserved);
            $this->assertSame(['Released', 'Released'], $statuses);

            // WO yang tidak kebagian sisa meminta penuh 10 lewat SPBB Awal,
            // WO yang kebagian tidak meminta SPBB.
            $spbbQtys = array_map(
                static fn (array $r): array => $r['spbb_qty_requested'] ?? [],
                array_values($results)
            );
            sort($spbbQtys);
            $this->assertSame([[], ['10.0000']], $spbbQtys);
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
    }

    private function runReleaseChild(int $woId, string $dsn, string $user, string $pass, string $dir): void
    {
        try {
            $params = $this->parseDsn($dsn);
            $db     = DatabaseConfig::connect([
                'DSN'        => '',
                'hostname'   => $params['host'] ?? '127.0.0.1',
                'username'   => $user,
                'password'   => $pass,
                'database'   => $params['dbname'] ?? '',
                'schema'     => self::SCHEMA,
                'DBDriver'   => 'Postgre',
                'DBPrefix'   => '',
                'pConnect'   => false,
                'DBDebug'    => true,
                'charset'    => 'utf8',
                'port'       => (int) ($params['port'] ?? 5432),
            ], false);

            // Jeda sesudah cek ketersediaan memperlebar jendela race:
            // tanpa kunci, kedua proses sudah membaca sisa yang sama
            // sebelum salah satu commit.
            $avail = new class(new InventoryAvailabilityService($db)) implements InventoryAvailabilityServiceInterface {
                public function __construct(private InventoryAvailabilityService $inner)
                {
                }

                public function checkRmStock(array $requiredItems): array
                {
                    $result = $this->inner->checkRmStock($requiredItems);
                    usleep(400000);

                    return $result;
                }
            };
            $spbb = new class implements SpbbRequestServiceInterface {
                /** @var list<string> */
                public array $qtyRequested = [];

                public function createRequest(array $payload, ?string $idempotencyKey = null): array
                {
                    foreach (($payload['items'] ?? []) as $item) {
                        $this->qtyRequested[] = (string) $item['qty_requested'];
                    }

                    return ['id' => 1, 'status' => 'Draft'];
                }
            };
            $audit = new class implements AuditLogServiceInterface {
                public function record(array $dto): array
                {
                    return ['id' => 1];
                }

                public function search(array $filter = []): array
                {
                    return [];
                }
            };

            $service = new WorkOrderService(new PgWorkOrderRepository($db), $audit, $avail, $spbb);

            file_put_contents($dir . '/ready-' . $woId, '1');
            $deadline = microtime(true) + 15;
            while (! file_exists($dir . '/go')) {
                if (microtime(true) > $deadline) {
                    throw new RuntimeException('Batas waktu menunggu start bersamaan habis.');
                }
                usleep(2000);
            }

            $res = $service->releaseWorkOrder($woId, ['id' => 5, 'role_code' => 'production', 'username' => 'prod_jfn']);
            file_put_contents($dir . '/result-' . $woId . '.json', json_encode([
                'released'           => $res['released'] ?? false,
                'spbb_qty_requested' => $spbb->qtyRequested,
            ]));
        } catch (Throwable $e) {
            file_put_contents($dir . '/result-' . $woId . '.json', json_encode([
                'released' => false,
                'error'    => $e->getMessage(),
            ]));
            exit(1);
        }
    }

    private function connect(string $dsn, string $user, string $pass): PDO
    {
        return new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** @return array<string, string> */
    private function parseDsn(string $dsn): array
    {
        $params = [];
        foreach (explode(';', preg_replace('/^pgsql:/', '', $dsn) ?? '') as $part) {
            if (str_contains($part, '=')) {
                [$key, $value]      = explode('=', $part, 2);
                $params[trim($key)] = trim($value);
            }
        }

        return $params;
    }

    private function setUpIsolatedSchema(string $dsn, string $user, string $pass): void
    {
        $pdo    = $this->connect($dsn, $user, $pass);
        $schema = self::SCHEMA;
        $pdo->exec("DROP SCHEMA IF EXISTS {$schema} CASCADE");
        $pdo->exec("CREATE SCHEMA {$schema}");
        $pdo->exec("SET search_path TO {$schema}");
        $pdo->exec(<<<'SQL'
            CREATE TABLE units (id INT PRIMARY KEY, code TEXT NOT NULL);
            CREATE TABLE items (
                id INT PRIMARY KEY, code TEXT NOT NULL, name TEXT NOT NULL,
                item_type TEXT NOT NULL, is_active BOOLEAN NOT NULL DEFAULT TRUE,
                unit_id INT NOT NULL, net_weight_grams NUMERIC(15,4),
                shelf_life_months INT
            );
            CREATE TABLE warehouses (id INT PRIMARY KEY, code TEXT NOT NULL);
            CREATE TABLE batches (id INT PRIMARY KEY, batch_number TEXT NOT NULL, expired_date DATE);
            CREATE TABLE stock_balances (
                item_id INT NOT NULL, warehouse_id INT NOT NULL, batch_id INT NOT NULL,
                sales_order_id INT, qty_on_hand NUMERIC(15,4) NOT NULL
            );
            CREATE TABLE production_orders (
                id INT PRIMARY KEY, pro_number TEXT NOT NULL, pro_type TEXT NOT NULL,
                item_fg_id INT NOT NULL, qty_target NUMERIC(15,4) NOT NULL,
                status TEXT NOT NULL, batch_number TEXT, batch_started_at TIMESTAMPTZ,
                updated_at TIMESTAMPTZ
            );
            CREATE TABLE work_orders (
                id INT PRIMARY KEY, pro_id INT NOT NULL, wo_number TEXT NOT NULL,
                wo_type TEXT NOT NULL, status TEXT NOT NULL, qc_status TEXT NOT NULL,
                qty_target NUMERIC(15,4) NOT NULL, released_by INT,
                released_at TIMESTAMPTZ, updated_at TIMESTAMPTZ
            );
            CREATE TABLE wo_bom_snapshots (
                id INT PRIMARY KEY, work_order_id INT NOT NULL, item_id INT NOT NULL,
                item_type_snapshot TEXT NOT NULL, qty_required NUMERIC(15,4) NOT NULL,
                qty_from_wh_prod NUMERIC(15,4) NOT NULL DEFAULT 0,
                qty_consumed NUMERIC(15,4) NOT NULL DEFAULT 0,
                qty_consumed_posted NUMERIC(15,4) NOT NULL DEFAULT 0,
                standard_cost_snapshot NUMERIC(15,2) NOT NULL DEFAULT 0
            );
            CREATE TABLE spbb_documents (id INT PRIMARY KEY, wo_id INT, status TEXT NOT NULL);
            CREATE TABLE spbb_items (
                spbb_id INT NOT NULL, item_id INT NOT NULL,
                qty_issued NUMERIC(15,4) NOT NULL DEFAULT 0
            );

            INSERT INTO units VALUES (1, 'KG');
            INSERT INTO items VALUES
                (1, 'FG-01', 'Produk Jadi', 'FG', TRUE, 1, 100, 6),
                (4, 'RM-KTG-01', 'Kentang', 'RM', TRUE, 1, NULL, NULL);
            INSERT INTO warehouses VALUES (2, 'WH-PROD');
            INSERT INTO batches VALUES (1, 'BTH-RM-001', DATE '2099-01-01');
            INSERT INTO stock_balances VALUES (4, 2, 1, NULL, 10.0000);
            INSERT INTO production_orders VALUES
                (1, 'PRO-1', 'TUNGGAL', 1, 100, 'Draft', 'BTH-PRO-000001', NULL, NULL),
                (2, 'PRO-2', 'TUNGGAL', 1, 100, 'Draft', 'BTH-PRO-000002', NULL, NULL);
            INSERT INTO work_orders VALUES
                (1, 1, 'WO-1-L1', 'L1', 'Draft', 'PENDING', 100, NULL, NULL, NULL),
                (2, 2, 'WO-2-L1', 'L1', 'Draft', 'PENDING', 100, NULL, NULL, NULL);
            INSERT INTO wo_bom_snapshots
                (id, work_order_id, item_id, item_type_snapshot, qty_required, standard_cost_snapshot)
            VALUES
                (10, 1, 4, 'RM', 10.0000, 1000.00),
                (20, 2, 4, 'RM', 10.0000, 1000.00);
            SQL);
        // Tutup koneksi induk sebelum fork agar anak tidak mewarisinya.
        $pdo = null;
    }
}
