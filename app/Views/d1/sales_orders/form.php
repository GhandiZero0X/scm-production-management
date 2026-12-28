<?php
$mode              = $mode ?? 'create';
$order             = isset($order) && is_array($order) ? $order : [];
$catalog           = $catalog ?? ['customers' => [], 'items' => [], 'units' => [], 'conversions' => [], 'margins' => [], 'tiers' => [], 'hppMap' => []];
$customerCreditMap = isset($customerCreditMap) && is_array($customerCreditMap) ? $customerCreditMap : [];
$isEdit            = $mode === 'edit' && is_array($order) && ! empty($order['id']);

$actionUrl          = $isEdit ? site_url('sales/orders/' . $order['id'] . '/update') : site_url('sales/orders');
$selectedCustomerId = (string) old('customer_id', (string) ($order['customer_id'] ?? ''));
$soDateValue        = (string) old('so_date', (string) ($order['so_date'] ?? $order['order_date'] ?? todayWib()));
$oldNonProfitReason = (string) old('non_profit_reason', (string) ($order['non_profit_reason'] ?? ''));
$oldNonProfitNotes  = (string) old('non_profit_notes', (string) ($order['non_profit_notes'] ?? ''));
$oldSettlement      = (string) old('settlement_option', (string) ($order['settlement_option'] ?? ''));
$oldGuaranteeType   = (string) old('guarantee_type', (string) ($order['guarantee_type'] ?? ''));
$oldGuaranteeValue  = (string) old('guarantee_value', (string) ($order['guarantee_value'] ?? ''));
$oldGuaranteeDoc    = (string) old('guarantee_doc_number', (string) ($order['guarantee_doc_number'] ?? ''));
$oldGuaranteeDue    = (string) old('guarantee_due_date', (string) ($order['guarantee_due_date'] ?? ''));
$oldGuaranteeNotes  = (string) old('guarantee_notes', (string) ($order['guarantee_notes'] ?? ''));

$soI18n = [
    'selectCustomer'    => lang('Sales.so.select_customer'),
    'submitBtnDefault'  => $isEdit ? lang('Sales.so.save_resubmit_btn') : lang('Sales.so.save_submit_btn'),
    'submitBtnWaiting'  => lang('Sales.so.save_draft_waiting_btn'),
    'creditSafe'        => lang('Sales.so.js_credit_safe'),
    'creditShort'       => lang('Sales.so.js_credit_short'),
    'creditDpReq'       => lang('Sales.so.js_credit_dp_req'),
    'lunasEnabled'      => lang('Sales.so.js_lunas_enabled'),
    'lunasInsufficient' => lang('Sales.so.js_lunas_insufficient'),
    'lunasNoAr'         => lang('Sales.so.js_lunas_no_ar'),
    'alertBoth'         => lang('Sales.so.js_alert_both'),
    'alertArLow'        => lang('Sales.so.js_alert_ar_low'),
    'alertNoAr'         => lang('Sales.so.js_alert_no_ar'),
    'minOneItem'        => lang('Sales.so.js_min_one_item'),
    'discountAuto'      => lang('Sales.so.js_discount_auto'),
    'discountDetail'    => lang('Sales.so.js_discount_detail'),
    'discountZero'      => lang('Sales.so.js_discount_zero'),
    'totalDiscAuto'     => lang('Sales.so.js_total_disc_auto'),
    'zoneSafe'          => lang('Sales.so.zone_safe'),
    'zoneWarning'       => lang('Sales.so.zone_warning'),
    'zoneDanger'        => lang('Sales.so.zone_danger'),
    'zoneSafeShort'     => lang('Sales.so.zone_safe_short'),
    'zoneWarningShort'  => lang('Sales.so.zone_warning_short'),
    'zoneDangerShort'   => lang('Sales.so.zone_danger_short'),
    'zoneDangerBanner'  => lang('Sales.so.js_zone_danger_banner'),
    'zoneWarningBanner' => lang('Sales.so.js_zone_warning_banner'),
    'zoneDocPrefix'     => lang('Sales.so.js_zone_doc_prefix'),
    'zoneDangerDesc'    => lang('Sales.so.js_zone_danger_desc'),
    'zoneWarningDesc'   => lang('Sales.so.js_zone_warning_desc'),
    'zoneSafeDesc'      => lang('Sales.so.zone_summary_safe'),
    'totalBaseTpl'      => lang('Sales.so.total_base_equiv'),
    'deleteTitle'       => lang('Sales.so.delete_row_title'),
];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div
    data-jfn-so-reguler-form
    data-jfn-sales-catalog="<?= esc(json_encode($catalog, JSON_UNESCAPED_UNICODE), 'attr') ?>"
    data-jfn-initial-items="<?= esc(json_encode($order['items'] ?? [], JSON_UNESCAPED_UNICODE), 'attr') ?>">

    <div class="jfn-page-header">
        <div>
            <a href="<?= site_url('sales/orders') ?>" class="jfn-back-link"><i class="bi bi-arrow-left"></i> <?= esc(lang('Common.actions.back')) ?></a>
            <div class="jfn-so-title-row">
                <h1 class="jfn-h1"><?= esc($isEdit ? lang('Sales.so.edit_title') : lang('Sales.so.create_title')) ?></h1>
                <?php if ($isEdit): ?>
                    <span class="jfn-doc-pill jfn-doc-so"><?= esc((string) $order['so_number']) ?></span>
                    <span class="jfn-chip <?= ($order['status'] ?? '') === 'Draft' ? 'jfn-chip-amber' : 'jfn-chip-gray' ?>">
                        <?= esc((string) ($order['status'] ?? 'Draft')) ?>
                    </span>
                <?php endif; ?>
            </div>
            <p class="jfn-caption mt-1 mb-0"><?= esc($isEdit ? lang('Sales.so.edit_subtitle') : lang('Sales.so.create_subtitle')) ?></p>
        </div>
    </div>

    <?php if ($isEdit && ! empty($order['revision_notes'])): ?>
        <div class="jfn-so-banner-note mt-3">
            <i class="bi bi-chat-square-text-fill fs-5"></i>
            <div>
                <strong><?= esc(lang('Sales.so.revision_notes_title')) ?></strong> <?= esc((string) $order['revision_notes']) ?>
            </div>
        </div>
    <?php endif; ?>

    <div id="soZoneTopBanner" class="jfn-alert jfn-alert-warning d-none mt-3"></div>

    <form method="post" action="<?= $actionUrl ?>" data-jfn-lock-submit class="mt-3 d-flex flex-column gap-3">
        <?= csrf_field() ?>

        <div class="jfn-card">
            <div class="jfn-card-header">
                <h2 class="jfn-section-title"><span class="jfn-step-num" aria-hidden="true">1</span><span><?= esc(lang('Sales.so.sec1_header')) ?></span></h2>
                <?php if ($isEdit): ?>
                    <span class="jfn-caption"><i class="bi bi-lock me-1"></i><?= esc(lang('Sales.so.lock_header_note')) ?></span>
                <?php endif; ?>
            </div>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label jfn-label"><?= esc(lang('Sales.so.col_so_number')) ?> <?= $isEdit ? esc(lang('Sales.so.locked_suffix')) : '' ?></label>
                    <div class="jfn-so-lock-field">
                        <span class="jfn-doc-pill jfn-doc-so"><?= $isEdit ? esc((string) $order['so_number']) : 'SO-' . currentPeriodYmWib() . '-00xx' ?></span>
                        <span class="jfn-caption"><?= $isEdit ? '<i class="bi bi-lock"></i>' : esc(lang('Sales.so.auto_label')) ?></span>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label jfn-label jfn-required"><?= esc(lang('Sales.so.col_date')) ?></label>
                    <input type="date" name="so_date" class="form-control" value="<?= esc($soDateValue) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label jfn-label"><?= esc(lang('Sales.so.col_type')) ?> <?= $isEdit ? esc(lang('Sales.so.locked_suffix')) : '' ?></label>
                    <div class="jfn-so-lock-field">
                        <span class="jfn-chip jfn-chip-gray"><?= esc(lang('Sales.so.type_regular')) ?></span>
                        <?php if ($isEdit): ?><i class="bi bi-lock"></i><?php endif; ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label jfn-label jfn-required mb-0"><?= esc(lang('Sales.so.col_customer')) ?></label>
                        <span id="soCustomerCodePill" class="jfn-doc-pill jfn-doc-code"><?= esc((string) ($order['customer_code'] ?? 'CUST')) ?></span>
                    </div>
                    <select name="customer_id" id="soCustomerSelect" class="form-select" required>
                        <option value=""><?= esc(lang('Sales.so.select_customer')) ?></option>
                        <?php foreach ($catalog['customers'] as $c): ?>
                            <?php
                            $addrVal    = (string) ($c['shipping_address'] ?? $c['address'] ?? '');
                            $contactVal = (string) ($c['contact_info'] ?? $c['phone'] ?? '');
                            ?>
                            <option
                                value="<?= esc((string) $c['id']) ?>"
                                data-code="<?= esc((string) ($c['code'] ?? '')) ?>"
                                data-address="<?= esc($addrVal) ?>"
                                data-contact="<?= esc($contactVal) ?>"
                                <?= (string) $c['id'] === $selectedCustomerId ? 'selected' : '' ?>>
                                <?= esc((string) ($c['code'] ?? '')) ?> — <?= esc((string) ($c['name'] ?? '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label jfn-label"><?= esc(lang('Sales.so.shipping_address')) ?></label>
                    <input type="text" name="shipping_address" id="soShippingAddress" class="form-control" value="<?= esc((string) old('shipping_address', (string) ($order['shipping_address'] ?? ''))) ?>" placeholder="<?= esc(lang('Sales.so.shipping_address_ph'), 'attr') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label jfn-label"><?= esc(lang('Sales.so.contact_label')) ?></label>
                    <input type="text" name="customer_contact" id="soCustomerContact" class="form-control" value="<?= esc((string) old('customer_contact', (string) ($order['customer_contact'] ?? $order['customer_phone'] ?? ''))) ?>" placeholder="<?= esc(lang('Sales.so.contact_ph'), 'attr') ?>" readonly>
                </div>
            </div>
        </div>

        <div class="jfn-card">
            <div class="jfn-card-header">
                <div>
                    <h2 class="jfn-section-title"><span class="jfn-step-num" aria-hidden="true">2</span><span><?= esc(lang('Sales.so.sec2_items')) ?></span></h2>
                    <p class="jfn-caption mb-0"><?= esc(lang('Sales.so.sec2_formula')) ?></p>
                </div>
                <button type="button" id="btnAddSoItem" class="btn-jfn-secondary btn-jfn-sm">
                    <i class="bi bi-plus-lg"></i> <?= esc(lang('Sales.so.add_item_btn')) ?>
                </button>
            </div>

            <div class="jfn-so-fit-wrap">
                <table class="jfn-table jfn-so-fit-table w-100 mb-0">
                    <thead>
                        <tr>
                            <th style="width:16%;"><?= esc(lang('Sales.so.th_item_fg')) ?></th>
                            <th style="width:10%;"><?= esc(lang('Sales.so.th_unit')) ?></th>
                            <th class="jfn-num" style="width:6.5%;"><?= esc(lang('Sales.so.th_qty')) ?></th>
                            <th class="jfn-num" style="width:9%;"><?= esc(lang('Sales.so.th_est_hpp')) ?></th>
                            <th class="jfn-num" style="width:9%;"><?= esc(lang('Sales.so.th_floor_price')) ?></th>
                            <th class="jfn-num" style="width:9%;"><?= esc(lang('Sales.so.th_normal_price')) ?></th>
                            <th class="jfn-num" style="width:10.5%;"><?= esc(lang('Sales.so.th_discount')) ?></th>
                            <th class="jfn-num" style="width:9%;"><?= esc(lang('Sales.so.th_net_unit')) ?></th>
                            <th class="jfn-num" style="width:9.5%;"><?= esc(lang('Sales.so.th_subtotal_net')) ?></th>
                            <th class="text-center" style="width:7.5%;"><?= esc(lang('Sales.so.th_zone')) ?></th>
                            <th class="text-center" style="width:4%;"><?= esc(lang('Sales.so.th_action')) ?></th>
                        </tr>
                    </thead>
                    <tbody id="soItemsBody"></tbody>
                </table>
            </div>
        </div>

        <!-- Indikator Kredit & Tunggakan Customer -->
        <div class="jfn-card" id="soCreditCard">
            <div class="jfn-card-header">
                <h2 class="jfn-h3 mb-0"><?= esc(lang('Sales.so.credit_panel_title')) ?></h2>
                <span id="soCreditStatusChip" class="jfn-chip jfn-chip-gray"><?= esc(lang('Sales.so.select_customer')) ?></span>
            </div>
            <div class="row g-3" id="soCreditMetrics">
                <div class="col-md-3">
                    <div class="p-3 border" style="background-color: var(--bg-surface-alt); border-radius:4px;">
                        <div class="jfn-caption"><?= esc(lang('Sales.so.credit_limit_label')) ?></div>
                        <div class="fw-bold jfn-mono" id="soCredLimit">Rp 0</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border" style="background-color: var(--bg-surface-alt); border-radius:4px;">
                        <div class="jfn-caption"><?= esc(lang('Sales.so.credit_used_now')) ?></div>
                        <div class="fw-bold jfn-mono" id="soCredExposure">Rp 0</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border" style="background-color: var(--bg-surface-alt); border-radius:4px;">
                        <div class="jfn-caption"><?= esc(lang('Sales.so.credit_used_after')) ?></div>
                        <div class="fw-bold jfn-mono" id="soCredProjected">Rp 0</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-3 border" style="background-color: var(--bg-surface-alt); border-radius:4px;">
                        <div class="jfn-caption"><?= esc(lang('Sales.so.credit_arrears')) ?></div>
                        <div class="fw-bold jfn-mono" id="soCredArrears">Rp 0</div>
                    </div>
                </div>
            </div>

            <div id="soCreditOptionBox" class="mt-3 pt-3 border-top <?= ($oldSettlement !== '') ? '' : 'd-none' ?>">
                <div class="jfn-alert jfn-alert-warning py-2 mb-3">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    <span id="soCreditAlertText" style="font-size:14.5px;"><?= esc(lang('Sales.so.credit_over_alert')) ?></span>
                </div>
                <div class="row g-3">
                    <div class="col-md-4" id="soSettlementSelectWrap">
                        <label for="settlement_option" class="form-label jfn-label"><?= esc(lang('Sales.so.settlement_label')) ?> <span class="text-danger">*</span></label>
                        <select name="settlement_option" id="settlement_option" class="form-select">
                            <option value=""><?= esc(lang('Sales.so.select_option')) ?></option>
                            <option value="LUNAS_DULU" <?= $oldSettlement === 'LUNAS_DULU' ? 'selected' : '' ?>><?= esc(lang('Sales.so.opt_lunas_dulu')) ?></option>
                            <option value="JAMINAN" <?= $oldSettlement === 'JAMINAN' ? 'selected' : '' ?>><?= esc(lang('Sales.so.opt_jaminan_dp')) ?></option>
                        </select>
                    </div>
                </div>

                <div id="soGuaranteeFields" class="row g-3 mt-1 <?= $oldSettlement === 'JAMINAN' ? '' : 'd-none' ?>">
                    <div class="col-md-4">
                        <label class="form-label jfn-label"><?= esc(lang('Sales.so.guarantee_type_label')) ?></label>
                        <input type="hidden" name="guarantee_type" id="guarantee_type" value="DP">
                        <div class="form-control bg-light fw-semibold"><?= esc(lang('Sales.so.guarantee_dp_value')) ?></div>
                    </div>
                    <div class="col-md-4">
                        <label for="guarantee_value" class="form-label jfn-label"><?= esc(lang('Sales.so.planned_dp_label')) ?></label>
                        <input type="text" inputmode="numeric" name="guarantee_value" id="guarantee_value" class="form-control jfn-num jfn-rp-input" value="<?= esc($oldGuaranteeValue !== '' && is_numeric($oldGuaranteeValue) ? number_format((float) $oldGuaranteeValue, 0, ',', '.') : $oldGuaranteeValue) ?>" placeholder="0">
                        <div class="form-text"><?= esc(lang('Sales.so.planned_dp_help')) ?></div>
                    </div>
                    <div class="col-md-4">
                        <label for="guarantee_notes" class="form-label jfn-label"><?= esc(lang('Sales.so.planned_dp_notes_label')) ?></label>
                        <input type="text" name="guarantee_notes" id="guarantee_notes" class="form-control" value="<?= esc($oldGuaranteeNotes) ?>" placeholder="<?= esc(lang('Sales.so.planned_dp_notes_ph'), 'attr') ?>">
                    </div>
                </div>
            </div>
        </div>

        <!-- Alasan Non-Profit (wajib saat hpp_zone = BAHAYA) -->
        <div class="jfn-card <?= ($oldNonProfitReason !== '' || ($order['hpp_zone'] ?? '') === 'BAHAYA') ? '' : 'd-none' ?>" id="soNonProfitCard">
            <div class="jfn-card-header">
                <h2 class="jfn-h3 mb-0 text-danger"><i class="bi bi-shield-exclamation me-1"></i><?= esc(lang('Sales.so.non_profit_title')) ?></h2>
                <span class="jfn-chip jfn-chip-red"><?= esc(lang('Sales.so.non_profit_badge')) ?></span>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="non_profit_reason" class="form-label jfn-label"><?= esc(lang('Sales.so.non_profit_reason_label')) ?> <span class="text-danger">*</span></label>
                    <select name="non_profit_reason" id="non_profit_reason" class="form-select">
                        <option value=""><?= esc(lang('Sales.so.select_reason')) ?></option>
                        <option value="SAMPEL" <?= $oldNonProfitReason === 'SAMPEL' ? 'selected' : '' ?>><?= esc(lang('Sales.so.np_sampel')) ?></option>
                        <option value="PROMO" <?= $oldNonProfitReason === 'PROMO' ? 'selected' : '' ?>><?= esc(lang('Sales.so.np_promo')) ?></option>
                        <option value="MENDEKATI_KEDALUWARSA" <?= $oldNonProfitReason === 'MENDEKATI_KEDALUWARSA' ? 'selected' : '' ?>><?= esc(lang('Sales.so.np_expiring')) ?></option>
                        <option value="CUSTOMER_STRATEGIS" <?= $oldNonProfitReason === 'CUSTOMER_STRATEGIS' ? 'selected' : '' ?>><?= esc(lang('Sales.so.np_strategic')) ?></option>
                        <option value="LAINNYA" <?= $oldNonProfitReason === 'LAINNYA' ? 'selected' : '' ?>><?= esc(lang('Sales.so.np_other')) ?></option>
                    </select>
                </div>
                <div class="col-md-8">
                    <label for="non_profit_notes" class="form-label jfn-label"><?= esc(lang('Sales.so.non_profit_notes_label')) ?> <span class="text-danger">*</span></label>
                    <textarea name="non_profit_notes" id="non_profit_notes" rows="2" class="form-control" placeholder="<?= esc(lang('Sales.so.non_profit_notes_ph'), 'attr') ?>"><?= esc($oldNonProfitNotes) ?></textarea>
                </div>
            </div>
        </div>

        <div class="jfn-card">
            <div class="jfn-card-header">
                <h2 class="jfn-section-title"><span class="jfn-step-num" aria-hidden="true">3</span><span><?= esc(lang('Sales.so.sec3_summary')) ?></span></h2>
            </div>

            <div class="row g-3 align-items-stretch">
                <div class="col-lg-7 d-flex flex-column justify-content-between gap-2">
                    <div id="soZoneSummaryBox" class="jfn-so-zone-box">
                        <strong><?= esc(lang('Sales.so.zone_safe')) ?></strong> — <?= esc(lang('Sales.so.zone_summary_safe')) ?>
                    </div>
                    <div>
                        <span id="soSummaryBaseQty" class="jfn-so-unit-pill"><?= esc(lang('Sales.so.total_base_equiv', ['qty' => '0'])) ?></span>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="jfn-so-totals-box">
                        <div class="jfn-so-totals-row">
                            <span style="color:var(--jfn-text-secondary);"><?= esc(lang('Sales.so.gross_sales')) ?></span>
                            <span id="soSummaryGross" class="jfn-mono fw-semibold">Rp 0</span>
                        </div>
                        <div class="jfn-so-totals-row">
                            <span style="color:var(--jfn-text-secondary);"><?= esc(lang('Sales.so.total_discount')) ?></span>
                            <span id="soSummaryDisc" class="jfn-mono text-danger">- Rp 0</span>
                        </div>
                        <div id="soGrandNetRow" class="jfn-so-totals-row is-grand">
                            <span><?= esc(lang('Sales.so.col_total')) ?></span>
                            <span id="soSummaryNet" class="jfn-mono fs-5">Rp 0</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="jfn-card-footer">
                <a href="<?= site_url('sales/orders') ?>" class="btn-jfn-ghost"><?= esc(lang('Sales.so.cancel_btn')) ?></a>
                <button type="submit" name="submit_action" value="draft" class="btn-jfn-secondary"><?= esc(lang('Sales.so.save_draft_btn')) ?></button>
                <button type="submit" id="btnSubmitSo" name="submit_action" value="submit" class="btn-jfn-primary" style="min-height: 46px; padding: 0 24px;">
                    <?= esc($isEdit ? lang('Sales.so.save_resubmit_btn') : lang('Sales.so.save_submit_btn')) ?>
                </button>
            </div>
        </div>
    </form>
</div>

<?php $this->endSection(); ?>
<?php $this->section('scripts'); ?>
<script>
window.JFN_SALES_I18N = <?= json_encode($soI18n, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= base_url('assets/js/sales.js') ?>"></script>
<script>
(function () {
    const I18N = window.JFN_SALES_I18N || {};
    const creditMap = <?= json_encode($customerCreditMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    const custSel   = document.getElementById('soCustomerSelect');
    const netEl     = document.getElementById('soSummaryNet');
    const optBox    = document.getElementById('soCreditOptionBox');
    const optSel    = document.getElementById('settlement_option');
    const guarBox   = document.getElementById('soGuaranteeFields');
    const chipEl    = document.getElementById('soCreditStatusChip');
    const npCard    = document.getElementById('soNonProfitCard');
    const zoneBox   = document.getElementById('soZoneSummaryBox');

    function parseRupiahText(txt) {
        const cleaned = String(txt || '').replace(/[^0-9,-]/g, '').replace(/\./g, '').replace(',', '.');
        const num = parseFloat(cleaned);
        return Number.isFinite(num) ? num : 0;
    }

    function fmtRp(val) {
        return 'Rp ' + Math.round(Number(val) || 0).toLocaleString('id-ID');
    }

    function refreshCreditPanel() {
        const cid = custSel ? custSel.value : '';
        const info = cid && creditMap[cid] ? creditMap[cid] : null;
        if (!info) {
            if (chipEl) { chipEl.textContent = I18N.selectCustomer || ''; chipEl.className = 'jfn-chip jfn-chip-gray'; }
            return;
        }
        const limit    = Number(info.credit_limit || 0);
        const piutang  = Number(info.unpaid_do_exposure || 0);
        const openSo   = Number(info.open_so_exposure || 0);
        const exposure = piutang + openSo;
        const avail    = limit - exposure;
        const arrears  = Number(info.arrears_amount || 0);
        const orderNet = parseRupiahText(netEl ? netEl.textContent : '0');
        const proj     = exposure + orderNet;
        const kurang   = Math.max(0, orderNet - avail);

        document.getElementById('soCredLimit').textContent     = fmtRp(limit);
        document.getElementById('soCredExposure').textContent  = fmtRp(exposure);
        document.getElementById('soCredProjected').textContent = fmtRp(proj);
        document.getElementById('soCredArrears').textContent   = fmtRp(arrears);

        const over           = kurang > 0;
        const hasReceivables = piutang > 0;
        const canLunasDulu   = over && hasReceivables && piutang >= kurang;
        const alertTextEl    = document.getElementById('soCreditAlertText');
        const lunasOpt       = optSel ? optSel.querySelector('option[value="LUNAS_DULU"]') : null;
        const guarTypeSel    = document.getElementById('guarantee_type');
        const gVal           = document.getElementById('guarantee_value');
        const submitBtn      = document.getElementById('btnSubmitSo');

        if (over) {
            if (submitBtn) {
                submitBtn.textContent = I18N.submitBtnWaiting || '';
            }
            optBox.classList.remove('d-none');

            if (canLunasDulu) {
                if (lunasOpt) { lunasOpt.hidden = false; lunasOpt.disabled = false; lunasOpt.textContent = I18N.lunasEnabled || ''; }
                if (alertTextEl) {
                    alertTextEl.textContent = (I18N.alertBoth || '')
                        .replace('{avail}', fmtRp(avail))
                        .replace('{short}', fmtRp(kurang))
                        .replace('{ar}', fmtRp(piutang));
                }
                chipEl.textContent = (I18N.creditShort || '').replace('{short}', fmtRp(kurang));
                chipEl.className = 'jfn-chip jfn-chip-red';
            } else {
                if (lunasOpt) {
                    lunasOpt.hidden = false;
                    lunasOpt.disabled = true;
                    lunasOpt.textContent = hasReceivables ? (I18N.lunasInsufficient || '') : (I18N.lunasNoAr || '');
                }
                if (optSel && optSel.value !== 'JAMINAN') {
                    optSel.value = 'JAMINAN';
                }
                if (guarTypeSel && !guarTypeSel.value) {
                    guarTypeSel.value = 'DP';
                }
                if (alertTextEl) {
                    const tpl = hasReceivables ? (I18N.alertArLow || '') : (I18N.alertNoAr || '');
                    alertTextEl.textContent = tpl
                        .replace('{avail}', fmtRp(avail))
                        .replace('{short}', fmtRp(kurang))
                        .replace('{ar}', fmtRp(piutang));
                }
                chipEl.textContent = (I18N.creditDpReq || '').replace('{short}', fmtRp(kurang));
                chipEl.className = 'jfn-chip jfn-chip-amber';
            }
            if (gVal && (!gVal.value || parseRupiahText(gVal.value) < kurang)) {
                gVal.placeholder = 'Min. ' + Math.round(kurang).toLocaleString('id-ID');
            }
            refreshGuaranteeBox();
        } else {
            if (submitBtn) {
                submitBtn.textContent = I18N.submitBtnDefault || '';
            }
            optBox.classList.add('d-none');
            if (lunasOpt) { lunasOpt.hidden = false; lunasOpt.disabled = false; lunasOpt.textContent = I18N.lunasEnabled || ''; }
            if (optSel) optSel.value = '';
            if (guarBox) guarBox.classList.add('d-none');
            if (gVal) gVal.required = false;
            chipEl.textContent = (I18N.creditSafe || '').replace('{avail}', fmtRp(avail));
            chipEl.className = 'jfn-chip jfn-chip-green';
        }
    }

    function refreshGuaranteeBox() {
        if (!optSel || !guarBox) return;
        guarBox.classList.toggle('d-none', optSel.value !== 'JAMINAN');
    }

    function refreshNonProfitVisibility() {
        if (!npCard || !zoneBox) return;
        if (zoneBox.classList.contains('is-danger')) {
            npCard.classList.remove('d-none');
        }
    }

    function formatRupiahInput(el) {
        const digits = String(el.value || '').replace(/\D/g, '');
        el.value = digits === '' ? '' : Number(digits).toLocaleString('id-ID');
    }

    document.querySelectorAll('.jfn-rp-input').forEach(function (el) {
        el.addEventListener('input', function () { formatRupiahInput(el); });
    });

    if (custSel) custSel.addEventListener('change', refreshCreditPanel);
    if (optSel) optSel.addEventListener('change', refreshGuaranteeBox);

    if (netEl && window.MutationObserver) {
        new MutationObserver(refreshCreditPanel).observe(netEl, { childList: true, characterData: true, subtree: true });
    }
    if (zoneBox && window.MutationObserver) {
        new MutationObserver(refreshNonProfitVisibility).observe(zoneBox, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['class'] });
    }

    refreshCreditPanel();
    refreshGuaranteeBox();
    refreshNonProfitVisibility();
})();
</script>
<?php $this->endSection(); ?>
