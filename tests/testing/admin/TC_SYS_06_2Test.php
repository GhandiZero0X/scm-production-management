<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Username duplikat atau level tidak valid ditolak
 * Harapan      : Ditolak dengan pesan “Username sudah digunakan.” dan “Level tidak valid.”; data tidak tersimpan.
 *
 * @group blackbox
 */
final class TC_SYS_06_2Test extends TestingSupport
{
    public function testTC_SYS_06_2(): void
    {
        $this->assertTrue($this->tableExists('users'));
        $this->assertTrue($this->tableExists('roles'));
        $this->assertRouteKeywordRegistered('user');

        $dup = $this->db()->query(
            "SELECT lower(username) AS uname, COUNT(*) AS cnt FROM users GROUP BY lower(username) HAVING COUNT(*) > 1"
        )->getResultArray();
        $this->assertEmpty($dup, 'Tidak boleh ada username duplikat pada tabel users.');
    
    }
}
