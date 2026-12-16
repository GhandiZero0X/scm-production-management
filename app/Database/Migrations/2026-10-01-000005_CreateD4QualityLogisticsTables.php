<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateD4QualityLogisticsTables extends Migration
{
    public function up()
    {
        $now = new RawSql('NOW()');

        // 1. qc_parameters
        $this->forge->addField([
            'id'               => ['type' => 'INTEGER', 'auto_increment' => true],
            'code'             => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'name'             => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => false],
            'inspection_stage' => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => false],
            'data_type'        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'BOOLEAN_STATUS'],
            'min_value'        => ['type' => 'NUMERIC', 'constraint' => '10,2', 'null' => true],
            'max_value'        => ['type' => 'NUMERIC', 'constraint' => '10,2', 'null' => true],
            'unit_label'       => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'pass_label'       => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false],
            'fail_label'       => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false],
            'description'      => ['type' => 'TEXT', 'null' => true],
            'is_mandatory'     => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'is_active'        => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_at'       => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'       => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('inspection_stage');
        $this->forge->addKey('is_active');
        $this->forge->createTable('qc_parameters');

        // 2. wo_qc_requirements
        $this->forge->addField([
            'id'            => ['type' => 'INTEGER', 'auto_increment' => true],
            'work_order_id' => ['type' => 'INTEGER', 'null' => false],
            'item_id'       => ['type' => 'INTEGER', 'null' => false],
            'qty_required'  => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'created_by'    => ['type' => 'INTEGER', 'null' => false],
            'created_at'    => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'    => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['work_order_id', 'item_id'], 'uq_wo_qc_req_item');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_wo_qc_item');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_wo_qc_user');
        $this->forge->createTable('wo_qc_requirements');

        // 3. wo_qc_inspections
        $this->forge->addField([
            'id'                => ['type' => 'INTEGER', 'auto_increment' => true],
            'inspection_number' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'pro_id'            => ['type' => 'INTEGER', 'null' => false],
            'work_order_id'     => ['type' => 'INTEGER', 'null' => false],
            'wo_type'           => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
            'check_sequence'    => ['type' => 'SMALLINT', 'null' => false, 'default' => 1],
            'result_status'     => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => false],
            'notes'             => ['type' => 'TEXT', 'null' => true],
            'inspector_id'      => ['type' => 'INTEGER', 'null' => false],
            'inspected_at'      => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'created_at'        => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'        => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['work_order_id', 'check_sequence'], 'uq_wo_qci_seq');
        $this->forge->addKey('pro_id');
        $this->forge->addKey('result_status');
        $this->forge->addForeignKey('inspector_id', 'users', 'id', '', 'RESTRICT', 'fk_wo_qci_inspector');
        $this->forge->createTable('wo_qc_inspections');

        // 4. wo_qc_inspection_details
        $this->forge->addField([
            'id'                  => ['type' => 'INTEGER', 'auto_increment' => true],
            'wo_qc_inspection_id' => ['type' => 'INTEGER', 'null' => false],
            'qc_parameter_id'     => ['type' => 'INTEGER', 'null' => false],
            'measured_value'      => ['type' => 'NUMERIC', 'constraint' => '10,2', 'null' => true],
            'result_label'        => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false],
            'is_passed'           => ['type' => 'BOOLEAN', 'null' => false],
            'notes'               => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['wo_qc_inspection_id', 'qc_parameter_id'], 'uq_wo_qci_det_param');
        $this->forge->addKey('qc_parameter_id');
        $this->forge->addForeignKey('wo_qc_inspection_id', 'wo_qc_inspections', 'id', '', 'RESTRICT', 'fk_wo_qci_det_hdr');
        $this->forge->addForeignKey('qc_parameter_id', 'qc_parameters', 'id', '', 'RESTRICT', 'fk_wo_qci_det_param');
        $this->forge->createTable('wo_qc_inspection_details');

        // 5. inspection_reports
        $this->forge->addField([
            'id'                            => ['type' => 'INTEGER', 'auto_increment' => true],
            'ir_number'                     => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'pro_result_id'                 => ['type' => 'INTEGER', 'null' => false, 'unique' => true],
            'seal_integrity'                => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
            'net_weight_gram'               => ['type' => 'NUMERIC', 'constraint' => '10,2', 'null' => false],
            'net_weight_status'             => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'packaging_gas_integrity'       => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
            'packaging_gas_integrity_notes' => ['type' => 'TEXT', 'null' => true],
            'qty_inspected'                 => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'qty_accepted'                  => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_hold'                      => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'hold_notes'                    => ['type' => 'TEXT', 'null' => true],
            'qty_rejected'                  => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_hold_remaining'            => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'status'                        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'Posted'],
            'inspector_id'                  => ['type' => 'INTEGER', 'null' => false],
            'inspected_at'                  => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'created_at'                    => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'                    => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('status');
        $this->forge->addKey('inspected_at');
        $this->forge->addForeignKey('inspector_id', 'users', 'id', '', 'RESTRICT', 'fk_ir_inspector');
        $this->forge->createTable('inspection_reports');

        // 6. ir_parameter_results
        $this->forge->addField([
            'id'                   => ['type' => 'INTEGER', 'auto_increment' => true],
            'inspection_report_id' => ['type' => 'INTEGER', 'null' => false],
            'qc_parameter_id'      => ['type' => 'INTEGER', 'null' => false],
            'measured_value'       => ['type' => 'NUMERIC', 'constraint' => '10,2', 'null' => true],
            'result_label'         => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false],
            'is_passed'            => ['type' => 'BOOLEAN', 'null' => false],
            'notes'                => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['inspection_report_id', 'qc_parameter_id'], 'uq_ir_param_res');
        $this->forge->addKey('qc_parameter_id');
        $this->forge->addForeignKey('inspection_report_id', 'inspection_reports', 'id', '', 'RESTRICT', 'fk_ir_param_ir');
        $this->forge->addForeignKey('qc_parameter_id', 'qc_parameters', 'id', '', 'RESTRICT', 'fk_ir_param_qcp');
        $this->forge->createTable('ir_parameter_results');

        // 7. ir_hold_resolutions
        $this->forge->addField([
            'id'                   => ['type' => 'INTEGER', 'auto_increment' => true],
            'inspection_report_id' => ['type' => 'INTEGER', 'null' => false],
            'resolution_type'      => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'qty_resolved'         => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'notes'                => ['type' => 'TEXT', 'null' => true],
            'resolved_by'          => ['type' => 'INTEGER', 'null' => false],
            'resolved_at'          => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('inspection_report_id');
        $this->forge->addForeignKey('inspection_report_id', 'inspection_reports', 'id', '', 'RESTRICT', 'fk_hold_res_ir');
        $this->forge->addForeignKey('resolved_by', 'users', 'id', '', 'RESTRICT', 'fk_hold_res_user');
        $this->forge->createTable('ir_hold_resolutions');

        // 8. return_inspections
        $this->forge->addField([
            'id'                       => ['type' => 'INTEGER', 'auto_increment' => true],
            'ir_return_number'         => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'sales_return_id'          => ['type' => 'INTEGER', 'null' => false],
            'return_receipt_id'        => ['type' => 'INTEGER', 'null' => false, 'unique' => true],
            'seal_integrity'           => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
            'net_weight_gram'          => ['type' => 'NUMERIC', 'constraint' => '10,2', 'null' => false],
            'net_weight_status'        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'packaging_gas_integrity'  => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
            'defect_classification'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'physical_condition_notes' => ['type' => 'TEXT', 'null' => false],
            'inspector_id'             => ['type' => 'INTEGER', 'null' => false],
            'inspected_at'             => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'created_at'               => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('sales_return_id');
        $this->forge->addForeignKey('inspector_id', 'users', 'id', '', 'RESTRICT', 'fk_ret_ir_inspector');
        $this->forge->createTable('return_inspections');

        // 9. reject_dispositions
        $this->forge->addField([
            'id'                   => ['type' => 'INTEGER', 'auto_increment' => true],
            'inspection_report_id' => ['type' => 'INTEGER', 'null' => true],
            'return_inspection_id' => ['type' => 'INTEGER', 'null' => true],
            'batch_id'             => ['type' => 'INTEGER', 'null' => false],
            'item_id'              => ['type' => 'INTEGER', 'null' => false],
            'qty_disposed'         => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'disposition_type'     => ['type' => 'VARCHAR', 'constraint' => 25, 'null' => false, 'default' => 'DIJUAL_KEMBALI'],
            'disposition_notes'    => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'decided_by'           => ['type' => 'INTEGER', 'null' => false],
            'decided_at'           => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('inspection_report_id');
        $this->forge->addKey('return_inspection_id');
        $this->forge->addKey('batch_id');
        $this->forge->addForeignKey('inspection_report_id', 'inspection_reports', 'id', '', 'RESTRICT', 'fk_rej_disp_ir');
        $this->forge->addForeignKey('return_inspection_id', 'return_inspections', 'id', '', 'RESTRICT', 'fk_rej_disp_ret_ir');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_rej_disp_item');
        $this->forge->addForeignKey('decided_by', 'users', 'id', '', 'RESTRICT', 'fk_rej_disp_user');
        $this->forge->createTable('reject_dispositions');

        // 10. delivery_orders
        $this->forge->addField([
            'id'                    => ['type' => 'INTEGER', 'auto_increment' => true],
            'do_number'             => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'do_type'               => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => false],
            'sales_order_id'        => ['type' => 'INTEGER', 'null' => false],
            'sales_return_id'       => ['type' => 'INTEGER', 'null' => true],
            'is_billable'           => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'status'                => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'Siap Kirim'],
            'shipping_address'      => ['type' => 'TEXT', 'null' => false],
            'delivery_notes'        => ['type' => 'TEXT', 'null' => true],
            'dispatched_by'         => ['type' => 'INTEGER', 'null' => true],
            'dispatched_at'         => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'received_at'           => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'received_confirmed_by' => ['type' => 'INTEGER', 'null' => true],
            'created_by'            => ['type' => 'INTEGER', 'null' => false],
            'created_at'            => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'            => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('sales_order_id');
        $this->forge->addKey('sales_return_id');
        $this->forge->addKey('do_type');
        $this->forge->addKey('status');
        $this->forge->addKey('received_at');
        $this->forge->addForeignKey('dispatched_by', 'users', 'id', '', 'RESTRICT', 'fk_do_dispatched');
        $this->forge->addForeignKey('received_confirmed_by', 'users', 'id', '', 'RESTRICT', 'fk_do_received_by');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_do_created');
        $this->forge->createTable('delivery_orders');

        // 11. delivery_order_items
        $this->forge->addField([
            'id'                         => ['type' => 'INTEGER', 'auto_increment' => true],
            'delivery_order_id'          => ['type' => 'INTEGER', 'null' => false],
            'sales_order_item_id'        => ['type' => 'INTEGER', 'null' => false],
            'item_id'                    => ['type' => 'INTEGER', 'null' => false],
            'unit_id'                    => ['type' => 'INTEGER', 'null' => false],
            'conversion_factor_snapshot' => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 1],
            'qty_delivered'              => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'qty_delivered_base'         => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['delivery_order_id', 'sales_order_item_id'], 'uq_do_items_do_soi');
        $this->forge->addKey('unit_id');
        $this->forge->addKey('sales_order_item_id');
        $this->forge->addForeignKey('delivery_order_id', 'delivery_orders', 'id', '', 'RESTRICT', 'fk_doi_do');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_doi_item');
        $this->forge->addForeignKey('unit_id', 'units', 'id', '', 'RESTRICT', 'fk_doi_unit');
        $this->forge->createTable('delivery_order_items');
    }

    public function down()
    {
        $this->forge->dropTable('delivery_order_items', true);
        $this->forge->dropTable('delivery_orders', true);
        $this->forge->dropTable('reject_dispositions', true);
        $this->forge->dropTable('return_inspections', true);
        $this->forge->dropTable('ir_hold_resolutions', true);
        $this->forge->dropTable('ir_parameter_results', true);
        $this->forge->dropTable('inspection_reports', true);
        $this->forge->dropTable('wo_qc_inspection_details', true);
        $this->forge->dropTable('wo_qc_inspections', true);
        $this->forge->dropTable('wo_qc_requirements', true);
        $this->forge->dropTable('qc_parameters', true);
    }
}
