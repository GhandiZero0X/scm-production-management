<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateD1SalesTables extends Migration
{
    public function up()
    {
        $now  = new RawSql('NOW()');
        $curr = new RawSql('CURRENT_DATE');

        // 1. item_selling_prices
        $this->forge->addField([
            'id'                  => ['type' => 'INTEGER', 'auto_increment' => true],
            'item_id'             => ['type' => 'INTEGER', 'null' => false],
            'standard_margin_pct' => ['type' => 'NUMERIC', 'constraint' => '5,2', 'null' => false],
            'effective_date'      => ['type' => 'DATE', 'null' => false, 'default' => $curr],
            'is_active'           => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_by'          => ['type' => 'INTEGER', 'null' => false],
            'created_at'          => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'          => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('item_id');
        $this->forge->addKey(['item_id', 'is_active']);
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_sell_price_item');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_sell_price_user');
        $this->forge->createTable('item_selling_prices');

        // 2. discount_schemes
        $this->forge->addField([
            'id'                 => ['type' => 'INTEGER', 'auto_increment' => true],
            'name'               => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => false],
            'item_id'            => ['type' => 'INTEGER', 'null' => true],
            'method'             => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'min_margin_pct'     => ['type' => 'NUMERIC', 'constraint' => '5,2', 'null' => false],
            'tiers'              => ['type' => 'JSONB', 'null' => false],
            'is_active'          => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_at'         => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'         => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('item_id');
        $this->forge->addKey('is_active');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_disc_scheme_item');
        $this->forge->createTable('discount_schemes');

        // 3. reject_price_schemes
        $this->forge->addField([
            'id'           => ['type' => 'INTEGER', 'auto_increment' => true],
            'item_id'      => ['type' => 'INTEGER', 'null' => false],
            'reject_price' => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false],
            'is_active'    => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_at'   => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'   => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('item_id');
        $this->forge->addKey('is_active');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_rej_scheme_item');
        $this->forge->createTable('reject_price_schemes');

        // 4. sales_orders
        $this->forge->addField([
            'id'                    => ['type' => 'INTEGER', 'auto_increment' => true],
            'so_number'             => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'so_type'               => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => false],
            'customer_id'           => ['type' => 'INTEGER', 'null' => false],
            'so_date'               => ['type' => 'DATE', 'null' => false, 'default' => $curr],
            'status'                => ['type' => 'VARCHAR', 'constraint' => 25, 'null' => false, 'default' => 'Draft'],
            'hpp_zone'              => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => true],
            'gross_amount'          => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'total_discount_amount' => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'net_amount'            => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'revision_notes'        => ['type' => 'TEXT', 'null' => true],
            'approval_level'            => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => true],
            'approval_reasons'          => ['type' => 'JSONB', 'null' => true],
            'non_profit_reason'         => ['type' => 'VARCHAR', 'constraint' => 25, 'null' => true],
            'non_profit_notes'          => ['type' => 'TEXT', 'null' => true],
            'credit_limit_snapshot'     => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => true],
            'credit_exposure_snapshot'  => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => true],
            'arrears_amount_snapshot'   => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'required_guarantee_amount' => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'settlement_option'         => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true],
            'guarantee_type'            => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'guarantee_value'           => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => true],
            'guarantee_doc_number'      => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'guarantee_due_date'        => ['type' => 'DATE', 'null' => true],
            'guarantee_status'          => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => true],
            'guarantee_notes'           => ['type' => 'TEXT', 'null' => true],
            'pdf_path'                  => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'pdf_sha256'                => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'pdf_issued_at'             => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'pdf_issued_by'             => ['type' => 'INTEGER', 'null' => true],
            'pdf_data_fingerprint'      => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'created_by'            => ['type' => 'INTEGER', 'null' => false],
            'approved_by'           => ['type' => 'INTEGER', 'null' => true],
            'approved_at'           => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'created_at'            => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'            => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('so_date');
        $this->forge->addKey('so_type');
        $this->forge->addKey('status');
        $this->forge->addKey('customer_id');
        $this->forge->addKey('pdf_sha256');
        $this->forge->addForeignKey('customer_id', 'customers', 'id', '', 'RESTRICT', 'fk_so_customer');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_so_created_by');
        $this->forge->addForeignKey('approved_by', 'users', 'id', '', 'RESTRICT', 'fk_so_approved_by');
        $this->forge->addForeignKey('pdf_issued_by', 'users', 'id', '', 'RESTRICT', 'fk_so_pdf_issued_by');
        $this->forge->createTable('sales_orders');

        // 5. sales_order_items
        $this->forge->addField([
            'id'                           => ['type' => 'INTEGER', 'auto_increment' => true],
            'sales_order_id'               => ['type' => 'INTEGER', 'null' => false],
            'item_id'                      => ['type' => 'INTEGER', 'null' => false],
            'unit_id'                      => ['type' => 'INTEGER', 'null' => false],
            'conversion_factor_snapshot'   => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 1],
            'qty_ordered'                  => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'qty_ordered_base'             => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'qty_delivered'                => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_delivered_base'           => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'base_unit_price'              => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false],
            'standard_margin_pct_snapshot' => ['type' => 'NUMERIC', 'constraint' => '5,2', 'null' => true],
            'tiered_discount_amount'       => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'net_unit_price'               => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false],
            'subtotal_net'                 => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false],
            'estimated_hpp_unit_snapshot'  => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => true],
            'floor_price_snapshot'         => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => true],
            'hpp_zone'                     => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => true],
            'selling_price_id'             => ['type' => 'INTEGER', 'null' => true],
            'discount_scheme_id'           => ['type' => 'INTEGER', 'null' => true],
            'reject_price_scheme_id'       => ['type' => 'INTEGER', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['sales_order_id', 'item_id', 'unit_id'], 'uq_so_items_so_item_unit');
        $this->forge->addKey('item_id');
        $this->forge->addKey('unit_id');
        $this->forge->addForeignKey('sales_order_id', 'sales_orders', 'id', '', 'RESTRICT', 'fk_soi_so');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_soi_item');
        $this->forge->addForeignKey('unit_id', 'units', 'id', '', 'RESTRICT', 'fk_soi_unit');
        $this->forge->addForeignKey('selling_price_id', 'item_selling_prices', 'id', '', 'RESTRICT', 'fk_soi_sell_price');
        $this->forge->addForeignKey('discount_scheme_id', 'discount_schemes', 'id', '', 'RESTRICT', 'fk_soi_disc_scheme');
        $this->forge->addForeignKey('reject_price_scheme_id', 'reject_price_schemes', 'id', '', 'RESTRICT', 'fk_soi_rej_scheme');
        $this->forge->createTable('sales_order_items');

        // 6. sales_returns
        $this->forge->addField([
            'id'                      => ['type' => 'INTEGER', 'auto_increment' => true],
            'return_number'           => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'delivery_order_id'       => ['type' => 'INTEGER', 'null' => false],
            'sales_order_id'          => ['type' => 'INTEGER', 'null' => false],
            'status'                  => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'default' => 'Pending QC'],
            'do_received_at_snapshot' => ['type' => 'TIMESTAMPTZ', 'null' => false],
            'submitted_at'            => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'claim_notes'             => ['type' => 'TEXT', 'null' => true],
            'exception_notes'         => ['type' => 'TEXT', 'null' => true],
            'ir_evidence_id'          => ['type' => 'INTEGER', 'null' => true],
            'qc_verification_notes'   => ['type' => 'TEXT', 'null' => true],
            'qc_verified_by'          => ['type' => 'INTEGER', 'null' => true],
            'qc_verified_at'          => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'approved_by'             => ['type' => 'INTEGER', 'null' => true],
            'approved_at'             => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'pdf_path'                => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'pdf_sha256'              => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'pdf_issued_at'           => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'pdf_issued_by'           => ['type' => 'INTEGER', 'null' => true],
            'pdf_data_fingerprint'    => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'created_by'              => ['type' => 'INTEGER', 'null' => false],
            'created_at'              => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'              => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('delivery_order_id');
        $this->forge->addKey('sales_order_id');
        $this->forge->addKey('status');
        $this->forge->addKey('ir_evidence_id');
        $this->forge->addKey('pdf_sha256');
        $this->forge->addForeignKey('sales_order_id', 'sales_orders', 'id', '', 'RESTRICT', 'fk_ret_so');
        $this->forge->addForeignKey('qc_verified_by', 'users', 'id', '', 'RESTRICT', 'fk_ret_qc_by');
        $this->forge->addForeignKey('approved_by', 'users', 'id', '', 'RESTRICT', 'fk_ret_approved_by');
        $this->forge->addForeignKey('pdf_issued_by', 'users', 'id', '', 'RESTRICT', 'fk_sr_pdf_issued_by');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT', 'fk_ret_created_by');
        $this->forge->createTable('sales_returns');

        // 7. sales_return_items
        $this->forge->addField([
            'id'                         => ['type' => 'INTEGER', 'auto_increment' => true],
            'sales_return_id'            => ['type' => 'INTEGER', 'null' => false],
            'delivery_order_item_id'     => ['type' => 'INTEGER', 'null' => false],
            'sales_order_item_id'        => ['type' => 'INTEGER', 'null' => false],
            'item_id'                    => ['type' => 'INTEGER', 'null' => false],
            'unit_id'                    => ['type' => 'INTEGER', 'null' => false],
            'conversion_factor_snapshot' => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 1],
            'qty_return'                 => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'qty_return_base'            => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'exceeds_qty_limit'          => ['type' => 'BOOLEAN', 'null' => false, 'default' => false],
            'below_min_order_qty'        => ['type' => 'BOOLEAN', 'null' => false, 'default' => false],
            'qty_received_defect'        => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_received_defect_base'   => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_replaced'               => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
            'qty_replaced_base'          => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['sales_return_id', 'sales_order_item_id'], 'uq_ret_items_ret_soi');
        $this->forge->addKey('delivery_order_item_id');
        $this->forge->addKey('unit_id');
        $this->forge->addForeignKey('sales_return_id', 'sales_returns', 'id', '', 'RESTRICT', 'fk_reti_ret');
        $this->forge->addForeignKey('sales_order_item_id', 'sales_order_items', 'id', '', 'RESTRICT', 'fk_reti_soi');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_reti_item');
        $this->forge->addForeignKey('unit_id', 'units', 'id', '', 'RESTRICT', 'fk_reti_unit');
        $this->forge->createTable('sales_return_items');

        // 8. payment_confirmations (Pelunasan DO & DP Sales Order — dikonfirmasi Sales Staff)
        // Catatan: tidak menambah FK delivery_order_id di sini karena tabel delivery_orders dibuat di migrasi 000005.
        $this->forge->addField([
            'id'                  => ['type' => 'INTEGER', 'auto_increment' => true],
            'customer_id'         => ['type' => 'INTEGER', 'null' => false],
            'sales_order_id'      => ['type' => 'INTEGER', 'null' => true],
            'delivery_order_id'   => ['type' => 'INTEGER', 'null' => true],
            'payment_type'        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'payment_method'      => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'amount'              => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false],
            'payment_date'        => ['type' => 'DATE', 'null' => false],
            'payment_reference'   => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => false, 'unique' => true],
            'proof_path'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'proof_original_name' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'proof_mime_type'     => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'proof_size_bytes'    => ['type' => 'INTEGER', 'null' => true],
            'status'              => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'CONFIRMED'],
            'notes'               => ['type' => 'TEXT', 'null' => true],
            'confirmed_by'        => ['type' => 'INTEGER', 'null' => false],
            'confirmed_at'        => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'refunded_by'         => ['type' => 'INTEGER', 'null' => true],
            'refunded_at'         => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'refund_notes'        => ['type' => 'TEXT', 'null' => true],
            'created_at'          => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'          => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('customer_id');
        $this->forge->addKey('sales_order_id');
        $this->forge->addKey('delivery_order_id');
        $this->forge->addKey(['payment_type', 'status']);
        $this->forge->addForeignKey('customer_id', 'customers', 'id', '', 'RESTRICT', 'fk_payconf_customer');
        $this->forge->addForeignKey('sales_order_id', 'sales_orders', 'id', '', 'RESTRICT', 'fk_payconf_so');
        $this->forge->addForeignKey('confirmed_by', 'users', 'id', '', 'RESTRICT', 'fk_payconf_confirmed_by');
        $this->forge->addForeignKey('refunded_by', 'users', 'id', '', 'RESTRICT', 'fk_payconf_refunded_by');
        $this->forge->createTable('payment_confirmations');
    }

    public function down()
    {
        $this->forge->dropTable('payment_confirmations', true, true);
        $this->forge->dropTable('sales_return_items', true, true);
        $this->forge->dropTable('sales_returns', true, true);
        $this->forge->dropTable('sales_order_items', true, true);
        $this->forge->dropTable('sales_orders', true, true);
        $this->forge->dropTable('reject_price_schemes', true, true);
        $this->forge->dropTable('discount_schemes', true, true);
        $this->forge->dropTable('item_selling_prices', true, true);
    }
}
