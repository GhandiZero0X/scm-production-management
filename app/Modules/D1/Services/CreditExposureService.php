<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Libraries\AppClock;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

class CreditExposureService
{
    public const ACTIVE_SO_STATUSES = [
        'Submitted',
        'Pending Approval',
        'Approved',
        'Partially Delivered',
    ];

    public const CREDIT_LIMIT_ROLES = [
        'manajemen',
    ];

    /**
     * Role yang berhak membuat, mengubah, dan mengakhiri Credit Limit Sementara.
     * (Manager Sales/SO dan Direksi/Manajemen Pimpinan)
     */
    public const TEMP_CREDIT_LIMIT_ROLES = [
        'manager_sales',
        'manajemen',
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Fungsi murni penentuan status dan nilai limit kredit efektif (Asia/Jakarta, inklusif).
     *
     * @param array<string, mixed> $customerRow
     * @return array{
     *   normal_limit: string,
     *   effective_limit: string,
     *   temp_credit_limit: ?string,
     *   temp_limit_start: ?string,
     *   temp_limit_end: ?string,
     *   temp_limit_reason: ?string,
     *   temp_limit_set_by: ?int,
     *   temp_limit_set_at: ?string,
     *   temp_limit_status: string,
     *   temp_limit_status_label: string,
     *   is_temp_active: bool
     * }
     */
    public static function resolveEffectiveCreditLimit(array $customerRow, ?string $todayYmd = null): array
    {
        $today       = $todayYmd !== null && trim($todayYmd) !== '' ? trim($todayYmd) : AppClock::todayWib();
        $normalLimit = bcadd((string) ($customerRow['credit_limit'] ?? '0'), '0', 2);

        $tempRaw   = $customerRow['temp_credit_limit'] ?? null;
        $tempStart = isset($customerRow['temp_limit_start']) && trim((string) $customerRow['temp_limit_start']) !== ''
            ? substr(trim((string) $customerRow['temp_limit_start']), 0, 10)
            : null;
        $tempEnd   = isset($customerRow['temp_limit_end']) && trim((string) $customerRow['temp_limit_end']) !== ''
            ? substr(trim((string) $customerRow['temp_limit_end']), 0, 10)
            : null;
        $tempReason = isset($customerRow['temp_limit_reason']) && trim((string) $customerRow['temp_limit_reason']) !== ''
            ? trim((string) $customerRow['temp_limit_reason'])
            : null;
        $tempSetBy = isset($customerRow['temp_limit_set_by']) && $customerRow['temp_limit_set_by'] !== null
            ? (int) $customerRow['temp_limit_set_by']
            : null;
        $tempSetAt = isset($customerRow['temp_limit_set_at']) && $customerRow['temp_limit_set_at'] !== null
            ? (string) $customerRow['temp_limit_set_at']
            : null;

        $tempLimit = ($tempRaw !== null && is_numeric((string) $tempRaw))
            ? bcadd((string) $tempRaw, '0', 2)
            : null;

        $status      = 'NONE';
        $statusLabel = '';
        $isActive    = false;
        $effective   = $normalLimit;

        if ($tempLimit !== null && $tempStart !== null && $tempEnd !== null) {
            if ($today < $tempStart) {
                $status      = 'TERJADWAL';
                $statusLabel = 'Terjadwal';
            } elseif ($today >= $tempStart && $today <= $tempEnd) {
                $status      = 'AKTIF';
                $statusLabel = 'Aktif';
                $isActive    = true;
                $effective   = $tempLimit;
            } else {
                $status      = 'BERAKHIR';
                $statusLabel = 'Berakhir';
            }
        }

        return [
            'normal_limit'            => $normalLimit,
            'effective_limit'         => $effective,
            'temp_credit_limit'       => $tempLimit,
            'temp_limit_start'        => $tempStart,
            'temp_limit_end'          => $tempEnd,
            'temp_limit_reason'       => $tempReason,
            'temp_limit_set_by'       => $tempSetBy,
            'temp_limit_set_at'       => $tempSetAt,
            'temp_limit_status'       => $status,
            'temp_limit_status_label' => $statusLabel,
            'is_temp_active'          => $isActive,
        ];
    }

    /**
     * Ambil batas kredit efektif customer pada tanggal hari ini (zona waktu Asia/Jakarta, inklusif).
     * Jika hari ini berada di antara temp_limit_start dan temp_limit_end, pakai temp_credit_limit.
     * Selain itu pakai credit_limit normal.
     */
    public function getEffectiveCreditLimit(int $customerId, ?string $todayYmd = null): string
    {
        if ($customerId <= 0) {
            return '0.00';
        }

        $hasTempCols = $this->db->fieldExists('temp_credit_limit', 'customers');
        $sql = $hasTempCols
            ? 'SELECT credit_limit, temp_credit_limit, temp_limit_start, temp_limit_end, temp_limit_reason, temp_limit_set_by, temp_limit_set_at FROM customers WHERE id = ? LIMIT 1'
            : 'SELECT credit_limit FROM customers WHERE id = ? LIMIT 1';

        $row = $this->db->query($sql, [$customerId])->getRowArray();
        if (! is_array($row)) {
            return '0.00';
        }

        return self::resolveEffectiveCreditLimit($row, $todayYmd)['effective_limit'];
    }

    /**
     * Kunci baris customer di dalam transaksi database agar dua draft SO
     * tidak memakai limit yang sama secara bersamaan.
     *
     * @return array<string, mixed>|null
     */
    public function lockCustomerForUpdate(int $customerId): ?array
    {
        $hasTempCols = $this->db->fieldExists('temp_credit_limit', 'customers');
        $cols = $hasTempCols
            ? 'id, code, name, credit_limit, payment_term_days, temp_credit_limit, temp_limit_start, temp_limit_end, temp_limit_reason, temp_limit_set_by, temp_limit_set_at, is_active'
            : 'id, code, name, credit_limit, payment_term_days, is_active';

        $row = $this->db->query(
            "SELECT {$cols} FROM customers WHERE id = ? FOR UPDATE",
            [$customerId]
        )->getRowArray();

        return is_array($row) ? $row : null;
    }

    /**
     * Fungsi murni perhitungan limit, tersedia, kurang, dan opsi penyelesaian.
     * Digunakan oleh runtime maupun unit test skenario a/b/c.
     *
     * @return array<string, mixed>
     */
    public static function computeCreditDecision(
        string $creditLimit,
        string $unpaidDoExposure,
        string $openSoExposure,
        string $orderNetAmount,
        string $confirmedDpAmount = '0.00'
    ): array {
        $limit   = bcadd($creditLimit, '0', 2);
        $piutang = bcadd($unpaidDoExposure, '0', 2);
        $openSo  = bcadd($openSoExposure, '0', 2);
        $net     = bcadd($orderNetAmount, '0', 2);
        $dp      = bccomp($confirmedDpAmount, '0.00', 2) > 0 ? bcadd($confirmedDpAmount, '0', 2) : '0.00';

        // Eksposur berjalan = piutang (terkirim belum lunas) + open SO (sudah diajukan/approved belum terkirim, net DP)
        $exposure  = bcadd($piutang, $openSo, 2);
        $available = bcsub($limit, $exposure, 2);

        // DP mengurangi nilai SO yang memotong limit
        $effectiveOrder = bcsub($net, $dp, 2);
        if (bccomp($effectiveOrder, '0.00', 2) < 0) {
            $effectiveOrder = '0.00';
        }

        // Kekurangan limit berdasarkan nilai SO efektif dibanding limit tersedia
        $rawShortage    = bcsub($effectiveOrder, $available, 2);
        $shortageAmount = bccomp($rawShortage, '0.00', 2) > 0 ? $rawShortage : '0.00';
        $exceedsLimit   = bccomp($shortageAmount, '0.00', 2) > 0;

        // Kekurangan awal (sebelum DP) — dipakai untuk menentukan minimal DP saat belum bayar DP
        $rawInitialShortage = bcsub($net, $available, 2);
        $initialShortage    = bccomp($rawInitialShortage, '0.00', 2) > 0 ? $rawInitialShortage : '0.00';

        $projected = bcadd($exposure, $effectiveOrder, 2);

        $hasReceivables          = bccomp($piutang, '0.00', 2) > 0;
        $canLunasDulu            = $exceedsLimit && $hasReceivables && bccomp($piutang, $shortageAmount, 2) >= 0;
        $lunasDuluDisabledReason = null;
        if ($exceedsLimit && ! $canLunasDulu) {
            $lunasDuluDisabledReason = $hasReceivables
                ? 'Total piutang belum cukup untuk menutupi kekurangan limit. Gunakan opsi DP.'
                : 'Customer tidak memiliki piutang untuk dilunasi. Gunakan opsi DP.';
        }

        return [
            'credit_limit'               => $limit,
            'unpaid_do_exposure'         => $piutang,
            'open_so_exposure'           => $openSo,
            'credit_exposure'            => $exposure,
            'available_credit'           => $available,
            'order_net_amount'           => $net,
            'confirmed_dp_amount'        => $dp,
            'effective_order_amount'     => $effectiveOrder,
            'projected_exposure'         => $projected,
            'shortage_amount'            => $shortageAmount,
            'initial_shortage_amount'    => $initialShortage,
            'over_limit_amount'          => $shortageAmount,
            'exceeds_limit'              => $exceedsLimit,
            'has_receivables'            => $hasReceivables,
            'can_lunas_dulu'             => $canLunasDulu,
            'can_dp'                     => $exceedsLimit,
            'lunas_dulu_disabled_reason' => $lunasDuluDisabledReason,
            'required_guarantee_amount'  => $initialShortage,
        ];
    }

    /**
     * Ambil total DP berstatus CONFIRMED untuk satu Sales Order.
     */
    public function getConfirmedDpForSo(int $salesOrderId): string
    {
        if ($salesOrderId <= 0 || ! $this->db->tableExists('payment_confirmations')) {
            return '0.00';
        }

        $row = $this->db->query(
            "SELECT COALESCE(SUM(amount), 0) AS total_dp
             FROM payment_confirmations
             WHERE sales_order_id = ?
               AND payment_type = 'DP'
               AND status = 'CONFIRMED'",
            [$salesOrderId]
        )->getRowArray();

        return bcadd((string) ($row['total_dp'] ?? '0'), '0', 2);
    }

    /**
     * Daftar DO billable yang belum lunas (piutang customer).
     *
     * @return list<array<string, mixed>>
     */
    public function getUnpaidDos(int $customerId): array
    {
        $today = AppClock::todayWib();

        $rows = $this->db->query(
            "SELECT
                d.id,
                d.do_number,
                d.sales_order_id,
                so.so_number,
                d.payment_due_date,
                d.received_at,
                CASE
                    WHEN d.payment_due_date IS NOT NULL AND d.payment_due_date < ?::date
                    THEN (?::date - d.payment_due_date)
                    ELSE 0
                END AS days_overdue,
                COALESCE(SUM(doi.qty_delivered * soi.net_unit_price), 0) AS amount
             FROM delivery_orders d
             JOIN sales_orders so ON so.id = d.sales_order_id
             JOIN delivery_order_items doi ON doi.delivery_order_id = d.id
             JOIN sales_order_items soi ON soi.id = doi.sales_order_item_id
             WHERE so.customer_id = ?
               AND d.is_billable = TRUE
               AND d.payment_status = 'BELUM'
             GROUP BY d.id, d.do_number, d.sales_order_id, so.so_number, d.payment_due_date, d.received_at
             ORDER BY d.payment_due_date ASC NULLS LAST, d.id ASC",
            [$today, $today, $customerId]
        )->getResultArray();

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'id'               => (int) $r['id'],
                'do_number'        => (string) $r['do_number'],
                'sales_order_id'   => (int) $r['sales_order_id'],
                'so_number'        => (string) $r['so_number'],
                'payment_due_date' => $r['payment_due_date'] !== null ? (string) $r['payment_due_date'] : null,
                'received_at'      => $r['received_at'] !== null ? (string) $r['received_at'] : null,
                'days_overdue'     => max(0, (int) ($r['days_overdue'] ?? 0)),
                'amount'           => bcadd((string) ($r['amount'] ?? '0'), '0', 2),
            ];
        }

        return $result;
    }

    /**
     * Hitung ringkasan kredit, eksposur berjalan, dan tunggakan DO lewat jatuh tempo.
     * Draft tidak memotong limit. DP terkonfirmasi mengurangi eksposur open SO.
     *
     * @return array<string, mixed>
     */
    public function getCustomerSummary(int $customerId, ?int $excludeSalesOrderId = null): array
    {
        $hasTempCols = $this->db->fieldExists('temp_credit_limit', 'customers');
        $cols = $hasTempCols
            ? 'id, credit_limit, payment_term_days, temp_credit_limit, temp_limit_start, temp_limit_end, temp_limit_reason, temp_limit_set_by, temp_limit_set_at'
            : 'id, credit_limit, payment_term_days';

        $cust = $this->db->query(
            "SELECT {$cols} FROM customers WHERE id = ? LIMIT 1",
            [$customerId]
        )->getRowArray();

        if (! is_array($cust)) {
            return [
                'customer_id'             => $customerId,
                'credit_limit'            => '0.00',
                'normal_credit_limit'     => '0.00',
                'payment_term_days'       => 14,
                'unpaid_do_exposure'      => '0.00',
                'open_so_exposure'        => '0.00',
                'credit_exposure'         => '0.00',
                'available_credit'        => '0.00',
                'available_credit_display'=> '0.00',
                'arrears_amount'          => '0.00',
                'overdue_do_count'        => 0,
                'overdue_dos'             => [],
                'unpaid_dos'              => [],
                'temp_credit_limit'       => null,
                'temp_limit_start'        => null,
                'temp_limit_end'          => null,
                'temp_limit_reason'       => null,
                'temp_limit_set_by'       => null,
                'temp_limit_set_at'       => null,
                'temp_limit_status'       => 'NONE',
                'temp_limit_status_label' => '',
                'is_temp_active'          => false,
            ];
        }

        $unpaidDos = $this->getUnpaidDos($customerId);
        $unpaidDoExposure = '0.00';
        $arrearsAmount    = '0.00';
        $overdueDos       = [];

        foreach ($unpaidDos as $d) {
            $unpaidDoExposure = bcadd($unpaidDoExposure, $d['amount'], 2);
            if ($d['days_overdue'] > 0) {
                $arrearsAmount = bcadd($arrearsAmount, $d['amount'], 2);
                $overdueDos[]  = $d;
            }
        }

        // Sisa nilai item belum terkirim pada SO aktif (Draft tidak dihitung)
        // Dikurangi DP terkonfirmasi per SO agar DP mengurangi potongan limit SO tersebut.
        $hasPayConf = $this->db->tableExists('payment_confirmations');
        $dpSubquery = $hasPayConf
            ? "(SELECT COALESCE(SUM(pc.amount), 0) FROM payment_confirmations pc WHERE pc.sales_order_id = so.id AND pc.payment_type = 'DP' AND pc.status = 'CONFIRMED')"
            : '0';

        $openSoSql = "SELECT
                        so.id,
                        COALESCE(SUM(GREATEST(0, soi.qty_ordered - soi.qty_delivered) * soi.net_unit_price), 0) AS undelivered_amount,
                        {$dpSubquery} AS confirmed_dp
                      FROM sales_orders so
                      JOIN sales_order_items soi ON soi.sales_order_id = so.id
                      WHERE so.customer_id = ?
                        AND so.status IN ('Submitted', 'Pending Approval', 'Approved', 'Partially Delivered')";
        $openBinds = [$customerId];
        if ($excludeSalesOrderId !== null && $excludeSalesOrderId > 0) {
            $openSoSql  .= ' AND so.id <> ?';
            $openBinds[] = $excludeSalesOrderId;
        }
        $openSoSql .= ' GROUP BY so.id';

        $openRows = $this->db->query($openSoSql, $openBinds)->getResultArray();
        $openSoExposure = '0.00';
        foreach ($openRows as $r) {
            $undeliv = bcadd((string) ($r['undelivered_amount'] ?? '0'), '0', 2);
            $dp      = bcadd((string) ($r['confirmed_dp'] ?? '0'), '0', 2);
            $netOpen = bcsub($undeliv, $dp, 2);
            if (bccomp($netOpen, '0.00', 2) > 0) {
                $openSoExposure = bcadd($openSoExposure, $netOpen, 2);
            }
        }

        $limitInfo      = self::resolveEffectiveCreditLimit($cust);
        $limit          = $this->getEffectiveCreditLimit($customerId);
        $creditExposure = bcadd($unpaidDoExposure, $openSoExposure, 2);
        $available      = bcsub($limit, $creditExposure, 2);
        $availDisplay   = bccomp($available, '0.00', 2) > 0 ? $available : '0.00';

        return [
            'customer_id'              => $customerId,
            'credit_limit'             => $limit,
            'normal_credit_limit'      => $limitInfo['normal_limit'],
            'payment_term_days'        => (int) ($cust['payment_term_days'] ?? 14),
            'unpaid_do_exposure'       => $unpaidDoExposure,
            'open_so_exposure'         => $openSoExposure,
            'credit_exposure'          => $creditExposure,
            'available_credit'         => $available,
            'available_credit_display' => $availDisplay,
            'arrears_amount'           => $arrearsAmount,
            'overdue_do_count'         => count($overdueDos),
            'overdue_dos'              => $overdueDos,
            'unpaid_dos'               => $unpaidDos,
            'temp_credit_limit'        => $limitInfo['temp_credit_limit'],
            'temp_limit_start'         => $limitInfo['temp_limit_start'],
            'temp_limit_end'           => $limitInfo['temp_limit_end'],
            'temp_limit_reason'        => $limitInfo['temp_limit_reason'],
            'temp_limit_set_by'        => $limitInfo['temp_limit_set_by'],
            'temp_limit_set_at'        => $limitInfo['temp_limit_set_at'],
            'temp_limit_status'        => $limitInfo['temp_limit_status'],
            'temp_limit_status_label'  => $limitInfo['temp_limit_status_label'],
            'is_temp_active'           => $limitInfo['is_temp_active'],
        ];
    }

    /**
     * Evaluasi kondisi kredit untuk satu Sales Order.
     *
     * @return array<string, mixed>
     */
    public function evaluateForOrder(int $customerId, string $orderNetAmount, ?int $excludeSalesOrderId = null): array
    {
        $summary     = $this->getCustomerSummary($customerId, $excludeSalesOrderId);
        $confirmedDp = $excludeSalesOrderId !== null && $excludeSalesOrderId > 0
            ? $this->getConfirmedDpForSo($excludeSalesOrderId)
            : '0.00';

        $decision   = self::computeCreditDecision(
            $summary['credit_limit'],
            $summary['unpaid_do_exposure'],
            $summary['open_so_exposure'],
            $orderNetAmount,
            $confirmedDp
        );
        $arrears    = $summary['arrears_amount'];
        $hasArrears = bccomp($arrears, '0.00', 2) > 0;

        return array_merge($summary, $decision, [
            'has_arrears'            => $hasArrears,
            'requires_credit_option' => $decision['exceeds_limit'],
        ]);
    }

    /**
     * Status kesiapan Draft SO terkait limit/pembayaran untuk ditampilkan di Detail SO & Dashboard Sales.
     *
     * @param array<string, mixed> $so
     * @return array{state: string, label: string, shortage_amount: string, confirmed_dp_amount: string, available_credit: string, exceeds_limit: bool, can_lunas_dulu: bool, can_dp: bool, lunas_dulu_disabled_reason: ?string, unpaid_dos: list<array<string, mixed>>}
     */
    public function getDraftReadiness(array $so): array
    {
        $soId       = (int) ($so['id'] ?? 0);
        $customerId = (int) ($so['customer_id'] ?? 0);
        $netAmount  = (string) ($so['net_amount'] ?? '0.00');
        $status     = (string) ($so['status'] ?? 'Draft');
        $option     = strtoupper(trim((string) ($so['settlement_option'] ?? '')));

        if ($customerId <= 0) {
            return [
                'state'                      => 'NORMAL',
                'label'                      => '',
                'shortage_amount'            => '0.00',
                'confirmed_dp_amount'        => '0.00',
                'available_credit'           => '0.00',
                'exceeds_limit'              => false,
                'can_lunas_dulu'             => false,
                'can_dp'                     => false,
                'lunas_dulu_disabled_reason' => null,
                'unpaid_dos'                 => [],
            ];
        }

        $eval = $this->evaluateForOrder($customerId, $netAmount, $soId > 0 ? $soId : null);

        if ($status !== 'Draft') {
            return [
                'state'                      => 'NORMAL',
                'label'                      => '',
                'shortage_amount'            => $eval['shortage_amount'],
                'confirmed_dp_amount'        => $eval['confirmed_dp_amount'],
                'available_credit'           => $eval['available_credit'],
                'exceeds_limit'              => $eval['exceeds_limit'],
                'can_lunas_dulu'             => $eval['can_lunas_dulu'],
                'can_dp'                     => $eval['can_dp'],
                'lunas_dulu_disabled_reason' => $eval['lunas_dulu_disabled_reason'],
                'unpaid_dos'                 => $eval['unpaid_dos'],
            ];
        }

        if ($eval['exceeds_limit']) {
            $isDp = $option === 'JAMINAN';
            return [
                'state'                      => $isDp ? 'WAITING_DP' : 'WAITING_SETTLEMENT',
                'label'                      => $isDp ? 'Menunggu DP' : 'Menunggu pelunasan',
                'shortage_amount'            => $eval['shortage_amount'],
                'confirmed_dp_amount'        => $eval['confirmed_dp_amount'],
                'available_credit'           => $eval['available_credit'],
                'exceeds_limit'              => true,
                'can_lunas_dulu'             => $eval['can_lunas_dulu'],
                'can_dp'                     => $eval['can_dp'],
                'lunas_dulu_disabled_reason' => $eval['lunas_dulu_disabled_reason'],
                'unpaid_dos'                 => $eval['unpaid_dos'],
            ];
        }

        $wasCreditHeld = $option !== '' || bccomp((string) ($so['required_guarantee_amount'] ?? '0'), '0.00', 2) > 0;

        return [
            'state'                      => $wasCreditHeld ? 'READY' : 'NORMAL',
            'label'                      => $wasCreditHeld ? 'Siap dilanjutkan' : '',
            'shortage_amount'            => '0.00',
            'confirmed_dp_amount'        => $eval['confirmed_dp_amount'],
            'available_credit'           => $eval['available_credit'],
            'exceeds_limit'              => false,
            'can_lunas_dulu'             => false,
            'can_dp'                     => false,
            'lunas_dulu_disabled_reason' => null,
            'unpaid_dos'                 => $eval['unpaid_dos'],
        ];
    }
}
