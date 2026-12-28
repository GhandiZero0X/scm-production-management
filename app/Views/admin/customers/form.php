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
        <h1 class="jfn-h1"><?= esc($isEdit ? ($canEditMaster ? lang('Admin.customers.edit_title') : lang('Admin.customers.credit_detail')) : lang('Admin.customers.create_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Admin.customers.subtitle')) ?></p>
    </div>
    <div class="jfn-page-actions">
        <a href="<?= $backUrl ?>" class="btn-jfn-secondary">
            <i class="bi bi-arrow-left"></i> <?= esc(lang('Common.actions.back')) ?>
        </a>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="jfn-alert jfn-alert-danger mb-3">
        <div>
            <strong><?= esc(lang('Admin.common.check_form_errors')) ?></strong>
            <ul class="mb-0 mt-1 ps-3">
                <?php foreach ($errors as $err): ?>
                    <li><?= esc((string) $err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<?php if ($isEdit && $showCreditSummary): ?>
    <?php
    $tempStatusTranslated = match ($tempStatus) {
        'AKTIF'     => lang('Admin.customers.temp_status_active'),
        'TERJADWAL' => lang('Admin.customers.temp_status_scheduled'),
        'BERAKHIR'  => lang('Admin.customers.temp_status_ended'),
        default     => $tempStatusLabel,
    };
    ?>
    <div class="jfn-card mb-3">
        <div class="jfn-card-header">
            <div>
                <h2 class="jfn-h3 mb-0"><?= esc(lang('Admin.customers.credit_summary_title')) ?></h2>
                <p class="jfn-caption mb-0 mt-1">
                    <?= esc(lang('Admin.customers.payment_term_label')) ?> <strong><?= esc(lang('Admin.customers.days_unit', ['count' => $paymentTermDays])) ?></strong>
                    <?php if (! $canEditCredit): ?>
                        &bull; <span class="text-muted"><?= esc(lang('Admin.customers.credit_edit_note')) ?></span>
                    <?php endif; ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($canEditTempCredit && $hasActiveOrSched): ?>
                    <form method="post" action="<?= site_url('master/customers/' . ($customer['id'] ?? 0) . '/temp-credit-limit/end') ?>" class="d-inline js-confirm-end-temp" data-jfn-lock-submit>
                        <?= csrf_field() ?>
                        <button type="submit" class="btn-jfn-danger-outline btn-jfn-sm">
                            <i class="bi bi-stop-circle"></i> <?= esc(lang('Admin.customers.btn_end_now')) ?>
                        </button>
                    </form>
                <?php endif; ?>
                <?php if ($canEditCredit || $canEditTempCredit): ?>
                    <button type="button" class="btn-jfn-primary btn-jfn-sm" data-bs-toggle="modal" data-bs-target="#creditLimitModal">
                        <i class="bi bi-pencil-square"></i> <?= esc(lang('Admin.customers.btn_edit_credit')) ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-3">
                <div class="p-3 rounded-3 border bg-light h-100">
                    <div class="jfn-caption"><?= esc(lang('Admin.customers.normal_limit_label')) ?></div>
                    <div class="jfn-h3 mt-1 jfn-num"><?= esc($fmtRp($normalCreditLimit)) ?></div>
                    <div class="small text-muted mt-1"><?= esc(lang('Admin.customers.term_prefix', ['days' => lang('Admin.customers.days_unit', ['count' => $paymentTermDays])])) ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="p-3 rounded-3 border <?= $tempStatus === 'AKTIF' ? 'border-success bg-success-subtle' : 'bg-light' ?> h-100">
                    <div class="d-flex justify-content-between align-items-center gap-1">
                        <span class="jfn-caption"><?= esc(lang('Admin.customers.active_limit_label')) ?></span>
                        <?php if ($tempStatus === 'AKTIF'): ?>
                            <span class="jfn-chip jfn-chip-green"><?= esc(lang('Admin.customers.temp_status_active')) ?></span>
                        <?php elseif ($tempStatus === 'TERJADWAL'): ?>
                            <span class="jfn-chip jfn-chip-amber"><?= esc(lang('Admin.customers.temp_status_scheduled')) ?></span>
                        <?php elseif ($tempStatus === 'BERAKHIR'): ?>
                            <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.customers.temp_status_ended')) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="jfn-h3 mt-1 jfn-num"><?= esc($fmtRp($creditLimit)) ?></div>
                    <div class="small text-muted mt-1"><?= esc(lang('Admin.customers.remaining_limit_label')) ?> <strong class="jfn-num"><?= esc($fmtRp($availableDisplay)) ?></strong></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="p-3 rounded-3 border <?= $creditExposure > $creditLimit ? 'border-warning bg-warning-subtle' : 'bg-light' ?> h-100">
                    <div class="jfn-caption"><?= esc(lang('Admin.customers.exposure_label')) ?></div>
                    <div class="jfn-h3 mt-1 jfn-num"><?= esc($fmtRp($creditExposure)) ?></div>
                    <?php if ($creditExposure > $creditLimit): ?>
                        <div class="small text-danger fw-semibold mt-1"><?= esc(lang('Admin.customers.over_limit_note', ['amount' => $fmtRp($creditExposure - $creditLimit)])) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-3">
                <div class="p-3 rounded-3 border <?= $arrearsAmount > 0 ? 'border-danger bg-danger-subtle' : 'bg-light' ?> h-100">
                    <div class="jfn-caption"><?= esc(lang('Admin.customers.arrears_label')) ?></div>
                    <div class="jfn-h3 mt-1 jfn-num <?= $arrearsAmount > 0 ? 'text-danger' : '' ?>"><?= esc($fmtRp($arrearsAmount)) ?></div>
                    <div class="small text-muted mt-1"><?= esc(lang('Admin.customers.overdue_do_count', ['count' => count($overdueDos)])) ?></div>
                </div>
            </div>
        </div>

        <?php if ($tempStatus !== 'NONE' && $tempCreditLimit !== null): ?>
            <div class="mt-3 p-3 rounded-3 border <?= $tempStatus === 'AKTIF' ? 'border-success bg-success-subtle' : ($tempStatus === 'TERJADWAL' ? 'border-warning bg-warning-subtle' : 'bg-light') ?>">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="fw-semibold">
                            <?= esc(lang('Admin.customers.temp_limit_title')) ?> <span class="jfn-num"><?= esc($fmtRp($tempCreditLimit)) ?></span>
                            <?php if ($tempStatus === 'AKTIF'): ?>
                                <span class="jfn-chip jfn-chip-green ms-1"><?= esc(lang('Admin.customers.temp_status_active')) ?></span>
                            <?php elseif ($tempStatus === 'TERJADWAL'): ?>
                                <span class="jfn-chip jfn-chip-amber ms-1"><?= esc(lang('Admin.customers.temp_status_scheduled')) ?></span>
                            <?php elseif ($tempStatus === 'BERAKHIR'): ?>
                                <span class="jfn-chip jfn-chip-gray ms-1"><?= esc(lang('Admin.customers.temp_status_ended')) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-muted mt-1">
                            <?= esc(lang('Admin.customers.period_prefix')) ?> <span class="jfn-mono"><?= esc($tempLimitStart) ?></span> <?= esc(lang('Admin.customers.until_sep')) ?> <span class="jfn-mono"><?= esc($tempLimitEnd) ?></span>
                            <?php if ($tempLimitReason !== ''): ?>
                                &bull; <?= esc(lang('Admin.customers.reason_prefix')) ?> <?= esc($tempLimitReason) ?>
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
                            <th><?= esc(lang('Admin.customers.col_do_no')) ?></th>
                            <th><?= esc(lang('Admin.customers.col_so_no')) ?></th>
                            <th><?= esc(lang('Admin.customers.col_due_date')) ?></th>
                            <th class="jfn-num"><?= esc(lang('Admin.customers.col_overdue')) ?></th>
                            <th class="jfn-num"><?= esc(lang('Admin.customers.col_invoice_amount')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($overdueDos as $odo): ?>
                            <tr>
                                <td class="jfn-mono fw-semibold"><?= esc((string) $odo['do_number']) ?></td>
                                <td class="jfn-mono"><?= esc((string) $odo['so_number']) ?></td>
                                <td class="jfn-mono text-danger fw-semibold"><?= esc((string) $odo['payment_due_date']) ?></td>
                                <td class="jfn-num"><span class="jfn-chip jfn-chip-red"><?= esc(lang('Admin.customers.days_unit', ['count' => (int) $odo['days_overdue']])) ?></span></td>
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
                    <label for="code" class="form-label jfn-label"><?= esc(lang('Admin.customers.label_code')) ?></label>
                    <?php if (! $isEdit): ?><span class="jfn-chip jfn-chip-gray"><?= esc(lang('Admin.common.auto_badge')) ?></span><?php endif; ?>
                </div>
                <input type="text" id="code" name="code" class="form-control jfn-mono" value="<?= esc($oldCode) ?>" <?= ($isEdit || ! $canEditMaster) ? 'readonly' : '' ?> maxlength="30">
                <?php if (! $isEdit): ?><div class="form-text"><?= esc(lang('Admin.customers.code_auto_hint')) ?></div><?php endif; ?>
            </div>
            <div class="col-md-6">
                <label for="name" class="form-label jfn-label"><?= esc(lang('Admin.customers.label_name')) ?> <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldName) ?>" maxlength="150" <?= $canEditMaster ? 'required' : 'readonly' ?> placeholder="<?= esc(lang('Admin.customers.ph_name'), 'attr') ?>">
            </div>
            <div class="col-md-6">
                <label for="contact_info" class="form-label jfn-label"><?= esc(lang('Admin.customers.label_contact')) ?> <span class="text-danger">*</span></label>
                <input type="text" id="contact_info" name="contact_info" class="form-control jfn-mono <?= isset($errors['contact_info']) ? 'is-invalid' : '' ?>"
                    value="<?= esc($oldContact) ?>" maxlength="100" <?= $canEditMaster ? 'required' : 'readonly' ?> placeholder="081233445566">
            </div>
            <div class="col-md-6">
                <input type="hidden" name="is_active" value="0">
                <label class="form-label jfn-label"><?= esc(lang('Admin.customers.label_status')) ?></label>
                <div class="p-2 px-3 jfn-switch-box d-flex align-items-center justify-content-between">
                    <span class="jfn-caption"><?= esc(lang('Admin.customers.status_so_hint')) ?></span>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $oldAct ? 'checked' : '' ?> <?= $canEditMaster ? '' : 'disabled' ?>>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <label for="payment_term_days_display" class="form-label jfn-label"><?= esc(lang('Admin.customers.label_payment_term')) ?></label>
                <input type="text" id="payment_term_days_display" class="form-control jfn-mono" value="<?= esc(lang('Admin.customers.days_unit', ['count' => $paymentTermDays])) ?>" readonly>
            </div>
            <div class="col-12">
                <label for="shipping_address" class="form-label jfn-label"><?= esc(lang('Admin.customers.label_address')) ?> <span class="text-danger">*</span></label>
                <textarea id="shipping_address" name="shipping_address" rows="3" class="form-control <?= isset($errors['shipping_address']) ? 'is-invalid' : '' ?>"
                    <?= $canEditMaster ? 'required' : 'readonly' ?> placeholder="<?= esc(lang('Admin.customers.ph_address'), 'attr') ?>"><?= esc($oldAddress) ?></textarea>
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
            <a href="<?= $backUrl ?>" class="btn-jfn-secondary"><?= esc($canEditMaster ? lang('Common.actions.cancel') : lang('Common.actions.back')) ?></a>
            <?php if ($canEditMaster): ?>
                <button type="submit" class="btn-jfn-primary"><?= esc($isEdit ? lang('Common.actions.save_changes') : lang('Admin.customers.save_create_btn')) ?></button>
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
                        <h2 class="jfn-h3 modal-title" id="creditLimitModalTitle"><?= esc(lang('Admin.customers.modal_credit_title')) ?></h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('Common.actions.close'), 'attr') ?>"></button>
                    </div>
                    <div class="modal-body d-flex flex-column gap-3">
                        <div class="jfn-alert jfn-alert-info py-2 mb-0">
                            <span class="small"><?= esc(lang('Admin.customers.modal_credit_info')) ?></span>
                        </div>
                        <div class="d-flex justify-content-between small">
                            <div>
                                <div class="jfn-caption"><?= esc(lang('Admin.customers.normal_limit_short')) ?></div>
                                <div class="fw-semibold jfn-num"><?= esc($fmtRp($normalCreditLimit)) ?></div>
                            </div>
                            <div class="text-end">
                                <div class="jfn-caption"><?= esc(lang('Admin.customers.active_limit_short')) ?></div>
                                <div class="fw-semibold jfn-num"><?= esc($fmtRp($creditLimit)) ?></div>
                            </div>
                        </div>

                        <div>
                            <label class="form-label jfn-label"><?= esc(lang('Admin.customers.change_type_label')) ?> <span class="text-danger">*</span></label>
                            <div class="btn-group w-100 jfn-mode-toggle" role="group" aria-label="<?= esc(lang('Admin.customers.aria_limit_type'), 'attr') ?>">
                                <input type="radio" class="btn-check" name="limit_mode" id="modePermanen" value="permanen"
                                       <?= $defaultType === 'permanen' ? 'checked' : '' ?>
                                       <?= $canEditCredit ? '' : 'disabled' ?>>
                                <label class="btn btn-outline-secondary <?= $canEditCredit ? '' : 'disabled opacity-50' ?>" for="modePermanen"><?= esc(lang('Admin.customers.mode_permanent')) ?></label>

                                <input type="radio" class="btn-check" name="limit_mode" id="modeSementara" value="sementara"
                                       <?= $defaultType === 'sementara' ? 'checked' : '' ?>
                                       <?= $canEditTempCredit ? '' : 'disabled' ?>>
                                <label class="btn btn-outline-secondary <?= $canEditTempCredit ? '' : 'disabled opacity-50' ?>" for="modeSementara"><?= esc(lang('Admin.customers.mode_temporary')) ?></label>
                            </div>
                            <?php if (! $canEditCredit): ?>
                                <div class="form-text"><?= esc(lang('Admin.customers.perm_only_note')) ?></div>
                            <?php endif; ?>
                        </div>

                        <div id="fieldsPermanen" class="<?= $defaultType === 'permanen' ? '' : 'd-none' ?> d-flex flex-column gap-3">
                            <div>
                                <label for="cl_credit_limit" class="form-label jfn-label"><?= esc(lang('Admin.customers.new_normal_limit_label')) ?> <span class="text-danger">*</span></label>
                                <input type="text" inputmode="numeric" id="cl_credit_limit" name="credit_limit" class="form-control jfn-num js-rupiah-input"
                                       data-orig-required="1"
                                       value="<?= esc((string) old('credit_limit', number_format($normalCreditLimit, 0, ',', '.'))) ?>"
                                       <?= $defaultType === 'permanen' ? 'required' : 'disabled' ?>>
                            </div>
                            <div>
                                <label for="cl_reason" class="form-label jfn-label"><?= esc(lang('Admin.customers.change_reason_label')) ?> <span class="text-danger">*</span></label>
                                <textarea id="cl_reason" name="reason" rows="3" class="form-control"
                                          data-orig-required="1"
                                          placeholder="<?= esc(lang('Admin.customers.ph_change_reason'), 'attr') ?>"
                                          <?= $defaultType === 'permanen' ? 'required' : 'disabled' ?>><?= esc((string) old('reason', '')) ?></textarea>
                            </div>
                        </div>

                        <div id="fieldsSementara" class="<?= $defaultType === 'sementara' ? '' : 'd-none' ?> d-flex flex-column gap-3">
                            <?php if ($hasActiveOrSched): ?>
                                <div class="jfn-alert jfn-alert-warning py-2 mb-0 small">
                                    <?= esc(lang('Admin.customers.temp_replace_warn', [
                                        'status' => $tempStatusTranslated,
                                        'amount' => $fmtRp((float) $tempCreditLimit),
                                        'start'  => $tempLimitStart,
                                        'end'    => $tempLimitEnd,
                                    ])) ?>
                                </div>
                            <?php endif; ?>
                            <div>
                                <label for="tmp_credit_limit" class="form-label jfn-label"><?= esc(lang('Admin.customers.temp_amount_label')) ?> <span class="text-danger">*</span></label>
                                <input type="text" inputmode="numeric" id="tmp_credit_limit" name="temp_credit_limit" class="form-control jfn-num js-rupiah-input"
                                       data-orig-required="1"
                                       value="<?= esc((string) old('temp_credit_limit', $tempCreditLimit !== null ? number_format($tempCreditLimit, 0, ',', '.') : '')) ?>"
                                       placeholder="<?= esc(lang('Admin.customers.ph_temp_amount', ['amount' => $fmtRp($normalCreditLimit)]), 'attr') ?>"
                                       <?= $defaultType === 'sementara' ? 'required' : 'disabled' ?>>
                            </div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label for="tmp_limit_start" class="form-label jfn-label"><?= esc(lang('Admin.customers.start_date_label')) ?> <span class="text-danger">*</span></label>
                                    <input type="date" id="tmp_limit_start" name="temp_limit_start" class="form-control jfn-mono"
                                           data-orig-required="1"
                                           value="<?= esc((string) old('temp_limit_start', $todayWib)) ?>"
                                           <?= $defaultType === 'sementara' ? 'required' : 'disabled' ?>>
                                </div>
                                <div class="col-6">
                                    <label for="tmp_limit_end" class="form-label jfn-label"><?= esc(lang('Admin.customers.end_date_label')) ?> <span class="text-danger">*</span></label>
                                    <input type="date" id="tmp_limit_end" name="temp_limit_end" class="form-control jfn-mono"
                                           data-orig-required="1"
                                           min="<?= esc($todayWib) ?>"
                                           value="<?= esc((string) old('temp_limit_end', $todayWib)) ?>"
                                           <?= $defaultType === 'sementara' ? 'required' : 'disabled' ?>>
                                </div>
                            </div>
                            <div>
                                <label for="tmp_limit_reason" class="form-label jfn-label"><?= esc(lang('Admin.customers.temp_reason_label')) ?> <span class="text-danger">*</span></label>
                                <textarea id="tmp_limit_reason" name="temp_limit_reason" rows="3" class="form-control"
                                          data-orig-required="1"
                                          placeholder="<?= esc(lang('Admin.customers.ph_temp_reason'), 'attr') ?>"
                                          <?= $defaultType === 'sementara' ? 'required' : 'disabled' ?>><?= esc((string) old('temp_limit_reason', '')) ?></textarea>
                            </div>
                            <?php if ($hasActiveOrSched): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="confirm_replace" name="confirm_replace" value="1"
                                           data-orig-required="1"
                                           <?= $defaultType === 'sementara' ? 'required' : 'disabled' ?>>
                                    <label class="form-check-label small" for="confirm_replace">
                                        <?= esc(lang('Admin.customers.confirm_replace_label', ['status' => $tempStatusTranslated])) ?>
                                    </label>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-jfn-secondary" data-bs-dismiss="modal"><?= esc(lang('Common.actions.cancel')) ?></button>
                        <button type="submit" class="btn-jfn-primary"><?= esc(lang('Admin.customers.save_credit_btn')) ?></button>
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

        // Auto-format nominal Rupiah dengan titik pemisah ribuan saat mengetik
        function formatRupiahDots(raw) {
            const digits = String(raw || '').replace(/\D+/g, '').replace(/^0+(?=\d)/, '');
            if (digits === '') return '';
            return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }

        document.querySelectorAll('.js-rupiah-input').forEach((input) => {
            const initial = formatRupiahDots(input.value);
            input.value = initial === '' ? '0' : initial;
            input.addEventListener('focus', () => {
                if (input.value === '0') {
                    input.value = '';
                }
            });
            input.addEventListener('input', () => {
                const start = input.selectionStart || 0;
                const oldLen = input.value.length;
                input.value = formatRupiahDots(input.value);
                const diff = input.value.length - oldLen;
                const pos = Math.max(0, start + diff);
                try {
                    input.setSelectionRange(pos, pos);
                } catch (_) {}
            });
            input.addEventListener('blur', () => {
                if (String(input.value || '').trim() === '') {
                    input.value = '0';
                }
            });
        });

        if (form) {
            form.addEventListener('submit', () => {
                form.querySelectorAll('.js-rupiah-input').forEach((input) => {
                    if (!input.disabled) {
                        const clean = String(input.value || '').replace(/\D+/g, '').replace(/^0+(?=\d)/, '');
                        input.value = clean === '' ? '0' : clean;
                    }
                });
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

        const endConfirmTitle = <?= json_encode(lang('Admin.customers.confirm_end_title')) ?>;
        const endConfirmMsg = <?= json_encode(lang('Admin.customers.confirm_end_msg')) ?>;
        const endConfirmOk = <?= json_encode(lang('Admin.customers.confirm_end_ok')) ?>;

        document.querySelectorAll('.js-confirm-end-temp').forEach((f) => {
            f.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (window.JfnERP && typeof window.JfnERP.confirm === 'function') {
                    const ok = await window.JfnERP.confirm({
                        title: endConfirmTitle,
                        message: endConfirmMsg,
                        confirmText: endConfirmOk,
                        variant: 'danger'
                    });
                    if (ok) f.submit();
                } else if (window.confirm(endConfirmMsg)) {
                    f.submit();
                }
            });
        });
    })();
</script>
<?php $this->endSection(); ?>
