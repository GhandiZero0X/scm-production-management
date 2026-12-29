<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateD3ProductionTables extends Migration
{
    public function up()
    {
        $now  = new RawSql('NOW()');
        $curr = new RawSql('CURRENT_DATE');

        // 1. item_standard_costs
        $this->forge->addField([
            'id'             => ['type' => 'INTEGER', 'auto_increment' => true],
            'item_id'        => ['type' => 'INTEGER', 'null' => false],
            'standard_cost'  => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false],
            'effective_date' => ['type' => 'DATE', 'null' => false, 'default' => $curr],
            'is_active'      => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_by'     => ['type' => 'INTEGER', 'null' => false],
            'updated_by'     => ['type' => 'INTEGER', 'null' => true],
            'created_at'     => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'     => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('item_id');
        $this->forge->addKey(['item_id', 'is_active']);
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_item_cost_item');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_item_cost_created');
        $this->forge->addForeignKey('updated_by', 'users', 'id', '', 'RESTRICT', 'fk_item_cost_updated');
        $this->forge->createTable('item_standard_costs');

        // 2. bom_headers
        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'auto_increment' => true],
            'item_fg_id' => ['type' => 'INTEGER', 'null' => false],
            'version'    => ['type' => 'INTEGER', 'null' => false, 'default' => 1],
            'is_active'  => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'status'     => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'BELUM_DEFAULT'],
            'notes'      => ['type' => 'TEXT', 'null' => true],
            'created_by' => ['type' => 'INTEGER', 'null' => false],
            'updated_by' => ['type' => 'INTEGER', 'null' => true],
            'created_at' => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at' => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['item_fg_id', 'version'], 'uq_bom_fg_version');
        $this->forge->addKey('is_active');
        $this->forge->addForeignKey('item_fg_id', 'items', 'id', '', 'RESTRICT', 'fk_bom_fg');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_bom_created');
        $this->forge->addForeignKey('updated_by', 'users', 'id', '', 'RESTRICT', 'fk_bom_updated');
        $this->forge->createTable('bom_headers');

        // 3. bom_levels
        $this->forge->addField([
            'id'                    => ['type' => 'INTEGER', 'auto_increment' => true],
            'bom_header_id'         => ['type' => 'INTEGER', 'null' => false],
            'level_no'              => ['type' => 'SMALLINT', 'null' => false],
            'level_name'            => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
            'overhead_utility_rate' => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['bom_header_id', 'level_no'], 'uq_bom_level_no');
        $this->forge->addForeignKey('bom_header_id', 'bom_headers', 'id', '', 'RESTRICT', 'fk_bom_lvl_hdr');
        $this->forge->createTable('bom_levels');

        // 4. bom_items
        $this->forge->addField([
            'id'                   => ['type' => 'INTEGER', 'auto_increment' => true],
            'bom_level_id'         => ['type' => 'INTEGER', 'null' => false],
            'item_id'              => ['type' => 'INTEGER', 'null' => false],
            'qty_per_unit'         => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'usage_basis'          => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'PER_UNIT'],
            'reserve_pct'          => ['type' => 'NUMERIC', 'constraint' => '5,2', 'null' => false, 'default' => 0],
            'qty_reserve_per_unit' => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['bom_level_id', 'item_id'], 'uq_bom_level_item');
        $this->forge->addForeignKey('bom_level_id', 'bom_levels', 'id', '', 'RESTRICT', 'fk_bom_item_lvl');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_bom_item_ref');
        $this->forge->createTable('bom_items');

        // 5. production_orders
        $this->forge->addField([
            'id'                           => ['type' => 'INTEGER', 'auto_increment' => true],
            'pro_number'                   => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'pro_type'                     => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'item_fg_id'                   => ['type' => 'INTEGER', 'null' => false],
            'bom_header_id'                => ['type' => 'INTEGER', 'null' => false],
            'qty_target'                   => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'status'                       => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'Draft'],
            'total_hpp_material'           => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'total_hpp_overhead'           => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'total_hpp_spbb_lanjutan'      => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'total_hpp_leftover_deduction' => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'total_hpp'                    => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'hpp_per_unit'                 => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'batch_number'                 => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'batch_started_at'             => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'pdf_path'                     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'pdf_sha256'                   => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'pdf_issued_at'                => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'pdf_issued_by'                => ['type' => 'INTEGER', 'null' => true],
            'pdf_data_fingerprint'         => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'created_by'                   => ['type' => 'INTEGER', 'null' => false],
            'created_at'                   => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'                   => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('item_fg_id');
        $this->forge->addKey('pro_type');
        $this->forge->addKey('status');
        $this->forge->addKey('pdf_sha256');
        $this->forge->addForeignKey('item_fg_id', 'items', 'id', '', 'RESTRICT', 'fk_pro_fg');
        $this->forge->addForeignKey('bom_header_id', 'bom_headers', 'id', '', 'RESTRICT', 'fk_pro_bom');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_pro_user');
        $this->forge->addForeignKey('pdf_issued_by', 'users', 'id', '', 'RESTRICT', 'fk_pro_pdf_issued_by');
        $this->forge->createTable('production_orders');

        // 6. pro_so_allocations
        $this->forge->addField([
            'id'                  => ['type' => 'INTEGER', 'auto_increment' => true],
            'pro_id'              => ['type' => 'INTEGER', 'null' => false],
            'sales_order_id'      => ['type' => 'INTEGER', 'null' => false],
            'sales_order_item_id' => ['type' => 'INTEGER', 'null' => false],
            'sales_return_id'     => ['type' => 'INTEGER', 'null' => true],
            'priority_order'      => ['type' => 'SMALLINT', 'null' => false, 'default' => 1],
            'qty_allocated'       => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'qty_fulfilled'       => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['pro_id', 'sales_order_item_id'], 'uq_pro_so_alloc');
        $this->forge->addUniqueKey(['pro_id', 'priority_order'], 'uq_pro_alloc_prio');
        $this->forge->addKey('sales_order_id');
        $this->forge->addKey('sales_order_item_id');
        $this->forge->addKey('sales_return_id');
        $this->forge->addForeignKey('pro_id', 'production_orders', 'id', '', 'RESTRICT', 'fk_pro_alloc_pro');
        $this->forge->createTable('pro_so_allocations');

        // 7. work_orders
        $this->forge->addField([
            'id'                     => ['type' => 'INTEGER', 'auto_increment' => true],
            'pro_id'                 => ['type' => 'INTEGER', 'null' => false],
            'wo_number'              => ['type' => 'VARCHAR', 'constraint' => 35, 'null' => false, 'unique' => true],
            'wo_type'                => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
            'level_name'             => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
            'status'                 => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'Draft'],
            'qc_status'              => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'PENDING'],
            'qty_target'             => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'qty_output'             => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'output_uom'             => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => false, 'default' => 'PCS'],
            'output_item_name'       => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'overhead_rate_snapshot' => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'hpp_material_snapshot'  => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'hpp_overhead_snapshot'  => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'hpp_level_total'        => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'started_at'             => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'completed_at'           => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'operator_name'          => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'execution_notes'        => ['type' => 'TEXT', 'null' => true],
            'released_by'            => ['type' => 'INTEGER', 'null' => true],
            'released_at'            => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'created_at'             => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'             => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['pro_id', 'wo_type'], 'uq_wo_pro_type');
        $this->forge->addKey('status');
        $this->forge->addKey('qc_status');
        $this->forge->addForeignKey('pro_id', 'production_orders', 'id', '', 'RESTRICT', 'fk_wo_pro');
        $this->forge->addForeignKey('released_by', 'users', 'id', '', 'RESTRICT', 'fk_wo_rel_by');
        $this->forge->createTable('work_orders');

        // 8. wo_bom_snapshots
        $this->forge->addField([
            'id'                     => ['type' => 'INTEGER', 'auto_increment' => true],
            'work_order_id'          => ['type' => 'INTEGER', 'null' => false],
            'item_id'                => ['type' => 'INTEGER', 'null' => false],
            'item_type_snapshot'     => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'item_standard_cost_id'  => ['type' => 'INTEGER', 'null' => true],
            'qty_per_unit_snapshot'  => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'usage_basis_snapshot'   => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'PER_UNIT'],
            'qty_required'           => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_additional'         => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_recipe'             => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_reserve'            => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_reserve_used'       => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_from_wh_prod'       => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_leftover'           => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'meter_start'            => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => true],
            'meter_end'              => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => true],
            'qty_consumed'           => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_consumed_posted'    => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'variance_reason'        => ['type' => 'TEXT', 'null' => true],
            'standard_cost_snapshot' => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false],
            'subtotal_cost'          => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['work_order_id', 'item_id'], 'uq_wo_bom_snap');
        $this->forge->addKey('item_type_snapshot');
        $this->forge->addForeignKey('work_order_id', 'work_orders', 'id', '', 'RESTRICT', 'fk_wo_snap_wo');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_wo_snap_item');
        $this->forge->addForeignKey('item_standard_cost_id', 'item_standard_costs', 'id', '', 'RESTRICT', 'fk_wo_snap_cost');
        $this->forge->createTable('wo_bom_snapshots');

        // 9. pro_results
        $this->forge->addField([
            'id'                    => ['type' => 'INTEGER', 'auto_increment' => true],
            'pro_id'                => ['type' => 'INTEGER', 'null' => false, 'unique' => true],
            'qty_produced'          => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'qty_good'              => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_reject'            => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_rework'            => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'variance_reason'       => ['type' => 'TEXT', 'null' => true],
            'status'                => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'Pending QC'],
            'total_hpp_snapshot'         => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false],
            'hpp_per_unit_snapshot'      => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false],
            'shelf_life_months_snapshot' => ['type' => 'SMALLINT', 'null' => false, 'default' => 6],
            'expired_date'               => ['type' => 'DATE', 'null' => false],
            'created_by'                 => ['type' => 'INTEGER', 'null' => false],
            'created_at'                 => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('status');
        $this->forge->addForeignKey('pro_id', 'production_orders', 'id', '', 'RESTRICT', 'fk_pro_res_pro');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_pro_res_user');
        $this->forge->createTable('pro_results');
    }

    public function down()
    {
        $this->forge->dropTable('pro_results', true, true);
        $this->forge->dropTable('wo_bom_snapshots', true, true);
        $this->forge->dropTable('work_orders', true, true);
        $this->forge->dropTable('pro_so_allocations', true, true);
        $this->forge->dropTable('production_orders', true, true);
        $this->forge->dropTable('bom_items', true, true);
        $this->forge->dropTable('bom_levels', true, true);
        $this->forge->dropTable('bom_headers', true, true);
        $this->forge->dropTable('item_standard_costs', true, true);
    }
}
