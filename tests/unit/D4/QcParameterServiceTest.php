<?php

declare(strict_types=1);

use App\Modules\D4\Exceptions\DomainValidationException;
use App\Modules\D4\Repositories\QcParameterRepositoryInterface;
use App\Modules\D4\Services\QcParameterService;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\InMemoryAuditLogService;

final class QcParameterServiceTest extends CIUnitTestCase
{
    private function makeRepo(array $referencedIds = []): QcParameterRepositoryInterface
    {
        return new class ($referencedIds) implements QcParameterRepositoryInterface {
            /** @var array<int, array<string, mixed>> */
            public array $rows = [];

            /** @var list<string> */
            public array $events = [];

            /** @var list<int> */
            public array $referencedIds;

            public int $nextId = 1;

            /** @param list<int> $referencedIds */
            public function __construct(array $referencedIds = [])
            {
                $this->referencedIds = $referencedIds;
            }

            public function transaction(callable $callback): mixed
            {
                $this->events[] = 'tx_begin';
                try {
                    $res            = $callback();
                    $this->events[] = 'tx_commit';

                    return $res;
                } catch (\Throwable $e) {
                    $this->events[] = 'tx_rollback';
                    throw $e;
                }
            }

            public function findById(int $id): ?array
            {
                return $this->rows[$id] ?? null;
            }

            public function findByIdForUpdate(int $id): ?array
            {
                $this->events[] = 'lock:' . $id;

                return $this->rows[$id] ?? null;
            }

            public function existsByCodeLower(string $code, ?int $excludeId = null): bool
            {
                $needle = strtolower(trim($code));
                foreach ($this->rows as $id => $row) {
                    if ($excludeId !== null && $id === $excludeId) {
                        continue;
                    }
                    if (strtolower((string) ($row['code'] ?? '')) === $needle) {
                        return true;
                    }
                }

                return false;
            }

            public function search(array $filters = []): array
            {
                $out   = [];
                $q     = strtolower(trim((string) ($filters['q'] ?? '')));
                $stage = strtoupper(trim((string) ($filters['inspection_stage'] ?? '')));
                $type  = strtoupper(trim((string) ($filters['data_type'] ?? '')));
                $stat  = strtolower(trim((string) ($filters['status'] ?? '')));

                foreach ($this->rows as $row) {
                    if ($q !== '') {
                        $hay = strtolower((string) $row['code'] . ' ' . (string) $row['name']);
                        if (! str_contains($hay, $q)) {
                            continue;
                        }
                    }
                    if ($stage !== '' && $row['inspection_stage'] !== $stage) {
                        continue;
                    }
                    if ($type !== '' && $row['data_type'] !== $type) {
                        continue;
                    }
                    if ($stat === 'active' && empty($row['is_active'])) {
                        continue;
                    }
                    if ($stat === 'inactive' && ! empty($row['is_active'])) {
                        continue;
                    }

                    $out[] = $row;
                }

                return $out;
            }

            public function countByStage(): array
            {
                $counts = ['ALL' => 0, 'WO_L1' => 0, 'WO_L2' => 0, 'WO_L3' => 0, 'WO_QC' => 0, 'FINAL_IR' => 0];
                foreach ($this->rows as $row) {
                    $st = (string) $row['inspection_stage'];
                    if (array_key_exists($st, $counts)) {
                        $counts[$st]++;
                    }
                    $counts['ALL']++;
                }

                return $counts;
            }

            public function findCodesByPrefix(string $prefix): array
            {
                $out = [];
                foreach ($this->rows as $row) {
                    if (str_starts_with((string) $row['code'], $prefix)) {
                        $out[] = (string) $row['code'];
                    }
                }

                return $out;
            }

            public function insert(array $data): int
            {
                $id                = $this->nextId++;
                $this->events[]    = 'insert:' . $data['code'];
                $this->rows[$id]   = array_merge(['id' => $id], $data);

                return $id;
            }

            public function update(int $id, array $data): bool
            {
                if (! isset($this->rows[$id])) {
                    return false;
                }
                $this->events[]  = 'update:' . $id;
                $this->rows[$id] = array_merge($this->rows[$id], $data);

                return true;
            }

            public function isReferencedInInspections(int $id): bool
            {
                return in_array($id, $this->referencedIds, true);
            }
        };
    }

    /**
     * TC-D4-14-1: Simpan keempat tipe uji & seluruh 5 tahap inspeksi + Audit Log.
     */
    public function testTcD4141SavesAllFourDataTypesAcrossAllFiveStages(): void
    {
        $repo    = $this->makeRepo();
        $audit   = new InMemoryAuditLogService();
        $service = new QcParameterService($repo, $audit);

        $admin = ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master'];
        $qc    = ['user_id' => 7, 'actor_username' => 'qc_jfn', 'role_code' => 'qc_inspector'];

        // 1. WO_L1 + NUMERIC_RANGE (Indonesian comma decimal normalized via bcmath scale 2)
        $p1 = $service->create([
            'code'             => 'qcp-l1-01',
            'name'             => 'Suhu Minyak Penggorengan',
            'inspection_stage' => 'WO_L1',
            'data_type'        => 'NUMERIC_RANGE',
            'min_value'        => '160,00',
            'max_value'        => '180.00',
            'unit_label'       => '°C',
            'pass_label'       => 'Memenuhi Standar',
            'fail_label'       => 'Di Luar Standar',
            'is_mandatory'     => true,
        ], $admin);

        $this->assertSame('QCP-L1-01', $p1['code']);
        $this->assertSame('160.00', $p1['min_value']);
        $this->assertSame('180.00', $p1['max_value']);
        $this->assertSame('160,00 – 180,00 °C', $p1['standard_limit_display']);

        // 2. WO_L2 + NUMERIC_MAX (min_value must be forced null)
        $p2 = $service->create([
            'code'             => 'QCP-L2-01',
            'name'             => 'Kadar Air Keripik (%)',
            'inspection_stage' => 'WO_L2',
            'data_type'        => 'NUMERIC_MAX',
            'min_value'        => '999',
            'max_value'        => '2.00',
            'unit_label'       => '%',
            'pass_label'       => 'Memenuhi Standar',
            'fail_label'       => 'Di Atas Standar',
        ], $qc);

        $this->assertNull($p2['min_value']);
        $this->assertSame('2.00', $p2['max_value']);
        $this->assertSame('≤ 2,00 %', $p2['standard_limit_display']);

        // 3. WO_L3 + NUMERIC_MIN (max_value must be forced null)
        $p3 = $service->create([
            'code'             => 'QCP-L3-02',
            'name'             => 'Berat per Pak (gram)',
            'inspection_stage' => 'WO_L3',
            'data_type'        => 'NUMERIC_MIN',
            'min_value'        => '100',
            'max_value'        => '999',
            'unit_label'       => 'gram',
            'pass_label'       => 'Memenuhi Standar',
            'fail_label'       => 'Di Bawah Standar',
        ], $qc);

        $this->assertSame('100.00', $p3['min_value']);
        $this->assertNull($p3['max_value']);
        $this->assertSame('≥ 100,00 gram', $p3['standard_limit_display']);

        // 4. WO_QC + BOOLEAN_STATUS (min_value, max_value, unit_label forced null)
        $p4 = $service->create([
            'code'             => 'QCP-QC-01',
            'name'             => 'Deteksi Benda Asing (Metal Detector)',
            'inspection_stage' => 'WO_QC',
            'data_type'        => 'BOOLEAN_STATUS',
            'min_value'        => '10',
            'max_value'        => '20',
            'unit_label'       => 'mm',
            'pass_label'       => 'Lulus',
            'fail_label'       => 'Terdeteksi',
        ], $admin);

        $this->assertNull($p4['min_value']);
        $this->assertNull($p4['max_value']);
        $this->assertNull($p4['unit_label']);
        $this->assertSame('Status', $p4['standard_limit_display']);

        // 5. FINAL_IR + BOOLEAN_STATUS
        $p5 = $service->create([
            'code'             => 'QCP-FIN-01',
            'name'             => 'Kerapatan Segel',
            'inspection_stage' => 'FINAL_IR',
            'data_type'        => 'BOOLEAN_STATUS',
            'pass_label'       => 'Lulus',
            'fail_label'       => 'Bocor',
        ], $qc);

        $this->assertSame('FINAL_IR', $p5['inspection_stage']);
        $this->assertCount(5, $service->list([], $admin));

        // Update same record keeping its own code (should succeed)
        $updated = $service->update((int) $p1['id'], [
            'code'             => 'QCP-L1-01',
            'name'             => 'Suhu Minyak Penggorengan Standar',
            'inspection_stage' => 'WO_L1',
            'data_type'        => 'NUMERIC_RANGE',
            'min_value'        => '165.00',
            'max_value'        => '180.00',
            'unit_label'       => '°C',
            'pass_label'       => 'Memenuhi Standar',
            'fail_label'       => 'Di Luar Standar',
        ], $qc);

        $this->assertSame('165.00', $updated['min_value']);

        // Audit trail check (API-01: event_category = MASTER, domain_code = D4)
        $this->assertCount(6, $audit->records);
        $this->assertSame('MASTER', $audit->records[0]['event_category']);
        $this->assertSame('D4', $audit->records[0]['domain_code']);
        $this->assertSame('qc_parameters', $audit->records[0]['entity_type']);
        $this->assertSame('CREATE', $audit->records[0]['action']);
        $this->assertSame('UPDATE', $audit->records[5]['action']);
    }

    /**
     * TC-D4-14-2: Tolak kode duplikat case-insensitive, tolak NUMERIC_RANGE max < min,
     * dan tegakkan RBAC VAL-135 (production read-only, qc_inspector CRU, admin_master CRUD).
     */
    public function testTcD4142RejectsDuplicateCodeInvalidRangeAndUnauthorizedWrites(): void
    {
        $repo    = $this->makeRepo([1]); // id 1 is referenced in inspections
        $audit   = new InMemoryAuditLogService();
        $service = new QcParameterService($repo, $audit);

        $admin = ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master'];
        $qc    = ['user_id' => 7, 'actor_username' => 'qc_jfn', 'role_code' => 'qc_inspector'];
        $ppic  = ['user_id' => 4, 'actor_username' => 'ppic_jfn', 'role_code' => 'ppic_manager'];
        $prod  = ['user_id' => 5, 'actor_username' => 'prod_jfn', 'role_code' => 'production'];

        $existing = $service->create([
            'code'             => 'QCP-L1-01',
            'name'             => 'Suhu Minyak Penggorengan',
            'inspection_stage' => 'WO_L1',
            'data_type'        => 'NUMERIC_RANGE',
            'min_value'        => '160.00',
            'max_value'        => '180.00',
            'unit_label'       => '°C',
            'pass_label'       => 'Memenuhi Standar',
            'fail_label'       => 'Di Luar Standar',
        ], $admin);

        // 1. Duplicate code case-insensitive (qcp-l1-01 vs QCP-L1-01) -> 422 VAL-134
        try {
            $service->create([
                'code'             => 'qcp-l1-01',
                'name'             => 'Duplikat',
                'inspection_stage' => 'WO_L1',
                'data_type'        => 'BOOLEAN_STATUS',
                'pass_label'       => 'OK',
                'fail_label'       => 'Tidak OK',
            ], $admin);
            $this->fail('Expected VAL-134 for case-insensitive duplicate code');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-134', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // 2. NUMERIC_RANGE with max_value < min_value -> 422 VAL-134
        try {
            $service->create([
                'code'             => 'QCP-L1-02',
                'name'             => 'Rentang Terbalik',
                'inspection_stage' => 'WO_L1',
                'data_type'        => 'NUMERIC_RANGE',
                'min_value'        => '180.00',
                'max_value'        => '160.00',
                'pass_label'       => 'OK',
                'fail_label'       => 'Tidak OK',
            ], $admin);
            $this->fail('Expected VAL-134 for NUMERIC_RANGE max_value < min_value');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-134', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // 3. NUMERIC_MIN without min_value & NUMERIC_MAX without max_value -> 422 VAL-134
        try {
            $service->create([
                'code'             => 'QCP-L3-09',
                'name'             => 'Berat Tanpa Min',
                'inspection_stage' => 'WO_L3',
                'data_type'        => 'NUMERIC_MIN',
                'min_value'        => null,
                'pass_label'       => 'OK',
                'fail_label'       => 'Tidak OK',
            ], $admin);
            $this->fail('Expected VAL-134 for missing min_value');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-134', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // 4. Production & PPIC: read allowed, write rejected 403 VAL-135
        $this->assertCount(1, $service->list([], $prod));
        $this->assertCount(1, $service->list([], $ppic));
        $this->assertNotNull($service->find((int) $existing['id'], $prod));

        foreach ([$prod, $ppic] as $readOnlyActor) {
            foreach ([
                static fn () => $service->create([
                    'code'             => 'QCP-L1-99',
                    'name'             => 'Unauthorized',
                    'inspection_stage' => 'WO_L1',
                    'data_type'        => 'BOOLEAN_STATUS',
                    'pass_label'       => 'OK',
                    'fail_label'       => 'Tidak OK',
                ], $readOnlyActor),
                static fn () => $service->update((int) $existing['id'], ['name' => 'Hacked'], $readOnlyActor),
                static fn () => $service->deactivate((int) $existing['id'], $readOnlyActor),
                static fn () => $service->toggleStatus((int) $existing['id'], $readOnlyActor),
            ] as $attempt) {
                try {
                    $attempt();
                    $this->fail('Expected 403 VAL-135 for read-only role');
                } catch (DomainValidationException $e) {
                    $this->assertSame('VAL-135', $e->getErrorCode());
                    $this->assertSame(403, $e->getHttpStatus());
                }
            }
        }

        // 5. QC Inspector: CRU allowed, deactivate/toggleStatus forbidden (403 VAL-135)
        try {
            $service->deactivate((int) $existing['id'], $qc);
            $this->fail('Expected 403 VAL-135 for qc_inspector deactivate');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-135', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
        }

        // 6. Admin Master Data: soft-deactivate instead of hard delete when referenced (BR-01)
        $deactivated = $service->deactivate((int) $existing['id'], $admin);
        $this->assertFalse($deactivated['is_active']);
        $this->assertTrue($deactivated['deactivated']);
        $this->assertTrue($deactivated['referenced_in_inspections']);
        $this->assertNotNull($repo->findById((int) $existing['id']));

        // 7. Other roles: read & write forbidden (403 VAL-135)
        foreach (['sales', 'manager_so', 'warehouse', 'logistics', 'manajemen', ''] as $otherRole) {
            try {
                $service->list([], ['user_id' => 99, 'actor_username' => $otherRole, 'role_code' => $otherRole]);
                $this->fail('Expected 403 VAL-135 for role ' . $otherRole);
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-135', $e->getErrorCode());
                $this->assertSame(403, $e->getHttpStatus());
            }
        }
    }
}
