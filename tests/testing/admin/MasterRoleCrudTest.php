<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use App\Libraries\RoleDashboardService;
use App\Models\Core\RoleModel;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\RolePermissionRepository;
use Modules\Core\Services\AuditLogService;
use Modules\Core\Services\RolePermissionService;
use Tests\Testing\TestingSupport;

/**
 * Pengujian lengkap CRUD Master Role (roles & role_permissions),
 * proteksi 9 role inti sistem, proteksi izin sys.master.manage pada admin_master,
 * pengaman relasi users saat hapus, audit log master_log_activities,
 * serta kompatibilitas dashboard & sidebar untuk role kustom.
 *
 * @group whitebox
 */
final class MasterRoleCrudTest extends TestingSupport
{
    public function testMasterRoleRoutesModelAndSecurityStandards(): void
    {
        $this->assertTrue($this->tableExists('roles'));
        $this->assertTrue($this->tableExists('permissions'));
        $this->assertTrue($this->tableExists('role_permissions'));
        $this->assertTrue($this->tableExists('users'));
        $this->assertTrue($this->tableExists('master_log_activities'));

        // 1. Verifikasi route CRUD Master Role terdaftar
        $uris = $this->registeredRouteUris();
        $this->assertContains('admin/roles', $uris);
        $this->assertContains('admin/roles/create', $uris);
        $this->assertContains('admin/roles/([0-9]+)/edit', $uris);
        $this->assertContains('admin/roles/([0-9]+)', $uris);
        $this->assertContains('admin/roles/([0-9]+)/delete', $uris);
        $this->assertContains('admin/roles/([0-9]+)/permissions', $uris);

        // 2. Verifikasi RoleModel protectFields & allowedFields (tanpa 'id')
        $model = new RoleModel($this->db());
        $ref   = new \ReflectionClass($model);

        $protectProp = $ref->getProperty('protectFields');
        $protectProp->setAccessible(true);
        $this->assertTrue($protectProp->getValue($model), 'RoleModel wajib mengaktifkan $protectFields = true.');

        $allowedProp = $ref->getProperty('allowedFields');
        $allowedProp->setAccessible(true);
        $allowed = $allowedProp->getValue($model);
        $this->assertSame(['code', 'name', 'description'], $allowed);
        $this->assertNotContains('id', $allowed);

        // 3. Verifikasi CSRF global & Filter RBAC sys.master.manage
        $this->assertGlobalCsrfEnabled();
        $filterSrc = (string) file_get_contents(ROOTPATH . 'app/Filters/AdminMasterFilter.php');
        $this->assertStringContainsString('sys.master.manage', $filterSrc, 'AdminMasterFilter wajib memverifikasi hak akses sys.master.manage.');

        // 4. Verifikasi view roles menggunakan esc(), csrf_field(), dan bebas kode spesifikasi internal
        foreach (['index.php', 'form.php', 'permissions.php'] as $viewName) {
            $path = ROOTPATH . 'app/Views/admin/roles/' . $viewName;
            $this->assertFileExists($path);
            $html = (string) file_get_contents($path);
            $this->assertStringContainsString('esc(', $html, "View {$viewName} wajib memakai esc().");
            $this->assertStringContainsString('csrf_field()', $html, "View {$viewName} wajib menyertakan csrf_field().");
            $this->assertDoesNotMatchRegularExpression(
                '/\b(BR-\d+|FR-[A-Z]+-\d+|VAL-\d+|UC-\d+)\b/',
                $html,
                "View {$viewName} tidak boleh menampilkan kode spesifikasi internal di UI."
            );
        }
    }

    public function testCreateUpdateAndDeleteCustomRoleWithPermissionsAndAuditLog(): void
    {
        $db      = $this->db();
        $repo    = new RolePermissionRepository($db);
        $audit   = new AuditLogService($db);
        $service = new RolePermissionService($repo, $audit, $db);

        $admin = $db->table('users u')
            ->select('u.id, u.username, r.code AS role_code')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.code', 'admin_master')
            ->get()
            ->getRowArray();
        $this->assertNotNull($admin);

        $actor = [
            'user_id'        => (int) $admin['id'],
            'actor_username' => (string) $admin['username'],
            'role_code'      => (string) $admin['role_code'],
        ];

        $allPerms = $repo->getAllPermissions();
        $this->assertGreaterThanOrEqual(2, count($allPerms));

        $permD2 = null;
        $permD4 = null;
        foreach ($allPerms as $p) {
            if ($p['domain_code'] === 'D2' && $permD2 === null) {
                $permD2 = (int) $p['id'];
            }
            if ($p['domain_code'] === 'D4' && $permD4 === null) {
                $permD4 = (int) $p['id'];
            }
        }
        $this->assertNotNull($permD2);
        $this->assertNotNull($permD4);

        $db->transBegin();
        try {
            // 1. Validasi gagal: format kode tidak valid (huruf besar / tanda hubung)
            try {
                $service->createRole([
                    'code' => 'Invalid-Role',
                    'name' => 'Role Tidak Valid',
                ], $actor);
                $this->fail('Seharusnya menolak format code yang tidak sesuai ^[a-z0-9_]+$.');
            } catch (DomainValidationException $e) {
                $this->assertSame(422, $e->getHttpStatus());
            }

            // 2. Validasi gagal: duplikat case-insensitive terhadap role bawaan
            try {
                $service->createRole([
                    'code' => 'admin_master',
                    'name' => 'Duplikat Admin',
                ], $actor);
                $this->fail('Seharusnya menolak kode role duplikat.');
            } catch (DomainValidationException $e) {
                $this->assertSame(422, $e->getHttpStatus());
                $this->assertStringContainsString('sudah digunakan', $e->getMessage());
            }

            // 3. Tambah role kustom baru + permissions (atomik)
            $customCode = 'auditor_mutu_' . random_int(100, 999);
            $newRoleId  = $service->createRole([
                'code'           => $customCode,
                'name'           => 'Auditor Mutu Internal',
                'description'    => 'Memantau kualitas gudang dan inspeksi QC',
                'permission_ids' => [$permD2, $permD4],
            ], $actor);

            $this->assertGreaterThan(0, $newRoleId);

            $createdRole = $repo->getRoleById($newRoleId);
            $this->assertNotNull($createdRole);
            $this->assertSame($customCode, $createdRole['code']);
            $this->assertSame('Auditor Mutu Internal', $createdRole['name']);
            $this->assertSame('Memantau kualitas gudang dan inspeksi QC', $createdRole['description']);

            $assigned = $repo->getPermissionIdsByRole($newRoleId);
            sort($assigned);
            $expectedInit = [$permD2, $permD4];
            sort($expectedInit);
            $this->assertSame($expectedInit, $assigned);

            // Cek audit log CREATE tercatat di master_log_activities
            $createLog = $db->table('master_log_activities')
                ->where('event_category', 'MASTER')
                ->where('domain_code', 'SYS')
                ->where('action', 'CREATE')
                ->where('entity_type', 'roles')
                ->where('entity_id', $newRoleId)
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();
            $this->assertNotNull($createLog, 'Aksi CREATE role wajib tercatat di master_log_activities.');
            $this->assertNull($createLog['old_values']);
            $createNewVals = json_decode((string) $createLog['new_values'], true);
            $this->assertSame($customCode, $createNewVals['code'] ?? null);
            $this->assertSame($expectedInit, $createNewVals['permission_ids'] ?? null);

            // 4. Ubah role kustom (code, name, description, permissions)
            $updatedCode = 'auditor_qc_' . random_int(100, 999);
            $service->updateRole($newRoleId, [
                'code'           => $updatedCode,
                'name'           => 'Auditor QC & Stok',
                'description'    => 'Deskripsi diperbarui',
                'permission_ids' => [$permD4],
            ], $actor);

            $updatedRole = $repo->getRoleById($newRoleId);
            $this->assertNotNull($updatedRole);
            $this->assertSame($updatedCode, $updatedRole['code']);
            $this->assertSame('Auditor QC & Stok', $updatedRole['name']);
            $this->assertSame('Deskripsi diperbarui', $updatedRole['description']);
            $this->assertSame([$permD4], $repo->getPermissionIdsByRole($newRoleId));

            // Cek audit log UPDATE tercatat dengan old_values dan new_values
            $updateLog = $db->table('master_log_activities')
                ->where('event_category', 'MASTER')
                ->where('domain_code', 'SYS')
                ->where('action', 'UPDATE')
                ->where('entity_type', 'roles')
                ->where('entity_id', $newRoleId)
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();
            $this->assertNotNull($updateLog, 'Aksi UPDATE role wajib tercatat di master_log_activities.');
            $oldVals = json_decode((string) $updateLog['old_values'], true);
            $newVals = json_decode((string) $updateLog['new_values'], true);
            $this->assertSame($customCode, $oldVals['code'] ?? null);
            $this->assertSame($updatedCode, $newVals['code'] ?? null);
            $this->assertSame([$permD4], $newVals['permission_ids'] ?? null);

            // 5. Pengaman relasi users: tolak hapus jika role masih dipakai user
            $now = \App\Libraries\AppClock::dbNowWib();
            $userRow = $db->query(
                'INSERT INTO users (full_name, username, email, password_hash, role_id, is_active, mfa_enabled, failed_login_count, auto_logout_enabled, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, TRUE, FALSE, 0, TRUE, ?, ?) RETURNING id',
                [
                    'Pengguna Uji Role',
                    'uji_role_' . random_int(1000, 9999),
                    'uji_role_' . random_int(1000, 9999) . '@jfn.co.id',
                    password_hash('Password123!', PASSWORD_BCRYPT),
                    $newRoleId,
                    $now,
                    $now,
                ]
            )->getRowArray();
            $boundUserId = (int) ($userRow['id'] ?? 0);
            $this->assertGreaterThan(0, $boundUserId);

            try {
                $service->deleteRole($newRoleId, $actor);
                $this->fail('Seharusnya menolak penghapusan role yang masih digunakan di tabel users.');
            } catch (DomainValidationException $e) {
                $this->assertSame(422, $e->getHttpStatus());
                $this->assertStringContainsString('masih digunakan', $e->getMessage());
            }

            // Pastikan role belum terhapus
            $this->assertNotNull($repo->getRoleById($newRoleId));

            // 6. Lepas ikatan user, lalu hapus role kustom -> berhasil + tercatat audit log DELETE
            $db->query('DELETE FROM users WHERE id = ?', [$boundUserId]);

            $service->deleteRole($newRoleId, $actor);

            $this->assertNull($repo->getRoleById($newRoleId), 'Role kustom tanpa user wajib terhapus dari tabel roles.');
            $this->assertSame([], $repo->getPermissionIdsByRole($newRoleId), 'Relasi role_permissions wajib ikut terhapus.');

            $deleteLog = $db->table('master_log_activities')
                ->where('event_category', 'MASTER')
                ->where('domain_code', 'SYS')
                ->where('action', 'DELETE')
                ->where('entity_type', 'roles')
                ->where('entity_id', $newRoleId)
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();
            $this->assertNotNull($deleteLog, 'Aksi DELETE role wajib tercatat di master_log_activities.');
            $delOldVals = json_decode((string) $deleteLog['old_values'], true);
            $this->assertSame($updatedCode, $delOldVals['code'] ?? null);
            $this->assertNull($deleteLog['new_values']);
        } finally {
            $db->transRollback();
        }
    }

    public function testCoreSystemRolesAreProtectedFromCodeChangeDeleteAndAdminLockout(): void
    {
        $db      = $this->db();
        $repo    = new RolePermissionRepository($db);
        $audit   = new AuditLogService($db);
        $service = new RolePermissionService($repo, $audit, $db);

        $admin = $db->table('users u')
            ->select('u.id, u.username, r.code AS role_code')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.code', 'admin_master')
            ->get()
            ->getRowArray();
        $this->assertNotNull($admin);

        $actor = [
            'user_id'        => (int) $admin['id'],
            'actor_username' => (string) $admin['username'],
            'role_code'      => (string) $admin['role_code'],
        ];

        $coreRoles = $db->table('roles')
            ->whereIn('code', RolePermissionService::SYSTEM_CORE_ROLE_CODES)
            ->get()
            ->getResultArray();
        $this->assertCount(9, $coreRoles, 'Harus terdapat 9 role inti bawaan sistem di tabel roles.');

        $db->transBegin();
        try {
            // 1. Setiap 9 role inti menolak perubahan `code` dan menolak penghapusan
            foreach ($coreRoles as $core) {
                $coreId    = (int) $core['id'];
                $coreCode  = (string) $core['code'];
                $corePerms = $repo->getPermissionIdsByRole($coreId);

                try {
                    $service->updateRole($coreId, [
                        'code'           => $coreCode . '_hacked',
                        'name'           => (string) $core['name'],
                        'description'    => (string) ($core['description'] ?? ''),
                        'permission_ids' => $corePerms,
                    ], $actor);
                    $this->fail("Seharusnya menolak perubahan code pada role inti {$coreCode}.");
                } catch (DomainValidationException $e) {
                    $this->assertSame(422, $e->getHttpStatus());
                    $this->assertStringContainsString('tidak dapat diubah', $e->getMessage());
                }

                try {
                    $service->deleteRole($coreId, $actor);
                    $this->fail("Seharusnya menolak penghapusan role inti {$coreCode}.");
                } catch (DomainValidationException $e) {
                    $this->assertSame(403, $e->getHttpStatus());
                    $this->assertStringContainsString('tidak dapat dihapus', $e->getMessage());
                }
            }

            // 2. Role inti tetap boleh diubah nama & deskripsinya selama `code` tidak diubah
            $salesRole = $db->table('roles')->where('code', 'sales')->get()->getRowArray();
            $this->assertNotNull($salesRole);
            $salesId    = (int) $salesRole['id'];
            $salesPerms = $repo->getPermissionIdsByRole($salesId);

            $service->updateRole($salesId, [
                'code'           => 'sales',
                'name'           => 'Sales Staff Operasional',
                'description'    => 'Deskripsi sales diperbarui',
                'permission_ids' => $salesPerms,
            ], $actor);

            $salesAfter = $repo->getRoleById($salesId);
            $this->assertSame('sales', $salesAfter['code']);
            $this->assertSame('Sales Staff Operasional', $salesAfter['name']);

            // 3. Khusus admin_master: izin inti sys.master.manage tidak boleh dicabut
            $adminRole = $db->table('roles')->where('code', 'admin_master')->get()->getRowArray();
            $this->assertNotNull($adminRole);
            $adminRoleId = (int) $adminRole['id'];

            $exportPerm = $db->table('permissions')->where('code', 'sys.export.report')->get()->getRowArray();
            $this->assertNotNull($exportPerm);

            try {
                $service->updateRole($adminRoleId, [
                    'code'           => 'admin_master',
                    'name'           => (string) $adminRole['name'],
                    'description'    => (string) ($adminRole['description'] ?? ''),
                    'permission_ids' => [(int) $exportPerm['id']],
                ], $actor);
                $this->fail('Seharusnya menolak pencabutan sys.master.manage dari admin_master.');
            } catch (DomainValidationException $e) {
                $this->assertSame(422, $e->getHttpStatus());
                $this->assertStringContainsString('sys.master.manage', $e->getMessage());
            }

            try {
                $service->syncRolePermissions($adminRoleId, [(int) $exportPerm['id']], $actor);
                $this->fail('syncRolePermissions seharusnya juga menolak pencabutan sys.master.manage dari admin_master.');
            } catch (DomainValidationException $e) {
                $this->assertSame(422, $e->getHttpStatus());
                $this->assertStringContainsString('sys.master.manage', $e->getMessage());
            }
        } finally {
            $db->transRollback();
        }
    }

    public function testCustomRoleDashboardRoutingAndDynamicSidebarCompatibility(): void
    {
        $dashboards = new RoleDashboardService();

        // 1. Role kustom diarahkan ke dashboard default (bukan kembali ke /login)
        $this->assertSame('dashboard', $dashboards->pathForRole('supervisor_mutu'));
        $this->assertSame('login', $dashboards->pathForRole(''));
        $this->assertSame('dashboard/admin', $dashboards->pathForRole('admin_master'));

        // 2. Definisi dashboard kustom dibangun secara dinamis dari permissions
        $customDef = $dashboards->customDefinitionForSession(
            'supervisor_mutu',
            'Supervisor Mutu',
            ['d4.qc.inspect', 'd2.inventory.post']
        );
        $this->assertSame('Supervisor Mutu', $customDef['label']);
        $menuUrls = array_column($customDef['menus'], 3);
        $this->assertContains('qc/line-inspections', $menuUrls);
        $this->assertContains('warehouse/receiving', $menuUrls);
        $this->assertNotContains('admin/users', $menuUrls);

        // 3. Sidebar merender menu secara dinamis sesuai permissions role kustom
        session()->set([
            'role_code'   => 'supervisor_mutu',
            'role_name'   => 'Supervisor Mutu',
            'permissions' => ['d4.qc.inspect'],
        ]);

        try {
            $sidebarHtml = view('layouts/partials/sidebar', [
                'roleCode'   => 'supervisor_mutu',
                'activeMenu' => 'dashboard',
            ]);

            $this->assertStringContainsString('Supervisor Mutu', $sidebarHtml);
            $this->assertStringContainsString('Inspeksi QC Lini', $sidebarHtml);
            $this->assertStringContainsString('Parameter QC', $sidebarHtml);
            $this->assertStringNotContainsString('Master Pengguna', $sidebarHtml);
            $this->assertStringNotContainsString('Delivery Order (DO)', $sidebarHtml);
        } finally {
            session()->remove(['role_code', 'role_name', 'permissions']);
        }
    }
}
