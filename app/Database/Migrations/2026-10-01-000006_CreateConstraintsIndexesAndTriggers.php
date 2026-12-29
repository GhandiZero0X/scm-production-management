<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateConstraintsIndexesAndTriggers extends Migration
{
    /**
     * @var array<int, array{0: string, 1: string, 2: string}>
     */
    private array $checks = [
        // Core System & Shared Master
        ['permissions', 'chk_perm_domain', "domain_code IN ('SYS','D1','D2','D3','D4')"],
        ['users', 'chk_users_failed_login', 'failed_login_count >= 0'],
        ['users', 'chk_users_mfa_after_first_login', 'mfa_enabled = false OR (first_login_completed_at IS NOT NULL AND (pin_hash IS NOT NULL OR (totp_secret_encrypted IS NOT NULL AND totp_enabled_at IS NOT NULL)))'],
        ['users', 'chk_users_totp_secret_req', 'totp_enabled_at IS NULL OR totp_secret_encrypted IS NOT NULL'],
        ['users', 'chk_users_totp_timestep_nonneg', 'totp_last_used_timestep IS NULL OR totp_last_used_timestep >= 0'],
        ['email_otp_codes', 'chk_email_otp_expiry', 'expires_at > created_at'],
        ['document_sequences', 'chk_doc_seq_nonneg', 'last_number >= 0'],
        ['master_log_activities', 'chk_log_category', "event_category IN ('AUTH','SECURITY','MASTER','TRANSACTION','API','EXPORT')"],
        ['master_log_activities', 'chk_log_domain', "domain_code IN ('SYS','D1','D2','D3','D4')"],
        ['master_log_activities', 'chk_log_status', "status IN ('SUCCESS','FAILED')"],
        ['master_log_activities', 'chk_log_source', "source IN ('app','api','seeder','system')"],
        ['master_log_activities', 'chk_log_user_role', 'user_id IS NULL OR role_code IS NOT NULL'],
        ['master_log_activities', 'chk_log_actor_required', "(event_category IN ('AUTH','SECURITY','API') AND status = 'FAILED') OR source IN ('seeder','system') OR user_id IS NOT NULL"],
        ['items', 'chk_items_type', "item_type IN ('FG','RM','JASA','QC_CONSUMABLE')"],
        ['items', 'chk_items_shelf_life', 'shelf_life_months IS NULL OR shelf_life_months > 0'],
        ['items', 'chk_items_shelf_life_fg_only', "item_type = 'FG' OR shelf_life_months IS NULL"],
        ['item_unit_conversions', 'chk_item_unit_conv_pos', 'conversion_factor > 0'],
        ['customers', 'chk_cust_credit_limit', 'credit_limit >= 0'],
        ['customers', 'chk_cust_payment_term', 'payment_term_days >= 0'],
        ['customers', 'chk_cust_temp_credit_limit', 'temp_credit_limit IS NULL OR temp_credit_limit > 0'],
        ['customers', 'chk_cust_temp_limit_dates', 'temp_limit_start IS NULL OR temp_limit_end IS NULL OR temp_limit_end >= temp_limit_start'],
        // D1 Sales & Procurement
        ['item_selling_prices', 'chk_sell_margin_pos', 'standard_margin_pct > 0'],
        ['discount_schemes', 'chk_disc_method', "method IN ('PROGRESIF','ALL_UNIT')"],
        ['discount_schemes', 'chk_disc_margin', 'min_margin_pct >= 0'],
        ['discount_schemes', 'chk_disc_tiers_array', "jsonb_typeof(tiers) = 'array' AND jsonb_array_length(tiers) > 0"],
        ['reject_price_schemes', 'chk_reject_price_pos', 'reject_price > 0'],
        ['sales_orders', 'chk_so_type', "so_type IN ('REGULER','REJECT')"],
        ['sales_orders', 'chk_so_status', "status IN ('Draft','Submitted','Pending Approval','Approved','Partially Delivered','Fully Delivered')"],
        ['sales_orders', 'chk_so_hpp_zone', "hpp_zone IS NULL OR hpp_zone IN ('AMAN','PERINGATAN','BAHAYA')"],
        ['sales_orders', 'chk_so_amounts', 'gross_amount >= 0 AND total_discount_amount >= 0 AND net_amount >= 0'],
        ['sales_orders', 'chk_so_approval_level', "approval_level IS NULL OR approval_level IN ('AUTO','MANAGER_SO','DIREKSI')"],
        ['sales_orders', 'chk_so_approval_reasons', "approval_reasons IS NULL OR jsonb_typeof(approval_reasons) = 'array'"],
        ['sales_orders', 'chk_so_non_profit_reason', "non_profit_reason IS NULL OR non_profit_reason IN ('SAMPEL','PROMO','MENDEKATI_KEDALUWARSA','CUSTOMER_STRATEGIS','LAINNYA')"],
        ['sales_orders', 'chk_so_non_profit_required', "hpp_zone IS DISTINCT FROM 'BAHAYA' OR status = 'Draft' OR non_profit_reason IS NOT NULL"],
        ['sales_orders', 'chk_so_credit_amounts', 'arrears_amount_snapshot >= 0 AND required_guarantee_amount >= 0'],
        ['sales_orders', 'chk_so_settlement', "settlement_option IS NULL OR settlement_option IN ('LUNAS_DULU','JAMINAN')"],
        ['sales_orders', 'chk_so_guarantee_type', "guarantee_type IS NULL OR guarantee_type IN ('DP')"],
        ['sales_orders', 'chk_so_guarantee_status', "guarantee_status IS NULL OR guarantee_status IN ('AKTIF','DICAIRKAN','DIKEMBALIKAN')"],
        ['sales_orders', 'chk_so_guarantee_required', "settlement_option IS DISTINCT FROM 'JAMINAN' OR (guarantee_type IS NOT NULL AND guarantee_value > 0 AND guarantee_status IS NOT NULL)"],
        ['sales_order_items', 'chk_soi_conv_pos', 'conversion_factor_snapshot > 0'],
        ['sales_order_items', 'chk_soi_qty_ord', 'qty_ordered > 0 AND qty_ordered_base > 0'],
        ['sales_order_items', 'chk_soi_qty_del', 'qty_delivered >= 0 AND qty_delivered <= qty_ordered'],
        ['sales_order_items', 'chk_soi_qty_del_base', 'qty_delivered_base >= 0 AND qty_delivered_base <= qty_ordered_base'],
        ['sales_order_items', 'chk_soi_prices', 'base_unit_price > 0 AND net_unit_price > 0'],
        ['sales_order_items', 'chk_soi_std_margin', 'standard_margin_pct_snapshot IS NULL OR standard_margin_pct_snapshot > 0'],
        ['sales_order_items', 'chk_soi_zone', "hpp_zone IS NULL OR hpp_zone IN ('AMAN','PERINGATAN','BAHAYA')"],
        ['sales_returns', 'chk_ret_status', "status IN ('Pending QC','Cancelled','Verified Defect','Approved','Replacement In Progress','Completed')"],
        ['sales_return_items', 'chk_reti_conv_pos', 'conversion_factor_snapshot > 0'],
        ['sales_return_items', 'chk_reti_qty', 'qty_return > 0 AND qty_return_base > 0'],
        ['sales_return_items', 'chk_reti_rcvd', 'qty_received_defect >= 0 AND qty_received_defect <= qty_return'],
        ['sales_return_items', 'chk_reti_rcvd_base', 'qty_received_defect_base >= 0 AND qty_received_defect_base <= qty_return_base'],
        ['sales_return_items', 'chk_reti_repl', 'qty_replaced >= 0 AND qty_replaced <= qty_received_defect'],
        ['sales_return_items', 'chk_reti_repl_base', 'qty_replaced_base >= 0 AND qty_replaced_base <= qty_received_defect_base'],
        ['payment_confirmations', 'chk_payconf_type', "payment_type IN ('PELUNASAN_DO','DP')"],
        ['payment_confirmations', 'chk_payconf_method', "payment_method IN ('TRANSFER','TUNAI','GIRO','LAINNYA')"],
        ['payment_confirmations', 'chk_payconf_amount_pos', 'amount > 0'],
        ['payment_confirmations', 'chk_payconf_status', "status IN ('CONFIRMED','REFUNDED')"],
        ['payment_confirmations', 'chk_payconf_target', "(payment_type = 'DP' AND sales_order_id IS NOT NULL) OR (payment_type = 'PELUNASAN_DO' AND delivery_order_id IS NOT NULL)"],
        ['payment_confirmations', 'chk_payconf_transfer_proof', "payment_method <> 'TRANSFER' OR proof_path IS NOT NULL"],

        // D2 Warehouse & Inventory
        ['batches', 'chk_batch_source', "source_type IN ('RECEIVING_RM','IR_RECEIPT','RETURN_RECEIPT')"],
        ['batches', 'chk_batch_reject_disp', "reject_disposition IN ('NONE','SIAP_JUAL_REJECT')"],
        ['batches', 'chk_batches_kind', "batch_kind IN ('STANDARD','GOOD','REJECT')"],
        ['rm_receivings', 'chk_rcv_supplier_type', "supplier_type IN ('PERUSAHAAN','UMKM')"],
        ['rm_receivings', 'chk_rcv_supplier_doc_req', "supplier_type <> 'PERUSAHAAN' OR (supplier_doc_ref IS NOT NULL AND btrim(supplier_doc_ref) <> '')"],
        ['rm_receivings', 'chk_rcv_umkm_no_doc', "supplier_type <> 'UMKM' OR supplier_doc_ref IS NULL"],
        ['rm_receiving_items', 'chk_rcv_item_qty', 'qty_received > 0'],
        ['spbb_documents', 'chk_spbb_type', "spbb_type IN ('AWAL','LANJUTAN')"],
        ['spbb_documents', 'chk_spbb_status', "status IN ('Requested','Posted')"],
        ['spbb_documents', 'chk_spbb_parent', "spbb_type <> 'LANJUTAN' OR parent_spbb_id IS NOT NULL"],
        ['spbb_documents', 'chk_spbb_lanjutan_notes', "spbb_type <> 'LANJUTAN' OR (request_notes IS NOT NULL AND btrim(request_notes) <> '')"],
        ['spbb_items', 'chk_spbb_item_req', 'qty_requested > 0'],
        ['spbb_items', 'chk_spbb_item_iss', 'qty_issued >= 0'],
        ['ir_receipt_items', 'chk_ir_rcv_cat', "qc_category IN ('ACCEPTED','REJECTED')"],
        ['ir_receipt_items', 'chk_ir_rcv_so_lock', "qc_category <> 'REJECTED' OR sales_order_id IS NULL"],
        ['ir_receipt_items', 'chk_ir_rcv_qty', 'qty_received > 0'],
        ['return_receipt_items', 'chk_rr_item_qty', 'qty_received > 0'],
        ['do_dispatch_allocations', 'chk_do_alloc_qty', 'qty_picked > 0'],
        ['stock_balances', 'chk_stock_bal_nonneg', 'qty_on_hand >= 0'],
        ['stock_ledger', 'chk_ledger_type', "movement_type IN ('IN','OUT')"],
        ['stock_ledger', 'chk_ledger_nonzero', 'qty_change <> 0'],
        ['stock_ledger', 'chk_ledger_in_pos', "movement_type <> 'IN' OR qty_change > 0"],
        ['stock_ledger', 'chk_ledger_out_neg', "movement_type <> 'OUT' OR qty_change < 0"],

        // D3 Production
        ['item_standard_costs', 'chk_item_std_cost_nonneg', 'standard_cost >= 0'],
        ['bom_levels', 'chk_bom_level_no', 'level_no IN (1, 2, 3)'],
        ['bom_levels', 'chk_bom_overhead_nonneg', 'overhead_utility_rate >= 0'],
        ['bom_items', 'chk_bom_item_qty', 'qty_per_unit > 0'],
        ['bom_items', 'chk_bom_item_usage_basis', "usage_basis IN ('PER_UNIT','PER_INSPECTION','PER_BATCH')"],
        ['bom_items', 'chk_bom_item_reserve_nonneg', 'reserve_pct >= 0 AND qty_reserve_per_unit >= 0'],
        ['production_orders', 'chk_pro_batch_number', "batch_number IS NULL OR BTRIM(batch_number) <> ''"],
        ['production_orders', 'chk_pro_type', "pro_type IN ('TUNGGAL','KONSOLIDASI','TAMBAHAN_RETUR')"],
        ['production_orders', 'chk_pro_status', "status IN ('Draft','In Progress','Completed')"],
        ['production_orders', 'chk_pro_qty', 'qty_target > 0'],
        ['production_orders', 'chk_pro_leftover_nonneg', 'total_hpp_leftover_deduction >= 0'],
        ['production_orders', 'chk_pro_hpp', 'total_hpp >= 0 AND hpp_per_unit >= 0'],
        ['production_orders', 'chk_pro_hpp_components_nonneg', 'total_hpp_material >= 0 AND total_hpp_overhead >= 0 AND total_hpp_spbb_lanjutan >= 0'],
        ['pro_so_allocations', 'chk_pro_alloc_prio', 'priority_order >= 1'],
        ['pro_so_allocations', 'chk_pro_alloc_qty', 'qty_allocated > 0'],
        ['pro_so_allocations', 'chk_pro_alloc_fulf', 'qty_fulfilled >= 0 AND qty_fulfilled <= qty_allocated'],
        ['work_orders', 'chk_wo_type', "wo_type IN ('L1','L2','L3')"],
        ['work_orders', 'chk_wo_status', "status IN ('Draft','Pending Material','Released','In Progress','Rework','Completed')"],
        ['work_orders', 'chk_wo_qc_status', "qc_status IN ('PENDING','LULUS','TIDAK_LULUS')"],
        ['work_orders', 'chk_wo_qty', 'qty_target > 0 AND qty_output >= 0'],
        ['work_orders', 'chk_wo_time', 'completed_at IS NULL OR started_at IS NULL OR completed_at >= started_at'],
        ['work_orders', 'chk_wo_hpp_nonneg', 'overhead_rate_snapshot >= 0 AND hpp_material_snapshot >= 0 AND hpp_overhead_snapshot >= 0 AND hpp_level_total >= 0'],
        ['wo_bom_snapshots', 'chk_wo_snap_type', "item_type_snapshot IN ('RM','JASA','QC_CONSUMABLE')"],
        ['wo_bom_snapshots', 'chk_wo_snap_qty_nonneg', 'qty_per_unit_snapshot >= 0 AND qty_required >= 0'],
        ['wo_bom_snapshots', 'chk_wo_snap_qty_pos_non_jasa', "item_type_snapshot = 'JASA' OR (qty_per_unit_snapshot > 0 AND qty_required > 0)"],
        ['wo_bom_snapshots', 'chk_wo_snap_wh_prod', 'qty_from_wh_prod >= 0 AND qty_from_wh_prod <= qty_required'],
        ['wo_bom_snapshots', 'chk_wo_snap_reserve_used', 'qty_reserve_used >= 0 AND qty_reserve_used <= qty_reserve'],
        ['wo_bom_snapshots', 'chk_wo_snap_usage', 'qty_leftover >= 0 AND qty_consumed >= 0'],
        ['wo_bom_snapshots', 'chk_wo_snap_usage_basis', "usage_basis_snapshot IN ('PER_UNIT','PER_INSPECTION','PER_BATCH')"],
        ['wo_bom_snapshots', 'chk_wo_snap_additional_nonneg', 'qty_additional >= 0'],
        ['wo_bom_snapshots', 'chk_wo_snap_jasa_no_wh', "item_type_snapshot <> 'JASA' OR (qty_from_wh_prod = 0 AND qty_leftover = 0)"],
        ['wo_bom_snapshots', 'chk_wo_snap_meter_jasa_only', "item_type_snapshot = 'JASA' OR (meter_start IS NULL AND meter_end IS NULL)"],
        ['wo_bom_snapshots', 'chk_wo_snap_meter_nonneg', '(meter_start IS NULL OR meter_start >= 0) AND (meter_end IS NULL OR meter_end >= 0)'],
        ['wo_bom_snapshots', 'chk_wo_snap_meter_range', 'meter_start IS NULL OR meter_end IS NULL OR meter_end >= meter_start'],
        ['wo_bom_snapshots', 'chk_wo_snap_cost', 'standard_cost_snapshot >= 0 AND subtotal_cost >= 0'],
        ['pro_results', 'chk_pro_res_status', "status IN ('Pending QC','Inspected')"],
        ['pro_results', 'chk_pro_res_qty', 'qty_produced > 0'],
        ['pro_results', 'chk_pro_result_disposition_nonneg', 'qty_good >= 0 AND qty_reject >= 0 AND qty_rework >= 0'],
        ['pro_results', 'chk_pro_res_hpp_nonneg', 'total_hpp_snapshot >= 0 AND hpp_per_unit_snapshot >= 0'],
        ['pro_results', 'chk_pro_res_shelf_life', 'shelf_life_months_snapshot > 0'],

        // D4 Quality & Logistics
        ['qc_parameters', 'chk_qcp_stage', "inspection_stage IN ('WO_L1','WO_L2','WO_L3','FINAL_IR')"],
        ['qc_parameters', 'chk_qcp_dtype', "data_type IN ('BOOLEAN_STATUS','NUMERIC_MIN','NUMERIC_MAX','NUMERIC_RANGE')"],
        ['qc_parameters', 'chk_qcp_min_req', "data_type <> 'NUMERIC_MIN' OR min_value IS NOT NULL"],
        ['qc_parameters', 'chk_qcp_max_req', "data_type <> 'NUMERIC_MAX' OR max_value IS NOT NULL"],
        ['qc_parameters', 'chk_qcp_range_req', "data_type <> 'NUMERIC_RANGE' OR (min_value IS NOT NULL AND max_value IS NOT NULL AND max_value >= min_value)"],
        ['wo_qc_inspections', 'chk_wo_qci_type', "wo_type IN ('L1','L2','L3')"],
        ['wo_qc_inspections', 'chk_wo_qci_seq', 'check_sequence >= 1'],
        ['wo_qc_inspections', 'chk_wo_qci_res', "result_status IN ('LULUS','TIDAK_LULUS')"],
        ['wo_qc_inspections', 'chk_wo_qci_fail_notes', "result_status <> 'TIDAK_LULUS' OR notes IS NOT NULL"],
        ['wo_qc_consumable_usages', 'chk_wo_qc_usage_basis', "usage_basis_snapshot IN ('PER_INSPECTION','PER_BATCH')"],
        ['wo_qc_consumable_usages', 'chk_wo_qc_usage_qty', 'qty_standard > 0 AND qty_used >= 0'],
        ['wo_qc_consumable_usages', 'chk_wo_qc_usage_cost', 'standard_cost_snapshot >= 0 AND subtotal_cost >= 0'],
        ['wo_qc_inspections', 'chk_qci_sample_weight', '(sample_weight_min_g IS NULL OR sample_weight_min_g > 0) AND (sample_weight_avg_g IS NULL OR sample_weight_avg_g > 0) AND (sample_weight_min_g IS NULL OR sample_weight_avg_g IS NULL OR sample_weight_avg_g >= sample_weight_min_g)'],
        ['inspection_reports', 'chk_ir_qty_nonneg', 'qty_accepted >= 0 AND qty_hold >= 0 AND qty_rejected >= 0'],
        ['inspection_reports', 'chk_ir_qty_balance', 'qty_accepted + qty_hold + qty_rejected = qty_inspected'],
        ['inspection_reports', 'chk_ir_hold_rem', 'qty_hold_remaining >= 0 AND qty_hold_remaining <= qty_hold'],
        ['inspection_reports', 'chk_ir_hold_notes_req', 'qty_hold = 0 OR hold_notes IS NOT NULL'],
        ['inspection_reports', 'chk_ir_status', "status IN ('Posted','Hold Pending','Closed')"],
        ['ir_hold_resolutions', 'chk_hold_res_type', "resolution_type IN ('RELEASE_ACCEPTED','CONFIRM_REJECTED')"],
        ['ir_hold_resolutions', 'chk_hold_res_qty', 'qty_resolved > 0'],
        ['reject_dispositions', 'chk_rej_disp_type', "disposition_type IN ('DIJUAL_KEMBALI')"],
        ['reject_dispositions', 'chk_rej_disp_qty', 'qty_disposed > 0'],
        ['reject_dispositions', 'chk_rej_disp_xor_src', '(inspection_report_id IS NOT NULL AND return_inspection_id IS NULL) OR (inspection_report_id IS NULL AND return_inspection_id IS NOT NULL)'],
        ['delivery_orders', 'chk_do_type', "do_type IN ('REGULER','REJECT','PENGGANTI')"],
        ['delivery_orders', 'chk_do_status', "status IN ('Siap Kirim','Kirim','Diterima')"],
        ['delivery_orders', 'chk_do_replacement', "do_type <> 'PENGGANTI' OR (sales_return_id IS NOT NULL AND is_billable = false)"],
        ['delivery_orders', 'chk_do_received', "status <> 'Diterima' OR (received_at IS NOT NULL AND received_confirmed_by IS NOT NULL)"],
        ['delivery_orders', 'chk_do_payment_status', "payment_status IS NULL OR payment_status IN ('BELUM','LUNAS')"],
        ['delivery_orders', 'chk_do_payment_billable', 'is_billable = true OR payment_status IS NULL'],
        ['delivery_orders', 'chk_do_paid', "payment_status IS DISTINCT FROM 'LUNAS' OR (paid_at IS NOT NULL AND paid_confirmed_by IS NOT NULL AND payment_reference IS NOT NULL)"],
        ['delivery_order_items', 'chk_doi_conv_pos', 'conversion_factor_snapshot > 0'],
        ['delivery_order_items', 'chk_doi_qty', 'qty_delivered > 0 AND qty_delivered_base > 0'],
    ];

    public function up()
    {
        // 1. Functional Unique Indexes: lower(code)
        $this->db->query('CREATE UNIQUE INDEX uq_units_code_lower ON units (lower(code))');
        $this->db->query('CREATE UNIQUE INDEX uq_items_code_lower ON items (lower(code))');
        $this->db->query('CREATE UNIQUE INDEX uq_customers_code_lower ON customers (lower(code))');
        $this->db->query('CREATE UNIQUE INDEX uq_qc_param_code_lower ON qc_parameters (lower(code))');

        // 2. Partial Unique Indexes
        $this->db->query('CREATE UNIQUE INDEX uq_item_selling_prices_active ON item_selling_prices (item_id) WHERE is_active = true');
        $this->db->query('CREATE UNIQUE INDEX uq_item_standard_costs_active ON item_standard_costs (item_id) WHERE is_active = true');
        $this->db->query('CREATE UNIQUE INDEX uq_bom_headers_active ON bom_headers (item_fg_id) WHERE is_active = true');
        $this->db->query("CREATE UNIQUE INDEX uq_spbb_awal_per_wo ON spbb_documents (wo_id) WHERE spbb_type = 'AWAL'");
        $this->db->query('CREATE UNIQUE INDEX uq_ir_receipts_initial_post ON ir_receipts (inspection_report_id) WHERE hold_resolution_id IS NULL');
        $this->db->query('CREATE UNIQUE INDEX uq_pro_batch_number ON production_orders (batch_number) WHERE batch_number IS NOT NULL');
        $this->db->query("CREATE UNIQUE INDEX uq_master_log_idempotency ON master_log_activities (domain_code, action, (payload->>'idempotency_key')) WHERE status = 'SUCCESS' AND payload->>'idempotency_key' IS NOT NULL AND payload->>'idempotency_key' <> ''");
        $this->db->query('ALTER TABLE batches ADD CONSTRAINT fk_batches_pro FOREIGN KEY (pro_id) REFERENCES production_orders(id) ON DELETE RESTRICT');

        // 3. PostgreSQL 18 UNIQUE NULLS NOT DISTINCT on stock_balances
        $this->db->query('ALTER TABLE stock_balances ADD CONSTRAINT uq_stock_bal_key UNIQUE NULLS NOT DISTINCT (item_id, warehouse_id, location_id, batch_id, sales_order_id)');

        // 4. CHECK Constraints
        foreach ($this->checks as [$table, $name, $expr]) {
            $this->db->query("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expr})");
        }

        // 5. Append-only Trigger Function & Triggers
        $this->db->query(<<<'SQL'
            CREATE OR REPLACE FUNCTION fn_prevent_append_only_mutation()
            RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION 'Table % is append-only; % operations are not allowed.', TG_TABLE_NAME, TG_OP;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        $this->db->query(<<<'SQL'
            CREATE OR REPLACE FUNCTION fn_validate_d3_item_type()
            RETURNS TRIGGER AS $$
            DECLARE
                v_item_type varchar;
                v_level_no smallint;
            BEGIN
                SELECT item_type INTO v_item_type FROM items WHERE id = NEW.item_id;
                IF TG_TABLE_NAME = 'bom_items' THEN
                    SELECT level_no INTO v_level_no FROM bom_levels WHERE id = NEW.bom_level_id;
                    IF v_item_type NOT IN ('RM', 'JASA', 'QC_CONSUMABLE') THEN
                        RAISE EXCEPTION 'Level 1-3 pada Master BOM hanya boleh menggunakan bahan baku, jasa utilitas, atau Perlengkapan QC.';
                    END IF;
                    IF v_item_type = 'QC_CONSUMABLE' AND NEW.usage_basis NOT IN ('PER_INSPECTION', 'PER_BATCH') THEN
                        RAISE EXCEPTION 'Perlengkapan QC pada Master BOM wajib memakai dasar per pemeriksaan atau per batch.';
                    END IF;
                    IF v_item_type IN ('RM', 'JASA') AND NEW.usage_basis <> 'PER_UNIT' THEN
                        RAISE EXCEPTION 'Bahan baku dan jasa utilitas pada Master BOM wajib memakai dasar per unit.';
                    END IF;
                END IF;
                IF TG_TABLE_NAME = 'item_standard_costs' AND v_item_type = 'FG' THEN
                    RAISE EXCEPTION 'Item FG tidak boleh memiliki harga standar D3.';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);
        $this->db->query('CREATE TRIGGER trg_bom_items_item_type BEFORE INSERT OR UPDATE OF item_id, bom_level_id, usage_basis ON bom_items FOR EACH ROW EXECUTE FUNCTION fn_validate_d3_item_type()');
        $this->db->query('CREATE TRIGGER trg_item_standard_costs_item_type BEFORE INSERT OR UPDATE OF item_id ON item_standard_costs FOR EACH ROW EXECUTE FUNCTION fn_validate_d3_item_type()');

        $this->db->query('CREATE TRIGGER trg_master_log_activities_append_only BEFORE UPDATE OR DELETE ON master_log_activities FOR EACH ROW EXECUTE FUNCTION fn_prevent_append_only_mutation()');
        $this->db->query('CREATE TRIGGER trg_stock_ledger_append_only BEFORE UPDATE OR DELETE ON stock_ledger FOR EACH ROW EXECUTE FUNCTION fn_prevent_append_only_mutation()');

        // Trigger validasi IR: jika ada parameter ir_parameter_results yang gagal, qty_accepted awal harus 0
        $this->db->query(<<<'SQL'
            CREATE OR REPLACE FUNCTION fn_validate_ir_param_accepted()
            RETURNS trigger AS $$
            DECLARE
                v_ir_id INTEGER;
                v_qty_accepted NUMERIC(15,4);
                v_has_fail BOOLEAN;
                v_has_resolution BOOLEAN;
            BEGIN
                IF TG_TABLE_NAME = 'ir_parameter_results' THEN
                    v_ir_id := NEW.inspection_report_id;
                    SELECT qty_accepted INTO v_qty_accepted FROM inspection_reports WHERE id = v_ir_id;
                    SELECT EXISTS (
                        SELECT 1 FROM ir_hold_resolutions WHERE inspection_report_id = v_ir_id
                    ) INTO v_has_resolution;
                    IF NEW.is_passed = FALSE AND COALESCE(v_qty_accepted, 0) > 0 AND NOT v_has_resolution THEN
                        RAISE EXCEPTION 'Qty Accepted awal harus 0 jika terdapat parameter QC yang tidak memenuhi standar.';
                    END IF;
                ELSIF TG_TABLE_NAME = 'inspection_reports' THEN
                    v_ir_id := NEW.id;
                    SELECT EXISTS (
                        SELECT 1 FROM ir_parameter_results WHERE inspection_report_id = v_ir_id AND is_passed = FALSE
                    ) INTO v_has_fail;
                    SELECT EXISTS (
                        SELECT 1 FROM ir_hold_resolutions WHERE inspection_report_id = v_ir_id
                    ) INTO v_has_resolution;
                    IF NEW.qty_accepted > 0 AND v_has_fail AND NOT v_has_resolution THEN
                        RAISE EXCEPTION 'Qty Accepted awal harus 0 jika terdapat parameter QC yang tidak memenuhi standar.';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);
        $this->db->query('CREATE TRIGGER trg_ir_param_res_validate_accepted AFTER INSERT OR UPDATE OF is_passed ON ir_parameter_results FOR EACH ROW EXECUTE FUNCTION fn_validate_ir_param_accepted()');
        $this->db->query('CREATE TRIGGER trg_ir_validate_accepted BEFORE UPDATE OF qty_accepted ON inspection_reports FOR EACH ROW EXECUTE FUNCTION fn_validate_ir_param_accepted()');
    }

    public function down()
    {
        // 5. Drop Triggers & Function
        $this->db->query('DROP TRIGGER IF EXISTS trg_ir_validate_accepted ON inspection_reports');
        $this->db->query('DROP TRIGGER IF EXISTS trg_ir_param_res_validate_accepted ON ir_parameter_results');
        $this->db->query('DROP FUNCTION IF EXISTS fn_validate_ir_param_accepted()');
        $this->db->query('DROP TRIGGER IF EXISTS trg_item_standard_costs_item_type ON item_standard_costs');
        $this->db->query('DROP TRIGGER IF EXISTS trg_bom_items_item_type ON bom_items');
        $this->db->query('DROP FUNCTION IF EXISTS fn_validate_d3_item_type()');
        $this->db->query('DROP TRIGGER IF EXISTS trg_stock_ledger_append_only ON stock_ledger');
        $this->db->query('DROP TRIGGER IF EXISTS trg_master_log_activities_append_only ON master_log_activities');
        $this->db->query('DROP FUNCTION IF EXISTS fn_prevent_append_only_mutation()');

        // 4. Drop CHECK Constraints in reverse
        foreach (array_reverse($this->checks) as [$table, $name]) {
            $this->db->query("ALTER TABLE IF EXISTS {$table} DROP CONSTRAINT IF EXISTS {$name}");
        }

        // 3. Drop UNIQUE NULLS NOT DISTINCT constraint
        $this->db->query('ALTER TABLE IF EXISTS stock_balances DROP CONSTRAINT IF EXISTS uq_stock_bal_key');

        // 2. Drop Partial Unique Indexes
        $this->db->query('DROP INDEX IF EXISTS uq_master_log_idempotency');
        $this->db->query('DROP INDEX IF EXISTS uq_pro_batch_number');
        $this->db->query('DROP INDEX IF EXISTS uq_ir_receipts_initial_post');
        $this->db->query('DROP INDEX IF EXISTS uq_spbb_awal_per_wo');
        $this->db->query('DROP INDEX IF EXISTS uq_bom_headers_active');
        $this->db->query('DROP INDEX IF EXISTS uq_item_standard_costs_active');
        $this->db->query('DROP INDEX IF EXISTS uq_item_selling_prices_active');

        // 1. Drop Functional Unique Indexes
        $this->db->query('DROP INDEX IF EXISTS uq_qc_param_code_lower');
        $this->db->query('DROP INDEX IF EXISTS uq_customers_code_lower');
        $this->db->query('DROP INDEX IF EXISTS uq_items_code_lower');
        $this->db->query('DROP INDEX IF EXISTS uq_units_code_lower');
    }
}
