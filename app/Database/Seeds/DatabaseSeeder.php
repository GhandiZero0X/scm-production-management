<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        $this->call('MasterDataSeeder');
        $this->call('TransactionHistorySeeder');

        $this->syncPostgresSequences();
    }

    /**
     * Sinkronisasi sequence SERIAL/BIGSERIAL PostgreSQL setelah insert ID eksplisit
     * agar insert berikutnya dari aplikasi tidak bentrok Primary Key.
     */
    private function syncPostgresSequences(): void
    {
        $tables = $this->db->query(
            "SELECT table_name
             FROM information_schema.columns
             WHERE table_schema = 'public'
               AND column_name = 'id'
               AND column_default LIKE 'nextval(%'
               AND table_name <> 'migrations'
             ORDER BY table_name"
        )->getResultArray();

        foreach ($tables as $row) {
            $table = $row['table_name'];
            $maxRow = $this->db->query("SELECT MAX(id) AS max_id FROM \"{$table}\"")->getRowArray();
            $maxId  = $maxRow['max_id'] ?? null;

            if ($maxId !== null) {
                $this->db->query(
                    "SELECT setval(pg_get_serial_sequence(?, 'id'), ?, true)",
                    ['public.' . $table, (int) $maxId]
                );
            } else {
                $this->db->query(
                    "SELECT setval(pg_get_serial_sequence(?, 'id'), 1, false)",
                    ['public.' . $table]
                );
            }
        }
    }
}
