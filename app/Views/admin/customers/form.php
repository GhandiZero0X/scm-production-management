<?php
/**
 * @var \CodeIgniter\View\View $this
 * @var string $mode
 * @var array<string, mixed>|null $customer
 * @var string $nextCode
 * @var array<string, mixed>|null $creditSummary
 * @var bool|null $showCreditSummary
 * @var bool|null $canEditCredit
 * @var bool|null $canEditTempCredit
 * @var bool|null $canEditMaster
 */
$mode              = $mode ?? 'create';
$customer          = $customer ?? null;
$nextCode          = $nextCode ?? 'CUST-001';
$isEdit            = ($mode === 'edit' && is_array($customer));
$errors            = session()->getFlashdata('errors');
$errors            = is_array($errors) ? $errors : [];
$roleCode          = strtolower(trim((string) session()->get('role_code')));
$canEditMaster     = $canEditMaster ?? ($roleCode === 'admin_master');
$showCreditSummary = $showCreditSummary ?? (! $canEditMaster);
$creditSummary     = ($showCreditSummary && is_array($creditSummary ?? null)) ? $creditSummary : null;
$canEditCredit     = $showCreditSummary ? ($canEditCredit ?? ($roleCode === 'manajemen')) : false;
$canEditTempCredit = $showCreditSummary ? ($canEditTempCredit ?? in_array($roleCode, ['manager_sales', 'manajemen'], true)) : false;
$backUrl           = $canEditMaster ? site_url('admin/customers') : site_url('sales/master/customers');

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

$creditLimit        = (float) ($creditSummary['credit_limit'] ?? $customer['credit_limit'] ?? 0);
$normalCreditLimit  = (float) ($creditSummary['normal_credit_limit'] ?? $customer['credit_limit'] ?? 0);
$availableDisplay   = (float) ($creditSummary['available_credit_display'] ?? max(0, $creditLimit - (float) ($creditSummary['credit_exposure'] ?? 0)));
$paymentTermDays    = (int) ($creditSummary['payment_term_days'] ?? $customer['payment_term_days'] ?? 14);
$creditExposure     = (float) ($creditSummary['credit_exposure'] ?? 0);
$arrearsAmount      = (float) ($creditSummary['arrears_amount'] ?? 0);
$overdueDos         = is_array($creditSummary['overdue_dos'] ?? null) ? $creditSummary['overdue_dos'] : [];
$tempStatus         = (string) ($creditSummary['temp_limit_status'] ?? 'NONE');
$tempStatusLabel    = (string) ($creditSummary['temp_limit_status_label'] ?? '');
$tempCreditLimit    = isset($creditSummary['temp_credit_limit']) && $creditSummary['temp_credit_limit'] !== null ? (float) $creditSummary['temp_credit_limit'] : null;
$tempLimitStart     = (string) ($creditSummary['temp_limit_start'] ?? '');
$tempLimitEnd       = (string) ($creditSummary['temp_limit_end'] ?? '');
$tempLimitReason    = (string) ($creditSummary['temp_limit_reason'] ?? '');
$hasActiveOrSched   = in_array($tempStatus, ['AKTIF', 'TERJADWAL'], true);
$todayWib           = \App\Libraries\AppClock::todayWib();
$fmtRp              = static fn(float $v): string => 'Rp ' . number_format($v, 0, ',', '.');
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<div class="jfn-page-header">
    <div>
        <h1 class="jfn-h1"><?= $isEdit ? ($canEditMaster ? 'Ubah Data Customer' : 'Detail Kredit Customer') : 'Tambah Customer Baru' ?></h1>
        <p class="jfn-caption mt-1 mb-0">
            <?php if (! $isEdit): ?>
                Tambahkan data pelanggan baru dengan termin pembayaran standar 14 hari
            <?php elseif ($canEditMaster): ?>
                Kelola informasi identitas, kontak, alamat pengiriman, termin pembayaran, dan status aktif pelanggan
            <?php else: ?>
                Informasi pelanggan, termin pembayaran, eksposur kredit berjalan, dan tunggakan DO
            <?php endif; ?>
        </p>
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

<?php if ($isEdit && $showCreditSummary): ?>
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
            <div class="d-flex flex-wrap gap-2">
                <?php if ($canEditTempCredit && $hasActiveOrSched): ?>
                    <form method="post" action="<?= site_url('master/customers/' . ($customer['id'] ?? 0) . '/temp-credit-limit/end') ?>" class="d-inline js-confirm-end-temp" data-jfn-lock-submit>
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm">
                            <i class="bi bi-stop-circle"></i> Akhiri Sekarang
                        </button>
                    </form>
                <?php endif; ?>
                <?php if ($canEditCredit || $canEditTempCredit): ?>
                    <button type="button" class="btn-jfn-primary btn-jfn-sm" data-bs-toggle="modal" data-bs-target="#creditLimitModal">
                        <i class="bi bi-pencil-square"></i> Ubah Batas Kredit
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-3">
                <div class="p-3 rounded-3 border bg-light h-100">
                    <div class="jfn-caption">Limit Normal (Permanen)</div>
                    <div class="jfn-h3 mt-1 jfn-num"><?= esc($fmtRp($normalCreditLimit)) ?></div>
                    <div class="small text-muted mt-1">Termin: <?= $paymentTermDays ?> hari</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="p-3 rounded-3 border <?= $tempStatus === 'AKTIF' ? 'border-success bg-success-subtle' : 'bg-light' ?> h-100">
                    <div class="d-flex justify-content-between align-items-center gap-1">
                        <span class="jfn-caption">Limit Aktif Saat Ini</span>
                        <?php if ($tempStatus === 'AKTIF'): ?>
                            <span class="jfn-chip jfn-chip-green">Aktif</span>
                        <?php elseif ($tempStatus === 'TERJADWAL'): ?>
                            <span class="jfn-chip jfn-chip-amber">Terjadwal</span>
                        <?php elseif ($tempStatus === 'BERAKHIR'): ?>
                            <span class="jfn-chip jfn-chip-gray">Berakhir</span>
                        <?php endif; ?>
                    </div>
                    <div class="jfn-h3 mt-1 jfn-num"><?= esc($fmtRp($creditLimit)) ?></div>
                    <div class="small text-muted mt-1">Sisa limit: <strong class="jfn-num"><?= esc($fmtRp($availableDisplay)) ?></strong></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="p-3 rounded-3 border <?= $creditExposure > $creditLimit ? 'border-warning bg-warning-subtle' : 'bg-light' ?> h-100">
                    <div class="jfn-caption">Limit Terpakai Saat Ini (Piutang)</div>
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

        <?php if ($tempStatus !== 'NONE' && $tempCreditLimit !== null): ?>
            <div class="mt-3 p-3 rounded-3 border <?= $tempStatus === 'AKTIF' ? 'border-success bg-success-subtle' : ($tempStatus === 'TERJADWAL' ? 'border-warning bg-warning-subtle' : 'bg-light') ?>">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="fw-semibold">
                            Limit Kredit Sementara: <span class="jfn-num"><?= esc($fmtRp($tempCreditLimit)) ?></span>
                            <?php if ($tempStatus === 'AKTIF'): ?>
                                <span class="jfn-chip jfn-chip-green ms-1">Aktif</span>
                            <?php elseif ($tempStatus === 'TERJADWAL'): ?>
                                <span class="jfn-chip jfn-chip-amber ms-1">Terjadwal</span>
                            <?php elseif ($tempStatus === 'BERAKHIR'): ?>
                                <span class="jfn-chip jfn-chip-gray ms-1">Berakhir</span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-muted mt-1">
                            Periode: <span class="jfn-mono"><?= esc($tempLimitStart) ?></span> s.d. <span class="jfn-mono"><?= esc($tempLimitEnd) ?></span>
                            <?php if ($tempLimitReason !== ''): ?>
                                &bull; Alasan: <?= esc($tempLimitReason) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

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
            <div class="col-md-6">
                <label for="payment_term_days_display" class="form-label jfn-label">Termin Pembayaran</label>
                <input type="text" id="payment_term_days_display" class="form-control jfn-mono" value="<?= $paymentTermDays ?> hari" readonly>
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

<?php if ($isEdit && $showCreditSummary && ($canEditCredit || $canEditTempCredit)): ?>
    <?php
    $permUrl = site_url('master/customers/' . ($customer['id'] ?? 0) . '/credit-limit');
    $tempUrl = site_url('master/customers/' . ($customer['id'] ?? 0) . '/temp-credit-limit');
    $defaultType = $canEditCredit ? 'permanen' : 'sementara';
    ?>
    <div class="modal fade" id="creditLimitModal" tabindex="-1" aria-labelledby="creditLimitModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content jfn-modal">
                <form method="post" id="creditLimitForm"
                      action="<?= $defaultType === 'permanen' ? $permUrl : $tempUrl ?>"
                      data-perm-url="<?= esc($permUrl) ?>"
                      data-temp-url="<?= esc($tempUrl) ?>"
                      data-jfn-lock-submit>
                    <?= csrf_field() ?>
                    <div class="modal-header">
                        <h2 class="jfn-h3 modal-title" id="creditLimitModalTitle">Ubah Batas Kredit Customer</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body d-flex flex-column gap-3">
                        <div class="jfn-alert jfn-alert-info py-2 mb-0">
                            <span class="small">Limit normal tidak akan tertimpa oleh limit sementara. Semua perubahan dicatat pada log audit aktivitas.</span>
                        </div>
                        <div class="d-flex justify-content-between small">
                            <div>
                                <div class="jfn-caption">Limit Normal</div>
                                <div class="fw-semibold jfn-num"><?= esc($fmtRp($normalCreditLimit)) ?></div>
                            </div>
                            <div class="text-end">
                                <div class="jfn-caption">Limit Aktif</div>
                                <div class="fw-semibold jfn-num"><?= esc($fmtRp($creditLimit)) ?></div>
                            </div>
                        </div>

                        <div>
                            <label class="form-label jfn-label">Jenis Perubahan <span class="text-danger">*</span></label>
                            <div class="btn-group w-100" role="group" aria-label="Jenis batas kredit">
                                <input type="radio" class="btn-check" name="limit_mode" id="modePermanen" value="permanen"
                                       <?= $defaultType === 'permanen' ? 'checked' : '' ?>
                                       <?= $canEditCredit ? '' : 'disabled' ?>>
                                <label class="btn btn-outline-secondary <?= $canEditCredit ? '' : 'disabled opacity-50' ?>" for="modePermanen">Permanen</label>

                                <input type="radio" class="btn-check" name="limit_mode" id="modeSementara" value="sementara"
                                       <?= $defaultType === 'sementara' ? 'checked' : '' ?>
                                       <?= $canEditTempCredit ? '' : 'disabled' ?>>
                                <label class="btn btn-outline-secondary <?= $canEditTempCredit ? '' : 'disabled opacity-50' ?>" for="modeSementara">Sementara</label>
                            </div>
                            <?php if (! $canEditCredit): ?>
                                <div class="form-text">Perubahan limit permanen hanya untuk Direksi/Manajemen Pimpinan.</div>
                            <?php endif; ?>
                        </div>

                        <div id="fieldsPermanen" class="<?= $defaultType === 'permanen' ? '' : 'd-none' ?> d-flex flex-column gap-3">
                            <div>
                                <label for="cl_credit_limit" class="form-label jfn-label">Batas Kredit Normal Baru (Rp) <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" id="cl_credit_limit" name="credit_limit" class="form-control jfn-num"
                                       data-orig-required="1"
                                       value="<?= esc((string) old('credit_limit', number_format($normalCreditLimit, 2, '.', ''))) ?>"
                                       <?= $defaultType === 'permanen' ? 'required' : 'disabled' ?>>
                            </div>
                            <div>
                                <label for="cl_reason" class="form-label jfn-label">Alasan Perubahan <span class="text-danger">*</span></label>
                                <textarea id="cl_reason" name="reason" rows="3" class="form-control"
                                          data-orig-required="1"
                                          placeholder="Contoh: Penyesuaian plafon berdasarkan riwayat pembayaran lancar 6 bulan terakhir."
                                          <?= $defaultType === 'permanen' ? 'required' : 'disabled' ?>><?= esc((string) old('reason', '')) ?></textarea>
                            </div>
                        </div>

                        <div id="fieldsSementara" class="<?= $defaultType === 'sementara' ? '' : 'd-none' ?> d-flex flex-column gap-3">
                            <?php if ($hasActiveOrSched): ?>
                                <div class="jfn-alert jfn-alert-warning py-2 mb-0 small">
                                    Customer masih memiliki limit sementara berstatus <strong><?= esc($tempStatusLabel) ?></strong>
                                    (<?= esc($fmtRp((float) $tempCreditLimit)) ?>, <?= esc($tempLimitStart) ?> s.d. <?= esc($tempLimitEnd) ?>).
                                    Pengajuan baru akan menggantikannya setelah Anda mencentang konfirmasi di bawah.
                                </div>
                            <?php endif; ?>
                            <div>
                                <label for="tmp_credit_limit" class="form-label jfn-label">Nominal Limit Sementara (Rp) <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" id="tmp_credit_limit" name="temp_credit_limit" class="form-control jfn-num"
                                       data-orig-required="1"
                                       value="<?= esc((string) old('temp_credit_limit', $tempCreditLimit !== null ? number_format($tempCreditLimit, 2, '.', '') : '')) ?>"
                                       placeholder="Harus lebih besar dari <?= esc($fmtRp($normalCreditLimit)) ?>"
                                       <?= $defaultType === 'sementara' ? 'required' : 'disabled' ?>>
                            </div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label for="tmp_limit_start" class="form-label jfn-label">Tanggal Mulai <span class="text-danger">*</span></label>
                                    <input type="date" id="tmp_limit_start" name="temp_limit_start" class="form-control jfn-mono"
                                           data-orig-required="1"
                                           value="<?= esc((string) old('temp_limit_start', $todayWib)) ?>"
                                           <?= $defaultType === 'sementara' ? 'required' : 'disabled' ?>>
                                </div>
                                <div class="col-6">
                                    <label for="tmp_limit_end" class="form-label jfn-label">Tanggal Selesai <span class="text-danger">*</span></label>
                                    <input type="date" id="tmp_limit_end" name="temp_limit_end" class="form-control jfn-mono"
                                           data-orig-required="1"
                                           min="<?= esc($todayWib) ?>"
                                           value="<?= esc((string) old('temp_limit_end', $todayWib)) ?>"
                                           <?= $defaultType === 'sementara' ? 'required' : 'disabled' ?>>
                                </div>
                            </div>
                            <div>
                                <label for="tmp_limit_reason" class="form-label jfn-label">Alasan Limit Sementara <span class="text-danger">*</span></label>
                                <textarea id="tmp_limit_reason" name="temp_limit_reason" rows="3" class="form-control"
                                          data-orig-required="1"
                                          placeholder="Contoh: Lonjakan pesanan menjelang Hari Raya dengan jadwal pelunasan bertahap."
                                          <?= $defaultType === 'sementara' ? 'required' : 'disabled' ?>><?= esc((string) old('temp_limit_reason', '')) ?></textarea>
                            </div>
                            <?php if ($hasActiveOrSched): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="confirm_replace" name="confirm_replace" value="1"
                                           data-orig-required="1"
                                           <?= $defaultType === 'sementara' ? 'required' : 'disabled' ?>>
                                    <label class="form-check-label small" for="confirm_replace">
                                        Saya setuju mengganti limit sementara yang saat ini <strong><?= esc($tempStatusLabel) ?></strong>.
                                    </label>
                                </div>
                            <?php endif; ?>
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

<?php $this->section('scripts'); ?>
<script>
    (function () {
        const form = document.getElementById('creditLimitForm');
        const permBox = document.getElementById('fieldsPermanen');
        const tempBox = document.getElementById('fieldsSementara');
        const radioPerm = document.getElementById('modePermanen');
        const radioTemp = document.getElementById('modeSementara');

        function setGroupEnabled(container, enabled) {
            if (!container) return;
            container.classList.toggle('d-none', !enabled);
            container.querySelectorAll('input, textarea, select').forEach((el) => {
                el.disabled = !enabled;
                el.required = enabled && el.dataset.origRequired === '1';
            });
        }

        if (form && permBox && tempBox) {
            function syncMode() {
                const isTemp = Boolean(radioTemp && radioTemp.checked);
                form.action = isTemp ? form.dataset.tempUrl : form.dataset.permUrl;
                setGroupEnabled(permBox, !isTemp);
                setGroupEnabled(tempBox, isTemp);
            }

            if (radioPerm) radioPerm.addEventListener('change', syncMode);
            if (radioTemp) radioTemp.addEventListener('change', syncMode);
        }

        document.querySelectorAll('.js-confirm-end-temp').forEach((f) => {
            f.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (window.JfnERP && typeof window.JfnERP.confirm === 'function') {
                    const ok = await window.JfnERP.confirm({
                        title: 'Akhiri Limit Sementara',
                        message: 'Yakin ingin mengakhiri limit kredit sementara sekarang? Batas kredit customer akan kembali ke limit normal.',
                        confirmText: 'Ya, Akhiri Sekarang',
                        variant: 'danger'
                    });
                    if (ok) f.submit();
                } else if (window.confirm('Yakin ingin mengakhiri limit kredit sementara sekarang?')) {
                    f.submit();
                }
            });
        });
    })();
</script>
<?php $this->endSection(); ?>
