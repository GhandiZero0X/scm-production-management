<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use App\Contracts\D1\SalesOrderQueryServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D4\DeliveryOrderDispatchServiceInterface;
use App\Contracts\D4\DeliveryOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Models\D4\DeliveryOrderItemModel;
use App\Models\D4\DeliveryOrderModel;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Core service Domain D4 untuk Manajemen Surat Jalan / Delivery Order (DO).
 * Seluruh akses lintas domain (D1, D2, SYS) melalui kontrak Service (API-01, API-03, API-04, API-06, API-32, API-33).
 */
class DeliveryOrderService
{
    private const SCALE = 4;

    private BaseConnection $db;
    private DeliveryOrderQueryServiceInterface $doQuery;
    private DeliveryOrderDispatchServiceInterface $doDispatch;
    private SalesOrderQueryServiceInterface $soQuery;
    private SalesReturnQueryServiceInterface $srQuery;
    private StockBalanceQueryServiceInterface $stockBalanceQuery;
    private DocumentSequenceServiceInterface $sequence;
    private AuditLogServiceInterface $auditLog;

    private DeliveryOrderModel $doModel;
    private DeliveryOrderItemModel $doItemModel;

    public function __construct(
        ?BaseConnection $db = null,
        ?DeliveryOrderQueryServiceInterface $doQuery = null,
        ?DeliveryOrderDispatchServiceInterface $doDispatch = null,
        ?SalesOrderQueryServiceInterface $soQuery = null,
        ?SalesReturnQueryServiceInterface $srQuery = null,
        ?DocumentSequenceServiceInterface $sequence = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?StockBalanceQueryServiceInterface $stockBalanceQuery = null
    ) {
        $this->db                = $db ?? Database::connect();
        $this->doQuery           = $doQuery ?? Services::deliveryOrderQuery();
        $this->doDispatch        = $doDispatch ?? Services::deliveryOrderDispatch();
        $this->soQuery           = $soQuery ?? Services::salesOrderQuery();
        $this->srQuery           = $srQuery ?? Services::salesReturnQuery();
        $this->sequence          = $sequence ?? Services::documentSequence();
        $this->auditLog          = $auditLog ?? Services::auditLog();
        $this->stockBalanceQuery = $stockBalanceQuery ?? Services::stockBalanceQuery();

        $this->doModel     = new DeliveryOrderModel($this->db);
        $this->doItemModel = new DeliveryOrderItemModel($this->db);
    }

    /**
     * Ringkasan KPI Surat Jalan (DO).
     *
     * @return array<string, int>
     */
    public function getDashboardKpis(): array
    {
        $row = $this->db->query(
            "SELECT
                COUNT(*) AS total_all,
                SUM(CASE WHEN status = 'Siap Kirim' THEN 1 ELSE 0 END) AS ready_count,
                SUM(CASE WHEN status = 'Kirim' THEN 1 ELSE 0 END) AS transit_count,
                SUM(CASE WHEN status = 'Diterima' THEN 1 ELSE 0 END) AS received_count
             FROM delivery_orders"
        )->getRowArray() ?? [];

        return [
            'total_all'      => (int) ($row['total_all'] ?? 0),
            'ready_count'    => (int) ($row['ready_count'] ?? 0),
            'transit_count'  => (int) ($row['transit_count'] ?? 0),
            'received_count' => (int) ($row['received_count'] ?? 0),
        ];
    }

    /**
     * Daftar DO melalui API-32.
     *
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    public function getDeliveryOrderList(array $filters = []): array
    {
        return $this->doQuery->listByStatus($filters);
    }

    /**
     * Detail DO tunggal melalui API-32.
     *
     * @return array<string, mixed>
     */
    public function getDeliveryOrderDetail(int $doId): array
    {
        return $this->doQuery->getById($doId);
    }

    /**
     * Daftar SO terbuka (Approved / Partially Delivered) dari D1 (API-04) beserta stok & metadata item.
     *
     * @return list<array<string, mixed>>
     */
    public function getOpenSalesOrders(): array
    {
        try {
            $orders = $this->soQuery->getOpenOrders([
                'status' => ['Approved', 'Partially Delivered'],
            ]);
        } catch (Throwable) {
            return [];
        }

        if ($orders === []) {
            return [];
        }

        $custIds = array_values(array_unique(array_filter(array_map(
            static fn (array $o): int => (int) ($o['customer_id'] ?? 0),
            $orders
        ))));

        $custMap = [];
        if ($custIds !== []) {
            $cRows = $this->db->table('customers')->select('id, code, name, contact_info, shipping_address')->whereIn('id', $custIds)->get()->getResultArray();
            foreach ($cRows as $c) {
                $custMap[(int) $c['id']] = $c;
            }
        }

        $itemIds = [];
        foreach ($orders as $o) {
            foreach (($o['items'] ?? []) as $it) {
                $itemIds[] = (int) ($it['item_id'] ?? 0);
            }
        }
        $itemIds = array_values(array_unique(array_filter($itemIds)));

        $itemMap = [];
        if ($itemIds !== []) {
            $iRows = $this->db->table('items')->select('id, code, name')->whereIn('id', $itemIds)->get()->getResultArray();
            foreach ($iRows as $i) {
                $itemMap[(int) $i['id']] = $i;
            }
        }

        $pendingBySoi   = $this->getPendingSiapKirimQtyBySoItem();
        $defectStockMap = $this->getAvailableStockMap('WH-DEFECT', 'SIAP_JUAL_REJECT', null, true);
        $filteredOrders = [];

        foreach ($orders as $order) {
            $soId = (int) ($order['sales_order_id'] ?? $order['id'] ?? 0);
            $cid  = (int) ($order['customer_id'] ?? 0);
            $order['customer_code']    = (string) ($custMap[$cid]['code'] ?? '');
            $order['customer_name']    = (string) ($custMap[$cid]['name'] ?? ('Customer #' . $cid));
            $order['customer_contact'] = (string) ($custMap[$cid]['contact_info'] ?? '');
            if (empty($order['shipping_address']) && ! empty($custMap[$cid]['shipping_address'])) {
                $order['shipping_address'] = (string) $custMap[$cid]['shipping_address'];
            }

            // Selaras dengan DoDispatchService: stok WH-FG dikunci per sales_order_id,
            // sedangkan stok WH-DEFECT (DO REJECT) memakai pool SIAP_JUAL_REJECT tanpa kunci SO.
            $fgStockMap   = $soId > 0 ? $this->getAvailableStockMap('WH-FG', null, $soId) : [];
            $items        = is_array($order['items'] ?? null) ? $order['items'] : [];
            $hasRemaining = false;

            foreach ($items as &$it) {
                $iid             = (int) ($it['item_id'] ?? 0);
                $soiId           = (int) ($it['sales_order_item_id'] ?? 0);
                $it['item_code'] = (string) ($itemMap[$iid]['code'] ?? ('ITEM-' . $iid));
                $it['item_name'] = (string) ($itemMap[$iid]['name'] ?? 'Produk');

                $ordered     = (float) ($it['qty_ordered'] ?? 0);
                $deliv       = (float) ($it['qty_delivered'] ?? 0);
                $pendingDo   = (float) ($pendingBySoi[$soiId] ?? 0);
                $remaining   = max(0.0, $ordered - $deliv - $pendingDo);
                $it['qty_remaining'] = $remaining;

                $conv         = max(0.0001, (float) ($it['conversion_factor_snapshot'] ?? 1));
                $fgBase       = (float) ($fgStockMap[$iid] ?? 0.0);
                $defectBase   = (float) ($defectStockMap[$iid] ?? 0.0);
                $it['stock_fg_base']     = $fgBase;
                $it['stock_fg']          = $fgBase / $conv;
                $it['stock_defect_base'] = $defectBase;
                $it['stock_defect']      = $defectBase / $conv;

                if ($remaining > 0.0001) {
                    $hasRemaining = true;
                }
            }
            unset($it);
            $order['items'] = $items;

            if ($hasRemaining) {
                $filteredOrders[] = $order;
            }
        }

        return $filteredOrders;
    }

    /**
     * Ringkasan stok tersedia per item_id dari D2 (API-15) untuk informasi saat membuat DO.
     *
     * @return array<int, float>
     */
    private function getAvailableStockMap(
        string $warehouseCode,
        ?string $rejectDisposition = null,
        ?int $salesOrderId = null,
        bool $requireUnassignedSo = false
    ): array {
        try {
            $map  = [];
            $page = 1;

            do {
                $filter = [
                    'warehouse_code'  => $warehouseCode,
                    'exclude_expired' => true,
                    'page'            => $page,
                    'per_page'        => 200,
                ];
                if ($rejectDisposition !== null) {
                    $filter['reject_disposition'] = $rejectDisposition;
                }
                if ($salesOrderId !== null && $salesOrderId > 0) {
                    $filter['sales_order_id'] = $salesOrderId;
                }

                $res     = $this->stockBalanceQuery->getAvailableBalances($filter);
                $details = is_array($res['details'] ?? null) ? $res['details'] : [];

                foreach ($details as $row) {
                    if ($requireUnassignedSo && ($row['sales_order_id'] ?? null) !== null) {
                        continue;
                    }
                    if ($salesOrderId !== null && $salesOrderId > 0 && (int) ($row['sales_order_id'] ?? 0) !== $salesOrderId) {
                        continue;
                    }
                    $itemId = (int) ($row['item_id'] ?? 0);
                    if ($itemId > 0) {
                        $map[$itemId] = ($map[$itemId] ?? 0.0) + (float) ($row['qty_on_hand'] ?? 0);
                    }
                }

                $totalPages = (int) ($res['pagination']['total_pages'] ?? 1);
                $page++;
            } while ($details !== [] && $page <= $totalPages);

            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Daftar Retur Penjualan berstatus Approved dari D1 (API-06) untuk DO Pengganti.
     *
     * @return list<array<string, mixed>>
     */
    public function getApprovedSalesReturns(): array
    {
        try {
            return $this->srQuery->listByStatus([
                'status' => 'Approved',
                'limit'  => 100,
            ]);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Buat Surat Jalan (DO) baru berstatus awal 'Siap Kirim'.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $requestMeta
     *
     * @return array<string, mixed>
     */
    public function createDeliveryOrder(array $payload, array $actor, array $requestMeta = []): array
    {
        $doType = strtoupper(trim((string) ($payload['do_type'] ?? 'REGULER')));
        if (! in_array($doType, ['REGULER', 'REJECT', 'PENGGANTI'], true)) {
            throw new QcValidationException('VAL-002', 'Tipe DO wajib REGULER, REJECT, atau PENGGANTI.');
        }

        $salesOrderId = (int) ($payload['sales_order_id'] ?? 0);
        if ($salesOrderId <= 0) {
            throw new QcValidationException('VAL-002', 'Pesanan Penjualan (SO) wajib dipilih.');
        }

        $soDetail = $this->soQuery->getOrderDetail($salesOrderId);
        $salesReturnId = (int) ($payload['sales_return_id'] ?? 0);

        if ($doType === 'PENGGANTI' && $salesReturnId <= 0) {
            throw new QcValidationException('VAL-002', 'DO Pengganti wajib mereferensikan Retur Penjualan yang disetujui.');
        }

        if ($doType !== 'PENGGANTI') {
            $salesReturnId = 0;
        }

        $address = trim((string) ($payload['shipping_address'] ?? $soDetail['shipping_address'] ?? ''));
        if ($address === '') {
            throw new QcValidationException('VAL-002', 'Alamat pengiriman wajib diisi.');
        }

        $notes = trim((string) ($payload['delivery_notes'] ?? ''));
        if (mb_strlen($notes) > 1000) {
            throw new QcValidationException('VAL-002', lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.do.label_delivery_notes'), 'max' => 1000]));
        }
        $itemsPayload = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        if ($itemsPayload === []) {
            throw new QcValidationException('VAL-002', 'Minimal 1 item pengiriman wajib dipilih.');
        }

        $soItemsById = [];
        foreach (($soDetail['items'] ?? []) as $soi) {
            $soItemsById[(int) ($soi['sales_order_item_id'] ?? 0)] = $soi;
        }

        $pendingBySoi = $this->getPendingSiapKirimQtyBySoItem();
        $insertItems  = [];
        foreach ($itemsPayload as $row) {
            $soiId  = (int) ($row['sales_order_item_id'] ?? 0);
            $qtyStr = $this->normalizeDecimal($row['qty_delivered'] ?? '0') ?? '0.0000';
            if ($soiId <= 0 || bccomp($qtyStr, '0', self::SCALE) <= 0) {
                continue;
            }

            $soi = $soItemsById[$soiId] ?? null;
            if ($soi === null) {
                throw new QcValidationException('VAL-004', 'Item SO #' . $soiId . ' tidak ditemukan pada SO terkait.');
            }

            $ordered   = $this->normalizeDecimal($soi['qty_ordered'] ?? '0') ?? '0.0000';
            $deliv     = $this->normalizeDecimal($soi['qty_delivered'] ?? '0') ?? '0.0000';
            $pendingDo = $this->normalizeDecimal($pendingBySoi[$soiId] ?? '0') ?? '0.0000';
            $rem       = bcsub(bcsub($ordered, $deliv, self::SCALE), $pendingDo, self::SCALE);

            if ($doType !== 'PENGGANTI' && bccomp($qtyStr, $rem, self::SCALE) > 0) {
                throw new QcValidationException('VAL-003', 'Kuantitas kirim melebihi sisa order SO yang belum dibuatkan DO untuk item #' . $soiId . '.');
            }

            $unitCode = strtoupper(trim((string) ($soi['unit_code'] ?? 'PCS')));
            if (in_array($unitCode, ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR', 'SET', 'ROLL', 'BAG', 'CTN'], true)
                && preg_match('/\.[0-9]*[1-9]/', $qtyStr) === 1) {
                throw new QcValidationException(
                    'VAL-002',
                    "Kuantitas kirim untuk satuan {$unitCode} wajib berupa bilangan bulat, tidak boleh desimal.",
                    ['qty_delivered' => "Qty {$unitCode} wajib bilangan bulat, tidak boleh desimal."]
                );
            }

            $factor  = $this->normalizeDecimal($soi['conversion_factor_snapshot'] ?? '1') ?? '1.0000';
            $qtyBase = bcmul($qtyStr, $factor, self::SCALE);
            if (preg_match('/\.[0-9]*[1-9]/', $qtyBase) === 1) {
                throw new QcValidationException(
                    'VAL-002',
                    'Kuantitas kirim dalam PCS wajib berupa bilangan bulat, tidak boleh desimal.',
                    ['qty_delivered' => 'Qty PCS wajib bilangan bulat, tidak boleh desimal.']
                );
            }

            $insertItems[] = [
                'sales_order_item_id'        => $soiId,
                'item_id'                    => (int) $soi['item_id'],
                'unit_id'                    => (int) $soi['unit_id'],
                'conversion_factor_snapshot' => $factor,
                'qty_delivered'              => $qtyStr,
                'qty_delivered_base'         => $qtyBase,
            ];
        }

        if ($insertItems === []) {
            throw new QcValidationException('VAL-002', 'Masukkan minimal satu item dengan Kuantitas Kirim > 0.');
        }

        $isBillable = $doType !== 'PENGGANTI';
        $createdBy  = (int) ($actor['user_id'] ?? 1);
        $nowIso     = \App\Libraries\AppClock::dbNowWib();

        $this->db->transException(true)->transStart();

        $seqType  = $doType === 'REJECT' ? 'DO-REJ' : 'DO';
        $docSeq   = $this->sequence->generateNext($seqType);
        $doNumber = (string) $docSeq['document_number'];

        $this->doModel->insert([
            'do_number'        => $doNumber,
            'do_type'          => $doType,
            'sales_order_id'   => $salesOrderId,
            'sales_return_id'  => $salesReturnId > 0 ? $salesReturnId : null,
            'is_billable'      => $isBillable,
            'status'           => 'Siap Kirim',
            'shipping_address' => $address,
            'delivery_notes'   => $notes !== '' ? $notes : null,
            'created_by'       => $createdBy,
        ]);
        $doId = (int) $this->doModel->getInsertID();

        foreach ($insertItems as $itemRow) {
            $itemRow['delivery_order_id'] = $doId;
            $this->doItemModel->insert($itemRow);
        }

        $this->auditLog->record([
            'event_category'  => 'TRANSACTION',
            'domain_code'     => 'D4',
            'action'          => 'DO_CREATED',
            'status'          => 'SUCCESS',
            'entity_type'     => 'delivery_orders',
            'entity_id'       => $doId,
            'entity_label'    => $doNumber,
            'document_number' => $doNumber,
            'user_id'         => $createdBy,
            'role_code'       => (string) ($actor['role_code'] ?? 'logistics'),
            'ip_address'      => (string) ($requestMeta['ip_address'] ?? '127.0.0.1'),
            'user_agent'      => (string) ($requestMeta['user_agent'] ?? ''),
            'source'          => 'app',
            'new_values'      => [
                'do_number'      => $doNumber,
                'do_type'        => $doType,
                'sales_order_id' => $salesOrderId,
                'is_billable'    => $isBillable,
                'status'         => 'Siap Kirim',
                'created_at'     => $nowIso,
            ],
        ]);

        $this->db->transComplete();

        return $this->getDeliveryOrderDetail($doId);
    }

    /**
     * Konfirmasi DO diterima pelanggan ('Kirim' -> 'Diterima', mengisi received_at).
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $requestMeta
     *
     * @return array<string, mixed>
     */
    public function confirmReceived(int $doId, array $payload, array $actor, array $requestMeta = []): array
    {
        $row = $this->doModel->find($doId);
        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'Delivery Order tidak ditemukan.');
        }

        if (($row['status'] ?? '') !== 'Kirim') {
            throw DomainValidationException::conflict('ST-001', 'Hanya DO berstatus Kirim yang dapat dikonfirmasi Diterima.');
        }

        $receivedAtRaw = trim((string) ($payload['received_at'] ?? ''));
        $receivedAt = $receivedAtRaw !== ''
            ? (\App\Libraries\AppClock::parseWib($receivedAtRaw) ?? \App\Libraries\AppClock::nowWib())->format('Y-m-d H:i:sP')
            : \App\Libraries\AppClock::dbNowWib();

        $receiverName = trim((string) ($payload['receiver_name'] ?? ''));
        $notes        = trim((string) ($payload['notes'] ?? ''));
        if (mb_strlen($receiverName) > 120) {
            throw new QcValidationException('VAL-002', lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.do.label_receiver_name'), 'max' => 120]));
        }
        if (mb_strlen($notes) > 500) {
            throw new QcValidationException('VAL-002', lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.do.label_receiver_notes'), 'max' => 500]));
        }
        $actorId      = (int) ($actor['user_id'] ?? 1);

        $this->db->transException(true)->transStart();

        $updateData = [
            'status'                => 'Diterima',
            'received_at'           => $receivedAt,
            'received_confirmed_by' => $actorId,
        ];

        // ERD v3: Untuk DO billable, aktifkan payment_status = BELUM & payment_due_date = received_at + payment_term_days
        $isBillable = ($row['is_billable'] === true || $row['is_billable'] === 't' || $row['is_billable'] === 1 || $row['is_billable'] === '1');
        if ($isBillable) {
            if (empty($row['payment_status'])) {
                $updateData['payment_status'] = 'BELUM';
            }
            if (empty($row['payment_due_date'])) {
                $custRow = $this->db->query(
                    'SELECT c.payment_term_days
                     FROM sales_orders so
                     JOIN customers c ON c.id = so.customer_id
                     WHERE so.id = ? LIMIT 1',
                    [(int) $row['sales_order_id']]
                )->getRowArray();
                $termDays = max(0, (int) ($custRow['payment_term_days'] ?? 14));
                $rcvDt    = \App\Libraries\AppClock::parseWib($receivedAt) ?? \App\Libraries\AppClock::nowWib();
                $updateData['payment_due_date'] = $rcvDt->modify('+' . $termDays . ' days')->format('Y-m-d');
            }
        } else {
            $updateData['payment_status']   = null;
            $updateData['payment_due_date'] = null;
        }

        $appendParts = [];
        if ($receiverName !== '') {
            $appendParts[] = 'Diterima oleh: ' . $receiverName;
        }
        if ($notes !== '') {
            $appendParts[] = 'Catatan: ' . $notes;
        }
        if ($appendParts !== []) {
            $existingNotes = trim((string) ($row['delivery_notes'] ?? ''));
            $suffix        = implode(' · ', $appendParts);
            $updateData['delivery_notes'] = $existingNotes !== '' ? ($existingNotes . ' | ' . $suffix) : $suffix;
        }

        $this->doModel->update($doId, $updateData);

        $this->auditLog->record([
            'event_category'  => 'TRANSACTION',
            'domain_code'     => 'D4',
            'action'          => 'DO_CONFIRMED_RECEIVED',
            'status'          => 'SUCCESS',
            'entity_type'     => 'delivery_orders',
            'entity_id'       => $doId,
            'entity_label'    => (string) $row['do_number'],
            'document_number' => (string) $row['do_number'],
            'user_id'         => $actorId,
            'role_code'       => (string) ($actor['role_code'] ?? 'logistics'),
            'ip_address'      => (string) ($requestMeta['ip_address'] ?? '127.0.0.1'),
            'user_agent'      => (string) ($requestMeta['user_agent'] ?? ''),
            'source'          => 'app',
            'old_values'      => ['status' => $row['status']],
            'new_values'      => [
                'status'                => 'Diterima',
                'received_at'           => $receivedAt,
                'received_confirmed_by' => $actorId,
            ],
        ]);

        $this->db->transComplete();

        return $this->getDeliveryOrderDetail($doId);
    }

    /**
     * Batalkan Surat Jalan (DO) khusus status 'Siap Kirim' (belum dikirim gudang).
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $requestMeta
     *
     * @return array<string, mixed>
     */
    public function cancelDeliveryOrder(int $doId, array $payload, array $actor, array $requestMeta = []): array
    {
        $reason = trim((string) ($payload['reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Dibatalkan sebelum barang dikirim oleh pihak gudang.';
        }

        $actorId = (int) ($actor['user_id'] ?? 1);

        $this->db->transException(true)->transStart();

        $row = $this->db->query(
            'SELECT * FROM delivery_orders WHERE id = ? FOR UPDATE',
            [$doId]
        )->getRowArray();

        if (! $row) {
            $this->db->transRollback();
            throw DomainValidationException::notFound('DO-404', 'Surat Jalan tidak ditemukan.');
        }

        $status = (string) ($row['status'] ?? '');
        if ($status !== 'Siap Kirim' || ! empty($row['dispatched_at'])) {
            $this->db->transRollback();
            throw DomainValidationException::conflict(
                'ST-001',
                'Surat Jalan sudah dikirim oleh pihak gudang dan tidak dapat dibatalkan.'
            );
        }

        $items = $this->db->table('delivery_order_items')
            ->where('delivery_order_id', $doId)
            ->get()
            ->getResultArray();

        $this->auditLog->record([
            'event_category'  => 'TRANSACTION',
            'domain_code'     => 'D4',
            'action'          => 'DO_CANCELLED',
            'status'          => 'SUCCESS',
            'entity_type'     => 'delivery_orders',
            'entity_id'       => $doId,
            'entity_label'    => (string) ($row['do_number'] ?? "DO-{$doId}"),
            'document_number' => (string) ($row['do_number'] ?? "DO-{$doId}"),
            'user_id'         => $actorId,
            'role_code'       => (string) ($actor['role_code'] ?? 'logistics'),
            'ip_address'      => (string) ($requestMeta['ip_address'] ?? '127.0.0.1'),
            'user_agent'      => (string) ($requestMeta['user_agent'] ?? ''),
            'source'          => 'app',
            'old_values'      => [
                'do_number'      => $row['do_number'] ?? null,
                'do_type'        => $row['do_type'] ?? null,
                'sales_order_id' => $row['sales_order_id'] ?? null,
                'status'         => $status,
                'items'          => $items,
            ],
            'new_values'      => [
                'cancelled' => true,
                'reason'    => $reason,
            ],
            'payload'         => [
                'reason' => $reason,
            ],
        ]);

        $this->db->table('delivery_order_items')->where('delivery_order_id', $doId)->delete();
        $this->db->table('delivery_orders')->where('id', $doId)->delete();

        $this->db->transComplete();

        return [
            'id'        => $doId,
            'do_number' => (string) ($row['do_number'] ?? "DO-{$doId}"),
            'reason'    => $reason,
        ];
    }

    /**
     * Konfirmasi pembayaran DO lunas (permission d1.payment.confirm — Sales).
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $requestMeta
     *
     * @return array<string, mixed>
     */
    public function confirmPayment(int $doId, array $payload, array $actor, array $requestMeta = []): array
    {
        $row = $this->doModel->find($doId);
        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'Delivery Order tidak ditemukan.');
        }

        $isBillable = ($row['is_billable'] === true || $row['is_billable'] === 't' || $row['is_billable'] === 1 || $row['is_billable'] === '1');
        if (! $isBillable) {
            throw DomainValidationException::unprocessable('VAL-002', 'DO non-billable (gratis/pengganti) tidak memiliki tagihan pembayaran.');
        }

        if (($row['payment_status'] ?? '') === 'LUNAS') {
            throw DomainValidationException::conflict('ST-001', 'Pembayaran DO ini sudah berstatus LUNAS.');
        }

        $reference = trim((string) ($payload['payment_reference'] ?? ''));
        if ($reference === '') {
            throw DomainValidationException::unprocessable('VAL-016', lang('QualityLogistics.validation.payment_ref_required'));
        }
        if (mb_strlen($reference) > 50) {
            throw DomainValidationException::unprocessable('VAL-016', lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.do.pay_ref_label'), 'max' => 50]));
        }

        $paidAtRaw = trim((string) ($payload['paid_at'] ?? ''));
        $paidAt = $paidAtRaw !== ''
            ? (\App\Libraries\AppClock::parseWib($paidAtRaw) ?? \App\Libraries\AppClock::nowWib())->format('Y-m-d H:i:sP')
            : \App\Libraries\AppClock::dbNowWib();

        $actorId = (int) ($actor['user_id'] ?? 1);

        $this->db->transException(true)->transStart();

        $this->doModel->update($doId, [
            'payment_status'    => 'LUNAS',
            'payment_reference' => $reference,
            'paid_at'           => $paidAt,
            'paid_confirmed_by' => $actorId,
        ]);

        $this->auditLog->record([
            'event_category'  => 'TRANSACTION',
            'domain_code'     => 'D1',
            'action'          => 'PAYMENT_PAID',
            'status'          => 'SUCCESS',
            'entity_type'     => 'delivery_orders',
            'entity_id'       => $doId,
            'entity_label'    => (string) $row['do_number'],
            'document_number' => (string) $row['do_number'],
            'user_id'         => $actorId,
            'role_code'       => (string) ($actor['role_code'] ?? 'sales'),
            'ip_address'      => (string) ($requestMeta['ip_address'] ?? '127.0.0.1'),
            'user_agent'      => (string) ($requestMeta['user_agent'] ?? ''),
            'source'          => 'app',
            'old_values'      => ['payment_status' => $row['payment_status'] ?? null],
            'new_values'      => [
                'payment_status'    => 'LUNAS',
                'payment_reference' => $reference,
                'paid_at'           => $paidAt,
                'paid_confirmed_by' => $actorId,
            ],
        ]);

        $this->db->transComplete();

        return $this->getDeliveryOrderDetail($doId);
    }

    /**
     * Catat aktivitas ekspor DO ke Master Log Activity (API-01).
     *
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $requestMeta
     */
    public function recordExportLog(
        string $format,
        array $filters,
        int $rowCount,
        array $actor,
        array $requestMeta = []
    ): void {
        try {
            $this->auditLog->record([
                'event_category' => 'EXPORT',
                'domain_code'    => 'D4',
                'action'         => 'EXPORT',
                'status'         => 'SUCCESS',
                'entity_type'    => 'delivery_orders',
                'entity_label'   => 'Daftar Surat Jalan (' . strtoupper($format) . ')',
                'user_id'        => (int) ($actor['user_id'] ?? 1),
                'actor_username' => (string) ($actor['username'] ?? $actor['actor_username'] ?? ''),
                'role_code'      => (string) ($actor['role_code'] ?? 'logistics'),
                'ip_address'     => (string) ($requestMeta['ip_address'] ?? '127.0.0.1'),
                'user_agent'     => substr((string) ($requestMeta['user_agent'] ?? ''), 0, 255),
                'source'         => 'app',
                'payload'        => [
                    'format'    => strtoupper($format),
                    'filters'   => $filters,
                    'row_count' => $rowCount,
                ],
            ]);
        } catch (Throwable) {
            // Jangan gagalkan ekspor jika audit log gagal.
        }
    }

    /**
     * Hitung total kuantitas yang sudah masuk ke DO berstatus 'Siap Kirim' (belum keluar gudang) per sales_order_item_id.
     *
     * @return array<int, string>
     */
    private function getPendingSiapKirimQtyBySoItem(): array
    {
        $rows = $this->db->query(
            "SELECT doi.sales_order_item_id, COALESCE(SUM(doi.qty_delivered), 0) AS qty_pending
             FROM delivery_order_items doi
             INNER JOIN delivery_orders do_hdr ON do_hdr.id = doi.delivery_order_id
             WHERE do_hdr.status = 'Siap Kirim'
               AND do_hdr.do_type <> 'PENGGANTI'
             GROUP BY doi.sales_order_item_id"
        )->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['sales_order_item_id']] = (string) $row['qty_pending'];
        }

        return $map;
    }

    private function normalizeDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return number_format((float) $value, self::SCALE, '.', '');
        }

        $str = str_replace([' ', ','], ['', '.'], trim((string) $value));
        if (! is_numeric($str)) {
            return null;
        }

        return number_format((float) $str, self::SCALE, '.', '');
    }
}
