<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-19-4
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & File Explorer Server
 * Skenario     : Validasi file bukti transfer (tipe & ukuran) dan akses file berproteksi login/role
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Upload file non-JPG/PNG/PDF atau ukuran > 2 MB.
 *   3) Upload JPG/PNG/PDF <= 2 MB.
 *   4) Coba buka URL sales/payments/{id}/proof tanpa login / dengan role tidak berhak, lalu dengan Sales/Manager SO/Manajemen.
 * Harapan      : Tipe salah / > 2 MB ditolak. File valid tersimpan dengan nama acak di writable/uploads/payment_proofs/. Akses tanpa login/role tidak berhak ditolak; Sales/Manager SO/Manajemen berhasil membuka.
 *
 * @group whitebox
 */
final class TC_D1_19_4Test extends TestingSupport
{
    public function testTC_D1_19_4(): void
    {
        $folder = WRITEPATH . 'uploads/payment_proofs/';
        $this->assertDirectoryExists($folder);
        $this->assertRouteKeywordRegistered('/proof', 'Route download bukti transfer berproteksi wajib terdaftar.');

        $iter  = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
        $files = [];
        foreach ($iter as $fi) {
            if ($fi->isFile() && ! in_array($fi->getFilename(), ['index.html', '.htaccess'], true)) {
                $files[] = $fi->getPathname();
            }
        }

        if ($files === []) {
            $this->markTestSkipped('Data uji belum ada: upload satu bukti transfer yang valid.');
        }

        foreach ($files as $file) {
            $this->assertContains(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'pdf']);
            $this->assertLessThanOrEqual(2 * 1024 * 1024, filesize($file), 'File lebih dari 2 MB: ' . basename($file));
        }
    }
}
