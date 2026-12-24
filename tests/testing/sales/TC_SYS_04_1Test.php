<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-04-1
 * Tipe Uji     : White Box
 * Alat Uji     : Code Review, PHPUnit & PostgreSQL Log
 * Skenario     : Pertukaran data lintas domain internal berjalan melalui Service Contract (1 DB Transaction) & REST API v1, bukan tulis langsung ke tabel domain lain
 * Langkah Uji  :
 *   1) Telusuri kode dan permintaan jaringan saat D1 membaca estimasi HPP D3 dan saldo stok D2.
 *   2) Periksa query yang dijalankan.
 * Harapan      : Transaksi internal antar-domain memakai Service Contract dalam 1 DB Transaction (tanpa self-HTTP call ke localhost) dan REST API v1 terdokumentasi; tidak ada penulisan langsung ke tabel milik domain lain.
 *
 * @group whitebox
 */
final class TC_SYS_04_1Test extends TestingSupport
{
    public function testTC_SYS_04_1(): void
    {
        $d1Files = $this->findProjectFiles('app/Modules/D1', 'php');
        $this->assertNotEmpty($d1Files, 'File modul D1 harus ada.');

        $forbiddenWriteTables = ['stock_balances', 'stock_ledger', 'production_orders', 'work_orders', 'inspection_reports'];
        $selfHttpPatterns     = ['curl_init(', 'http://localhost', 'https://localhost', '127.0.0.1:8080'];

        foreach ($d1Files as $file) {
            $src = (string) file_get_contents($file);
            foreach ($selfHttpPatterns as $pattern) {
                $this->assertStringNotContainsString(
                    $pattern,
                    $src,
                    'Ditemukan self-HTTP call pada ' . basename($file) . ": {$pattern}"
                );
            }
            foreach ($forbiddenWriteTables as $tbl) {
                $pattern = "/table\\(['\"]{$tbl}['\"]\\)[^;]*->(insert|update|delete|replace)\\(/s";
                $this->assertDoesNotMatchRegularExpression(
                    $pattern,
                    $src,
                    'Modul D1 tidak boleh menulis langsung ke tabel domain lain (' . $tbl . ') pada ' . basename($file)
                );
            }
        }
    }
}
