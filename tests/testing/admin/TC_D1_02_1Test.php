<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-02-1
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Simpan skema Progresif atau All-Unit dalam 1 tabel discount_schemes (tiers jsonb) dengan tier valid
 * Harapan      : Kedua skema tersimpan dalam tabel tunggal discount_schemes (kolom tiers jsonb) dan tier tampil sesuai konfigurasi.
 *
 * @group whitebox
 */
final class TC_D1_02_1Test extends TestingSupport
{
    public function testTC_D1_02_1(): void
    {
        $db = $this->db();

        // 1. Verifikasi desain tabel tunggal discount_schemes, tipe kolom jsonb, & constraint PostgreSQL
        $this->assertTrue($this->tableExists('discount_schemes'));
        $this->assertFalse($this->tableExists('discount_scheme_tiers'), 'Tier wajib disimpan dalam kolom jsonb discount_schemes, bukan tabel terpisah.');
        $this->assertTrue($this->columnExists('discount_schemes', 'tiers'));
        $this->assertTrue($this->constraintExists('discount_schemes', 'chk_disc_method'));
        $this->assertTrue($this->constraintExists('discount_schemes', 'chk_disc_tiers_array'));

        $tiersColMeta = $db->query(
            "SELECT data_type
             FROM information_schema.columns
             WHERE table_schema = 'public'
               AND table_name = 'discount_schemes'
               AND column_name = 'tiers'"
        )->getRowArray();
        $this->assertNotNull($tiersColMeta);
        $this->assertSame('jsonb', strtolower((string) $tiersColMeta['data_type']), 'Kolom discount_schemes.tiers wajib bertipe jsonb.');

        // 2. Deteksi nama kolom aktual & nilai enum method pada chk_disc_method
        $colRows = $db->query(
            "SELECT column_name
             FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name = 'discount_schemes'"
        )->getResultArray();
        $columns = array_column($colRows, 'column_name');

        $methodCol = in_array('method', $columns, true) ? 'method' : 'discount_method';
        $this->assertContains($methodCol, $columns, 'Tabel discount_schemes wajib memiliki kolom metode diskon.');

        $chkDefRow = $db->query(
            "SELECT pg_get_constraintdef(c.oid) AS def
             FROM pg_constraint c
             JOIN pg_class t ON t.oid = c.conrelid
             WHERE t.relname = 'discount_schemes' AND c.conname = 'chk_disc_method'"
        )->getRowArray();
        $chkDef = (string) ($chkDefRow['def'] ?? '');

        $progressiveVal = str_contains($chkDef, 'PROGRESIF')
            ? 'PROGRESIF'
            : (str_contains($chkDef, 'PROGRESSIVE') ? 'PROGRESSIVE' : 'Progresif');
        $allUnitVal     = str_contains($chkDef, 'ALL_UNIT') ? 'ALL_UNIT' : 'All-Unit';

        // 3. Simulasi White Box penyimpanan skema Progresif & All-Unit dengan 3 tier valid dalam 1 tabel
        $user = $db->table('users')->get()->getRowArray();
        $this->assertNotNull($user, 'Minimal 1 user aktif harus tersedia di database.');
        $userId = (int) $user['id'];
        $suffix = strtoupper(bin2hex(random_bytes(4)));

        $validTiers = [
            ['min_qty' => 0,    'max_qty' => 1000, 'discount_pct' => 0],
            ['min_qty' => 1001, 'max_qty' => 2000, 'discount_pct' => 3],
            ['min_qty' => 2001, 'max_qty' => null, 'discount_pct' => 5],
        ];
        $tiersJson = json_encode($validTiers, JSON_THROW_ON_ERROR);

        $buildPayload = static function (string $code, string $name, string $methodValue) use ($columns, $methodCol, $tiersJson, $userId): array {
            $data = [
                $methodCol => $methodValue,
                'tiers'    => $tiersJson,
            ];
            if (in_array('code', $columns, true)) {
                $data['code'] = $code;
            }
            if (in_array('name', $columns, true)) {
                $data['name'] = $name;
            }
            if (in_array('min_margin_pct', $columns, true)) {
                $data['min_margin_pct'] = 10.00;
            }
            if (in_array('danger_zone_action', $columns, true)) {
                $data['danger_zone_action'] = 'AUTO_CAP';
            }
            if (in_array('is_active', $columns, true)) {
                $data['is_active'] = true;
            }
            if (in_array('created_by', $columns, true)) {
                $data['created_by'] = $userId;
            }
            if (in_array('updated_by', $columns, true)) {
                $data['updated_by'] = $userId;
            }

            return $data;
        };

        $db->transBegin();
        try {
            // Simpan skema metode Progresif
            $progPayload = $buildPayload('DSC-PROG-' . $suffix, 'Skema Progresif Uji ' . $suffix, $progressiveVal);
            $this->assertNotFalse($db->table('discount_schemes')->insert($progPayload), 'Skema metode Progresif valid wajib tersimpan.');
            $progId = (int) $db->insertID();

            // Simpan skema metode All-Unit
            $allUnitPayload = $buildPayload('DSC-ALL-' . $suffix, 'Skema All-Unit Uji ' . $suffix, $allUnitVal);
            $this->assertNotFalse($db->table('discount_schemes')->insert($allUnitPayload), 'Skema metode All-Unit valid wajib tersimpan.');
            $allUnitId = (int) $db->insertID();

            // Verifikasi kedua skema tersimpan di tabel tunggal discount_schemes dan tier jsonb sesuai konfigurasi
            $savedRows = $db->table('discount_schemes')
                ->whereIn('id', [$progId, $allUnitId])
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();

            $this->assertCount(2, $savedRows, 'Kedua skema (Progresif & All-Unit) wajib tersimpan dalam tabel discount_schemes.');
            $this->assertSame($progressiveVal, $savedRows[0][$methodCol]);
            $this->assertSame($allUnitVal, $savedRows[1][$methodCol]);

            foreach ($savedRows as $row) {
                $decodedTiers = json_decode((string) $row['tiers'], true, 512, JSON_THROW_ON_ERROR);
                $this->assertIsArray($decodedTiers);
                $this->assertCount(3, $decodedTiers, 'Konfigurasi tiers jsonb wajib memuat 3 rentang tier.');
                $this->assertSame(0, (int) $decodedTiers[0]['min_qty']);
                $this->assertSame(1000, (int) $decodedTiers[0]['max_qty']);
                $this->assertEqualsWithDelta(0.0, (float) $decodedTiers[0]['discount_pct'], 0.0001);
                $this->assertEqualsWithDelta(3.0, (float) $decodedTiers[1]['discount_pct'], 0.0001);
                $this->assertNull($decodedTiers[2]['max_qty']);
                $this->assertEqualsWithDelta(5.0, (float) $decodedTiers[2]['discount_pct'], 0.0001);
            }

            // 4. Verifikasi constraint chk_disc_method & chk_disc_tiers_array menolak input tidak sah
            $invalidMethodRejected = false;
            $db->query('SAVEPOINT sp_disc_invalid_method');
            try {
                $badMethod = $buildPayload('DSC-BADM-' . $suffix, 'Metode Salah', 'INVALID_METHOD');
                if ($db->table('discount_schemes')->insert($badMethod) === false) {
                    $invalidMethodRejected = true;
                }
            } catch (\Throwable $e) {
                $invalidMethodRejected = true;
            }
            if ($invalidMethodRejected) {
                $db->query('ROLLBACK TO SAVEPOINT sp_disc_invalid_method');
            }
            $this->assertTrue($invalidMethodRejected, 'Constraint chk_disc_method wajib menolak metode di luar Progresif/All-Unit.');

            $nonArrayRejected = false;
            $db->query('SAVEPOINT sp_disc_non_array');
            try {
                $badJson = $buildPayload('DSC-BADA-' . $suffix, 'Tiers Bukan Array', $progressiveVal);
                $badJson['tiers'] = '{"min_qty":0,"max_qty":1000,"discount_pct":0}';
                if ($db->table('discount_schemes')->insert($badJson) === false) {
                    $nonArrayRejected = true;
                }
            } catch (\Throwable $e) {
                $nonArrayRejected = true;
            }
            if ($nonArrayRejected) {
                $db->query('ROLLBACK TO SAVEPOINT sp_disc_non_array');
            }
            $this->assertTrue($nonArrayRejected, 'Constraint chk_disc_tiers_array wajib menolak tiers jsonb yang bukan array.');
        } finally {
            $db->transRollback();
        }
    }
}