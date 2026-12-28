/**
 * D4 · Logistics — Surat Jalan / Delivery Order (DO)
 */
(function () {
  'use strict';

  const bootEl = document.getElementById('doBootData');
  if (!bootEl) return;

  let boot = {};
  try {
    boot = JSON.parse(bootEl.textContent || '{}');
  } catch (e) {
    console.error('Gagal membaca data awal DO:', e);
    return;
  }

  const state = {
    activeTab: boot.activeTab || 'list',
    canManageDo: Boolean(boot.canManageDo),
    kpis: boot.kpis || {},
    doList: Array.isArray(boot.doList) ? boot.doList : [],
    openSalesOrders: Array.isArray(boot.openSalesOrders) ? boot.openSalesOrders : [],
    approvedReturns: Array.isArray(boot.approvedReturns) ? boot.approvedReturns : [],
    selectedSoId: 0,
    selectedConfirmDoId: 0,
    doPage: 1,
    perPage: 10,
    urls: boot.urls || {},
  };

  // DOM References
  const tabBtns = document.querySelectorAll('[data-do-tab]');
  const tabPanels = document.querySelectorAll('[data-do-panel]');

  const kpiTotalAll = document.getElementById('kpiDoTotalAll');
  const kpiReadyCount = document.getElementById('kpiDoReadyCount');
  const kpiTransitCount = document.getElementById('kpiDoTransitCount');
  const kpiReceivedCount = document.getElementById('kpiDoReceivedCount');
  const tabConfirmBadge = document.getElementById('tabConfirmBadge');
  const tabOpenSoBadge = document.getElementById('tabOpenSoBadge');

  // List & Filter Elements
  const openSoTableBody = document.getElementById('doOpenSoTableBody');
  const filterSearch = document.getElementById('doFilterSearch');
  const filterType = document.getElementById('doFilterType');
  const filterStatus = document.getElementById('doFilterStatus');
  const filterBillable = document.getElementById('doFilterBillable');
  const doTableBody = document.getElementById('doTableBody');
  const doTableCount = document.getElementById('doTableCount');
  const doTablePagination = document.getElementById('doTablePagination');
  const btnExportExcel = document.getElementById('btnDoExportExcel') || document.getElementById('btnDoExportCsv');
  const btnExportPdf = document.getElementById('btnDoExportPdf');

  // Create Form Elements
  const btnBackToDoList = document.getElementById('btnBackToDoList');
  const selectedSoCard = document.getElementById('doSelectedSoCard');
  const selectedSoNumber = document.getElementById('doSelectedSoNumber');
  const selectedSoCustomer = document.getElementById('doSelectedSoCustomer');
  const selectedSoTypeChip = document.getElementById('doSelectedSoTypeChip');
  const inputDoType = document.getElementById('doInputType');
  const inputDoTypeDisplay = document.getElementById('doInputTypeDisplay');
  const inputSrRef = document.getElementById('doInputSrRef');
  const inputCustomerContact = document.getElementById('doInputCustomerContact');
  const inputAddress = document.getElementById('doInputAddress');
  const inputNotes = document.getElementById('doInputNotes');
  const createItemsBody = document.getElementById('doCreateItemsBody');
  const btnResetCreate = document.getElementById('btnResetDoCreate');
  const btnSubmitCreate = document.getElementById('btnSubmitDoCreate');

  // Confirm Tab Elements
  const confirmListSection = document.getElementById('doConfirmListSection');
  const confirmDetailSection = document.getElementById('doConfirmDetailSection');
  const confirmEmptyState = document.getElementById('doConfirmEmptyState');
  const confirmTableWrap = document.getElementById('doConfirmTableWrap');
  const confirmTableBody = document.getElementById('doConfirmTableBody');
  const btnBackToConfirmList = document.getElementById('btnBackToConfirmList');
  const confirmTargetBadge = document.getElementById('doConfirmTargetBadge');
  const btnPrintDoConfirm = document.getElementById('btnPrintDoConfirm');
  const confirmTargetCustomer = document.getElementById('doConfirmTargetCustomer');
  const confirmTargetAddress = document.getElementById('doConfirmTargetAddress');
  const confirmItemsBody = document.getElementById('doConfirmItemsBody');
  const confirmDispatcher = document.getElementById('doConfirmDispatcher');
  const confirmDispatchedAt = document.getElementById('doConfirmDispatchedAt');
  const confirmReceiverName = document.getElementById('doConfirmReceiverName');
  const confirmReceivedAt = document.getElementById('doConfirmReceivedAt');
  const confirmNotes = document.getElementById('doConfirmNotes');
  const btnSubmitConfirm = document.getElementById('btnSubmitDoConfirm');

  // Detail Modal
  const detailModalEl = document.getElementById('doDetailModal');
  const detailModalTitle = document.getElementById('doDetailModalTitle');
  const detailModalBody = document.getElementById('doDetailModalBody');
  const detailPrintBtn = document.getElementById('doDetailPrintBtn');
  const detailCancelBtn = document.getElementById('doDetailCancelBtn');

  const I18N = window.DO_I18N || {};
  function t(key, fallback, vars) {
    let str = typeof I18N[key] === 'string' && I18N[key] !== '' ? I18N[key] : fallback;
    if (vars && typeof vars === 'object') {
      Object.keys(vars).forEach((k) => {
        str = str.replaceAll(`{${k}}`, String(vars[k]));
      });
    }
    return str;
  }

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

  function isTruthy(v) {
    return v === true || v === 't' || v === 1 || v === '1';
  }

  function showToast(msg, type) {
    if (window.JfnERP && typeof window.JfnERP.toast === 'function') {
      window.JfnERP.toast(msg, type || 'info');
      return;
    }
    alert(msg);
  }

  // --------------------------------------------------------------------------
  // Tab Navigation
  // --------------------------------------------------------------------------
  function switchTab(tabName) {
    if (!['list', 'history', 'create', 'confirm'].includes(tabName)) tabName = 'list';
    if (tabName === 'create' && !getSelectedSo()) {
      tabName = 'list';
    }
    state.activeTab = tabName;

    const activeTabBtnKey = tabName === 'create' ? 'list' : tabName;
    tabBtns.forEach((btn) => {
      const isMatch = btn.getAttribute('data-do-tab') === activeTabBtnKey;
      btn.classList.toggle('is-active', isMatch);
      btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
    });

    tabPanels.forEach((panel) => {
      const isMatch = panel.getAttribute('data-do-panel') === tabName;
      panel.hidden = !isMatch;
      panel.classList.toggle('d-none', !isMatch);
    });

    try {
      const url = new URL(window.location.href);
      url.searchParams.set('tab', tabName === 'create' ? 'list' : tabName);
      window.history.replaceState({}, '', url.toString());
    } catch (_) {
      // ignore
    }
  }

  tabBtns.forEach((btn) => {
    btn.addEventListener('click', () => switchTab(btn.getAttribute('data-do-tab')));
  });

  // --------------------------------------------------------------------------
  // KPIs
  // --------------------------------------------------------------------------
  function renderKpis() {
    if (kpiTotalAll) kpiTotalAll.textContent = `${formatNumber(state.kpis.total_all || 0, 0)} DO`;
    if (kpiReadyCount) kpiReadyCount.textContent = `${formatNumber(state.kpis.ready_count || 0, 0)} DO`;
    if (kpiTransitCount) kpiTransitCount.textContent = `${formatNumber(state.kpis.transit_count || 0, 0)} DO`;
    if (kpiReceivedCount) kpiReceivedCount.textContent = `${formatNumber(state.kpis.received_count || 0, 0)} DO`;

    const transitList = state.doList.filter((d) => d.status === 'Kirim');
    if (tabConfirmBadge) {
      tabConfirmBadge.textContent = String(transitList.length);
      tabConfirmBadge.hidden = transitList.length === 0;
    }
    if (tabOpenSoBadge) {
      tabOpenSoBadge.textContent = String(state.openSalesOrders.length);
      tabOpenSoBadge.hidden = state.openSalesOrders.length === 0;
    }
  }

  function renderOpenSoTable() {
    if (!openSoTableBody) return;

    const soSearchEl = document.getElementById('soFilterSearch');
    const soTypeEl = document.getElementById('soFilterType');
    const soStockEl = document.getElementById('soFilterStock');
    const soCountEl = document.getElementById('soTableCount');

    const q = (soSearchEl ? soSearchEl.value : '').trim().toLowerCase();
    const typeF = soTypeEl ? soTypeEl.value : 'ALL';
    const stockF = soStockEl ? soStockEl.value : 'ALL';

    const filtered = state.openSalesOrders.filter((so) => {
      const soType = String(so.so_type || 'REGULER').toUpperCase();
      if (typeF !== 'ALL' && soType !== typeF) return false;

      const items = Array.isArray(so.items) ? so.items : [];
      const activeItems = items.filter((it) => Number(it.qty_remaining ?? 0) > 0.0001);
      const displayItems = activeItems.length > 0 ? activeItems : items;
      const isRejectSo = soType === 'REJECT';
      const hasStock = displayItems.some((it) => {
        const availBase = isRejectSo ? Number(it.stock_defect_base ?? 0) : Number(it.stock_fg_base ?? 0);
        return availBase > 0.0001;
      });

      if (stockF === 'AVAILABLE' && !hasStock) return false;
      if (stockF === 'EMPTY' && hasStock) return false;

      if (q) {
        const itemNames = displayItems.map((it) => `${it.item_code || ''} ${it.item_name || ''}`).join(' ');
        const hay = `${so.so_number || ''} ${so.customer_name || ''} ${itemNames}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }

      return true;
    });

    if (soCountEl) {
      soCountEl.textContent = t('soCount', 'Menampilkan {shown} dari {total} Sales Order', {
        shown: filtered.length,
        total: state.openSalesOrders.length,
      });
    }

    if (filtered.length === 0) {
      openSoTableBody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-muted">${escapeHtml(t('soEmpty', 'Tidak ada Sales Order yang sesuai filter.'))}</td></tr>`;
      return;
    }

    openSoTableBody.innerHTML = filtered.map((so) => {
      const items = Array.isArray(so.items) ? so.items : [];
      const activeItems = items.filter((it) => Number(it.qty_remaining ?? 0) > 0.0001);
      const displayItems = activeItems.length > 0 ? activeItems : items;
      const isRejectSo = String(so.so_type || 'REGULER').toUpperCase() === 'REJECT';

      const productHtml = displayItems.length > 0
        ? displayItems.map((it) => `<div class="small lh-sm mb-1 fw-medium text-dark">${escapeHtml(it.item_name || it.item_code || '-')}</div>`).join('')
        : '<span class="text-muted small">-</span>';

      const qtySoHtml = displayItems.length > 0
        ? displayItems.map((it) => {
            const rem = Number(it.qty_remaining ?? it.qty_ordered ?? 0);
            const ord = Number(it.qty_ordered ?? rem);
            const unitText = it.unit_code || it.unit_name || '';
            const suffix = unitText ? ' ' + escapeHtml(unitText) : '';
            const extra = ord > rem + 0.0001 ? ` <span class="text-muted">/ ${escapeHtml(formatNumber(ord, 0))}</span>` : '';
            return `<div class="small lh-sm mb-1 font-monospace fw-semibold text-dark">${escapeHtml(formatNumber(rem, 0))}${extra}${suffix}</div>`;
          }).join('')
        : '<span class="text-muted small">-</span>';

      const stockHtml = displayItems.length > 0
        ? displayItems.map((it) => {
            const rem = Number(it.qty_remaining ?? it.qty_ordered ?? 0);
            const avail = isRejectSo ? Number(it.stock_defect ?? 0) : Number(it.stock_fg ?? 0);
            const availBase = isRejectSo ? Number(it.stock_defect_base ?? 0) : Number(it.stock_fg_base ?? 0);
            const unitText = it.unit_code || it.unit_name || '';
            const cls = avail >= rem && availBase > 0 ? 'text-success' : (availBase > 0 ? 'text-warning' : 'text-danger');
            return `<div class="small lh-sm mb-1 font-monospace fw-semibold ${cls}">${escapeHtml(formatNumber(avail, 0))}${unitText ? ' ' + escapeHtml(unitText) : ''}</div>`;
          }).join('')
        : '<span class="text-muted small">-</span>';

      const hasAvailableStock = displayItems.some((it) => {
        const availBase = isRejectSo ? Number(it.stock_defect_base ?? 0) : Number(it.stock_fg_base ?? 0);
        return availBase > 0.0001;
      });

      const actionBtn = hasAvailableStock
        ? `<button type="button" class="btn-jfn-primary btn-sm" data-create-do-so="${so.sales_order_id}">${escapeHtml(t('btnCreateDo', 'Buat DO'))}</button>`
        : `<button type="button" class="btn-jfn-secondary btn-sm" disabled aria-disabled="true" title="${escapeHtml(t('stockEmptyTitle', 'Stok tersedia kosong'))}">${escapeHtml(t('btnCreateDo', 'Buat DO'))}</button>`;

      return `
      <tr ${hasAvailableStock ? `data-open-so-row="${so.sales_order_id}" style="cursor:pointer;"` : 'style="opacity:0.75;"'}>
        <td><span class="jfn-doc-pill">${escapeHtml(so.so_number)}</span></td>
        <td>${typeChip(so.so_type || 'REGULER')}</td>
        <td class="fw-medium text-dark">${escapeHtml(so.customer_name || '-')}</td>
        <td style="min-width:180px;">${productHtml}</td>
        <td class="text-end text-nowrap">${qtySoHtml}</td>
        <td class="text-end text-nowrap">${stockHtml}</td>
        <td class="text-end text-nowrap">
          ${actionBtn}
        </td>
      </tr>
    `;
    }).join('');

    openSoTableBody.querySelectorAll('[data-open-so-row]').forEach((row) => {
      row.addEventListener('click', (e) => {
        if (e.target.closest('button')) return;
        selectSoForCreate(Number(row.getAttribute('data-open-so-row')));
      });
    });

    openSoTableBody.querySelectorAll('[data-create-do-so]').forEach((btn) => {
      btn.addEventListener('click', () => {
        selectSoForCreate(Number(btn.getAttribute('data-create-do-so')));
      });
    });
  }

  function selectSoForCreate(soId) {
    state.selectedSoId = Number(soId);
    const so = getSelectedSo();
    if (!so) return;

    if (inputDoType) {
      inputDoType.value = (so.so_type === 'REJECT') ? 'REJECT' : 'REGULER';
    }
    onDoTypeChanged();
    onSoChanged();
    switchTab('create');
  }

  // --------------------------------------------------------------------------
  // Tab 1: Daftar & Status DO
  // --------------------------------------------------------------------------
  function getFilteredDos() {
    const q = (filterSearch ? filterSearch.value : '').trim().toLowerCase();
    const type = filterType ? filterType.value : 'ALL';
    const st = filterStatus ? filterStatus.value : 'ALL';
    const bill = filterBillable ? filterBillable.value : 'ALL';

    return state.doList.filter((d) => {
      if (type !== 'ALL' && d.do_type !== type) return false;
      if (st !== 'ALL' && d.status !== st) return false;
      const isBill = isTruthy(d.is_billable);
      if (bill === 'TRUE' && !isBill) return false;
      if (bill === 'FALSE' && isBill) return false;

      if (q) {
        const hay = [
          d.do_number,
          d.so_number,
          d.return_number,
          d.customer_name,
          d.shipping_address,
        ].join(' ').toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }

  function updateExportLinks() {
    const params = new URLSearchParams();
    if (filterStatus && filterStatus.value !== 'ALL') params.set('status', filterStatus.value);
    if (filterType && filterType.value !== 'ALL') params.set('do_type', filterType.value);
    if (filterSearch && filterSearch.value.trim()) params.set('q', filterSearch.value.trim());

    const qs = params.toString();
    const exportExcelUrl = state.urls.exportExcel || state.urls.exportCsv;
    if (btnExportExcel && exportExcelUrl) {
      btnExportExcel.href = exportExcelUrl + (qs ? '?' + qs : '');
    }
    if (btnExportPdf && state.urls.exportPdf) {
      btnExportPdf.href = state.urls.exportPdf + (qs ? '?' + qs : '');
    }
  }

  function typeChip(type) {
    if (type === 'REJECT') return '<span class="jfn-chip-danger">REJECT</span>';
    if (type === 'PENGGANTI') return '<span class="jfn-chip-info">PENGGANTI</span>';
    return '<span class="jfn-chip-success">REGULER</span>';
  }

  function statusChip(st) {
    if (st === 'Diterima') return `<span class="jfn-chip-success">${escapeHtml(t('statusReceived', 'Diterima'))}</span>`;
    if (st === 'Kirim') return `<span class="jfn-chip-info">${escapeHtml(t('statusShipping', 'Kirim'))}</span>`;
    return `<span class="jfn-chip-warning">${escapeHtml(t('statusReady', 'Siap Kirim'))}</span>`;
  }

  function renderDoTable() {
    if (!doTableBody) return;
    updateExportLinks();

    const rows = getFilteredDos();
    const tabHistoryBadge = document.getElementById('tabHistoryDoBadge');
    if (tabHistoryBadge) {
      tabHistoryBadge.textContent = String(state.doList.length);
      tabHistoryBadge.hidden = state.doList.length === 0;
    }
    if (doTableCount) {
      doTableCount.textContent = t('doCount', 'Menampilkan {shown} dari {total} Surat Jalan', {
        shown: rows.length,
        total: state.doList.length,
      });
    }

    const pg = window.JfnERP && typeof window.JfnERP.renderPagination === 'function'
      ? window.JfnERP.renderPagination(doTablePagination, {
          page: state.doPage,
          perPage: state.perPage,
          total: rows.length,
          itemLabel: t('itemLabel', 'Surat Jalan'),
          onPageChange: (next) => {
            state.doPage = next;
            renderDoTable();
          },
        })
      : { page: 1, startIndex: 0, endIndex: rows.length };
    state.doPage = pg.page;

    if (rows.length === 0) {
      doTableBody.innerHTML = `<tr><td colspan="9" class="text-center py-4 text-muted">${escapeHtml(t('doEmpty', 'Tidak ada Surat Jalan yang sesuai filter.'))}</td></tr>`;
      return;
    }

    doTableBody.innerHTML = rows.slice(pg.startIndex, pg.endIndex).map((d) => {
      const id = Number(d.id || d.delivery_order_id);
      const isBill = isTruthy(d.is_billable);
      const payStatus = String(d.payment_status || '').toUpperCase();
      const dueDate = d.payment_due_date ? String(d.payment_due_date).slice(0, 10) : '';
      const todayStr = new Date().toISOString().slice(0, 10);
      const isOverdue = isBill && payStatus === 'BELUM' && dueDate && dueDate < todayStr;
      const duePrefix = escapeHtml(t('duePrefix', 'JT:'));

      let billHtml = `<span class="jfn-chip-warning">${escapeHtml(t('billNo', 'Tidak Ditagihkan'))}</span>`;
      if (isBill) {
        if (payStatus === 'LUNAS') {
          billHtml = `<span class="jfn-chip-success">${escapeHtml(t('billPaid', 'LUNAS'))}</span>${dueDate ? `<div class="small text-muted">${duePrefix} ${escapeHtml(dueDate)}</div>` : ''}`;
        } else if (payStatus === 'BELUM') {
          billHtml = `<span class="jfn-chip-warning">${escapeHtml(isOverdue ? t('billOverdue', 'JATUH TEMPO') : t('billUnpaid', 'BELUM LUNAS'))}</span>${dueDate ? `<div class="small ${isOverdue ? 'text-danger fw-semibold' : 'text-muted'}">${duePrefix} ${escapeHtml(dueDate)}</div>` : ''}`;
        } else {
          billHtml = `<span class="jfn-chip-neutral">${escapeHtml(t('billYes', 'Ditagihkan'))}</span>`;
        }
      }

      const confirmBtn = d.status === 'Kirim'
        ? `<button type="button" class="btn-jfn-primary btn-sm" data-goto-confirm="${id}">${escapeHtml(t('btnConfirm', 'Konfirmasi'))}</button>`
        : '';

      const payBtn = (state.canConfirmPayment && isBill && payStatus === 'BELUM')
        ? `<button type="button" class="btn-jfn-secondary btn-sm" data-confirm-pay="${id}">${escapeHtml(t('btnConfirmPaid', 'Konfirmasi Lunas'))}</button>`
        : '';

      const refHtml = d.return_number
        ? `<div class="fw-semibold">${escapeHtml(d.so_number)}</div><div class="small text-muted">${escapeHtml(t('returnPrefix', 'Retur:'))} ${escapeHtml(d.return_number)}</div>`
        : `<div class="fw-semibold">${escapeHtml(d.so_number || '-')}</div>`;

      const dispatchedCell = d.dispatched_at
        ? `<span class="small font-monospace text-dark">${escapeHtml(formatDateTime(d.dispatched_at))}</span>`
        : `<span class="small text-muted fst-italic">${escapeHtml(t('notDispatched', 'Belum dikirim'))}</span>`;

      const receivedCell = d.received_at
        ? `<span class="small font-monospace text-dark">${escapeHtml(formatDateTime(d.received_at))}</span>`
        : `<span class="small text-muted fst-italic">${escapeHtml(t('notReceived', 'Belum diterima'))}</span>`;

      return `
        <tr>
          <td class="text-nowrap"><span class="jfn-doc-pill">${escapeHtml(d.do_number)}</span></td>
          <td>${typeChip(d.do_type)}</td>
          <td>${refHtml}</td>
          <td class="fw-medium text-dark">${escapeHtml(d.customer_name || '-')}</td>
          <td>${billHtml}</td>
          <td class="text-nowrap">${dispatchedCell}</td>
          <td class="text-nowrap">${receivedCell}</td>
          <td>${statusChip(d.status)}</td>
          <td class="text-end text-nowrap">
            <div class="d-inline-flex gap-1 align-items-center">
              ${confirmBtn}
              ${payBtn}
              <button type="button" class="btn-jfn-ghost btn-sm" data-view-do="${id}">${escapeHtml(t('btnDetail', 'Detail'))}</button>
            </div>
          </td>
        </tr>
      `;
    }).join('');

    doTableBody.querySelectorAll('[data-view-do]').forEach((btn) => {
      btn.addEventListener('click', () => openDetailModal(Number(btn.getAttribute('data-view-do'))));
    });

    doTableBody.querySelectorAll('[data-goto-confirm]').forEach((btn) => {
      btn.addEventListener('click', () => {
        openConfirmDetail(Number(btn.getAttribute('data-goto-confirm')));
        switchTab('confirm');
      });
    });

    doTableBody.querySelectorAll('[data-confirm-pay]').forEach((btn) => {
      btn.addEventListener('click', () => openPaymentModal(Number(btn.getAttribute('data-confirm-pay'))));
    });
  }

  if (filterSearch) filterSearch.addEventListener('input', () => { state.doPage = 1; renderDoTable(); });
  if (filterType) filterType.addEventListener('change', () => { state.doPage = 1; renderDoTable(); });
  if (filterStatus) filterStatus.addEventListener('change', () => { state.doPage = 1; renderDoTable(); });
  if (filterBillable) filterBillable.addEventListener('change', () => { state.doPage = 1; renderDoTable(); });

  const soFilterSearch = document.getElementById('soFilterSearch');
  const soFilterType = document.getElementById('soFilterType');
  const soFilterStock = document.getElementById('soFilterStock');
  const btnResetSoFilter = document.getElementById('btnResetSoFilter');
  if (soFilterSearch) soFilterSearch.addEventListener('input', renderOpenSoTable);
  if (soFilterType) soFilterType.addEventListener('change', renderOpenSoTable);
  if (soFilterStock) soFilterStock.addEventListener('change', renderOpenSoTable);
  if (btnResetSoFilter) {
    btnResetSoFilter.addEventListener('click', () => {
      if (soFilterSearch) soFilterSearch.value = '';
      if (soFilterType) soFilterType.value = 'ALL';
      if (soFilterStock) soFilterStock.value = 'ALL';
      renderOpenSoTable();
    });
  }

  // --------------------------------------------------------------------------
  // Tab 2: Buat DO Baru (dari klik list SO)
  // --------------------------------------------------------------------------
  function populateReturnOptions() {
    if (!inputSrRef) return;
    inputSrRef.innerHTML = `<option value="">${escapeHtml(t('selectReturnOpt', '-- Pilih Retur Penjualan (Approved) --'))}</option>`;
    state.approvedReturns.forEach((sr) => {
      const opt = document.createElement('option');
      opt.value = String(sr.id || sr.sales_return_id);
      opt.textContent = `${sr.return_number} — ${sr.customer_name || ''}`;
      inputSrRef.appendChild(opt);
    });
  }

  function syncDoTypeDisplay() {
    if (!inputDoType || !inputDoTypeDisplay) return;
    if (inputDoType.value === 'REJECT') {
      inputDoTypeDisplay.value = t('typeDisplayReject', 'TOLAK / REJECT (Gudang Cacat • SO-REJ)');
    } else if (inputDoType.value === 'PENGGANTI') {
      inputDoTypeDisplay.value = t('typeDisplayPengganti', 'PENGGANTI (Retur Penjualan)');
    } else {
      inputDoTypeDisplay.value = t('typeDisplayReguler', 'REGULER (Gudang Barang Jadi)');
    }
  }

  function onDoTypeChanged() {
    if (!inputDoType) return;
    syncDoTypeDisplay();
    const isPengganti = inputDoType.value === 'PENGGANTI';
    if (inputSrRef) {
      inputSrRef.disabled = !isPengganti;
      if (!isPengganti) inputSrRef.value = '';
    }
    const so = getSelectedSo();
    if (so) {
      renderCreateItems(so.items || []);
    } else {
      validateCreateForm();
    }
  }

  function getSelectedSo() {
    if (!state.selectedSoId) return null;
    return state.openSalesOrders.find((so) => Number(so.sales_order_id) === Number(state.selectedSoId)) || null;
  }

  function onSoChanged() {
    const so = getSelectedSo();
    if (inputDoType) {
      inputDoType.value = (so && so.so_type === 'REJECT') ? 'REJECT' : 'REGULER';
      syncDoTypeDisplay();
    }
    if (selectedSoCard) selectedSoCard.hidden = !so;
    if (selectedSoNumber) selectedSoNumber.textContent = so ? so.so_number : '-';
    if (selectedSoCustomer) selectedSoCustomer.textContent = so ? so.customer_name : '-';
    if (selectedSoTypeChip) {
      selectedSoTypeChip.textContent = so ? (so.so_type || 'REGULER') : '-';
      selectedSoTypeChip.className = so && so.so_type === 'REJECT' ? 'jfn-chip-danger' : 'jfn-chip-info';
    }
    if (inputCustomerContact) {
      inputCustomerContact.value = so && so.customer_contact ? so.customer_contact : '-';
    }
    if (inputAddress) {
      inputAddress.value = so ? (so.shipping_address || '') : '';
    }
    renderCreateItems(so ? (so.items || []) : []);
  }

  function renderCreateItems(items) {
    if (!createItemsBody) return;
    if (!items || items.length === 0) {
      createItemsBody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">${escapeHtml(t('createItemsEmpty', 'Pilih Sales Order untuk memuat daftar item pengiriman.'))}</td></tr>`;
      if (btnSubmitCreate) btnSubmitCreate.disabled = true;
      return;
    }

    const isRejectDo = inputDoType && inputDoType.value === 'REJECT';
    const whLabel = isRejectDo ? 'WH-DEFECT' : 'WH-FG';

    createItemsBody.innerHTML = items.map((it) => {
      const rem = Number(it.qty_remaining ?? 0);
      const unitCode = it.unit_code || 'PCS';
      const availSo = isRejectDo ? Number(it.stock_defect ?? 0) : Number(it.stock_fg ?? 0);
      const availBase = isRejectDo ? Number(it.stock_defect_base ?? 0) : Number(it.stock_fg_base ?? 0);
      const availClass = availSo >= rem && availBase > 0 ? 'text-success' : (availBase > 0 ? 'text-warning' : 'text-danger');
      return `
        <tr data-so-item-row="${it.sales_order_item_id}">
          <td class="text-center">
            <input type="checkbox" class="form-check-input do-item-check" value="${it.sales_order_item_id}" ${rem > 0 ? 'checked' : ''}>
          </td>
          <td>
            <div class="font-monospace small text-muted">${escapeHtml(it.item_code)}</div>
            <div class="fw-semibold text-dark">${escapeHtml(it.item_name)}</div>
          </td>
          <td class="text-end font-monospace text-muted">${formatNumber(it.qty_ordered, 2)} <span class="small">${escapeHtml(unitCode)}</span></td>
          <td class="text-end font-monospace fw-semibold">${formatNumber(rem, 2)} <span class="small text-muted">${escapeHtml(unitCode)}</span></td>
          <td class="text-end">
            <div class="font-monospace fw-semibold ${availClass}">${formatNumber(availBase, 0)} PCS</div>
            <div class="text-muted" style="font-size:11px;">${whLabel}</div>
          </td>
          <td class="text-end" style="width:130px;">
            <input type="number" step="0.01" min="0" value="${rem > 0 ? rem : 0}" data-max="${rem}" data-avail="${availSo}" class="form-control form-control-sm text-end font-monospace do-item-qty">
          </td>
          <td class="small text-muted">${escapeHtml(unitCode)}</td>
          <td><span class="jfn-chip-success do-item-valid">${escapeHtml(t('valOk', 'Sesuai Batas'))}</span></td>
        </tr>
      `;
    }).join('');

    createItemsBody.querySelectorAll('.do-item-check, .do-item-qty').forEach((el) => {
      el.addEventListener('change', validateCreateForm);
      el.addEventListener('input', validateCreateForm);
    });

    validateCreateForm();
  }

  function validateCreateForm() {
    if (!createItemsBody) return;
    const isPengganti = inputDoType && inputDoType.value === 'PENGGANTI';
    let hasSelected = false;
    let allValid = true;

    createItemsBody.querySelectorAll('[data-so-item-row]').forEach((row) => {
      const chk = row.querySelector('.do-item-check');
      const qtyEl = row.querySelector('.do-item-qty');
      const badge = row.querySelector('.do-item-valid');
      const qty = Number(qtyEl ? qtyEl.value : 0);
      const max = Number(qtyEl ? qtyEl.getAttribute('data-max') : 0);
      const avail = Number(qtyEl ? qtyEl.getAttribute('data-avail') : 0);

      if (!chk || !chk.checked) {
        if (badge) {
          badge.textContent = t('valUnselected', 'Tidak Dipilih');
          badge.className = 'jfn-chip-neutral do-item-valid';
        }
        return;
      }

      hasSelected = true;
      if (qty <= 0) {
        allValid = false;
        if (badge) {
          badge.textContent = t('valGtZero', 'Qty Wajib > 0');
          badge.className = 'jfn-chip-danger do-item-valid';
        }
      } else if (!isPengganti && qty > max + 0.0001) {
        allValid = false;
        if (badge) {
          badge.textContent = t('valExceedSo', 'Melebihi Sisa SO');
          badge.className = 'jfn-chip-danger do-item-valid';
        }
      } else if (qty > avail + 0.0001) {
        if (badge) {
          badge.textContent = t('valLowStock', 'Stok Kurang');
          badge.className = 'jfn-chip-warning do-item-valid';
        }
      } else {
        if (badge) {
          badge.textContent = t('valOk', 'Sesuai Batas');
          badge.className = 'jfn-chip-success do-item-valid';
        }
      }
    });

    const so = getSelectedSo();
    const srValid = !isPengganti || (inputSrRef && inputSrRef.value !== '');
    if (btnSubmitCreate) {
      btnSubmitCreate.disabled = !state.canManageDo || !so || !srValid || !hasSelected || !allValid;
    }
  }

  if (btnBackToDoList) btnBackToDoList.addEventListener('click', () => {
    state.selectedSoId = 0;
    switchTab('list');
  });
  if (inputDoType) inputDoType.addEventListener('change', onDoTypeChanged);
  if (inputSrRef) inputSrRef.addEventListener('change', validateCreateForm);
  if (btnResetCreate) btnResetCreate.addEventListener('click', onSoChanged);

  if (btnSubmitCreate) {
    btnSubmitCreate.addEventListener('click', async () => {
      const so = getSelectedSo();
      if (!so) return;

      const items = [];
      createItemsBody.querySelectorAll('[data-so-item-row]').forEach((row) => {
        const chk = row.querySelector('.do-item-check');
        const qtyEl = row.querySelector('.do-item-qty');
        if (chk && chk.checked) {
          items.push({
            sales_order_item_id: Number(chk.value),
            qty_delivered: Number(qtyEl ? qtyEl.value : 0),
          });
        }
      });

      const payload = {
        do_type: inputDoType.value,
        sales_order_id: Number(so.sales_order_id),
        sales_return_id: inputSrRef && !inputSrRef.disabled ? Number(inputSrRef.value || 0) : null,
        shipping_address: inputAddress ? inputAddress.value.trim() : '',
        delivery_notes: inputNotes ? inputNotes.value.trim() : '',
        items,
      };

      if (window.JfnERP && typeof window.JfnERP.setButtonLoading === 'function') {
        window.JfnERP.setButtonLoading(btnSubmitCreate, true, t('saving', 'Menyimpan...'));
      }

      try {
        const res = await window.JfnERP.apiFetch(state.urls.store, {
          method: 'POST',
          body: JSON.stringify(payload),
        });

        state.kpis = res.kpis || state.kpis;
        state.doList = Array.isArray(res.doList) ? res.doList : state.doList;
        state.openSalesOrders = Array.isArray(res.openSalesOrders) ? res.openSalesOrders : state.openSalesOrders;

        state.selectedSoId = 0;
        showToast(res.message || t('createdOk', 'Surat Jalan berhasil dibuat.'), 'success');
        renderKpis();
        renderOpenSoTable();
        renderDoTable();
        renderConfirmQueue();
        onSoChanged();
        switchTab('list');

        const createdId = Number((res.data && (res.data.id || res.data.delivery_order_id)) || 0);
        if (createdId > 0 && state.urls.printBase) {
          window.location.href = state.urls.printBase.replace('__ID__', String(createdId));
        }
      } catch (err) {
        showToast(err.message || t('createdFail', 'Gagal membuat Surat Jalan.'), 'danger');
      } finally {
        if (window.JfnERP && typeof window.JfnERP.setButtonLoading === 'function') {
          window.JfnERP.setButtonLoading(btnSubmitCreate, false);
        }
      }
    });
  }

  // --------------------------------------------------------------------------
  // Tab 3: Konfirmasi Diterima (List Antrean -> Detail Konfirmasi)
  // --------------------------------------------------------------------------
  function renderConfirmQueue() {
    if (!confirmTableBody) return;
    const transitList = state.doList.filter((d) => d.status === 'Kirim');

    if (confirmListSection) confirmListSection.hidden = false;
    if (confirmDetailSection) confirmDetailSection.hidden = true;

    if (transitList.length === 0) {
      confirmTableBody.innerHTML = '';
      if (confirmEmptyState) confirmEmptyState.hidden = false;
      if (confirmTableWrap) confirmTableWrap.hidden = true;
      return;
    }

    if (confirmEmptyState) confirmEmptyState.hidden = true;
    if (confirmTableWrap) confirmTableWrap.hidden = false;

    confirmTableBody.innerHTML = transitList.map((d) => {
      const id = Number(d.id || d.delivery_order_id);
      return `
        <tr data-confirm-row="${id}" style="cursor:pointer;">
          <td><span class="jfn-doc-pill">${escapeHtml(d.do_number)}</span></td>
          <td>${typeChip(d.do_type)}</td>
          <td class="fw-semibold">${escapeHtml(d.so_number || '-')}</td>
          <td>
            <div class="fw-medium text-dark">${escapeHtml(d.customer_name || '-')}</div>
            <div class="text-muted small text-truncate" style="max-width:240px;">${escapeHtml(d.shipping_address || '-')}</div>
          </td>
          <td class="small text-muted">${escapeHtml(formatDateTime(d.dispatched_at))}</td>
          <td>${statusChip(d.status)}</td>
          <td class="text-end">
            <button type="button" class="btn-jfn-primary btn-sm" data-open-confirm="${id}">${escapeHtml(t('btnConfirmDetail', 'Detail Konfirmasi'))}</button>
          </td>
        </tr>
      `;
    }).join('');

    confirmTableBody.querySelectorAll('[data-confirm-row]').forEach((row) => {
      row.addEventListener('click', (e) => {
        if (e.target.closest('button')) return;
        openConfirmDetail(Number(row.getAttribute('data-confirm-row')));
      });
    });

    confirmTableBody.querySelectorAll('[data-open-confirm]').forEach((btn) => {
      btn.addEventListener('click', () => {
        openConfirmDetail(Number(btn.getAttribute('data-open-confirm')));
      });
    });
  }

  function openConfirmDetail(doId) {
    const target = state.doList.find((d) => Number(d.id || d.delivery_order_id) === Number(doId));
    if (!target) return;

    state.selectedConfirmDoId = Number(doId);
    if (confirmListSection) confirmListSection.hidden = true;
    if (confirmDetailSection) confirmDetailSection.hidden = false;

    if (confirmTargetBadge) confirmTargetBadge.textContent = target.do_number;
    if (btnPrintDoConfirm && state.urls.printBase) {
      btnPrintDoConfirm.href = state.urls.printBase.replace('__ID__', String(doId));
    }
    if (confirmTargetCustomer) confirmTargetCustomer.textContent = `${target.so_number || '-'} · ${target.customer_name || '-'}`;
    if (confirmTargetAddress) confirmTargetAddress.textContent = target.shipping_address || '-';
    if (confirmDispatcher) confirmDispatcher.value = target.dispatched_by_name || t('warehouseStaffFallback', 'Staf Gudang');
    if (confirmDispatchedAt) confirmDispatchedAt.value = formatDateTime(target.dispatched_at);
    if (confirmReceiverName) confirmReceiverName.value = '';
    if (confirmNotes) confirmNotes.value = '';

    if (confirmReceivedAt) {
      if (window.JfnERP && typeof window.JfnERP.nowDateTimeLocalWib === 'function') {
        confirmReceivedAt.value = window.JfnERP.nowDateTimeLocalWib();
      } else {
        const parts = new Intl.DateTimeFormat('en-GB', {
          timeZone: 'Asia/Jakarta',
          year: 'numeric',
          month: '2-digit',
          day: '2-digit',
          hour: '2-digit',
          minute: '2-digit',
          hour12: false,
        }).formatToParts(new Date());
        const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
        confirmReceivedAt.value = `${map.year}-${map.month}-${map.day}T${map.hour === '24' ? '00' : map.hour}:${map.minute}`;
      }
    }

    if (confirmItemsBody) {
      const items = Array.isArray(target.items) ? target.items : [];
      confirmItemsBody.innerHTML = items.length > 0
        ? items.map((it, idx) => `
            <tr>
              <td class="text-center">${idx + 1}</td>
              <td><code>${escapeHtml(it.item_code || '')}</code> ${escapeHtml(it.item_name || '')}</td>
              <td class="text-end fw-semibold">${formatNumber(it.qty_delivered, 2)}</td>
              <td>${escapeHtml(it.unit_code || 'PCS')}</td>
            </tr>
          `).join('')
        : `<tr><td colspan="4" class="text-center text-muted">${escapeHtml(t('noItems', 'Tidak ada item.'))}</td></tr>`;
    }
  }

  if (btnBackToConfirmList) {
    btnBackToConfirmList.addEventListener('click', renderConfirmQueue);
  }

  if (btnSubmitConfirm) {
    btnSubmitConfirm.addEventListener('click', async () => {
      if (!state.selectedConfirmDoId) return;
      const recName = confirmReceiverName ? confirmReceiverName.value.trim() : '';
      if (!recName) {
        showToast(t('receiverReq', 'Nama Penerima wajib diisi sebelum konfirmasi Diterima.'), 'warning');
        if (confirmReceiverName) confirmReceiverName.focus();
        return;
      }

      const url = (state.urls.confirmBase || '').replace('__ID__', String(state.selectedConfirmDoId));
      const payload = {
        receiver_name: recName,
        received_at: confirmReceivedAt ? confirmReceivedAt.value : '',
        notes: confirmNotes ? confirmNotes.value.trim() : '',
      };

      if (window.JfnERP && typeof window.JfnERP.setButtonLoading === 'function') {
        window.JfnERP.setButtonLoading(btnSubmitConfirm, true, t('saving', 'Menyimpan...'));
      }

      try {
        const res = await window.JfnERP.apiFetch(url, {
          method: 'POST',
          body: JSON.stringify(payload),
        });

        state.kpis = res.kpis || state.kpis;
        state.doList = Array.isArray(res.doList) ? res.doList : state.doList;

        showToast(res.message || t('confirmOk', 'Surat Jalan berhasil dikonfirmasi Diterima.'), 'success');
        renderKpis();
        renderDoTable();
        renderConfirmQueue();
      } catch (err) {
        showToast(err.message || t('confirmFail', 'Gagal mengonfirmasi penerimaan DO.'), 'danger');
      } finally {
        if (window.JfnERP && typeof window.JfnERP.setButtonLoading === 'function') {
          window.JfnERP.setButtonLoading(btnSubmitConfirm, false);
        }
      }
    });
  }

  // --------------------------------------------------------------------------
  // Detail Modal
  // --------------------------------------------------------------------------
  function openDetailModal(doId) {
    const d = state.doList.find((r) => Number(r.id || r.delivery_order_id) === doId);
    if (!d || !detailModalEl || !detailModalBody) return;

    if (detailModalTitle) detailModalTitle.textContent = t('detailTitle', 'Detail Surat Jalan · {do}', { do: d.do_number });
    if (detailPrintBtn && state.urls.printBase) {
      detailPrintBtn.href = state.urls.printBase.replace('__ID__', String(doId));
    }
    if (detailCancelBtn) {
      const canCancel = Boolean(state.canManageDo) && String(d.status || '') === 'Siap Kirim' && !d.dispatched_at;
      detailCancelBtn.hidden = !canCancel;
      detailCancelBtn.dataset.doId = canCancel ? String(doId) : '';
      detailCancelBtn.dataset.doNumber = canCancel ? String(d.do_number || '') : '';
    }

    const itemsHtml = Array.isArray(d.items) && d.items.length > 0
      ? d.items.map((it, idx) => `
          <tr>
            <td class="text-center">${idx + 1}</td>
            <td><code>${escapeHtml(it.item_code || '')}</code> ${escapeHtml(it.item_name || '')}</td>
            <td class="text-end fw-semibold">${formatNumber(it.qty_delivered, 2)}</td>
            <td>${escapeHtml(it.unit_code || 'PCS')}</td>
          </tr>
        `).join('')
      : `<tr><td colspan="4" class="text-center text-muted">${escapeHtml(t('noItems', 'Tidak ada item.'))}</td></tr>`;

    const isBill = isTruthy(d.is_billable);
    const payInfoHtml = isBill
      ? `<div class="p-3 rounded border bg-light mb-3">
           <div class="text-muted small fw-bold mb-1">${escapeHtml(t('detailPayTitle', 'Informasi Penagihan & Pembayaran'))}</div>
           <div class="row g-2 small">
             <div class="col-md-3">${escapeHtml(t('detailPayStatus', 'Status:'))} <strong>${escapeHtml(d.payment_status || '—')}</strong></div>
             <div class="col-md-3">${escapeHtml(t('detailPayDue', 'Jatuh Tempo:'))} <strong>${escapeHtml(d.payment_due_date ? String(d.payment_due_date).slice(0, 10) : '—')}</strong></div>
             <div class="col-md-3">${escapeHtml(t('detailPayRef', 'Ref. Bayar:'))} <strong class="font-monospace">${escapeHtml(d.payment_reference || '—')}</strong></div>
             <div class="col-md-3">${escapeHtml(t('detailPayPaidAt', 'Lunas Pada:'))} <strong>${escapeHtml(d.paid_at ? formatDateTime(d.paid_at) : '—')}</strong></div>
           </div>
         </div>`
      : `<div class="p-3 rounded border bg-light mb-3 small text-muted">${escapeHtml(t('detailNonBillable', 'DO Non-Billable (Gratis / Pengganti) — tidak ada tagihan pembayaran.'))}</div>`;

    detailModalBody.innerHTML = `
      <div class="row g-3 mb-3">
        <div class="col-md-6">
          <div class="p-3 rounded border bg-light">
            <div class="text-muted small">${escapeHtml(t('detailCustAddr', 'Pelanggan & Alamat'))}</div>
            <div class="fw-bold">${escapeHtml(d.customer_name || '-')}</div>
            <div class="small text-muted">${escapeHtml(d.shipping_address || '-')}</div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="p-3 rounded border bg-light">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <span class="text-muted small">${escapeHtml(t('detailStatusType', 'Status & Tipe'))}</span>
              ${statusChip(d.status)}
            </div>
            <div class="small">SO: <strong>${escapeHtml(d.so_number || '-')}</strong></div>
            <div class="small text-muted">${escapeHtml(t('detailSentRecv', 'Kirim: {sent} · Diterima: {recv}', {
              sent: formatDateTime(d.dispatched_at),
              recv: formatDateTime(d.received_at),
            }))}</div>
          </div>
        </div>
      </div>
      ${payInfoHtml}
      ${d.delivery_notes ? `<div class="jfn-alert-info mb-3"><strong>${escapeHtml(t('detailNotes', 'Catatan:'))}</strong> ${escapeHtml(d.delivery_notes)}</div>` : ''}
      <div class="jfn-table-wrap">
        <table class="jfn-table">
          <thead><tr><th class="text-center">${escapeHtml(t('colNo', 'No'))}</th><th>${escapeHtml(t('detailColItem', 'Barang'))}</th><th class="text-end">${escapeHtml(t('detailColQty', 'Qty Kirim'))}</th><th>${escapeHtml(t('colUnit', 'Satuan'))}</th></tr></thead>
          <tbody>${itemsHtml}</tbody>
        </table>
      </div>
    `;

    bootstrap.Modal.getOrCreateInstance(detailModalEl).show();
  }

  if (detailCancelBtn) {
    detailCancelBtn.addEventListener('click', async () => {
      const doId = Number(detailCancelBtn.dataset.doId || 0);
      const doNum = detailCancelBtn.dataset.doNumber || `DO #${doId}`;
      if (!doId || !state.urls.cancelBase) return;

      const confirmed = (window.JfnERP && typeof window.JfnERP.confirm === 'function')
        ? await window.JfnERP.confirm({
            title: t('cancelTitle', 'Batalkan Surat Jalan'),
            message: t('cancelMsg', 'Yakin ingin membatalkan Surat Jalan {do}? Item pada DO ini akan dikembalikan ke antrean Sales Order.', { do: doNum }),
            confirmText: t('cancelConfirm', 'Ya, Batalkan DO'),
            cancelText: t('cancelBack', 'Kembali'),
            variant: 'danger',
          })
        : window.confirm(t('cancelMsg', 'Yakin ingin membatalkan Surat Jalan {do}?', { do: doNum }));

      if (!confirmed) return;

      detailCancelBtn.disabled = true;
      try {
        const url = state.urls.cancelBase.replace('__ID__', String(doId));
        const res = await window.JfnERP.apiFetch(url, {
          method: 'POST',
          body: JSON.stringify({ reason: t('cancelReasonDefault', 'Dibatalkan oleh Logistik sebelum dikirim gudang.') }),
        });

        if (res.kpis) state.kpis = res.kpis;
        if (Array.isArray(res.doList)) state.doList = res.doList;
        if (Array.isArray(res.openSalesOrders)) state.openSalesOrders = res.openSalesOrders;

        renderKpis();
        renderOpenSoTable();
        renderDoTable();
        bootstrap.Modal.getInstance(detailModalEl)?.hide();
        showToast(res.message || t('cancelOk', 'Surat Jalan {do} berhasil dibatalkan.', { do: doNum }), 'success');
      } catch (err) {
        showToast(err.message || t('cancelFail', 'Gagal membatalkan Surat Jalan.'), 'danger');
      } finally {
        detailCancelBtn.disabled = false;
      }
    });
  }

  // --------------------------------------------------------------------------
  // Payment Confirmation Modal (Sales - d1.payment.confirm)
  // --------------------------------------------------------------------------
  const payModalEl = document.getElementById('doPaymentModal');
  const payForm    = document.getElementById('doPaymentForm');
  const payIdInput = document.getElementById('doPaymentTargetId');
  const payLabel   = document.getElementById('doPaymentTargetLabel');
  const payRef     = document.getElementById('doPaymentReference');
  const payBtn     = document.getElementById('btnSubmitDoPayment');

  function openPaymentModal(doId) {
    const d = state.doList.find((r) => Number(r.id || r.delivery_order_id) === doId);
    if (!d || !payModalEl) return;
    if (payIdInput) payIdInput.value = String(doId);
    if (payLabel) payLabel.textContent = `${d.do_number || '-'} · ${d.customer_name || '-'}`;
    if (payRef) payRef.value = '';
    bootstrap.Modal.getOrCreateInstance(payModalEl).show();
  }

  if (payForm) {
    payForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const doId = Number(payIdInput ? payIdInput.value : 0);
      const ref  = payRef ? payRef.value.trim() : '';
      if (!doId || !ref) {
        showToast(t('payRefReq', 'Referensi bukti bayar wajib diisi.'), 'warning');
        return;
      }
      if (payBtn) payBtn.disabled = true;
      try {
        const url = (state.urls.confirmPaymentBase || '').replace('__ID__', String(doId));
        const data = await window.JfnERP.apiFetch(url, {
          method: 'POST',
          body: JSON.stringify({ payment_reference: ref }),
        });
        if (!data || data.status !== 'ok') {
          throw new Error((data && data.message) || t('payFail', 'Gagal mengonfirmasi pembayaran.'));
        }
        if (Array.isArray(data.doList)) state.doList = data.doList;
        showToast(data.message || t('payOk', 'Pembayaran DO berhasil ditandai LUNAS.'), 'success');
        bootstrap.Modal.getInstance(payModalEl)?.hide();
        renderDoTable();
      } catch (err) {
        showToast(err.message || t('payFail', 'Gagal mengonfirmasi pembayaran.'), 'danger');
      } finally {
        if (payBtn) payBtn.disabled = false;
      }
    });
  }

  // Initialize
  renderKpis();
  renderOpenSoTable();
  renderDoTable();
  populateReturnOptions();
  onSoChanged();
  renderConfirmQueue();
  switchTab(state.activeTab);
})();
