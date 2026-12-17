<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddBomStatusAndItemNetWeight extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('bom_headers', [
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => false,
                'default'    => 'WAITING_QC',
            ],
        ]);

        $this->forge->addColumn('items', [
            'net_weight_grams' => [
                'type'       => 'NUMERIC',
                'constraint' => '10,2',
                'null'       => true,
                'default'    => null,
            ],
        ]);

        // Backfill bom_headers.status: ACTIVE if is_active, WAITING_QC if active FG & no L4 items, else INACTIVE
        $this->db->query(<<<'SQL'
            UPDATE bom_headers bh
            SET status = CASE
                WHEN bh.is_active IS TRUE THEN 'ACTIVE'
                WHEN EXISTS (
                    SELECT 1
                    FROM bom_levels bl
                    JOIN bom_items bi ON bi.bom_level_id = bl.id
                    WHERE bl.bom_header_id = bh.id AND bl.level_no = 4
                ) OR NOT EXISTS (
                    SELECT 1 FROM items i WHERE i.id = bh.item_fg_id AND i.is_active IS TRUE
                ) THEN 'INACTIVE'
                ELSE 'WAITING_QC'
            END
        SQL);

        $this->db->query("UPDATE items SET net_weight_grams = 100.00 WHERE item_type = 'FG' AND net_weight_grams IS NULL");
    }

    public function down(): void
    {
        $this->forge->dropColumn('items', 'net_weight_grams');
        $this->forge->dropColumn('bom_headers', 'status');
    }
}
