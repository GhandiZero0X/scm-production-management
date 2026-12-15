<?php

namespace App\Models\D4;

use CodeIgniter\Model;

class WorkOrderModel extends Model
{
    protected $table            = 'work_orders';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'pro_id',
        'wo_number',
        'wo_type',
        'level_name',
        'status',
        'qc_status',
        'qty_target',
        'qty_output',
        'overhead_rate_snapshot',
        'hpp_material_snapshot',
        'hpp_overhead_snapshot',
        'hpp_level_total',
        'started_at',
        'completed_at',
        'operator_name',
        'execution_notes',
        'released_by',
        'released_at',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = false;

    public const LINE_WO_TYPES = ['L1', 'L2', 'L3'];

    /**
     * Ambil daftar Work Order lini L1, L2, L3 yang belum LULUS (PENDING) untuk daftar input inspeksi.
     * WO yang sudah LULUS bersifat final dan tidak muncul lagi di daftar input.
     *
     * @return list<array<string, mixed>>
     */
    public function getLineWorkOrdersForSelection(bool $onlyPending = true): array
    {
        $builder = $this->db->table('work_orders wo')
            ->select([
                'wo.id',
                'wo.pro_id',
                'wo.wo_number',
                'wo.wo_type',
                'wo.level_name',
                'wo.status',
                'wo.qc_status',
                'wo.qty_target',
                'wo.qty_output',
                'pro.pro_number',
                'pro.pro_type',
                'pro.status AS pro_status',
                'fg.code AS fg_code',
                'fg.name AS fg_name',
                'COALESCE(qci_agg.max_seq, 0) AS last_seq',
            ])
            ->join('production_orders pro', 'pro.id = wo.pro_id')
            ->join('items fg', 'fg.id = pro.item_fg_id')
            ->join(
                '(SELECT work_order_id, MAX(check_sequence) AS max_seq FROM wo_qc_inspections GROUP BY work_order_id) qci_agg',
                'qci_agg.work_order_id = wo.id',
                'left'
            )
            ->whereIn('wo.wo_type', self::LINE_WO_TYPES);

        if ($onlyPending) {
            $builder->where('wo.qc_status', 'PENDING');
        } else {
            $builder->where('wo.qc_status <>', 'LULUS');
        }

        $rows = $builder
            ->orderBy('wo.pro_id', 'DESC')
            ->orderBy("CASE wo.wo_type WHEN 'L1' THEN 1 WHEN 'L2' THEN 2 WHEN 'L3' THEN 3 ELSE 4 END", '', false)
            ->get()
            ->getResultArray();

        $consumablesByPro = $this->getQcConsumablesByPro();
        $lastDetailsByWo  = $this->getLastInspectionDetailsByWo();

        $result = [];
        foreach ($rows as $row) {
            $woId     = (int) $row['id'];
            $proId    = (int) $row['pro_id'];
            $result[] = [
                'id'             => $woId,
                'pro_id'         => $proId,
                'wo_number'      => (string) $row['wo_number'],
                'wo_type'        => (string) $row['wo_type'],
                'level_name'     => (string) $row['level_name'],
                'status'         => (string) $row['status'],
                'qc_status'      => (string) $row['qc_status'],
                'qty_target'     => (float) $row['qty_target'],
                'qty_output'     => (float) $row['qty_output'],
                'pro_number'     => (string) $row['pro_number'],
                'pro_type'       => (string) $row['pro_type'],
                'pro_status'     => (string) $row['pro_status'],
                'fg_code'        => (string) $row['fg_code'],
                'fg_name'        => (string) $row['fg_name'],
                'next_seq'       => ((int) $row['last_seq']) + 1,
                'qc_consumables' => $consumablesByPro[$proId] ?? [],
                'last_details'   => $lastDetailsByWo[$woId] ?? [],
            ];
        }

        return $result;
    }

    /**
     * Ambil satu Work Order lini (L1/L2/L3) beserta detail PRO dan Item FG.
     *
     * @return array<string, mixed>|null
     */
    public function findLineWorkOrderWithPro(int $workOrderId): ?array
    {
        $row = $this->db->table('work_orders wo')
            ->select([
                'wo.*',
                'pro.pro_number',
                'pro.pro_type',
                'pro.status AS pro_status',
                'fg.code AS fg_code',
                'fg.name AS fg_name',
                'COALESCE(qci_agg.max_seq, 0) AS last_seq',
            ])
            ->join('production_orders pro', 'pro.id = wo.pro_id')
            ->join('items fg', 'fg.id = pro.item_fg_id')
            ->join(
                '(SELECT work_order_id, MAX(check_sequence) AS max_seq FROM wo_qc_inspections GROUP BY work_order_id) qci_agg',
                'qci_agg.work_order_id = wo.id',
                'left'
            )
            ->where('wo.id', $workOrderId)
            ->whereIn('wo.wo_type', self::LINE_WO_TYPES)
            ->get()
            ->getRowArray();

        if (! $row) {
            return null;
        }

        $consumablesByPro = $this->getQcConsumablesByPro();
        $lastDetailsByWo  = $this->getLastInspectionDetailsByWo();
        $woId             = (int) $row['id'];
        $proId            = (int) $row['pro_id'];

        return [
            'id'             => $woId,
            'pro_id'         => $proId,
            'wo_number'      => (string) $row['wo_number'],
            'wo_type'        => (string) $row['wo_type'],
            'level_name'     => (string) $row['level_name'],
            'status'         => (string) $row['status'],
            'qc_status'      => (string) $row['qc_status'],
            'qty_target'     => (float) $row['qty_target'],
            'qty_output'     => (float) $row['qty_output'],
            'pro_number'     => (string) $row['pro_number'],
            'pro_type'       => (string) $row['pro_type'],
            'pro_status'     => (string) $row['pro_status'],
            'fg_code'        => (string) $row['fg_code'],
            'fg_name'        => (string) $row['fg_name'],
            'next_seq'       => ((int) $row['last_seq']) + 1,
            'qc_consumables' => $consumablesByPro[$proId] ?? [],
            'last_details'   => $lastDetailsByWo[$woId] ?? [],
        ];
    }

    /**
     * Ambil daftar antrean Work Order lini L1–L3 yang berstatus TIDAK_LULUS dan perlu inspeksi ulang.
     *
     * @return list<array<string, mixed>>
     */
    public function getRecheckQueue(): array
    {
        $sql = <<<'SQL'
            SELECT
                wo.id AS work_order_id,
                wo.wo_number,
                wo.wo_type,
                wo.level_name,
                wo.status AS wo_status,
                wo.qc_status,
                pro.id AS pro_id,
                pro.pro_number,
                fg.code AS fg_code,
                fg.name AS fg_name,
                last_qci.id AS last_qci_id,
                last_qci.inspection_number AS last_qci_number,
                last_qci.check_sequence AS last_check_sequence,
                last_qci.notes AS last_notes,
                last_qci.inspected_at AS last_inspected_at
            FROM work_orders wo
            INNER JOIN production_orders pro ON pro.id = wo.pro_id
            INNER JOIN items fg ON fg.id = pro.item_fg_id
            LEFT JOIN LATERAL (
                SELECT qci.id, qci.inspection_number, qci.check_sequence, qci.notes, qci.inspected_at
                FROM wo_qc_inspections qci
                WHERE qci.work_order_id = wo.id
                ORDER BY qci.check_sequence DESC
                LIMIT 1
            ) last_qci ON true
            WHERE wo.wo_type IN ('L1', 'L2', 'L3')
              AND wo.qc_status = 'TIDAK_LULUS'
            ORDER BY last_qci.inspected_at DESC NULLS LAST, wo.id DESC
        SQL;

        $rows   = $this->db->query($sql)->getResultArray();
        $result = [];

        foreach ($rows as $row) {
            $lastSeq  = (int) ($row['last_check_sequence'] ?? 0);
            $result[] = [
                'work_order_id'       => (int) $row['work_order_id'],
                'wo_number'           => (string) $row['wo_number'],
                'wo_type'             => (string) $row['wo_type'],
                'level_name'          => (string) $row['level_name'],
                'wo_status'           => (string) $row['wo_status'],
                'qc_status'           => (string) $row['qc_status'],
                'pro_id'              => (int) $row['pro_id'],
                'pro_number'          => (string) $row['pro_number'],
                'fg_code'             => (string) $row['fg_code'],
                'fg_name'             => (string) $row['fg_name'],
                'last_qci_number'     => (string) ($row['last_qci_number'] ?? '-'),
                'last_check_sequence' => $lastSeq > 0 ? $lastSeq : 1,
                'next_check_sequence' => $lastSeq + 1,
                'last_notes'          => (string) ($row['last_notes'] ?? 'Parameter wajib tidak memenuhi standar.'),
                'last_inspected_at'   => $row['last_inspected_at'],
            ];
        }

        return $result;
    }

    /**
     * Hitung jumlah WO lini (L1–L3) yang masih PENDING atau TIDAK_LULUS untuk badge sidebar.
     */
    public function countPendingLineQc(): int
    {
        return (int) $this->whereIn('wo_type', self::LINE_WO_TYPES)
            ->whereIn('qc_status', ['PENDING', 'TIDAK_LULUS'])
            ->countAllResults();
    }

    /**
     * Ambil daftar kebutuhan consumable WO-QC per PRO dari wo_qc_requirements.
     *
     * @return array<int, list<array{item_code: string, item_name: string, qty: float, unit_code: string}>>
     */
    private function getQcConsumablesByPro(): array
    {
        $rows = $this->db->table('wo_qc_requirements wqr')
            ->select([
                'wo.pro_id',
                'i.code AS item_code',
                'i.name AS item_name',
                'wqr.qty_required',
                'u.code AS unit_code',
            ])
            ->join('work_orders wo', 'wo.id = wqr.work_order_id')
            ->join('items i', 'i.id = wqr.item_id')
            ->join('units u', 'u.id = i.unit_id')
            ->orderBy('wo.pro_id', 'ASC')
            ->orderBy('wqr.id', 'ASC')
            ->get()
            ->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $proId             = (int) $row['pro_id'];
            $grouped[$proId][] = [
                'item_code' => (string) $row['item_code'],
                'item_name' => (string) $row['item_name'],
                'qty'       => (float) $row['qty_required'],
                'unit_code' => (string) $row['unit_code'],
            ];
        }

        return $grouped;
    }

    /**
     * Ambil rincian parameter dari inspeksi terakhir per work_order_id (untuk referensi / prefill re-check).
     *
     * @return array<int, array<int, array{measured_value: ?string, result_label: string, notes: string}>>
     */
    private function getLastInspectionDetailsByWo(): array
    {
        $sql = <<<'SQL'
            SELECT
                last_qci.work_order_id,
                det.qc_parameter_id,
                det.measured_value,
                det.result_label,
                det.notes
            FROM (
                SELECT DISTINCT ON (work_order_id) id, work_order_id
                FROM wo_qc_inspections
                WHERE wo_type IN ('L1', 'L2', 'L3')
                ORDER BY work_order_id, check_sequence DESC
            ) last_qci
            INNER JOIN wo_qc_inspection_details det ON det.wo_qc_inspection_id = last_qci.id
        SQL;

        $rows = $this->db->query($sql)->getResultArray();
        $map  = [];
        foreach ($rows as $row) {
            $woId                  = (int) $row['work_order_id'];
            $paramId               = (int) $row['qc_parameter_id'];
            $map[$woId][$paramId]  = [
                'measured_value' => $row['measured_value'] !== null ? (string) $row['measured_value'] : null,
                'result_label'   => (string) $row['result_label'],
                'notes'          => (string) ($row['notes'] ?? ''),
            ];
        }

        return $map;
    }
}
