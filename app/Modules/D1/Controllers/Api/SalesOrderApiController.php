<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers\Api;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\D1\SalesOrderQueryServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Controllers\BaseController;
use App\Modules\D1\Exceptions\DomainValidationException;
use App\Modules\D1\Repositories\SalesOrderRepository;
use App\Modules\D1\Services\SalesOrderApprovalService;
use App\Modules\D1\Services\SalesOrderRejectService;
use App\Modules\D1\Services\SalesOrderService;
use App\Modules\D1\Services\SalesReturnService;
use App\Modules\D1\Traits\ApiResponseTrait;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException as CoreDomainValidationException;
use Modules\Core\Services\IdempotencyGuard;

class SalesOrderApiController extends BaseController
{
    use ApiResponseTrait;

    private readonly SalesOrderQueryServiceInterface $queryService;
    private readonly SalesOrderProgressServiceInterface $progressService;
    private readonly SalesReturnQueryServiceInterface $returnQueryService;
    private readonly SalesReturnStateServiceInterface $returnStateService;
    private readonly SalesOrderService $salesOrderService;
    private readonly SalesOrderApprovalService $approvalService;
    private readonly SalesOrderRejectService $rejectService;
    private readonly SalesReturnService $returnService;
    private readonly SalesOrderRepository $repository;
    private readonly IdempotencyGuard $idempotencyGuard;

    public function __construct(
        ?SalesOrderQueryServiceInterface $queryService = null,
        ?SalesOrderProgressServiceInterface $progressService = null,
        ?SalesReturnQueryServiceInterface $returnQueryService = null,
        ?SalesReturnStateServiceInterface $returnStateService = null,
        ?SalesOrderService $salesOrderService = null,
        ?SalesOrderApprovalService $approvalService = null,
        ?SalesOrderRejectService $rejectService = null,
        ?SalesReturnService $returnService = null,
        ?SalesOrderRepository $repository = null,
        ?IdempotencyGuard $idempotencyGuard = null
    ) {
        $this->queryService       = $queryService ?? Services::salesOrderQuery();
        $this->progressService    = $progressService ?? Services::salesOrderProgress();
        $this->returnQueryService = $returnQueryService ?? Services::salesReturnQuery();
        $this->returnStateService = $returnStateService ?? Services::salesReturnState();
        $this->salesOrderService  = $salesOrderService ?? new SalesOrderService();
        $this->approvalService    = $approvalService ?? new SalesOrderApprovalService();
        $this->rejectService      = $rejectService ?? new SalesOrderRejectService();
        $this->returnService      = $returnService ?? new SalesReturnService();
        $this->repository         = $repository ?? new SalesOrderRepository();
        $this->idempotencyGuard   = $idempotencyGuard ?? Services::coreIdempotencyGuard();
    }

    public function index()
    {
        try {
            $data = $this->queryService->getOpenOrders((array) $this->request->getGet());
            return $this->apiSuccess($data, 'Daftar open Sales Order berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function show(int $id)
    {
        try {
            try {
                $data = $this->queryService->getOrderDetail($id);
            } catch (\Throwable) {
                // API-04 daftar hanya SO terbuka. Detail tetap harus bisa
                // dibaca untuk SO Submitted dan Fully Delivered pada alur
                // Postman dari awal sampai selesai.
                $data = $this->repository->findDetailById($id);
                if ($data === null) {
                    throw DomainValidationException::notFound('Data Sales Order tidak ditemukan.');
                }
            }

            return $this->apiSuccess($data, 'Detail Sales Order berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    /**
     * API Tambahan: buat Sales Order Reguler.
     *
     * API-04 kontrak adalah GET daftar SO, endpoint POST ini tidak
     * memakai nomor kontrak. Payload sama dengan form web
     * SalesOrderController::store(): customer_id, so_date (opsional),
     * submit_action draft|submit (opsional, bawaan draft), dan
     * items[] berisi item_id, unit_id, qty_ordered.
     * submit_action=submit langsung mengajukan SO menjadi Submitted
     * atau Pending Approval, sama seperti tombol Ajukan di web.
     * Header Idempotency-Key wajib. Actor dari session, field
     * user_id atau created_by pada body tidak dipakai.
     */
    public function store()
    {
        try {
            $actorId = $this->actorId();
            $input   = $this->normalizeStoreInput($this->jsonOrPostPayload());

            $this->ensureIdempotent('d1_so_create_' . $actorId);

            $created = $this->salesOrderService->createReguler($input, $actorId);
            $created['sales_order_id'] = (int) $created['id'];
            $created['customer_id']    = (int) $input['customer_id'];

            return $this->apiCreated(
                $created,
                "Sales Order {$created['so_number']} berhasil disimpan ({$created['status']})."
            );
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    /**
     * API Tambahan: ajukan Sales Order Draft yang sudah tersimpan.
     *
     * Memakai SalesOrderService::updateDraftReguler() yang sama dengan
     * edit lalu ajukan di web, dengan baris item yang sudah tersimpan,
     * sehingga harga dan zona HPP dievaluasi ulang saat pengajuan.
     * Header Idempotency-Key wajib.
     */
    public function submit(int $id)
    {
        try {
            $actorId = $this->actorId();
            $order   = $this->repository->findDetailById($id);
            if ($order === null) {
                throw DomainValidationException::notFound('Data Sales Order tidak ditemukan.');
            }
            if ((string) ($order['status'] ?? '') !== 'Draft') {
                throw DomainValidationException::conflict(
                    'VAL-043',
                    'Hanya Sales Order berstatus Draft yang dapat diajukan.'
                );
            }

            $items = [];
            foreach ((array) ($order['items'] ?? []) as $line) {
                $items[] = [
                    'item_id'     => (int) ($line['item_id'] ?? 0),
                    'unit_id'     => (int) ($line['unit_id'] ?? 0),
                    'qty_ordered' => (string) ($line['qty_ordered'] ?? '0'),
                ];
            }

            $this->ensureIdempotent('d1_so_submit_' . $id . '_' . $actorId);

            $updated = $this->salesOrderService->updateDraftReguler($id, [
                'customer_id'   => (int) $order['customer_id'],
                'so_date'       => (string) $order['so_date'],
                'submit_action' => 'submit',
                'items'         => $items,
            ], $actorId);
            $updated['sales_order_id'] = (int) $updated['id'];

            return $this->apiSuccess(
                $updated,
                "Sales Order {$updated['so_number']} berhasil diajukan ({$updated['status']})."
            );
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    /**
     * API Tambahan: antrean approval Manager Sales.
     *
     * Isi sama dengan SoApprovalController::index() web, yaitu SO
     * berstatus Submitted dan Pending Approval. Query opsional: q,
     * customer_id.
     */
    public function approvalQueue()
    {
        try {
            $queue = $this->repository->searchOrders([
                'status'      => ['Submitted', 'Pending Approval'],
                'q'           => trim((string) $this->request->getGet('q')),
                'customer_id' => trim((string) $this->request->getGet('customer_id')),
            ]);

            return $this->apiSuccess($queue, 'Antrean approval Sales Order berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    /**
     * API Tambahan: setujui Sales Order.
     *
     * Payload opsional: notes. Header Idempotency-Key wajib.
     * Memakai SalesOrderApprovalService yang sama dengan web.
     */
    public function approve(int $id)
    {
        try {
            $payload = $this->jsonOrPostPayload();

            return $this->decideOrder($id, 'APPROVE', $this->stringField($payload, 'notes'));
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    /**
     * API Tambahan: putuskan approval Sales Order.
     *
     * Payload sama dengan SoApprovalController::decide() web:
     * decision APPROVE|REVISE (alias SETUJUI, APPROVED, REVISI,
     * RETURN_REVISION diterima), notes wajib untuk REVISE.
     * Service tidak mendukung REJECT, pengembalian memakai REVISE.
     * Header Idempotency-Key wajib.
     */
    public function decide(int $id)
    {
        try {
            $payload     = $this->jsonOrPostPayload();
            $rawDecision = strtoupper($this->stringField($payload, 'decision') !== ''
                ? $this->stringField($payload, 'decision')
                : $this->stringField($payload, 'action'));
            $decision    = match ($rawDecision) {
                'APPROVE', 'SETUJUI', 'APPROVED'       => 'APPROVE',
                'REVISE', 'REVISI', 'RETURN_REVISION' => 'REVISE',
                default                               => $rawDecision,
            };

            return $this->decideOrder($id, $decision, $this->stringField($payload, 'notes'));
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }


    /**
     * API Buat Sales Order Reject (SO-REJ).
     *
     * Payload sama dengan form web SalesOrderRejectController::store():
     * customer_id, so_date opsional, submit_action draft|submit, dan
     * items[] berisi item_id, unit_id, qty_ordered. Harga khusus reject
     * dan saldo WH-DEFECT Siap Jual divalidasi service yang sama.
     * Header Idempotency-Key wajib, actor dari session.
     */
    public function rejectStore()
    {
        try {
            $actorId = $this->actorId();
            $input   = $this->normalizeStoreInput($this->jsonOrPostPayload(), 'submit');

            $this->ensureIdempotent('d1_so_reject_create_' . $actorId);

            $created = $this->rejectService->createRejectOrder($input, $actorId);
            $created['sales_order_id'] = (int) $created['id'];
            $created['customer_id']    = (int) $input['customer_id'];

            return $this->apiCreated(
                $created,
                "Sales Order Reject {$created['so_number']} berhasil disimpan ({$created['status']})."
            );
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    /**
     * API Buat Retur Penjualan.
     *
     * Payload sama dengan form web SalesReturnController::store():
     * delivery_order_id, claim_notes opsional, dan items[] berisi
     * delivery_order_item_id, unit_id opsional, qty_return. Batas
     * 24 jam sejak DO Diterima divalidasi service yang sama.
     * Header Idempotency-Key wajib, actor dari session.
     */
    public function returnStore()
    {
        try {
            $actorId = $this->actorId();
            $payload = $this->jsonOrPostPayload();
            unset($payload['created_by'], $payload['actor_id'], $payload['user_id']);

            $this->ensureIdempotent('d1_return_create_' . $actorId);

            $created = $this->returnService->submitReturn($payload, $actorId);
            $created['sales_return_id'] = (int) $created['id'];

            return $this->apiCreated(
                $created,
                "Pengajuan Retur {$created['return_number']} berhasil disimpan ({$created['status']})."
            );
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    /**
     * API Antrean Approval Retur Manager Sales.
     *
     * Isi sama dengan SalesReturnController::approvalQueue() web,
     * yaitu retur berstatus Verified Defect.
     */
    public function returnApprovalQueue()
    {
        try {
            $data = $this->returnQueryService->listByStatus([
                'status' => 'Verified Defect',
                'limit'  => 100,
            ]);

            return $this->apiSuccess($data, 'Antrean approval Retur berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    /**
     * API Approve Retur Verified Defect oleh Manager Sales.
     *
     * Memakai SalesReturnService yang sama dengan web. Header
     * Idempotency-Key wajib, actor dari session.
     */
    public function returnApprove(int $id)
    {
        try {
            $managerId = $this->actorId();

            $this->ensureIdempotent('d1_return_approve_' . $id . '_' . $managerId);

            $status = $this->returnService->approveVerifiedDefect($id, $managerId);

            return $this->apiSuccess([
                'id'              => $id,
                'sales_return_id' => $id,
                'status'          => $status,
            ], 'Dokumen Retur Verified Defect berhasil di-ACC (Approved).');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function updateDeliveryProgress(int $id)
    {
        try {
            $payload = (array) ($this->request->getJSON(true) ?? []);
            $idemKey = (string) $this->request->getHeaderLine('Idempotency-Key');
            $data    = $this->progressService->adjustProgress($id, $payload, $idemKey);

            return $this->apiSuccess($data, 'Progres pengiriman Sales Order berhasil diperbarui.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function returnsIndex()
    {
        try {
            $data = $this->returnQueryService->listByStatus((array) $this->request->getGet());
            return $this->apiSuccess($data, 'Daftar Retur Penjualan berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function returnShow(int $id)
    {
        try {
            $data = $this->returnQueryService->getById($id);
            return $this->apiSuccess($data, 'Detail Retur Penjualan berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function updateReturnStatus(int $id)
    {
        try {
            $payload = (array) ($this->request->getJSON(true) ?? []);
            $rawKey  = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
            $idemKey = $rawKey !== '' ? $rawKey : null;
            $data    = $this->returnStateService->updateStatus($id, $payload, $idemKey);

            return $this->apiSuccess($data, 'Status Retur Penjualan berhasil diperbarui.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    private function decideOrder(int $id, string $decision, string $notes)
    {
        $managerId = $this->actorId();

        if (! in_array($decision, ['APPROVE', 'REVISE'], true)) {
            throw DomainValidationException::badRequest('VAL-046', 'Keputusan approval tidak valid.', [
                'decision' => ['Keputusan wajib APPROVE atau REVISE.'],
            ]);
        }
        if ($decision === 'REVISE' && $notes === '') {
            throw DomainValidationException::unprocessable(
                'VAL-045',
                'Catatan revisi Manager Sales wajib diisi saat mengembalikan pesanan ke Draft.',
                ['notes' => ['Catatan revisi wajib diisi.']]
            );
        }

        $this->ensureIdempotent('d1_so_decide_' . $id . '_' . $managerId);

        $newStatus = $this->approvalService->decide($id, $decision, $notes, $managerId);

        return $this->apiSuccess([
            'id'             => $id,
            'sales_order_id' => $id,
            'decision'       => $decision,
            'status'         => $newStatus,
        ], "Status Sales Order berhasil diperbarui menjadi {$newStatus}.");
    }

    /**
     * Whitelist payload buat SO. Field actor pada body dibuang.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function normalizeStoreInput(array $payload, string $defaultAction = 'draft'): array
    {
        $submitAction = strtolower($this->stringField($payload, 'submit_action') !== ''
            ? $this->stringField($payload, 'submit_action')
            : $defaultAction);
        if (! in_array($submitAction, ['draft', 'submit'], true)) {
            throw DomainValidationException::badRequest('VAL-002', 'submit_action wajib draft atau submit.', [
                'submit_action' => ['Nilai wajib draft atau submit.'],
            ]);
        }

        $input = [
            'customer_id'   => (int) ($payload['customer_id'] ?? 0),
            'submit_action' => $submitAction,
            'items'         => [],
        ];

        $soDate = $this->stringField($payload, 'so_date');
        if ($soDate !== '') {
            $parts = explode('-', $soDate);
            if (count($parts) !== 3 || ! checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
                throw DomainValidationException::unprocessable('VAL-002', 'Format tanggal SO harus YYYY-MM-DD.', [
                    'so_date' => ['Format tanggal harus YYYY-MM-DD.'],
                ]);
            }
            $input['so_date'] = $soDate;
        }

        $rawItems = $payload['items'] ?? null;
        if (! is_array($rawItems) || $rawItems === []) {
            throw DomainValidationException::unprocessable('VAL-035', 'SO harus memiliki minimal satu item.', [
                'items' => ['SO harus memiliki minimal satu item.'],
            ]);
        }

        foreach ($rawItems as $idx => $line) {
            if (! is_array($line)) {
                throw DomainValidationException::unprocessable('VAL-036', 'Baris item SO tidak valid.', [
                    "items.{$idx}" => ['Baris item tidak valid.'],
                ]);
            }

            $qty = $line['qty_ordered'] ?? null;
            if (! is_scalar($qty) || is_bool($qty)) {
                throw DomainValidationException::unprocessable('VAL-036', 'Qty harus berupa angka lebih dari 0.', [
                    "items.{$idx}.qty_ordered" => ['Qty harus berupa angka lebih dari 0.'],
                ]);
            }

            $input['items'][] = [
                'item_id'     => (int) ($line['item_id'] ?? 0),
                'unit_id'     => (int) ($line['unit_id'] ?? 0),
                'qty_ordered' => (string) $qty,
            ];
        }

        return $input;
    }

    private function actorId(): int
    {
        $actorId = (int) (session()->get('user_id') ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unauthorized(
                'VAL-009',
                'Sesi berakhir karena tidak aktif. Silakan login kembali.'
            );
        }

        return $actorId;
    }

    /**
     * Idempotency-Key wajib pada POST mutasi. Exception Core diterjemahkan
     * ke exception D1 agar envelope error tetap sama dengan API D1 lain.
     */
    private function ensureIdempotent(string $scope): void
    {
        try {
            $this->idempotencyGuard->ensureUnique(
                $scope,
                (string) $this->request->getHeaderLine('Idempotency-Key')
            );
        } catch (CoreDomainValidationException $e) {
            throw new DomainValidationException(
                $e->getErrorCode(),
                $e->getMessage(),
                $e->getHttpStatus(),
                $e->getErrors(),
                $e
            );
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function stringField(array $payload, string $key): string
    {
        $value = $payload[$key] ?? '';

        return is_scalar($value) && ! is_bool($value) ? trim((string) $value) : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonOrPostPayload(): array
    {
        $json = $this->request->getJSON(true);

        return is_array($json) && $json !== [] ? $json : (array) $this->request->getPost();
    }
}
