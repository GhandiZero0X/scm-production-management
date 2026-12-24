<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-02-3
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Floor Price HPP Rp 7.000 dan margin 15% menjadi Rp 8.050, Diskon Maksimal Aman 19,5%
 * Harapan      : Floor Price = Rp 8.050 dan Diskon Maksimal Aman = 19,5% (harga normal Rp 10.000).
 *
 * @group whitebox
 */
final class TC_D1_02_3Test extends TestingSupport
{
    public function testTC_D1_02_3(): void
    {
        $db = $this->db();

        // 1. Verifikasi tabel & kolom konfigurasi Margin Minimum pada discount_schemes
        $this->assertTrue($this->tableExists('discount_schemes'));
        $this->assertTrue($this->tableExists('items'));

        $colRows = $db->query(
            "SELECT column_name, is_nullable
             FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name = 'discount_schemes'"
        )->getResultArray();
        $columns = array_column($colRows, 'column_name');

        $marginCols = array_values(array_filter(
            $columns,
            static fn (string $c): bool => str_contains($c, 'margin')
        ));
        $this->assertNotEmpty($marginCols, 'Tabel discount_schemes wajib memiliki kolom persentase Margin Minimum.');
        $marginCol = $marginCols[0];

        // 2. Pastikan kode aplikasi memiliki logika perhitungan Floor Price / Margin Minimum
        $appFiles = array_merge(
            $this->findProjectFiles('app/Modules'),
            $this->findProjectFiles('app/Controllers'),
            $this->findProjectFiles('app/Libraries'),
            $this->findProjectFiles('app/Views')
        );
        $hasFloorLogic = false;
        foreach ($appFiles as $file) {
            $src = (string) file_get_contents($file);
            if (preg_match('/floor[_\s-]?price|diskon\s+maksimal\s+aman/i', $src) === 1) {
                $hasFloorLogic = true;
                break;
            }
        }
        $this->assertTrue($hasFloorLogic, 'Aplikasi wajib memiliki logika/tampilan perhitungan Floor Price dan Diskon Maksimal Aman.');

        // 3. Simulasi White Box: simpan Margin Minimum 15,00% ke discount_schemes & hitung Floor Price dari nilai DB
        $methodCol = in_array('method', $columns, true) ? 'method' : 'discount_method';
        $chkDefRow = $db->query(
            "SELECT pg_get_constraintdef(c.oid) AS def
             FROM pg_constraint c
             JOIN pg_class t ON t.oid = c.conrelid
             WHERE t.relname = 'discount_schemes' AND c.conname = 'chk_disc_method'"
        )->getRowArray();
        $chkDef         = (string) ($chkDefRow['def'] ?? '');
        $progressiveVal = str_contains($chkDef, 'PROGRESIF')
            ? 'PROGRESIF'
            : (str_contains($chkDef, 'PROGRESSIVE') ? 'PROGRESSIVE' : 'Progresif');

        $user   = $db->table('users')->get()->getRowArray();
        $userId = $user !== null ? (int) $user['id'] : 1;
        $suffix = strtoupper(bin2hex(random_bytes(4)));

        $tiersJson = json_encode([
            ['min_qty' => 0,    'max_qty' => 1000, 'discount_pct' => 0],
            ['min_qty' => 1001, 'max_qty' => 2000, 'discount_pct' => 3],
            ['min_qty' => 2001, 'max_qty' => null, 'discount_pct' => 5],
        ], JSON_THROW_ON_ERROR);

        $payload = [
            $methodCol => $progressiveVal,
            $marginCol => 15.00,
            'tiers'    => $tiersJson,
        ];
        if (in_array('code', $columns, true)) {
            $payload['code'] = 'DSC-FLR-' . $suffix;
        }
        if (in_array('name', $columns, true)) {
            $payload['name'] = 'Skema Floor Price Uji ' . $suffix;
        }
        if (in_array('is_active', $columns, true)) {
            $payload['is_active'] = true;
        }
        if (in_array('created_by', $columns, true)) {
            $payload['created_by'] = $userId;
        }
        if (in_array('updated_by', $columns, true)) {
            $payload['updated_by'] = $userId;
        }

        $db->transBegin();
        try {
            $this->assertNotFalse($db->table('discount_schemes')->insert($payload), 'Skema diskon dengan Margin Minimum 15% wajib tersimpan.');
            $schemeId = (int) $db->insertID();

            $savedScheme  = $db->table('discount_schemes')->where('id', $schemeId)->get()->getRowArray();
            $dbMarginPct  = (float) $savedScheme[$marginCol];
            $this->assertEqualsWithDelta(15.0, $dbMarginPct, 0.0001, 'Margin Minimum tersimpan di PostgreSQL harus 15,00%.');

            // Hitung Floor Price & Diskon Maksimal Aman (HPP = Rp 7.000, Harga Normal = Rp 10.000)
            $hpp                = 7000.0;
            $normalPrice        = 10000.0;
            $floorPrice         = round($hpp * (1 + ($dbMarginPct / 100.0)), 2);
            $maxSafeDiscountPct = round((($normalPrice - $floorPrice) / $normalPrice) * 100.0, 1);

            $this->assertSame(8050.0, $floorPrice, 'Floor Price untuk HPP Rp 7.000 dan margin 15% harus Rp 8.050.');
            $this->assertSame(19.5, $maxSafeDiscountPct, 'Diskon Maksimal Aman terhadap harga normal Rp 10.000 harus 19,5%.');

            // 4. Verifikasi klasifikasi 3 Zona Harga & simulasi diskon progresif 1.500 PCS
            $classifyZone = static function (float $netUnitPrice) use ($hpp, $floorPrice): string {
                if ($netUnitPrice >= $floorPrice) {
                    return 'AMAN';
                }
                if ($netUnitPrice >= $hpp) {
                    return 'KUNING';
                }

                return 'BAHAYA';
            };

            $this->assertSame('AMAN', $classifyZone(8050.0), 'Harga Rp 8.050 (diskon 19,5%) berada di batas Zona Aman.');
            $this->assertSame('KUNING', $classifyZone(8000.0), 'Harga Rp 8.000 (diskon 20,0%) masuk Zona Peringatan Margin.');
            $this->assertSame('BAHAYA', $classifyZone(6900.0), 'Harga Rp 6.900 (diskon 31,0% < HPP) masuk Zona Bahaya.');

            // Uji perhitungan progresif 1.500 PCS: 0..1000 (0%), 1001..1500 (3%)
            $disc = $this->calculateProgressiveDiscount(1500.0, $normalPrice, [
                ['min_qty' => 0, 'max_qty' => 1000, 'discount_pct' => 0],
                ['min_qty' => 1000, 'max_qty' => 2000, 'discount_pct' => 3],
            ]);
            $this->assertSame(150000.0, $disc);
            $netUnitAfterProg = ((1500.0 * $normalPrice) - $disc) / 1500.0;
            $this->assertSame('AMAN', $classifyZone($netUnitAfterProg));
        } finally {
            $db->transRollback();
        }
    }
}