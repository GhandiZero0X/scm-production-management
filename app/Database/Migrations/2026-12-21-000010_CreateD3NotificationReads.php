<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateD3NotificationReads extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'auto_increment' => true],
            'user_id' => ['type' => 'INTEGER', 'null' => false],
            'event_key' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => false],
            'read_at' => ['type' => 'TIMESTAMPTZ', 'null' => false, 'default' => new RawSql('NOW()')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'event_key'], 'uq_d3_notification_reads_user_event');
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE', 'fk_d3_notification_reads_user');
        $this->forge->createTable('d3_notification_reads');
    }

    public function down(): void
    {
        $this->forge->dropTable('d3_notification_reads', true);
    }
}
