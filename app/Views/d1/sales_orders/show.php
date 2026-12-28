<?php
$order    = isset($order) && is_array($order) ? $order : [];
$items    = isset($order['items']) && is_array($order['items']) ? $order['items'] : [];
$related  = isset($order['related_docs']) && is_array($order['related_docs']) ? $order['related_docs'] : ['pros' => [], 'dos' => [], 'rets' => []];
$logs     = isset($order['audit_logs']) && is_array($order['audit_logs']) ? $order['audit_logs'] : [];
$roleCode = (string) ($roleCode ?? session('role_code') ?? 'sales');
$soType   = strtoupper((string) ($order['so_type'] ?? 'REGULER'));
$isReject = $soType === 'REJECT';
$status   = (string) ($order['status'] ?? 'Draft');

$rawZone = strtoupper((string) ($order['hpp_zone'] ?? $order['hpp_zone_status'] ?? 'AMAN'));
$zone    = match ($rawZone) {
    'BAHAYA', 'ZONA_BAHAYA'         => 'BAHAYA',
    'PERINGATAN', 'ZONA_PERINGATAN' => 'PERINGATAN',
    default                         => 'AMAN',
};

$soDateVal = (string) ($order['so_date'] ?? $order['order_date'] ?? '');
$backUrl   = (string) ($backUrl ?? ($roleCode === 'manager_sales' ? site_url('manager-so/sales-orders') : site_url('sales/orders')));

$grossAmt = (string) ($order['gross_amount'] ?? $order['subtotal_amount'] ?? '0.00');
$discAmt  = (string) ($order['total_discount_amount'] ?? $order['discount_amount'] ?? '0.00');
$netAmt   = (string) ($order['net_amount'] ?? $order['total_amount'] ?? '0.00');

$approvalLevel = strtoupper(trim((string) ($order['approval_level'] ?? '')));
$rawReasons    = $order['approval_reasons'] ?? [];
if (is_string($rawReasons)) {
    $decoded = json_decode($rawReasons, true);
    $rawReasons = is_array($decoded) ? $decoded : [];
}
$approvalReasons = is_array($rawReasons) ? $rawReasons : [];
$canApproveThis  = in_array($status, ['Submitted', 'Pending Approval'], true)
    && ! empty($order['id'])
    && (
        ($approvalLevel === 'DIREKSI' && $roleCode === 'manajemen')
        || ($approvalLevel !== 'DIREKSI' && in_array($roleCode, ['manager_sales', 'manajemen'], true))
    );
$guaranteeStatus = strtoupper(trim((string) ($order['guarantee_status'] ?? '')));
$hasCreditSnap   = ($order['credit_limit_snapshot'] ?? null) !== null || ($order['credit_exposure_snapshot'] ?? null) !== null;

$perms             = (array) (session('permissions') ?? []);
$canConfirmPayment = (bool) ($canConfirmPayment ?? (strtolower(trim($roleCode)) === 'sales' || in_array('d1.payment.confirm', $perms, true)));
$relatedDos        = is_array($related['dos'] ?? null) ? $related['dos'] : [];
$todayWib          = \App\Libraries\AppClock::todayWib();
$draftReadiness    = isset($draftReadiness) && is_array($draftReadiness) ? $draftReadiness : ['state' => 'NORMAL', 'label' => '', 'shortage_amount' => '0.00', 'confirmed_dp_amount' => '0.00', 'available_credit' => '0.00', 'exceeds_limit' => false, 'can_lunas_dulu' => false, 'can_dp' => false, 'lunas_dulu_disabled_reason' => null, 'unpaid_dos' => []];
$paymentHistory    = isset($paymentHistory) && is_array($paymentHistory) ? $paymentHistory : [];
$readyState        = (string) ($draftReadiness['state'] ?? 'NORMAL');
$unpaidDos         = is_array($draftReadiness['unpaid_dos'] ?? null) ? $draftReadiness['unpaid_dos'] : [];

$totalBaseQty = '0.0000';
foreach ($items as $it) {
    $totalBaseQty = bcadd($totalBaseQty, (string) ($it['qty_ordered_base'] ?? '0'), 4);
}
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <a href="<?= esc($backUrl) ?>" class="jfn-back-link"><i class="bi bi-arrow-left"></i> <?= esc(lang('Sales.so.back_to_list')) ?></a>
        <div class="jfn-so-title-row">
            <span class="jfn-doc-pill jfn-doc-so jfn-mono ux-fs-1-35rem fw-semibold ux-p-6px-14px ux-r-4px" >
                <?= esc((string) ($order['so_number'] ?? '-')) ?>
            </span>
            <span class="jfn-chip <?= $isReject ? 'jfn-chip-amber' : 'jfn-chip-gray' ?>"><?= esc(ucfirst(strtolower($soType))) ?></span>
            <?php
            $statusChip = match ($status) {
                'Approved'            => 'jfn-chip-green',
                'Fully Delivered'     => 'jfn-chip-green-outline',
                'Partially Delivered' => 'jfn-chip-blue',
                'Pending Approval'    => 'jfn-chip-amber',
                'Submitted'           => 'jfn-chip-bluegray',
                default               => 'jfn-chip-gray',
            };
            ?>
            <span class="jfn-chip <?= $statusChip ?>">
                <?= esc($status) ?>
            </span>
            <?php if (! $isReject): ?>
                <span class="jfn-chip <?= $zone === 'PERINGATAN' ? 'jfn-chip-amber' : ($zone === 'BAHAYA' ? 'jfn-chip-red' : 'jfn-chip-green') ?>">
                    Zona <?= esc(ucfirst(strtolower($zone))) ?>
                </span>
            <?php endif; ?>
            <?php if ($approvalLevel !== ''): ?>
                <span class="jfn-chip <?= $approvalLevel === 'DIREKSI' ? 'jfn-chip-red' : ($approvalLevel === 'MANAGER_SO' ? 'jfn-chip-amber' : 'jfn-chip-green') ?>">
                    Approval: <?= esc($approvalLevel) ?>
                </span>
            <?php endif; ?>
        </div>
    </div>
    <div class="jfn-page-actions">
        <?php if ($roleCode === 'sales' && $status === 'Draft' && ! empty($order['id'])): ?>
            <a href="<?= site_url('sales/orders/' . $order['id'] . '/edit') ?>" class="btn-jfn-secondary">
                <i class="bi bi-pencil"></i> <?= esc(lang('Sales.so.edit_draft_btn')) ?>
            </a>
        <?php endif; ?>
        <?php if (! empty($order['id'])): ?>
            <a href="<?= site_url('sales/orders/' . $order['id'] . '/export-pdf') ?>" target="_blank" rel="noopener" class="btn-jfn-danger-outline">
                <i class="bi bi-file-earmark-pdf"></i> <?= esc(lang('Sales.so.download_pdf')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($soFlashErr = session()->getFlashdata('error')): ?>
    <div class="jfn-alert jfn-alert-danger mt-3" role="alert">
        <i class="bi bi-exclamation-octagon-fill me-2"></i>
        <div><?= esc((string) $soFlashErr) ?></div>
    </div>
<?php endif; ?>

<?php if ($isReject): ?>
    <div class="jfn-alert jfn-alert-warning mt-3">
        <div>
            <?= esc(lang('Sales.so.reject_banner')) ?>
        </div>
    </div>
<?php endif; ?>

<?php if (! empty($order['revision_notes'])): ?>
    <div class="jfn-so-banner-note mt-3">
        <i class="bi bi-chat-square-text-fill fs-5"></i>
        <div>
            <strong><?= esc(lang('Sales.so.revision_notes_title')) ?></strong> <?= esc((string) $order['revision_notes']) ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($readyState !== 'NORMAL' && $status === 'Draft'): ?>
    <div class="jfn-info-card mt-3 <?= $readyState === 'READY' ? 'border-success' : 'jfn-info-card--amber' ?>">
        <div class="jfn-card-header">
            <h2 class="jfn-h3 mb-0">
                <i class="bi <?= $readyState === 'READY' ? 'bi-check-circle-fill text-success' : 'bi-hourglass-split text-warning' ?> me-2"></i>
                Status Limit Kredit Draft: <?= esc((string) $draftReadiness['label']) ?>
            </h2>
            <span class="jfn-chip <?= $readyState === 'READY' ? 'jfn-chip-green' : 'jfn-chip-amber' ?>"><?= esc((string) $draftReadiness['label']) ?></span>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="jfn-kv-label">Limit Kredit Tersedia</div>
                <div class="jfn-kv-value jfn-mono">Rp <?= number_format((float) ($draftReadiness['available_credit'] ?? 0), 0, ',', '.') ?></div>
            </div>
            <div class="col-md-4">
                <div class="jfn-kv-label">Nominal Kekurangan</div>
                <div class="jfn-kv-value jfn-mono <?= (float) ($draftReadiness['shortage_amount'] ?? 0) > 0 ? 'text-danger fw-semibold' : 'text-success fw-semibold' ?>">
                    Rp <?= number_format((float) ($draftReadiness['shortage_amount'] ?? 0), 0, ',', '.') ?>
                </div>
            </div>
            <div class="col-md-4">
                <div class="jfn-kv-label">DP Terkonfirmasi SO Ini</div>
                <div class="jfn-kv-value jfn-mono">Rp <?= number_format((float) ($draftReadiness['confirmed_dp_amount'] ?? 0), 0, ',', '.') ?></div>
                <?php
                $plannedDp   = (float) ($order['guarantee_value'] ?? 0);
                $confirmedDp = (float) ($draftReadiness['confirmed_dp_amount'] ?? 0);
                ?>
                <?php if ($plannedDp > $confirmedDp): ?>
                    <div class="jfn-caption text-warning mt-1">
                        Rencana DP di form: <strong class="jfn-mono">Rp <?= number_format($plannedDp, 0, ',', '.') ?></strong> (belum dikonfirmasi — klik <strong>Konfirmasi DP</strong> di bawah).
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (! empty($draftReadiness['lunas_dulu_disabled_reason'])): ?>
            <div class="jfn-alert jfn-alert-info py-2 mb-3">
                <i class="bi bi-info-circle me-1"></i>
                <span><?= esc((string) $draftReadiness['lunas_dulu_disabled_reason']) ?></span>
            </div>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <?php if ($roleCode === 'sales' && $readyState === 'READY'): ?>
                <form method="post" action="<?= site_url('sales/orders/' . $order['id'] . '/submit') ?>" data-jfn-lock-submit class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn-jfn-primary">
                        <i class="bi bi-send-check me-1"></i> Submit SO ke Approval
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($roleCode === 'sales' && ! empty($draftReadiness['exceeds_limit'])): ?>
                <button type="button" class="btn-jfn-primary" data-bs-toggle="modal" data-bs-target="#modalConfirmDp">
                    <i class="bi bi-cash-coin me-1"></i> Konfirmasi DP
                </button>
            <?php endif; ?>

            <?php if ($roleCode === 'sales' && (float) ($draftReadiness['confirmed_dp_amount'] ?? 0) > 0): ?>
                <form method="post" action="<?= site_url('sales/orders/' . $order['id'] . '/refund-dp') ?>" onsubmit="return confirm('Tandai seluruh DP terkonfirmasi pada Draft SO ini sebagai REFUNDED?');" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="refund_notes" value="DP direfund karena pembatalan/revisi Draft SO.">
                    <button type="submit" class="btn-jfn-danger-outline">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Refund DP
                    </button>
                </form>
            <?php endif; ?>

            <a href="<?= site_url('logistics/delivery-orders') ?>" class="btn-jfn-secondary">
                <i class="bi bi-box-arrow-up-right me-1"></i> Ke Halaman Pembayaran DO
            </a>
        </div>

        <?php if ($unpaidDos !== []): ?>
            <div class="border-top pt-3">
                <div class="jfn-kv-label mb-2">Daftar Piutang Customer (DO Billable Belum Lunas)</div>
                <div class="jfn-table-wrap">
                    <table class="jfn-table">
                        <thead>
                            <tr>
                                <th>No. DO</th>
                                <th>No. SO</th>
                                <th>Jatuh Tempo</th>
                                <th class="jfn-num">Nilai Tagihan</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($unpaidDos as $udo): ?>
                                <tr>
                                    <td class="jfn-mono fw-semibold"><?= esc((string) $udo['do_number']) ?></td>
                                    <td class="jfn-mono"><?= esc((string) $udo['so_number']) ?></td>
                                    <td class="jfn-mono">
                                        <?= formatDisplayWib($udo['payment_due_date'] ?? null, 'd/m/Y', '—') ?>
                                        <?php if ((int) ($udo['days_overdue'] ?? 0) > 0): ?>
                                            <span class="jfn-chip jfn-chip-red ms-1">Lewat <?= (int) $udo['days_overdue'] ?> hr</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="jfn-num jfn-mono fw-semibold">Rp <?= number_format((float) $udo['amount'], 0, ',', '.') ?></td>
                                    <td class="text-end">
                                        <?php if ($roleCode === 'sales'): ?>
                                            <button type="button" class="btn-jfn-secondary btn-jfn-sm"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalConfirmDoPay"
                                                data-do-id="<?= (int) $udo['id'] ?>"
                                                data-do-number="<?= esc((string) $udo['do_number'], 'attr') ?>"
                                                data-do-amount="<?= esc((string) $udo['amount'], 'attr') ?>">
                                                Konfirmasi Lunas
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($paymentHistory !== []): ?>
    <div class="jfn-info-card mt-3">
        <div class="jfn-card-header">
            <h2 class="jfn-h3 mb-0"><i class="bi bi-receipt-cutoff me-1"></i><?= esc(lang('Sales.so.payment_history_title')) ?></h2>
            <span class="jfn-chip jfn-chip-indigo"><?= esc(lang('Sales.so.records_count', ['count' => count($paymentHistory)])) ?></span>
        </div>
        <div class="jfn-table-wrap">
            <table class="jfn-table">
                <thead>
                    <tr>
                        <th><?= esc(lang('Sales.so.col_pay_date')) ?></th>
                        <th><?= esc(lang('Sales.so.col_pay_type')) ?></th>
                        <th><?= esc(lang('Sales.so.col_pay_method')) ?></th>
                        <th><?= esc(lang('Sales.so.col_pay_ref')) ?></th>
                        <th class="jfn-num"><?= esc(lang('Sales.so.col_amount')) ?></th>
                        <th><?= esc(lang('Sales.so.col_status')) ?></th>
                        <th><?= esc(lang('Sales.so.col_confirmed_by')) ?></th>
                        <th class="text-end"><?= esc(lang('Sales.so.col_proof')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paymentHistory as $ph): ?>
                        <tr>
                            <td class="jfn-mono"><?= formatDisplayWib($ph['payment_date'] ?? null, 'd/m/Y', '—') ?></td>
                            <td>
                                <span class="jfn-chip <?= ($ph['payment_type'] ?? '') === 'DP' ? 'jfn-chip-blue' : 'jfn-chip-gray' ?>">
                                    <?= esc((string) ($ph['payment_type'] ?? '-')) ?>
                                </span>
                                <?php if (! empty($ph['do_number'])): ?>
                                    <div class="jfn-caption jfn-mono"><?= esc((string) $ph['do_number']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= esc((string) ($ph['payment_method'] ?? '-')) ?></td>
                            <td class="jfn-mono fw-semibold"><?= esc((string) ($ph['payment_reference'] ?? '-')) ?></td>
                            <td class="jfn-num jfn-mono fw-semibold">Rp <?= number_format((float) ($ph['amount'] ?? 0), 0, ',', '.') ?></td>
                            <td>
                                <span class="jfn-chip <?= ($ph['status'] ?? '') === 'REFUNDED' ? 'jfn-chip-red' : 'jfn-chip-green' ?>">
                                    <?= esc((string) ($ph['status'] ?? 'CONFIRMED')) ?>
                                </span>
                            </td>
                            <td>
                                <div><?= esc((string) ($ph['confirmed_by_name'] ?? 'Sales')) ?></div>
                                <div class="jfn-caption"><?= formatDisplayWib($ph['confirmed_at'] ?? null, 'd/m/Y H:i', '—') ?></div>
                            </td>
                            <td class="text-end">
                                <?php if (! empty($ph['proof_path'])): ?>
                                    <a href="<?= site_url('sales/payments/' . (int) $ph['id'] . '/proof') ?>" target="_blank" rel="noopener" class="btn-jfn-secondary btn-jfn-sm">
                                        <i class="bi bi-file-earmark-arrow-down me-1"></i><?= esc(lang('Sales.so.view_proof_btn')) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php if ($roleCode === 'sales' && $status === 'Draft' && ! empty($order['id'])): ?>
    <div class="modal fade" id="modalConfirmDp" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="post" action="<?= site_url('sales/orders/' . $order['id'] . '/confirm-dp') ?>" enctype="multipart/form-data" class="modal-content">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title">Konfirmasi Pembayaran DP — <?= esc((string) ($order['so_number'] ?? '')) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body row g-3">
                    <div class="col-12">
                        <div class="alert alert-warning py-2 mb-0">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            <strong>Pastikan dana sudah diterima</strong> sebelum mengonfirmasi DP. File bukti transfer wajib diunggah untuk metode Transfer (JPG, PNG, atau PDF maks. 2 MB).
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label jfn-label">Nominal DP (Rp) *</label>
                        <?php
                        $prefillDp = max(
                            (float) ($draftReadiness['shortage_amount'] ?? 0),
                            (float) ($order['guarantee_value'] ?? 0) - (float) ($draftReadiness['confirmed_dp_amount'] ?? 0)
                        );
                        ?>
                        <input type="text" inputmode="numeric" name="amount" class="form-control jfn-num jfn-rp-input" value="<?= esc(number_format(round($prefillDp), 0, ',', '.')) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label jfn-label">Tanggal Bayar *</label>
                        <input type="date" name="payment_date" class="form-control" value="<?= esc($todayWib) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label jfn-label">Metode Pembayaran *</label>
                        <select name="payment_method" class="form-select" required>
                            <option value="TRANSFER">Transfer Bank</option>
                            <option value="TUNAI">Tunai</option>
                            <option value="GIRO">Giro</option>
                            <option value="LAINNYA">Lainnya</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label jfn-label">Nomor Referensi (Unik) *</label>
                        <input type="text" name="payment_reference" class="form-control jfn-mono" maxlength="80" placeholder="Contoh: TRF-BCA-20261222-001" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label jfn-label">File Bukti Transfer (JPG/PNG/PDF, maks. 2 MB)</label>
                        <input type="file" name="proof_file" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
                    </div>
                    <div class="col-12">
                        <label class="form-label jfn-label">Catatan</label>
                        <textarea name="notes" rows="2" class="form-control" placeholder="Keterangan tambahan pembayaran DP..."></textarea>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="confirm_received" value="1" id="chkConfirmDpReceived" required>
                            <label class="form-check-label fw-semibold" for="chkConfirmDpReceived">Pastikan dana sudah diterima di rekening/kas perusahaan.</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn-jfn-primary">Konfirmasi DP</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="modalConfirmDoPay" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form method="post" id="formConfirmDoPay" action="" enctype="multipart/form-data" class="modal-content">
                <?= csrf_field() ?>
                <input type="hidden" name="return_so_id" value="<?= (int) $order['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title">Konfirmasi Pelunasan DO <span id="modalDoPayNumber" class="jfn-mono"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body row g-3">
                    <div class="col-12">
                        <div class="alert alert-warning py-2 mb-0">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            <strong>Pastikan dana sudah diterima</strong> sebelum menandai DO sebagai LUNAS.
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label jfn-label">Nominal (Rp) *</label>
                        <input type="text" inputmode="numeric" name="amount" id="modalDoPayAmount" class="form-control jfn-num jfn-rp-input" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label jfn-label">Tanggal Bayar *</label>
                        <input type="date" name="payment_date" class="form-control" value="<?= esc($todayWib) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label jfn-label">Metode Pembayaran *</label>
                        <select name="payment_method" class="form-select" required>
                            <option value="TRANSFER">Transfer Bank</option>
                            <option value="TUNAI">Tunai</option>
                            <option value="GIRO">Giro</option>
                            <option value="LAINNYA">Lainnya</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label jfn-label">Nomor Referensi (Unik) *</label>
                        <input type="text" name="payment_reference" class="form-control jfn-mono" maxlength="80" placeholder="Contoh: TRF-MANDIRI-20261222-002" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label jfn-label">File Bukti Transfer (JPG/PNG/PDF, maks. 2 MB)</label>
                        <input type="file" name="proof_file" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
                    </div>
                    <div class="col-12">
                        <label class="form-label jfn-label">Catatan</label>
                        <textarea name="notes" rows="2" class="form-control" placeholder="Keterangan pelunasan DO..."></textarea>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="confirm_received" value="1" id="chkConfirmDoReceived" required>
                            <label class="form-check-label fw-semibold" for="chkConfirmDoReceived">Pastikan dana sudah diterima di rekening/kas perusahaan.</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn-jfn-primary">Konfirmasi Lunas</button>
                </div>
            </form>
        </div>
    </div>
    <script>
        (function () {
            function formatRpInput(el) {
                const digits = String(el.value || '').replace(/\D/g, '');
                el.value = digits === '' ? '' : Number(digits).toLocaleString('id-ID');
            }
            document.querySelectorAll('.jfn-rp-input').forEach(function (el) {
                el.addEventListener('input', function () { formatRpInput(el); });
            });
            const modalEl = document.getElementById('modalConfirmDoPay');
            if (!modalEl) return;
            modalEl.addEventListener('show.bs.modal', function (evt) {
                const btn = evt.relatedTarget;
                if (!btn) return;
                const doId = btn.getAttribute('data-do-id') || '0';
                const doNum = btn.getAttribute('data-do-number') || '';
                const doAmt = Number(btn.getAttribute('data-do-amount') || 0);
                document.getElementById('formConfirmDoPay').action = '<?= site_url('sales/payments/do') ?>/' + doId + '/confirm';
                document.getElementById('modalDoPayNumber').textContent = doNum;
                document.getElementById('modalDoPayAmount').value = doAmt > 0 ? Math.round(doAmt).toLocaleString('id-ID') : '';
            });
        })();
    </script>
<?php endif; ?>

<?php if ($canApproveThis): ?>
    <div class="jfn-info-card jfn-info-card--amber mt-3">
        <div class="jfn-card-header">
            <h2 class="jfn-h3"><?= esc($approvalLevel === 'DIREKSI' ? lang('Sales.so.decision_title_direksi') : lang('Sales.so.decision_title_manager')) ?></h2>
            <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Sales.so.decision_level_badge', ['level' => $approvalLevel !== '' ? $approvalLevel : 'MANAGER_SO'])) ?></span>
        </div>
        <form method="post" action="<?= site_url('manager-so/so-approval/' . $order['id'] . '/decide') ?>" data-jfn-lock-submit class="row g-2 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="decision" id="soApprovalDecision" value="<?= esc((string) old('decision', '')) ?>">
            <?php if (($order['settlement_option'] ?? '') === 'JAMINAN'): ?>
                <div class="col-lg-3">
                    <label class="form-label jfn-label"><?= esc(lang('Sales.so.decision_guarantee_status')) ?></label>
                    <select name="guarantee_status" class="form-select">
                        <option value="AKTIF" <?= $guaranteeStatus === 'AKTIF' ? 'selected' : '' ?>>AKTIF</option>
                        <option value="DICAIRKAN" <?= $guaranteeStatus === 'DICAIRKAN' ? 'selected' : '' ?>>DICAIRKAN</option>
                        <option value="DIKEMBALIKAN" <?= $guaranteeStatus === 'DIKEMBALIKAN' ? 'selected' : '' ?>>DIKEMBALIKAN</option>
                    </select>
                </div>
            <?php endif; ?>
            <div class="<?= ($order['settlement_option'] ?? '') === 'JAMINAN' ? 'col-lg-5' : 'col-lg-7' ?>">
                <label class="form-label jfn-label"><?= esc(lang('Sales.so.decision_notes_label')) ?></label>
                <input type="text" name="notes" class="form-control" value="<?= esc((string) old('notes', '')) ?>" placeholder="<?= esc(lang('Sales.so.decision_notes_ph'), 'attr') ?>">
            </div>
            <div class="<?= ($order['settlement_option'] ?? '') === 'JAMINAN' ? 'col-lg-4' : 'col-lg-5' ?> d-flex flex-wrap justify-content-lg-end gap-2">
                <button type="submit" name="decision" value="REVISE" onclick="document.getElementById('soApprovalDecision').value='REVISE';" class="btn-jfn-danger-outline">
                    <i class="bi bi-arrow-return-left"></i> <?= esc(lang('Sales.so.decision_btn_revise')) ?>
                </button>
                <button type="submit" name="decision" value="APPROVE" onclick="document.getElementById('soApprovalDecision').value='APPROVE';" class="btn-jfn-primary">
                    <i class="bi bi-check2-circle"></i> <?= esc(lang('Sales.so.decision_btn_approve')) ?>
                </button>
            </div>
        </form>
    </div>
<?php elseif (in_array($status, ['Submitted', 'Pending Approval'], true) && $approvalLevel === 'DIREKSI' && $roleCode === 'manager_sales'): ?>
    <div class="jfn-alert jfn-alert-info mt-3">
        <i class="bi bi-info-circle me-1"></i>
        <span><?= esc(lang('Sales.so.decision_direksi_info')) ?></span>
    </div>
<?php endif; ?>

<?php if ($approvalLevel !== '' || $approvalReasons !== [] || $hasCreditSnap || ! empty($order['non_profit_reason']) || ! empty($order['settlement_option'])): ?>
    <div class="jfn-info-card mt-3">
        <div class="jfn-card-header">
            <h2 class="jfn-h3"><?= esc(lang('Sales.so.summary_card_title')) ?></h2>
            <?php if ($approvalLevel !== ''): ?>
                <span class="jfn-chip <?= $approvalLevel === 'DIREKSI' ? 'jfn-chip-red' : ($approvalLevel === 'MANAGER_SO' ? 'jfn-chip-amber' : 'jfn-chip-green') ?>">
                    <?= esc($approvalLevel) ?>
                </span>
            <?php endif; ?>
        </div>
        <div class="row g-3">
            <?php if ($approvalReasons !== []): ?>
                <div class="col-12">
                    <div class="jfn-kv-label mb-1">Alasan Eskalasi Approval</div>
                    <div class="d-flex flex-wrap gap-1">
                        <?php foreach ($approvalReasons as $rs): ?>
                            <span class="jfn-chip jfn-chip-amber"><?= esc((string) $rs) ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="col-md-3">
                <div class="jfn-kv-label"><?= esc(lang('Sales.so.snap_credit_limit')) ?></div>
                <div class="jfn-kv-value jfn-mono">Rp <?= number_format((float) ($order['credit_limit_snapshot'] ?? 0), 0, ',', '.') ?></div>
            </div>
            <div class="col-md-3">
                <div class="jfn-kv-label"><?= esc(lang('Sales.so.snap_exposure')) ?></div>
                <div class="jfn-kv-value jfn-mono">Rp <?= number_format((float) ($order['credit_exposure_snapshot'] ?? 0), 0, ',', '.') ?></div>
            </div>
            <div class="col-md-3">
                <div class="jfn-kv-label"><?= esc(lang('Sales.so.snap_arrears')) ?></div>
                <div class="jfn-kv-value jfn-mono <?= (float) ($order['arrears_amount_snapshot'] ?? 0) > 0 ? 'text-danger fw-semibold' : '' ?>">Rp <?= number_format((float) ($order['arrears_amount_snapshot'] ?? 0), 0, ',', '.') ?></div>
            </div>
            <div class="col-md-3">
                <div class="jfn-kv-label"><?= esc(lang('Sales.so.min_guarantee_req')) ?></div>
                <div class="jfn-kv-value jfn-mono">Rp <?= number_format((float) ($order['required_guarantee_amount'] ?? 0), 0, ',', '.') ?></div>
            </div>

            <?php if (! empty($order['non_profit_reason'])): ?>
                <div class="col-md-4">
                    <div class="jfn-kv-label">Alasan Non-Profit (Di Bawah HPP)</div>
                    <div class="jfn-kv-value"><span class="jfn-chip jfn-chip-red"><?= esc((string) $order['non_profit_reason']) ?></span></div>
                </div>
                <div class="col-md-8">
                    <div class="jfn-kv-label">Catatan Non-Profit</div>
                    <div class="jfn-kv-value"><?= esc((string) ($order['non_profit_notes'] ?? '—')) ?></div>
                </div>
            <?php endif; ?>

            <?php if (! empty($order['settlement_option'])): ?>
                <div class="col-md-3">
                    <div class="jfn-kv-label">Opsi Penyelesaian Kredit</div>
                    <div class="jfn-kv-value"><span class="jfn-chip jfn-chip-indigo"><?= esc((string) $order['settlement_option']) ?></span></div>
                </div>
                <?php if ($order['settlement_option'] === 'JAMINAN'): ?>
                    <div class="col-md-3">
                        <div class="jfn-kv-label">Jenis &amp; Nilai Jaminan</div>
                        <div class="jfn-kv-value jfn-mono"><?= esc((string) ($order['guarantee_type'] ?? '-')) ?> &bull; Rp <?= number_format((float) ($order['guarantee_value'] ?? 0), 0, ',', '.') ?></div>
                    </div>
                    <div class="col-md-3">
                        <div class="jfn-kv-label">No. Dokumen / Jatuh Tempo</div>
                        <div class="jfn-kv-value jfn-mono"><?= esc((string) ($order['guarantee_doc_number'] ?: '—')) ?> / <?= formatDisplayWib(! empty($order['guarantee_due_date']) ? (string) $order['guarantee_due_date'] : null, 'd/m/Y', '—') ?></div>
                    </div>
                    <div class="col-md-3">
                        <div class="jfn-kv-label">Status Jaminan</div>
                        <div class="jfn-kv-value">
                            <span class="jfn-chip <?= $guaranteeStatus === 'DIKEMBALIKAN' ? 'jfn-chip-green' : ($guaranteeStatus === 'DICAIRKAN' ? 'jfn-chip-red' : 'jfn-chip-amber') ?>">
                                <?= esc($guaranteeStatus !== '' ? $guaranteeStatus : 'AKTIF') ?>
                            </span>
                        </div>
                    </div>
                    <?php if (! empty($order['guarantee_notes'])): ?>
                        <div class="col-12">
                            <div class="jfn-kv-label">Catatan Jaminan</div>
                            <div class="jfn-kv-value"><?= esc((string) $order['guarantee_notes']) ?></div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="jfn-info-card mt-3">
    <div class="jfn-card-header">
        <h2 class="jfn-h3"><?= esc(lang('Sales.so.sec1_header')) ?></h2>
    </div>
    <div class="row g-3">
        <div class="col-md-4">
            <div class="jfn-kv-label"><?= esc(lang('Sales.so.col_customer')) ?></div>
            <div class="jfn-kv-value">
                <span class="jfn-doc-pill jfn-doc-code me-1"><?= esc((string) ($order['customer_code'] ?? '-')) ?></span>
                <span class="fw-semibold"><?= esc((string) ($order['customer_name'] ?? '-')) ?></span>
            </div>
        </div>
        <div class="col-md-4">
            <div class="jfn-kv-label"><?= esc(lang('Sales.so.col_date')) ?></div>
            <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib($soDateVal !== '' ? $soDateVal : null, 'd/m/Y', '—') ?></div>
        </div>
        <div class="col-md-4">
            <div class="jfn-kv-label"><?= esc(lang('Sales.so.shipping_address')) ?></div>
            <div class="jfn-kv-value"><?= esc((string) ($order['shipping_address'] ?: '-')) ?></div>
        </div>

        <div class="col-md-4">
            <div class="jfn-kv-label"><?= esc(lang('Sales.so.created_by')) ?></div>
            <div class="jfn-kv-value">
                <?= esc((string) ($order['created_by_name'] ?? 'Sales Staff')) ?>
                <?php if (! empty($order['created_at'])): ?>
                    <span class="jfn-caption">(<?= formatDisplayWib((string) $order['created_at'], 'd/m/Y H:i', '—') ?>)</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-md-4">
            <div class="jfn-kv-label"><?= esc(lang('Sales.so.approved_by')) ?></div>
            <div class="jfn-kv-value"><?= esc((string) ($order['approved_by_name'] ?? '—')) ?></div>
        </div>
        <div class="col-md-4">
            <div class="jfn-kv-label"><?= esc(lang('Sales.so.approved_at')) ?></div>
            <div class="jfn-kv-value jfn-mono"><?= formatDisplayWib(! empty($order['approved_at']) ? (string) $order['approved_at'] : null, 'd/m/Y H:i', '—') ?></div>
        </div>
    </div>
</div>

<div class="jfn-card mt-3">
    <div class="jfn-card-header">
        <h2 class="jfn-h3"><?= esc(lang('Sales.so.items_detail_title')) ?></h2>
    </div>
    <div class="jfn-table-wrap">
        <table class="jfn-table">
            <thead>
                <tr>
                    <th><?= esc(lang('Sales.so.th_item_fg_plain')) ?></th>
                    <th><?= esc(lang('Sales.so.th_unit_conv')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.so.th_qty_ordered')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.so.th_qty_delivered')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.so.th_qty_remaining')) ?></th>
                    <th class="jfn-num"><?= esc($isReject ? lang('Sales.so.th_reject_price') : lang('Sales.so.th_normal_price')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.so.th_discount')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.so.th_net_price')) ?></th>
                    <th class="jfn-num"><?= esc(lang('Sales.so.th_subtotal_net')) ?></th>
                    <th><?= esc(lang('Sales.so.th_zone')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <?php
                    $factor   = max(0.0001, (float) ($it['conversion_factor_snapshot'] ?? 1));
                    $qtyOrd   = (float) ($it['qty_ordered'] ?? 0);
                    $qtyDel   = (float) ($it['qty_delivered'] ?? 0);
                    $qtyRem   = max(0, $qtyOrd - $qtyDel);
                    $qtyOrdB  = (float) ($it['qty_ordered_base'] ?? ($qtyOrd * $factor));
                    $qtyDelB  = (float) ($it['qty_delivered_base'] ?? ($qtyDel * $factor));
                    $qtyRemB  = max(0, $qtyOrdB - $qtyDelB);
                    $unitCode = (string) ($it['unit_code'] ?? 'PCS');

                    $normUnit = (float) ($it['base_unit_price'] ?? $it['normal_price_unit_snapshot'] ?? 0);
                    $normBase = $normUnit / $factor;
                    $netUnit  = (float) ($it['net_unit_price'] ?? 0);
                    $netBase  = $netUnit / $factor;
                    $discLine = (float) ($it['tiered_discount_amount'] ?? $it['discount_final_amount'] ?? 0);
                    $subNet   = (float) ($it['subtotal_net'] ?? $it['line_subtotal_net'] ?? 0);
                    $pct      = $qtyOrd > 0 ? min(100, round(($qtyDel / $qtyOrd) * 100)) : 0;

                    $rawItemZone = strtoupper((string) ($it['hpp_zone'] ?? $it['item_zone'] ?? 'AMAN'));
                    $itemZone    = match ($rawItemZone) {
                        'BAHAYA', 'ZONA_BAHAYA'         => 'BAHAYA',
                        'PERINGATAN', 'ZONA_PERINGATAN' => 'PERINGATAN',
                        default                         => 'AMAN',
                    };
                    ?>
                    <tr>
                        <td>
                            <span class="jfn-doc-pill jfn-doc-code mb-1"><?= esc((string) ($it['item_code'] ?? $it['item_sku'] ?? '-')) ?></span>
                            <div class="fw-semibold"><?= esc((string) ($it['item_name'] ?? '-')) ?></div>
                        </td>
                        <td class="jfn-nowrap">
                            <span class="jfn-so-unit-pill"><?= esc($unitCode) ?> &bull; @<?= number_format($factor, 0, ',', '.') ?> PCS</span>
                        </td>
                        <td class="jfn-num">
                            <div class="fw-semibold"><?= number_format($qtyOrd, 0, ',', '.') ?> <?= esc($unitCode) ?></div>
                            <span class="jfn-so-submeta"><?= number_format($qtyOrdB, 0, ',', '.') ?> PCS</span>
                        </td>
                        <td class="jfn-num">
                            <div class="fw-semibold"><?= number_format($qtyDel, 0, ',', '.') ?> <?= esc($unitCode) ?></div>
                            <span class="jfn-so-submeta"><?= number_format($qtyDelB, 0, ',', '.') ?> PCS</span>
                            <div class="jfn-progress mt-1">
                                <div class="jfn-progress-bar ux-dyn-width" style="--u-width:<?= $pct ?>%"></div>
                            </div>
                        </td>
                        <td class="jfn-num">
                            <div class="fw-semibold"><?= number_format($qtyRem, 0, ',', '.') ?> <?= esc($unitCode) ?></div>
                            <span class="jfn-so-submeta"><?= number_format($qtyRemB, 0, ',', '.') ?> PCS</span>
                        </td>
                        <td class="jfn-num">
                            <div class="jfn-mono">Rp <?= number_format($normUnit, 0, ',', '.') ?>/<?= esc($unitCode) ?></div>
                            <span class="jfn-so-submeta">Rp <?= number_format($normBase, 0, ',', '.') ?>/PCS</span>
                        </td>
                        <td class="jfn-num jfn-mono text-danger">
                            - Rp <?= number_format($discLine, 0, ',', '.') ?>
                        </td>
                        <td class="jfn-num">
                            <div class="fw-semibold jfn-mono">Rp <?= number_format($netUnit, 0, ',', '.') ?>/<?= esc($unitCode) ?></div>
                            <span class="jfn-so-submeta">Rp <?= number_format($netBase, 0, ',', '.') ?>/PCS</span>
                        </td>
                        <td class="jfn-num fw-semibold jfn-mono">Rp <?= number_format($subNet, 0, ',', '.') ?></td>
                        <td class="jfn-nowrap">
                            <?php if ($isReject): ?>
                                <span class="jfn-chip jfn-chip-gray">WH-DEFECT</span>
                            <?php else: ?>
                                <span class="jfn-chip <?= $itemZone === 'PERINGATAN' ? 'jfn-chip-amber' : ($itemZone === 'BAHAYA' ? 'jfn-chip-red' : 'jfn-chip-green') ?>">
                                    <?= esc(ucfirst(strtolower($itemZone))) ?>
                                </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-3 mt-1">
    <?php if ($relatedDos !== []): ?>
        <div class="col-12">
            <div class="jfn-info-card">
                <div class="jfn-card-header">
                    <h2 class="jfn-h3"><?= esc(lang('Sales.so.do_status_card_title')) ?></h2>
                    <span class="jfn-caption"><?= esc(lang('Sales.so.related_do_count', ['count' => count($relatedDos)])) ?></span>
                </div>
                <div class="table-responsive">
                    <table class="jfn-table">
                        <thead>
                            <tr>
                                <th><?= esc(lang('Sales.so.col_do_no')) ?></th>
                                <th><?= esc(lang('Sales.so.col_do_status')) ?></th>
                                <th class="jfn-num"><?= esc(lang('Sales.so.col_bill_amount')) ?></th>
                                <th><?= esc(lang('Sales.so.col_due_date')) ?></th>
                                <th><?= esc(lang('Sales.so.col_pay_status')) ?></th>
                                <?php if ($canConfirmPayment): ?>
                                    <th class="text-end"><?= esc(lang('Sales.so.col_action')) ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($relatedDos as $do): ?>
                                <?php
                                $doId        = (int) ($do['id'] ?? 0);
                                $doNum       = (string) ($do['do_number'] ?? '-');
                                $doType      = strtoupper((string) ($do['do_type'] ?? 'REGULER'));
                                $doStatus    = (string) ($do['status'] ?? '-');
                                $isBillable  = ($do['is_billable'] ?? true) === true
                                    || ($do['is_billable'] ?? '') === 't'
                                    || ($do['is_billable'] ?? 0) === 1
                                    || ($do['is_billable'] ?? '') === '1';
                                $payStatus   = strtoupper(trim((string) ($do['payment_status'] ?? '')));
                                $dueDate     = (string) ($do['payment_due_date'] ?? '');
                                $payRef      = (string) ($do['payment_reference'] ?? '');
                                $paidAt      = (string) ($do['paid_at'] ?? '');
                                $doAmount    = (float) ($do['total_amount'] ?? 0);
                                $isOverdue   = $isBillable && $payStatus === 'BELUM' && $dueDate !== '' && $dueDate < $todayWib;
                                $doChipClass = match ($doStatus) {
                                    'Diterima'   => 'jfn-chip-green',
                                    'Kirim'      => 'jfn-chip-blue',
                                    'Siap Kirim' => 'jfn-chip-amber',
                                    default      => 'jfn-chip-gray',
                                };
                                $canPayDo = $canConfirmPayment && $isBillable && $payStatus !== 'LUNAS' && $doStatus === 'Diterima';
                                ?>
                                <tr>
                                    <td class="jfn-nowrap">
                                        <span class="jfn-doc-pill jfn-doc-do jfn-mono"><?= esc($doNum) ?></span>
                                        <span class="jfn-so-submeta"><?= esc($doType) ?></span>
                                    </td>
                                    <td class="jfn-nowrap">
                                        <span class="jfn-chip <?= $doChipClass ?>"><?= esc($doStatus) ?></span>
                                    </td>
                                    <td class="jfn-num jfn-mono fw-semibold">
                                        <?= $isBillable ? 'Rp ' . number_format($doAmount, 0, ',', '.') : '<span class="text-muted">Non-Billable</span>' ?>
                                    </td>
                                    <td class="jfn-nowrap">
                                        <?php if (! $isBillable): ?>
                                            <span class="text-muted">—</span>
                                        <?php elseif ($dueDate !== ''): ?>
                                            <div class="jfn-mono <?= $isOverdue ? 'text-danger fw-semibold' : '' ?>">
                                                <?= formatDisplayWib($dueDate, 'd/m/Y', $dueDate) ?>
                                            </div>
                                            <?php if ($isOverdue): ?>
                                                <span class="jfn-chip jfn-chip-red mt-1">Lewat Jatuh Tempo</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="jfn-caption">Menunggu DO Diterima</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="jfn-nowrap">
                                        <?php if (! $isBillable): ?>
                                            <span class="jfn-chip jfn-chip-gray">Gratis / Pengganti</span>
                                        <?php elseif ($payStatus === 'LUNAS'): ?>
                                            <span class="jfn-chip jfn-chip-green">LUNAS</span>
                                            <?php if ($payRef !== ''): ?>
                                                <div class="jfn-so-submeta jfn-mono"><?= esc($payRef) ?></div>
                                            <?php endif; ?>
                                            <?php if ($paidAt !== ''): ?>
                                                <div class="jfn-so-submeta"><?= formatDisplayWib($paidAt, 'd/m/Y H:i', '') ?></div>
                                            <?php endif; ?>
                                        <?php elseif ($payStatus === 'BELUM'): ?>
                                            <span class="jfn-chip <?= $isOverdue ? 'jfn-chip-red' : 'jfn-chip-amber' ?>">BELUM LUNAS</span>
                                        <?php else: ?>
                                            <span class="jfn-chip jfn-chip-gray">Belum Ditagih</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($canConfirmPayment): ?>
                                        <td class="text-end jfn-nowrap">
                                            <?php if ($canPayDo): ?>
                                                <button
                                                    type="button"
                                                    class="btn-jfn-primary btn-sm js-open-so-payment"
                                                    data-do-id="<?= $doId ?>"
                                                    data-do-number="<?= esc($doNum, 'attr') ?>"
                                                    data-do-amount="<?= esc('Rp ' . number_format($doAmount, 0, ',', '.'), 'attr') ?>"
                                                >
                                                    <i class="bi bi-check2-circle"></i> Tandai Lunas
                                                </button>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="col-lg-7">
        <div class="jfn-info-card h-100">
            <div class="jfn-card-header">
                <h2 class="jfn-h3"><?= esc(lang('Sales.so.related_docs_title')) ?></h2>
            </div>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <?php foreach (($related['pros'] ?? []) as $pro): ?>
                    <span class="jfn-doc-pill jfn-doc-pro"><?= esc((string) $pro['pro_number']) ?></span>
                <?php endforeach; ?>
                <?php foreach (($related['dos'] ?? []) as $do): ?>
                    <span class="jfn-doc-pill jfn-doc-do"><?= esc((string) $do['do_number']) ?></span>
                <?php endforeach; ?>
                <?php foreach (($related['rets'] ?? []) as $ret): ?>
                    <span class="jfn-doc-pill jfn-doc-ret"><?= esc((string) $ret['return_number']) ?></span>
                <?php endforeach; ?>
                <?php if (($related['pros'] ?? []) === [] && ($related['dos'] ?? []) === [] && ($related['rets'] ?? []) === []): ?>
                    <span class="jfn-caption">Belum ada dokumen hilir terkait yang terbit.</span>
                <?php endif; ?>
            </div>

            <ul class="jfn-timeline">
                <?php if ($logs === []): ?>
                    <li class="jfn-timeline-item is-current">
                        <div class="fw-semibold"><?= esc($status) ?></div>
                        <div class="jfn-caption">Status dokumen saat ini</div>
                    </li>
                <?php else: ?>
                    <?php foreach ($logs as $idx => $lg): ?>
                        <li class="jfn-timeline-item <?= $idx === 0 ? 'is-current' : 'is-done' ?>">
                            <div class="fw-semibold"><?= esc((string) $lg['action']) ?></div>
                            <div class="jfn-caption">
                                <?= formatDisplayWib(! empty($lg['created_at']) ? (string) $lg['created_at'] : null, 'd/m/Y H:i', '') ?>
                                &bull; <?= esc((string) ($lg['actor_username'] ?? 'Sistem')) ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="jfn-info-card h-100 d-flex flex-column justify-content-between">
            <div>
                <div class="jfn-card-header">
                    <h2 class="jfn-h3"><?= esc(lang('Sales.so.order_value_summary')) ?></h2>
                </div>
                <div class="jfn-so-totals-box">
                    <div class="jfn-so-totals-row">
                        <span class="text-muted"><?= esc(lang('Sales.so.gross_sales_short')) ?></span>
                        <span class="jfn-mono fw-semibold">Rp <?= number_format((float) $grossAmt, 0, ',', '.') ?></span>
                    </div>
                    <div class="jfn-so-totals-row">
                        <span class="text-muted"><?= esc(lang('Sales.so.total_discount')) ?></span>
                        <span class="jfn-mono text-danger">- Rp <?= number_format((float) $discAmt, 0, ',', '.') ?></span>
                    </div>
                    <div class="jfn-so-totals-row is-grand">
                        <span><?= esc(lang('Sales.so.col_total')) ?></span>
                        <span class="jfn-mono fs-5">Rp <?= number_format((float) $netAmt, 0, ',', '.') ?></span>
                    </div>
                </div>
            </div>
            <div class="jfn-caption mt-3">
                <?php if ($isReject): ?>
                    <?= esc(lang('Sales.so.reject_footnote', ['qty' => number_format((float) $totalBaseQty, 0, ',', '.')])) ?>
                <?php else: ?>
                    <?= esc(lang('Sales.so.regular_footnote', ['qty' => number_format((float) $totalBaseQty, 0, ',', '.')])) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($canConfirmPayment && $relatedDos !== []): ?>
    <div class="modal fade jfn-modal" id="soDoPaymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold">Konfirmasi Pelunasan DO</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <form id="soDoPaymentForm" method="post" action="" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return_so_id" value="<?= (int) ($order['id'] ?? 0) ?>">
                    <div class="modal-body row g-3">
                        <div class="col-12">
                            <div class="alert alert-warning py-2 mb-0 small">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                <strong>Pastikan dana sudah diterima</strong> sebelum menandai DO sebagai <strong>LUNAS</strong>. Bukti transfer wajib diunggah untuk metode Transfer (JPG, PNG, atau PDF maks. 2 MB).
                            </div>
                        </div>
                        <div class="col-12 d-none" id="soDoPaymentErrorWrap">
                            <div class="alert alert-danger py-2 mb-0 small" id="soDoPaymentErrorAlert" role="alert"></div>
                        </div>
                        <div class="col-12 d-flex justify-content-between align-items-start gap-2 border-bottom pb-2">
                            <div>
                                <div class="text-muted small">Nomor DO &amp; Customer</div>
                                <div class="fw-semibold" id="soDoPaymentTargetLabel">-</div>
                            </div>
                            <div class="text-end">
                                <div class="text-muted small">Nilai Tagihan</div>
                                <div class="fw-semibold jfn-mono" id="soDoPaymentTargetAmount">-</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label for="soDoPaymentAmount" class="form-label fw-semibold small">Nominal (Rp) <span class="text-danger">*</span></label>
                            <input type="text" inputmode="numeric" id="soDoPaymentAmount" name="amount" class="form-control jfn-num jfn-rp-input" required>
                        </div>
                        <div class="col-md-4">
                            <label for="soDoPaymentDate" class="form-label fw-semibold small">Tanggal Bayar <span class="text-danger">*</span></label>
                            <input type="date" id="soDoPaymentDate" name="payment_date" class="form-control" value="<?= esc($todayWib) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label for="soDoPaymentMethod" class="form-label fw-semibold small">Metode Pembayaran <span class="text-danger">*</span></label>
                            <select id="soDoPaymentMethod" name="payment_method" class="form-select" required>
                                <option value="TRANSFER">Transfer Bank</option>
                                <option value="TUNAI">Tunai</option>
                                <option value="GIRO">Giro</option>
                                <option value="LAINNYA">Lainnya</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="soDoPaymentReference" class="form-label fw-semibold small">Nomor Referensi (Unik) <span class="text-danger">*</span></label>
                            <input type="text" id="soDoPaymentReference" name="payment_reference" class="form-control font-monospace" maxlength="80" required placeholder="Contoh: TRF-BCA-20261222-001">
                        </div>
                        <div class="col-md-6">
                            <label for="soDoPaymentProof" class="form-label fw-semibold small">File Bukti Transfer (JPG/PNG/PDF, maks. 2 MB)</label>
                            <input type="file" id="soDoPaymentProof" name="proof_file" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
                        </div>
                        <div class="col-12">
                            <label for="soDoPaymentNotes" class="form-label fw-semibold small">Catatan</label>
                            <textarea id="soDoPaymentNotes" name="notes" rows="2" class="form-control" placeholder="Keterangan pelunasan DO..."></textarea>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="confirm_received" value="1" id="chkSoDoConfirmReceived" required>
                                <label class="form-check-label fw-semibold small" for="chkSoDoConfirmReceived">Pastikan dana sudah diterima di rekening/kas perusahaan.</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-jfn-ghost" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" id="btnSubmitSoDoPayment" class="btn-jfn-primary">Konfirmasi Lunas</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    (() => {
        const I18N = <?= json_encode([
            'payLessErr'       => lang('Sales.so.js_pay_less_err'),
            'proofRequiredErr' => lang('Sales.so.js_proof_required_err'),
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
        const modalEl   = document.getElementById('soDoPaymentModal');
        const formEl    = document.getElementById('soDoPaymentForm');
        const labelEl   = document.getElementById('soDoPaymentTargetLabel');
        const amountEl  = document.getElementById('soDoPaymentTargetAmount');
        const amtInput  = document.getElementById('soDoPaymentAmount');
        const refInput  = document.getElementById('soDoPaymentReference');
        const methodSel = document.getElementById('soDoPaymentMethod');
        const proofInp  = document.getElementById('soDoPaymentProof');
        const errWrap   = document.getElementById('soDoPaymentErrorWrap');
        const errAlert  = document.getElementById('soDoPaymentErrorAlert');
        const custName  = <?= json_encode((string) ($order['customer_name'] ?? '-'), JSON_UNESCAPED_UNICODE) ?>;
        const payUrlTpl = <?= json_encode(site_url('sales/payments/do/__ID__/confirm')) ?>;
        let currentBill = 0;

        if (!modalEl || !formEl) return;

        function parseDigits(val) {
            const d = String(val || '').replace(/\D/g, '');
            return d === '' ? 0 : Number(d);
        }

        function formatRpDigits(val) {
            const digits = String(val || '').replace(/\D/g, '');
            return digits === '' ? '' : Number(digits).toLocaleString('id-ID');
        }

        function showErr(msg) {
            if (errAlert) errAlert.textContent = msg;
            if (errWrap) errWrap.classList.remove('d-none');
            if (window.JfnERP && typeof window.JfnERP.toast === 'function') {
                window.JfnERP.toast(msg, 'danger');
            }
        }

        function clearErr() {
            if (errAlert) errAlert.textContent = '';
            if (errWrap) errWrap.classList.add('d-none');
        }

        if (amtInput) {
            amtInput.addEventListener('input', () => {
                amtInput.value = formatRpDigits(amtInput.value);
                clearErr();
            });
        }

        document.querySelectorAll('.js-open-so-payment').forEach((btn) => {
            btn.addEventListener('click', () => {
                const doId = btn.dataset.doId || '';
                currentBill = parseDigits(btn.dataset.doAmount || '');
                formEl.action        = payUrlTpl.replace('__ID__', String(doId));
                labelEl.textContent  = `${btn.dataset.doNumber || '-'} · ${custName}`;
                amountEl.textContent = btn.dataset.doAmount || '-';
                if (amtInput) amtInput.value = formatRpDigits(btn.dataset.doAmount || '');
                if (refInput) refInput.value = '';
                const chk = document.getElementById('chkSoDoConfirmReceived');
                if (chk) chk.checked = false;
                clearErr();
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });
        });

        formEl.addEventListener('submit', (e) => {
            clearErr();
            const paid = parseDigits(amtInput ? amtInput.value : '');
            if (currentBill > 0 && paid < currentBill) {
                e.preventDefault();
                showErr(I18N.payLessErr
                    .replace('{paid}', 'Rp ' + paid.toLocaleString('id-ID'))
                    .replace('{bill}', 'Rp ' + currentBill.toLocaleString('id-ID')));
                if (amtInput) amtInput.focus();
                return;
            }
            const method = methodSel ? String(methodSel.value || '').toUpperCase() : '';
            if (method === 'TRANSFER' && proofInp && (!proofInp.files || proofInp.files.length === 0)) {
                e.preventDefault();
                showErr(I18N.proofRequiredErr);
                proofInp.focus();
            }
        });
    })();
    </script>
<?php endif; ?>

<?php $this->endSection(); ?>