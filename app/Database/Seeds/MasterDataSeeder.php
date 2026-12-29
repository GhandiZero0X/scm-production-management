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
            ['id' => 3, 'code' => 'manager_sales', 'name' => 'Manager Sales', 'description' => 'Approval SO & monitoring Laba Rugi', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'code' => 'ppic_manager', 'name' => 'PPIC Manager', 'description' => 'Kelola Master BOM dan harga standar, pantau PRO dan produksi', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'code' => 'production', 'name' => 'Production Staff', 'description' => 'Buat PRO, rilis dan eksekusi WO L1-L3, sisa WH-PROD, dan PRO Result. Inspeksi QC hanya QC Inspector', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'code' => 'warehouse', 'name' => 'Warehouse Staff', 'description' => 'Receiving RM, SPBB FEFO, IR Receipt, Return Receipt, & DO Out', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'code' => 'qc_inspector', 'name' => 'QC Inspector', 'description' => 'QC lini WO, Final IR, Hold Resolution, & Disposisi Reject', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'code' => 'logistics', 'name' => 'Logistics Staff', 'description' => 'Penerbitan DO & konfirmasi diterima customer', 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 9, 'code' => 'manajemen', 'name' => 'Manajemen / Pimpinan', 'description' => 'Approval SO di bawah HPP, tunggakan, dan batas kredit, Executive dashboard, Laba Rugi, & ekspor laporan', 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        // 2. permissions (12 core permissions, D3 PPIC dan Production dipisah)
        $this->db->table('permissions')->insertBatch([
            ['id' => 1, 'code' => 'sys.master.manage', 'domain_code' => 'SYS', 'description' => 'Kelola master data (satuan, item RM/FG/JASA, konversi satuan jual, parameter QC) & akun pengguna'],
            ['id' => 2, 'code' => 'd1.so.create', 'domain_code' => 'D1', 'description' => 'Membuat dan mengajukan Sales Order serta Retur'],
            ['id' => 3, 'code' => 'd1.so.approve', 'domain_code' => 'D1', 'description' => 'Menyetujui atau mengembalikan SO dan Retur'],
            ['id' => 4, 'code' => 'd1.report.laba_rugi', 'domain_code' => 'D1', 'description' => 'Melihat & ekspor Laporan Laba Rugi'],
            ['id' => 5, 'code' => 'd2.inventory.post', 'domain_code' => 'D2', 'description' => 'Posting Receiving, SPBB, Receipt, & DO Out'],
            ['id' => 6, 'code' => 'd3.ppic.manage', 'domain_code' => 'D3', 'description' => 'PPIC tambah, ubah, lihat Master BOM dan harga standar tanpa hapus, hanya lihat PRO, WO, QC, HPP, dan laporan'],
            ['id' => 7, 'code' => 'd4.qc.inspect', 'domain_code' => 'D4', 'description' => 'Kelola Master Parameter QC, QC Lini WO (L1/L2/L3), IR, Hold, & Disposisi Reject'],
            ['id' => 8, 'code' => 'd4.do.manage', 'domain_code' => 'D4', 'description' => 'Terbitkan DO & konfirmasi diterima'],
            ['id' => 9, 'code' => 'sys.export.report', 'domain_code' => 'SYS', 'description' => 'Ekspor laporan/dokumen CSV/PDF sesuai peran'],
            ['id' => 10, 'code' => 'd3.production.manage', 'domain_code' => 'D3', 'description' => 'Production lihat BOM, harga standar, dan hasil QC, buat dan ubah PRO, rilis dan eksekusi WO L1-L3, ajukan SPBB, dan input PRO Result. Tidak mengisi inspeksi QC'],
            ['id' => 11, 'code' => 'd1.so.approve_direksi', 'domain_code' => 'D1', 'description' => 'Direksi/Manajemen menyetujui SO di bawah HPP, SO dengan tunggakan atau melebihi batas kredit, beserta jaminannya'],
            ['id' => 12, 'code' => 'd1.payment.confirm', 'domain_code' => 'D1', 'description' => 'Sales menandai pembayaran DO Lunas beserta referensi bukti bayar'],
        ]);

        // 3. role_permissions
        $this->db->table('role_permissions')->insertBatch([
            ['role_id' => 1, 'permission_id' => 1],
            ['role_id' => 1, 'permission_id' => 9],
            ['role_id' => 2, 'permission_id' => 2],
            ['role_id' => 2, 'permission_id' => 9],
            ['role_id' => 2, 'permission_id' => 12],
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
            ['role_id' => 9, 'permission_id' => 11],
        ]);

        // 4. users (9 active mfa_enabled=true + 1 new mfa_enabled=false)
        $adminTotpSecret   = null;
        $adminTotpEnabled  = null;
        $adminTotpTimestep = null;
        $encKey            = trim((string) (env('encryption.key') ?? ''));
        if ($encKey !== '') {
            try {
                $adminTotpSecret   = base64_encode(\Config\Services::encrypter()->encrypt('JBSWY3DPEHPK3PXP'));
                $adminTotpEnabled  = '2026-10-01 07:35:00+07';
                $adminTotpTimestep = (int) floor(strtotime('2026-12-13 08:00:00+07') / 30);
            } catch (\Throwable) {
                $adminTotpSecret   = null;
                $adminTotpEnabled  = null;
                $adminTotpTimestep = null;
            }
        }

        // [SINGLE ACTIVE SESSION] Penambahan kolom pada tabel users:
        // - active_session_token      : NULL secara default saat seeding (diisi hash SHA-256 token sesi saat user login penuh).
        // - active_session_updated_at : NULL secara default saat seeding (diisi waktu penerbitan/pembaruan sesi aktif).
        $this->db->table('users')->insertBatch([
            ['id' => 1, 'full_name' => 'Andi Pratama', 'username' => 'admin_jfn', 'email' => 'admin@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 1, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'totp_secret_encrypted' => $adminTotpSecret, 'totp_enabled_at' => $adminTotpEnabled, 'totp_last_used_timestep' => $adminTotpTimestep, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-13 08:00:00+07', 'active_session_token' => null, 'active_session_updated_at' => null, 'auto_logout_enabled' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'full_name' => 'Dina Sales', 'username' => 'sales_jfn', 'email' => 'sales@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 2, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'totp_secret_encrypted' => null, 'totp_enabled_at' => null, 'totp_last_used_timestep' => null, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-12 09:30:00+07', 'active_session_token' => null, 'active_session_updated_at' => null, 'auto_logout_enabled' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'full_name' => 'Hendra Wijaya', 'username' => 'mgr_sales', 'email' => 'managerso@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 3, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'totp_secret_encrypted' => null, 'totp_enabled_at' => null, 'totp_last_used_timestep' => null, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-12 10:15:00+07', 'active_session_token' => null, 'active_session_updated_at' => null, 'auto_logout_enabled' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'full_name' => 'Fajar PPIC', 'username' => 'ppic_jfn', 'email' => 'ppic@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 4, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'totp_secret_encrypted' => null, 'totp_enabled_at' => null, 'totp_last_used_timestep' => null, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-11 08:45:00+07', 'active_session_token' => null, 'active_session_updated_at' => null, 'auto_logout_enabled' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'full_name' => 'Budi Produksi', 'username' => 'prod_jfn', 'email' => 'prod@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 5, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'totp_secret_encrypted' => null, 'totp_enabled_at' => null, 'totp_last_used_timestep' => null, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-12 14:00:00+07', 'active_session_token' => null, 'active_session_updated_at' => null, 'auto_logout_enabled' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'full_name' => 'Agus Gudang', 'username' => 'wh_jfn', 'email' => 'warehouse@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 6, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'totp_secret_encrypted' => null, 'totp_enabled_at' => null, 'totp_last_used_timestep' => null, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-12 13:00:00+07', 'active_session_token' => null, 'active_session_updated_at' => null, 'auto_logout_enabled' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'full_name' => 'Rina QC', 'username' => 'qc_jfn', 'email' => 'qc@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 7, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'totp_secret_encrypted' => null, 'totp_enabled_at' => null, 'totp_last_used_timestep' => null, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-11 16:00:00+07', 'active_session_token' => null, 'active_session_updated_at' => null, 'auto_logout_enabled' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'full_name' => 'Tono Logistik', 'username' => 'log_jfn', 'email' => 'logistics@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 8, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'totp_secret_encrypted' => null, 'totp_enabled_at' => null, 'totp_last_used_timestep' => null, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-09 14:30:00+07', 'active_session_token' => null, 'active_session_updated_at' => null, 'auto_logout_enabled' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 9, 'full_name' => 'Surya Direktur', 'username' => 'mgmt_jfn', 'email' => 'manajemen@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 9, 'is_active' => true, 'pin_hash' => $pinHash, 'pin_set_at' => $ts, 'totp_secret_encrypted' => null, 'totp_enabled_at' => null, 'totp_last_used_timestep' => null, 'first_login_completed_at' => $ts, 'mfa_enabled' => true, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => '2026-12-13 09:00:00+07', 'active_session_token' => null, 'active_session_updated_at' => null, 'auto_logout_enabled' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 10, 'full_name' => 'Nadia Staff Baru', 'username' => 'sales_baru', 'email' => 'nadia.sales@jfn.co.id', 'password_hash' => $passwordHash, 'role_id' => 2, 'is_active' => true, 'pin_hash' => null, 'pin_set_at' => null, 'totp_secret_encrypted' => null, 'totp_enabled_at' => null, 'totp_last_used_timestep' => null, 'first_login_completed_at' => null, 'mfa_enabled' => false, 'failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => null, 'active_session_token' => null, 'active_session_updated_at' => null, 'auto_logout_enabled' => true, 'created_at' => '2026-12-12 08:00:00+07', 'updated_at' => '2026-12-12 08:00:00+07'],
        ]);

        // 5. user_recovery_codes (khusus admin_master) & email_otp_codes
        $this->db->table('user_recovery_codes')->insertBatch([
            ['id' => 1, 'user_id' => 1, 'code_hash' => password_hash('REC-ADMIN-001', PASSWORD_BCRYPT), 'used_at' => null, 'created_at' => $ts],
        ]);
        $this->db->table('email_otp_codes')->insertBatch([
            ['id' => 1, 'user_id' => 2, 'otp_hash' => password_hash('482910', PASSWORD_BCRYPT), 'expires_at' => '2026-12-08 08:05:00+07', 'used_at' => '2026-12-08 08:01:20+07', 'created_at' => '2026-12-08 08:00:00+07'],
            ['id' => 2, 'user_id' => 3, 'otp_hash' => password_hash('739204', PASSWORD_BCRYPT), 'expires_at' => '2026-12-12 09:05:00+07', 'used_at' => null, 'created_at' => '2026-12-12 09:00:00+07'],
        ]);

        // 6. units (11 units)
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
            ['id' => 11, 'code' => 'BAR', 'name' => 'Bar', 'description' => 'Satuan tekanan gas LPG utilitas produksi', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ]);

        // 7. items (14 FG, 11 RM, 4 JASA, 4 QC_CONSUMABLE = 33 items, termasuk nonaktif)
        $seedItems = [
            // FG (1-3 eksisting, 14-23 aktif baru, 24 nonaktif)
            ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'code' => 'FG-KTG-BBQ', 'name' => 'Keripik Kentang BBQ 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'code' => 'FG-KTG-BLD', 'name' => 'Keripik Kentang Balado 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            // RM (4-8 eksisting)
            ['id' => 4, 'code' => 'RM-KTG-01', 'name' => 'Kentang Dieng Segar', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'code' => 'RM-MYK-01', 'name' => 'Minyak Goreng Sawit', 'item_type' => 'RM', 'unit_id' => 8, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'code' => 'RM-BMB-ORI', 'name' => 'Bumbu Original', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'code' => 'RM-BMB-BBQ', 'name' => 'Bumbu BBQ & Balado Spesial', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'code' => 'RM-KMS-01', 'name' => 'Plastik Kemasan Metalized 100g', 'item_type' => 'RM', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            // JASA (9-11 eksisting)
            ['id' => 9, 'code' => 'JSA-LST-01', 'name' => 'Listrik Produksi', 'item_type' => 'JASA', 'unit_id' => 9, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 10, 'code' => 'JSA-AIR-01', 'name' => 'Air Bersih Produksi', 'item_type' => 'JASA', 'unit_id' => 10, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 11, 'code' => 'JSA-GAS-01', 'name' => 'Gas LPG Industri', 'item_type' => 'JASA', 'unit_id' => 11, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            // QC_CONSUMABLE (12-13 eksisting)
            ['id' => 12, 'code' => 'QC-LBL-01', 'name' => 'Label Karantina & Sampel QC', 'item_type' => 'QC_CONSUMABLE', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 13, 'code' => 'QC-PLK-01', 'name' => 'Plastik Sampel Uji Mutu', 'item_type' => 'QC_CONSUMABLE', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            // FG aktif baru (14-23) & FG nonaktif (24)
            ['id' => 14, 'code' => 'FG-KTG-KJU', 'name' => 'Keripik Kentang Keju Cheddar 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 15, 'code' => 'FG-KTG-RML', 'name' => 'Keripik Kentang Rumput Laut 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 16, 'code' => 'FG-KTG-JGB', 'name' => 'Keripik Kentang Jagung Bakar 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 17, 'code' => 'FG-KTG-PDM', 'name' => 'Keripik Kentang Pedas Manis 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 18, 'code' => 'FG-KTG-SPG', 'name' => 'Keripik Kentang Sapi Panggang 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 19, 'code' => 'FG-KTG-SMT', 'name' => 'Keripik Kentang Sambal Matah 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 20, 'code' => 'FG-KTG-AYB', 'name' => 'Keripik Kentang Ayam Bawang 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 21, 'code' => 'FG-KTG-PDR', 'name' => 'Keripik Kentang Pedas Rawit 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 22, 'code' => 'FG-KTG-JGM', 'name' => 'Keripik Kentang Jagung Manis 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 23, 'code' => 'FG-KTG-SBL', 'name' => 'Keripik Kentang Sambal Balado Ekstra 100g', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 24, 'code' => 'FG-KTG-OLD', 'name' => 'Keripik Kentang Lada Hitam 100g (Discontinue)', 'item_type' => 'FG', 'unit_id' => 1, 'is_active' => false, 'created_at' => '2026-08-01 08:00:00+07', 'updated_at' => $ts],
            // RM aktif baru (25-29) & RM nonaktif (30)
            ['id' => 25, 'code' => 'RM-BMB-KJU', 'name' => 'Bumbu Keju Cheddar Bubuk', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 26, 'code' => 'RM-BMB-RML', 'name' => 'Bumbu Rumput Laut Nori', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 27, 'code' => 'RM-BMB-JGB', 'name' => 'Bumbu Jagung Bakar & Manis', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 28, 'code' => 'RM-BMB-SPG', 'name' => 'Bumbu Sapi Panggang & Ayam Bawang', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 29, 'code' => 'RM-BMB-SMT', 'name' => 'Bumbu Sambal Matah & Rawit Kering', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 30, 'code' => 'RM-BMB-LDH', 'name' => 'Bumbu Lada Hitam (Nonaktif)', 'item_type' => 'RM', 'unit_id' => 6, 'is_active' => false, 'created_at' => '2026-08-01 08:00:00+07', 'updated_at' => $ts],
            // JASA nonaktif (31)
            ['id' => 31, 'code' => 'JSA-SLR-01', 'name' => 'Solar Genset Cadangan (Nonaktif)', 'item_type' => 'JASA', 'unit_id' => 8, 'is_active' => false, 'created_at' => '2026-08-01 08:00:00+07', 'updated_at' => $ts],
            // QC_CONSUMABLE tambahan (32 aktif, 33 nonaktif)
            ['id' => 32, 'code' => 'QC-SGL-01', 'name' => 'Segel Stiker Lulus QC', 'item_type' => 'QC_CONSUMABLE', 'unit_id' => 1, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 33, 'code' => 'QC-KRT-01', 'name' => 'Kartu Uji Manual Lama (Nonaktif)', 'item_type' => 'QC_CONSUMABLE', 'unit_id' => 1, 'is_active' => false, 'created_at' => '2026-08-01 08:00:00+07', 'updated_at' => $ts],
        ];
        foreach ($seedItems as &$si) {
            $si['net_weight_grams']  = $si['item_type'] === 'FG' ? '100.00' : null;
            $si['shelf_life_months'] = $si['item_type'] === 'FG' ? 6 : null;
        }
        unset($si);
        $this->db->table('items')->insertBatch($seedItems);

        // 8. item_unit_conversions (for all FG items)
        $convRows = [];
        $convId   = 1;
        foreach (array_merge([1, 2, 3], range(14, 24)) as $fgId) {
            $convActive = $fgId !== 24;
            $convRows[] = ['id' => $convId++, 'item_id' => $fgId, 'unit_id' => 1, 'conversion_factor' => '1.0000', 'is_default_sales' => false, 'is_active' => $convActive, 'created_at' => $ts, 'updated_at' => $ts];
            $convRows[] = ['id' => $convId++, 'item_id' => $fgId, 'unit_id' => 2, 'conversion_factor' => '10.0000', 'is_default_sales' => false, 'is_active' => $convActive, 'created_at' => $ts, 'updated_at' => $ts];
            $convRows[] = ['id' => $convId++, 'item_id' => $fgId, 'unit_id' => 3, 'conversion_factor' => '40.0000', 'is_default_sales' => true, 'is_active' => $convActive, 'created_at' => $ts, 'updated_at' => $ts];
            $convRows[] = ['id' => $convId++, 'item_id' => $fgId, 'unit_id' => 4, 'conversion_factor' => '40.0000', 'is_default_sales' => false, 'is_active' => $convActive, 'created_at' => $ts, 'updated_at' => $ts];
            $convRows[] = ['id' => $convId++, 'item_id' => $fgId, 'unit_id' => 5, 'conversion_factor' => '800.0000', 'is_default_sales' => false, 'is_active' => $convActive, 'created_at' => $ts, 'updated_at' => $ts];
        }
        $this->db->table('item_unit_conversions')->insertBatch($convRows);

        // 9. customers (5 customers)
        $this->db->table('customers')->insertBatch([
            ['id' => 1, 'code' => 'CUST-001', 'name' => 'PT Sumber Makmur Jaya', 'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya', 'contact_info' => '081234567890', 'credit_limit' => '50000000.00', 'payment_term_days' => 14, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'code' => 'CUST-002', 'name' => 'CV Nusantara Snack Mandiri', 'shipping_address' => 'Jl. Soekarno Hatta No. 88, Malang', 'contact_info' => '081345678901', 'credit_limit' => '30000000.00', 'payment_term_days' => 14, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'code' => 'CUST-003', 'name' => 'PT Sinar Pangan Retail', 'shipping_address' => 'Jl. Diponegoro No. 112, Sidoarjo', 'contact_info' => '081456789012', 'credit_limit' => '25000000.00', 'payment_term_days' => 14, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'code' => 'CUST-004', 'name' => 'UD Karya Distribusi Timur', 'shipping_address' => 'Jl. Ahmad Yani No. 23, Gresik', 'contact_info' => '081567890123', 'credit_limit' => '20000000.00', 'payment_term_days' => 14, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'code' => 'CUST-005', 'name' => 'CV Berkah Pakan Ternak', 'shipping_address' => 'Jl. Raya Krian No. 12, Sidoarjo', 'contact_info' => '081298765432', 'credit_limit' => '0.00', 'payment_term_days' => 14, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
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

        // 11. item_standard_costs (16 aktif RM/JASA/QC_CONSUMABLE + 15 riwayat/nonaktif = 31 baris)
        $tsOld = '2026-08-01 08:00:00+07';
        $tsNov = '2026-11-15 08:00:00+07';
        $this->db->table('item_standard_costs')->insertBatch([
            // Aktif (1-8 eksisting RM & JASA, 9-11 QC_CONSUMABLE, 12-16 RM bumbu baru)
            ['id' => 1, 'item_id' => 4, 'standard_cost' => '16000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'item_id' => 5, 'standard_cost' => '20000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'item_id' => 6, 'standard_cost' => '50000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'item_id' => 7, 'standard_cost' => '60000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'item_id' => 8, 'standard_cost' => '1000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'item_id' => 9, 'standard_cost' => '2000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'item_id' => 10, 'standard_cost' => '10000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'item_id' => 11, 'standard_cost' => '20000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 9, 'item_id' => 12, 'standard_cost' => '500.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 10, 'item_id' => 13, 'standard_cost' => '800.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 11, 'item_id' => 32, 'standard_cost' => '350.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 12, 'item_id' => 25, 'standard_cost' => '65000.00', 'effective_date' => '2026-11-15', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $tsNov, 'updated_at' => $tsNov],
            ['id' => 13, 'item_id' => 26, 'standard_cost' => '70000.00', 'effective_date' => '2026-11-15', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $tsNov, 'updated_at' => $tsNov],
            ['id' => 14, 'item_id' => 27, 'standard_cost' => '55000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 15, 'item_id' => 28, 'standard_cost' => '62000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 16, 'item_id' => 29, 'standard_cost' => '68000.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 4, 'updated_by' => null, 'created_at' => $ts, 'updated_at' => $ts],
            // Riwayat harga standar lama (17-26 efektif 2026-08-01, digantikan 2026-10-01)
            ['id' => 17, 'item_id' => 4, 'standard_cost' => '15000.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 18, 'item_id' => 5, 'standard_cost' => '18500.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 19, 'item_id' => 6, 'standard_cost' => '48000.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 20, 'item_id' => 7, 'standard_cost' => '56000.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 21, 'item_id' => 8, 'standard_cost' => '950.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 22, 'item_id' => 9, 'standard_cost' => '1800.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 23, 'item_id' => 10, 'standard_cost' => '9000.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 24, 'item_id' => 11, 'standard_cost' => '18500.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 25, 'item_id' => 12, 'standard_cost' => '450.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 26, 'item_id' => 13, 'standard_cost' => '750.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            // Riwayat bumbu baru (27-28 efektif 2026-10-01, digantikan 2026-11-15)
            ['id' => 27, 'item_id' => 25, 'standard_cost' => '60000.00', 'effective_date' => '2026-10-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $ts, 'updated_at' => $tsNov],
            ['id' => 28, 'item_id' => 26, 'standard_cost' => '65000.00', 'effective_date' => '2026-10-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $ts, 'updated_at' => $tsNov],
            // Harga standar untuk item nonaktif (29-31)
            ['id' => 29, 'item_id' => 30, 'standard_cost' => '58000.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 30, 'item_id' => 31, 'standard_cost' => '15000.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
            ['id' => 31, 'item_id' => 33, 'standard_cost' => '300.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 4, 'updated_by' => 4, 'created_at' => $tsOld, 'updated_at' => $ts],
        ]);

        // 12. bom_headers, bom_levels (L1-L3), bom_items (22 BOM: 13 aktif + 9 versi lama/nonaktif)
        $tsV2 = '2026-11-25 09:00:00+07';
        $bomSpecs = [
            [1, 1, 1, false, 6, '0.0200', 'BOM Standar Keripik Kentang Original 100g v1 (terkunci PRO historis, takaran masak dan cadangan Rework dipisah, Est. HPP Rp 8.000/PCS)', 4, 4, $ts, $tsV2],
            [2, 2, 1, false, 7, '0.0200', 'BOM Standar Keripik Kentang BBQ 100g v1 (terkunci PRO historis, takaran masak dan cadangan Rework dipisah, Est. HPP Rp 8.200/PCS)', 4, 4, $ts, $tsV2],
            [3, 3, 1, false, 7, '0.0250', 'BOM Standar Keripik Kentang Balado 100g v1 (terkunci PRO historis, takaran masak dan cadangan Rework dipisah, Est. HPP Rp 8.500/PCS)', 4, 4, $ts, $tsV2],
            [4, 1, 2, true, 6, '0.0200', 'BOM Standar Keripik Kentang Original 100g v2 (lengkap L1-L3, takaran masak dan cadangan Rework dipisah, Est. HPP Rp 8.000/PCS)', 4, null, $tsV2, $tsV2],
            [5, 2, 2, true, 7, '0.0200', 'BOM Standar Keripik Kentang BBQ 100g v2 (lengkap L1-L3, takaran masak dan cadangan Rework dipisah, Est. HPP Rp 8.200/PCS)', 4, null, $tsV2, $tsV2],
            [6, 3, 2, true, 7, '0.0250', 'BOM Standar Keripik Kentang Balado 100g v2 (lengkap L1-L3, takaran masak dan cadangan Rework dipisah, Est. HPP Rp 8.500/PCS)', 4, null, $tsV2, $tsV2],
            [7, 14, 1, false, 25, '0.0180', 'BOM Keripik Kentang Keju Cheddar 100g v1 (versi lama, Est. HPP Rp 8.170/PCS)', 4, 4, $ts, $tsV2],
            [8, 14, 2, true, 25, '0.0200', 'BOM Keripik Kentang Keju Cheddar 100g v2 (aktif terkunci PRO, takaran cadangan rework, Est. HPP Rp 8.300/PCS)', 4, null, $tsV2, $tsV2],
            [9, 15, 1, false, 26, '0.0180', 'BOM Keripik Kentang Rumput Laut 100g v1 (versi lama, Est. HPP Rp 8.260/PCS)', 4, 4, $ts, $tsV2],
            [10, 15, 2, true, 26, '0.0200', 'BOM Keripik Kentang Rumput Laut 100g v2 (lengkap L1-L3, Est. HPP Rp 8.400/PCS)', 4, null, $tsV2, $tsV2],
            [11, 16, 1, false, 27, '0.0200', 'BOM Keripik Kentang Jagung Bakar 100g v1 (versi lama, Est. HPP Rp 8.100/PCS)', 4, 4, $ts, $tsV2],
            [12, 16, 2, true, 27, '0.0220', 'BOM Keripik Kentang Jagung Bakar 100g v2 (Est. HPP Rp 8.210/PCS)', 4, null, $tsV2, $tsV2],
            [13, 17, 1, false, 27, '0.0200', 'BOM Keripik Kentang Pedas Manis 100g v1 (versi lama, Est. HPP Rp 8.100/PCS)', 4, 4, $ts, $tsV2],
            [14, 17, 2, true, 27, '0.0240', 'BOM Keripik Kentang Pedas Manis 100g v2 (Est. HPP Rp 8.320/PCS)', 4, null, $tsV2, $tsV2],
            [15, 18, 1, false, 28, '0.0180', 'BOM Keripik Kentang Sapi Panggang 100g v1 (versi lama, Est. HPP Rp 8.116/PCS)', 4, 4, $ts, $tsV2],
            [16, 18, 2, true, 28, '0.0200', 'BOM Keripik Kentang Sapi Panggang 100g v2 (Est. HPP Rp 8.240/PCS)', 4, null, $tsV2, $tsV2],
            [17, 19, 1, true, 29, '0.0200', 'BOM Keripik Kentang Sambal Matah 100g v1 (lengkap L1-L3, Est. HPP Rp 8.360/PCS)', 4, null, $ts, $ts],
            [18, 20, 1, true, 28, '0.0200', 'BOM Keripik Kentang Ayam Bawang 100g v1 (lengkap L1-L3, Est. HPP Rp 8.240/PCS)', 4, null, $ts, $ts],
            [19, 21, 1, true, 29, '0.0250', 'BOM Keripik Kentang Pedas Rawit 100g v1 (lengkap L1-L3, Est. HPP Rp 8.700/PCS)', 4, null, $ts, $ts],
            [20, 22, 1, true, 27, '0.0200', 'BOM Keripik Kentang Jagung Manis 100g v1 (lengkap L1-L3, Est. HPP Rp 8.100/PCS)', 4, null, $ts, $ts],
            [21, 23, 1, true, 7, '0.0300', 'BOM Keripik Kentang Sambal Balado Ekstra 100g v1 (lengkap L1-L3, Est. HPP Rp 8.800/PCS)', 4, null, $ts, $ts],
            [22, 24, 1, false, 30, '0.0200', 'BOM Keripik Kentang Lada Hitam 100g v1 (nonaktif / produk discontinue, Est. HPP Rp 8.160/PCS)', 4, 4, $tsOld, $ts],
        ];

        $bomHeaders = [];
        $bomLevels  = [];
        $bomItems   = [];
        $lvlId      = 1;
        $bomItemId  = 1;

        foreach ($bomSpecs as [$bomId, $fgId, $version, $isActive, $bumbuId, $bumbuQty, $notes, $createdBy, $updatedBy, $createdAt, $updatedAt]) {
            $bomHeaders[] = [
                'id'         => $bomId,
                'item_fg_id' => $fgId,
                'version'    => $version,
                'is_active'  => $isActive,
                'status'     => $isActive ? 'ACTIVE' : 'INACTIVE',
                'notes'      => $notes,
                'created_by' => $createdBy,
                'updated_by' => $updatedBy,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ];

            $l1Id = $lvlId++;
            $l2Id = $lvlId++;
            $l3Id = $lvlId++;

            $bomLevels[] = ['id' => $l1Id, 'bom_header_id' => $bomId, 'level_no' => 1, 'level_name' => 'Penggorengan', 'overhead_utility_rate' => '0.00'];
            $bomLevels[] = ['id' => $l2Id, 'bom_header_id' => $bomId, 'level_no' => 2, 'level_name' => 'Pembumbuan', 'overhead_utility_rate' => '0.00'];
            $bomLevels[] = ['id' => $l3Id, 'bom_header_id' => $bomId, 'level_no' => 3, 'level_name' => 'Pengemasan', 'overhead_utility_rate' => '0.00'];

            $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l1Id, 'item_id' => 4, 'qty_per_unit' => '0.2500', 'reserve_pct' => '10.00', 'qty_reserve_per_unit' => '0.0250', 'usage_basis' => 'PER_UNIT'];
            $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l1Id, 'item_id' => 5, 'qty_per_unit' => '0.0500', 'reserve_pct' => '10.00', 'qty_reserve_per_unit' => '0.0050', 'usage_basis' => 'PER_UNIT'];
            $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l1Id, 'item_id' => 9, 'qty_per_unit' => '0.0500', 'reserve_pct' => '0.00', 'qty_reserve_per_unit' => '0.0000', 'usage_basis' => 'PER_UNIT'];
            $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l1Id, 'item_id' => 10, 'qty_per_unit' => '0.0100', 'reserve_pct' => '0.00', 'qty_reserve_per_unit' => '0.0000', 'usage_basis' => 'PER_UNIT'];
            $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l1Id, 'item_id' => 11, 'qty_per_unit' => '0.0150', 'reserve_pct' => '0.00', 'qty_reserve_per_unit' => '0.0000', 'usage_basis' => 'PER_UNIT'];
            $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l2Id, 'item_id' => $bumbuId, 'qty_per_unit' => $bumbuQty, 'reserve_pct' => '10.00', 'qty_reserve_per_unit' => bcmul((string) $bumbuQty, '0.10', 4), 'usage_basis' => 'PER_UNIT'];
            $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l2Id, 'item_id' => 9, 'qty_per_unit' => '0.1500', 'reserve_pct' => '0.00', 'qty_reserve_per_unit' => '0.0000', 'usage_basis' => 'PER_UNIT'];
            $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l3Id, 'item_id' => 8, 'qty_per_unit' => '1.0000', 'reserve_pct' => '0.00', 'qty_reserve_per_unit' => '0.0000', 'usage_basis' => 'PER_UNIT'];
            $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l3Id, 'item_id' => 9, 'qty_per_unit' => '0.1000', 'reserve_pct' => '0.00', 'qty_reserve_per_unit' => '0.0000', 'usage_basis' => 'PER_UNIT'];

            if ($isActive) {
                // Perlengkapan QC hanya pada BOM aktif. qty_per_unit di sini
                // takaran standar tetap per pemeriksaan atau per batch,
                // qty_reserve_per_unit cadangan tetap untuk pemeriksaan
                // ulang. Qty terpakai nyata diisi QC Inspector, bukan PPIC.
                $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l1Id, 'item_id' => 13, 'qty_per_unit' => '2.0000', 'reserve_pct' => '0.00', 'qty_reserve_per_unit' => '2.0000', 'usage_basis' => 'PER_INSPECTION'];
                $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l2Id, 'item_id' => 12, 'qty_per_unit' => '2.0000', 'reserve_pct' => '0.00', 'qty_reserve_per_unit' => '2.0000', 'usage_basis' => 'PER_INSPECTION'];
                $bomItems[] = ['id' => $bomItemId++, 'bom_level_id' => $l3Id, 'item_id' => 32, 'qty_per_unit' => '1.0000', 'reserve_pct' => '0.00', 'qty_reserve_per_unit' => '1.0000', 'usage_basis' => 'PER_BATCH'];
            }
        }

        $this->db->table('bom_headers')->insertBatch($bomHeaders);
        $this->db->table('bom_levels')->insertBatch($bomLevels);
        $this->db->table('bom_items')->insertBatch($bomItems);

        // 13. item_selling_prices, discount_schemes, reject_price_schemes
        $sellRows = [
            ['id' => 1, 'item_id' => 1, 'standard_margin_pct' => '40.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'item_id' => 2, 'standard_margin_pct' => '40.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'item_id' => 3, 'standard_margin_pct' => '40.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts],
        ];
        $sellId = 4;
        foreach (range(14, 23) as $fgId) {
            $sellRows[] = ['id' => $sellId++, 'item_id' => $fgId, 'standard_margin_pct' => '40.00', 'effective_date' => '2026-10-01', 'is_active' => true, 'created_by' => 1, 'created_at' => $ts, 'updated_at' => $ts];
        }
        $sellRows[] = ['id' => $sellId++, 'item_id' => 24, 'standard_margin_pct' => '40.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 1, 'created_at' => $tsOld, 'updated_at' => $ts];
        foreach ([1, 2, 3] as $fgId) {
            $sellRows[] = ['id' => $sellId++, 'item_id' => $fgId, 'standard_margin_pct' => '35.00', 'effective_date' => '2026-08-01', 'is_active' => false, 'created_by' => 1, 'created_at' => $tsOld, 'updated_at' => $ts];
        }
        $this->db->table('item_selling_prices')->insertBatch($sellRows);

        $this->db->table('discount_schemes')->insertBatch([
            [
                'id'              => 1,
                'name'            => 'Skema Diskon Progresif Reguler',
                'item_id'         => null,
                'method'          => 'PROGRESIF',
                'min_margin_pct'  => '15.00',
                'tiers'           => json_encode([
                    ['tier_order' => 1, 'min_qty' => 0, 'max_qty' => 500, 'discount_pct' => 0.00],
                    ['tier_order' => 2, 'min_qty' => 501, 'max_qty' => 1500, 'discount_pct' => 5.00],
                    ['tier_order' => 3, 'min_qty' => 1501, 'max_qty' => null, 'discount_pct' => 10.00],
                ]),
                'is_active'       => true,
                'created_at'      => $ts,
                'updated_at'      => $ts,
            ],
            [
                'id'              => 2,
                'name'            => 'Skema Diskon All-Unit Balado',
                'item_id'         => 3,
                'method'          => 'ALL_UNIT',
                'min_margin_pct'  => '15.00',
                'tiers'           => json_encode([
                    ['tier_order' => 1, 'min_qty' => 0, 'max_qty' => 800, 'discount_pct' => 0.00],
                    ['tier_order' => 2, 'min_qty' => 801, 'max_qty' => 2000, 'discount_pct' => 8.00],
                    ['tier_order' => 3, 'min_qty' => 2001, 'max_qty' => null, 'discount_pct' => 15.00],
                ]),
                'is_active'       => true,
                'created_at'      => $ts,
                'updated_at'      => $ts,
            ],
        ]);

        $rejectRows = [
            ['id' => 1, 'item_id' => 1, 'reject_price' => '3500.00', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'item_id' => 2, 'reject_price' => '3600.00', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'item_id' => 3, 'reject_price' => '3800.00', 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ];
        $rejId = 4;
        foreach (range(14, 23) as $fgId) {
            $price = 3600 + (($fgId - 14) % 4) * 100;
            $rejectRows[] = ['id' => $rejId++, 'item_id' => $fgId, 'reject_price' => number_format($price, 2, '.', ''), 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts];
        }
        $rejectRows[] = ['id' => $rejId++, 'item_id' => 24, 'reject_price' => '3500.00', 'is_active' => false, 'created_at' => $tsOld, 'updated_at' => $ts];
        $this->db->table('reject_price_schemes')->insertBatch($rejectRows);

        // 14. qc_parameters (10 parameters: WO_L1: 3, WO_L2: 2, WO_L3: 3, FINAL_IR: 2)
        $this->db->table('qc_parameters')->insertBatch([
            ['id' => 1, 'code' => 'QCP-L1-01', 'name' => 'Suhu Minyak Penggorengan', 'inspection_stage' => 'WO_L1', 'data_type' => 'NUMERIC_RANGE', 'min_value' => '160.00', 'max_value' => '180.00', 'unit_label' => '°C', 'pass_label' => 'Memenuhi Standar', 'fail_label' => 'Di Luar Standar', 'description' => 'Memastikan suhu minyak penggorengan berada pada rentang standar 160,00 - 180,00 °C', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 2, 'code' => 'QCP-L1-02', 'name' => 'Kadar Air Keripik (%)', 'inspection_stage' => 'WO_L1', 'data_type' => 'NUMERIC_MAX', 'min_value' => null, 'max_value' => '2.00', 'unit_label' => '%', 'pass_label' => 'Memenuhi Standar', 'fail_label' => 'Di Atas Standar', 'description' => 'Memastikan kadar air keripik matang maksimal 2,00% agar tetap renyah dan tahan simpan.', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 3, 'code' => 'QCP-L1-03', 'name' => 'Warna & Kematangan', 'inspection_stage' => 'WO_L1', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'OK', 'fail_label' => 'Tidak OK', 'description' => 'Memastikan keripik tidak gosong, dan tidak pucat.', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 4, 'code' => 'QCP-L2-01', 'name' => 'Kerataan Bumbu', 'inspection_stage' => 'WO_L2', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Merata', 'fail_label' => 'Tidak Merata', 'description' => 'Memastikan bumbu menempel merata pada keripik dan tidak menggumpal.', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 5, 'code' => 'QCP-L2-02', 'name' => 'Organoleptik (Rasa & Kerenyahan)', 'inspection_stage' => 'WO_L2', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Lulus', 'fail_label' => 'Tidak Lulus', 'description' => 'Memastikan rasa dan aroma sesuai sampel acuan.', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 6, 'code' => 'QCP-L3-01', 'name' => 'Kerapatan Segel', 'inspection_stage' => 'WO_L3', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Lulus', 'fail_label' => 'Bocor', 'description' => 'Memastikan kemasan tertutup rapat dan tidak bocor.', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 7, 'code' => 'QCP-L3-02', 'name' => 'Berat per Pak (gram)', 'inspection_stage' => 'WO_L3', 'data_type' => 'NUMERIC_MIN', 'min_value' => '100.00', 'max_value' => null, 'unit_label' => 'gram', 'pass_label' => 'Memenuhi Standar', 'fail_label' => 'Di Bawah Standar', 'description' => 'Memastikan berat produk minimal 100,00 gram per pak sesuai standar mutu.', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 8, 'code' => 'QCP-L3-03', 'name' => 'Visual Kemasan & Integritas Gas', 'inspection_stage' => 'WO_L3', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'OK', 'fail_label' => 'Tidak OK', 'description' => 'Memastikan kemasan utuh dan tidak penyok.', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 9, 'code' => 'QCP-FIN-01', 'name' => 'Kode Produksi & Label Kemasan', 'inspection_stage' => 'FINAL_IR', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Sesuai', 'fail_label' => 'Tidak Sesuai', 'description' => 'Memastikan kode batch, tanggal kedaluwarsa, dan label tercetak jelas, terbaca, dan sesuai dengan WO.', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
            ['id' => 10, 'code' => 'QCP-FIN-02', 'name' => 'Deteksi Benda Asing (Metal Detector)', 'inspection_stage' => 'FINAL_IR', 'data_type' => 'BOOLEAN_STATUS', 'min_value' => null, 'max_value' => null, 'unit_label' => null, 'pass_label' => 'Lulus', 'fail_label' => 'Terdeteksi', 'description' => 'Memastikan produk bebas dari kontaminan logam atau benda asing.', 'is_mandatory' => true, 'is_active' => true, 'created_at' => $ts, 'updated_at' => $ts],
        ]);
    }
}
