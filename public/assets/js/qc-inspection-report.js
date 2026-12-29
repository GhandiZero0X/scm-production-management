/**
 * D4 · Quality Control — Laporan Inspeksi (IR) & Penyelesaian Hold
 */
(function () {
  'use strict';

  const bootEl = document.getElementById('irBootData');
  if (!bootEl) return;

  let boot = {};
  try {
    boot = JSON.parse(bootEl.textContent || '{}');
  } catch (e) {
    console.error('Gagal membaca data awal IR:', e);
    return;
  }

  const state = {
    activeTab: boot.activeTab || 'list',
    canManageIr: Boolean(boot.canManageIr),
    kpis: boot.kpis || {},
    irList: Array.isArray(boot.irList) ? boot.irList : [],
    holdPendingIrs: Array.isArray(boot.holdPendingIrs) ? boot.holdPendingIrs : [],
    pendingProResults: Array.isArray(boot.pendingProResults) ? boot.pendingProResults : [],
    finalIrParameters: Array.isArray(boot.finalIrParameters) ? boot.finalIrParameters : [],
    selectedHoldIrId: Number(boot.selectedHoldIrId || 0),
    selectedProId: Number(boot.selectedProId || 0),
    irPage: 1,
    perPage: 10,
    urls: boot.urls || {},
    finalIrValues: {},
    finalIrPassMap: {},
    holdRecheck: {},
    holdRecheckValues: {},
    holdRecheckPassMap: {},
  };

  const I18N = window.IR_I18N || {};
  function t(key, fallback, vars) {
    let str = typeof I18N[key] === 'string' && I18N[key] !== '' ? I18N[key] : fallback;
    if (vars && typeof vars === 'object') {
      Object.keys(vars).forEach((k) => {
        str = str.replaceAll(`{${k}}`, String(vars[k]));
      });
    }
    return str;
  }

  function initDefaultFinalIrState() {
    state.finalIrValues = {};
    state.finalIrPassMap = {};
    state.finalIrParameters.forEach((fp) => {
      if (!fp || !fp.code) return;
      if (fp.data_type === 'BOOLEAN_STATUS') {
        state.finalIrValues[fp.code] = fp.pass_label || t('passDefault', 'Lulus');
        state.finalIrPassMap[fp.code] = true;
      } else {
        const defVal = fp.min_value !== null ? Number(fp.min_value) : 0;
        state.finalIrValues[fp.code] = defVal.toFixed(2);
        state.finalIrPassMap[fp.code] = true;
      }
    });
  }
  initDefaultFinalIrState();

  function initDefaultHoldRecheckState() {
    state.holdRecheck = {};
    state.holdRecheckValues = {};
    state.holdRecheckPassMap = {};
    state.finalIrParameters.forEach((fp) => {
      if (!fp || !fp.code) return;
      const passLabel = fp.pass_label || t('passDefault', 'Lulus');
      if (fp.data_type === 'BOOLEAN_STATUS') {
        state.holdRecheckValues[fp.code] = passLabel;
        state.holdRecheckPassMap[fp.code] = true;
        state.holdRecheck[fp.code] = `${fp.name || fp.code}: ${passLabel}`;
      } else {
        const defVal = fp.min_value !== null ? Number(fp.min_value) : 0;
        const valStr = defVal.toFixed(2);
        const unit = fp.unit_label ? ` ${fp.unit_label}` : '';
        state.holdRecheckValues[fp.code] = valStr;
        state.holdRecheckPassMap[fp.code] = true;
        state.holdRecheck[fp.code] = `${fp.name || fp.code}: ${valStr}${unit} (${passLabel})`;
      }
    });
  }
  initDefaultHoldRecheckState();

  // DOM References
  const tabBtns = document.querySelectorAll('[data-ir-tab]');
  const tabPanels = document.querySelectorAll('[data-ir-panel]');

  const kpiTotalMonth = document.getElementById('kpiTotalMonth');
  const kpiPostedCount = document.getElementById('kpiPostedCount');
  const kpiHoldPendingCount = document.getElementById('kpiHoldPendingCount');
  const kpiClosedCount = document.getElementById('kpiClosedCount');
  const tabHoldBadge = document.getElementById('tabHoldBadge');
  const tabPendingProBadge = document.getElementById('tabPendingProBadge');

  // Create Form Elements
  const pendingProTableBody = document.getElementById('irPendingProTableBody');
  const btnBackToIrList = document.getElementById('btnBackToIrList');
  const proSummaryCard = document.getElementById('irProSummaryCard');
  const proSummaryNumber = document.getElementById('irProSummaryNumber');
  const proSummaryItem = document.getElementById('irProSummaryItem');
  const proSummaryBatch = document.getElementById('irProSummaryBatch');
  const proSummaryExpiry = document.getElementById('irProSummaryExpiry');
  const proSummaryExpirySource = document.getElementById('irProSummaryExpirySource');
  const proSummaryQty = document.getElementById('irProSummaryQty');
  const labelVerifyCallout = document.getElementById('irLabelVerifyCallout');
  const verifyBatchEl = document.getElementById('irVerifyBatch');
  const verifyExpiryEl = document.getElementById('irVerifyExpiry');
  const qtyAcceptedInput = document.getElementById('irQtyAccepted');
  const qtyHoldInput = document.getElementById('irQtyHold');
  const qtyRejectedInput = document.getElementById('irQtyRejected');
  const qtyBalanceBar = document.getElementById('irQtyBalanceBar');
  const qtyBalanceText = document.getElementById('irQtyBalanceText');
  const qtyFailLockAlert = document.getElementById('irQtyFailLockAlert');
  const holdNotesGroup = document.getElementById('irHoldNotesGroup');
  const holdNotesInput = document.getElementById('irHoldNotes');
  const btnResetCreate = document.getElementById('btnResetIrCreate');
  const btnSubmitCreate = document.getElementById('btnSubmitIrCreate');

  // Hold Resolution Elements
  const holdQueueContainer = document.getElementById('irHoldQueueContainer');
  const holdEmptyState = document.getElementById('irHoldEmptyState');
  const holdFormContainer = document.getElementById('irHoldFormContainer');
  const holdTargetIrBadge = document.getElementById('irHoldTargetBadge');
  const holdTargetProText = document.getElementById('irHoldTargetProText');
  const holdTargetBatchExp = document.getElementById('irHoldTargetBatchExp');
  const holdTargetReason = document.getElementById('irHoldTargetReason');
  const holdQtyInitial = document.getElementById('irHoldQtyInitial');
  const holdQtyRemaining = document.getElementById('irHoldQtyRemaining');
  const holdQtyReleaseInput = document.getElementById('irHoldQtyRelease');
  const holdQtyRejectInput = document.getElementById('irHoldQtyReject');
  const holdFailLockAlert = document.getElementById('irHoldFailLockAlert');
  const holdPreviewRemaining = document.getElementById('irHoldPreviewRemaining');
  const holdResolutionNotes = document.getElementById('irHoldResolutionNotes');
  const holdPastTimeline = document.getElementById('irHoldPastTimeline');
  const btnResetHold = document.getElementById('btnResetIrHold');
  const btnSubmitHold = document.getElementById('btnSubmitIrHold');

  // List & Filter Elements
  const filterStatus = document.getElementById('irFilterStatus');
  const filterDateFrom = document.getElementById('irFilterDateFrom');
  const filterDateTo = document.getElementById('irFilterDateTo');
  const filterSearch = document.getElementById('irFilterSearch');
  const irTableBody = document.getElementById('irTableBody');
  const irTableCount = document.getElementById('irTableCount');
  const irTablePagination = document.getElementById('irTablePagination');
  const btnExportExcel = document.getElementById('btnIrExportExcel') || document.getElementById('btnIrExportCsv');
  const btnExportPdf = document.getElementById('btnIrExportPdf');

  // Modals
  const detailModalEl = document.getElementById('irDetailModal');
  const detailModalBody = document.getElementById('irDetailModalBody');
  const detailModalTitle = document.getElementById('irDetailModalTitle');
  const detailPrintBtn = document.getElementById('irDetailPrintBtn');
  const confirmModalEl = document.getElementById('irConfirmModal');
  const confirmModalTitle = document.getElementById('irConfirmModalTitle');
  const confirmModalBody = document.getElementById('irConfirmModalBody');
  const btnConfirmProceed = document.getElementById('btnIrConfirmProceed');

  let pendingConfirmAction = null;

  function escapeHtml(val) {
    if (window.JfnERP && typeof window.JfnERP.escapeHtml === 'function') {
      return window.JfnERP.escapeHtml(String(val ?? ''));
    }
    const div = document.createElement('div');
    div.textContent = String(val ?? '');
    return div.innerHTML;
  }

  function formatNumber(num, decimals) {
    if (window.JfnERP && typeof window.JfnERP.formatNumber === 'function') {
      return window.JfnERP.formatNumber(num, decimals);
    }
    return Number(num || 0).toLocaleString('id-ID', {
      minimumFractionDigits: decimals ?? 0,
      maximumFractionDigits: decimals ?? 0,
    });
  }

  function formatDateOnly(ymd) {
    if (!ymd) return '-';
    const s = String(ymd).slice(0, 10);
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) {
      const [y, m, d] = s.split('-');
      return `${d}/${m}/${y}`;
    }
    return s;
  }

  function formatDateTime(iso) {
    if (!iso) return '-';
    if (window.JfnERP && typeof window.JfnERP.formatDateTimeWib === 'function') {
      return window.JfnERP.formatDateTimeWib(iso, false);
    }
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return String(iso);
    const parts = new Intl.DateTimeFormat('en-GB', {
      timeZone: 'Asia/Jakarta',
      day: '2-digit',
      month: '2-digit',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
      hour12: false,
    }).formatToParts(d);
    const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
    return `${map.day}/${map.month}/${map.year} ${map.hour === '24' ? '00' : map.hour}:${map.minute}`;
  }

  function showToast(message, type) {
    if (window.JfnERP && typeof window.JfnERP.toast === 'function') {
      window.JfnERP.toast(message, type || 'info');
      return;
    }
    if (window.JfnERP && typeof window.JfnERP.showToast === 'function') {
      window.JfnERP.showToast(message, type || 'info');
      return;
    }
    alert(message);
  }

  // --------------------------------------------------------------------------
  // Tab Management
  // --------------------------------------------------------------------------
  function switchTab(tabName) {
    if (!['create', 'hold', 'list'].includes(tabName)) tabName = 'list';
    if (tabName === 'create' && !getSelectedProResult()) {
      tabName = 'list';
    }
    state.activeTab = tabName;

    const activeTabBtnKey = tabName === 'create' ? 'list' : tabName;
    tabBtns.forEach((btn) => {
      const isMatch = btn.getAttribute('data-ir-tab') === activeTabBtnKey;
      btn.classList.toggle('is-active', isMatch);
      btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
    });

    tabPanels.forEach((panel) => {
      const isMatch = panel.getAttribute('data-ir-panel') === tabName;
      panel.hidden = !isMatch;
      panel.classList.toggle('d-none', !isMatch);
    });

    try {
      const url = new URL(window.location.href);
      url.searchParams.set('tab', tabName === 'create' ? 'list' : tabName);
      window.history.replaceState({}, '', url.toString());
    } catch (_) {
      // ignore history errors
    }
  }

  tabBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      switchTab(btn.getAttribute('data-ir-tab'));
    });
  });

  // --------------------------------------------------------------------------
  // KPI & Badges
  // --------------------------------------------------------------------------
  function renderKpis() {
    if (kpiTotalMonth) kpiTotalMonth.textContent = formatNumber(state.kpis.total_month || 0, 0);
    if (kpiPostedCount) kpiPostedCount.textContent = formatNumber(state.kpis.posted_count || 0, 0);
    if (kpiHoldPendingCount) kpiHoldPendingCount.textContent = formatNumber(state.kpis.hold_pending_count || 0, 0);
    if (kpiClosedCount) kpiClosedCount.textContent = formatNumber(state.kpis.closed_count || 0, 0);

    if (tabHoldBadge) {
      const holdCount = state.holdPendingIrs.length;
      tabHoldBadge.textContent = String(holdCount);
      tabHoldBadge.hidden = holdCount === 0;
    }

    if (tabPendingProBadge) {
      const pendingCount = state.pendingProResults.length;
      tabPendingProBadge.textContent = String(pendingCount);
      tabPendingProBadge.hidden = pendingCount === 0;
    }
  }

  // --------------------------------------------------------------------------
  // Tab 1: Antrean PRO Result (di Daftar & Status IR) & Input IR Baru
  // --------------------------------------------------------------------------
  function renderPendingProTable() {
    if (!pendingProTableBody) return;

    if (state.pendingProResults.length === 0) {
      pendingProTableBody.innerHTML = `
        <tr>
          <td colspan="7" class="text-center py-3 text-muted">
            ${escapeHtml(t('pendingProEmpty', 'Tidak ada Hasil PRO berstatus Pending QC saat ini.'))}
          </td>
        </tr>
      `;
      return;
    }

    pendingProTableBody.innerHTML = state.pendingProResults
      .map((pr) => {
        const woQcBadge = pr.wo_qc_number
          ? `<div class="fw-semibold text-dark font-monospace">${escapeHtml(pr.wo_qc_number)}</div>
             <div class="text-muted small">${escapeHtml(pr.wo_qc_inspection_number || '-')} · ${escapeHtml(pr.wo_qc_result_status || 'LULUS')}</div>`
          : '<span class="text-muted small">-</span>';

        const batchHtml = pr.batch_number
          ? `<span class="jfn-doc-pill jfn-doc-batch">${escapeHtml(pr.batch_number)}</span>`
          : '<span class="text-muted small">-</span>';
        const expHtml = pr.expired_date
          ? `<div class="mt-1"><span class="jfn-chip jfn-chip-blue jfn-mono"><i class="bi bi-lock-fill me-1"></i>${escapeHtml(formatDateOnly(pr.expired_date))}</span></div>`
          : '';

        return `
          <tr class="ir-pending-pro-row" data-select-pro-id="${pr.id}" style="cursor:pointer;">
            <td><span class="jfn-doc-pill">${escapeHtml(pr.pro_number)}</span></td>
            <td>${woQcBadge}</td>
            <td>
              <div class="fw-semibold text-dark">${escapeHtml(pr.item_name)}</div>
              <div class="text-muted small">${escapeHtml(pr.item_code || '-')}</div>
            </td>
            <td class="jfn-nowrap">${batchHtml}${expHtml}</td>
            <td class="text-end fw-bold">${formatNumber(pr.qty_produced, 0)} ${escapeHtml(t('unitPack', 'pack'))}</td>
            <td><span class="jfn-chip-warning">${escapeHtml(pr.status || 'Pending QC')}</span></td>
            <td class="text-end">
              <button type="button" class="btn-jfn-primary btn-sm" data-start-ir="${pr.id}">${escapeHtml(t('btnInputIr', 'Input IR'))}</button>
            </td>
          </tr>
        `;
      })
      .join('');

    pendingProTableBody.querySelectorAll('[data-select-pro-id]').forEach((row) => {
      row.addEventListener('click', (e) => {
        if (e.target.closest('button')) return;
        selectProForCreate(Number(row.getAttribute('data-select-pro-id')));
      });
    });

    pendingProTableBody.querySelectorAll('[data-start-ir]').forEach((btn) => {
      btn.addEventListener('click', () => {
        selectProForCreate(Number(btn.getAttribute('data-start-ir')));
      });
    });
  }

  function selectProForCreate(proResultId) {
    state.selectedProId = Number(proResultId);
    onProResultChanged();
    switchTab('create');
  }

  function getSelectedProResult() {
    if (!state.selectedProId) return null;
    return state.pendingProResults.find((p) => Number(p.id) === Number(state.selectedProId)) || null;
  }

  function onProResultChanged() {
    const pro = getSelectedProResult();
    if (!pro) {
      if (proSummaryCard) proSummaryCard.hidden = true;
      if (labelVerifyCallout) labelVerifyCallout.hidden = true;
      if (qtyAcceptedInput) qtyAcceptedInput.value = '0';
      if (qtyHoldInput) qtyHoldInput.value = '0';
      if (qtyRejectedInput) qtyRejectedInput.value = '0';
      evaluateCreateFormState();
      return;
    }

    if (proSummaryCard) proSummaryCard.hidden = false;
    if (proSummaryNumber) proSummaryNumber.textContent = pro.pro_number;
    if (proSummaryItem) proSummaryItem.textContent = `${pro.item_code ? pro.item_code + ' · ' : ''}${pro.item_name}`;
    const batchText = pro.batch_number || '-';
    const expFormatted = formatDateOnly(pro.expired_date);
    const shelfMonths = pro.shelf_life_months_snapshot || 6;
    if (proSummaryBatch) proSummaryBatch.textContent = batchText;
    if (proSummaryExpiry) {
      proSummaryExpiry.innerHTML = `<i class="bi bi-lock-fill me-1"></i>${escapeHtml(expFormatted)}`;
    }
    if (proSummaryExpirySource) {
      proSummaryExpirySource.textContent = `${t('expiryLockedBadge', 'Terkunci dari Produksi')} · ${t('expirySourceMeta', 'WO L3 + {months} bulan', { months: shelfMonths })}`;
    }
    if (labelVerifyCallout) labelVerifyCallout.hidden = false;
    if (verifyBatchEl) verifyBatchEl.textContent = `${t('lblProdBatch', 'Batch Produksi')}: ${batchText}`;
    if (verifyExpiryEl) verifyExpiryEl.textContent = `${t('lblOfficialExpiry', 'Tanggal Kedaluwarsa Resmi')}: ${expFormatted}`;
    if (proSummaryQty) proSummaryQty.textContent = `${formatNumber(pro.qty_produced, 0)} ${t('unitPack', 'pack')}`;

    const qty = Number(pro.qty_produced || 0);
    if (isAllCreateParamsPass()) {
      if (qtyAcceptedInput) qtyAcceptedInput.value = String(qty);
      if (qtyHoldInput) qtyHoldInput.value = '0';
      if (qtyRejectedInput) qtyRejectedInput.value = '0';
    } else {
      if (qtyAcceptedInput) qtyAcceptedInput.value = '0';
      if (qtyHoldInput) qtyHoldInput.value = String(qty);
      if (qtyRejectedInput) qtyRejectedInput.value = '0';
    }

    evaluateCreateFormState();
  }

  function isAllCreateParamsPass() {
    const vals = Object.values(state.finalIrPassMap);
    if (vals.length === 0) return true;
    return vals.every((v) => v === true);
  }

  function evaluateNumericParam(inp) {
    const code = inp.getAttribute('data-ir-final-num');
    const dtype = inp.getAttribute('data-dtype');
    const minStr = inp.getAttribute('data-min');
    const maxStr = inp.getAttribute('data-max');
    const passLabel = inp.getAttribute('data-pass-label') || t('stdPass', 'Memenuhi Standar');
    const failLabel = inp.getAttribute('data-fail-label') || t('stdFail', 'Di Bawah Standar');
    const val = Number(inp.value);

    let passed = !Number.isNaN(val) && val > 0;
    if (passed && dtype === 'NUMERIC_MIN' && minStr !== '') {
      passed = val >= Number(minStr);
    } else if (passed && dtype === 'NUMERIC_MAX' && maxStr !== '') {
      passed = val <= Number(maxStr);
    } else if (passed && dtype === 'NUMERIC_RANGE') {
      if (minStr !== '' && val < Number(minStr)) passed = false;
      if (maxStr !== '' && val > Number(maxStr)) passed = false;
    }

    state.finalIrValues[code] = inp.value;
    state.finalIrPassMap[code] = passed;

    const badge = document.querySelector(`[data-ir-num-badge="${code}"]`);
    if (badge) {
      badge.textContent = passed ? passLabel : failLabel;
      badge.className = passed ? 'jfn-chip-success' : 'jfn-chip-danger';
    }
    evaluateCreateFormState();
  }

  document.querySelectorAll('[data-ir-final-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const code = btn.getAttribute('data-ir-final-toggle');
      const val = btn.getAttribute('data-value');
      const isPass = btn.getAttribute('data-is-pass') === '1';
      state.finalIrValues[code] = val;
      state.finalIrPassMap[code] = isPass;

      document.querySelectorAll(`[data-ir-final-toggle="${code}"]`).forEach((sibling) => {
        sibling.classList.remove('is-pass', 'is-fail');
      });
      btn.classList.add(isPass ? 'is-pass' : 'is-fail');
      evaluateCreateFormState();
    });
  });

  document.querySelectorAll('[data-ir-final-num]').forEach((inp) => {
    inp.addEventListener('input', () => evaluateNumericParam(inp));
  });

  function evaluateCreateFormState() {
    const allPass = isAllCreateParamsPass();
    if (qtyFailLockAlert) qtyFailLockAlert.hidden = allPass;
    if (qtyAcceptedInput) {
      qtyAcceptedInput.readOnly = !allPass;
      if (!allPass && Number(qtyAcceptedInput.value || 0) > 0) {
        qtyAcceptedInput.value = '0';
      }
    }

    const acc = Math.max(0, Number(qtyAcceptedInput ? qtyAcceptedInput.value : 0));
    const hold = Math.max(0, Number(qtyHoldInput ? qtyHoldInput.value : 0));
    const rej = Math.max(0, Number(qtyRejectedInput ? qtyRejectedInput.value : 0));
    const totalAlloc = acc + hold + rej;

    if (holdNotesGroup) {
      holdNotesGroup.hidden = hold <= 0;
    }

    const pro = getSelectedProResult();
    const targetQty = pro ? Number(pro.qty_produced || 0) : 0;
    const isBalanced = pro !== null && Math.abs(totalAlloc - targetQty) < 0.0001;

    if (qtyBalanceBar && qtyBalanceText) {
      qtyBalanceBar.classList.toggle('is-balanced', isBalanced);
      qtyBalanceBar.classList.toggle('is-mismatch', !isBalanced);
      if (!pro) {
        qtyBalanceText.textContent = t('balanceSelectFirst', 'Pilih Hasil PRO terlebih dahulu.');
      } else if (isBalanced) {
        qtyBalanceText.textContent = t('balanceOk', 'Seimbang: {alloc} / {target} pack teralokasi.', {
          alloc: formatNumber(totalAlloc, 0),
          target: formatNumber(targetQty, 0),
        });
      } else {
        const diff = targetQty - totalAlloc;
        qtyBalanceText.textContent = t('balanceDiff', 'Total alokasi {alloc} pack (Target PRO: {target} pack · Selisih: {diff} pack).', {
          alloc: formatNumber(totalAlloc, 0),
          target: formatNumber(targetQty, 0),
          diff: formatNumber(diff, 0),
        });
      }
    }

    if (btnSubmitCreate) {
      btnSubmitCreate.disabled = !state.canManageIr || !pro || !isBalanced;
    }
  }

  if (btnBackToIrList) btnBackToIrList.addEventListener('click', () => {
    state.selectedProId = 0;
    switchTab('list');
  });
  if (qtyAcceptedInput) qtyAcceptedInput.addEventListener('input', evaluateCreateFormState);
  if (qtyHoldInput) qtyHoldInput.addEventListener('input', evaluateCreateFormState);
  if (qtyRejectedInput) qtyRejectedInput.addEventListener('input', evaluateCreateFormState);

  if (btnResetCreate) {
    btnResetCreate.addEventListener('click', () => {
      initDefaultFinalIrState();
      document.querySelectorAll('[data-ir-final-toggle]').forEach((btn) => {
        const isPass = btn.getAttribute('data-is-pass') === '1';
        btn.classList.toggle('is-pass', isPass);
        btn.classList.remove('is-fail');
      });
      document.querySelectorAll('[data-ir-final-num]').forEach((inp) => {
        const minStr = inp.getAttribute('data-min');
        inp.value = minStr !== '' ? Number(minStr).toFixed(2) : '0.00';
        evaluateNumericParam(inp);
      });
      document.querySelectorAll('[data-ir-param-note]').forEach((inp) => { inp.value = ''; });
      if (holdNotesInput) holdNotesInput.value = '';
      onProResultChanged();
    });
  }

  if (btnSubmitCreate) {
    btnSubmitCreate.addEventListener('click', () => {
      const pro = getSelectedProResult();
      if (!pro) return;

      const acc = Number(qtyAcceptedInput.value || 0);
      const hold = Number(qtyHoldInput.value || 0);
      const rej = Number(qtyRejectedInput.value || 0);

      if (hold > 0 && (!holdNotesInput || !holdNotesInput.value.trim())) {
        showToast(t('toastHoldNoteReq', 'Catatan alasan Hold wajib diisi apabila Qty Hold > 0.'), 'warning');
        if (holdNotesInput) holdNotesInput.focus();
        return;
      }

      const statusLabel = hold > 0 ? 'Hold Pending' : 'Posted';
      const unitTxt = t('unitPack', 'pack');
      openConfirmModal(
        t('confirmCreateTitle', 'Konfirmasi Posting Laporan Inspeksi (IR)'),
        `<p class="mb-2">${escapeHtml(t('confirmCreateIntro', 'Anda akan memposting Laporan Inspeksi untuk {pro} ({item}):', { pro: pro.pro_number, item: pro.item_name }))}</p>
         <ul class="mb-2 ps-3">
           <li>${escapeHtml(t('confirmQtyAccepted', 'Qty Accepted:'))} <strong>${formatNumber(acc, 0)} ${escapeHtml(unitTxt)}</strong></li>
           <li>${escapeHtml(t('confirmQtyHold', 'Qty Hold:'))} <strong>${formatNumber(hold, 0)} ${escapeHtml(unitTxt)}</strong></li>
           <li>${escapeHtml(t('confirmQtyRejected', 'Qty Rejected:'))} <strong>${formatNumber(rej, 0)} ${escapeHtml(unitTxt)}</strong></li>
           <li>${escapeHtml(t('confirmInitStatus', 'Status Awal IR:'))} <strong>${statusLabel}</strong></li>
         </ul>
         <p class="mb-0 text-muted small">${escapeHtml(t('confirmProNote', 'Status PRO Result akan otomatis berubah menjadi Inspected.'))}</p>`,
        submitCreateIr
      );
    });
  }

  async function submitCreateIr() {
    const pro = getSelectedProResult();
    if (!pro) return;

    const paramNotes = {};
    document.querySelectorAll('[data-ir-param-note]').forEach((inp) => {
      paramNotes[inp.getAttribute('data-ir-param-note')] = inp.value.trim();
    });

    const payload = {
      pro_result_id: Number(pro.id),
      final_ir_values: state.finalIrValues,
      parameter_notes: paramNotes,
      qty_accepted: Number(qtyAcceptedInput.value || 0),
      qty_hold: Number(qtyHoldInput.value || 0),
      qty_rejected: Number(qtyRejectedInput.value || 0),
      hold_notes: holdNotesInput ? holdNotesInput.value.trim() : '',
    };

    if (window.JfnERP && typeof window.JfnERP.setButtonLoading === 'function') {
      window.JfnERP.setButtonLoading(btnConfirmProceed, true, t('saving', 'Menyimpan...'));
    }

    try {
      const res = await window.JfnERP.apiFetch(state.urls.store, {
        method: 'POST',
        body: JSON.stringify(payload),
      });

      state.kpis = res.kpis || state.kpis;
      state.irList = Array.isArray(res.irList) ? res.irList : state.irList;
      state.holdPendingIrs = Array.isArray(res.holdPendingIrs) ? res.holdPendingIrs : state.holdPendingIrs;
      state.pendingProResults = Array.isArray(res.pendingProResults) ? res.pendingProResults : state.pendingProResults;

      state.selectedProId = 0;
      hideConfirmModal();
      showToast(res.message || t('toastCreated', 'Laporan Inspeksi berhasil diposting.'), 'success');

      renderKpis();
      renderPendingProTable();
      onProResultChanged();
      renderHoldQueue();
      renderIrTable();
      switchTab('list');
    } catch (err) {
      showToast(err.message || t('toastCreateFail', 'Gagal memposting Laporan Inspeksi.'), 'danger');
    } finally {
      if (window.JfnERP && typeof window.JfnERP.setButtonLoading === 'function') {
        window.JfnERP.setButtonLoading(btnConfirmProceed, false);
      }
    }
  }

  // --------------------------------------------------------------------------
  // Tab 2: Penyelesaian Hold
  // --------------------------------------------------------------------------
  function getSelectedHoldIr() {
    return state.holdPendingIrs.find((ir) => Number(ir.id) === Number(state.selectedHoldIrId)) || null;
  }

  function renderHoldQueue() {
    if (!holdQueueContainer) return;

    if (state.holdPendingIrs.length === 0) {
      holdQueueContainer.innerHTML = '';
      if (holdEmptyState) holdEmptyState.hidden = false;
      if (holdFormContainer) holdFormContainer.hidden = true;
      return;
    }

    if (holdEmptyState) holdEmptyState.hidden = true;
    if (holdFormContainer) holdFormContainer.hidden = false;

    if (!getSelectedHoldIr()) {
      state.selectedHoldIrId = Number(state.holdPendingIrs[0].id);
    }

    holdQueueContainer.innerHTML = state.holdPendingIrs
      .map((ir) => {
        const isSel = Number(ir.id) === Number(state.selectedHoldIrId);
        return `
          <button type="button" class="ir-hold-queue-item ${isSel ? 'is-selected' : ''}" data-select-hold-ir="${ir.id}">
            <div class="d-flex justify-content-between align-items-center gap-2">
              <span class="jfn-doc-pill jfn-doc-ir">${escapeHtml(ir.ir_number)}</span>
              <span class="jfn-chip-warning">${escapeHtml(t('holdRemainingChip', '{qty} pack sisa', { qty: formatNumber(ir.qty_hold_remaining, 0) }))}</span>
            </div>
            <div class="fw-semibold small text-dark">${escapeHtml(ir.pro_number)} · ${escapeHtml(ir.item_name)}</div>
            <div class="text-muted" style="font-size:11.5px;">${escapeHtml(ir.hold_notes || t('holdWaitingNote', 'Menunggu verifikasi ulang QC'))}</div>
          </button>
        `;
      })
      .join('');

    holdQueueContainer.querySelectorAll('[data-select-hold-ir]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.selectedHoldIrId = Number(btn.getAttribute('data-select-hold-ir'));
        renderHoldQueue();
        populateHoldForm();
      });
    });

    populateHoldForm();
  }

  function populateHoldForm() {
    const ir = getSelectedHoldIr();
    if (!ir) return;

    if (holdTargetIrBadge) holdTargetIrBadge.textContent = ir.ir_number;
    if (holdTargetProText) holdTargetProText.textContent = `${ir.pro_number} · ${ir.item_name}`;
    if (holdTargetBatchExp) {
      const bHtml = ir.batch_number ? `<span class="jfn-doc-pill jfn-doc-batch">${escapeHtml(ir.batch_number)}</span>` : '';
      const eHtml = ir.expired_date ? `<span class="jfn-chip jfn-chip-blue jfn-mono"><i class="bi bi-lock-fill me-1"></i>${escapeHtml(t('lblOfficialExpiry', 'Kedaluwarsa'))}: ${escapeHtml(formatDateOnly(ir.expired_date))}</span>` : '';
      holdTargetBatchExp.innerHTML = `${bHtml}${eHtml}`;
    }
    if (holdTargetReason) holdTargetReason.textContent = ir.hold_notes || '-';
    if (holdQtyInitial) holdQtyInitial.textContent = `${formatNumber(ir.qty_hold, 0)} ${t('unitPack', 'pack')}`;
    if (holdQtyRemaining) holdQtyRemaining.textContent = `${formatNumber(ir.qty_hold_remaining, 0)} ${t('unitPack', 'pack')}`;

    if (holdQtyReleaseInput) {
      holdQtyReleaseInput.max = String(ir.qty_hold_remaining);
      holdQtyReleaseInput.value = String(ir.qty_hold_remaining);
    }
    if (holdQtyRejectInput) {
      holdQtyRejectInput.max = String(ir.qty_hold_remaining);
      holdQtyRejectInput.value = '0';
    }
    if (holdResolutionNotes) holdResolutionNotes.value = '';

    initDefaultHoldRecheckState();
    document.querySelectorAll('[data-hold-recheck]').forEach((btn) => {
      const isPass = btn.getAttribute('data-is-pass') === '1';
      btn.classList.toggle('is-pass', isPass);
      btn.classList.remove('is-fail');
    });
    document.querySelectorAll('[data-hold-final-num]').forEach((inp) => {
      const minStr = inp.getAttribute('data-min');
      inp.value = minStr !== '' ? Number(minStr).toFixed(2) : '0.00';
      evaluateHoldNumericParam(inp, false);
    });

    if (holdPastTimeline) {
      const resolutions = Array.isArray(ir.resolutions) ? ir.resolutions : [];
      if (resolutions.length === 0) {
        holdPastTimeline.innerHTML = `<div class="text-muted small">${escapeHtml(t('holdTimelineEmpty', 'Belum ada riwayat penyelesaian parsial sebelumnya.'))}</div>`;
      } else {
        holdPastTimeline.innerHTML = resolutions
          .map((r) => {
            const chip = r.resolution_type === 'RELEASE_ACCEPTED'
              ? `<span class="jfn-chip-success">${escapeHtml(t('resRelease', 'Release Accepted'))}</span>`
              : `<span class="jfn-chip-danger">${escapeHtml(t('resReject', 'Confirm Rejected'))}</span>`;
            return `
              <div class="ir-timeline-item">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  ${chip}
                  <span class="text-muted" style="font-size:11px;">${escapeHtml(formatDateTime(r.resolved_at))} · ${escapeHtml(r.resolved_by_name)}</span>
                </div>
                <div class="fw-semibold">${formatNumber(r.qty_resolved, 0)} ${escapeHtml(t('unitPack', 'pack'))}</div>
                <div class="text-muted">${escapeHtml(r.notes)}</div>
              </div>
            `;
          })
          .join('');
      }
    }

    evaluateHoldFormState();
  }

  function isAllHoldParamsPass() {
    const vals = Object.values(state.holdRecheckPassMap);
    if (vals.length === 0) return true;
    return vals.every((v) => v === true);
  }

  function evaluateHoldNumericParam(inp, triggerEval = true) {
    const code = inp.getAttribute('data-hold-final-num');
    const label = inp.getAttribute('data-label') || code;
    const dtype = inp.getAttribute('data-dtype');
    const minStr = inp.getAttribute('data-min');
    const maxStr = inp.getAttribute('data-max');
    const unit = inp.getAttribute('data-unit') || '';
    const passLabel = inp.getAttribute('data-pass-label') || t('stdPass', 'Memenuhi Standar');
    const failLabel = inp.getAttribute('data-fail-label') || t('stdFail', 'Di Bawah Standar');
    const val = Number(inp.value);

    let passed = !Number.isNaN(val) && val > 0;
    if (passed && dtype === 'NUMERIC_MIN' && minStr !== '') {
      passed = val >= Number(minStr);
    } else if (passed && dtype === 'NUMERIC_MAX' && maxStr !== '') {
      passed = val <= Number(maxStr);
    } else if (passed && dtype === 'NUMERIC_RANGE') {
      if (minStr !== '' && val < Number(minStr)) passed = false;
      if (maxStr !== '' && val > Number(maxStr)) passed = false;
    }

    state.holdRecheckValues[code] = inp.value;
    state.holdRecheckPassMap[code] = passed;
    state.holdRecheck[code] = `${label}: ${inp.value}${unit ? ' ' + unit : ''} (${passed ? passLabel : failLabel})`;

    const badge = document.querySelector(`[data-hold-num-badge="${code}"]`);
    if (badge) {
      badge.textContent = passed ? passLabel : failLabel;
      badge.className = passed ? 'jfn-chip-success' : 'jfn-chip-danger';
    }
    if (triggerEval) evaluateHoldFormState();
  }

  function evaluateHoldFormState() {
    const ir = getSelectedHoldIr();
    if (!ir) return;

    const allPass = isAllHoldParamsPass();
    if (holdFailLockAlert) holdFailLockAlert.hidden = allPass;
    if (holdQtyReleaseInput) {
      holdQtyReleaseInput.readOnly = !allPass;
      if (!allPass && Number(holdQtyReleaseInput.value || 0) > 0) {
        holdQtyReleaseInput.value = '0';
      }
    }

    const remaining = Number(ir.qty_hold_remaining || 0);
    const rel = Math.max(0, Number(holdQtyReleaseInput ? holdQtyReleaseInput.value : 0));
    const rej = Math.max(0, Number(holdQtyRejectInput ? holdQtyRejectInput.value : 0));
    const total = rel + rej;
    const afterRemaining = remaining - total;

    if (holdPreviewRemaining) {
      if (afterRemaining < -0.0001) {
        holdPreviewRemaining.textContent = t('holdExceed', 'Melebihi sisa Hold ({total} > {remaining} pack)', {
          total: formatNumber(total, 0),
          remaining: formatNumber(remaining, 0),
        });
        holdPreviewRemaining.className = 'text-danger fw-semibold small';
      } else if (Math.abs(afterRemaining) < 0.0001) {
        holdPreviewRemaining.textContent = t('holdWillClose', 'Sisa Hold menjadi 0 pack — Status IR akan otomatis menjadi Closed.');
        holdPreviewRemaining.className = 'text-success fw-semibold small';
      } else {
        holdPreviewRemaining.textContent = t('holdWillStay', 'Sisa Hold setelah disimpan: {remaining} pack (Status tetap Hold Pending).', {
          remaining: formatNumber(afterRemaining, 0),
        });
        holdPreviewRemaining.className = 'text-warning fw-semibold small';
      }
    }

    if (btnSubmitHold) {
      btnSubmitHold.disabled = !state.canManageIr || total <= 0 || afterRemaining < -0.0001;
    }
  }

  document.querySelectorAll('[data-hold-recheck]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const code = btn.getAttribute('data-hold-recheck');
      const val = btn.getAttribute('data-value');
      const isPass = btn.getAttribute('data-is-pass') === '1';
      state.holdRecheckValues[code] = val;
      state.holdRecheckPassMap[code] = isPass;
      state.holdRecheck[code] = `${btn.getAttribute('data-label')}: ${val}`;

      document.querySelectorAll(`[data-hold-recheck="${code}"]`).forEach((sibling) => {
        sibling.classList.remove('is-pass', 'is-fail');
      });
      btn.classList.add(isPass ? 'is-pass' : 'is-fail');
      evaluateHoldFormState();
    });
  });

  document.querySelectorAll('[data-hold-final-num]').forEach((inp) => {
    inp.addEventListener('input', () => evaluateHoldNumericParam(inp, true));
  });

  if (holdQtyReleaseInput) holdQtyReleaseInput.addEventListener('input', evaluateHoldFormState);
  if (holdQtyRejectInput) holdQtyRejectInput.addEventListener('input', evaluateHoldFormState);
  if (btnResetHold) btnResetHold.addEventListener('click', populateHoldForm);

  if (btnSubmitHold) {
    btnSubmitHold.addEventListener('click', () => {
      const ir = getSelectedHoldIr();
      if (!ir) return;

      const rel = Number(holdQtyReleaseInput.value || 0);
      const rej = Number(holdQtyRejectInput.value || 0);
      const notes = holdResolutionNotes ? holdResolutionNotes.value.trim() : '';

      if (!notes) {
        showToast(t('toastHoldResNoteReq', 'Catatan hasil verifikasi ulang Hold wajib diisi.'), 'warning');
        if (holdResolutionNotes) holdResolutionNotes.focus();
        return;
      }

      const afterRem = Number(ir.qty_hold_remaining) - (rel + rej);
      const nextStatus = Math.abs(afterRem) < 0.0001 ? 'Closed' : 'Hold Pending';
      const unitTxt = t('unitPack', 'pack');

      openConfirmModal(
        t('confirmHoldTitle', 'Konfirmasi Penyelesaian Hold IR'),
        `<p class="mb-2">${escapeHtml(t('confirmHoldIntro', 'Anda akan menyimpan keputusan penyelesaian Hold untuk {ir}:', { ir: ir.ir_number }))}</p>
         <ul class="mb-2 ps-3">
           <li>${escapeHtml(t('resRelease', 'Release Accepted'))}: <strong>${formatNumber(rel, 0)} ${escapeHtml(unitTxt)}</strong></li>
           <li>${escapeHtml(t('resReject', 'Confirm Rejected'))}: <strong>${formatNumber(rej, 0)} ${escapeHtml(unitTxt)}</strong></li>
           <li>${escapeHtml(t('confirmAfterRem', 'Sisa Hold Setelah Simpan:'))} <strong>${formatNumber(Math.max(0, afterRem), 0)} ${escapeHtml(unitTxt)}</strong></li>
           <li>${escapeHtml(t('confirmNextStatus', 'Status IR Berikutnya:'))} <strong>${nextStatus}</strong></li>
         </ul>`,
        submitResolveHold
      );
    });
  }

  async function submitResolveHold() {
    const ir = getSelectedHoldIr();
    if (!ir) return;

    const recheckSummary = Object.values(state.holdRecheck).join(' · ');
    const payload = {
      qty_release: Number(holdQtyReleaseInput.value || 0),
      qty_reject: Number(holdQtyRejectInput.value || 0),
      notes: holdResolutionNotes ? holdResolutionNotes.value.trim() : '',
      recheck_summary: recheckSummary,
      final_ir_values: state.holdRecheckValues,
    };

    const url = (state.urls.resolveHoldBase || '').replace('__ID__', String(ir.id));

    if (window.JfnERP && typeof window.JfnERP.setButtonLoading === 'function') {
      window.JfnERP.setButtonLoading(btnConfirmProceed, true, t('saving', 'Menyimpan...'));
    }

    try {
      const res = await window.JfnERP.apiFetch(url, {
        method: 'POST',
        body: JSON.stringify(payload),
      });

      state.kpis = res.kpis || state.kpis;
      state.irList = Array.isArray(res.irList) ? res.irList : state.irList;
      state.holdPendingIrs = Array.isArray(res.holdPendingIrs) ? res.holdPendingIrs : state.holdPendingIrs;

      hideConfirmModal();
      showToast(res.message || t('toastHoldSaved', 'Penyelesaian Hold berhasil disimpan.'), 'success');

      renderKpis();
      renderHoldQueue();
      renderIrTable();
    } catch (err) {
      showToast(err.message || t('toastHoldFail', 'Gagal menyimpan penyelesaian Hold.'), 'danger');
    } finally {
      if (window.JfnERP && typeof window.JfnERP.setButtonLoading === 'function') {
        window.JfnERP.setButtonLoading(btnConfirmProceed, false);
      }
    }
  }

  // --------------------------------------------------------------------------
  // Tab 3: Daftar & Status IR
  // --------------------------------------------------------------------------
  function getFilteredIrs() {
    const st = filterStatus ? filterStatus.value : '';
    const df = filterDateFrom ? filterDateFrom.value : '';
    const dt = filterDateTo ? filterDateTo.value : '';
    const q = (filterSearch ? filterSearch.value : '').trim().toLowerCase();

    return state.irList.filter((item) => {
      if (st && item.status !== st) return false;
      const datePart = String(item.inspected_at || '').slice(0, 10);
      if (df && datePart && datePart < df) return false;
      if (dt && datePart && datePart > dt) return false;
      if (q) {
        const hay = [
          item.ir_number,
          item.pro_number,
          item.batch_number || '',
          item.expired_date || '',
          item.item_code,
          item.item_name,
          item.inspector_name,
          item.status,
          item.hold_notes || '',
        ]
          .join(' ')
          .toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }

  function updateExportLinks() {
    const params = new URLSearchParams();
    if (filterStatus && filterStatus.value) params.set('status', filterStatus.value);
    if (filterDateFrom && filterDateFrom.value) params.set('date_from', filterDateFrom.value);
    if (filterDateTo && filterDateTo.value) params.set('date_to', filterDateTo.value);
    if (filterSearch && filterSearch.value.trim()) params.set('search', filterSearch.value.trim());

    const qs = params.toString();
    const exportExcelUrl = state.urls.exportExcel || state.urls.exportCsv;
    if (btnExportExcel && exportExcelUrl) {
      btnExportExcel.href = exportExcelUrl + (qs ? '?' + qs : '');
    }
    if (btnExportPdf && state.urls.exportPdf) {
      btnExportPdf.href = state.urls.exportPdf + (qs ? '?' + qs : '');
    }
  }

  function statusChipHtml(status) {
    if (status === 'Posted') return `<span class="jfn-chip-success">${escapeHtml(t('statusPosted', 'Terposting'))}</span>`;
    if (status === 'Hold Pending') return `<span class="jfn-chip-warning">${escapeHtml(t('statusHoldPending', 'Hold Menunggu'))}</span>`;
    return `<span class="jfn-chip-info">${escapeHtml(t('statusClosed', 'Selesai'))}</span>`;
  }

  function renderIrTable() {
    if (!irTableBody) return;
    updateExportLinks();

    const rows = getFilteredIrs();
    if (irTableCount) {
      irTableCount.textContent = t('listCount', 'Menampilkan {shown} dari {total} Laporan Inspeksi', {
        shown: rows.length,
        total: state.irList.length,
      });
    }

    const pg = window.JfnERP && typeof window.JfnERP.renderPagination === 'function'
      ? window.JfnERP.renderPagination(irTablePagination, {
          page: state.irPage,
          perPage: state.perPage,
          total: rows.length,
          itemLabel: t('itemLabel', 'Laporan Inspeksi'),
          onPageChange: (next) => {
            state.irPage = next;
            renderIrTable();
          },
        })
      : { page: 1, startIndex: 0, endIndex: rows.length };
    state.irPage = pg.page;

    if (rows.length === 0) {
      irTableBody.innerHTML = `
        <tr>
          <td colspan="8" class="text-center py-4 text-muted">
            ${escapeHtml(t('listEmpty', 'Tidak ada Laporan Inspeksi yang sesuai filter.'))}
          </td>
        </tr>
      `;
      return;
    }

    irTableBody.innerHTML = rows.slice(pg.startIndex, pg.endIndex)
      .map((ir) => {
        const holdBtn = ir.status === 'Hold Pending' && Number(ir.qty_hold_remaining) > 0
          ? `<button type="button" class="btn-jfn-primary btn-sm" data-goto-hold="${ir.id}">${escapeHtml(t('btnHold', 'Hold'))}</button>`
          : '';

        return `
          <tr>
            <td class="jfn-nowrap">
              <span class="jfn-doc-pill jfn-doc-ir">${escapeHtml(ir.ir_number)}</span>
            </td>
            <td class="jfn-nowrap jfn-mono fw-semibold">${escapeHtml(ir.pro_number)}</td>
            <td class="fw-medium text-dark text-truncate" style="max-width:220px;" title="${escapeHtml(ir.item_name)}">${escapeHtml(ir.item_name)}</td>
            <td class="text-end jfn-nowrap jfn-mono fw-semibold">${formatNumber(ir.qty_inspected, 0)}</td>
            <td class="jfn-nowrap fw-medium">${escapeHtml(ir.inspector_name)}</td>
            <td class="jfn-nowrap jfn-caption jfn-mono">${escapeHtml(formatDateTime(ir.inspected_at))}</td>
            <td class="jfn-nowrap">${statusChipHtml(ir.status)}</td>
            <td class="text-end jfn-nowrap">
              <div class="d-inline-flex gap-1 align-items-center">
                ${holdBtn}
                <button type="button" class="btn-jfn-secondary btn-sm" data-view-ir="${ir.id}">${escapeHtml(t('btnDetail', 'Detail'))}</button>
              </div>
            </td>
          </tr>
        `;
      })
      .join('');

    irTableBody.querySelectorAll('[data-view-ir]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = Number(btn.getAttribute('data-view-ir'));
        openDetailModal(id);
      });
    });

    irTableBody.querySelectorAll('[data-goto-hold]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.selectedHoldIrId = Number(btn.getAttribute('data-goto-hold'));
        renderHoldQueue();
        switchTab('hold');
      });
    });
  }

  if (filterStatus) filterStatus.addEventListener('change', () => { state.irPage = 1; renderIrTable(); });
  if (filterDateFrom) filterDateFrom.addEventListener('change', () => { state.irPage = 1; renderIrTable(); });
  if (filterDateTo) filterDateTo.addEventListener('change', () => { state.irPage = 1; renderIrTable(); });
  if (filterSearch) filterSearch.addEventListener('input', () => { state.irPage = 1; renderIrTable(); });

  // --------------------------------------------------------------------------
  // Modals (Detail & Konfirmasi)
  // --------------------------------------------------------------------------
  function openDetailModal(irId) {
    const ir = state.irList.find((r) => Number(r.id) === irId);
    if (!ir || !detailModalBody || !detailModalEl) return;

    if (detailModalTitle) {
      detailModalTitle.textContent = t('detailTitle', 'Detail Laporan Inspeksi · {ir}', { ir: ir.ir_number });
    }
    if (detailPrintBtn && state.urls.printBase) {
      detailPrintBtn.href = state.urls.printBase.replace('__ID__', String(irId));
    }

    const paramsHtml = (ir.parameters || []).length > 0
      ? ir.parameters.map((p) => `
          <tr>
            <td><code>${escapeHtml(p.param_code)}</code> ${escapeHtml(p.param_name)}</td>
            <td><strong>${escapeHtml(p.recorded_value_text || p.recorded_value_num || '-')}</strong></td>
            <td>${p.is_passed ? `<span class="jfn-chip-success">${escapeHtml(t('detailPass', 'Memenuhi'))}</span>` : `<span class="jfn-chip-danger">${escapeHtml(t('detailFail', 'Gagal'))}</span>`}</td>
            <td class="text-muted">${escapeHtml(p.notes || '-')}</td>
          </tr>
        `).join('')
      : `<tr><td colspan="4" class="text-muted text-center">${escapeHtml(t('detailParamsEmpty', 'Detail parameter tidak tersedia.'))}</td></tr>`;

    const resHtml = (ir.resolutions || []).length > 0
      ? ir.resolutions.map((r) => `
          <div class="ir-timeline-item">
            <div class="d-flex justify-content-between align-items-center mb-1">
              ${r.resolution_type === 'RELEASE_ACCEPTED'
                ? `<span class="jfn-chip-success">${escapeHtml(t('resRelease', 'Release Accepted'))}</span>`
                : `<span class="jfn-chip-danger">${escapeHtml(t('resReject', 'Confirm Rejected'))}</span>`}
              <span class="text-muted small">${escapeHtml(formatDateTime(r.resolved_at))} · ${escapeHtml(r.resolved_by_name)}</span>
            </div>
            <div class="fw-semibold">${formatNumber(r.qty_resolved, 0)} ${escapeHtml(t('unitPack', 'pack'))}</div>
            <div class="text-muted small">${escapeHtml(r.notes)}</div>
          </div>
        `).join('')
      : `<div class="text-muted small">${escapeHtml(t('detailResEmpty', 'Belum ada riwayat penyelesaian Hold.'))}</div>`;

    detailModalBody.innerHTML = `
      <div class="row g-3 mb-3">
        <div class="col-md-4">
          <div class="p-3 rounded border bg-light h-100">
            <div class="text-muted small">${escapeHtml(t('detailProItem', 'Nomor PRO & Produk'))}</div>
            <div class="fw-bold">${escapeHtml(ir.pro_number)}</div>
            <div class="small">${escapeHtml(ir.item_name)}</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="p-3 rounded border bg-light h-100">
            <div class="text-muted small">${escapeHtml(t('detailBatchExp', 'Batch & Kedaluwarsa Resmi'))}</div>
            <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
              <span class="jfn-doc-pill jfn-doc-batch">${escapeHtml(ir.batch_number || '-')}</span>
              <span class="jfn-chip jfn-chip-blue jfn-mono"><i class="bi bi-lock-fill me-1"></i>${escapeHtml(formatDateOnly(ir.expired_date))}</span>
            </div>
            <div class="jfn-caption mt-1">${escapeHtml(t('expirySourceMeta', 'WO L3 + {months} bulan', { months: ir.shelf_life_months_snapshot || 6 }))}</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="p-3 rounded border bg-light h-100 d-flex justify-content-between align-items-center">
            <div>
              <div class="text-muted small">${escapeHtml(t('detailInspTime', 'Inspektur & Waktu'))}</div>
              <div class="fw-semibold">${escapeHtml(ir.inspector_name)}</div>
              <div class="small text-muted">${escapeHtml(formatDateTime(ir.inspected_at))}</div>
            </div>
            <div>${statusChipHtml(ir.status)}</div>
          </div>
        </div>
      </div>

      <div class="row g-2 mb-3 text-center">
        <div class="col-3"><div class="p-2 border rounded"><div class="small text-muted">${escapeHtml(t('detailQtyInsp', 'Diinspeksi'))}</div><div class="fw-bold">${formatNumber(ir.qty_inspected, 0)}</div></div></div>
        <div class="col-3"><div class="p-2 border rounded"><div class="small text-success">${escapeHtml(t('detailQtyAcc', 'Accepted'))}</div><div class="fw-bold text-success">${formatNumber(ir.qty_accepted, 0)}</div></div></div>
        <div class="col-3"><div class="p-2 border rounded"><div class="small text-warning">${escapeHtml(t('detailQtyHoldRem', 'Sisa Hold'))}</div><div class="fw-bold text-warning">${formatNumber(ir.qty_hold_remaining, 0)}</div></div></div>
        <div class="col-3"><div class="p-2 border rounded"><div class="small text-danger">${escapeHtml(t('detailQtyRej', 'Rejected'))}</div><div class="fw-bold text-danger">${formatNumber(ir.qty_rejected, 0)}</div></div></div>
      </div>

      ${ir.hold_notes ? `<div class="jfn-alert-warning mb-3"><strong>${escapeHtml(t('detailHoldNotes', 'Catatan Hold:'))}</strong> ${escapeHtml(ir.hold_notes)}</div>` : ''}

      <h6 class="fw-bold mb-2">${escapeHtml(t('detailParamsHeading', 'Hasil Parameter Mutu (FINAL_IR)'))}</h6>
      <div class="jfn-table-wrap mb-3">
        <table class="jfn-table">
          <thead>
            <tr><th>${escapeHtml(t('detailColParam', 'Parameter'))}</th><th>${escapeHtml(t('detailColValue', 'Nilai'))}</th><th>${escapeHtml(t('detailColStatus', 'Status'))}</th><th>${escapeHtml(t('detailColNote', 'Catatan'))}</th></tr>
          </thead>
          <tbody>${paramsHtml}</tbody>
        </table>
      </div>

      <h6 class="fw-bold mb-2">${escapeHtml(t('detailResHeading', 'Riwayat Penyelesaian Hold'))}</h6>
      <div class="ir-timeline">${resHtml}</div>
    `;

    bootstrap.Modal.getOrCreateInstance(detailModalEl).show();
  }

  function openConfirmModal(title, htmlBody, onConfirm) {
    if (!confirmModalEl) return;
    if (confirmModalTitle) confirmModalTitle.textContent = title;
    if (confirmModalBody) confirmModalBody.innerHTML = htmlBody;
    pendingConfirmAction = onConfirm;
    bootstrap.Modal.getOrCreateInstance(confirmModalEl).show();
  }

  function hideConfirmModal() {
    if (!confirmModalEl) return;
    const modal = bootstrap.Modal.getInstance(confirmModalEl);
    if (modal) modal.hide();
    pendingConfirmAction = null;
  }

  if (btnConfirmProceed) {
    btnConfirmProceed.addEventListener('click', () => {
      if (typeof pendingConfirmAction === 'function') {
        pendingConfirmAction();
      }
    });
  }

  // Initialize
  renderKpis();
  renderPendingProTable();
  onProResultChanged();
  renderHoldQueue();
  renderIrTable();
  switchTab(state.activeTab);
})();
