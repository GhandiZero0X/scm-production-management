<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateUserAuthTokens extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'auto_increment' => true],
            'user_id'    => ['type' => 'INTEGER', 'null' => false],
            'token_type' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'token_hash' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => false],
            'expires_at' => ['type' => 'TIMESTAMPTZ', 'null' => false],
            'used_at'    => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'revoked_at' => ['type' => 'TIMESTAMPTZ', 'null' => true],
            'created_at' => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => new RawSql('NOW()')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('token_hash', 'uq_user_auth_token_hash');
        $this->forge->addKey(['user_id', 'token_type'], false, false, 'idx_user_auth_token_user_type');
        $this->forge->addKey('expires_at');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'RESTRICT', 'fk_user_auth_token_user');
        $this->forge->createTable('user_auth_tokens');

        $this->db->query(
            "ALTER TABLE user_auth_tokens ADD CONSTRAINT chk_user_auth_token_type CHECK (token_type IN ('remember', 'reset'))"
        );
    }

    public function down()
    {
        $this->forge->dropTable('user_auth_tokens', true, true);
    }
}
