<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-02-3
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Login pertama akun baru (mfa_enabled = false) tanpa OTP wajib membuat PIN sandi 6 digit, lalu MFA otomatis menyala (mfa_enabled = true)
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff dengan akun baru.
 *   2) Isi PIN bukan 6 digit, lalu isi PIN 6 digit yang valid.
 *   3) Login sebagai Manager SO, buka Log Viewer, cek event PIN_SETUP.
 * Harapan      : Input bukan 6 digit ditolak “PIN sandi wajib berupa 6 digit angka dan konfirmasi PIN harus sesuai.” Setelah PIN valid disimpan, pin_hash, pin_set_at, first_login_completed_at terisi, mfa_enabled berubah menjadi true, log PIN_SETUP tercatat, dan pengguna masuk dashboard.
 *
 * @group whitebox
 */
final class TC_SYS_02_3Test extends TestingSupport
{
    public function testTC_SYS_02_3(): void
    {
        $this->assertTrue($this->tableExists('users'));
        $this->assertTrue($this->columnExists('users', 'mfa_enabled'), 'Kolom users.mfa_enabled tidak ditemukan.');
        $this->assertTrue($this->columnExists('users', 'pin_hash'), 'Kolom users.pin_hash tidak ditemukan.');
        $this->assertTrue($this->columnExists('users', 'pin_set_at'), 'Kolom users.pin_set_at tidak ditemukan.');
        $this->assertTrue($this->columnExists('users', 'first_login_completed_at'), 'Kolom users.first_login_completed_at tidak ditemukan.');

        $users = $this->db()->table('users')->where('first_login_completed_at IS NOT NULL')
            ->get()->getResultArray();
        if ($users === []) {
            $this->markTestSkipped('Data uji belum ada: selesaikan login pertama dan buat PIN.');
        }

        foreach ($users as $user) {
            $this->assertNotEmpty($user['pin_hash']);
            $this->assertNotEmpty($user['pin_set_at']);
            $this->assertContains($user['mfa_enabled'], [true, 't', '1', 1], 'MFA harus aktif setelah PIN dibuat.');
            $this->assertDoesNotMatchRegularExpression('/^\d{6}$/', $user['pin_hash'], 'PIN tidak boleh disimpan polos.');
        }

        $jumlah = $this->db()->table('master_log_activities')->where('action', 'PIN_SETUP')
            ->countAllResults();
        $this->assertGreaterThan(0, $jumlah, 'Event PIN_SETUP belum tercatat di log.');
    }
}
