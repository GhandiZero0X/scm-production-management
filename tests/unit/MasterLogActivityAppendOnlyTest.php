<?php

declare(strict_types=1);

use App\Models\Core\MasterLogActivityModel;
use CodeIgniter\Test\CIUnitTestCase;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Services\AuditLogService;
use Tests\Support\D2\AbstractFakeDbConnection;
use Tests\Support\D2\TestDbResult;

final class MasterLogActivityAppendOnlyTest extends CIUnitTestCase
{
    public function testMasterLogActivityModelBlocksUpdateWithVal122(): void
    {
        $model = new MasterLogActivityModel(new class extends AbstractFakeDbConnection {});

        try {
            $model->update(1, ['action' => 'TAMPERED']);
            $this->fail('Expected DomainValidationException VAL-122 on update().');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-122', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
            $this->assertSame(
                'Operasi ditolak: Master Log Activity bersifat append-only dan tidak dapat diubah atau dihapus.',
                $e->getMessage()
            );
        }
    }

    public function testMasterLogActivityModelBlocksDeleteWithVal122(): void
    {
        $model = new MasterLogActivityModel(new class extends AbstractFakeDbConnection {});

        try {
            $model->delete(1);
            $this->fail('Expected DomainValidationException VAL-122 on delete().');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-122', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
            $this->assertSame(
                'Operasi ditolak: Master Log Activity bersifat append-only dan tidak dapat diubah atau dihapus.',
                $e->getMessage()
            );
        }
    }

    public function testAuditLogServiceRecordValidatesDtoAndReturnsIsoWib(): void
    {
        $fakeDb = new class extends AbstractFakeDbConnection {
            public array $inserted = [];

            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                if (str_contains($sql, 'INSERT INTO master_log_activities')) {
                    $this->inserted[] = $binds;
                    return new TestDbResult([['id' => 101, 'created_at' => '2026-12-16 10:00:00+07']]);
                }

                return new TestDbResult([]);
            }
        };

        $service = new AuditLogService($fakeDb);
        $res     = $service->record([
            'event_category' => 'MASTER',
            'domain_code'    => 'SYS',
            'action'         => 'CREATE',
            'status'         => 'SUCCESS',
            'entity_type'    => 'units',
            'entity_id'      => 1,
            'entity_label'   => 'PCS - Pieces',
            'user_id'        => 1,
            'actor_username' => 'admin_jfn',
            'role_code'      => 'admin_master',
        ]);

        $this->assertSame(101, $res['log_id']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+07:00$/', $res['created_at']);
        $this->assertCount(1, $fakeDb->inserted);
    }

    public function testAuditLogServiceRecordRejectsInvalidCategoryAndMissingActor(): void
    {
        $fakeDb  = new class extends AbstractFakeDbConnection {};
        $service = new AuditLogService($fakeDb);

        try {
            $service->record([
                'event_category' => 'INVALID',
                'domain_code'    => 'SYS',
                'action'         => 'CREATE',
                'entity_type'    => 'units',
                'entity_label'   => 'PCS',
                'user_id'        => 1,
                'role_code'      => 'admin_master',
            ]);
            $this->fail('Expected VAL-002 for invalid event_category.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        try {
            $service->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'SYS',
                'action'         => 'CREATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'units',
                'entity_label'   => 'PCS',
                'source'         => 'app',
                'user_id'        => null,
            ]);
            $this->fail('Expected VAL-002 when user_id is null for successful app action.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }
    }

    public function testAuditLogServiceSearchRejectsInvertedDateRangeWithVal120(): void
    {
        $fakeDb  = new class extends AbstractFakeDbConnection {};
        $service = new AuditLogService($fakeDb);

        try {
            $service->search([
                'start_date' => '2026-12-20',
                'end_date'   => '2026-12-01',
            ]);
            $this->fail('Expected VAL-120 for start_date > end_date.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-120', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }
    }
}
