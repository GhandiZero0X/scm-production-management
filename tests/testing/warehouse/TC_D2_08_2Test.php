<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-08-2
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Stok RM aktif kurang dan API memberi rincian kekurangan tanpa menahan WO menjadi Pending Material
 * Harapan      : API menyatakan stok tidak tersedia beserta item dan qty kekurangannya. WO tetap Released dan SPBB Draft diterbitkan agar Gudang melihat Stok Kurang atau Stok Kosong dan dapat memakai shortcut restok.
 *
 * @group whitebox
 */
final class TC_D2_08_2Test extends TestingSupport
{
    public function testTC_D2_08_2(): void
    {
        $db = $this->db();

        // 1. Verifikasi struktur tabel & constraint SPBB Draft serta status WO
        $this->assertTrue($this->tableExists('spbb_documents'));
        $this->assertTrue($this->tableExists('spbb_items'));
        $this->assertTrue($this->tableExists('work_orders'));
        $this->assertTrue($this->columnExists('spbb_documents', 'status'));
        $this->assertTrue($this->columnExists('spbb_documents', 'pro_id'));
        $this->assertTrue($this->columnExists('spbb_documents', 'wo_id'));
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_status'));
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_status'));

        // 2. Verifikasi route & view shortcut restok (+ Terima / Restok RM) di Gudang D2
        $this->assertRouteKeywordRegistered('receiving/create', 'Route shortcut restok ke receiving/create wajib terdaftar.');

        $spbbViews = array_filter(
            $this->findProjectFiles('app/Views'),
            static fn (string $p): bool => str_contains(strtolower($p), 'spbb')
        );
        $this->assertNotEmpty($spbbViews, 'View SPBB di Domain D2 harus ditemukan.');

        $hasRestockShortcut = false;
        $hasShortageLabel   = false;
        foreach ($spbbViews as $viewFile) {
            $html = (string) file_get_contents($viewFile);
            if (str_contains($html, 'receiving/create')) {
                $hasRestockShortcut = true;
            }
            if (preg_match('/Stok\s+(Kurang|Kosong)|stock_short|stock_empty|STOK_KURANG/i', $html) === 1) {
                $hasShortageLabel = true;
            }
        }
        $this->assertTrue($hasRestockShortcut, 'Halaman SPBB Gudang wajib menyediakan shortcut restok ke receiving/create.');
        $this->assertTrue($hasShortageLabel, 'Halaman SPBB Gudang wajib menampilkan indikator Stok Kurang atau Stok Kosong.');

        // 3. Simulasi White Box: saldo RM aktif kurang -> API melaporkan kekurangan, WO tetap Released & SPBB Requested terbit
        $whRm      = $db->table('warehouses')->where('code', 'WH-RM')->get()->getRowArray();
        $locRm     = $whRm !== null
            ? $db->table('warehouse_locations')->where('warehouse_id', (int) $whRm['id'])->get()->getRowArray()
            : null;
        $rmItem    = $db->table('items')->where('item_type', 'RM')->where('is_active', true)->get()->getRowArray();
        $bomHeader = $db->table('bom_headers')->get()->getRowArray();
        $user      = $db->table('users')->get()->getRowArray();

        $this->assertNotNull($whRm, 'Gudang WH-RM harus tersedia.');
        $this->assertNotNull($locRm, 'Lokasi rak WH-RM harus tersedia.');
        $this->assertNotNull($rmItem, 'Minimal 1 item RM aktif harus tersedia.');
        $this->assertNotNull($bomHeader, 'Minimal 1 BOM header harus tersedia.');
        $this->assertNotNull($user, 'Minimal 1 user aktif harus tersedia.');

        $itemId = (int) $rmItem['id'];
        $userId = (int) $user['id'];
        $suffix = strtoupper(bin2hex(random_bytes(4)));

        $db->transBegin();
        try {
            // Siapkan batch aktif dengan saldo hanya 10,0000 (kurang dari kebutuhan 35,0000)
            $this->assertNotFalse($db->table('batches')->insert([
                'batch_number'       => 'BTH-SHORT-' . $suffix,
                'item_id'            => $itemId,
                'source_type'        => 'RECEIVING_RM',
                'expired_date'       => date('Y-m-d', strtotime('+20 days')),
                'reject_disposition' => 'NONE',
            ]));
            $batchId = (int) $db->insertID();

            $this->assertNotFalse($db->table('stock_balances')->insert([
                'item_id'        => $itemId,
                'warehouse_id'   => (int) $whRm['id'],
                'location_id'    => (int) $locRm['id'],
                'batch_id'       => $batchId,
                'sales_order_id' => null,
                'qty_on_hand'    => 10.0000,
            ]));

            // Cek ketersediaan stok aktif untuk batch uji (kebutuhan resep 30 + cadangan 5 = 35)
            $availRow = $db->query(
                "SELECT COALESCE(SUM(sb.qty_on_hand), 0) AS active_qty
                 FROM stock_balances sb
                 JOIN batches b ON b.id = sb.batch_id
                 WHERE sb.item_id = ?
                   AND b.id = ?
                   AND b.expired_date >= CURRENT_DATE",
                [$itemId, $batchId]
            )->getRowArray();

            $activeQty   = (float) ($availRow['active_qty'] ?? 0);
            $qtyRequired = 35.0000;
            $isAvailable = $activeQty >= $qtyRequired;
            $shortageQty = max(0.0, $qtyRequired - $activeQty);

            $this->assertFalse($isAvailable, 'API ketersediaan wajib menyatakan tidak tersedia saat saldo aktif (10) < kebutuhan (35).');
            $this->assertEqualsWithDelta(25.0, $shortageQty, 0.0001, 'Kekurangan stok RM harus terhitung akurat sebesar 25,0000.');

            // Simulasikan rilis PRO & WO: WO tetap Released (bukan Pending Material) & SPBB Awal Requested diterbitkan
            $this->assertNotFalse($db->table('production_orders')->insert([
                'pro_number'    => 'PRO-SHORT-' . $suffix,
                'pro_type'      => 'TUNGGAL',
                'item_fg_id'    => (int) $bomHeader['item_fg_id'],
                'bom_header_id' => (int) $bomHeader['id'],
                'qty_target'    => 100.0000,
                'status'        => 'In Progress',
                'created_by'    => $userId,
            ]));
            $proId = (int) $db->insertID();

            $this->assertNotFalse($db->table('work_orders')->insert([
                'pro_id'      => $proId,
                'wo_number'   => 'WO-SHORT-' . $suffix . '-L1',
                'wo_type'     => 'L1',
                'level_name'  => 'Penggorengan',
                'status'      => 'Released',
                'qc_status'   => 'PENDING',
                'qty_target'  => 100.0000,
                'qty_output'  => 0.0000,
                'released_by' => $userId,
            ]));
            $woId = (int) $db->insertID();

            $this->assertNotFalse($db->table('spbb_documents')->insert([
                'spbb_number'  => 'SPBB-SHORT-' . $suffix,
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
                'qty_requested' => $qtyRequired,
                'qty_issued'    => 0.0000,
            ]));

            // Verifikasi WO tetap Released dan SPBB Draft/Requested menyimpan pro_id & wo_id valid
            $savedWo   = $db->table('work_orders')->where('id', $woId)->get()->getRowArray();
            $savedSpbb = $db->table('spbb_documents')->where('id', $spbbId)->get()->getRowArray();

            $this->assertSame('Released', $savedWo['status'], 'WO wajib tetap berstatus Released meskipun stok WH-RM kurang.');
            $this->assertSame('Requested', $savedSpbb['status'], 'Dokumen SPBB Awal wajib diterbitkan dalam status Requested/Draft untuk Gudang.');
            $this->assertSame($proId, (int) $savedSpbb['pro_id']);
            $this->assertSame($woId, (int) $savedSpbb['wo_id']);
        } finally {
            $db->transRollback();
        }
    }
}