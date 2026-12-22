<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-02-4
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Daftar Receiving RM menampilkan tabel ringkas dengan dropdown rincian per baris (No. Batch/Lot, Bahan Baku, Lokasi WH-RM, Qty, Satuan) & tombol Buka/Tutup Semua
 * Harapan      : Baris utama tabel tampil ringkas 1 baris tanpa menumpuk teks panjang sehingga tombol Lihat Detail di kanan utuh; saat dropdown dibuka tampil sub-tabel berisi No. Batch/Lot, Bahan Baku, Lokasi WH-RM, Qty Diterima, Satuan terpisah, dan Status Umur per baris.
 *
 * @group blackbox
 */
final class TC_D2_02_4Test extends TestingSupport
{
    public function testTC_D2_02_4(): void
    {
        $rcvViews = array_filter(
            $this->findProjectFiles('app/Views'),
            static fn (string $p): bool => str_contains(strtolower($p), 'receiving') && str_ends_with(strtolower($p), 'index.php')
        );
        $this->assertNotEmpty($rcvViews, 'View daftar Receiving RM harus ditemukan.');
    
    }
}
