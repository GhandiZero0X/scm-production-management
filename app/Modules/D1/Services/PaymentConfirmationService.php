<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Libraries\AppClock;
use App\Models\D1\PaymentConfirmationModel;
use App\Models\D1\SalesOrderModel;
use App\Models\D4\DeliveryOrderModel;
use App\Modules\D1\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Database;

class PaymentConfirmationService
{
    public const VALID_METHODS = ['TRANSFER', 'TUNAI', 'GIRO', 'LAINNYA'];
    public const MAX_PROOF_BYTES = 2097152; // 2 MB
    public const ALLOWED_PROOF_MIMES = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'application/pdf' => 'pdf',
    ];

    private BaseConnection $db;

    public function __construct(
        ?BaseConnection $db = null,
        private readonly PaymentConfirmationModel $model = new PaymentConfirmationModel(),
        private readonly SalesOrderModel $soModel = new SalesOrderModel(),
        private readonly DeliveryOrderModel $doModel = new DeliveryOrderModel(),
        private readonly ?CreditExposureService $creditExposure = null,
        private readonly ?AuditLogServiceInterface $audit = null
    ) {
        $this->db = $db ?? Database::connect();
    }

    private function creditService(): CreditExposureService
    {
        return $this->creditExposure ?? new CreditExposureService($this->db);
    }

    private function auditService(): AuditLogServiceInterface
    {
        return $this->audit ?? \Config\Services::auditLog();
    }

    /**
     * Cek apakah nomor referensi pembayaran sudah pernah dipakai (case-insensitive).
     */
    public function isReferenceUsed(string $reference): bool
    {
        $ref = trim($reference);
        if ($ref === '') {
            return false;
        }

        if ($this->db->tableExists('payment_confirmations')) {
            $exists = $this->db->query(
                'SELECT 1 FROM payment_confirmations WHERE lower(payment_reference) = lower(?) LIMIT 1',
                [$ref]
            )->getRowArray();
            if ($exists !== null) {
                return true;
            }
        }

        $doExists = $this->db->query(
            'SELECT 1 FROM delivery_orders WHERE payment_reference IS NOT NULL AND lower(payment_reference) = lower(?) LIMIT 1',
            [$ref]
        )->getRowArray();

        return $doExists !== null;
    }

    /**
     * Validasi dan simpan file bukti transfer ke writable/uploads/payment_proofs/.
     * Mengembalikan null jika tidak ada file yang diunggah.
     *
     * @return array{proof_path: string, proof_original_name: string, proof_mime_type: string, proof_size_bytes: int}|null
     */
    public function storeProofFile(?UploadedFile $file, bool $required): ?array
    {
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            if ($required) {
                throw DomainValidationException::unprocessable(
                    'VAL-016',
                    'File bukti transfer wajib diunggah (JPG, PNG, atau PDF maks. 2 MB).'
                );
            }
            return null;
        }

        if (! $file->isValid()) {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                'File bukti transfer tidak valid atau gagal diunggah: ' . $file->getErrorString()
            );
        }

        $size = $file->getSize();
        if ($size <= 0 || $size > self::MAX_PROOF_BYTES) {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                'Ukuran file bukti transfer maksimal 2 MB.'
            );
        }

        $mime = strtolower((string) $file->getMimeType());
        if (! array_key_exists($mime, self::ALLOWED_PROOF_MIMES)) {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                'Format file bukti transfer harus JPG, PNG, atau PDF.'
            );
        }

        $ext        = self::ALLOWED_PROOF_MIMES[$mime];
        $randomName = bin2hex(random_bytes(16)) . '.' . $ext;
        $relDir     = 'payment_proofs/' . date('Ym');
        $targetDir  = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relDir);

        if (! is_dir($targetDir) && ! mkdir($targetDir, 0750, true) && ! is_dir($targetDir)) {
            throw new \RuntimeException('Gagal membuat direktori penyimpanan bukti transfer.');
        }

        $file->move($targetDir, $randomName);

        return [
            'proof_path'          => $relDir . '/' . $randomName,
            'proof_original_name' => mb_substr((string) $file->getClientName(), 0, 250),
            'proof_mime_type'     => $mime,
            'proof_size_bytes'    => $size,
        ];
    }

    /**
     * Ambil absolute path file bukti transfer yang aman untuk dibaca controller download.
     *
     * @return array{full_path: string, record: array<string, mixed>}
     */
    public function getProofFile(int $paymentId): array
    {
        $row = $this->model->find($paymentId);
        if (! is_array($row) || empty($row['proof_path'])) {
            throw DomainValidationException::notFound('File bukti transfer tidak ditemukan.');
        }

        $baseDir  = realpath(rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads');
        $rel      = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $row['proof_path']), DIRECTORY_SEPARATOR);
        $fullPath = $baseDir !== false ? realpath($baseDir . DIRECTORY_SEPARATOR . $rel) : false;

        if ($baseDir === false || $fullPath === false || ! str_starts_with($fullPath, $baseDir) || ! is_file($fullPath)) {
            throw DomainValidationException::notFound('File bukti transfer tidak tersedia di server.');
        }

        return [
            'full_path' => $fullPath,
            'record'    => $row,
        ];
    }

    /**
     * Konfirmasi pembayaran DP untuk Draft SO.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function confirmOrderDp(int $soId, array $input, ?UploadedFile $proofFile, int $actorId, string $actorRole = 'sales'): array
    {
        if (empty($input['confirm_received'])) {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                'Pastikan dana sudah diterima dengan mencentang konfirmasi.'
            );
        }

        $method    = strtoupper(trim((string) ($input['payment_method'] ?? 'TRANSFER')));
        $reference = trim((string) ($input['payment_reference'] ?? ''));
        $payDate   = trim((string) ($input['payment_date'] ?? AppClock::todayWib()));
        $amountRaw = self::normalizeRupiahInput((string) ($input['amount'] ?? ''));
        $notes     = trim((string) ($input['notes'] ?? ''));

        if (! in_array($method, self::VALID_METHODS, true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Metode pembayaran tidak valid.');
        }
        if ($reference === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Nomor referensi pembayaran wajib diisi.');
        }
        if ($amountRaw === '' || ! is_numeric($amountRaw) || bccomp($amountRaw, '0.00', 2) <= 0) {
            throw DomainValidationException::unprocessable('VAL-016', 'Nominal DP harus lebih dari 0.');
        }
        $amount = bcadd($amountRaw, '0', 2);

        if ($this->isReferenceUsed($reference)) {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                "Nomor referensi '{$reference}' sudah pernah dipakai. Gunakan nomor referensi lain."
            );
        }

        $proofMeta = $this->storeProofFile($proofFile, $method === 'TRANSFER');
        $now       = AppClock::dbNowWib();

        $this->db->transBegin();
        try {
            $so = $this->db->query('SELECT * FROM sales_orders WHERE id = ? FOR UPDATE', [$soId])->getRowArray();
            if ($so === null) {
                throw DomainValidationException::notFound('Sales Order tidak ditemukan.');
            }
            if ((string) $so['status'] !== 'Draft') {
                throw DomainValidationException::conflict('VAL-043', 'Pembayaran DP hanya dapat dikonfirmasi pada Draft SO.');
            }

            $customerId = (int) $so['customer_id'];
            $this->creditService()->lockCustomerForUpdate($customerId);

            if ($this->isReferenceUsed($reference)) {
                throw DomainValidationException::unprocessable(
                    'VAL-016',
                    "Nomor referensi '{$reference}' sudah pernah dipakai."
                );
            }

            $payId = (int) $this->model->insert([
                'customer_id'         => $customerId,
                'sales_order_id'      => $soId,
                'delivery_order_id'   => null,
                'payment_type'        => 'DP',
                'payment_method'      => $method,
                'amount'              => $amount,
                'payment_date'        => $payDate !== '' ? $payDate : AppClock::todayWib(),
                'payment_reference'   => $reference,
                'proof_path'          => $proofMeta['proof_path'] ?? null,
                'proof_original_name' => $proofMeta['proof_original_name'] ?? null,
                'proof_mime_type'     => $proofMeta['proof_mime_type'] ?? null,
                'proof_size_bytes'    => $proofMeta['proof_size_bytes'] ?? null,
                'status'              => 'CONFIRMED',
                'notes'               => $notes !== '' ? $notes : null,
                'confirmed_by'        => $actorId,
                'confirmed_at'        => $now,
            ], true);

            $totalDp = $this->creditService()->getConfirmedDpForSo($soId);
            $this->soModel->update($soId, [
                'settlement_option'    => 'JAMINAN',
                'guarantee_type'       => 'DP',
                'guarantee_value'      => $totalDp,
                'guarantee_doc_number' => $reference,
                'guarantee_due_date'   => $payDate !== '' ? $payDate : AppClock::todayWib(),
                'guarantee_status'     => 'AKTIF',
                'guarantee_notes'      => $notes !== '' ? $notes : ($so['guarantee_notes'] ?? null),
            ]);

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => 'PAYMENT_DP_CONFIRMED',
                'status'          => 'SUCCESS',
                'entity_type'     => 'payment_confirmations',
                'entity_id'       => $payId,
                'entity_label'    => (string) $so['so_number'] . ' — DP ' . $reference,
                'document_number' => (string) $so['so_number'],
                'user_id'         => $actorId,
                'role_code'       => $actorRole !== '' ? $actorRole : 'sales',
                'new_values'      => [
                    'sales_order_id'    => $soId,
                    'payment_type'      => 'DP',
                    'payment_method'    => $method,
                    'amount'            => $amount,
                    'total_dp'          => $totalDp,
                    'payment_reference' => $reference,
                    'payment_date'      => $payDate,
                    'proof_path'        => $proofMeta['proof_path'] ?? null,
                ],
            ]);

            $this->db->transCommit();

            return [
                'id'       => $payId,
                'total_dp' => $totalDp,
                'so_id'    => $soId,
            ];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            if ($proofMeta !== null) {
                $p = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $proofMeta['proof_path']);
                if (is_file($p)) {
                    @unlink($p);
                }
            }
            throw $e;
        }
    }

    /**
     * Konfirmasi pelunasan satu DO (piutang customer).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function confirmDoPayment(int $doId, array $input, ?UploadedFile $proofFile, int $actorId, string $actorRole = 'sales'): array
    {
        if (empty($input['confirm_received'])) {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                'Pastikan dana sudah diterima dengan mencentang konfirmasi.'
            );
        }

        $method    = strtoupper(trim((string) ($input['payment_method'] ?? 'TRANSFER')));
        $reference = trim((string) ($input['payment_reference'] ?? ''));
        $payDate   = trim((string) ($input['payment_date'] ?? AppClock::todayWib()));
        $amountRaw = self::normalizeRupiahInput((string) ($input['amount'] ?? ''));
        $notes     = trim((string) ($input['notes'] ?? ''));

        if (! in_array($method, self::VALID_METHODS, true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Metode pembayaran tidak valid.');
        }
        if ($reference === '') {
            throw DomainValidationException::unprocessable('VAL-016', 'Nomor referensi pembayaran wajib diisi.');
        }
        if ($amountRaw === '' || ! is_numeric($amountRaw) || bccomp($amountRaw, '0.00', 2) <= 0) {
            throw DomainValidationException::unprocessable('VAL-016', 'Nominal pembayaran harus lebih dari 0.');
        }
        $amount = bcadd($amountRaw, '0', 2);

        if ($this->isReferenceUsed($reference)) {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                "Nomor referensi '{$reference}' sudah pernah dipakai. Gunakan nomor referensi lain."
            );
        }

        $proofMeta = $this->storeProofFile($proofFile, $method === 'TRANSFER');
        $now       = AppClock::dbNowWib();

        $this->db->transBegin();
        try {
            $doRow = $this->db->query(
                'SELECT d.*, so.customer_id, so.so_number
                 FROM delivery_orders d
                 JOIN sales_orders so ON so.id = d.sales_order_id
                 WHERE d.id = ? FOR UPDATE',
                [$doId]
            )->getRowArray();

            if ($doRow === null) {
                throw DomainValidationException::notFound('Delivery Order tidak ditemukan.');
            }
            $isBillable = ($doRow['is_billable'] === true || $doRow['is_billable'] === 't' || $doRow['is_billable'] === 1 || $doRow['is_billable'] === '1');
            if (! $isBillable) {
                throw DomainValidationException::unprocessable('VAL-002', 'DO non-billable tidak memiliki tagihan pembayaran.');
            }
            if ((string) ($doRow['payment_status'] ?? '') === 'LUNAS') {
                throw DomainValidationException::conflict('ST-001', 'Pembayaran DO ini sudah berstatus LUNAS.');
            }

            // Hitung total tagihan DO dan tolak jika nominal pembayaran kurang dari tagihan
            $billRow = $this->db->query(
                'SELECT COALESCE(SUM(doi.qty_delivered * soi.net_unit_price), 0) AS total_bill
                 FROM delivery_order_items doi
                 JOIN sales_order_items soi ON soi.id = doi.sales_order_item_id
                 WHERE doi.delivery_order_id = ?',
                [$doId]
            )->getRowArray();
            $totalBillRaw = bcadd((string) ($billRow['total_bill'] ?? '0'), '0', 2);
            // Bulatkan ke Rupiah penuh agar selaras dengan nominal bulat yang ditampilkan di UI (tanpa selisih sen).
            $totalBill = number_format(round((float) $totalBillRaw), 2, '.', '');
            if (bccomp($totalBill, '0.00', 2) > 0 && bccomp($amount, $totalBill, 2) < 0) {
                $billFmt = number_format((float) $totalBill, 0, ',', '.');
                $amtFmt  = number_format((float) $amount, 0, ',', '.');
                throw DomainValidationException::unprocessable(
                    'VAL-016',
                    "Nominal pembayaran (Rp {$amtFmt}) kurang dari total tagihan DO (Rp {$billFmt}). Pelunasan harus sebesar minimal total tagihan."
                );
            }

            $customerId = (int) $doRow['customer_id'];
            $this->creditService()->lockCustomerForUpdate($customerId);

            if ($this->isReferenceUsed($reference)) {
                throw DomainValidationException::unprocessable(
                    'VAL-016',
                    "Nomor referensi '{$reference}' sudah pernah dipakai."
                );
            }

            $payId = (int) $this->model->insert([
                'customer_id'         => $customerId,
                'sales_order_id'      => (int) $doRow['sales_order_id'],
                'delivery_order_id'   => $doId,
                'payment_type'        => 'PELUNASAN_DO',
                'payment_method'      => $method,
                'amount'              => $amount,
                'payment_date'        => $payDate !== '' ? $payDate : AppClock::todayWib(),
                'payment_reference'   => $reference,
                'proof_path'          => $proofMeta['proof_path'] ?? null,
                'proof_original_name' => $proofMeta['proof_original_name'] ?? null,
                'proof_mime_type'     => $proofMeta['proof_mime_type'] ?? null,
                'proof_size_bytes'    => $proofMeta['proof_size_bytes'] ?? null,
                'status'              => 'CONFIRMED',
                'notes'               => $notes !== '' ? $notes : null,
                'confirmed_by'        => $actorId,
                'confirmed_at'        => $now,
            ], true);

            $this->doModel->update($doId, [
                'payment_status'    => 'LUNAS',
                'payment_reference' => $reference,
                'paid_at'           => $now,
                'paid_confirmed_by' => $actorId,
            ]);

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => 'PAYMENT_PAID',
                'status'          => 'SUCCESS',
                'entity_type'     => 'delivery_orders',
                'entity_id'       => $doId,
                'entity_label'    => (string) $doRow['do_number'],
                'document_number' => (string) $doRow['do_number'],
                'user_id'         => $actorId,
                'role_code'       => $actorRole !== '' ? $actorRole : 'sales',
                'old_values'      => ['payment_status' => $doRow['payment_status'] ?? null],
                'new_values'      => [
                    'payment_status'    => 'LUNAS',
                    'payment_method'    => $method,
                    'amount'            => $amount,
                    'payment_reference' => $reference,
                    'payment_date'      => $payDate,
                    'proof_path'        => $proofMeta['proof_path'] ?? null,
                ],
            ]);

            $this->db->transCommit();
            return ['id' => $payId, 'do_id' => $doId];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            if ($proofMeta !== null) {
                $p = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $proofMeta['proof_path']);
                if (is_file($p)) {
                    @unlink($p);
                }
            }
            throw $e;
        }
    }

    /**
     * Tandai seluruh DP CONFIRMED pada sebuah Draft SO menjadi REFUNDED (jika dibatalkan).
     */
    public function refundOrderDp(int $soId, string $notes, int $actorId, string $actorRole = 'sales'): int
    {
        if (! $this->db->tableExists('payment_confirmations')) {
            return 0;
        }

        $now = AppClock::dbNowWib();
        $this->db->transBegin();
        try {
            $rows = $this->db->query(
                "SELECT * FROM payment_confirmations WHERE sales_order_id = ? AND payment_type = 'DP' AND status = 'CONFIRMED' FOR UPDATE",
                [$soId]
            )->getResultArray();

            foreach ($rows as $r) {
                $this->model->update((int) $r['id'], [
                    'status'       => 'REFUNDED',
                    'refunded_by'  => $actorId,
                    'refunded_at'  => $now,
                    'refund_notes' => trim($notes) !== '' ? trim($notes) : 'DP direfund karena Draft SO dibatalkan.',
                ]);
            }

            if ($rows !== []) {
                $this->soModel->update($soId, ['guarantee_status' => 'DIKEMBALIKAN']);
                $this->auditService()->record([
                    'event_category' => 'TRANSACTION',
                    'domain_code'    => 'D1',
                    'action'         => 'PAYMENT_DP_REFUNDED',
                    'status'         => 'SUCCESS',
                    'entity_type'    => 'sales_orders',
                    'entity_id'      => $soId,
                    'entity_label'   => 'Refund DP SO #' . $soId,
                    'user_id'        => $actorId,
                    'role_code'      => $actorRole,
                    'new_values'     => ['refund_count' => count($rows), 'notes' => $notes],
                ]);
            }

            $this->db->transCommit();
            return count($rows);
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Riwayat pembayaran (DP SO terkait + pelunasan DO customer) untuk ditampilkan di halaman Detail & Approval.
     *
     * @return list<array<string, mixed>>
     */
    public function getPaymentsForOrder(int $soId, int $customerId): array
    {
        if (! $this->db->tableExists('payment_confirmations')) {
            return [];
        }

        return $this->db->query(
            "SELECT
                pc.*,
                u.full_name AS confirmed_by_name,
                d.do_number,
                so.so_number
             FROM payment_confirmations pc
             LEFT JOIN users u ON u.id = pc.confirmed_by
             LEFT JOIN delivery_orders d ON d.id = pc.delivery_order_id
             LEFT JOIN sales_orders so ON so.id = pc.sales_order_id
             WHERE pc.sales_order_id = ?
                OR (pc.customer_id = ? AND pc.payment_type = 'PELUNASAN_DO')
             ORDER BY pc.confirmed_at DESC, pc.id DESC
             LIMIT 30",
            [$soId, $customerId]
        )->getResultArray();
    }

    /**
     * Normalisasi input nominal Rupiah (mendukung "16.010.340", "16.010.340,50", maupun "16010340.50").
     */
    private static function normalizeRupiahInput(string $raw): string
    {
        $val = str_replace(' ', '', trim($raw));
        if ($val === '') {
            return '';
        }
        if (str_contains($val, ',')) {
            $val = str_replace('.', '', $val);
            $val = str_replace(',', '.', $val);
            return $val;
        }
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $val) === 1) {
            return str_replace('.', '', $val);
        }
        return $val;
    }
}
