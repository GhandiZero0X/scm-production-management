<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateCoreTables extends Migration
{
    public function up()
    {
        $now = new RawSql('NOW()');

        // 1. roles
        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'auto_increment' => true],
            'code'        => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => false],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'  => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'  => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('roles');

        // 2. permissions
        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'auto_increment' => true],
            'code'        => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => false, 'unique' => true],
            'domain_code' => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
            'description' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('permissions');

        // 3. role_permissions
        $this->forge->addField([
            'role_id'       => ['type' => 'INTEGER', 'null' => false],
            'permission_id' => ['type' => 'INTEGER', 'null' => false],
        ]);
        $this->forge->addKey(['role_id', 'permission_id'], true);
        $this->forge->addForeignKey('role_id', 'roles', 'id', '', 'RESTRICT', 'fk_role_perm_role');
        $this->forge->addForeignKey('permission_id', 'permissions', 'id', '', 'RESTRICT', 'fk_role_perm_perm');
        $this->forge->createTable('role_permissions');

        // 4. users
        // Revisi Single Active Session (tanpa ALTER TABLE migration terpisah):
        // - Penambahan kolom `active_session_token` (VARCHAR(64), nullable) untuk menyimpan hash SHA-256
        //   dari token sesi aktif milik user. Setiap kali user berhasil menyelesaikan login penuh
        //   (PIN / TOTP / Email OTP / Recovery Code), token baru akan meng-overwrite kolom ini sehingga
        //   sesi pada perangkat/browser lama otomatis gugur saat request berikutnya.
        // - Penambahan kolom `active_session_updated_at` (TIMESTAMPTZ, nullable) untuk mencatat waktu
        //   terakhir token sesi aktif diterbitkan atau diperbarui.
        // - Penambahan index pada `active_session_token` untuk mendukung pencarian/audit token sesi.
        $this->forge->addField([
            'id'                        => ['type' => 'INTEGER', 'auto_increment' => true],
            'full_name'                 => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'username'                  => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false, 'unique' => true],
            'email'                     => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => false, 'unique' => true],
            'password_hash'             => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
            'role_id'                   => ['type' => 'INTEGER', 'null' => false],
            'is_active'                 => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'pin_hash'                  => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'pin_set_at'                => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'totp_secret_encrypted'     => ['type' => 'TEXT', 'null' => true],
            'totp_enabled_at'           => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'totp_last_used_timestep'   => ['type' => 'BIGINT', 'null' => true],
            'first_login_completed_at'  => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'mfa_enabled'               => ['type' => 'BOOLEAN', 'null' => false, 'default' => false],
            'failed_login_count'        => ['type' => 'SMALLINT', 'null' => false, 'default' => 0],
            'locked_until'              => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'last_login_at'             => ['type' => 'TIMESTAMPTZ', 'null' => true],
            // [SINGLE ACTIVE SESSION] Hash SHA-256 (64 karakter hex) dari token sesi aktif saat ini.
            // Di-overwrite setiap kali user menyelesaikan login penuh (PIN/TOTP/OTP/Recovery) sehingga
            // sesi di perangkat lama otomatis tidak valid. Bernilai NULL saat logout, reset password, atau akun nonaktif.
            'active_session_token'      => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            // [SINGLE ACTIVE SESSION] Timestamp (WIB/TIMESTAMPTZ) penerbitan/pembaruan terakhir active_session_token.
            'active_session_updated_at' => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'auto_logout_enabled'       => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_at'                => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'                => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('role_id');
        $this->forge->addKey('is_active');
        $this->forge->addKey('mfa_enabled');
        $this->forge->addKey('totp_enabled_at');
        $this->forge->addKey('locked_until');
        $this->forge->addKey('active_session_token');
        $this->forge->addForeignKey('role_id', 'roles', 'id', '', 'RESTRICT', 'fk_users_role');
        $this->forge->createTable('users');

        // 5. user_recovery_codes
        $this->forge->addField([
            'id'         => ['type' => 'INTEGER', 'auto_increment' => true],
            'user_id'    => ['type' => 'INTEGER', 'null' => false],
            'code_hash'  => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
            'used_at'    => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'created_at' => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'RESTRICT', 'fk_recovery_user');
        $this->forge->createTable('user_recovery_codes');

        // 6. email_otp_codes
        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'auto_increment' => true],
            'user_id'    => ['type' => 'INTEGER', 'null' => false],
            'otp_hash'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
            'expires_at' => ['type' => 'TIMESTAMPTZ', 'null' => false],
            'used_at'    => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'created_at' => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'otp_hash'], 'uq_email_otp_replay');
        $this->forge->addKey(['user_id', 'created_at'], false, false, 'idx_email_otp_cooldown');
        $this->forge->addKey('expires_at');
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'RESTRICT', 'fk_email_otp_user');
        $this->forge->createTable('email_otp_codes');

        // 7. document_sequences
        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'auto_increment' => true],
            'doc_type'    => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'period_ym'   => ['type' => 'CHAR', 'constraint' => 6, 'null' => false],
            'last_number' => ['type' => 'INTEGER', 'null' => false, 'default' => 0],
            'updated_at'  => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['doc_type', 'period_ym'], 'uq_doc_seq_type_period');
        $this->forge->createTable('document_sequences');

        // 8. master_log_activities
        $this->forge->addField([
            'id'              => ['type' => 'BIGINT', 'auto_increment' => true],
            'event_category'  => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'domain_code'     => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
            'action'          => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => false],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false, 'default' => 'SUCCESS'],
            'entity_type'     => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
            'entity_id'       => ['type' => 'BIGINT', 'null' => true],
            'entity_label'    => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'document_number' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'parent_spbb_id'  => ['type' => 'INTEGER', 'null' => true],
            'old_values'      => ['type' => 'JSONB', 'null' => true],
            'new_values'      => ['type' => 'JSONB', 'null' => true],
            'payload'         => ['type' => 'JSONB', 'null' => false, 'default' => new RawSql("'{}'::jsonb")],
            'source'          => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'default' => 'app'],
            'user_id'         => ['type' => 'INTEGER', 'null' => true],
            'actor_username'  => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'role_code'       => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'ip_address'      => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'user_agent'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'      => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('created_at');
        $this->forge->addKey('event_category');
        $this->forge->addKey('domain_code');
        $this->forge->addKey('status');
        $this->forge->addKey('user_id');
        $this->forge->addKey('actor_username');
        $this->forge->addKey('document_number');
        $this->forge->addKey(['entity_type', 'entity_id']);
        $this->forge->addKey('parent_spbb_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'RESTRICT', 'fk_log_user');
        $this->forge->createTable('master_log_activities');

        // 9. units
        $this->forge->addField([
            'id'          => ['type' => 'INTEGER', 'auto_increment' => true],
            'code'        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false, 'unique' => true],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => false],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_active'   => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_at'  => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'  => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('is_active');
        $this->forge->createTable('units');

        // 10. items
        $this->forge->addField([
            'id'               => ['type' => 'INTEGER', 'auto_increment' => true],
            'code'             => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'name'             => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'item_type'        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'unit_id'          => ['type' => 'INTEGER', 'null' => false],
            'net_weight_grams'  => ['type' => 'NUMERIC', 'constraint' => '10,2', 'null' => true, 'default' => null],
            'shelf_life_months' => ['type' => 'SMALLINT', 'null' => true, 'default' => null],
            'is_active'         => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_at'       => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'       => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('item_type');
        $this->forge->addKey('unit_id');
        $this->forge->addKey('is_active');
        $this->forge->addForeignKey('unit_id', 'units', 'id', '', 'RESTRICT', 'fk_items_unit');
        $this->forge->createTable('items');

        // 11. item_unit_conversions
        $this->forge->addField([
            'id'                => ['type' => 'INTEGER', 'auto_increment' => true],
            'item_id'           => ['type' => 'INTEGER', 'null' => false],
            'unit_id'           => ['type' => 'INTEGER', 'null' => false],
            'conversion_factor' => ['type' => 'NUMERIC', 'constraint' => '15,4', 'null' => false],
            'is_default_sales'  => ['type' => 'BOOLEAN', 'null' => false, 'default' => false],
            'is_active'         => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_at'        => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'        => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['item_id', 'unit_id'], 'uq_item_unit_conv');
        $this->forge->addKey('item_id');
        $this->forge->addKey('unit_id');
        $this->forge->addKey('is_active');
        $this->forge->addForeignKey('item_id', 'items', 'id', '', 'RESTRICT', 'fk_item_conv_item');
        $this->forge->addForeignKey('unit_id', 'units', 'id', '', 'RESTRICT', 'fk_item_conv_unit');
        $this->forge->createTable('item_unit_conversions');

        // 12. customers
        $this->forge->addField([
            'id'               => ['type' => 'INTEGER', 'auto_increment' => true],
            'code'             => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false, 'unique' => true],
            'name'             => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'shipping_address' => ['type' => 'TEXT', 'null' => false],
            'contact_info'     => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'credit_limit'      => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => false, 'default' => 0],
            'payment_term_days' => ['type' => 'SMALLINT', 'null' => false, 'default' => 14],
            'temp_credit_limit' => ['type' => 'NUMERIC', 'constraint' => '15,2', 'null' => true],
            'temp_limit_start'  => ['type' => 'DATE', 'null' => true],
            'temp_limit_end'    => ['type' => 'DATE', 'null' => true],
            'temp_limit_reason' => ['type' => 'TEXT', 'null' => true],
            'temp_limit_set_by' => ['type' => 'INTEGER', 'null' => true],
            'temp_limit_set_at' => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'is_active'        => ['type' => 'BOOLEAN', 'null' => false, 'default' => true],
            'created_at'       => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
            'updated_at'       => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => $now],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('name');
        $this->forge->addKey('is_active');
        $this->forge->addForeignKey('temp_limit_set_by', 'users', 'id', '', 'RESTRICT', 'fk_cust_temp_limit_set_by');
        $this->forge->createTable('customers');
    }

    public function down()
    {
        $this->forge->dropTable('customers', true, true);
        $this->forge->dropTable('item_unit_conversions', true, true);
        $this->forge->dropTable('items', true, true);
        $this->forge->dropTable('units', true, true);
        $this->forge->dropTable('master_log_activities', true, true);
        $this->forge->dropTable('document_sequences', true, true);
        $this->forge->dropTable('email_otp_codes', true, true);
        $this->forge->dropTable('user_recovery_codes', true, true);
        $this->forge->dropTable('users', true, true);
        $this->forge->dropTable('role_permissions', true, true);
        $this->forge->dropTable('permissions', true, true);
        $this->forge->dropTable('roles', true, true);
    }
}
