<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $customer
 * @var string $nextCode
 * @var array<string, mixed>|null $creditSummary
 * @var bool|null $canEditCredit
 * @var bool|null $canEditMaster
 */
$mode          = $mode ?? 'create';
$customer      = $customer ?? null;
$nextCode      = $nextCode ?? 'CUST-001';
$isEdit        = ($mode === 'edit' && is_array($customer));
$errors        = session()->getFlashdata('errors');
$errors        = is_array($errors) ? $errors : [];
$creditSummary = is_array($creditSummary ?? null) ? $creditSummary : null;
$roleCode      = strtolower(trim((string) session()->get('role_code')));
$canEditCredit = $canEditCredit ?? in_array($roleCode, ['manager_so', 'manajemen'], true);
$canEditMaster = $canEditMaster ?? ($roleCode === 'admin_master');
$backUrl       = $canEditMaster ? site_url('admin/customers') : site_url('sales/master/customers');

$actionUrl = $isEdit
    ? site_url('admin/customers/' . ($customer['id'] ?? 0))
    : site_url('admin/customers');

$oldCode    = (string) old('code', $customer['code'] ?? $nextCode);
$oldName    = (string) old('name', $customer['name'] ?? '');
$oldContact = (string) old('contact_info', $customer['contact_info'] ?? '');
$oldAddress = (string) old('shipping_address', $customer['shipping_address'] ?? '');
$oldActRaw = old('is_active') !== null ? old('is_active') : ($customer['is_active'] ?? true);
$oldAct    = is_bool($oldActRaw)
    ? $oldActRaw
    : in_array(strtolower(trim((string) $oldActRaw)), ['1', 't', 'true', 'y', 'yes', 'on'], true);

$creditLimit     = (float) ($creditSummary['credit_limit'] ?? $customer['credit_limit'] ?? 0);
$paymentTermDays = (int) ($creditSummary['payment_term_days'] ?? $customer['payment_term_days'] ?? 14);
$creditExposure  = (float) ($creditSummary['credit_exposure'] ?? 0);
$arrearsAmount   = (float) ($creditSummary['arrears_amount'] ?? 0);
$overdueDos      = is_array($creditSummary['overdue_dos'] ?? null) ? $creditSummary['overdue_dos'] : [];
$fmtRp           = static fn(float $v): string => 'Rp ' . number_format($v, 0, ',', '.');
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= $isEdit ? ($canEditMaster ? 'Ubah &amp; Ringkasan Kredit Customer' : 'Detail Kredit Customer') : 'Tambah Customer Baru' ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= $isEdit ? 'Informasi pelanggan, termin pembayaran, eksposur kredit berjalan, dan tunggakan DO' : 'Customer baru otomatis memiliki credit_limit Rp 0 dan termin pembayaran 14 hari' ?></p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= $backUrl ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> Kembali ke daftar
        </a>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="jfn-alert jfn-alert-danger mb-3">
        <div>
            <strong>Periksa kembali isian formulir:</strong>
            <ul class="mb-0 mt-1 ps-3">
                <?php foreach ($errors as $err): ?>
                    <li><?= esc((string) $err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<?php if ($isEdit): ?>
    <div class="jfn-card mb-3">
        <div class="jfn-card-header">
            <div>
                <h2 class="jfn-h3 mb-0">Ringkasan Kredit &amp; Tunggakan</h2>
                <p class="jfn-caption mb-0 mt-1">
                    Termin pembayaran: <strong><?= $paymentTermDays ?> hari</strong>
                    <?php if (! $canEditCredit): ?>
                        &bull; <span class="text-muted">Batas kredit hanya dapat diubah oleh Manager SO atau Direksi/Pimpinan.</span>
                    <?php endif; ?>
                </p>
            </div>
            <?php if ($canEditCredit): ?>
                <button type="button" class="btn-jfn-primary btn-jfn-sm" data-bs-toggle="modal" data-bs-target="#creditLimitModal">
                    <i class="bi bi-pencil-square"></i> Ubah Batas Kredit
                </button>
            <?php endif; ?>
        </div>

        <div class="row g-3">
            <div class="col-md-3">
                <div class="p-3 rounded-3 border bg-light h-100">
                    <div class="jfn-caption">Termin Pembayaran</div>
                    <div class="jfn-h3 mt-1 jfn-num"><?= $paymentTermDays ?> hari</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="p-3 rounded-3 border bg-light h-100">
                    <div class="jfn-caption">Batas Kredit (Credit Limit)</div>
                    <div class="jfn-h3 mt-1 jfn-num"><?= esc($fmtRp($creditLimit)) ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="p-3 rounded-3 border <?= $creditExposure > $creditLimit ? 'border-warning bg-warning-subtle' : 'bg-light' ?> h-100">
                    <div class="jfn-caption">Eksposur Berjalan</div>
                    <div class="jfn-h3 mt-1 jfn-num"><?= esc($fmtRp($creditExposure)) ?></div>
                    <?php if ($creditExposure > $creditLimit): ?>
                        <div class="small text-danger fw-semibold mt-1">Melebihi limit <?= esc($fmtRp($creditExposure - $creditLimit)) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-3">
                <div class="p-3 rounded-3 border <?= $arrearsAmount > 0 ? 'border-danger bg-danger-subtle' : 'bg-light' ?> h-100">
                    <div class="jfn-caption">Tunggakan DO Lewat Jatuh Tempo</div>
                    <div class="jfn-h3 mt-1 jfn-num <?= $arrearsAmount > 0 ? 'text-danger' : '' ?>"><?= esc($fmtRp($arrearsAmount)) ?></div>
                    <div class="small text-muted mt-1"><?= count($overdueDos) ?> DO lewat jatuh tempo</div>
                </div>
            </div>
        </div>

        <?php if ($overdueDos !== []): ?>
            <div class="jfn-table-wrap mt-3">
                <table class="jfn-table">
                    <thead>
                        <tr>
                            <th>No. DO</th>
                            <th>No. SO</th>
                            <th>Jatuh Tempo</th>
                            <th class="jfn-num">Terlambat</th>
                            <th class="jfn-num">Nilai Tagihan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($overdueDos as $odo): ?>
                            <tr>
                                <td class="jfn-mono fw-semibold"><?= esc((string) $odo['do_number']) ?></td>
                                <td class="jfn-mono"><?= esc((string) $odo['so_number']) ?></td>
                                <td class="jfn-mono text-danger fw-semibold"><?= esc((string) $odo['payment_due_date']) ?></td>
                                <td class="jfn-num"><span class="jfn-chip jfn-chip-red"><?= (int) $odo['days_overdue'] ?> hari</span></td>
                                <td class="jfn-num fw-semibold"><?= esc($fmtRp((float) $odo['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="jfn-card">
    <form method="post" action="<?= $actionUrl ?>" data-jfn-lock-submit>
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-md-6">
                <div class="d-flex justify-content-between align-items-center">
                    <label for="code" class="form-label jfn-label">Kode Customer</label>
                    <?php if (! $isEdit): ?><span class="jfn-chip jfn-chip-gray">Otomatis</span><?php endif; ?>
                </div>
                <input type="text" id="code" name="code" class="form-control jfn-mono" value="<?= esc($oldCode) ?>" <?= ($isEdit || ! $canEditMaster) ? 'readonly' : '' ?> maxlength="30">
                <?php if (! $isEdit): ?><div class="form-text">Otomatis dibuat sistem jika dikosongkan.</div><?php endif; ?>
            </div>
            <div class="col-md-6">
                <label for="name" class="form-label jfn-label">Nama Customer <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldName) ?>" maxlength="150" <?= $canEditMaster ? 'required' : 'readonly' ?> placeholder="Contoh: UD Makmur Sentosa">
            </div>
            <div class="col-md-6">
                <label for="contact_info" class="form-label jfn-label">Nomor Kontak / Telepon <span class="text-danger">*</span></label>
                <input type="text" id="contact_info" name="contact_info" class="form-control jfn-mono <?= isset($errors['contact_info']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldContact) ?>" maxlength="100" <?= $canEditMaster ? 'required' : 'readonly' ?> placeholder="081233445566">
            </div>
            <div class="col-md-6">
                <input type="hidden" name="is_active" value="0">
                <label class="form-label jfn-label">Status Customer</label>
                <div class="p-2 px-3 jfn-switch-box d-flex align-items-center justify-content-between">
                    <span class="jfn-caption">Pelanggan dapat dipilih di Sales Order</span>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $oldAct ? 'checked' : '' ?> <?= $canEditMaster ? '' : 'disabled' ?>>
                    </div>
                </div>
            </div>
            <div class="col-12">
                <label for="shipping_address" class="form-label jfn-label">Alamat Pengiriman Lengkap <span class="text-danger">*</span></label>
                <textarea id="shipping_address" name="shipping_address" rows="3" class="form-control <?= isset($errors['shipping_address']) ? 'is-invalid' : '' ?>"
                    <?= $canEditMaster ? 'required' : 'readonly' ?> placeholder="Jl. Diponegoro No. 88, Kec. Waru, Kab. Sidoarjo, Jawa Timur"><?= esc($oldAddress) ?></textarea>
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
            <a href="<?= $backUrl ?>" class="btn-jfn-secondary"><?= $canEditMaster ? 'Batal' : 'Kembali' ?></a>
            <?php if ($canEditMaster): ?>
                <button type="submit" class="btn-jfn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Customer' ?></button>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if ($isEdit && $canEditCredit): ?>
    <div class="modal fade" id="creditLimitModal" tabindex="-1" aria-labelledby="creditLimitModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content jfn-modal">
                <form method="post" action="<?= site_url('master/customers/' . ($customer['id'] ?? 0) . '/credit-limit') ?>" data-jfn-lock-submit>
                    <?= csrf_field() ?>
                    <div class="modal-header">
                        <h2 class="jfn-h3 modal-title" id="creditLimitModalTitle">Ubah Batas Kredit Customer</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body d-flex flex-column gap-3">
                        <div class="jfn-alert jfn-alert-info py-2 mb-0">
                            <span class="small">Perubahan batas kredit dicatat permanen pada log audit aktivitas beserta alasannya.</span>
                        </div>
                        <div>
                            <div class="jfn-caption">Batas Kredit Saat Ini</div>
                            <div class="fw-semibold jfn-num"><?= esc($fmtRp($creditLimit)) ?></div>
                        </div>
                        <div>
                            <label for="cl_credit_limit" class="form-label jfn-label">Batas Kredit Baru (Rp) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0" id="cl_credit_limit" name="credit_limit" class="form-control jfn-num"
                                   value="<?= esc((string) old('credit_limit', number_format($creditLimit, 2, '.', ''))) ?>" required>
                        </div>
                        <div>
                            <label for="cl_reason" class="form-label jfn-label">Alasan Perubahan <span class="text-danger">*</span></label>
                            <textarea id="cl_reason" name="reason" rows="3" class="form-control" required placeholder="Contoh: Penyesuaian plafon berdasarkan riwayat pembayaran lancar 6 bulan terakhir."><?= esc((string) old('reason', '')) ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn-jfn-primary">Simpan Batas Kredit</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php $this->endSection(); ?>
