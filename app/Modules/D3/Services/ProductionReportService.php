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

        $validStart = self::dateFilter(['date_from' => $startDate], 'date_from', 'Tanggal mulai');
        $validEnd   = self::dateFilter(['date_to' => $endDate], 'date_to', 'Tanggal akhir');
        if ($validStart !== null && $validEnd !== null && $validStart > $validEnd) {
            throw DomainValidationException::unprocessable(
                'VAL-116',
                'Tanggal mulai tidak boleh lebih besar dari tanggal akhir.',
                ['start_date' => ['Tanggal mulai tidak boleh lebih besar dari tanggal akhir.']]
            );
        }

        $report = $this->getProductionHppReport([
            'date_from'  => $startDate,
            'date_to'    => $endDate,
            'item_fg_id' => $itemFgId ? (string) $itemFgId : '',
        ]);
        $snapshot = $this->getSnapshotSummary($startDate, $endDate, $itemFgId);
        $kpis     = $report['kpis'];

        $totalMaterial = PpicMasterService::decimal($kpis['total_material'] ?? '0', 2);
        $totalRecipe   = PpicMasterService::decimal($snapshot['total_hpp_recipe'] ?? '0', 2);
        if ((int) ($snapshot['snapshot_rows'] ?? 0) === 0) {
            $totalRecipe = $totalMaterial;
        }
        if (bccomp($totalRecipe, $totalMaterial, 2) > 0) {
            $totalRecipe = $totalMaterial;
        }
        $totalReserveUsed = bcsub($totalMaterial, $totalRecipe, 2);
        if (bccomp($totalReserveUsed, '0.00', 2) < 0) {
            $totalReserveUsed = '0.00';
        }

        $breakdown = [];
        foreach ($report['pro_rows'] as $row) {
            $breakdown[] = [
                'pro_id'     => (int) $row['id'],
                'pro_number' => (string) $row['pro_number'],
                'pro_type'   => (string) $row['pro_type'],
                'total_hpp'  => PpicMasterService::decimal($row['total_hpp'] ?? $row['effective_total_hpp'] ?? '0', 2),
            ];
        }

        return [
            'period'                         => ['start' => $startDate, 'end' => $endDate],
            'start_date'                     => $startDate,
            'end_date'                       => $endDate,
            'item_fg_id'                     => $itemFgId,
            'total_qty_recipe'               => PpicMasterService::decimal($snapshot['total_qty_recipe'] ?? '0', 4),
            'total_qty_reserve'              => PpicMasterService::decimal($snapshot['total_qty_reserve'] ?? '0', 4),
            'total_qty_reserve_used'         => PpicMasterService::decimal($snapshot['total_qty_reserve_used'] ?? '0', 4),
            'total_qty_required'             => PpicMasterService::decimal($snapshot['total_qty_required'] ?? '0', 4),
            'total_qty_recipe_qc'            => PpicMasterService::decimal($snapshot['total_qty_recipe_qc'] ?? '0', 4),
            'total_qty_consumed_qc'          => PpicMasterService::decimal($snapshot['total_qty_consumed_qc'] ?? '0', 4),
            'total_qty_leftover_qc'          => PpicMasterService::decimal($snapshot['total_qty_leftover_qc'] ?? '0', 4),
            'total_hpp_qc'                   => PpicMasterService::decimal($snapshot['total_hpp_qc'] ?? '0', 2),
            'total_hpp_recipe'               => $totalRecipe,
            'total_hpp_reserve_used'         => $totalReserveUsed,
            'total_hpp_material'             => $totalMaterial,
            'total_hpp_overhead_jasa'        => PpicMasterService::decimal($kpis['total_overhead'] ?? '0', 2),
            'total_hpp_spbb_lanjutan'        => PpicMasterService::decimal($kpis['total_spbb_lanjutan'] ?? '0', 2),
            'total_hpp_leftover_deduction'   => PpicMasterService::decimal($kpis['total_leftover_deduction'] ?? '0', 2),
            'total_hpp_net'                  => PpicMasterService::decimal($kpis['total_hpp'] ?? '0', 2),
            'breakdown_by_pro'               => $breakdown,
            'summary'                        => $kpis,
            'rows'                           => $report['pro_rows'],
            'row_limit'                      => $report['row_limit'],
            'truncated'                      => $report['truncated'],
        ];
    }

    /** @return array<string, mixed> */
    private function getSnapshotSummary(string $startDate, string $endDate, ?int $itemFgId): array
    {
        $where  = ["wbs.item_type_snapshot IN ('RM', 'QC_CONSUMABLE')"];
        $params = [];

        if (trim($startDate) !== '') {
            $where[]  = "(po.created_at AT TIME ZONE 'Asia/Jakarta')::date >= ?";
            $params[] = $startDate;
        }
        if (trim($endDate) !== '') {
            $where[]  = "(po.created_at AT TIME ZONE 'Asia/Jakarta')::date <= ?";
            $params[] = $endDate;
        }
        if ($itemFgId !== null) {
            $where[]  = 'po.item_fg_id = ?';
            $params[] = $itemFgId;
        }

        $whereSql = implode(' AND ', $where);

        return $this->db->query(
            <<<SQL
            SELECT COUNT(*) FILTER (WHERE wbs.item_type_snapshot = 'RM') AS snapshot_rows,
                   COALESCE(SUM(wbs.qty_recipe) FILTER (WHERE wbs.item_type_snapshot = 'RM'), 0) AS total_qty_recipe,
                   COALESCE(SUM(wbs.qty_reserve) FILTER (WHERE wbs.item_type_snapshot = 'RM'), 0) AS total_qty_reserve,
                   COALESCE(SUM(wbs.qty_reserve_used) FILTER (WHERE wbs.item_type_snapshot = 'RM'), 0) AS total_qty_reserve_used,
                   COALESCE(SUM(wbs.qty_required) FILTER (WHERE wbs.item_type_snapshot = 'RM'), 0) AS total_qty_required,
                   COALESCE(SUM(wbs.qty_recipe * wbs.standard_cost_snapshot) FILTER (WHERE wbs.item_type_snapshot = 'RM'), 0) AS total_hpp_recipe,
                   COALESCE(SUM(wbs.qty_recipe) FILTER (WHERE wbs.item_type_snapshot = 'QC_CONSUMABLE'), 0) AS total_qty_recipe_qc,
                   COALESCE(SUM(wbs.qty_consumed) FILTER (WHERE wbs.item_type_snapshot = 'QC_CONSUMABLE'), 0) AS total_qty_consumed_qc,
                   COALESCE(SUM(wbs.qty_leftover) FILTER (WHERE wbs.item_type_snapshot = 'QC_CONSUMABLE'), 0) AS total_qty_leftover_qc,
                   COALESCE(SUM(wbs.subtotal_cost) FILTER (WHERE wbs.item_type_snapshot = 'QC_CONSUMABLE'), 0) AS total_hpp_qc
            FROM wo_bom_snapshots wbs
            INNER JOIN work_orders wo ON wo.id = wbs.work_order_id
            INNER JOIN production_orders po ON po.id = wo.pro_id
            WHERE {$whereSql}
            SQL,
            $params
        )->getRowArray() ?? [];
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
        if (trim((string) ($filters['pro_number'] ?? '')) !== '') {
            $where[]  = 'UPPER(po.pro_number) = UPPER(?)';
            $params[] = trim((string) $filters['pro_number']);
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
                SELECT qty_produced, qty_good, qty_reject, qty_rework, variance_reason AS result_variance_reason, total_hpp_snapshot, hpp_per_unit_snapshot, status
                FROM pro_results
                WHERE pro_id = po.id
                ORDER BY id DESC
                LIMIT 1
            ) pr ON true
            SQL;

        $rows = $this->db->query(
            <<<SQL
            SELECT po.id, po.pro_number, po.batch_number, po.pro_type, po.qty_target, po.status,
                   po.total_hpp_material, po.total_hpp_overhead,
                   po.total_hpp_spbb_lanjutan, po.total_hpp_leftover_deduction,
                   po.total_hpp, po.hpp_per_unit, po.created_at,
                   i.code AS item_code, i.name AS item_name,
                   COALESCE(pr.qty_produced, 0) AS qty_produced,
                   COALESCE(pr.qty_good, pr.qty_produced, 0) AS qty_good,
                   COALESCE(pr.qty_reject, 0) AS qty_reject,
                   COALESCE(pr.qty_rework, 0) AS qty_rework,
                   NULLIF(TRIM(CONCAT_WS(' | ',
                       CASE WHEN NULLIF(TRIM(COALESCE(pr.result_variance_reason, '')), '') IS NOT NULL
                            THEN 'Hasil PRO: ' || TRIM(pr.result_variance_reason) END,
                       (SELECT STRING_AGG(wo_n.wo_type || ': ' || TRIM(wo_n.execution_notes), ' | ' ORDER BY wo_n.wo_type)
                        FROM work_orders wo_n
                        WHERE wo_n.pro_id = po.id
                          AND NULLIF(TRIM(COALESCE(wo_n.execution_notes, '')), '') IS NOT NULL),
                       (SELECT STRING_AGG(wo_s.wo_type || ' ' || si.name || ': ' || TRIM(s.variance_reason), ' | ' ORDER BY wo_s.wo_type, si.code)
                        FROM wo_bom_snapshots s
                        INNER JOIN work_orders wo_s ON wo_s.id = s.work_order_id
                        INNER JOIN items si ON si.id = s.item_id
                        WHERE wo_s.pro_id = po.id
                          AND NULLIF(TRIM(COALESCE(s.variance_reason, '')), '') IS NOT NULL)
                   )), '') AS variance_reason,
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
            GROUP BY po.id, i.code, i.name, pr.qty_produced, pr.qty_good, pr.qty_reject, pr.qty_rework, pr.result_variance_reason, pr.total_hpp_snapshot, pr.hpp_per_unit_snapshot, pr.status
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
                   COALESCE(SUM(COALESCE(pr.qty_good, pr.qty_produced, 0)), 0) AS total_output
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
        $woType = self::enumFilter($filters, 'wo_type', 'Tahap WO', ['L1', 'L2', 'L3']);
        if ($woType !== null) {
            $where[]  = 'wo.wo_type = ?';
            $params[] = $woType;
        }
        $itemType = self::enumFilter($filters, 'item_type', 'Jenis item', ['RM', 'JASA', 'QC_CONSUMABLE']);
        if ($itemType !== null) {
            $where[]  = 'wbs.item_type_snapshot = ?';
            $params[] = $itemType;
        }
        if (trim((string) ($filters['pro_number'] ?? '')) !== '') {
            $where[]  = 'UPPER(po.pro_number) = UPPER(?)';
            $params[] = trim((string) $filters['pro_number']);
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
            SELECT wbs.*, wo.wo_number, wo.wo_type, wo.level_name, wo.execution_notes AS wo_execution_notes,
                   {$woDateExpr} AS wo_date,
                   po.id AS pro_id, po.pro_number, po.batch_number, po.created_at AS pro_date,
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

        // Sisa WH-PROD hanya dari RM. KPI dari seluruh data terfilter.
        $agg = $this->db->query(
            <<<SQL
            SELECT COUNT(*) AS total_rows_count,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'RM' THEN wbs.subtotal_cost ELSE 0 END), 0) AS total_rm_cost,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'JASA' THEN wbs.subtotal_cost ELSE 0 END), 0) AS total_jasa_cost,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'QC_CONSUMABLE' THEN wbs.subtotal_cost ELSE 0 END), 0) AS total_qc_cost,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'QC_CONSUMABLE' THEN wbs.qty_recipe ELSE 0 END), 0) AS total_qc_qty_recipe,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'QC_CONSUMABLE' THEN wbs.qty_consumed ELSE 0 END), 0) AS total_qc_qty_consumed,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'QC_CONSUMABLE' THEN wbs.qty_leftover ELSE 0 END), 0) AS total_qc_qty_leftover,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'RM' THEN wbs.qty_recipe ELSE 0 END), 0) AS total_rm_qty_recipe,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'RM' THEN wbs.qty_reserve ELSE 0 END), 0) AS total_rm_qty_reserve,
                   COALESCE(SUM(CASE WHEN wbs.item_type_snapshot = 'RM' THEN wbs.qty_reserve_used ELSE 0 END), 0) AS total_rm_qty_reserve_used,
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
                'total_qc_cost' => PpicMasterService::decimal($agg['total_qc_cost'] ?? '0', 2),
                'total_qc_qty_recipe' => PpicMasterService::decimal($agg['total_qc_qty_recipe'] ?? '0', 4),
                'total_qc_qty_consumed' => PpicMasterService::decimal($agg['total_qc_qty_consumed'] ?? '0', 4),
                'total_qc_qty_leftover' => PpicMasterService::decimal($agg['total_qc_qty_leftover'] ?? '0', 4),
                'total_rm_qty_recipe' => PpicMasterService::decimal($agg['total_rm_qty_recipe'] ?? '0', 4),
                'total_rm_qty_reserve' => PpicMasterService::decimal($agg['total_rm_qty_reserve'] ?? '0', 4),
                'total_rm_qty_reserve_used' => PpicMasterService::decimal($agg['total_rm_qty_reserve_used'] ?? '0', 4),
                'total_wh_prod'   => PpicMasterService::decimal($agg['total_wh_prod'] ?? '0', 4),
                'total_leftover'  => PpicMasterService::decimal($agg['total_leftover'] ?? '0', 4),
            ],
            'rows'      => $rows,
            'row_limit' => self::MAX_REPORT_ROWS,
            'truncated' => $truncated,
        ];
    }
}
