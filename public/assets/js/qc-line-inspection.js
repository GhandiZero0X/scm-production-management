/* ============================================================================
 * D4 · Quality Control — Inspeksi QC Lini Work Order
 * ============================================================================ */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const stateEl = document.getElementById('qci-initial-state');
    if (!stateEl) return;

    const initial = JSON.parse(stateEl.textContent || '{}');

    const STAGE_LABELS = {
      L1: { full: 'WO L1 – Penggorengan', short: 'L1 • Penggorengan' },
      L2: { full: 'WO L2 – Pembumbuan', short: 'L2 • Pembumbuan' },
      L3: { full: 'WO L3 – Pengemasan', short: 'L3 • Pengemasan' },
    };

    const API_POST_URL = initial.apiPostUrl || '';
    const EXPORT_CSV_BASE = initial.exportCsvBase || '';
    const EXPORT_PDF_BASE = initial.exportPdfBase || '';
    const CAN_INSPECT = Boolean(initial.canInspect);

    const stageParams = initial.stageParams || {};
    let workOrders = initial.workOrders || [];
    let recheckQueue = initial.recheckQueue || [];
    let historyList = initial.historyList || [];
    let nextQciNumber = initial.nextQciNumber || '';
    let currentTimeFmt = initial.currentTimeFmt || '';

    let selectedWo = workOrders.length > 0 ? workOrders[0] : null;
    let paramDrafts = {}; // { [paramId]: { value: string, notes: string } }

    const woSelectEl = document.getElementById('wo-select');
    const seqTimeEl = document.getElementById('input-seq-time');
    const qciNumEl = document.getElementById('input-qci-number');
    const gridEl = document.getElementById('parameter-cards-grid');
    const notesEl = document.getElementById('input-qc-notes');
    const postBtnEl = document.getElementById('btn-post-qci');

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

    function initParamDraftsForWo(wo) {
      paramDrafts = {};
      if (!wo) return;
      const params = stageParams[wo.wo_type] || [];
      const lastDetails = (wo.qc_status === 'TIDAK_LULUS' && wo.last_details) ? wo.last_details : {};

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
        return { pass: false, label: 'Belum Diisi' };
      }

      const num = Number(rawVal);
      if (!Number.isFinite(num) || num < 0) {
        return { pass: false, label: 'Tidak Valid' };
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

    function switchTab(tabKey) {
      document.querySelectorAll('.jfn-tab-btn').forEach((btn) => {
        const active = btn.dataset.tabTarget === tabKey;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
        btn.setAttribute('tabindex', active ? '0' : '-1');
      });

      ['input-qci', 'recheck-qci', 'history-qci'].forEach((key) => {
        const panel = document.getElementById('panel-' + key);
        if (!panel) return;
        if (key === tabKey) {
          panel.removeAttribute('hidden');
          panel.classList.remove('d-none');
          panel.classList.add('d-flex');
        } else {
          panel.setAttribute('hidden', '');
          panel.classList.remove('d-flex');
          panel.classList.add('d-none');
        }
      });
    }

    function updateHeaderFields() {
      if (!selectedWo) {
        seqTimeEl.value = '—';
        qciNumEl.value = nextQciNumber;
        document.getElementById('consumables-strip-text').textContent = 'Consumables WO-QC (Terkunci): Belum ada Work Order aktif';
        return;
      }

      seqTimeEl.value = `Cek ke-${selectedWo.next_seq} • ${currentTimeFmt}`;
      qciNumEl.value = nextQciNumber;

      const consumables = selectedWo.qc_consumables || [];
      if (consumables.length > 0) {
        const listStr = consumables
          .map((c) => `${c.item_name} ${JfnERP.formatNumber(c.qty, 2)} ${c.unit_code}`)
          .join(' • ');
        document.getElementById('consumables-strip-text').textContent = `Consumables WO-QC (Terkunci): ${listStr}`;
      } else {
        document.getElementById('consumables-strip-text').textContent = 'Consumables WO-QC (Terkunci): Belum ada alokasi consumable pada PRO ini';
      }

      ['L1', 'L2', 'L3'].forEach((st) => {
        const pill = document.getElementById('stage-pill-' + st);
        if (pill) {
          pill.classList.toggle('is-active', selectedWo.wo_type === st);
        }
      });
    }

    function renderParameterCards() {
      gridEl.innerHTML = '';
      if (!selectedWo) {
        gridEl.innerHTML = '<div class="col-12"><div class="jfn-empty-state">Tidak ada Work Order lini (L1/L2/L3) yang tersedia untuk diinspeksi.</div></div>';
        return;
      }

      const params = stageParams[selectedWo.wo_type] || [];
      if (params.length === 0) {
        gridEl.innerHTML = '<div class="col-12"><div class="jfn-empty-state">Master Parameter QC aktif untuk tahap ini belum dikonfigurasi.</div></div>';
        return;
      }

      params.forEach((p, idx) => {
        const draft = paramDrafts[p.id] || { value: getDefaultParamValue(p), notes: '' };
        const col = document.createElement('div');
        col.className = 'col-12 col-md-6';

        const reqChip = p.is_mandatory
          ? '<span class="jfn-chip jfn-chip-amber">Wajib</span>'
          : '<span class="jfn-chip jfn-chip-gray">Opsional</span>';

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
              <input type="text" class="form-control form-control-sm"
                value="${JfnERP.escapeHtml(draft.notes)}"
                data-note-param="${p.id}"
                placeholder="Catatan parameter (opsional)..."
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

      if (!selectedWo) {
        summaryText.textContent = 'Ringkasan Evaluasi: 0 dari 0 Parameter Wajib Lulus';
        statusChip.className = 'jfn-chip jfn-chip-gray';
        statusChip.textContent = 'Status Otomatis: —';
        postBtnEl.disabled = true;
        return { allPass: false, passCount: 0, totalMandatory: 0 };
      }

      const params = stageParams[selectedWo.wo_type] || [];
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

      const allPass = params.length > 0 && mandatoryPass === mandatoryTotal && allFilled;
      const notesVal = notesEl.value.trim();

      summaryText.textContent = `Ringkasan Evaluasi: ${mandatoryPass} dari ${mandatoryTotal} Parameter Wajib Lulus`;

      if (allPass) {
        failBanner.setAttribute('hidden', '');
        star.setAttribute('hidden', '');
        hint.setAttribute('hidden', '');
        hint.classList.remove('d-block');
        hint.classList.add('d-none');
        notesEl.classList.remove('is-invalid');
        statusChip.className = 'jfn-chip jfn-chip-green';
        statusChip.textContent = 'Status Otomatis: LULUS';
        postBtnEl.disabled = !CAN_INSPECT || !allFilled;
      } else {
        failBanner.removeAttribute('hidden');
        star.removeAttribute('hidden');
        statusChip.className = 'jfn-chip jfn-chip-red';
        statusChip.textContent = 'Status Otomatis: TIDAK LULUS';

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
        postBtnEl.disabled = !CAN_INSPECT || !allFilled || needsNotes;
      }

      return { allPass, passCount: mandatoryPass, totalMandatory: mandatoryTotal };
    }

    function renderRecheckTable() {
      const tbody = document.getElementById('recheck-table-body');
      const counterEl = document.getElementById('recheck-counter');
      counterEl.textContent = String(recheckQueue.length);

      if (recheckQueue.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center jfn-caption py-4">Tidak ada Work Order yang menunggu inspeksi ulang saat ini.</td></tr>';
        return;
      }

      tbody.innerHTML = recheckQueue.map((row) => {
        const stageInfo = STAGE_LABELS[row.wo_type] || { full: row.wo_type };
        return `
          <tr>
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-qc">${JfnERP.escapeHtml(row.last_qci_number)}</span></td>
            <td>
              <div class="jfn-mono fw-semibold">${JfnERP.escapeHtml(row.wo_number)} • ${JfnERP.escapeHtml(row.level_name)}</div>
              <div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(row.pro_number)} • ${JfnERP.escapeHtml(row.fg_name)}</div>
            </td>
            <td class="jfn-nowrap">${JfnERP.escapeHtml(stageInfo.full)}</td>
            <td class="jfn-mono jfn-nowrap">Cek ke-${row.last_check_sequence}</td>
            <td>${JfnERP.escapeHtml(row.last_notes)}</td>
            <td class="jfn-nowrap"><span class="jfn-chip jfn-chip-red">TIDAK LULUS</span></td>
            <td class="text-end jfn-nowrap">
              <button type="button" class="btn-jfn-primary btn-jfn-sm" data-recheck-wo="${row.work_order_id}" ${!CAN_INSPECT ? 'disabled' : ''}>
                Inspeksi Ulang (Cek ke-${row.next_check_sequence})
              </button>
            </td>
          </tr>`;
      }).join('');
    }

    function getFilteredHistory() {
      const stageF = document.getElementById('filter-stage').value;
      const statusF = document.getElementById('filter-status').value;
      const searchF = document.getElementById('filter-search').value.trim().toLowerCase();

      return historyList.filter((row) => {
        if (stageF && row.wo_type !== stageF) return false;
        if (statusF && row.result_status !== statusF) return false;
        if (searchF) {
          const hay = `${row.inspection_number} ${row.wo_number} ${row.pro_number} ${row.fg_name} ${row.inspector_name}`.toLowerCase();
          if (!hay.includes(searchF)) return false;
        }
        return true;
      });
    }

    function syncExportLinks() {
      const params = new URLSearchParams();
      const stageF = document.getElementById('filter-stage').value;
      const statusF = document.getElementById('filter-status').value;
      const searchF = document.getElementById('filter-search').value.trim();

      if (stageF) params.set('wo_type', stageF);
      if (statusF) params.set('result_status', statusF);
      if (searchF) params.set('search', searchF);

      const qs = params.toString();
      document.getElementById('btn-export-csv').href = qs ? `${EXPORT_CSV_BASE}?${qs}` : EXPORT_CSV_BASE;
      document.getElementById('btn-export-pdf').href = qs ? `${EXPORT_PDF_BASE}?${qs}` : EXPORT_PDF_BASE;
    }

    function renderHistoryTable() {
      syncExportLinks();
      const tbody = document.getElementById('history-table-body');
      const rows = getFilteredHistory();

      if (rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center jfn-caption py-4">Belum ada data riwayat inspeksi QCI yang sesuai filter.</td></tr>';
        return;
      }

      tbody.innerHTML = rows.map((row) => {
        const stageInfo = STAGE_LABELS[row.wo_type] || { short: row.wo_type };
        const statusChip = row.result_status === 'LULUS'
          ? '<span class="jfn-chip jfn-chip-green">LULUS</span>'
          : '<span class="jfn-chip jfn-chip-red">TIDAK LULUS</span>';

        return `
          <tr>
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-qc">${JfnERP.escapeHtml(row.inspection_number)}</span></td>
            <td>
              <div class="jfn-mono fw-semibold">${JfnERP.escapeHtml(row.wo_number)}</div>
              <div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(row.pro_number)}</div>
            </td>
            <td class="jfn-nowrap">${JfnERP.escapeHtml(stageInfo.short)}</td>
            <td class="jfn-mono jfn-nowrap">Cek ke-${row.check_sequence}</td>
            <td>${JfnERP.escapeHtml(row.param_summary)}</td>
            <td class="jfn-nowrap">
              <div class="fw-medium">${JfnERP.escapeHtml(row.inspector_name)}</div>
              <div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(row.inspected_at_fmt)}</div>
            </td>
            <td class="jfn-nowrap">${statusChip}</td>
            <td class="text-end jfn-nowrap">
              <button type="button" class="btn-jfn-ghost btn-jfn-sm" data-detail-qci="${row.id}">Detail</button>
            </td>
          </tr>`;
      }).join('');
    }

    function rebuildWoDropdown(preferWoId = null) {
      if (workOrders.length === 0) {
        woSelectEl.innerHTML = '<option value="">Belum ada Work Order lini (L1/L2/L3)</option>';
        woSelectEl.disabled = true;
        selectedWo = null;
        return;
      }

      woSelectEl.disabled = false;
      woSelectEl.innerHTML = workOrders.map((wo) => {
        const label = `${wo.wo_number} • ${wo.level_name} — ${wo.pro_number} (${wo.fg_name}) [${wo.qc_status}]`;
        return `<option value="${wo.id}">${JfnERP.escapeHtml(label)}</option>`;
      }).join('');

      const target = workOrders.find((w) => w.id === Number(preferWoId)) || workOrders[0];
      selectedWo = target;
      woSelectEl.value = String(target.id);
      woSelectEl.dispatchEvent(new Event('change'));
    }

    function selectWorkOrderById(woId) {
      const found = workOrders.find((w) => w.id === Number(woId));
      if (!found) return;
      selectedWo = found;
      initParamDraftsForWo(found);
      notesEl.value = '';
      updateHeaderFields();
      renderParameterCards();
      evaluateInspection();
    }

    function updateSidebarBadge(count) {
      const sidebarLink = document.querySelector('.jfn-sidebar a[href*="qc/line-inspections"]');
      if (!sidebarLink) return;
      let badge = sidebarLink.querySelector('.jfn-nav-badge');
      if (count > 0) {
        if (!badge) {
          badge = document.createElement('span');
          badge.className = 'jfn-nav-badge';
          sidebarLink.appendChild(badge);
        }
        badge.textContent = String(count);
      } else if (badge) {
        badge.remove();
      }
    }

    // Event Listeners: Tabs
    document.querySelectorAll('.jfn-tab-btn').forEach((btn) => {
      btn.addEventListener('click', () => switchTab(btn.dataset.tabTarget));
    });

    // Event Listener: WO Select
    woSelectEl.addEventListener('change', () => {
      const id = Number(woSelectEl.value);
      if (!id) return;
      if (!selectedWo || selectedWo.id !== id) {
        selectWorkOrderById(id);
      }
    });

    // Event Listeners: Stage Pills
    document.querySelectorAll('[data-stage-pill]').forEach((pill) => {
      pill.addEventListener('click', () => {
        const targetStage = pill.dataset.stagePill;
        const currentProId = selectedWo ? selectedWo.pro_id : null;

        const match =
          workOrders.find((w) => w.wo_type === targetStage && w.pro_id === currentProId) ||
          workOrders.find((w) => w.wo_type === targetStage);

        if (!match) {
          JfnERP.toast(`Belum ada Work Order untuk tahap ${targetStage}.`, 'warning');
          return;
        }

        woSelectEl.value = String(match.id);
        selectWorkOrderById(match.id);
        woSelectEl.dispatchEvent(new Event('change'));
      });
    });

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

        const param = (stageParams[selectedWo.wo_type] || []).find((p) => p.id === paramId);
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

    document.getElementById('btn-reset-form').addEventListener('click', () => {
      if (!selectedWo) return;
      initParamDraftsForWo(selectedWo);
      notesEl.value = '';
      renderParameterCards();
      evaluateInspection();
    });

    // Event Delegation: Recheck Queue
    document.getElementById('recheck-table-body').addEventListener('click', (e) => {
      const btn = e.target.closest('[data-recheck-wo]');
      if (!btn) return;
      const woId = Number(btn.dataset.recheckWo);
      woSelectEl.value = String(woId);
      selectWorkOrderById(woId);
      woSelectEl.dispatchEvent(new Event('change'));
      switchTab('input-qci');
    });

    // Event Listeners: History Filters & Detail Modal
    ['filter-stage', 'filter-status'].forEach((id) => {
      document.getElementById(id).addEventListener('change', renderHistoryTable);
    });
    document.getElementById('filter-search').addEventListener('input', renderHistoryTable);

    document.getElementById('history-table-body').addEventListener('click', (e) => {
      const btn = e.target.closest('[data-detail-qci]');
      if (!btn) return;
      const qciId = Number(btn.dataset.detailQci);
      const record = historyList.find((r) => r.id === qciId);
      if (!record) return;

      document.getElementById('modal-detail-title').textContent = `Detail ${record.inspection_number}`;
      document.getElementById('detail-subtitle').textContent = `${record.wo_number} (${record.level_name}) • ${record.pro_number} • Cek ke-${record.check_sequence}`;

      const detailRowsHtml = (record.details || []).map((d, idx) => {
        const valText = d.measured_value !== null
          ? `${JfnERP.formatNumber(d.measured_value, 2)} ${d.unit_label}`.trim()
          : d.result_label;
        const chip = d.is_passed
          ? '<span class="jfn-chip jfn-chip-green">Lulus</span>'
          : '<span class="jfn-chip jfn-chip-red">Gagal</span>';
        return `
          <tr>
            <td>${idx + 1}. ${JfnERP.escapeHtml(d.param_name)}<div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(d.param_code)}</div></td>
            <td class="jfn-mono fw-semibold">${JfnERP.escapeHtml(valText)}</td>
            <td>${chip}</td>
            <td>${JfnERP.escapeHtml(d.notes || '—')}</td>
          </tr>`;
      }).join('');

      const statusBadge = record.result_status === 'LULUS'
        ? '<span class="jfn-chip jfn-chip-green">LULUS</span>'
        : '<span class="jfn-chip jfn-chip-red">TIDAK LULUS</span>';

      document.getElementById('detail-modal-body').innerHTML = `
        <div class="qci-confirm-block d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <div class="jfn-kv-label">Inspektur &amp; Waktu</div>
            <div class="fw-semibold">${JfnERP.escapeHtml(record.inspector_name)} <span class="jfn-mono jfn-caption">(${JfnERP.escapeHtml(record.inspected_at_fmt)})</span></div>
          </div>
          <div>${statusBadge}</div>
        </div>
        <div class="jfn-table-wrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th>Parameter</th>
                <th>Hasil Ukur</th>
                <th>Status</th>
                <th>Catatan Parameter</th>
              </tr>
            </thead>
            <tbody>${detailRowsHtml}</tbody>
          </table>
        </div>
        <div class="qci-confirm-block">
          <div class="jfn-kv-label">Catatan Temuan QC</div>
          <div>${JfnERP.escapeHtml(record.notes || 'Tidak ada catatan temuan.')}</div>
        </div>`;

      window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-qci-detail')).show();
    });

    // Confirmation Modal & Submit
    const confirmModalEl = document.getElementById('modal-confirm-post');
    const confirmSubmitBtn = document.getElementById('btn-confirm-submit');

    postBtnEl.addEventListener('click', () => {
      if (!selectedWo || !CAN_INSPECT) return;
      const ev = evaluateInspection();
      const params = stageParams[selectedWo.wo_type] || [];
      const notesVal = notesEl.value.trim();

      if (!ev.allPass && notesVal === '') {
        notesEl.classList.add('is-invalid');
        JfnERP.toast('Catatan temuan QC wajib diisi apabila status TIDAK LULUS.', 'warning');
        return;
      }

      const stageFull = (STAGE_LABELS[selectedWo.wo_type] || {}).full || selectedWo.level_name;
      document.getElementById('confirm-doc-info').textContent = `${nextQciNumber} • ${selectedWo.wo_number} / ${selectedWo.pro_number}`;
      document.getElementById('confirm-seq-info').textContent = `Urutan Pemeriksaan: Cek ke-${selectedWo.next_seq} (${stageFull})`;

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
            <span class="jfn-mono fw-semibold ${colorCls}">${JfnERP.escapeHtml(valDisplay)} (${res.pass ? 'Lulus' : 'Gagal'})</span>
          </div>`;
      }).join('');

      const statusChip = document.getElementById('confirm-status-chip');
      statusChip.className = ev.allPass ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-red';
      statusChip.textContent = ev.allPass ? 'LULUS' : 'TIDAK LULUS';
      document.getElementById('confirm-notes-text').textContent = 'Catatan Temuan: ' + (notesVal || 'Tidak ada catatan temuan');

      window.bootstrap.Modal.getOrCreateInstance(confirmModalEl).show();
    });

    confirmSubmitBtn.addEventListener('click', async () => {
      if (!selectedWo) return;
      const params = stageParams[selectedWo.wo_type] || [];
      const payload = {
        work_order_id: selectedWo.id,
        notes: notesEl.value.trim(),
        parameters: params.map((p) => ({
          qc_parameter_id: p.id,
          value: (paramDrafts[p.id] || {}).value ?? '',
          notes: (paramDrafts[p.id] || {}).notes ?? '',
        })),
      };

      JfnERP.setButtonLoading(confirmSubmitBtn, true, 'Memposting...');
      try {
        const res = await JfnERP.apiFetch(API_POST_URL, {
          method: 'POST',
          domain: 'D4',
          body: payload,
        });

        workOrders = res.work_orders || workOrders;
        recheckQueue = res.recheck_queue || [];
        historyList = res.history_list || [];
        nextQciNumber = res.next_qci_number || nextQciNumber;
        if (res.data && res.data.inspected_at_fmt) {
          currentTimeFmt = res.data.inspected_at_fmt;
        }

        updateSidebarBadge(Number(res.pending_badge_count || 0));
        rebuildWoDropdown(selectedWo.id);
        selectWorkOrderById(selectedWo ? selectedWo.id : 0);
        renderRecheckTable();
        renderHistoryTable();

        window.bootstrap.Modal.getOrCreateInstance(confirmModalEl).hide();
        JfnERP.toast(res.message || 'Hasil inspeksi QC berhasil diposting.', 'success');
        switchTab('history-qci');
      } catch (err) {
        if (err && err.errors && err.errors.notes) {
          notesEl.classList.add('is-invalid');
        }
      } finally {
        JfnERP.setButtonLoading(confirmSubmitBtn, false);
      }
    });

    // Initial render
    if (selectedWo) {
      initParamDraftsForWo(selectedWo);
    }
    updateHeaderFields();
    renderParameterCards();
    evaluateInspection();
    renderRecheckTable();
    renderHistoryTable();
  });
})();
