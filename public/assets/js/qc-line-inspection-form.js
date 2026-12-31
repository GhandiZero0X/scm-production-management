/* ============================================================================
 * D4 · Quality Control — Form Input Inspeksi QC Lini Work Order
 * ============================================================================ */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const stateEl = document.getElementById('qci-inspect-state');
    if (!stateEl) return;

    const initial = JSON.parse(stateEl.textContent || '{}');

    const I18N = window.QCI_FORM_I18N || {};
    const STAGE_LABELS = {
      L1: { full: I18N.stage_l1_full || 'WO L1 – Penggorengan' },
      L2: { full: I18N.stage_l2_full || 'WO L2 – Pembumbuan' },
      L3: { full: I18N.stage_l3_full || 'WO L3 – Pengemasan' },
    };

    const API_POST_URL = initial.apiPostUrl || '';
    const RECHECK_RETURN_URL = initial.recheckReturnUrl || '';
    const HISTORY_RETURN_URL = initial.historyReturnUrl || '';
    const CAN_INSPECT = Boolean(initial.canInspect) && Boolean((initial.selectedWo || {}).inspection_ready);
    const selectedWo = initial.selectedWo || null;
    const params = initial.params || [];
    const nextQciNumber = initial.nextQciNumber || '';

    let paramDrafts = {}; // { [paramId]: { value: string, notes: string } }

    const gridEl = document.getElementById('parameter-cards-grid');
    const notesEl = document.getElementById('input-qc-notes');
    const postBtnEl = document.getElementById('btn-post-qci');
    const sampleMinEl = document.getElementById('input-sample-min');
    const sampleAvgEl = document.getElementById('input-sample-avg');
    const sampleHintEl = document.getElementById('sample-weight-hint');
    const qcInputs = Array.from(document.querySelectorAll('[data-qc-consumable-input]'));

    function qcConsumableEntries() {
      return qcInputs.map((input) => ({
        wo_bom_snapshot_id: Number(input.dataset.snapshotId || 0),
        item_id: Number(input.dataset.itemId || 0),
        qty_used: input.value.trim(),
        label: input.dataset.itemLabel || '',
        unit: input.dataset.unit || '',
        maxRemaining: Number(input.dataset.maxRemaining || 0),
        input,
      }));
    }

    function validateQcConsumables(showMessage) {
      let valid = true;
      qcConsumableEntries().forEach((entry) => {
        const raw = entry.qty_used.replace(',', '.');
        const qty = Number(raw);
        const isIntUnit = ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'].includes(String(entry.unit).toUpperCase());
        const entryValid = raw !== '' && Number.isFinite(qty) && qty >= 0 && qty <= entry.maxRemaining + 0.000001
          && (!isIntUnit || Number.isInteger(qty));
        entry.input.classList.toggle('is-invalid', !entryValid);
        if (!entryValid) {
          valid = false;
          if (showMessage) {
            const msg = (I18N.toast_qc_range_tpl || 'Qty terpakai __LABEL__ harus antara 0 sampai sisa __MAX__ __UNIT____INT__')
              .replace('__LABEL__', entry.label)
              .replace('__MAX__', String(entry.maxRemaining))
              .replace('__UNIT__', entry.unit)
              .replace('__INT__', isIntUnit ? (I18N.toast_qc_int_suffix || ' dan berupa bilangan bulat.') : '.');
            JfnERP.toast(msg, 'warning');
            entry.input.focus();
          }
        }
      });
      return valid;
    }

    function getDefaultParamValue(param) {
      if (param.data_type === 'BOOLEAN_STATUS') {
        return param.pass_label;
      }
      if (param.data_type === 'NUMERIC_RANGE' && param.min_value !== null && param.max_value !== null) {
        return ((Number(param.min_value) + Number(param.max_value)) / 2).toFixed(2);
      }
      if (param.data_type === 'NUMERIC_MAX' && param.max_value !== null) {
        return Number(param.max_value).toFixed(2);
      }
      if (param.data_type === 'NUMERIC_MIN' && param.min_value !== null) {
        return Number(param.min_value).toFixed(2);
      }
      return '';
    }

    function initParamDrafts() {
      paramDrafts = {};
      if (!selectedWo) return;
      const isRecheck = Number(selectedWo.next_seq || 1) > 1;
      const lastDetails = (isRecheck && selectedWo.last_details)
        ? selectedWo.last_details
        : {};

      params.forEach((p) => {
        const prev = lastDetails[p.id] || lastDetails[String(p.id)] || null;
        if (prev) {
          paramDrafts[p.id] = {
            value: p.data_type === 'BOOLEAN_STATUS'
              ? prev.result_label
              : (prev.measured_value !== null ? String(prev.measured_value) : getDefaultParamValue(p)),
            notes: prev.notes || '',
          };
        } else {
          paramDrafts[p.id] = {
            value: getDefaultParamValue(p),
            notes: '',
          };
        }
      });
    }

    function checkParamPass(param, rawVal) {
      if (param.data_type === 'BOOLEAN_STATUS') {
        const ok = rawVal === param.pass_label;
        return { pass: ok, label: ok ? param.pass_label : param.fail_label };
      }

      if (rawVal === '' || rawVal === null || rawVal === undefined) {
        return { pass: false, label: I18N.unfilled || 'Belum Diisi' };
      }

      const num = Number(rawVal);
      if (!Number.isFinite(num) || num < 0) {
        return { pass: false, label: I18N.invalid || 'Tidak Valid' };
      }

      let ok = true;
      if (param.data_type === 'NUMERIC_RANGE') {
        ok = num >= Number(param.min_value) && num <= Number(param.max_value);
      } else if (param.data_type === 'NUMERIC_MAX') {
        ok = num <= Number(param.max_value);
      } else if (param.data_type === 'NUMERIC_MIN') {
        ok = num >= Number(param.min_value);
      }

      return {
        pass: ok,
        label: ok ? param.pass_label : param.fail_label,
      };
    }

    function renderParameterCards() {
      gridEl.innerHTML = '';
      if (!selectedWo || params.length === 0) {
        gridEl.innerHTML = `<div class="col-12"><div class="jfn-empty-state">${JfnERP.escapeHtml(I18N.empty_params || 'Master Parameter QC aktif untuk tahap ini belum dikonfigurasi.')}</div></div>`;
        return;
      }

      params.forEach((p, idx) => {
        const draft = paramDrafts[p.id] || { value: getDefaultParamValue(p), notes: '' };
        const col = document.createElement('div');
        col.className = 'col-12 col-md-6';

        const reqChip = p.is_mandatory
          ? `<span class="jfn-chip jfn-chip-amber">${JfnERP.escapeHtml(I18N.badge_mandatory || 'Wajib')}</span>`
          : `<span class="jfn-chip jfn-chip-gray">${JfnERP.escapeHtml(I18N.badge_optional || 'Opsional')}</span>`;

        let controlHtml = '';
        if (p.data_type === 'BOOLEAN_STATUS') {
          const isPass = draft.value === p.pass_label;
          const passCls = 'qci-bool-btn' + (isPass ? ' is-pass-selected' : '');
          const failCls = 'qci-bool-btn' + (!isPass ? ' is-fail-selected' : '');

          controlHtml = `
            <div class="row g-2" role="group" aria-label="${JfnERP.escapeHtml(p.name)}">
              <div class="col-6 d-grid">
                <button type="button" class="${passCls}" data-bool-param="${p.id}" data-bool-val="${JfnERP.escapeHtml(p.pass_label)}" ${!CAN_INSPECT ? 'disabled' : ''}>
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                  <span>${JfnERP.escapeHtml(p.pass_label)}</span>
                </button>
              </div>
              <div class="col-6 d-grid">
                <button type="button" class="${failCls}" data-bool-param="${p.id}" data-bool-val="${JfnERP.escapeHtml(p.fail_label)}" ${!CAN_INSPECT ? 'disabled' : ''}>
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                  <span>${JfnERP.escapeHtml(p.fail_label)}</span>
                </button>
              </div>
            </div>`;
        } else {
          const evalRes = checkParamPass(p, draft.value);
          const badgeCls = evalRes.pass ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-red';

          controlHtml = `
            <div class="d-flex flex-column gap-2">
              <div class="d-flex align-items-center justify-content-between gap-2">
                <span class="jfn-chip jfn-chip-gray jfn-mono">${JfnERP.escapeHtml(p.rule_label)}</span>
                <span id="param-badge-${p.id}" class="${badgeCls}">${JfnERP.escapeHtml(evalRes.label)}</span>
              </div>
              <div class="d-flex align-items-center gap-2">
                <input type="number" step="0.01" min="0" class="form-control jfn-mono jfn-num fw-semibold"
                  value="${JfnERP.escapeHtml(draft.value)}"
                  data-num-param="${p.id}"
                  aria-label="${JfnERP.escapeHtml(p.name)}"
                  ${!CAN_INSPECT ? 'readonly' : ''}>
                <span class="jfn-caption fw-semibold flex-shrink-0">${JfnERP.escapeHtml(p.unit_label)}</span>
              </div>
            </div>`;
        }

        col.innerHTML = `
          <div class="qci-param-card">
            <div>
              <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                <span class="jfn-doc-pill jfn-doc-code">${JfnERP.escapeHtml(p.code)}</span>
                ${reqChip}
              </div>
              <div class="fw-semibold">${idx + 1}. ${JfnERP.escapeHtml(p.name)}</div>
              <div class="jfn-caption mt-1">${JfnERP.escapeHtml(p.description)}</div>
            </div>
            <div class="d-flex flex-column gap-2">
              ${controlHtml}
              <input type="text" maxlength="500" class="form-control form-control-sm"
                value="${JfnERP.escapeHtml(draft.notes)}"
                data-note-param="${p.id}"
                placeholder="${JfnERP.escapeHtml(I18N.ph_param_note || 'Catatan parameter (opsional)...')}"
                ${!CAN_INSPECT ? 'readonly' : ''}>
            </div>
          </div>`;

        gridEl.appendChild(col);
      });
    }

    function evaluateInspection() {
      const failBanner = document.getElementById('fail-alert-banner');
      const star = document.getElementById('notes-required-star');
      const hint = document.getElementById('notes-validation-hint');
      const summaryText = document.getElementById('evaluation-summary-text');
      const statusChip = document.getElementById('evaluation-status-chip');

      let mandatoryTotal = 0;
      let mandatoryPass = 0;
      let allFilled = true;

      params.forEach((p) => {
        const draft = paramDrafts[p.id] || { value: '' };
        const res = checkParamPass(p, draft.value);
        if (p.data_type !== 'BOOLEAN_STATUS' && (draft.value === '' || !Number.isFinite(Number(draft.value)) || Number(draft.value) < 0)) {
          allFilled = false;
        }
        if (p.is_mandatory) {
          mandatoryTotal++;
          if (res.pass) mandatoryPass++;
        }
      });

      // L3 Sample Weight evaluation (live). Berat sampel hanya dicatat,
      // sampel di bawah standar tidak membalik hasil QC pilihan inspector.
      let sampleValid = true;
      let sampleBelowStd = false;
      if (sampleMinEl && sampleAvgEl) {
        const stdWeight = Number(sampleMinEl.dataset.netWeight || 100) || 100;
        const minRaw = sampleMinEl.value.trim();
        const avgRaw = sampleAvgEl.value.trim();
        const minVal = minRaw === '' ? NaN : Number(minRaw);
        const avgVal = avgRaw === '' ? NaN : Number(avgRaw);

        const minFormatOk = Number.isFinite(minVal) && minVal > 0;
        const avgFormatOk = Number.isFinite(avgVal) && avgVal > 0 && (!minFormatOk || avgVal >= minVal);
        sampleValid = minFormatOk && avgFormatOk;
        sampleMinEl.classList.toggle('is-invalid', minRaw !== '' && !minFormatOk);
        sampleAvgEl.classList.toggle('is-invalid', avgRaw !== '' && !avgFormatOk);

        if (minFormatOk && minVal < stdWeight) {
          sampleBelowStd = true;
          if (sampleHintEl) {
            sampleHintEl.className = 'small text-warning fw-semibold mb-3';
            sampleHintEl.textContent = (I18N.sample_below_tpl || 'Berat sampel minimum __MIN__ g di bawah standar __STD__ g.')
              .replace('__MIN__', JfnERP.formatNumber(minVal, 2))
              .replace('__STD__', JfnERP.formatNumber(stdWeight, 2));
          }
        } else if (sampleHintEl) {
          sampleHintEl.className = sampleValid ? 'jfn-caption mb-3' : 'small text-danger mb-3';
          sampleHintEl.textContent = I18N.sample_req_hint || 'Berat sampel minimum dan rata-rata wajib diisi (> 0 g), serta rata-rata harus ≥ minimum.';
        }
      }

      const allPass = params.length > 0 && mandatoryPass === mandatoryTotal && allFilled;
      const qcValid = validateQcConsumables(false);
      const notesVal = notesEl.value.trim();

      summaryText.textContent = (I18N.eval_summary_tpl || 'Ringkasan Evaluasi: __PASS__ dari __TOTAL__ Parameter Wajib Lulus')
        .replace('__PASS__', String(mandatoryPass))
        .replace('__TOTAL__', String(mandatoryTotal));

      if (allPass) {
        failBanner.setAttribute('hidden', '');
        star.setAttribute('hidden', '');
        hint.setAttribute('hidden', '');
        hint.classList.remove('d-block');
        hint.classList.add('d-none');
        notesEl.classList.remove('is-invalid');
        statusChip.className = 'jfn-chip jfn-chip-green';
        statusChip.textContent = (I18N.eval_status_tpl || 'Status Otomatis: __STATUS__').replace('__STATUS__', I18N.status_pass || 'LULUS');
        postBtnEl.disabled = !CAN_INSPECT || !allFilled || !sampleValid || !qcValid;
      } else {
        failBanner.removeAttribute('hidden');
        star.removeAttribute('hidden');
        statusChip.className = 'jfn-chip jfn-chip-red';
        statusChip.textContent = (I18N.eval_status_tpl || 'Status Otomatis: __STATUS__').replace('__STATUS__', I18N.status_fail || 'TIDAK LULUS');

        const needsNotes = notesVal.length === 0;
        if (needsNotes) {
          hint.removeAttribute('hidden');
          hint.classList.remove('d-none');
          hint.classList.add('d-block');
        } else {
          hint.setAttribute('hidden', '');
          hint.classList.remove('d-block');
          hint.classList.add('d-none');
          notesEl.classList.remove('is-invalid');
        }
        postBtnEl.disabled = !CAN_INSPECT || !allFilled || !sampleValid || needsNotes || !qcValid;
      }

      return { allPass, sampleValid, sampleBelowStd, qcValid, passCount: mandatoryPass, totalMandatory: mandatoryTotal };
    }

    // Event Delegation: Parameter Inputs
    gridEl.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-bool-param]');
      if (!btn || !selectedWo) return;
      const paramId = Number(btn.dataset.boolParam);
      const val = btn.dataset.boolVal;
      paramDrafts[paramId] = paramDrafts[paramId] || { value: '', notes: '' };
      paramDrafts[paramId].value = val;
      renderParameterCards();
      evaluateInspection();
    });

    gridEl.addEventListener('input', (e) => {
      if (!selectedWo) return;
      const numInput = e.target.closest('[data-num-param]');
      if (numInput) {
        const paramId = Number(numInput.dataset.numParam);
        paramDrafts[paramId] = paramDrafts[paramId] || { value: '', notes: '' };
        paramDrafts[paramId].value = numInput.value;

        const param = params.find((p) => p.id === paramId);
        const bdg = document.getElementById('param-badge-' + paramId);
        if (param && bdg) {
          const res = checkParamPass(param, numInput.value);
          bdg.className = res.pass ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-red';
          bdg.textContent = res.label;
        }
        evaluateInspection();
        return;
      }

      const noteInput = e.target.closest('[data-note-param]');
      if (noteInput) {
        const paramId = Number(noteInput.dataset.noteParam);
        paramDrafts[paramId] = paramDrafts[paramId] || { value: '', notes: '' };
        paramDrafts[paramId].notes = noteInput.value;
      }
    });

    notesEl.addEventListener('input', evaluateInspection);
    if (sampleMinEl) sampleMinEl.addEventListener('input', evaluateInspection);
    if (sampleAvgEl) sampleAvgEl.addEventListener('input', evaluateInspection);
    qcInputs.forEach((input) => input.addEventListener('input', evaluateInspection));

    document.getElementById('btn-reset-form').addEventListener('click', () => {
      initParamDrafts();
      notesEl.value = '';
      if (sampleMinEl) sampleMinEl.value = '';
      if (sampleAvgEl) sampleAvgEl.value = '';
      qcInputs.forEach((input) => { input.value = input.dataset.defaultValue || '0'; });
      renderParameterCards();
      evaluateInspection();
    });

    // Confirmation Modal & Submit
    const confirmModalEl = document.getElementById('modal-confirm-post');
    const confirmSubmitBtn = document.getElementById('btn-confirm-submit');

    postBtnEl.addEventListener('click', () => {
      if (!selectedWo || !CAN_INSPECT) return;
      const ev = evaluateInspection();
      const notesVal = notesEl.value.trim();

      if (!ev.allPass && notesVal === '') {
        notesEl.classList.add('is-invalid');
        JfnERP.toast(I18N.toast_notes_req || 'Catatan temuan QC wajib diisi apabila status TIDAK LULUS.', 'warning');
        return;
      }
      if (!validateQcConsumables(true)) return;

      const stageFull = (STAGE_LABELS[selectedWo.wo_type] || {}).full || selectedWo.level_name;
      document.getElementById('confirm-doc-info').textContent = `${nextQciNumber} • ${selectedWo.wo_number} / ${selectedWo.pro_number}`;
      document.getElementById('confirm-seq-info').textContent = (I18N.confirm_seq_tpl || 'Urutan Pemeriksaan: Cek ke-__SEQ__ (__STAGE__)')
        .replace('__SEQ__', String(selectedWo.next_seq))
        .replace('__STAGE__', stageFull);

      const listEl = document.getElementById('confirm-params-list');
      listEl.innerHTML = params.map((p) => {
        const draft = paramDrafts[p.id] || { value: '' };
        const res = checkParamPass(p, draft.value);
        const valDisplay = p.data_type === 'BOOLEAN_STATUS'
          ? draft.value
          : `${JfnERP.formatNumber(draft.value, 2)} ${p.unit_label}`.trim();
        const colorCls = res.pass ? 'text-success' : 'text-danger';
        return `
          <div class="d-flex align-items-center justify-content-between gap-2 small">
            <span>${p.order}. ${JfnERP.escapeHtml(p.name)}</span>
            <span class="jfn-mono fw-semibold ${colorCls}">${JfnERP.escapeHtml(valDisplay)} (${JfnERP.escapeHtml(res.pass ? (I18N.status_pass_short || 'Lulus') : (I18N.status_fail_short || 'Gagal'))})</span>
          </div>`;
      }).join('');

      const sampleBlock = document.getElementById('confirm-sample-block');
      const sampleText = document.getElementById('confirm-sample-text');
      if (sampleBlock && sampleText) {
        if (sampleMinEl && sampleAvgEl) {
          sampleBlock.hidden = false;
          const minDisp = sampleMinEl.value !== '' ? `${JfnERP.formatNumber(sampleMinEl.value, 2)} g` : '-';
          const avgDisp = sampleAvgEl.value !== '' ? `${JfnERP.formatNumber(sampleAvgEl.value, 2)} g` : '-';
          sampleText.textContent = `${I18N.sample_min_short || 'Min'}: ${minDisp} • ${I18N.sample_avg_short || 'Rata-rata'}: ${avgDisp}`;
        } else {
          sampleBlock.hidden = true;
        }
      }

      const qcBlock = document.getElementById('confirm-qc-block');
      const qcList = document.getElementById('confirm-qc-list');
      const qcEntries = qcConsumableEntries();
      if (qcBlock && qcList) {
        qcBlock.hidden = qcEntries.length === 0;
        qcList.innerHTML = qcEntries.map((entry) => `
          <div class="d-flex align-items-center justify-content-between gap-2 small">
            <span>${JfnERP.escapeHtml(entry.label)}</span>
            <span class="jfn-mono fw-semibold">${JfnERP.escapeHtml(entry.qty_used)} ${JfnERP.escapeHtml(entry.unit)}</span>
          </div>`).join('');
      }

      const statusChip = document.getElementById('confirm-status-chip');
      statusChip.className = ev.allPass ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-red';
      statusChip.textContent = ev.allPass ? (I18N.status_pass || 'LULUS') : (I18N.status_fail || 'TIDAK LULUS');
      document.getElementById('confirm-notes-text').textContent = (I18N.confirm_notes_tpl || 'Catatan Temuan: __NOTES__')
        .replace('__NOTES__', notesVal || (I18N.empty_notes || 'Tidak ada catatan temuan.'));

      window.bootstrap.Modal.getOrCreateInstance(confirmModalEl).show();
    });

    confirmSubmitBtn.addEventListener('click', async () => {
      if (!selectedWo) return;
      const numVal = (id) => {
        const el = document.getElementById(id);
        return el && el.value !== '' ? Number(el.value) : null;
      };
      const payload = {
        work_order_id: selectedWo.id,
        notes: notesEl.value.trim(),
        sample_weight_min_g: numVal('input-sample-min'),
        sample_weight_avg_g: numVal('input-sample-avg'),
        parameters: params.map((p) => ({
          qc_parameter_id: p.id,
          value: (paramDrafts[p.id] || {}).value ?? '',
          notes: (paramDrafts[p.id] || {}).notes ?? '',
        })),
        qc_consumables: qcConsumableEntries().map((entry) => ({
          wo_bom_snapshot_id: entry.wo_bom_snapshot_id,
          item_id: entry.item_id,
          qty_used: entry.qty_used.replace(',', '.'),
        })),
      };

      JfnERP.setButtonLoading(confirmSubmitBtn, true, I18N.posting || 'Memposting...');
      try {
        const res = await JfnERP.apiFetch(API_POST_URL, {
          method: 'POST',
          domain: 'D4',
          body: payload,
        });

        const resultStatus = res.data && res.data.result_status ? res.data.result_status : 'LULUS';
        window.bootstrap.Modal.getOrCreateInstance(confirmModalEl).hide();
        const successMsg = resultStatus === 'TIDAK_LULUS'
          ? (I18N.toast_rework_sent || res.message || 'Hasil TIDAK LULUS diposting. WO dikirim ke Production untuk Rework.')
          : (res.message || I18N.toast_posted || 'Hasil inspeksi QC berhasil diposting.');
        JfnERP.toast(successMsg, resultStatus === 'TIDAK_LULUS' ? 'warning' : 'success');

        setTimeout(() => {
          window.location.href = HISTORY_RETURN_URL;
        }, 900);
      } catch (err) {
        if (err && err.errors && err.errors.notes) {
          notesEl.classList.add('is-invalid');
        }
        JfnERP.setButtonLoading(confirmSubmitBtn, false);
      }
    });

    // Initial render
    initParamDrafts();
    renderParameterCards();
    evaluateInspection();
  });
})();
