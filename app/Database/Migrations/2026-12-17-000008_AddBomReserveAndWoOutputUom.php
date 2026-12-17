<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddBomReserveAndWoOutputUom extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('bom_items', [
            'reserve_pct' => [
                'type'       => 'NUMERIC',
                'constraint' => '5,2',
                'null'       => false,
                'default'    => 0,
            ],
            'qty_reserve_per_unit' => [
                'type'       => 'NUMERIC',
                'constraint' => '15,4',
                'null'       => false,
                'default'    => 0,
            ],
        ]);

        $this->forge->addColumn('wo_bom_snapshots', [
            'qty_recipe' => [
                'type'       => 'NUMERIC',
                'constraint' => '15,4',
                'null'       => false,
                'default'    => 0,
            ],
            'qty_reserve' => [
                'type'       => 'NUMERIC',
                'constraint' => '15,4',
                'null'       => false,
                'default'    => 0,
            ],
        ]);

        $this->forge->addColumn('work_orders', [
            'output_uom' => [
                'type'       => 'VARCHAR',
                'constraint' => 15,
                'null'       => false,
                'default'    => 'PCS',
            ],
            'output_item_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => true,
            ],
        ]);

        // Backfill existing snapshots: qty_recipe = qty_required, qty_reserve = 0
        $this->db->query('UPDATE wo_bom_snapshots SET qty_recipe = qty_required, qty_reserve = 0');

        // Backfill existing work_orders: L1 & L2 output in KG (WIP), L3 & QC in PCS (FG)
        $this->db->query(<<<'SQL'
            UPDATE work_orders w
            SET output_uom = CASE WHEN w.wo_type IN ('L1', 'L2') THEN 'KG' ELSE 'PCS' END,
                output_item_name = CASE
                    WHEN w.wo_type = 'L1' THEN 'WIP-L1 Keripik Kentang Tawar'
                    WHEN w.wo_type = 'L2' THEN 'WIP-L2 Keripik Kentang Berbumbu'
                    ELSE i.name
                END,
                qty_target = CASE
                    WHEN w.wo_type IN ('L1', 'L2') THEN ROUND(w.qty_target * 0.1000, 4)
                    ELSE w.qty_target
                END,
                qty_output = CASE
                    WHEN w.wo_type IN ('L1', 'L2') THEN ROUND(w.qty_output * 0.1000, 4)
                    ELSE w.qty_output
                END
            FROM production_orders p
            JOIN items i ON i.id = p.item_fg_id
            WHERE w.pro_id = p.id
        SQL);
    }

    public function down(): void
    {
        $this->db->query(<<<'SQL'
            UPDATE work_orders
            SET qty_target = CASE WHEN wo_type IN ('L1', 'L2') AND output_uom = 'KG' THEN ROUND(qty_target * 10, 4) ELSE qty_target END,
                qty_output = CASE WHEN wo_type IN ('L1', 'L2') AND output_uom = 'KG' THEN ROUND(qty_output * 10, 4) ELSE qty_output END
        SQL);

        $this->forge->dropColumn('work_orders', ['output_uom', 'output_item_name']);
        $this->forge->dropColumn('wo_bom_snapshots', ['qty_recipe', 'qty_reserve']);
        $this->forge->dropColumn('bom_items', ['reserve_pct', 'qty_reserve_per_unit']);
    }
}
