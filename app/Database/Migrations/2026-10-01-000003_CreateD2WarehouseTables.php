<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateD2WarehouseTables extends Migration
{
    public function up()
    {
        $now  = new RawSql('NOW()');
        $curr = new RawSql('CURRENT_DATE');

        // 1. warehouses
        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'auto_increment' => true],
            'code'       => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'unique' => true],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'is_active'  => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_at' => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at' => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('warehouses');

        // 2. warehouse_locations
        $this->forge->addField([
            'id'           => ['type' => 'INTEGER', 'auto_increment' => true],
            'warehouse_id' => ['type' => 'INTEGER', 'null' => false],
            'code'         => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'is_active'    => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_at'   => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'   => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('warehouse_id');
        $this->forge->addKey('is_active');
        $this->forge->addForeignKey('warehouse_id', 'warehouses', 'id', '', 'RESTRICT', 'fk_loc_wh');
        $this->forge->createTable('warehouse_locations');

        // 3. batches
        $this->forge->addField([
            'id'                 => ['type' => 'INTEGER', 'auto_increment' => true],
            'batch_number'       => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false, 'unique' => true],
            'item_id'            => ['type' => 'INTEGER', 'null' => false],
            'source_type'        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'expired_date'       => ['type' => 'DATE', 'null' => false],
            'reject_disposition' => ['type' => 'VARCHAR', 'constraint' => 25, 'null' => false, 'default' => 'NONE'],
            'pro_id'             => ['type' => 'INTEGER', 'null' => true],
            'parent_batch_id'    => ['type' => 'INTEGER', 'null' => true],
            'batch_kind'         => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => false, 'default' => 'STANDARD'],
            'created_at'         => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'         => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['item_id', 'expired_date'], false, false, 'idx_batches_fefo');
        $this->forge->addKey('expired_date');
        $this->forge->addKey('reject_disposition');
        $this->forge->addKey('pro_id', false, false, 'idx_batches_pro');
        $this->forge->addKey('parent_batch_id', false, false, 'idx_batches_parent');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_batch_item');
        $this->forge->addForeignKey('parent_batch_id', 'batches', 'id', '', 'RESTRICT', 'fk_batches_parent');
        $this->forge->createTable('batches');

        // 4. rm_receivings
        $this->forge->addField([
            'id'               => ['type' => 'INTEGER', 'auto_increment' => true],
            'receiving_number' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'supplier_type'    => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'PERUSAHAAN'],
            'supplier_doc_ref' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'receipt_date'     => ['type' => 'DATE', 'null' => false, 'default' => $curr],
            'warehouse_id'     => ['type' => 'INTEGER', 'null' => false],
            'notes'            => ['type' => 'TEXT', 'null' => true],
            'idempotency_key'  => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true, 'unique' => true],
            'created_by'       => ['type' => 'INTEGER', 'null' => false],
            'created_at'       => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('supplier_type');
        $this->forge->addKey('receipt_date');
        $this->forge->addKey('warehouse_id');
        $this->forge->addForeignKey('warehouse_id', 'warehouses', 'id', '', 'RESTRICT', 'fk_rcv_wh');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_rcv_user');
        $this->forge->createTable('rm_receivings');

        // 5. rm_receiving_items
        $this->forge->addField([
            'id'              => ['type' => 'INTEGER', 'auto_increment' => true],
            'rm_receiving_id' => ['type' => 'INTEGER', 'null' => false],
            'item_id'         => ['type' => 'INTEGER', 'null' => false],
            'location_id'     => ['type' => 'INTEGER', 'null' => false],
            'batch_id'        => ['type' => 'INTEGER', 'null' => false, 'unique' => true],
            'qty_received'    => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'expired_date'    => ['type' => 'DATE', 'null' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('rm_receiving_id', 'rm_receivings', 'id', '', 'RESTRICT', 'fk_rcvi_rcv');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_rcvi_item');
        $this->forge->addForeignKey('location_id', 'warehouse_locations', 'id', '', 'RESTRICT', 'fk_rcvi_loc');
        $this->forge->addForeignKey('batch_id', 'batches', 'id', '', 'RESTRICT', 'fk_rcvi_batch');
        $this->forge->createTable('rm_receiving_items');

        // 6. spbb_documents
        $this->forge->addField([
            'id'              => ['type' => 'INTEGER', 'auto_increment' => true],
            'spbb_number'     => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'spbb_type'       => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => false],
            'pro_id'          => ['type' => 'INTEGER', 'null' => false],
            'wo_id'           => ['type' => 'INTEGER', 'null' => false],
            'parent_spbb_id'  => ['type' => 'INTEGER', 'null' => true],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => false, 'default' => 'Requested'],
            'request_notes'   => ['type' => 'TEXT', 'null' => true],
            'idempotency_key' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true, 'unique' => true],
            'requested_by'    => ['type' => 'INTEGER', 'null' => false],
            'posted_by'            => ['type' => 'INTEGER', 'null' => true],
            'posted_at'            => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'pdf_path'             => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'pdf_sha256'           => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'pdf_issued_at'        => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'pdf_issued_by'        => ['type' => 'INTEGER', 'null' => true],
            'pdf_data_fingerprint' => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'created_at'           => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'           => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('pro_id');
        $this->forge->addKey('wo_id');
        $this->forge->addKey('parent_spbb_id');
        $this->forge->addKey('status');
        $this->forge->addKey('pdf_sha256');
        $this->forge->addForeignKey('parent_spbb_id', 'spbb_documents', 'id', '', 'RESTRICT', 'fk_spbb_parent');
        $this->forge->addForeignKey('requested_by', 'users', 'id', '', 'RESTRICT', 'fk_spbb_req_by');
        $this->forge->addForeignKey('posted_by', 'users', 'id', '', 'RESTRICT', 'fk_spbb_post_by');
        $this->forge->addForeignKey('pdf_issued_by', 'users', 'id', '', 'RESTRICT', 'fk_spbb_pdf_issued_by');
        $this->forge->createTable('spbb_documents');

        // 7. spbb_items
        $this->forge->addField([
            'id'                     => ['type' => 'INTEGER', 'auto_increment' => true],
            'spbb_id'                => ['type' => 'INTEGER', 'null' => false],
            'item_id'                => ['type' => 'INTEGER', 'null' => false],
            'batch_id'               => ['type' => 'INTEGER', 'null' => true],
            'source_location_id'     => ['type' => 'INTEGER', 'null' => true],
            'dest_location_id'       => ['type' => 'INTEGER', 'null' => true],
            'qty_requested'          => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'qty_issued'             => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'standard_cost_snapshot' => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('spbb_id');
        $this->forge->addKey('item_id');
        $this->forge->addKey('batch_id');
        $this->forge->addForeignKey('spbb_id', 'spbb_documents', 'id', '', 'RESTRICT', 'fk_spbbi_spbb');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_spbbi_item');
        $this->forge->addForeignKey('batch_id', 'batches', 'id', '', 'RESTRICT', 'fk_spbbi_batch');
        $this->forge->addForeignKey('source_location_id', 'warehouse_locations', 'id', '', 'RESTRICT', 'fk_spbbi_src_loc');
        $this->forge->addForeignKey('dest_location_id', 'warehouse_locations', 'id', '', 'RESTRICT', 'fk_spbbi_dst_loc');
        $this->forge->createTable('spbb_items');

        // 8. ir_receipts
        $this->forge->addField([
            'id'                   => ['type' => 'INTEGER', 'auto_increment' => true],
            'ir_receipt_number'    => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'inspection_report_id' => ['type' => 'INTEGER', 'null' => false],
            'hold_resolution_id'   => ['type' => 'INTEGER', 'null' => true, 'unique' => true],
            'receipt_date'         => ['type' => 'DATE', 'null' => false, 'default' => $curr],
            'idempotency_key'      => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true, 'unique' => true],
            'posted_by'            => ['type' => 'INTEGER', 'null' => false],
            'created_at'           => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('inspection_report_id');
        $this->forge->addKey('receipt_date');
        $this->forge->addForeignKey('posted_by', 'users', 'id', '', 'RESTRICT', 'fk_ir_rcv_user');
        $this->forge->createTable('ir_receipts');

        // 9. ir_receipt_items
        $this->forge->addField([
            'id'             => ['type' => 'INTEGER', 'auto_increment' => true],
            'ir_receipt_id'  => ['type' => 'INTEGER', 'null' => false],
            'item_id'        => ['type' => 'INTEGER', 'null' => false],
            'qc_category'    => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => false],
            'sales_order_id' => ['type' => 'INTEGER', 'null' => true],
            'warehouse_id'   => ['type' => 'INTEGER', 'null' => false],
            'location_id'    => ['type' => 'INTEGER', 'null' => false],
            'batch_id'       => ['type' => 'INTEGER', 'null' => false],
            'qty_received'   => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'expired_date'   => ['type' => 'DATE', 'null' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('ir_receipt_id');
        $this->forge->addKey('sales_order_id');
        $this->forge->addKey('batch_id');
        $this->forge->addForeignKey('ir_receipt_id', 'ir_receipts', 'id', '', 'RESTRICT', 'fk_ir_rcvi_hdr');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_ir_rcvi_item');
        $this->forge->addForeignKey('warehouse_id', 'warehouses', 'id', '', 'RESTRICT', 'fk_ir_rcvi_wh');
        $this->forge->addForeignKey('location_id', 'warehouse_locations', 'id', '', 'RESTRICT', 'fk_ir_rcvi_loc');
        $this->forge->addForeignKey('batch_id', 'batches', 'id', '', 'RESTRICT', 'fk_ir_rcvi_batch');
        $this->forge->createTable('ir_receipt_items');

        // 10. return_receipts
        $this->forge->addField([
            'id'              => ['type' => 'INTEGER', 'auto_increment' => true],
            'rr_number'       => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'sales_return_id' => ['type' => 'INTEGER', 'null' => false, 'unique' => true],
            'receipt_date'    => ['type' => 'DATE', 'null' => false, 'default' => $curr],
            'warehouse_id'    => ['type' => 'INTEGER', 'null' => false],
            'notes'           => ['type' => 'TEXT', 'null' => true],
            'idempotency_key' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true, 'unique' => true],
            'posted_by'       => ['type' => 'INTEGER', 'null' => false],
            'created_at'      => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('receipt_date');
        $this->forge->addForeignKey('warehouse_id', 'warehouses', 'id', '', 'RESTRICT', 'fk_rr_wh');
        $this->forge->addForeignKey('posted_by', 'users', 'id', '', 'RESTRICT', 'fk_rr_user');
        $this->forge->createTable('return_receipts');

        // 11. return_receipt_items
        $this->forge->addField([
            'id'                   => ['type' => 'INTEGER', 'auto_increment' => true],
            'return_receipt_id'    => ['type' => 'INTEGER', 'null' => false],
            'sales_return_item_id' => ['type' => 'INTEGER', 'null' => false],
            'item_id'              => ['type' => 'INTEGER', 'null' => false],
            'location_id'          => ['type' => 'INTEGER', 'null' => false],
            'source_batch_id'      => ['type' => 'INTEGER', 'null' => true],
            'batch_id'             => ['type' => 'INTEGER', 'null' => false],
            'qty_received'         => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'expired_date'         => ['type' => 'DATE', 'null' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('return_receipt_id');
        $this->forge->addKey('source_batch_id');
        $this->forge->addKey('batch_id');
        $this->forge->addKey('sales_return_item_id');
        $this->forge->addForeignKey('return_receipt_id', 'return_receipts', 'id', '', 'RESTRICT', 'fk_rri_rr');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_rri_item');
        $this->forge->addForeignKey('location_id', 'warehouse_locations', 'id', '', 'RESTRICT', 'fk_rri_loc');
        $this->forge->addForeignKey('source_batch_id', 'batches', 'id', '', 'RESTRICT', 'fk_rri_src_batch');
        $this->forge->addForeignKey('batch_id', 'batches', 'id', '', 'RESTRICT', 'fk_rri_batch');
        $this->forge->createTable('return_receipt_items');

        // 12. do_dispatch_allocations
        $this->forge->addField([
            'id'                     => ['type' => 'INTEGER', 'auto_increment' => true],
            'delivery_order_id'      => ['type' => 'INTEGER', 'null' => false],
            'delivery_order_item_id' => ['type' => 'INTEGER', 'null' => false],
            'item_id'                => ['type' => 'INTEGER', 'null' => false],
            'warehouse_id'           => ['type' => 'INTEGER', 'null' => false],
            'location_id'            => ['type' => 'INTEGER', 'null' => false],
            'batch_id'               => ['type' => 'INTEGER', 'null' => false],
            'sales_order_id'         => ['type' => 'INTEGER', 'null' => true],
            'qty_picked'             => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'dispatched_by'          => ['type' => 'INTEGER', 'null' => false],
            'dispatched_at'          => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['delivery_order_item_id', 'location_id', 'batch_id'], 'uq_do_alloc_item_loc_batch');
        $this->forge->addKey('delivery_order_id');
        $this->forge->addKey('batch_id');
        $this->forge->addKey('sales_order_id');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_do_alloc_item');
        $this->forge->addForeignKey('warehouse_id', 'warehouses', 'id', '', 'RESTRICT', 'fk_do_alloc_wh');
        $this->forge->addForeignKey('location_id', 'warehouse_locations', 'id', '', 'RESTRICT', 'fk_do_alloc_loc');
        $this->forge->addForeignKey('batch_id', 'batches', 'id', '', 'RESTRICT', 'fk_do_alloc_batch');
        $this->forge->addForeignKey('dispatched_by', 'users', 'id', '', 'RESTRICT', 'fk_do_alloc_user');
        $this->forge->createTable('do_dispatch_allocations');

        // 13. stock_balances (uq_stock_bal_key added in Migration 06 with UNIQUE NULLS NOT DISTINCT)
        $this->forge->addField([
            'id'             => ['type' => 'BIGINT', 'auto_increment' => true],
            'item_id'        => ['type' => 'INTEGER', 'null' => false],
            'warehouse_id'   => ['type' => 'INTEGER', 'null' => false],
            'location_id'    => ['type' => 'INTEGER', 'null' => false],
            'batch_id'       => ['type' => 'INTEGER', 'null' => false],
            'sales_order_id' => ['type' => 'INTEGER', 'null' => true],
            'qty_on_hand'    => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'updated_at'     => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['warehouse_id', 'item_id'], false, false, 'idx_stock_bal_wh_item');
        $this->forge->addKey('batch_id');
        $this->forge->addKey('sales_order_id');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_bal_item');
        $this->forge->addForeignKey('warehouse_id', 'warehouses', 'id', '', 'RESTRICT', 'fk_bal_wh');
        $this->forge->addForeignKey('location_id', 'warehouse_locations', 'id', '', 'RESTRICT', 'fk_bal_loc');
        $this->forge->addForeignKey('batch_id', 'batches', 'id', '', 'RESTRICT', 'fk_bal_batch');
        $this->forge->createTable('stock_balances');

        // 14. stock_ledger
        $this->forge->addField([
            'id'               => ['type' => 'BIGINT', 'auto_increment' => true],
            'movement_type'    => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
            'item_id'          => ['type' => 'INTEGER', 'null' => false],
            'warehouse_id'     => ['type' => 'INTEGER', 'null' => false],
            'location_id'      => ['type' => 'INTEGER', 'null' => false],
            'batch_id'         => ['type' => 'INTEGER', 'null' => false],
            'sales_order_id'   => ['type' => 'INTEGER', 'null' => true],
            'qty_change'       => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'reference_type'   => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false],
            'reference_id'     => ['type' => 'INTEGER', 'null' => false],
            'reference_number' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false],
            'notes'            => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_by'       => ['type' => 'INTEGER', 'null' => false],
            'created_at'       => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['item_id', 'warehouse_id', 'location_id', 'batch_id', 'sales_order_id'], false, false, 'idx_ledger_balance_key');
        $this->forge->addKey(['item_id', 'created_at'], false, false, 'idx_ledger_kartu_stok');
        $this->forge->addKey(['reference_type', 'reference_id'], false, false, 'idx_ledger_ref');
        $this->forge->addKey('batch_id');
        $this->forge->addKey('sales_order_id');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_ledger_item');
        $this->forge->addForeignKey('warehouse_id', 'warehouses', 'id', '', 'RESTRICT', 'fk_ledger_wh');
        $this->forge->addForeignKey('location_id', 'warehouse_locations', 'id', '', 'RESTRICT', 'fk_ledger_loc');
        $this->forge->addForeignKey('batch_id', 'batches', 'id', '', 'RESTRICT', 'fk_ledger_batch');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_ledger_user');
        $this->forge->createTable('stock_ledger');
    }

    public function down()
    {
        $this->forge->dropTable('stock_ledger', true, true);
        $this->forge->dropTable('stock_balances', true, true);
        $this->forge->dropTable('do_dispatch_allocations', true, true);
        $this->forge->dropTable('return_receipt_items', true, true);
        $this->forge->dropTable('return_receipts', true, true);
        $this->forge->dropTable('ir_receipt_items', true, true);
        $this->forge->dropTable('ir_receipts', true, true);
        $this->forge->dropTable('spbb_items', true, true);
        $this->forge->dropTable('spbb_documents', true, true);
        $this->forge->dropTable('rm_receiving_items', true, true);
        $this->forge->dropTable('rm_receivings', true, true);
        $this->forge->dropTable('batches', true, true);
        $this->forge->dropTable('warehouse_locations', true, true);
        $this->forge->dropTable('warehouses', true, true);
    }
}
