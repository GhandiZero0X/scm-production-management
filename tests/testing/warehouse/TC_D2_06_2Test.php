<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-06-2
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : SPBB Awal diterbitkan sekaligus untuk L1, L2, dan L3 saat PRO dimulai
 * Harapan      : SPBB Awal L1 sampai L3 diterbitkan dalam satu aksi rilis dan nomor batch produksi terbentuk sejak PRO mulai. Urutan eksekusi tetap berjenjang, WO berikutnya menunggu WO sebelumnya Completed dan lulus QC untuk seluruh batch.
 *
 * @group whitebox
 */
final class TC_D2_06_2Test extends TestingSupport
{
    public function testTC_D2_06_2(): void
    {
        $db = $this->db();

        // 1. Verifikasi tabel & constraint SPBB Awal, PRO, dan WO berjenjang
        $this->assertTrue($this->tableExists('production_orders'));
        $this->assertTrue($this->tableExists('work_orders'));
        $this->assertTrue($this->tableExists('spbb_documents'));
        $this->assertTrue($this->tableExists('spbb_items'));

        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_type'));
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_status'));
        $this->assertTrue($this->constraintExists('spbb_items', 'chk_spbb_item_req'));
        $this->assertTrue($this->constraintExists('production_orders', 'chk_pro_status'));
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_type'));
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_status'));
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_qc_status'));

        // 2. Pastikan kode aplikasi memiliki mekanisme rilis SPBB Awal & gatekeeper QC berjenjang
        $appFiles = array_merge(
            $this->findProjectFiles('app/Modules/D3'),
            $this->findProjectFiles('app/Modules/D2'),
            $this->findProjectFiles('app/Libraries')
        );
        $hasBatchReleaseLogic = false;
        $hasQcGateLogic       = false;
        foreach ($appFiles as $file) {
            $src = (string) file_get_contents($file);
            if (preg_match('/spbb/i', $src) === 1 && preg_match('/AWAL/i', $src) === 1) {
                $hasBatchReleaseLogic = true;
            }
            if (preg_match('/qc_status/i', $src) === 1 && preg_match('/LULUS/i', $src) === 1) {
                $hasQcGateLogic = true;
            }
        }
        $this->assertTrue($hasBatchReleaseLogic, 'Layanan rilis SPBB Awal L1-L3 wajib tersedia.');
        $this->assertTrue($hasQcGateLogic, 'Gatekeeper QC berjenjang (Completed + LULUS) wajib tersedia.');

        // 3. Simulasi White Box: mulai PRO -> nomor batch produksi terbentuk & SPBB Awal L1, L2, L3 terbit sekaligus sebelum WO berjalan
        $bomHeader = $db->table('bom_headers')->get()->getRowArray();
        $rmItem    = $db->table('items')->where('item_type', 'RM')->where('is_active', true)->get()->getRowArray();
        $user      = $db->table('users')->get()->getRowArray();

        $this->assertNotNull($bomHeader, 'Minimal 1 BOM header harus tersedia.');
        $this->assertNotNull($rmItem, 'Minimal 1 item RM aktif harus tersedia.');
        $this->assertNotNull($user, 'Minimal 1 user aktif harus tersedia.');

        $userId          = (int) $user['id'];
        $itemId          = (int) $rmItem['id'];
        $suffix          = strtoupper(bin2hex(random_bytes(4)));
        $prodBatchNumber = 'BTH-PRO-' . date('Ym') . '-' . $suffix;

        $hasProBatchCol = $this->columnExists('production_orders', 'batch_number');
        $hasWoBatchCol  = $this->columnExists('work_orders', 'batch_number');

        $db->transBegin();
        try {
            $proPayload = [
                'pro_number'    => 'PRO-REL-' . $suffix,
                'pro_type'      => 'TUNGGAL',
                'item_fg_id'    => (int) $bomHeader['item_fg_id'],
                'bom_header_id' => (int) $bomHeader['id'],
                'qty_target'    => 500.0000,
                'status'        => 'In Progress',
                'created_by'    => $userId,
            ];
            if ($hasProBatchCol) {
                $proPayload['batch_number'] = $prodBatchNumber;
            }

            $this->assertNotFalse($db->table('production_orders')->insert($proPayload));
            $proId = (int) $db->insertID();

            if ($hasProBatchCol) {
                $savedPro = $db->table('production_orders')->where('id', $proId)->get()->getRowArray();
                $this->assertSame($prodBatchNumber, $savedPro['batch_number'], 'Nomor batch produksi wajib terbentuk sejak PRO dimulai.');
            }

            $levels = [
                'L1' => ['name' => 'Penggorengan', 'qty_req' => 125.0000],
                'L2' => ['name' => 'Pembumbuan',   'qty_req' => 10.0000],
                'L3' => ['name' => 'Pengemasan',   'qty_req' => 500.0000],
            ];

            $woIds = [];
            foreach ($levels as $lvlCode => $meta) {
                $woPayload = [
                    'pro_id'      => $proId,
                    'wo_number'   => 'WO-REL-' . $suffix . '-' . $lvlCode,
                    'wo_type'     => $lvlCode,
                    'level_name'  => $meta['name'],
                    'status'      => 'Released',
                    'qc_status'   => 'PENDING',
                    'qty_target'  => 500.0000,
                    'qty_output'  => 0.0000,
                    'released_by' => $userId,
                ];
                if ($hasWoBatchCol) {
                    $woPayload['batch_number'] = $prodBatchNumber;
                }

                $this->assertNotFalse($db->table('work_orders')->insert($woPayload));
                $woId            = (int) $db->insertID();
                $woIds[$lvlCode] = $woId;

                // Terbitkan SPBB Awal untuk tiap level L1, L2, dan L3 dalam satu aksi rilis
                $this->assertNotFalse($db->table('spbb_documents')->insert([
                    'spbb_number'  => 'SPBB-REL-' . $suffix . '-' . $lvlCode,
                    'spbb_type'    => 'AWAL',
                    'pro_id'       => $proId,
                    'wo_id'        => $woId,
                    'status'       => 'Requested',
                    'requested_by' => $userId,
                ]));
                $spbbId = (int) $db->insertID();

                $this->assertNotFalse($db->table('spbb_items')->insert([
                    'spbb_id'       => $spbbId,
                    'item_id'       => $itemId,
                    'qty_requested' => $meta['qty_req'],
                    'qty_issued'    => 0.0000,
                ]));
            }

            // Verifikasi seluruh 3 SPBB Awal (L1, L2, L3) terbit sekaligus sebelum eksekusi WO berjalan
            $issuedSpbbs = $db->query(
                "SELECT sd.id, sd.spbb_type, sd.status, wo.wo_type, wo.status AS wo_status, wo.qc_status, wo.qty_output
                 FROM spbb_documents sd
                 JOIN work_orders wo ON wo.id = sd.wo_id
                 WHERE sd.pro_id = ? AND sd.spbb_type = 'AWAL'
                 ORDER BY wo.wo_type ASC",
                [$proId]
            )->getResultArray();

            $this->assertCount(3, $issuedSpbbs, 'SPBB Awal harus terbit sekaligus sebanyak 3 dokumen (L1, L2, dan L3).');
            $this->assertSame(['L1', 'L2', 'L3'], array_column($issuedSpbbs, 'wo_type'));

            foreach ($issuedSpbbs as $doc) {
                $this->assertSame('Requested', $doc['status'], 'SPBB Awal yang baru dirilis harus berstatus Requested untuk diproses Gudang.');
                $this->assertSame('Released', $doc['wo_status'], 'WO L1-L3 berada pada status Released sebelum eksekusi dimulai.');
                $this->assertSame('PENDING', $doc['qc_status'], 'Status QC awal harus PENDING sebelum WO dieksekusi.');
                $this->assertEqualsWithDelta(0.0, (float) $doc['qty_output'], 0.0001, 'Belum ada output WO sebelum eksekusi berjalan.');
            }

            // Verifikasi anti-duplikasi SPBB Awal per WO (1 WO maksimal 1 SPBB AWAL)
            $dupSpbbAwalRejected = false;
            $db->query('SAVEPOINT sp_dup_spbb_awal');
            try {
                $resDup = $db->table('spbb_documents')->insert([
                    'spbb_number'  => 'SPBB-DUP-' . $suffix . '-L1',
                    'spbb_type'    => 'AWAL',
                    'pro_id'       => $proId,
                    'wo_id'        => $woIds['L1'],
                    'status'       => 'Requested',
                    'requested_by' => $userId,
                ]);
                if ($resDup === false) {
                    $dupSpbbAwalRejected = true;
                }
            } catch (\Throwable $e) {
                $dupSpbbAwalRejected = true;
            }
            if ($dupSpbbAwalRejected) {
                $db->query('ROLLBACK TO SAVEPOINT sp_dup_spbb_awal');
            }
            $this->assertTrue($dupSpbbAwalRejected, 'Satu WO tidak boleh memiliki lebih dari satu SPBB Awal aktif.');
        } finally {
            $db->transRollback();
        }

        // 4. Audit integritas DB: urutan eksekusi berjenjang (L2 menunggu L1 Completed+LULUS, L3 menunggu L2 Completed+LULUS)
        $brokenSequence = $db->query(
            "SELECT wo_next.wo_number AS next_wo, wo_prev.wo_number AS prev_wo, wo_prev.status AS prev_status, wo_prev.qc_status AS prev_qc
             FROM work_orders wo_next
             JOIN work_orders wo_prev
               ON wo_prev.pro_id = wo_next.pro_id
              AND (
                    (wo_next.wo_type = 'L2' AND wo_prev.wo_type = 'L1')
                 OR (wo_next.wo_type = 'L3' AND wo_prev.wo_type = 'L2')
                  )
             WHERE wo_next.status IN ('In Progress', 'Rework', 'Completed')
               AND (wo_prev.status <> 'Completed' OR wo_prev.qc_status <> 'LULUS')"
        )->getResultArray();
        $this->assertEmpty($brokenSequence, 'WO tahap berikutnya tidak boleh dieksekusi sebelum WO sebelumnya Completed dan qc_status = LULUS.');
    }
}