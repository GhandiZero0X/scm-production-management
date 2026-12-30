<?php

declare(strict_types=1);

namespace App\Commands;

use App\Modules\D2\Services\StockReconciliationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class D2ReconcileStock extends BaseCommand
{
    protected $group       = 'D2';
    protected $name        = 'd2:reconcile';
    protected $description = 'Rekonsiliasi saldo stock_ledger vs stock_balances pada seluruh gudang Domain D2 (WH-RM, WH-PROD, WH-FG, WH-DEFECT).';
    protected $usage       = 'd2:reconcile [-g group]';
    protected $options     = [
        '-g' => 'Nama grup database (default: default)',
    ];

    public function run(array $params)
    {
        $group = CLI::getOption('g') ?: 'default';
        $db    = Database::connect($group);

        $service = new StockReconciliationService($db);
        $report  = $service->reconcile();

        CLI::write('========================================================================================', 'cyan');
        CLI::write('  DOMAIN D2 — STOCK RECONCILIATION AUDIT (stock_ledger vs stock_balances vs Kartu Stok)', 'yellow');
        CLI::write('========================================================================================', 'cyan');
        CLI::write(sprintf('  Database Group : %s (%s)', $group, (string) ($db->getDatabase() ?: '-')));
        CLI::newLine();

        $tbody = [];
        foreach ($report['warehouses'] as $wh) {
            $tbody[] = [
                $wh['warehouse_code'],
                (string) $wh['balance_rows'],
                (string) $wh['ledger_rows'],
                $wh['total_in'],
                $wh['total_out'],
                $wh['ledger_net'],
                $wh['balance_total'],
                $wh['discrepancy'],
                $wh['is_reconciled'] ? 'OK (0)' : 'SELISIH',
            ];
        }
        $tbody[] = [
            'TOTAL',
            (string) $report['total_balance_rows'],
            (string) $report['total_ledger_rows'],
            $report['grand_total_in'],
            $report['grand_total_out'],
            $report['grand_ledger_net'],
            $report['grand_balance_total'],
            $report['grand_discrepancy'],
            $report['is_reconciled'] ? 'RECONCILED' : 'FAILED',
        ];

        CLI::table($tbody, [
            'Gudang',
            'Baris Saldo',
            'Baris Ledger',
            'Total IN',
            'Total OUT',
            'Net Ledger',
            'Stock Balances',
            'Selisih',
            'Status',
        ]);

        CLI::newLine();
        CLI::write('Ringkasan Mutasi per Reference Type:', 'yellow');
        $refBody = [];
        foreach ($report['reference_summary'] as $ref) {
            $refBody[] = [
                $ref['reference_type'],
                $ref['movement_type'],
                (string) $ref['row_count'],
                $ref['total_qty'],
            ];
        }
        CLI::table($refBody, ['Reference Type', 'Arah', 'Jumlah Baris', 'Total Qty']);

        CLI::newLine();
        CLI::write('Pemeriksaan Integritas:', 'yellow');
        CLI::write('  - Selisih Kombinasi Unik (item, wh, loc, batch, so) : ' . $report['mismatch_count']);
        CLI::write('  - Saldo Negatif (< 0)                               : ' . $report['negative_balance_count']);
        CLI::write('  - Pelanggaran Kunci sales_order_id (WH-FG vs Lain)  : ' . $report['so_lock_violation_count']);
        CLI::write('  - Item Non-Inventori (JASA) di Stok/Ledger          : ' . $report['jasa_violation_count']);
        CLI::newLine();

        if ($report['is_reconciled']) {
            CLI::write('[OK] REKONSILIASI 100% SEIMBANG — 0 SELISIH DI SELURUH GUDANG (WH-RM, WH-PROD, WH-FG, WH-DEFECT).', 'green');

            return EXIT_SUCCESS;
        }

        CLI::error('[GAGAL] Ditemukan ketidaksesuaian rekonsiliasi stok!');
        foreach ($report['mismatches'] as $m) {
            CLI::error(sprintf(
                '  [%s] %s | %s | %s | bal=%s vs ledger=%s (diff=%s)',
                $m['issue_type'],
                $m['warehouse_code'],
                $m['item_code'],
                $m['batch_number'],
                $m['qty_on_hand'],
                $m['ledger_sum'],
                $m['discrepancy']
            ));
        }

        return EXIT_ERROR;
    }
}
