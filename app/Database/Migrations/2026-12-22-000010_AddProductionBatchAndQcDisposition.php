<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddProductionBatchAndQcDisposition extends Migration
{
    public function up(): void
    {
        $qty = ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0];

        $this->forge->addColumn('production_orders', [
            'batch_number'     => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'batch_started_at' => ['type' => 'TIMESTAMPTZ', 'null' => true],
        ]);
        $this->forge->addColumn('work_orders', [
            'qty_good'        => $qty,
            'qty_reject'      => $qty,
            'qty_rework'      => $qty,
            'variance_reason' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addColumn('wo_qc_inspections', [
            'qty_inspected'       => $qty,
            'qty_good'            => $qty,
            'qty_reject'          => $qty,
            'qty_rework'          => $qty,
            'sample_weight_min_g' => ['type' => 'NUMERIC', 'constraint' => '10,2', 'null' => true],
            'sample_weight_avg_g' => ['type' => 'NUMERIC', 'constraint' => '10,2', 'null' => true],
            'variance_reason'     => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addColumn('pro_results', [
            'qty_good'        => $qty,
            'qty_reject'      => $qty,
            'qty_rework'      => $qty,
            'variance_reason' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addColumn('wo_bom_snapshots', [
            'qty_reserve_used' => $qty,
        ]);
        // Penelusuran batch gudang ke PRO dan batch induknya. Reject memakai
        // sub-batch turunan, hasil bagus memakai nomor batch produksi apa adanya.
        $this->forge->addColumn('batches', [
            'pro_id'          => ['type' => 'INTEGER', 'null' => true],
            'parent_batch_id' => ['type' => 'INTEGER', 'null' => true],
            'batch_kind'      => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => false, 'default' => 'STANDARD'],
        ]);

        // PRO aktif lama mendapat batch induk dari waktu rilis WO pertama.
        // PRO selesai lama dibiarkan kosong agar batch gudang historisnya
        // tidak diganti diam-diam.
        $this->db->query(<<<'SQL'
            UPDATE production_orders po
            SET batch_number = 'BTH-PRO-' || TO_CHAR(COALESCE(first_release.released_at, po.created_at), 'YYYYMM')
                               || '-' || LPAD(po.id::text, 6, '0'),
                batch_started_at = COALESCE(first_release.released_at, po.created_at)
            FROM (
                SELECT pro_id, MIN(released_at) AS released_at
                FROM work_orders
                WHERE released_at IS NOT NULL
                GROUP BY pro_id
            ) first_release
            WHERE first_release.pro_id = po.id
              AND po.status = 'In Progress'
              AND po.batch_number IS NULL
            SQL);

        $this->db->query(<<<'SQL'
            UPDATE work_orders
            SET qty_good = CASE WHEN qc_status = 'LULUS' THEN qty_output ELSE 0 END,
                qty_reject = 0,
                qty_rework = CASE WHEN status = 'Rework' THEN qty_output ELSE 0 END
            SQL);

        $this->db->query(<<<'SQL'
            UPDATE wo_qc_inspections qci
            SET qty_inspected = wo.qty_output,
                qty_good = CASE WHEN qci.result_status = 'LULUS' THEN wo.qty_output ELSE 0 END,
                qty_reject = 0,
                qty_rework = CASE WHEN qci.result_status = 'TIDAK_LULUS' THEN wo.qty_output ELSE 0 END
            FROM work_orders wo
            WHERE wo.id = qci.work_order_id
            SQL);

        $this->db->query('UPDATE pro_results SET qty_good = qty_produced, qty_reject = 0, qty_rework = 0');

        $this->db->query(<<<'SQL'
            UPDATE wo_bom_snapshots
            SET qty_reserve_used = LEAST(
                GREATEST(qty_consumed - qty_recipe, 0),
                qty_reserve
            )
            SQL);

        $this->db->query(<<<'SQL'
            CREATE UNIQUE INDEX uq_pro_batch_number
            ON production_orders (batch_number)
            WHERE batch_number IS NOT NULL
            SQL);

        $constraints = [
            ['production_orders', 'chk_pro_batch_number', "batch_number IS NULL OR BTRIM(batch_number) <> ''"],
            ['work_orders', 'chk_wo_disposition_nonneg', 'qty_good >= 0 AND qty_reject >= 0 AND qty_rework >= 0'],
            ['work_orders', 'chk_wo_disposition_output', 'qty_good + qty_reject + qty_rework <= qty_output'],
            ['wo_qc_inspections', 'chk_qci_disposition_nonneg', 'qty_inspected >= 0 AND qty_good >= 0 AND qty_reject >= 0 AND qty_rework >= 0'],
            ['wo_qc_inspections', 'chk_qci_disposition_total', 'qty_good + qty_reject + qty_rework = qty_inspected'],
            ['wo_qc_inspections', 'chk_qci_sample_weight', '(sample_weight_min_g IS NULL OR sample_weight_min_g > 0) AND (sample_weight_avg_g IS NULL OR sample_weight_avg_g > 0) AND (sample_weight_min_g IS NULL OR sample_weight_avg_g IS NULL OR sample_weight_avg_g >= sample_weight_min_g)'],
            ['pro_results', 'chk_pro_result_disposition_nonneg', 'qty_good >= 0 AND qty_reject >= 0 AND qty_rework >= 0'],
            ['wo_bom_snapshots', 'chk_wo_snap_reserve_used', 'qty_reserve_used >= 0 AND qty_reserve_used <= qty_reserve'],
        ];
        foreach ($constraints as [$table, $name, $check]) {
            $this->db->query("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$check})");
        }

        $this->db->query('ALTER TABLE batches ADD CONSTRAINT fk_batches_pro FOREIGN KEY (pro_id) REFERENCES production_orders(id) ON DELETE RESTRICT');
        $this->db->query('ALTER TABLE batches ADD CONSTRAINT fk_batches_parent FOREIGN KEY (parent_batch_id) REFERENCES batches(id) ON DELETE RESTRICT');
        $this->db->query("ALTER TABLE batches ADD CONSTRAINT chk_batches_kind CHECK (batch_kind IN ('STANDARD', 'GOOD', 'REJECT'))");
        $this->db->query('CREATE INDEX idx_batches_pro ON batches (pro_id)');
        $this->db->query('CREATE INDEX idx_batches_parent ON batches (parent_batch_id)');

        // Kelebihan hasil bagus masuk stok bebas WH-FG (sales_order_id NULL).
        // Reject tetap tidak boleh terkunci ke SO.
        $this->db->query('ALTER TABLE ir_receipt_items DROP CONSTRAINT IF EXISTS chk_ir_rcv_so_lock');
        $this->db->query("ALTER TABLE ir_receipt_items ADD CONSTRAINT chk_ir_rcv_so_lock CHECK (qc_category <> 'REJECTED' OR sales_order_id IS NULL)");
    }

    public function down(): void
    {
        $constraints = [
            ['wo_bom_snapshots', 'chk_wo_snap_reserve_used'],
            ['pro_results', 'chk_pro_result_disposition_nonneg'],
            ['wo_qc_inspections', 'chk_qci_sample_weight'],
            ['wo_qc_inspections', 'chk_qci_disposition_total'],
            ['wo_qc_inspections', 'chk_qci_disposition_nonneg'],
            ['work_orders', 'chk_wo_disposition_output'],
            ['work_orders', 'chk_wo_disposition_nonneg'],
            ['production_orders', 'chk_pro_batch_number'],
        ];
        foreach ($constraints as [$table, $name]) {
            $this->db->query("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        }
        $this->db->query('DROP INDEX IF EXISTS uq_pro_batch_number');
        $this->db->query('ALTER TABLE ir_receipt_items DROP CONSTRAINT IF EXISTS chk_ir_rcv_so_lock');
        $this->db->query("ALTER TABLE ir_receipt_items ADD CONSTRAINT chk_ir_rcv_so_lock CHECK (qc_category <> 'ACCEPTED' OR sales_order_id IS NOT NULL)");
        $this->db->query('DROP INDEX IF EXISTS idx_batches_parent');
        $this->db->query('DROP INDEX IF EXISTS idx_batches_pro');
        $this->db->query('ALTER TABLE batches DROP CONSTRAINT IF EXISTS chk_batches_kind');
        $this->db->query('ALTER TABLE batches DROP CONSTRAINT IF EXISTS fk_batches_parent');
        $this->db->query('ALTER TABLE batches DROP CONSTRAINT IF EXISTS fk_batches_pro');
        $this->forge->dropColumn('batches', ['pro_id', 'parent_batch_id', 'batch_kind']);

        $this->forge->dropColumn('wo_bom_snapshots', ['qty_reserve_used']);
        $this->forge->dropColumn('pro_results', ['qty_good', 'qty_reject', 'qty_rework', 'variance_reason']);
        $this->forge->dropColumn('wo_qc_inspections', [
            'qty_inspected', 'qty_good', 'qty_reject', 'qty_rework',
            'sample_weight_min_g', 'sample_weight_avg_g', 'variance_reason',
        ]);
        $this->forge->dropColumn('work_orders', ['qty_good', 'qty_reject', 'qty_rework', 'variance_reason']);
        $this->forge->dropColumn('production_orders', ['batch_number', 'batch_started_at']);
    }
}
