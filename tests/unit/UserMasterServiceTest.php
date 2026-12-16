<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\UserRepository;
use Modules\Core\Services\UserMasterService;
use Tests\Support\D2\AbstractFakeDbConnection;
use Tests\Support\D2\InMemoryAuditLogService;
use Tests\Support\D2\TestDbResult;

final class UserMasterServiceTest extends CIUnitTestCase
{
    private function makeFakeDb(): AbstractFakeDbConnection
    {
        return new class extends AbstractFakeDbConnection {
            public array $users = [
                1 => [
                    'id'                       => 1,
                    'full_name'                => 'Andi Pratama',
                    'username'                 => 'admin_jfn',
                    'email'                    => 'admin@jfn.co.id',
                    'password_hash'            => 'hash',
                    'role_id'                  => 1,
                    'role_code'                => 'admin_master',
                    'role_name'                => 'Admin Master Data',
                    'is_active'                => 't',
                    'pin_hash'                 => 'pinhash',
                    'first_login_completed_at' => '2026-10-01 07:30:00+07',
                    'mfa_enabled'              => 't',
                    'failed_login_count'       => 5,
                    'locked_until'             => '2026-12-31 12:00:00+07',
                ],
            ];
            public array $roles = [
                1 => ['id' => 1, 'code' => 'admin_master', 'name' => 'Admin Master Data'],
                2 => ['id' => 2, 'code' => 'sales', 'name' => 'Sales Staff'],
            ];
            public array $recoveryCodes = [];
            public int $nextUserId = 2;

            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                $binds = is_array($binds) ? $binds : [];

                if (str_contains($sql, 'FROM users WHERE LOWER(username) = LOWER(?)')) {
                    $u = strtolower((string) ($binds[0] ?? ''));
                    foreach ($this->users as $row) {
                        if (strtolower($row['username']) === $u) {
                            return new TestDbResult([['id' => $row['id']]]);
                        }
                    }
                    return new TestDbResult([]);
                }

                if (str_contains($sql, 'FROM users WHERE LOWER(email) = LOWER(?)')) {
                    $e = strtolower((string) ($binds[0] ?? ''));
                    $ex = $binds[1] ?? null;
                    foreach ($this->users as $row) {
                        if (strtolower($row['email']) === $e && ($ex === null || (int) $row['id'] !== (int) $ex)) {
                            return new TestDbResult([['id' => $row['id']]]);
                        }
                    }
                    return new TestDbResult([]);
                }

                if (str_contains($sql, 'FROM roles WHERE id = ?')) {
                    $rid = (int) ($binds[0] ?? 0);
                    return isset($this->roles[$rid]) ? new TestDbResult([['id' => $rid]]) : new TestDbResult([]);
                }

                if (str_contains($sql, 'FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?')) {
                    $id = (int) ($binds[0] ?? 0);
                    return isset($this->users[$id]) ? new TestDbResult([$this->users[$id]]) : new TestDbResult([]);
                }

                if (str_contains($sql, 'INSERT INTO users')) {
                    $id                 = $this->nextUserId++;
                    $this->users[$id]   = [
                        'id'                       => $id,
                        'full_name'                => $binds[0],
                        'username'                 => $binds[1],
                        'email'                    => $binds[2],
                        'password_hash'            => $binds[3],
                        'role_id'                  => (int) $binds[4],
                        'role_code'                => $this->roles[(int) $binds[4]]['code'] ?? 'sales',
                        'role_name'                => $this->roles[(int) $binds[4]]['name'] ?? 'Sales Staff',
                        'is_active'                => (bool) $binds[5],
                        'pin_hash'                 => null,
                        'first_login_completed_at' => null,
                        'mfa_enabled'              => false,
                        'failed_login_count'       => 0,
                        'locked_until'             => null,
                    ];
                    return new TestDbResult([['id' => $id]]);
                }

                if (str_contains($sql, 'INSERT INTO user_recovery_codes')) {
                    $this->recoveryCodes[] = [
                        'user_id'   => (int) $binds[0],
                        'code_hash' => $binds[1],
                    ];
                    return new TestDbResult([]);
                }

                if (str_contains($sql, 'UPDATE users SET is_active = ?')) {
                    $id = (int) $binds[2];
                    if (isset($this->users[$id])) {
                        $this->users[$id]['is_active'] = (bool) $binds[0];
                    }
                    return new TestDbResult([]);
                }

                if (str_contains($sql, 'UPDATE users SET failed_login_count = 0, locked_until = NULL')) {
                    $id = (int) $binds[1];
                    if (isset($this->users[$id])) {
                        $this->users[$id]['failed_login_count'] = 0;
                        $this->users[$id]['locked_until']       = null;
                    }
                    return new TestDbResult([]);
                }

                return new TestDbResult([]);
            }
        };
    }

    public function testCreateUserEnforcesMfaDisabledAndGeneratesHashedRecoveryCodes(): void
    {
        $db      = $this->makeFakeDb();
        $audit   = new InMemoryAuditLogService();
        $service = new UserMasterService(new UserRepository($db), $audit, $db);

        $res = $service->createUser([
            'full_name' => 'Rudi Sales',
            'username'  => 'Rudi_Sales',
            'email'     => 'Rudi@JFN.co.id',
            'password'  => 'Secret123!',
            'role_id'   => 2,
            'is_active' => '1',
        ], ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);

        $this->assertSame(2, $res['user_id']);
        $this->assertCount(5, $res['recovery_codes']);
        $this->assertCount(5, $db->recoveryCodes);

        $created = $db->users[2];
        $this->assertSame('rudi_sales', $created['username']);
        $this->assertSame('rudi@jfn.co.id', $created['email']);
        $this->assertFalse($created['mfa_enabled']);
        $this->assertNull($created['pin_hash']);
        $this->assertNull($created['first_login_completed_at']);
        $this->assertTrue(password_verify('Secret123!', $created['password_hash']));
        $this->assertTrue(password_verify($res['recovery_codes'][0], $db->recoveryCodes[0]['code_hash']));

        $this->assertCount(1, $audit->records);
        $this->assertSame('CREATE', $audit->records[0]['action']);
        $this->assertSame('users', $audit->records[0]['entity_type']);
    }

    public function testCreateUserValidationsVal010ToVal013(): void
    {
        $db      = $this->makeFakeDb();
        $service = new UserMasterService(new UserRepository($db), new InMemoryAuditLogService(), $db);

        // VAL-010: missing required fields
        try {
            $service->createUser(['full_name' => '', 'username' => 'abc12', 'email' => 'a@b.c', 'role_id' => 2, 'password' => '12345678']);
            $this->fail('Expected VAL-010');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-010', $e->getErrorCode());
        }

        // VAL-011: duplicate username case-insensitive
        try {
            $service->createUser(['full_name' => 'Dup', 'username' => 'ADMIN_JFN', 'email' => 'new@jfn.co.id', 'role_id' => 2, 'password' => '12345678']);
            $this->fail('Expected VAL-011');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-011', $e->getErrorCode());
        }

        // VAL-012: invalid role
        try {
            $service->createUser(['full_name' => 'BadRole', 'username' => 'badrole1', 'email' => 'bad@jfn.co.id', 'role_id' => 999, 'password' => '12345678']);
            $this->fail('Expected VAL-012');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-012', $e->getErrorCode());
        }

        // VAL-013: password < 8
        try {
            $service->createUser(['full_name' => 'ShortPwd', 'username' => 'shortpwd', 'email' => 'short@jfn.co.id', 'role_id' => 2, 'password' => '123']);
            $this->fail('Expected VAL-013');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-013', $e->getErrorCode());
        }
    }

    public function testUnlockAndToggleActive(): void
    {
        $db      = $this->makeFakeDb();
        $audit   = new InMemoryAuditLogService();
        $service = new UserMasterService(new UserRepository($db), $audit, $db);

        $service->unlockAccount(1, ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);
        $this->assertSame(0, $db->users[1]['failed_login_count']);
        $this->assertNull($db->users[1]['locked_until']);
        $this->assertSame('SECURITY', $audit->records[0]['event_category']);

        // Self-deactivation blocked with VAL-014
        try {
            $service->toggleActive(1, ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);
            $this->fail('Expected VAL-014 on self-deactivation');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-014', $e->getErrorCode());
        }

        // Admin deactivates another user (no hard delete)
        $res = $service->createUser([
            'full_name' => 'Staff Dua',
            'username'  => 'staff_dua',
            'email'     => 'dua@jfn.co.id',
            'password'  => 'Secret123!',
            'role_id'   => 2,
        ], ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);

        $newStatus = $service->toggleActive($res['user_id'], ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']);
        $this->assertFalse($newStatus);
        $this->assertFalse($db->users[$res['user_id']]['is_active']);
    }
}
