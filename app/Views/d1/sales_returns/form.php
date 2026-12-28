<?php
$eligibleDos = $eligibleDos ?? [];
$doItemsMap  = $doItemsMap ?? [];
$retI18n     = [
    'selectDoFirst'    => lang('Sales.returns.select_do_first'),
    'itemsEmptyPrompt' => lang('Sales.returns.items_empty_prompt'),
    'itemsEmptyDo'     => lang('Sales.returns.items_empty_do'),
    'minOrderTip'      => lang('Sales.returns.js_min_order_tip'),
    'notReturnable'    => lang('Sales.returns.js_not_returnable'),
    'soOrderLabel'     => lang('Sales.returns.js_so_order_label'),
    'minOrderNote'     => lang('Sales.returns.js_min_order_note'),
    'max20Note'        => lang('Sales.returns.js_max_20_note'),
    'elapsedSuffix'    => lang('Sales.returns.js_elapsed_suffix'),
    'unitDays'         => lang('Sales.returns.unit_days'),
    'unitHours'        => lang('Sales.returns.unit_hours'),
    'unitMinutes'      => lang('Sales.returns.unit_minutes'),
];
?>
<?php $this->extend('layouts/main'); ?>
<?php $this->section('content'); ?>

<link href="<?= base_url('assets/css/sales.css') ?>" rel="stylesheet">

<div class="jfn-page-header">
    <div>
        <a href="<?= site_url('sales/returns') ?>" class="btn-jfn-ghost btn-jfn-sm mb-2">
            <i class="bi bi-arrow-left"></i> <?= esc(lang('Sales.returns.back_to_list')) ?>
        </a>
        <h1 class="jfn-h1"><?= esc(lang('Sales.returns.create_title')) ?></h1>
        <p class="jfn-caption mt-1 mb-0"><?= esc(lang('Sales.returns.create_subtitle')) ?></p>
    </div>
</div>

<?php if ($eligibleDos === []): ?>
    <div class="jfn-alert jfn-alert-warning mt-3">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div>
            <strong><?= esc(lang('Sales.returns.no_eligible_do_title')) ?></strong>
            <?= esc(lang('Sales.returns.no_eligible_do_desc')) ?>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="<?= site_url('sales/returns') ?>" data-jfn-lock-submit class="mt-3 d-flex flex-column gap-3">
    <?= csrf_field() ?>

    <div class="jfn-card">
        <div class="jfn-card-header">
            <h2 class="jfn-h2 mb-0"><?= esc(lang('Sales.returns.sec_do_header')) ?></h2>
        </div>
        <div class="jfn-card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="selectDoId" class="form-label fw-semibold"><?= esc(lang('Sales.returns.col_do_no')) ?> <span class="text-danger">*</span></label>
                    <select id="selectDoId" name="delivery_order_id" class="form-select" required>
                        <option value=""><?= esc(lang('Sales.returns.select_do_ph')) ?></option>
                        <?php foreach ($eligibleDos as $do): ?>
                            <option value="<?= (int) $do['id'] ?>" <?= (string) old('delivery_order_id') === (string) $do['id'] ? 'selected' : '' ?>>
                                <?= esc((string) $do['do_number']) ?> <?= esc(lang('Sales.returns.do_received_suffix')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold"><?= esc(lang('Sales.returns.col_so_no')) ?></label>
                    <input type="text" id="infoSoNumber" class="form-control" readonly value="—" style="background-color: var(--jfn-surface-subtle);">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold"><?= esc(lang('Sales.returns.col_customer')) ?></label>
                    <input type="text" id="infoCustomer" class="form-control" readonly value="—" style="background-color: var(--jfn-surface-subtle);">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold"><?= esc(lang('Sales.returns.do_received_date')) ?></label>
                    <input type="text" id="infoReceivedAt" class="form-control jfn-mono" readonly value="—" style="background-color: var(--jfn-surface-subtle);">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold"><?= esc(lang('Sales.returns.elapsed_since_rcv')) ?></label>
                    <div id="infoSlaBadge" class="form-control d-flex align-items-center" style="background-color: var(--jfn-surface-subtle);">
                        <span class="text-muted"><?= esc(lang('Sales.returns.select_do_first')) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="jfn-card">
        <div class="jfn-card-header">
            <h2 class="jfn-h2 mb-0"><?= esc(lang('Sales.returns.sec_items')) ?></h2>
        </div>
        <div class="jfn-table-wrap">
            <table class="jfn-table">
                <thead>
                    <tr>
                        <th style="width: 44px;" class="text-center"><?= esc(lang('Sales.returns.th_pick')) ?></th>
                        <th><?= esc(lang('Sales.returns.th_item_fg')) ?></th>
                        <th class="text-end"><?= esc(lang('Sales.returns.th_qty_do_received')) ?></th>
                        <th><?= esc(lang('Sales.returns.th_return_unit')) ?></th>
                        <th style="width: 180px;"><?= esc(lang('Sales.returns.th_qty_return')) ?> <span class="text-danger">*</span></th>
                    </tr>
                </thead>
                <tbody id="retItemsBody">
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4"><?= esc(lang('Sales.returns.items_empty_prompt')) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="jfn-card">
        <div class="jfn-card-header">
            <h2 class="jfn-h2 mb-0"><?= esc(lang('Sales.returns.sec_claim_notes')) ?></h2>
        </div>
        <div class="jfn-card-body">
            <label for="claimNotes" class="form-label fw-semibold"><?= esc(lang('Sales.returns.claim_notes_label')) ?> <span class="text-danger">*</span></label>
            <textarea id="claimNotes" name="claim_notes" rows="3" class="form-control" required placeholder="<?= esc(lang('Sales.returns.claim_notes_ph'), 'attr') ?>"><?= esc((string) old('claim_notes', '')) ?></textarea>
            <div class="jfn-caption mt-2"><?= esc(lang('Sales.returns.claim_notes_help')) ?></div>

            <div id="retExceptionWrap" class="mt-3 pt-3 border-top <?= old('exception_notes') ? '' : 'd-none' ?>">
                <div class="jfn-alert jfn-alert-warning py-2 mb-2">
                    <i class="bi bi-exclamation-triangle me-1"></i>
                    <span id="retExceptionMsg" style="font-size:14.5px;"><?= esc(lang('Sales.returns.exception_warn')) ?></span>
                </div>
                <label for="exceptionNotes" class="form-label fw-semibold"><?= esc(lang('Sales.returns.exception_label')) ?> <span class="text-danger">*</span></label>
                <textarea id="exceptionNotes" name="exception_notes" rows="2" class="form-control" placeholder="<?= esc(lang('Sales.returns.exception_ph'), 'attr') ?>"><?= esc((string) old('exception_notes', '')) ?></textarea>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= site_url('sales/returns') ?>" class="btn-jfn-secondary"><?= esc(lang('Sales.returns.cancel_btn')) ?></a>
        <button type="submit" class="btn-jfn-primary" style="min-height: 46px; padding: 0 24px;" <?= $eligibleDos === [] ? 'disabled' : '' ?>>
            <i class="bi bi-send"></i> <?= esc(lang('Sales.returns.submit_btn')) ?>
        </button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const I18N        = <?= json_encode($retI18n, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    const eligibleDos = <?= json_encode($eligibleDos, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    const doItemsMap  = <?= json_encode($doItemsMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;

    const selectDo      = document.getElementById('selectDoId');
    const infoSo        = document.getElementById('infoSoNumber');
    const infoCustomer  = document.getElementById('infoCustomer');
    const infoReceived  = document.getElementById('infoReceivedAt');
    const infoSlaBadge  = document.getElementById('infoSlaBadge');
    const retItemsBody  = document.getElementById('retItemsBody');

    const escHtml = (str) => String(str ?? '').replace(/[&<>"']/g, (m) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));

    const formatNum = (val) => {
        const n = Number(val);
        return Number.isFinite(n) ? n.toLocaleString('id-ID', { maximumFractionDigits: 4 }) : '0';
    };

    const renderDo = (doId) => {
        const doObj = eligibleDos.find((d) => String(d.id) === String(doId));
        if (!doObj) {
            infoSo.value = '—';
            infoCustomer.value = '—';
            infoReceived.value = '—';
            infoSlaBadge.innerHTML = `<span class="text-muted">${escHtml(I18N.selectDoFirst)}</span>`;
            retItemsBody.innerHTML = `<tr><td colspan="5" class="text-center text-muted py-4">${escHtml(I18N.itemsEmptyPrompt)}</td></tr>`;
            return;
        }

        infoSo.value = doObj.so_number || '—';
        infoCustomer.value = `${doObj.customer_code || ''} — ${doObj.customer_name || ''}`.trim();

        const recDate = doObj.received_at ? new Date(doObj.received_at) : null;
        infoReceived.value = doObj.received_at
            ? (window.JfnERP && typeof window.JfnERP.formatDateTimeWib === 'function'
                ? window.JfnERP.formatDateTimeWib(doObj.received_at, true) + ' WIB'
                : (recDate && !isNaN(recDate) ? recDate.toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' }) : doObj.received_at))
            : '—';

        if (recDate && !isNaN(recDate)) {
            const elapsedMs = Math.max(0, Date.now() - recDate.getTime());
            const totalMins = Math.floor(elapsedMs / 60000);
            const days = Math.floor(totalMins / 1440);
            const hrs  = Math.floor((totalMins % 1440) / 60);
            const mins = totalMins % 60;
            const durText = (days > 0 ? `${days} ${I18N.unitDays} ` : '') + `${hrs} ${I18N.unitHours} ${mins} ${I18N.unitMinutes}`;
            const chipCls = elapsedMs > 86400000 ? 'jfn-chip-amber' : 'jfn-chip-green';
            infoSlaBadge.innerHTML = `<span class="jfn-chip ${chipCls}"><i class="bi bi-clock"></i> ${escHtml(I18N.elapsedSuffix.replace('{dur}', durText))}</span>`;
        } else {
            infoSlaBadge.innerHTML = '<span class="text-muted">—</span>';
        }

        const items = doItemsMap[doId] || [];
        if (items.length === 0) {
            retItemsBody.innerHTML = `<tr><td colspan="5" class="text-center text-muted py-4">${escHtml(I18N.itemsEmptyDo)}</td></tr>`;
            return;
        }

        retItemsBody.innerHTML = items.map((it, idx) => {
            const deliveredPcs = Number(it.qty_delivered_base || 0);
            const ordBasePcs   = Number(it.so_qty_ordered_base || 0);
            const belowMin1000 = ordBasePcs < 1000;
            const maxReturnPcs = Math.floor(deliveredPcs * 0.2);
            const baseUnitId   = Number(it.base_unit_id || it.unit_id);
            return `
            <tr class="${belowMin1000 ? 'table-light text-muted' : ''}">
                <td class="text-center">
                    <input type="checkbox" class="form-check-input js-ret-check" data-idx="${idx}" data-max="${maxReturnPcs}" ${belowMin1000 ? `disabled title="${escHtml(I18N.minOrderTip)}"` : ''}>
                </td>
                <td>
                    <span class="jfn-doc-pill jfn-doc-code">${escHtml(it.item_code)}</span>
                    <div class="fw-semibold mt-1">${escHtml(it.item_name)}</div>
                    ${belowMin1000 ? `<span class="jfn-chip jfn-chip-red mt-1">${escHtml(I18N.notReturnable)}</span>` : ''}
                    <input type="hidden" name="items[${idx}][delivery_order_item_id]" value="${Number(it.id)}" disabled class="js-ret-field-${idx}">
                </td>
                <td class="text-end jfn-mono">
                    <div class="fw-semibold">${formatNum(it.qty_delivered)} ${escHtml(it.unit_code)}</div>
                    <div class="jfn-caption">${formatNum(deliveredPcs)} PCS (${escHtml(I18N.soOrderLabel.replace('{qty}', formatNum(ordBasePcs)))})</div>
                </td>
                <td>
                    <input type="hidden" name="items[${idx}][unit_id]" value="${baseUnitId}" disabled class="js-ret-field-${idx}">
                    <span class="jfn-chip jfn-chip-gray">PCS</span>
                </td>
                <td>
                    <input type="number" step="1" min="0" max="${maxReturnPcs}" name="items[${idx}][qty_return]" class="form-control jfn-mono text-end js-ret-qty-${idx} js-ret-field-${idx}" value="" placeholder="0" data-max="${maxReturnPcs}" disabled>
                    <div class="jfn-caption text-end mt-1">${belowMin1000 ? escHtml(I18N.minOrderNote) : escHtml(I18N.max20Note.replace('{qty}', formatNum(maxReturnPcs)))}</div>
                </td>
            </tr>
        `;
        }).join('');

        const excWrap  = document.getElementById('retExceptionWrap');
        const excInput = document.getElementById('exceptionNotes');
        const checkExceptions = () => {
            let needsExc = false;
            retItemsBody.querySelectorAll('.js-ret-check').forEach((chk) => {
                if (!chk.checked) return;
                const idx = Number(chk.dataset.idx);
                const it = items[idx];
                if (!it) return;
                const qtyInput = retItemsBody.querySelector(`.js-ret-qty-${idx}`);
                const qtyPcs   = Number(qtyInput ? qtyInput.value : 0);
                const ordBase  = Number(it.so_qty_ordered_base || 0);
                const prevBase = Number(it.so_qty_returned_base || 0);
                const cumBase  = prevBase + qtyPcs;
                if (ordBase > 0 && cumBase > ordBase * 0.2) {
                    needsExc = true;
                }
            });
            if (excWrap) excWrap.classList.toggle('d-none', !needsExc);
            if (excInput) excInput.required = needsExc;
        };

        retItemsBody.querySelectorAll('.js-ret-check').forEach((chk) => {
            chk.addEventListener('change', () => {
                const idx = chk.dataset.idx;
                const maxQty = chk.dataset.max;
                const qtyInput = retItemsBody.querySelector(`.js-ret-qty-${idx}`);
                const fields = retItemsBody.querySelectorAll(`.js-ret-field-${idx}`);
                fields.forEach((f) => { f.disabled = !chk.checked; });
                if (chk.checked) {
                    qtyInput.value = maxQty;
                } else {
                    qtyInput.value = '';
                }
                checkExceptions();
            });
        });

        retItemsBody.querySelectorAll('input[type="number"]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const maxAllowed = Number(inp.dataset.max || 0);
                if (inp.value !== '') {
                    const num = Number(inp.value);
                    if (num > maxAllowed) {
                        inp.value = String(maxAllowed);
                    } else if (num < 0) {
                        inp.value = '0';
                    }
                }
                checkExceptions();
            });
        });
        checkExceptions();
    };

    selectDo.addEventListener('change', (e) => renderDo(e.target.value));
    if (selectDo.value) {
        renderDo(selectDo.value);
    }
});
</script>

<?php $this->endSection(); ?>
