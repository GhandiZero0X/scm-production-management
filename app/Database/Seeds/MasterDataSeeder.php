<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class MasterDataSeeder extends Seeder
{
    public function run()
    {
        $ts = '2026-10-01 07:30:00+07';
        $passwordHash = password_hash('Password123!', PASSWORD_BCRYPT);
        $pinHash      = password_hash('123456', PASSWORD_BCRYPT);

        // 1. roles (9 fixed roles)
        $this->db->table('roles')->insertBatch([
            ['id' => 1, 'code' => 'admin_master', 'name' => 'Admin Master Data', 'description' => 'Pengelola master data & RBAC sistem', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'code' => 'sales', 'name' => 'Sales Staff', 'description' => 'Membuat Sales Order & pengajuan Retur', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'code' => 'manager_so', 'name' => 'Manager SO', 'description' => 'Approval SO & monitoring Laba Rugi', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'code' => 'ppic_manager', 'name' => 'PPIC Manager', 'description' => 'Kelola Master BOM dan harga standar, pantau PRO dan produksi', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'code' => 'production', 'name' => 'Production Staff', 'description' => 'Buat PRO, eksekusi WO, sisa WH-PROD, dan PRO Result', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'code' => 'warehouse', 'name' => 'Warehouse Staff', 'description' => 'Receiving RM, SPBB FEFO, IR Receipt, Return Receipt, & DO Out', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'code' => 'qc_inspector', 'name' => 'QC Inspector', 'description' => 'QC lini WO, Final IR, Hold Resolution, & Disposisi Reject', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'code' => 'logistics', 'name' => 'Logistics Staff', 'description' => 'Penerbitan DO & konfirmasi diterima customer', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 9, 'code' => 'manajemen', 'name' => 'Manajemen / Pimpinan', 'description' => 'Executive dashboard, Laba Rugi, & ekspor laporan', 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        // 2. permissions (10 core permissions, D3 PPIC dan Production dipisah)
        $this->db->table('permissions')->insertBatch([
            ['id' => 1, 'code' => 'sys.master.manage', 'domain_code' => 'SYS', 'description' => 'Kelola master data (satuan, item RM/FG/JASA, konversi satuan jual, parameter QC) & akun pengguna'],
            ['id' => 2, 'code' => 'd1.so.create', 'domain_code' => 'D1', 'description' => 'Membuat dan mengajukan Sales Order serta Retur'],
            ['id' => 3, 'code' => 'd1.so.approve', 'domain_code' => 'D1', 'description' => 'Menyetujui atau mengembalikan SO dan Retur'],
            ['id' => 4, 'code' => 'd1.report.laba_rugi', 'domain_code' => 'D1', 'description' => 'Melihat & ekspor Laporan Laba Rugi'],
            ['id' => 5, 'code' => 'd2.inventory.post', 'domain_code' => 'D2', 'description' => 'Posting Receiving, SPBB, Receipt, & DO Out'],
            ['id' => 6, 'code' => 'd3.ppic.manage', 'domain_code' => 'D3', 'description' => 'PPIC tambah, ubah, lihat Master BOM dan harga standar tanpa hapus, hanya lihat PRO, WO, QC, HPP, dan laporan'],
            ['id' => 7, 'code' => 'd4.qc.inspect', 'domain_code' => 'D4', 'description' => 'Kelola Master Parameter QC, QC Lini WO (L1/L2/L3/QC), WO-QC, IR, Hold, & Disposisi Reject'],
            ['id' => 8, 'code' => 'd4.do.manage', 'domain_code' => 'D4', 'description' => 'Terbitkan DO & konfirmasi diterima'],
            ['id' => 9, 'code' => 'sys.export.report', 'domain_code' => 'SYS', 'description' => 'Ekspor laporan/dokumen CSV/PDF sesuai peran'],
            ['id' => 10, 'code' => 'd3.production.manage', 'domain_code' => 'D3', 'description' => 'Production lihat BOM dan harga standar, buat dan ubah PRO, eksekusi WO, ajukan SPBB, dan input PRO Result'],
        ]);

        // 3. role_permissions
        $this->db->table('role_permissions')->insertBatch([
            ['role_id' => 1, 'permission_id' => 1],
            ['role_id' => 1, 'permission_id' => 9],
            ['role_id' => 2, 'permission_id' => 2],
            ['role_id' => 2, 'permission_id' => 9],
            ['role_id' => 3, 'permission_id' => 3],
            ['role_id' => 3, 'permission_id' => 4],
            ['role_id' => 3, 'permission_id' => 9],
            ['role_id' => 4, 'permission_id' => 6],
            ['role_id' => 4, 'permission_id' => 9],
            ['role_id' => 5, 'permission_id' => 10],
            ['role_id' => 5, 'permission_id' => 9],
            ['role_id' => 6, 'permission_id' => 5],
            ['role_id' => 6, 'permission_id' => 9],
            ['role_id' => 7, 'permission_id' => 7],
            ['role_id' => 7, 'permission_id' => 9],
            ['role_id' => 8, 'permission_id' => 8],
            ['role_id' => 8, 'permission_id' => 9],
            ['role_id' => 9, 'permission_id' => 4],
            ['role_id' => 9, 'permission_id' => 9],
        ]);

        // 4. users (9 active mfa_enabled=true + 1 new mfa_enabled=false)
        $this->db->table('users')->insertBatch([
            ['id' => 1, 'full_name' => 'Andi Pratama', 'username' => 'admin_jfn', 'email' => 'admin@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 1, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-13 08:00:00+07', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'full_name' => 'Dina Sales', 'username' => 'sales_jfn', 'email' => 'sales@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 2, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-12 09:30:00+07', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'full_name' => 'Hendra Wijaya', 'username' => 'mgr_so', 'email' => 'managerso@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 3, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-12 10:15:00+07', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'full_name' => 'Fajar PPIC', 'username' => 'ppic_jfn', 'email' => 'ppic@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 4, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-11 08:45:00+07', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'full_name' => 'Budi Produksi', 'username' => 'prod_jfn', 'email' => 'prod@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 5, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-12 14:00:00+07', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'full_name' => 'Agus Gudang', 'username' => 'wh_jfn', 'email' => 'warehouse@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 6, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-12 13:00:00+07', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'full_name' => 'Rina QC', 'username' => 'qc_jfn', 'email' => 'qc@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 7, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-11 16:00:00+07', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'full_name' => 'Tono Logistik', 'username' => 'log_jfn', 'email' => 'logistics@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 8, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-09 14:30:00+07', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 9, 'full_name' => 'Surya Direktur', 'username' => 'mgmt_jfn', 'email' => 'manajemen@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 9, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-13 09:00:00+07', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 10, 'full_name' => 'Nadia Staff Baru', 'username' => 'sales_baru', 'email' => 'nadia.sales@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 2, 'is_active' => true, 'pin_hash' => null, 'pin_set_at' => null, 'first_login_completed_at' => null, 'mfa_enabled' => false, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => null, 'created_at' => '2026-12-12 08:00:00+07', 'updated_at' => '2026-12-12 08:00:00+07'],
        ]);

        // 5. user_recovery_codes & email_otp_codes
        $this->db->table('user_recovery_codes')->insertBatch([
            ['id' => 1, 'user_id' => 1, 'code_hash' => password_hash('REC-ADMIN-001', PASSWORD_BCRYPT), 'used_at' => null, 'created_at' => $ts],
            ['id' => 2, 'user_id' => 2, 'code_hash' => password_hash('REC-SALES-001', PASSWORD_BCRYPT), 'used_at' => null, 'created_at' => $ts],
        ]);
        $this->db->table('email_otp_codes')->insertBatch([
            ['id' => 1, 'user_id' => 2, 'otp_hash' => password_hash('482910', PASSWORD_BCRYPT), 'expires_at' => '2026-12-08 08:05:00+07', 'used_at' => '2026-12-08 08:01:20+07', 'created_at' => '2026-12-08 08:00:00+07'],
            ['id' => 2, 'user_id' => 3, 'otp_hash' => password_hash('739204', PASSWORD_BCRYPT), 'expires_at' => '2026-12-12 09:05:00+07', 'used_at' => null, 'created_at' => '2026-12-12 09:00:00+07'],
        ]);

        // 6. units (10 units)
        $this->db->table('units')->insertBatch([
            ['id' => 1, 'code' => 'PCS', 'name' => 'Pieces', 'description' => 'Satuan dasar per bungkus / buah', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'code' => 'PACK', 'name' => 'Pack', 'description' => 'Satuan paket isi beberapa bungkus', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'code' => 'DUS', 'name' => 'Dus', 'description' => 'Satuan kemasan dus', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'code' => 'KARTON', 'name' => 'Karton', 'description' => 'Satuan kemasan karton box besar', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'code' => 'PALLET', 'name' => 'Pallet', 'description' => 'Satuan muatan pallet pengiriman', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'code' => 'KG', 'name' => 'Kilogram', 'description' => 'Satuan berat kilogram', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'code' => 'GRAM', 'name' => 'Gram', 'description' => 'Satuan berat gram', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'code' => 'LITER', 'name' => 'Liter', 'description' => 'Satuan volume cair liter', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 9, 'code' => 'KWH', 'name' => 'Kilowatt-hour', 'description' => 'Satuan energi listrik utilitas produksi', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 10, 'code' => 'M3', 'name' => 'Meter Kubik', 'description' => 'Satuan volume air/gas utilitas produksi', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        // 7. items (3 FG, 5 RM, 3 JASA, 2 QC_CONSUMABLE)
        $this->db->table('items')->insertBatch([
            // FG
            ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'code' => 'FG-KTG-BBQ', 'name' => 'Keripik Kentang BBQ 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'code' => 'FG-KTG-BLD', 'name' => 'Keripik Kentang Balado 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            // RM
            ['id' => 4, 'code' => 'RM-KTG-01', 'name' => 'Kentang Dieng Segar', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'code' => 'RM-MYK-01', 'name' => 'Minyak Goreng Sawit', 'item_type' => 'RM', 'unit_id' => 8, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'code' => 'RM-BMB-ORI', 'name' => 'Bumbu Original', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'code' => 'RM-BMB-BBQ', 'name' => 'Bumbu BBQ & Balado Spesial', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'code' => 'RM-KMS-01', 'name' => 'Plastik Kemasan Metalized 100g', 'item_type' => 'RM', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            // JASA
            ['id' => 9, 'code' => 'JSA-LST-01', 'name' => 'Listrik Produksi', 'item_type' => 'JASA', 'unit_id' => 9, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 10, 'code' => 'JSA-AIR-01', 'name' => 'Air Bersih Produksi', 'item_type' => 'JASA', 'unit_id' => 10, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 11, 'code' => 'JSA-GAS-01', 'name' => 'Gas LPG Industri', 'item_type' => 'JASA', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            // QC_CONSUMABLE
            ['id' => 12, 'code' => 'QC-LBL-01', 'name' => 'Label Karantina & Sampel QC', 'item_type' => 'QC_CONSUMABLE', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 13, 'code' => 'QC-PLK-01', 'name' => 'Plastik Sampel Uji Mutu', 'item_type' => 'QC_CONSUMABLE', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        // 8. item_unit_conversions (for all 3 FG items)
        $convRows = [];
        $convId   = 1;
        foreach ([1, 2, 3] as $fgId) {
            $convRows[] = ['id' => $convId++, 'item_id' => $fgId, 'unit_id' => 1, 'conversion_factor' => '1.0000', 'is_default_sales' => false, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts];
            $convRows[] = ['id' => $convId++, 'item_id' => $fgId, 'unit_id' => 2, 'conversion_factor' => '10.0000', 'is_default_sales' => false, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts];
            $convRows[] = ['id' => $convId++, 'item_id' => $fgId, 'unit_id' => 3, 'conversion_factor' => '40.0000', 'is_default_sales' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts];
            $convRows[] = ['id' => $convId++, 'item_id' => $fgId, 'unit_id' => 4, 'conversion_factor' => '40.0000', 'is_default_sales' => false, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts];
            $convRows[] = ['id' => $convId++, 'item_id' => $fgId, 'unit_id' => 5, 'conversion_factor' => '800.0000', 'is_default_sales' => false, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts];
        }
        $this->db->table('item_unit_conversions')->insertBatch($convRows);

        // 9. customers (5 customers)
        $this->db->table('customers')->insertBatch([
            ['id' => 1, 'code' => 'CUST-001', 'name' => 'PT Sumber Makmur Jaya', 'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya', 'contact_info' => '081234567890', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'code' => 'CUST-002', 'name' => 'CV Nusantara Snack Mandiri', 'shipping_address' => 'Jl. Soekarno Hatta No. 88, Malang', 'contact_info' => '081345678901', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'code' => 'CUST-003', 'name' => 'PT Sinar Pangan Retail', 'shipping_address' => 'Jl. Diponegoro No. 112, Sidoarjo', 'contact_info' => '081456789012', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'code' => 'CUST-004', 'name' => 'UD Karya Distribusi Timur', 'shipping_address' => 'Jl. Ahmad Yani No. 23, Gresik', 'contact_info' => '081567890123', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'code' => 'CUST-005', 'name' => 'CV Berkah Pakan Ternak', 'shipping_address' => 'Jl. Raya Krian No. 12, Sidoarjo', 'contact_info' => '081298765432', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        // 10. warehouses & warehouse_locations
        $this->db->table('warehouses')->insertBatch([
            ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang Bahan Baku', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'code' => 'WH-PROD', 'name' => 'Gudang Produksi', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'code' => 'WH-FG', 'name' => 'Gudang Barang Jadi', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'code' => 'WH-DEFECT', 'name' => 'Gudang Barang Cacat / Reject', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        $this->db->table('warehouse_locations')->insertBatch([
            ['id' => 1, 'warehouse_id' => 1, 'code' => 'LOC-RM-A1', 'name' => 'Rak Bahan Baku Utama A1', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'warehouse_id' => 1, 'code' => 'LOC-RM-A2', 'name' => 'Rak Bahan Baku & Consumable A2', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'warehouse_id' => 2, 'code' => 'LOC-PROD-L1', 'name' => 'Area Produksi Line 1 (Penggorengan)', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'warehouse_id' => 2, 'code' => 'LOC-PROD-L2', 'name' => 'Area Produksi Line 2 (Pembumbuan)', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'warehouse_id' => 2, 'code' => 'LOC-PROD-L3', 'name' => 'Area Produksi Line 3 (Pengemasan)', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'warehouse_id' => 3, 'code' => 'LOC-FG-A1', 'name' => 'Rak Barang Jadi A1', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'warehouse_id' => 3, 'code' => 'LOC-FG-A2', 'name' => 'Rak Barang Jadi A2', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'warehouse_id' => 4, 'code' => 'LOC-DEF-A1', 'name' => 'Rak Karantina Reject A1', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        // 11. item_standard_costs (5 RM + 3 JASA)
        $this->db->table('item_standard_costs')->insertBatch([
            ['id' => 1, 'item_id' => 4, 'standard_cost' => '16000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'item_id' => 5, 'standard_cost' => '20000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'item_id' => 6, 'standard_cost' => '50000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'item_id' => 7, 'standard_cost' => '60000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'item_id' => 8, 'standard_cost' => '1000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'item_id' => 9, 'standard_cost' => '2000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'item_id' => 10, 'standard_cost' => '10000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'item_id' => 11, 'standard_cost' => '20000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        // 12. bom_headers, bom_levels, bom_items (3 FG recipes)
        $this->db->table('bom_headers')->insertBatch([
            ['id' => 1, 'item_fg_id' => 1, 'version' => 1, 'is_active' => true, 'notes' => 'BOM Standar Keripik Kentang Original 100g, takaran bahan sudah dilebihkan sebagai cadangan perbaikan QC (Est. HPP Rp 8.000/PCS)', 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'item_fg_id' => 2, 'version' => 1, 'is_active' => true, 'notes' => 'BOM Standar Keripik Kentang BBQ 100g, takaran bahan sudah dilebihkan sebagai cadangan perbaikan QC (Est. HPP Rp 8.200/PCS)', 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'item_fg_id' => 3, 'version' => 1, 'is_active' => true, 'notes' => 'BOM Standar Keripik Kentang Balado 100g, takaran bahan sudah dilebihkan sebagai cadangan perbaikan QC (Est. HPP Rp 8.500/PCS)', 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        $this->db->table('bom_levels')->insertBatch([
            ['id' => 1, 'bom_header_id' => 1, 'level_no' => 1, 'level_name' => 'Penggorengan', 'overhead_utility_rate' => '500.00'],
            ['id' => 2, 'bom_header_id' => 1, 'level_no' => 2, 'level_name' => 'Pembumbuan', 'overhead_utility_rate' => '300.00'],
            ['id' => 3, 'bom_header_id' => 1, 'level_no' => 3, 'level_name' => 'Pengemasan', 'overhead_utility_rate' => '200.00'],
            ['id' => 4, 'bom_header_id' => 2, 'level_no' => 1, 'level_name' => 'Penggorengan', 'overhead_utility_rate' => '500.00'],
            ['id' => 5, 'bom_header_id' => 2, 'level_no' => 2, 'level_name' => 'Pembumbuan', 'overhead_utility_rate' => '300.00'],
            ['id' => 6, 'bom_header_id' => 2, 'level_no' => 3, 'level_name' => 'Pengemasan', 'overhead_utility_rate' => '200.00'],
            ['id' => 7, 'bom_header_id' => 3, 'level_no' => 1, 'level_name' => 'Penggorengan', 'overhead_utility_rate' => '500.00'],
            ['id' => 8, 'bom_header_id' => 3, 'level_no' => 2, 'level_name' => 'Pembumbuan', 'overhead_utility_rate' => '300.00'],
            ['id' => 9, 'bom_header_id' => 3, 'level_no' => 3, 'level_name' => 'Pengemasan', 'overhead_utility_rate' => '200.00'],
        ]);

        $this->db->table('bom_items')->insertBatch([
            // FG 1 (Original)
            ['id' => 1, 'bom_level_id' => 1, 'item_id' => 4, 'qty_per_unit' => '0.2500'],
            ['id' => 2, 'bom_level_id' => 1, 'item_id' => 5, 'qty_per_unit' => '0.0500'],
            ['id' => 3, 'bom_level_id' => 1, 'item_id' => 9, 'qty_per_unit' => '0.0500'],
            ['id' => 4, 'bom_level_id' => 1, 'item_id' => 10, 'qty_per_unit' => '0.0100'],
            ['id' => 5, 'bom_level_id' => 1, 'item_id' => 11, 'qty_per_unit' => '0.0150'],
            ['id' => 6, 'bom_level_id' => 2, 'item_id' => 6, 'qty_per_unit' => '0.0200'],
            ['id' => 7, 'bom_level_id' => 2, 'item_id' => 9, 'qty_per_unit' => '0.1500'],
            ['id' => 8, 'bom_level_id' => 3, 'item_id' => 8, 'qty_per_unit' => '1.0000'],
            ['id' => 9, 'bom_level_id' => 3, 'item_id' => 9, 'qty_per_unit' => '0.1000'],
            // FG 2 (BBQ)
            ['id' => 10, 'bom_level_id' => 4, 'item_id' => 4, 'qty_per_unit' => '0.2500'],
            ['id' => 11, 'bom_level_id' => 4, 'item_id' => 5, 'qty_per_unit' => '0.0500'],
            ['id' => 12, 'bom_level_id' => 4, 'item_id' => 9, 'qty_per_unit' => '0.0500'],
            ['id' => 13, 'bom_level_id' => 4, 'item_id' => 10, 'qty_per_unit' => '0.0100'],
            ['id' => 14, 'bom_level_id' => 4, 'item_id' => 11, 'qty_per_unit' => '0.0150'],
            ['id' => 15, 'bom_level_id' => 5, 'item_id' => 7, 'qty_per_unit' => '0.0200'],
            ['id' => 16, 'bom_level_id' => 5, 'item_id' => 9, 'qty_per_unit' => '0.1500'],
            ['id' => 17, 'bom_level_id' => 6, 'item_id' => 8, 'qty_per_unit' => '1.0000'],
            ['id' => 18, 'bom_level_id' => 6, 'item_id' => 9, 'qty_per_unit' => '0.1000'],
            // FG 3 (Balado)
            ['id' => 19, 'bom_level_id' => 7, 'item_id' => 4, 'qty_per_unit' => '0.2500'],
            ['id' => 20, 'bom_level_id' => 7, 'item_id' => 5, 'qty_per_unit' => '0.0500'],
            ['id' => 21, 'bom_level_id' => 7, 'item_id' => 9, 'qty_per_unit' => '0.0500'],
            ['id' => 22, 'bom_level_id' => 7, 'item_id' => 10, 'qty_per_unit' => '0.0100'],
            ['id' => 23, 'bom_level_id' => 7, 'item_id' => 11, 'qty_per_unit' => '0.0150'],
            ['id' => 24, 'bom_level_id' => 8, 'item_id' => 7, 'qty_per_unit' => '0.0250'],
            ['id' => 25, 'bom_level_id' => 8, 'item_id' => 9, 'qty_per_unit' => '0.1500'],
            ['id' => 26, 'bom_level_id' => 9, 'item_id' => 8, 'qty_per_unit' => '1.0000'],
            ['id' => 27, 'bom_level_id' => 9, 'item_id' => 9, 'qty_per_unit' => '0.1000'],
        ]);

        // 13. item_selling_prices, discount_schemes, reject_price_schemes
        $this->db->table('item_selling_prices')->insertBatch([
            ['id' => 1, 'item_id' => 1, 'standard_margin_pct' => '40.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'item_id' => 2, 'standard_margin_pct' => '40.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'item_id' => 3, 'standard_margin_pct' => '40.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        $this->db->table('discount_schemes')->insertBatch([
            [
                'id'                 => 1,
                'name'               => 'Skema Diskon Progresif Reguler',
                'item_id'            => null,
                'method'             => 'PROGRESIF',
                'min_margin_pct'     => '15.00',
                'danger_zone_action' => 'AUTO_CAP',
                'tiers'              => json_encode([
                    ['tier_order' => 1, 'min_qty' => 0, 'max_qty' => 500, 'discount_pct' => 0.00],
                    ['tier_order' => 2, 'min_qty' => 501, 'max_qty' => 1500, 'discount_pct' => 5.00],
                    ['tier_order' => 3, 'min_qty' => 1501, 'max_qty' => null, 'discount_pct' => 10.00],
                ]),
                'is_active'          => true,
                'created_at'         => $ts,
                'updated_at'         => $ts,
            ],
            [
                'id'                 => 2,
                'name'               => 'Skema Diskon All-Unit Balado',
                'item_id'            => 3,
                'method'             => 'ALL_UNIT',
                'min_margin_pct'     => '15.00',
                'danger_zone_action' => 'HARD_BLOCK',
                'tiers'              => json_encode([
                    ['tier_order' => 1, 'min_qty' => 0, 'max_qty' => 800, 'discount_pct' => 0.00],
                    ['tier_order' => 2, 'min_qty' => 801, 'max_qty' => 2000, 'discount_pct' => 8.00],
                    ['tier_order' => 3, 'min_qty' => 2001, 'max_qty' => null, 'discount_pct' => 15.00],
                ]),
                'is_active'          => true,
                'created_at'         => $ts,
                'updated_at'         => $ts,
            ],
        ]);

        $this->db->table('reject_price_schemes')->insertBatch([
            ['id' => 1, 'item_id' => 1, 'reject_price' => '3500.00', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'item_id' => 2, 'reject_price' => '3600.00', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'item_id' => 3, 'reject_price' => '3800.00', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        // 14. qc_parameters (10 WO line + 3 FINAL_IR = 13 rows)
        $this->db->table('qc_parameters')->insertBatch([
            ['id' => 1, 'code' => 'QCP-L1-01', 'name' => 'Suhu Minyak Penggorengan', 'inspection_stage' => 'WO_L1', 'data_type' => 'NUMERIC_RANGE', 'min_value' => '160.00', 'max_value' => '180.00', 'unit_label' => '°C', 'pass_label' => 'Memenuhi Standar', 'fail_label' => 'Di Luar Standar', 'description' => 'Suhu minyak penggorengan berada pada rentang 160,00 - 180,00 °C', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'code' => 'QCP-L1-02', 'name' => 'Kadar Air Keripik (%)', 'inspection_stage' => 'WO_L1', 'data_type' => 'NUMERIC_MAX', 'min_value' => null, 'max_value' => '2.00', 'unit_label' => '%', 'pass_label' => 'Memenuhi Standar', 'fail_label' => 'Di Atas Standar', 'description' => 'Kadar air keripik matang maksimal 2,00%', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'code' => 'QCP-L1-03', 'name' => 'Warna & Kematangan', 'inspection_stage' => 'WO_L1', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'OK', 'fail_label' => 'Tidak OK', 'description' => 'Keripik kuning keemasan merata, tidak gosong dan tidak pucat', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'code' => 'QCP-L2-01', 'name' => 'Kerataan Bumbu', 'inspection_stage' => 'WO_L2', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Merata', 'fail_label' => 'Tidak Merata', 'description' => 'Bumbu menempel merata pada keripik dan tidak menggumpal', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'code' => 'QCP-L2-02', 'name' => 'Organoleptik (Rasa & Kerenyahan)', 'inspection_stage' => 'WO_L2', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Lulus', 'fail_label' => 'Tidak Lulus', 'description' => 'Rasa, aroma, dan kerenyahan sesuai sampel acuan', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'code' => 'QCP-L3-01', 'name' => 'Kerapatan Segel', 'inspection_stage' => 'WO_L3', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Lulus', 'fail_label' => 'Bocor', 'description' => 'Kemasan tertutup rapat dan tidak bocor', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'code' => 'QCP-L3-02', 'name' => 'Berat per Pak (gram)', 'inspection_stage' => 'WO_L3', 'data_type' => 'NUMERIC_MIN', 'min_value' => '100.00', 'max_value' => null, 'unit_label' => 'gram', 'pass_label' => 'Memenuhi Standar', 'fail_label' => 'Di Bawah Standar', 'description' => 'Berat produk minimal 100,00 gram per pak', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'code' => 'QCP-L3-03', 'name' => 'Visual Kemasan & Integritas Gas', 'inspection_stage' => 'WO_L3', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'OK', 'fail_label' => 'Tidak OK', 'description' => 'Kemasan utuh, tidak penyok, gas nitrogen normal', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 9, 'code' => 'QCP-QC-01', 'name' => 'Kode Produksi & Label Kemasan', 'inspection_stage' => 'WO_QC', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Sesuai', 'fail_label' => 'Tidak Sesuai', 'description' => 'Kode batch, tanggal kedaluwarsa, dan label tercetak jelas sesuai WO', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 10, 'code' => 'QCP-QC-02', 'name' => 'Deteksi Benda Asing (Metal Detector)', 'inspection_stage' => 'WO_QC', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Lulus', 'fail_label' => 'Terdeteksi', 'description' => 'Produk bebas dari kontaminan logam atau benda asing', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 11, 'code' => 'QCP-FIN-01', 'name' => 'Kerapatan Segel', 'inspection_stage' => 'FINAL_IR', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Lulus', 'fail_label' => 'Bocor', 'description' => 'Kemasan tertutup rapat dan tidak bocor', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 12, 'code' => 'QCP-FIN-02', 'name' => 'Berat per Pak (gram)', 'inspection_stage' => 'FINAL_IR', 'data_type' => 'NUMERIC_MIN', 'min_value' => '100.00', 'max_value' => null, 'unit_label' => 'gram', 'pass_label' => 'Memenuhi Standar', 'fail_label' => 'Di Bawah Standar', 'description' => 'Berat produk minimal 100,00 gram per pak', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 13, 'code' => 'QCP-FIN-03', 'name' => 'Visual Kemasan & Integritas Gas', 'inspection_stage' => 'FINAL_IR', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'OK', 'fail_label' => 'Tidak OK', 'description' => 'Kemasan utuh, tidak penyok, dan gas nitrogen terisi dengan baik', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ]);
    }
}
