/**
 * D4 · Quality Control — Inspeksi Retur (IRR)
 */
(function () {
  'use strict';

  const bootEl = document.getElementById('irrBootData');
  if (!bootEl) return;

  let boot = {};
  try {
    boot = JSON.parse(bootEl.textContent || '{}');
  } catch (e) {
    console.error('Gagal membaca data awal IRR:', e);
    return;
  }

  const state = {
    activeTab: boot.activeTab || 'list',
    canManageIrr: Boolean(boot.canManageIrr),
    kpis: boot.kpis || {},
    rows: Array.isArray(boot.rows) ? boot.rows : [],
    finalIrParameters: Array.isArray(boot.finalIrParameters) ? boot.finalIrParameters : [],
    selectedReturnId: Number(boot.selectedReturnId || 0),
    stageFilter: 'all',
    page: 1,
    perPage: 10,
    urls: boot.urls || {},
    finalIrValues: {},
    finalIrSummary: {},
  };

  const I18N = window.IRR_I18N || {};
  function t(key, fallback, vars) {
    let str = typeof I18N[key] === 'string' && I18N[key] !== '' ? I18N[key] : fallback;
    if (vars && typeof vars === 'object') {
      Object.keys(vars).forEach((k) => {
        str = str.replaceAll(`{${k}}`, String(vars[k]));
      });
    }
    return str;
  }

  function initDefaultFinalIr() {
    state.finalIrValues = {};
    state.finalIrSummary = {};
    state.finalIrParameters.forEach((fp) => {
      if (!fp || !fp.code) return;
      const passLabel = fp.pass_label || t('passDefault', 'Lulus');
      if (fp.data_type === 'BOOLEAN_STATUS') {
        state.finalIrValues[fp.code] = passLabel;
        state.finalIrSummary[fp.code] = `${fp.name || fp.code}: ${passLabel}`;
      } else {
        const defVal = fp.min_value !== null ? Number(fp.min_value) : 0;
        const valStr = defVal.toFixed(2);
        state.finalIrValues[fp.code] = valStr;
        state.finalIrSummary[fp.code] = `${fp.name || fp.code}: ${valStr}`;
      }
    });
  }
  initDefaultFinalIr();

  // DOM References
  const tabBtns = document.querySelectorAll('[data-irr-tab]');
  const tabPanels = document.querySelectorAll('[data-irr-panel]');
  const kpiTotalReturns = document.getElementById('kpiTotalReturns');
  const kpiPendingStage1 = document.getElementById('kpiPendingStage1');
  const kpiReadyStage2 = document.getElementById('kpiReadyStage2');
  const kpiCompletedIrr = document.getElementById('kpiCompletedIrr');
  const tabStage1Badge = document.getElementById('tabStage1Badge');
  const tabStage2Badge = document.getElementById('tabStage2Badge');

  // List & Filter
  const filterSearch = document.getElementById('irrFilterSearch');
  const filterStatus = document.getElementById('irrFilterStatus');
  const filterDisposition = document.getElementById('irrFilterDisposition');
  const btnResetFilter = document.getElementById('btnResetIrrFilter');
  const tableBody = document.getElementById('irrTableBody');
  const tableCount = document.getElementById('irrTableCount');
  const paginationEl = document.getElementById('irrPagination');

  // Stage 1
  const t1Empty = document.getElementById('irrStage1Empty');
  const t1Container = document.getElementById('irrStage1FormContainer');
  const t1ReturnDisplay = document.getElementById('t1ReturnDisplay');
  const t1IrNumber = document.getElementById('t1IrNumber');
  const t1ReturnStatus = document.getElementById('t1ReturnStatus');
  const t1SkuBadge = document.getElementById('t1SkuBadge');
  const t1ClaimNotesBox = document.getElementById('t1ClaimNotesBox');
  const t1ParamsGrid = document.getElementById('t1ParamsGrid');
  const t1Notes = document.getElementById('t1Notes');
  const t1ReadOnlyNotice = document.getElementById('t1ReadOnlyNotice');
  const btnT1Reject = document.getElementById('btnT1Reject');
  const btnT1Approve = document.getElementById('btnT1Approve');

  // Stage 2
  const t2LockBanner = document.getElementById('irrStage2LockBanner');
  const t2Wrapper = document.getElementById('irrStage2Wrapper');
  const t2IrrNumber = document.getElementById('t2IrrNumber');
  const t2ReturnDisplay = document.getElementById('t2ReturnDisplay');
  const t2RrNumber = document.getElementById('t2RrNumber');
  const t2SkuSummary = document.getElementById('t2SkuSummary');
  const t2RrStatusBadge = document.getElementById('t2RrStatusBadge');
  const t2DefectClass = document.getElementById('t2DefectClass');
  const t2PhysNotes = document.getElementById('t2PhysNotes');
  const t2BatchNumber = document.getElementById('t2BatchNumber');
  const t2DispositionAction = document.getElementById('t2DispositionAction');
  const t2QtyDisposed = document.getElementById('t2QtyDisposed');
  const t2QtyUnit = document.getElementById('t2QtyUnit');
  const t2DispositionNotes = document.getElementById('t2DispositionNotes');
  const t2DispositionNotesGroup = document.getElementById('t2DispositionNotesGroup');
  const btnSubmitIrr = document.getElementById('btnSubmitIrr');

  // Modals
  const detailModalEl = document.getElementById('irrDetailModal');
  const detailModalTitle = document.getElementById('irrDetailModalTitle');
  const detailModalBody = document.getElementById('irrDetailModalBody');
  const detailPrintBtn = document.getElementById('irrDetailPrintBtn');
  const confirmModalEl = document.getElementById('irrConfirmModal');
  const confirmTitle = document.getElementById('irrConfirmTitle');
  const confirmBody = document.getElementById('irrConfirmBody');
  const btnConfirmProceed = document.getElementById('btnIrrConfirmProceed');
  let pendingAction = null;

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatNumber(val, decimals = 0) {
    const num = Number(val || 0);
    return num.toLocaleString('id-ID', {
      minimumFractionDigits: decimals,
      maximumFractionDigits: decimals,
    });
  }

  function formatDateTime(val) {
    if (!val) return '-';
    if (window.JfnERP && typeof window.JfnERP.formatDateTimeWib === 'function') {
      return window.JfnERP.formatDateTimeWib(val, false);
    }
    const d = new Date(val);
    if (Number.isNaN(d.getTime())) return String(val);
    return d.toLocaleString('id-ID', {
      timeZone: 'Asia/Jakarta',
      day: '2-digit',
      month: '2-digit',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  }

  function showToast(message, variant = 'success') {
    if (window.JfnERP && typeof window.JfnERP.toast === 'function') {
      window.JfnERP.toast(message, variant);
    } else if (window.JfnERP && typeof window.JfnERP.showToast === 'function') {
      window.JfnERP.showToast(message, variant);
    } else {
      alert(message);
    }
  }

  function openConfirmModal(title, html, onProceed) {
    confirmTitle.textContent = title;
    confirmBody.innerHTML = html;
    pendingAction = onProceed;
    if (window.bootstrap && confirmModalEl) {
      window.bootstrap.Modal.getOrCreateInstance(confirmModalEl).show();
    } else if (confirm(title)) {
      onProceed();
    }
  }

  if (btnConfirmProceed) {
    btnConfirmProceed.addEventListener('click', () => {
      btnConfirmProceed.blur();
      if (window.bootstrap && confirmModalEl) {
        window.bootstrap.Modal.getOrCreateInstance(confirmModalEl).hide();
      }
      if (typeof pendingAction === 'function') {
        const fn = pendingAction;
        pendingAction = null;
        fn();
      }
    });
  }

  function switchTab(tabKey) {
    state.activeTab = tabKey;
    tabBtns.forEach((btn) => {
      const isAct = btn.getAttribute('data-irr-tab') === tabKey;
      btn.classList.toggle('is-active', isAct);
      btn.setAttribute('aria-selected', isAct ? 'true' : 'false');
    });
    tabPanels.forEach((panel) => {
      const isAct = panel.getAttribute('data-irr-panel') === tabKey;
      panel.hidden = !isAct;
      panel.classList.toggle('d-none', !isAct);
    });

    if (tabKey === 'stage1') {
      populateStage1Form();
    } else if (tabKey === 'stage2') {
      populateStage2Form();
    }
  }

  tabBtns.forEach((btn) => {
    btn.addEventListener('click', () => switchTab(btn.getAttribute('data-irr-tab')));
  });

  document.querySelectorAll('[data-goto-list]').forEach((btn) => {
    btn.addEventListener('click', () => switchTab('list'));
  });

  function getRowById(id) {
    return state.rows.find((r) => Number(r.sales_return_id) === Number(id)) || null;
  }

  function renderKpis() {
    if (kpiTotalReturns) kpiTotalReturns.textContent = formatNumber(state.kpis.total_returns || 0);
    if (kpiPendingStage1) kpiPendingStage1.textContent = formatNumber(state.kpis.pending_stage1 || 0);
    if (kpiReadyStage2) kpiReadyStage2.textContent = formatNumber(state.kpis.ready_stage2 || 0);
    if (kpiCompletedIrr) kpiCompletedIrr.textContent = formatNumber(state.kpis.completed_irr || 0);

    if (tabStage1Badge) {
      const c1 = Number(state.kpis.pending_stage1 || 0);
      tabStage1Badge.textContent = String(c1);
      tabStage1Badge.hidden = c1 <= 0;
    }
    if (tabStage2Badge) {
      const c2 = Number(state.kpis.ready_stage2 || 0);
      tabStage2Badge.textContent = String(c2);
      tabStage2Badge.hidden = c2 <= 0;
    }
  }

  function renderStatusChip(status) {
    if (status === 'Pending QC') return `<span class="jfn-chip-warning">${escapeHtml(t('statusPendingQcShort', 'Menunggu QC'))}</span>`;
    if (status === 'Verified Defect') return `<span class="jfn-chip-info">${escapeHtml(t('statusVerifiedDefect', 'Cacat Terverifikasi'))}</span>`;
    if (status === 'Approved') return `<span class="jfn-chip-info">${escapeHtml(t('statusApproved', 'Disetujui'))}</span>`;
    if (status === 'Replacement In Progress') return `<span class="jfn-chip-warning">${escapeHtml(t('statusReplacement', 'Penggantian Berjalan'))}</span>`;
    if (status === 'Completed') return `<span class="jfn-chip-success">${escapeHtml(t('statusCompleted', 'Selesai'))}</span>`;
    if (status === 'Cancelled') return `<span class="jfn-chip-danger">${escapeHtml(t('statusCancelled', 'Dibatalkan'))}</span>`;
    return `<span class="jfn-chip-neutral">${escapeHtml(status)}</span>`;
  }

  function renderListTable() {
    const q = (filterSearch ? filterSearch.value : '').trim().toLowerCase();
    const statusF = filterStatus ? filterStatus.value : '';
    const dispF = filterDisposition ? filterDisposition.value : '';

    const filtered = state.rows.filter((r) => {
      if (state.stageFilter === 'tahap1' && r.stage_key !== 'tahap1') return false;
      if (state.stageFilter === 'tahap2' && r.stage_key === 'tahap1') return false;
      if (statusF && r.status !== statusF) return false;
      if (dispF && r.disposition_code !== dispF) return false;
      if (q) {
        const hay = [
          r.return_number,
          r.return_inspection ? r.return_inspection.ir_return_number : '',
          r.customer_name,
          r.item_code,
          r.item_name,
          r.return_receipt ? r.return_receipt.rr_number : '',
        ]
          .join(' ')
          .toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const total = filtered.length;
    const totalPages = Math.max(1, Math.ceil(total / state.perPage));
    if (state.page > totalPages) state.page = totalPages;
    const startIdx = (state.page - 1) * state.perPage;
    const pageRows = filtered.slice(startIdx, startIdx + state.perPage);

    if (tableCount) {
      tableCount.textContent = t('countFormat', 'Menampilkan {shown} dari {total} retur', {
        shown: pageRows.length,
        total,
      });
    }

    if (pageRows.length === 0) {
      tableBody.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-4">${escapeHtml(t('listEmpty', 'Tidak ada dokumen retur yang sesuai filter.'))}</td></tr>`;
      if (paginationEl) paginationEl.innerHTML = '';
      return;
    }

    tableBody.innerHTML = pageRows
      .map((r) => {
        const irr = r.return_inspection;

        const irrCell = irr
          ? `<span class="jfn-doc-pill jfn-doc-ir">${escapeHtml(irr.ir_return_number)}</span>`
          : (r.stage2_editable
              ? `<span class="jfn-chip jfn-chip-amber">${escapeHtml(t('chipReadyInput', 'Siap Input'))}</span>`
              : '<span class="text-muted small">-</span>');

        const dispLabel = r.disposition_code === 'DIJUAL_KEMBALI'
          ? `<span class="jfn-chip jfn-chip-green">${escapeHtml(t('chipSellable', 'Layak Jual Reject'))}</span>`
          : (r.disposition_code === 'TIDAK_LAYAK_JUAL'
              ? `<span class="jfn-chip jfn-chip-red">${escapeHtml(t('chipNotSellable', 'Tidak Layak Jual'))}</span>`
              : '<span class="text-muted small">-</span>');

        let actionBtn = '';
        if (r.status === 'Pending QC') {
          actionBtn = `<button type="button" class="btn-jfn-primary btn-sm" data-open-stage1="${r.sales_return_id}">${escapeHtml(t('btnVerify', 'Verifikasi'))}</button>`;
        } else if (r.stage2_editable) {
          actionBtn = `<button type="button" class="btn-jfn-primary btn-sm" data-open-stage2="${r.sales_return_id}">${escapeHtml(t('btnInputIrr', 'Input IRR'))}</button>`;
        } else if (irr) {
          actionBtn = `<button type="button" class="btn-jfn-secondary btn-sm" data-open-detail="${r.sales_return_id}">${escapeHtml(t('btnDetail', 'Detail'))}</button>`;
        } else {
          actionBtn = `<button type="button" class="btn-jfn-secondary btn-sm" data-open-stage2="${r.sales_return_id}">${escapeHtml(t('btnView', 'Lihat'))}</button>`;
        }

        return `
          <tr class="irr-row-clickable" data-row-id="${r.sales_return_id}">
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-pro">${escapeHtml(r.return_number)}</span></td>
            <td class="jfn-nowrap">${irrCell}</td>
            <td class="jfn-nowrap fw-semibold text-dark">${escapeHtml(r.customer_name)}</td>
            <td class="fw-medium text-dark text-truncate" style="max-width:220px;" title="${escapeHtml(r.item_name)}">${escapeHtml(r.item_name)}</td>
            <td class="text-end jfn-nowrap jfn-mono fw-semibold">${formatNumber(r.qty_return_total, 0)} <span class="text-muted fw-normal">${escapeHtml(r.unit_code)}</span></td>
            <td class="jfn-nowrap">${dispLabel}</td>
            <td class="jfn-nowrap">${renderStatusChip(r.status)}</td>
            <td class="text-end jfn-nowrap">${actionBtn}</td>
          </tr>
        `;
      })
      .join('');

    tableBody.querySelectorAll('[data-open-stage1]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        state.selectedReturnId = Number(btn.getAttribute('data-open-stage1'));
        switchTab('stage1');
      });
    });

    tableBody.querySelectorAll('[data-open-stage2]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        state.selectedReturnId = Number(btn.getAttribute('data-open-stage2'));
        switchTab('stage2');
      });
    });

    tableBody.querySelectorAll('[data-open-detail]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        openDetailModal(Number(btn.getAttribute('data-open-detail')));
      });
    });

    tableBody.querySelectorAll('[data-row-id]').forEach((tr) => {
      tr.addEventListener('click', () => {
        const id = Number(tr.getAttribute('data-row-id'));
        const row = getRowById(id);
        if (!row) return;
        state.selectedReturnId = id;
        if (row.return_inspection) {
          openDetailModal(id);
        } else if (row.status === 'Pending QC') {
          switchTab('stage1');
        } else {
          switchTab('stage2');
        }
      });
    });

    renderPagination(totalPages);
  }

  function renderPagination(totalPages) {
    if (!paginationEl) return;
    if (totalPages <= 1) {
      paginationEl.innerHTML = '';
      return;
    }
    let html = `<div class="small text-muted">${escapeHtml(t('pageInfo', 'Halaman {page} dari {total}', { page: state.page, total: totalPages }))}</div><div class="d-flex gap-1">`;
    for (let p = 1; p <= totalPages; p++) {
      const cls = p === state.page ? 'btn-jfn-primary btn-sm' : 'btn-jfn-secondary btn-sm';
      html += `<button type="button" class="${cls}" data-irr-page="${p}">${p}</button>`;
    }
    html += '</div>';
    paginationEl.innerHTML = html;
    paginationEl.querySelectorAll('[data-irr-page]').forEach((btn) => {
      btn.addEventListener('click', () => {
        state.page = Number(btn.getAttribute('data-irr-page'));
        renderListTable();
      });
    });
  }

  document.querySelectorAll('[data-irr-stage-filter]').forEach((btn) => {
    btn.addEventListener('click', () => {
      state.stageFilter = btn.getAttribute('data-irr-stage-filter') || 'all';
      state.page = 1;
      document.querySelectorAll('[data-irr-stage-filter]').forEach((b) => {
        const act = b === btn;
        b.classList.toggle('btn-jfn-primary', act);
        b.classList.toggle('btn-jfn-secondary', !act);
      });
      renderListTable();
    });
  });

  if (filterSearch) filterSearch.addEventListener('input', () => { state.page = 1; renderListTable(); });
  if (filterStatus) filterStatus.addEventListener('change', () => { state.page = 1; renderListTable(); });
  if (filterDisposition) filterDisposition.addEventListener('change', () => { state.page = 1; renderListTable(); });
  if (btnResetFilter) {
    btnResetFilter.addEventListener('click', () => {
      if (filterSearch) filterSearch.value = '';
      if (filterStatus) filterStatus.value = '';
      if (filterDisposition) filterDisposition.value = '';
      state.stageFilter = 'all';
      state.page = 1;
      document.querySelectorAll('[data-irr-stage-filter]').forEach((b) => {
        const act = b.getAttribute('data-irr-stage-filter') === 'all';
        b.classList.toggle('btn-jfn-primary', act);
        b.classList.toggle('btn-jfn-secondary', !act);
      });
      renderListTable();
    });
  }

  // ==================== STAGE 1 ====================
  function populateStage1Form() {
    if (state.rows.length === 0) {
      if (t1Empty) t1Empty.hidden = false;
      if (t1Container) t1Container.hidden = true;
      return;
    }

    if (t1Empty) t1Empty.hidden = true;
    if (t1Container) t1Container.hidden = false;

    if (!getRowById(state.selectedReturnId)) {
      const pending = state.rows.find((r) => r.status === 'Pending QC');
      state.selectedReturnId = pending ? Number(pending.sales_return_id) : Number(state.rows[0].sales_return_id);
    }

    const row = getRowById(state.selectedReturnId);
    if (!row) return;

    if (t1ReturnDisplay) {
      t1ReturnDisplay.value = `${row.return_number} — ${row.customer_name}`;
    }

    const hist = row.historical_ir;
    if (t1IrNumber) t1IrNumber.value = hist ? hist.ir_number : t('noIrRef', 'Belum ada referensi IR');
    if (t1ReturnStatus) t1ReturnStatus.value = row.status;
    if (t1SkuBadge) t1SkuBadge.textContent = `${row.item_code} · ${row.item_name} (${formatNumber(row.qty_return_total, 0)} ${row.unit_code})`;
    if (t1ClaimNotesBox) {
      t1ClaimNotesBox.innerHTML = `<strong>${escapeHtml(t('claimPrefix', 'Keluhan / Alasan Retur Pelanggan:'))}</strong> ${escapeHtml(row.claim_notes || '-')} · <strong>${escapeHtml(t('originDo', 'DO Asal:'))}</strong> ${escapeHtml(row.do_number)}`;
    }

    if (t1ParamsGrid) {
      const params = hist && Array.isArray(hist.parameters) ? hist.parameters : [];
      if (params.length === 0) {
        t1ParamsGrid.innerHTML = `<div class="col-12 text-muted small">${escapeHtml(t('noHistParams', 'Tidak ada rincian parameter IR historis yang tertaut.'))}</div>`;
      } else {
        t1ParamsGrid.innerHTML = params
          .map((p) => {
            const cls = p.is_passed ? 'text-success' : 'text-danger';
            const pName = p.param_name || p.parameter_name || p.param_code || t('paramFallback', 'Parameter');
            const valPart = p.measured_value ? `${escapeHtml(p.measured_value)} ${escapeHtml(p.unit_label || '')} ` : '';
            return `
              <div class="col-md-4">
                <div class="p-3 bg-white border rounded-3 h-100">
                  <div class="small text-muted">${escapeHtml(pName)}</div>
                  <div class="fw-bold ${cls} mt-1">${valPart}(${escapeHtml(p.result_label)})</div>
                </div>
              </div>
            `;
          })
          .join('');
      }
    }

    const isPending = row.status === 'Pending QC';
    if (t1Notes) {
      t1Notes.value = isPending ? '' : (row.qc_verification_notes || '');
      t1Notes.readOnly = !isPending || !state.canManageIrr;
    }
    if (t1ReadOnlyNotice) t1ReadOnlyNotice.hidden = isPending;
    if (btnT1Reject) btnT1Reject.disabled = !isPending || !state.canManageIrr;
    if (btnT1Approve) btnT1Approve.disabled = !isPending || !state.canManageIrr;
  }

  function submitStage1(decision) {
    const row = getRowById(state.selectedReturnId);
    if (!row) return;
    const notes = t1Notes ? t1Notes.value.trim() : '';
    if (!notes) {
      showToast(t('toastS1NoteReq', 'Catatan verifikasi QC wajib diisi.'), 'warning');
      if (t1Notes) t1Notes.focus();
      return;
    }

    const label = decision === 'APPROVE'
      ? t('s1ApproveLabel', 'Setujui Penarikan Barang (Verified Defect)')
      : t('s1RejectLabel', 'Tolak Klaim Retur (Cancelled)');

    openConfirmModal(
      t('s1ConfirmTitle', 'Konfirmasi Verifikasi Tahap 1'),
      `<p class="mb-2">${escapeHtml(t('s1ConfirmIntro', 'Anda akan menetapkan keputusan {decision} untuk {ret} ({cust}).', {
        decision: label,
        ret: row.return_number,
        cust: row.customer_name,
      }))}</p>
       <div class="small text-muted">${escapeHtml(t('notePrefix', 'Catatan:'))} ${escapeHtml(notes)}</div>`,
      async () => {
        const url = (state.urls.verifyStage1 || '').replace('__ID__', String(row.sales_return_id));
        try {
          const res = await window.JfnERP.apiFetch(url, {
            method: 'POST',
            body: JSON.stringify({
              decision,
              qc_verification_notes: notes,
              ir_evidence_id: row.ir_evidence_id || null,
            }),
          });
          if (res.dashboard) {
            state.kpis = res.dashboard.kpis || state.kpis;
            state.rows = Array.isArray(res.dashboard.rows) ? res.dashboard.rows : state.rows;
          }
          renderKpis();
          renderListTable();
          switchTab('list');
          showToast(res.message || t('s1Saved', 'Verifikasi Tahap 1 berhasil disimpan.'), 'success');
        } catch (err) {
          showToast(err.message || t('s1Failed', 'Gagal menyimpan verifikasi Tahap 1.'), 'danger');
        }
      }
    );
  }

  if (btnT1Reject) btnT1Reject.addEventListener('click', () => submitStage1('REJECT'));
  if (btnT1Approve) btnT1Approve.addEventListener('click', () => submitStage1('APPROVE'));

  // ==================== STAGE 2 (READ-ONLY IF STAGE 1 NOT DONE) ====================
  function setStage2ReadOnly(isLocked, lockMessage = '') {
    if (t2LockBanner) {
      t2LockBanner.hidden = !isLocked;
      t2LockBanner.innerHTML = lockMessage;
    }
    if (t2Wrapper) {
      t2Wrapper.classList.toggle('irr-stage2-locked', isLocked);
    }

    document.querySelectorAll('[data-irr-toggle]').forEach((btn) => { btn.disabled = isLocked; });
    document.querySelectorAll('[data-irr-num]').forEach((inp) => { inp.disabled = isLocked; });

    if (t2DefectClass) t2DefectClass.disabled = isLocked;
    if (t2PhysNotes) t2PhysNotes.readOnly = isLocked;
    if (t2DispositionAction) t2DispositionAction.disabled = isLocked;
    if (t2QtyDisposed) t2QtyDisposed.readOnly = isLocked;
    if (t2DispositionNotes) t2DispositionNotes.readOnly = isLocked;
    if (btnSubmitIrr) btnSubmitIrr.disabled = isLocked || !state.canManageIrr;
  }

  function populateStage2Form() {
    if (state.rows.length === 0) {
      setStage2ReadOnly(true, escapeHtml(t('s2EmptyLock', 'Belum ada dokumen retur. Form Tahap 2 dalam mode baca saja.')));
      return;
    }

    if (!getRowById(state.selectedReturnId)) {
      const ready = state.rows.find((r) => r.stage2_editable);
      state.selectedReturnId = ready ? Number(ready.sales_return_id) : Number(state.rows[0].sales_return_id);
    }

    const row = getRowById(state.selectedReturnId);
    if (!row) return;

    if (t2ReturnDisplay) {
      t2ReturnDisplay.value = `${row.return_number} — ${row.customer_name}`;
    }

    const rr = row.return_receipt;
    const irr = row.return_inspection;
    const disp = row.reject_disposition;
    const rrFirstItem = rr && Array.isArray(rr.items) && rr.items[0] ? rr.items[0] : null;

    if (t2IrrNumber) t2IrrNumber.value = irr ? irr.ir_return_number : t('irrNoAuto', 'Otomatis (IRR-YYYYMM-XXXX)');
    if (t2RrNumber) t2RrNumber.value = rr ? rr.rr_number : t('noRr', 'Belum ada Return Receipt');
    if (t2SkuSummary) {
      const qtyTxt = rrFirstItem ? formatNumber(rrFirstItem.qty_received, 0) : formatNumber(row.qty_return_total, 0);
      t2SkuSummary.textContent = `${row.item_code} · ${row.item_name} (${qtyTxt} ${row.unit_code})`;
    }
    if (t2RrStatusBadge) {
      if (irr) {
        t2RrStatusBadge.textContent = t('rrChipIssued', 'IRR Sudah Terbit');
        t2RrStatusBadge.className = 'jfn-chip-success';
      } else if (rr) {
        t2RrStatusBadge.textContent = t('rrChipReceived', 'Diterima WH-DEFECT');
        t2RrStatusBadge.className = 'jfn-chip-success';
      } else {
        t2RrStatusBadge.textContent = t('rrChipWaiting', 'Belum Diterima Gudang');
        t2RrStatusBadge.className = 'jfn-chip-warning';
      }
    }

    if (t2BatchNumber) t2BatchNumber.value = rrFirstItem ? (rrFirstItem.batch_number || '-') : '-';
    if (t2QtyUnit) t2QtyUnit.textContent = row.unit_code || 'PCS';
    if (t2QtyDisposed) {
      const qtyMax = rrFirstItem ? Number(rrFirstItem.qty_received || 0) : Number(row.qty_return_total || 0);
      t2QtyDisposed.max = String(qtyMax);
      t2QtyDisposed.value = disp ? String(Number(disp.qty_disposed || 0)) : String(qtyMax);
    }

    if (irr) {
      if (t2DefectClass) t2DefectClass.value = irr.defect_classification || '';
      if (t2PhysNotes) t2PhysNotes.value = irr.physical_condition_notes || '';
      if (t2DispositionAction) t2DispositionAction.value = disp ? 'DIJUAL_KEMBALI' : 'NONE';
      if (t2DispositionNotes) t2DispositionNotes.value = disp ? (disp.disposition_notes || '') : '';
    } else {
      initDefaultFinalIr();
      document.querySelectorAll('[data-irr-toggle]').forEach((btn) => {
        const isPass = btn.getAttribute('data-is-pass') === '1';
        btn.classList.toggle('is-pass', isPass);
        btn.classList.remove('is-fail');
      });
      document.querySelectorAll('[data-irr-num]').forEach((inp) => {
        const minStr = inp.getAttribute('data-min');
        inp.value = minStr !== '' ? Number(minStr).toFixed(2) : '0.00';
        evaluateNumericParam(inp);
      });
      if (t2PhysNotes) t2PhysNotes.value = '';
      if (t2DispositionAction) t2DispositionAction.value = 'DIJUAL_KEMBALI';
      if (t2DispositionNotes) t2DispositionNotes.value = '';
    }

    toggleDispositionNotes();

    // Kunci Form Tahap 2 menjadi Read-Only bila Tahap 1 belum dilakukan atau prasyarat belum terpenuhi
    if (!row.stage1_completed) {
      setStage2ReadOnly(
        true,
        escapeHtml(t('s2LockNoS1', 'Mode Baca Saja (Read-Only): Tahap 1 (Verifikasi IR Historis) belum dilakukan untuk dokumen retur ini. Selesaikan Tahap 1 terlebih dahulu.'))
      );
    } else if (row.status === 'Cancelled') {
      setStage2ReadOnly(
        true,
        escapeHtml(t('s2LockCancelled', 'Mode Baca Saja (Read-Only): Klaim retur telah ditolak pada Tahap 1 (Status: Cancelled).'))
      );
    } else if (irr) {
      setStage2ReadOnly(
        true,
        escapeHtml(t('s2LockIssued', 'Mode Baca Saja (Read-Only): Dokumen IRR {irr} sudah diterbitkan.', { irr: irr.ir_return_number }))
      );
    } else if (!rr) {
      setStage2ReadOnly(
        true,
        escapeHtml(t('s2LockNoRr', 'Mode Baca Saja (Read-Only): Barang fisik retur belum diterima oleh Gudang Cacat (Return Receipt belum diposting).'))
      );
    } else {
      setStage2ReadOnly(false, '');
    }
  }

  function toggleDispositionNotes() {
    if (!t2DispositionAction || !t2DispositionNotesGroup) return;
    const isSellable = t2DispositionAction.value === 'DIJUAL_KEMBALI';
    t2DispositionNotesGroup.hidden = !isSellable;
    if (t2QtyDisposed) t2QtyDisposed.disabled = t2DispositionAction.disabled || !isSellable;
  }
  if (t2DispositionAction) t2DispositionAction.addEventListener('change', toggleDispositionNotes);

  function evaluateNumericParam(inp) {
    const code = inp.getAttribute('data-irr-num');
    const label = inp.getAttribute('data-label') || code;
    const dtype = inp.getAttribute('data-dtype');
    const minStr = inp.getAttribute('data-min');
    const maxStr = inp.getAttribute('data-max');
    const unit = inp.getAttribute('data-unit') || '';
    const passLabel = inp.getAttribute('data-pass-label') || t('stdPass', 'Memenuhi Standar');
    const failLabel = inp.getAttribute('data-fail-label') || t('stdFail', 'Di Bawah Standar');
    const val = Number(inp.value);

    let passed = !Number.isNaN(val) && val > 0;
    if (passed && dtype === 'NUMERIC_MIN' && minStr !== '') passed = val >= Number(minStr);
    else if (passed && dtype === 'NUMERIC_MAX' && maxStr !== '') passed = val <= Number(maxStr);
    else if (passed && dtype === 'NUMERIC_RANGE') {
      if (minStr !== '' && val < Number(minStr)) passed = false;
      if (maxStr !== '' && val > Number(maxStr)) passed = false;
    }

    state.finalIrValues[code] = inp.value;
    state.finalIrSummary[code] = `${label}: ${inp.value}${unit ? ' ' + unit : ''} (${passed ? passLabel : failLabel})`;

    const badge = document.querySelector(`[data-irr-num-badge="${code}"]`);
    if (badge) {
      badge.textContent = passed ? passLabel : failLabel;
      badge.className = passed ? 'jfn-chip-success' : 'jfn-chip-danger';
    }
  }

  document.querySelectorAll('[data-irr-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (btn.disabled) return;
      const code = btn.getAttribute('data-irr-toggle');
      const val = btn.getAttribute('data-value');
      const isPass = btn.getAttribute('data-is-pass') === '1';
      state.finalIrValues[code] = val;
      state.finalIrSummary[code] = `${btn.getAttribute('data-label')}: ${val}`;

      document.querySelectorAll(`[data-irr-toggle="${code}"]`).forEach((s) => {
        s.classList.remove('is-pass', 'is-fail');
      });
      btn.classList.add(isPass ? 'is-pass' : 'is-fail');
    });
  });

  document.querySelectorAll('[data-irr-num]').forEach((inp) => {
    inp.addEventListener('input', () => evaluateNumericParam(inp));
  });

  if (btnSubmitIrr) {
    btnSubmitIrr.addEventListener('click', () => {
      const row = getRowById(state.selectedReturnId);
      if (!row || !row.stage2_editable) return;

      const rr = row.return_receipt;
      const rrFirstItem = rr && Array.isArray(rr.items) && rr.items[0] ? rr.items[0] : null;
      const defectClass = t2DefectClass ? t2DefectClass.value.trim() : '';
      const physNotes = t2PhysNotes ? t2PhysNotes.value.trim() : '';
      const dispAction = t2DispositionAction ? t2DispositionAction.value : 'NONE';
      const qtyDisp = t2QtyDisposed ? Number(t2QtyDisposed.value || 0) : 0;

      if (!defectClass || !physNotes) {
        showToast(t('toastS2Req', 'Klasifikasi kerusakan dan catatan kondisi fisik wajib diisi.'), 'warning');
        if (t2PhysNotes) t2PhysNotes.focus();
        return;
      }

      const dispLabel = dispAction === 'DIJUAL_KEMBALI'
        ? t('dispResellSummary', 'Layak Jual Reject (DIJUAL_KEMBALI · {qty} {unit})', { qty: formatNumber(qtyDisp, 0), unit: row.unit_code })
        : t('dispNoneSummary', 'Tidak Layak Jual / Tanpa Disposisi Jual');

      openConfirmModal(
        t('s2ConfirmTitle', 'Konfirmasi Simpan Inspeksi Retur (IRR)'),
        `<p class="mb-2">${escapeHtml(t('s2ConfirmIntro', 'Anda akan menerbitkan IRR untuk {ret} ({rr}):', { ret: row.return_number, rr: rr.rr_number }))}</p>
         <ul class="mb-2 ps-3">
           <li>${escapeHtml(t('s2ConfirmClass', 'Klasifikasi:'))} <strong>${escapeHtml(defectClass)}</strong></li>
           <li>${escapeHtml(t('s2ConfirmDisp', 'Disposisi:'))} <strong>${escapeHtml(dispLabel)}</strong></li>
         </ul>`,
        async () => {
          try {
            const res = await window.JfnERP.apiFetch(state.urls.storeIrr, {
              method: 'POST',
              body: JSON.stringify({
                sales_return_id: row.sales_return_id,
                return_receipt_id: rr.return_receipt_id,
                final_ir_values: state.finalIrValues,
                defect_classification: defectClass,
                physical_condition_notes: physNotes,
                disposition_action: dispAction,
                batch_id: rrFirstItem ? rrFirstItem.batch_id : 0,
                qty_disposed: qtyDisp,
                disposition_notes: t2DispositionNotes ? t2DispositionNotes.value.trim() : '',
              }),
            });
            if (res.dashboard) {
              state.kpis = res.dashboard.kpis || state.kpis;
              state.rows = Array.isArray(res.dashboard.rows) ? res.dashboard.rows : state.rows;
            }
            renderKpis();
            renderListTable();
            switchTab('list');
            showToast(res.message || t('s2Saved', 'Inspeksi Retur (IRR) berhasil disimpan.'), 'success');
          } catch (err) {
            showToast(err.message || t('s2Failed', 'Gagal menyimpan Inspeksi Retur.'), 'danger');
          }
        }
      );
    });
  }

  function openDetailModal(salesReturnId) {
    const row = getRowById(salesReturnId);
    if (!row || !detailModalBody || !detailModalTitle) return;
    const irr = row.return_inspection;
    const rr = row.return_receipt;
    const disp = row.reject_disposition;

    detailModalTitle.textContent = t('detailTitle', 'Detail {doc}', { doc: irr ? irr.ir_return_number : row.return_number });
    if (detailPrintBtn && state.urls.printBase) {
      detailPrintBtn.href = state.urls.printBase.replace('__ID__', String(salesReturnId));
    }
    detailModalBody.innerHTML = `
      <div class="row g-3 mb-3">
        <div class="col-md-6">
          <div class="p-3 border rounded-3">
            <div class="small text-muted">${escapeHtml(t('detailReturnDoc', 'Dokumen Retur'))}</div>
            <div class="fw-bold font-monospace">${escapeHtml(row.return_number)}</div>
            <div class="small">${escapeHtml(row.customer_name)} · ${escapeHtml(row.item_name)}</div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="p-3 border rounded-3">
            <div class="small text-muted">${escapeHtml(t('detailRrStatus', 'Tanda Terima & Status'))}</div>
            <div class="fw-bold font-monospace">${escapeHtml(rr ? rr.rr_number : '-')}</div>
            <div class="mt-1">${renderStatusChip(row.status)}</div>
          </div>
        </div>
      </div>
      ${irr ? `
        <div class="p-3 border rounded-3 mb-3">
          <div class="small text-muted">${escapeHtml(t('detailDefectClass', 'Klasifikasi Kerusakan'))}</div>
          <div class="fw-bold text-dark mb-2">${escapeHtml(irr.defect_classification)}</div>
          <div class="small text-muted">${escapeHtml(t('detailPhysNotes', 'Catatan Kondisi Fisik & Parameter FINAL_IR'))}</div>
          <div class="small text-dark">${escapeHtml(irr.physical_condition_notes)}</div>
          <div class="small text-muted mt-2">${escapeHtml(t('detailInspector', 'Inspektur:'))} ${escapeHtml(irr.inspector_name || '-')} · ${escapeHtml(formatDateTime(irr.inspected_at))}</div>
        </div>
      ` : ''}
      <div class="p-3 border rounded-3">
        <div class="small text-muted">${escapeHtml(t('detailDisposition', 'Disposisi Gudang Cacat (WH-DEFECT)'))}</div>
        <div class="fw-bold">${escapeHtml(row.disposition_label)}</div>
        ${disp ? `<div class="small text-muted mt-1">${escapeHtml(t('detailBatch', 'Batch:'))} <span class="font-monospace">${escapeHtml(disp.batch_number || '-')}</span> · ${escapeHtml(t('detailQty', 'Qty:'))} <strong>${formatNumber(disp.qty_disposed, 0)} ${escapeHtml(row.unit_code)}</strong> · ${escapeHtml(disp.disposition_notes || '')}</div>` : ''}
      </div>
    `;

    if (window.bootstrap && detailModalEl) {
      window.bootstrap.Modal.getOrCreateInstance(detailModalEl).show();
    }
  }

  // Initial Render
  renderKpis();
  renderListTable();
  if (state.activeTab === 'stage1') populateStage1Form();
  if (state.activeTab === 'stage2') populateStage2Form();
})();
