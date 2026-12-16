<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\HppReportServiceInterface;
use App\Modules\D3\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;

class ProductionReportService implements HppReportServiceInterface
{
    /** Batas baris daftar laporan yang dikembalikan; KPI tetap dihitung dari seluruh data terfilter. */
    public const MAX_REPORT_ROWS = 1000;

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Tanggal filter kosong berarti tidak difilter. Tanggal terisi tetapi tidak
     * valid adalah error, bukan diam-diam diabaikan, supaya laporan tidak
     * menampilkan periode yang berbeda dari yang diminta pengguna.
     */
    private static function dateFilter(array $filters, string $key, string $label): ?string
    {
        $date = trim((string) ($filters[$key] ?? ''));
        if ($date === '') {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                $label . ' tidak valid. Gunakan format YYYY-MM-DD.',
                [$key => [$label . ' tidak valid. Gunakan format YYYY-MM-DD.']]
            );
        }
        return $date;
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function dateRange(array $filters): array
    {
        $dateFrom = self::dateFilter($filters, 'date_from', 'Tanggal mulai');
        $dateTo   = self::dateFilter($filters, 'date_to', 'Tanggal akhir');
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Tanggal mulai tidak boleh lebih besar dari tanggal akhir.',
                ['date_from' => ['Tanggal mulai tidak boleh lebih besar dari tanggal akhir.']]
            );
        }
        return [$dateFrom, $dateTo];
    }

    /** @param list<string> $allowed */
    private static function enumFilter(array $filters, string $key, string $label, array $allowed): ?string
    {
        $value = trim((string) ($filters[$key] ?? ''));
        if ($value === '') {
            return null;
        }
        if (! in_array($value, $allowed, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                $label . ' tidak valid.',
                [$key => [$label . ' tidak valid.']]
            );
        }
        return $value;
    }

    /** Pola ILIKE dengan wildcard pengguna (% dan _) diperlakukan sebagai teks biasa. */
    private static function likePattern(string $keyword): string
    {
        return '%' . addcslashes(trim($keyword), '\\%_') . '%';
    }

    /** @return array<string, mixed> */
    public function getPeriodSummary(string $startDate, string $endDate, ?int $itemFgId = null): array
    {
        if ($itemFgId !== null && $itemFgId <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Produk FG tidak valid.',
                ['item_fg_id' => ['Produk FG tidak valid.']]
            );
        }
        $report = $this->getProductionHppReport([
            'date_from'  => $startDate,
            'date_to'    => $endDate,
            'item_fg_id' => $itemFgId ? (string) $itemFgId : '',
        ]);

        return [
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'item_fg_id' => $itemFgId,
            'summary'    => $report['kpis'],
            'rows'       => $report['pro_rows'],
            'row_limit'  => $report['row_limit'],
            'truncated'  => $report['truncated'],
        ];
    }

    /** @return array<string, mixed> */
    public function getProductionHppReport(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        [$dateFrom, $dateTo] = self::dateRange($filters);
        if ($dateFrom !== null) {
            $where[]  = "(po.created_at AT TIME ZONE 'Asia/Jakarta')::date >= ?";
            $params[] = $dateFrom;
        }
        if ($dateTo !== null) {
            $where[]  = "(po.created_at AT TIME ZONE 'Asia/Jakarta')::date <= ?";
            $params[] = $dateTo;
        }
        $itemFgId = trim((string) ($filters['item_fg_id'] ?? ''));
        if ($itemFgId !== '') {
            if (! ctype_digit($itemFgId) || (int) $itemFgId <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Produk FG tidak valid.',
                    ['item_fg_id' => ['Produk FG tidak valid.']]
                );
            }
            $where[]  = 'po.item_fg_id = ?';
            $params[] = (int) $itemFgId;
        }
        $proType = self::enumFilter($filters, 'pro_type', 'Tipe PRO', ['TUNGGAL', 'KONSOLIDASI', 'TAMBAHAN_RETUR']);
        if ($proType !== null) {
            $where[]  = 'po.pro_type = ?';
            $params[] = $proType;
        }
        if (trim((string) ($filters['q'] ?? '')) !== '') {
            $like     = self::likePattern((string) $filters['q']);
            $where[]  = "(po.pro_number ILIKE ? ESCAPE '\\' OR i.code ILIKE ? ESCAPE '\\' OR i.name ILIKE ? ESCAPE '\\')";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql  = implode(' AND ', $where);
        $fetchRows = self::MAX_REPORT_ROWS + 1;
        // Hasil produksi terakhir per PRO, supaya PRO dengan lebih dari satu
        // baris pro_results tidak terduplikasi di daftar maupun KPI.
        $resultJoin = <<<'SQL'
            LEFT JOIN LATERAL (
                SELECT qty_produced, total_hpp_snapshot, hpp_per_unit_snapshot, status
                FROM pro_results
                WHERE pro_id = po.id
                ORDER BY id DESC
                LIMIT 1
            ) pr ON true
            SQL;

        $rows = $this->db->query(
            <<<SQL
            SELECT po.id, po.pro_number, po.pro_type, po.qty_target, po.status,
                   po.total_hpp_material, po.total_hpp_overhead,
                   po.total_hpp_spbb_lanjutan, po.total_hpp_leftover_deduction,
                   po.total_hpp, po.hpp_per_unit, po.created_at,
                   i.code AS item_code, i.name AS item_name,
                   COALESCE(pr.qty_produced, 0) AS qty_produced,
                   COALESCE(pr.total_hpp_snapshot, po.total_hpp) AS effective_total_hpp,
                   COALESCE(pr.hpp_per_unit_snapshot, po.hpp_per_unit) AS effective_hpp_per_unit,
                   pr.status AS result_status,
                   COUNT(wo.id) AS wo_total,
                   COALESCE(SUM(CASE WHEN wo.status = 'Completed' AND wo.qc_status = 'LULUS' THEN 1 ELSE 0 END), 0) AS wo_lulus
            FROM production_orders po
            INNER JOIN items i ON i.id = po.item_fg_id
            {$resultJoin}
            LEFT JOIN work_orders wo ON wo.pro_id = po.id
            WHERE {$whereSql}
            GROUP BY po.id, i.code, i.name, pr.qty_produced, pr.total_hpp_snapshot, pr.hpp_per_unit_snapshot, pr.status
            ORDER BY po.created_at DESC, po.id DESC
            LIMIT {$fetchRows}
            SQL,
            $params
        )->getResultArray();

        $truncated = count($rows) > self::MAX_REPORT_ROWS;
        if ($truncated) {
            $rows = array_slice($rows, 0, self::MAX_REPORT_ROWS);
        }

        // KPI dari agregat seluruh data terfilter, bukan hanya baris yang
        // ditampilkan, dan total HPP adalah jumlah komponennya sendiri:
        // bahan fisik + jasa utilitas + SPBB lanjutan - pengurang sisa.
        $agg = $this->db->query(
            <<<SQL
            SELECT COUNT(*) AS total_pro_count,
                   COALESCE(SUM(po.total_hpp_material), 0) AS total_material,
                   COALESCE(SUM(po.total_hpp_overhead), 0) AS total_overhead,
                   COALESCE(SUM(po.total_hpp_spbb_lanjutan), 0) AS total_spbb_lanjutan,
                   COALESCE(SUM(po.total_hpp_leftover_deduction), 0) AS total_leftover_deduction,
                   COALESCE(SUM(CASE WHEN COALESCE(pr.qty_produced, 0) > 0 THEN pr.qty_produced ELSE po.qty_target END), 0) AS total_output
            FROM production_orders po
            INNER JOIN items i ON i.id = po.item_fg_id
            {$resultJoin}
            WHERE {$whereSql}
            SQL,
            $params
        )->getRowArray() ?? [];

        $totalMat      = PpicMasterService::decimal($agg['total_material'] ?? '0', 2);
        $totalOvh      = PpicMasterService::decimal($agg['total_overhead'] ?? '0', 2);
        $totalSpbbLjt  = PpicMasterService::decimal($agg['total_spbb_lanjutan'] ?? '0', 2);
        $totalLeftover = PpicMasterService::decimal($agg['total_leftover_deduction'] ?? '0', 2);
        $totalHpp      = bcsub(bcadd(bcadd($totalMat, $totalOvh, 2), $totalSpbbLjt, 2), $totalLeftover, 2);
        $totalOutput   = PpicMasterService::decimal($agg['total_output'] ?? '0', 4);
        $avgHpp        = bccomp($totalOutput, '0.0000', 4) > 0 ? bcdiv($totalHpp, $totalOutput, 2) : '0.00';
        $fgItems       = $this->db->query("SELECT id, code, name FROM items WHERE item_type = 'FG' ORDER BY code ASC")->getResultArray();

        return [
            'kpis' => [
                'total_pro'                => (int) ($agg['total_pro_count'] ?? 0),
                'total_material'           => $totalMat,
                'total_overhead'           => $totalOvh,
                'total_spbb_lanjutan'      => $totalSpbbLjt,
                'total_leftover_deduction' => $totalLeftover,
                'total_hpp'                => $totalHpp,
                'total_output'             => $totalOutput,
                'avg_hpp_per_unit'         => $avgHpp,
            ],
            'pro_rows'  => $rows,
            'fg_items'  => $fgItems,
            'row_limit' => self::MAX_REPORT_ROWS,
            'truncated' => $truncated,
        ];
    }

    /** @return array<string, mixed> */
    public function getMaterialUsageReport(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        // Tanggal pemakaian mengikuti tanggal WO (selesai, mulai, atau dibuat),
        // bukan tanggal PRO dibuat, dan dihitung dalam zona WIB.
        $woDateExpr = "COALESCE(wo.completed_at, wo.started_at, wo.created_at)";

        [$dateFrom, $dateTo] = self::dateRange($filters);
        if ($dateFrom !== null) {
            $where[]  = "({$woDateExpr} AT TIME ZONE 'Asia/Jakarta')::date >= ?";
            $params[] = $dateFrom;
        }
        if ($dateTo !== null) {
            $where[]  = "({$woDateExpr} AT TIME ZONE 'Asia/Jakarta')::date <= ?";
            $params[] = $dateTo;
        }
        $woType = self::enumFilter($filters, 'wo_type', 'Tahap WO', ['L1', 'L2', 'L3', 'QC']);
        if ($woType !== null) {
            $where[]  = 'wo.wo_type = ?';
            $params[] = $woType;
        }
        $itemType = self::enumFilter($filters, 'item_type', 'Jenis item', ['RM', 'JASA', 'QC_CONSUMABLE']);
        if ($itemType !== null) {
            $where[]  = 'wbs.item_type_snapshot = ?';
            $params[] = $itemType;
        }
        if (trim((string) ($filters['q'] ?? '')) !== '') {
            $like     = self::likePattern((string) $filters['q']);
            $where[]  = "(wo.wo_number ILIKE ? ESCAPE '\\' OR po.pro_number ILIKE ? ESCAPE '\\' OR i.code ILIKE ? ESCAPE '\\' OR i.name ILIKE ? ESCAPE '\\')";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql  = implode(' AND ', $where);
        $fetchRows = self::MAX_REPORT_ROWS + 1;
        $fromSql   = <<<SQL
            FROM wo_bom_snapshots wbs
            INNER JOIN work_orders wo ON wo.id = wbs.work_order_id
            INNER JOIN production_orders po ON po.id = wo.pro_id
            INNER JOIN items fg ON fg.id = po.item_fg_id
            INNER JOIN items i ON i.id = wbs.item_id
            INNER JOIN units u ON u.id = i.unit_id
            WHERE {$whereSql}
            SQL;

        $rows = $this->db->query(
            <<<SQL
            SELECT wbs.*, wo.wo_number, wo.wo_type, wo.level_name,
                   {$woDateExpr} AS wo_date,
                   po.pro_number, po.created_at AS pro_date,
                   fg.code AS fg_code, fg.name AS fg_name,
                   i.code AS item_code, i.name AS item_name, u.code AS unit_code
            {$fromSql}
            ORDER BY wo_date DESC, wo.id ASC, wbs.item_type_snapshot ASC, i.code ASC
            LIMIT {$fetchRows}
            SQL,
            $params
        )->getResultArray();

        $truncated = count($rows) > self::MAX_REPORT_ROWS;
        if ($truncated) {
            $rows = array_slice($rows, 0, self::MAX_REPORT_ROWS);
        }

        // Biaya bahan QC (QC_CONSUMABLE) dipisah dari bahan baku RM, dan
        // sisa WH-PROD hanya dari RM. KPI dari seluruh data terfilter.
        $agg = $this->db->query(
            <<<SQL
            SELECT COUNT(*) AS total_rows_count,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'RM' THEN wbs.subtotal_cost ELSE 0 END), 0) AS total_rm_cost,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'JASA' THEN wbs.subtotal_cost ELSE 0 END), 0) AS total_jasa_cost,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'QC_CONSUMABLE' THEN wbs.subtotal_cost ELSE 0 END), 0) AS total_qc_cost,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'RM' THEN wbs.qty_from_wh_prod ELSE 0 END), 0) AS total_wh_prod,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'RM' THEN wbs.qty_leftover ELSE 0 END), 0) AS total_leftover
            {$fromSql}
            SQL,
            $params
        )->getRowArray() ?? [];

        return [
            'kpis' => [
                'total_rows'      => (int) ($agg['total_rows_count'] ?? 0),
                'total_rm_cost'   => PpicMasterService::decimal($agg['total_rm_cost'] ?? '0', 2),
                'total_jasa_cost' => PpicMasterService::decimal($agg['total_jasa_cost'] ?? '0', 2),
                'total_qc_cost'   => PpicMasterService::decimal($agg['total_qc_cost'] ?? '0', 2),
                'total_wh_prod'   => PpicMasterService::decimal($agg['total_wh_prod'] ?? '0', 4),
                'total_leftover'  => PpicMasterService::decimal($agg['total_leftover'] ?? '0', 4),
            ],
            'rows'      => $rows,
            'row_limit' => self::MAX_REPORT_ROWS,
            'truncated' => $truncated,
        ];
    }
}
