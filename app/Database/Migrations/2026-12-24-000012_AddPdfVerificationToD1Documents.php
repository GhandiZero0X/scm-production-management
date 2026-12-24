<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPdfVerificationToD1Documents extends Migration
{
    private const TABLES = ['sales_orders', 'sales_returns'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            $prefix = $table === 'sales_orders' ? 'so' : 'sr';

            $this->forge->addColumn($table, [
                'pdf_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'pdf_sha256' => [
                    'type'       => 'CHAR',
                    'constraint' => 64,
                    'null'       => true,
                ],
                'pdf_issued_at' => [
                    'type' => 'TIMESTAMPTZ',
                    'null' => true,
                ],
                'pdf_issued_by' => [
                    'type' => 'INTEGER',
                    'null' => true,
                ],
                'pdf_data_fingerprint' => [
                    'type'       => 'CHAR',
                    'constraint' => 64,
                    'null'       => true,
                ],
            ]);

            $this->db->query(
                "ALTER TABLE {$table} ADD CONSTRAINT fk_{$prefix}_pdf_issued_by "
                . 'FOREIGN KEY (pdf_issued_by) REFERENCES users(id) ON DELETE RESTRICT'
            );
            $this->db->query(
                "CREATE INDEX idx_{$prefix}_pdf_sha256 ON {$table} (pdf_sha256)"
            );
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            $prefix = $table === 'sales_orders' ? 'so' : 'sr';

            $this->db->query("DROP INDEX IF EXISTS idx_{$prefix}_pdf_sha256");
            $this->db->query("ALTER TABLE IF EXISTS {$table} DROP CONSTRAINT IF EXISTS fk_{$prefix}_pdf_issued_by");

            $this->forge->dropColumn($table, [
                'pdf_path',
                'pdf_sha256',
                'pdf_issued_at',
                'pdf_issued_by',
                'pdf_data_fingerprint',
            ]);
        }
    }
}
