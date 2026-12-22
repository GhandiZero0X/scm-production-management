<?php

declare(strict_types=1);

namespace App\Models\D4;

use CodeIgniter\Model;
use DateTimeImmutable;
use DateTimeZone;

class WoQcInspectionModel extends Model
{
    protected $table            = 'wo_qc_inspections';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'inspection_number',
        'pro_id',
        'work_order_id',
        'wo_type',
        'check_sequence',
        'result_status',
        'notes',
        'inspector_id',
        'inspected_at',
        'qty_inspected',
        'qty_good',
        'qty_reject',
        'qty_rework',
        'sample_weight_min_g',
        'sample_weight_avg_g',
        'variance_reason',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * Pratinjau nomor QCI berikutnya tanpa memutasi document_sequences.
     */
    public function previewNextQciNumber(?string $periodYm = null): string
    {
        $nowWib = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $ym     = $periodYm ?? $nowWib->format('Ym');

        $seqRow = $this->db->table('document_sequences')
            ->select('last_number')
            ->where('doc_type', 'QCI')
            ->where('period_ym', $ym)
            ->get()
            ->getRowArray();

        $nextNumber = ((int) ($seqRow['last_number'] ?? 0)) + 1;

        return sprintf('QCI-%s-%04d', $ym, $nextNumber);
    }
}
