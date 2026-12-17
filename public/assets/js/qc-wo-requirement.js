/**
 * D4 · Quality Control — Kebutuhan Consumable WO-QC (Selaras tampilan production/bom)
 */
(function () {
  'use strict';

  const bootEl = document.getElementById('wqrBootData');
  if (!bootEl) return;

  let boot = {};
  try {
    boot = JSON.parse(bootEl.textContent || '{}');
  } catch (e) {
    console.error('Gagal membaca data awal WO-QC:', e);
    return;
  }

  const state = {
    canManage: Boolean(boot.canManageWoReq),
    workOrders: Array.isArray(boot.workOrders) ? boot.workOrders : [],
    consumables: Array.isArray(boot.consumables) ? boot.consumables : [],
    urls: boot.urls || {},
    selectedWoId: 0,
    draftItems: [],
  };

  // DOM List
  const listSection = document.getElementById('wqrListSection');
  const detailSection = document.getElementById('wqrDetailSection');
  const listBody = document.getElementById('wqrListTableBody');
  const searchInput = document.getElementById('wqrSearchInput');
  const statusFilter = document.getElementById('wqrStatusFilter');
  const itemFilter = document.getElementById('wqrItemFilter');
  const btnResetFilter = document.getElementById('btnResetWqrFilter');
  const tableCount = document.getElementById('wqrTableCount');

  // DOM Detail
  const btnBackTop = document.getElementById('btnBackToWqrList');
  const btnBackBottom = document.getElementById('btnBackToWqrListBottom');
  const detailTitle = document.getElementById('wqrDetailTitle');
  const detailProChip = document.getElementById('wqrDetailProChip');
  const detailStatusChip = document.getElementById('wqrDetailStatusChip');
  const detailSubtitle = document.getElementById('wqrDetailSubtitle');
  const bannerDraft = document.getElementById('wqrBannerDraft');
  const bannerLocked = document.getElementById('wqrBannerLocked');
  const lockedStatusLabel = document.getElementById('wqrLockedStatusLabel');

  const livePerPcs = document.getElementById('wqrLivePerPcs');
  const liveTargetTitle = document.getElementById('wqrLiveTargetTitle');
  const liveTotal = document.getElementById('wqrLiveTotal');
  const liveCount = document.getElementById('wqrLiveCount');
  const liveQcStatus = document.getElementById('wqrLiveQcStatus');

  const readonlySummaryBody = document.getElementById('wqrReadonlySummaryBody');
  const qcFormCard = document.getElementById('wqrQcFormCard');
  const actionColHeader = document.getElementById('wqrActionColHeader');
  const itemsBody = document.getElementById('wqrItemsTableBody');
  const btnAddRow = document.getElementById('btnWqrAddRow');
  const btnSave = document.getElementById('btnSaveWqr');

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatNumber(val, dec = 0) {
    return Number(val || 0).toLocaleString('id-ID', {
      minimumFractionDigits: dec,
      maximumFractionDigits: dec,
    });
  }

  function formatRupiah(val) {
    return 'Rp ' + formatNumber(val, 2);
  }

  function showToast(msg, variant = 'success') {
    if (window.JfnERP && typeof window.JfnERP.toast === 'function') {
      window.JfnERP.toast(msg, variant);
    } else {
      alert(msg);
    }
  }

  function getSelectedWo() {
    return state.workOrders.find((w) => Number(w.id) === Number(state.selectedWoId)) || null;
  }

  function statusChipClass(status) {
    if (status === 'Draft') return 'jfn-chip-amber';
    if (status === 'Completed') return 'jfn-chip-green';
    if (status === 'Rework') return 'jfn-chip-red';
    return 'jfn-chip-blue';
  }

  function renderList() {
    if (!listBody) return;
    const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
    const st = statusFilter ? statusFilter.value : 'all';
    const itf = itemFilter ? itemFilter.value : 'all';

    const filtered = state.workOrders.filter((w) => {
      if (st === 'draft' && !w.is_editable) return false;
      if (st === 'locked' && w.is_editable) return false;
      if (itf === 'filled' && w.item_count === 0) return false;
      if (itf === 'empty' && w.item_count > 0) return false;
      if (q) {
        const hay = `${w.wo_number} ${w.pro_number} ${w.fg_code} ${w.fg_name}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    if (tableCount) tableCount.textContent = `${filtered.length} data hasil filter`;

    if (filtered.length === 0) {
      listBody.innerHTML = '<tr><td colspan="6" class="text-center py-4 jfn-caption">Tidak ada Work Order QC yang sesuai filter.</td></tr>';
      return;
    }

    listBody.innerHTML = filtered
      .map((w) => {
        const itemLabel = w.item_count > 0
          ? `${w.item_count} item QC`
          : '<span class="text-danger fw-semibold">0 item (Wajib diisi)</span>';
        const btnText = w.is_editable ? 'Detail &amp; Isi QC' : 'Detail';

        return `
          <tr class="wqr-row-clickable" data-open-wo="${w.id}">
            <td>
              <strong>${escapeHtml(w.wo_number)}</strong><br>
              <span class="jfn-caption">${escapeHtml(w.fg_code)} · ${escapeHtml(w.fg_name)}</span>
            </td>
            <td class="jfn-mono">${escapeHtml(w.pro_number)}<br><span class="jfn-caption">${formatNumber(w.qty_target, 0)} PCS</span></td>
            <td><span class="jfn-chip ${statusChipClass(w.status)}">${escapeHtml(w.status)}</span></td>
            <td>${itemLabel}</td>
            <td class="jfn-num">${formatRupiah(w.total_cost)}</td>
            <td>
              <div class="ppic-row-actions">
                <button type="button" class="btn-jfn-secondary btn-jfn-sm" data-open-wo="${w.id}">${btnText}</button>
              </div>
            </td>
          </tr>
        `;
      })
      .join('');

    listBody.querySelectorAll('[data-open-wo]').forEach((el) => {
      el.addEventListener('click', (e) => {
        e.stopPropagation();
        openDetail(Number(el.getAttribute('data-open-wo')));
      });
    });
  }

  function openDetail(woId) {
    state.selectedWoId = woId;
    const wo = getSelectedWo();
    if (!wo) return;

    state.draftItems = (wo.items || []).length > 0
      ? wo.items.map((it) => ({ ...it }))
      : [{ item_id: '', qty_required: '', unit_code: 'PCS', standard_cost: 0 }];

    if (listSection) listSection.hidden = true;
    if (detailSection) detailSection.hidden = false;

    const editable = Boolean(wo.is_editable) && state.canManage;

    if (detailTitle) detailTitle.textContent = `${wo.wo_number} - ${wo.fg_name}`;
    if (detailProChip) detailProChip.textContent = wo.pro_number;
    if (detailStatusChip) {
      detailStatusChip.textContent = wo.status;
      detailStatusChip.className = `jfn-chip ${statusChipClass(wo.status)}`;
    }
    if (detailSubtitle) detailSubtitle.textContent = `${wo.fg_code} · Target Batch ${formatNumber(wo.qty_target, 0)} PCS`;
    if (liveTargetTitle) liveTargetTitle.textContent = `Estimasi ${formatNumber(wo.qty_target, 0)} PCS`;
    if (liveQcStatus) liveQcStatus.textContent = wo.qc_status || 'PENDING';

    if (bannerDraft) bannerDraft.hidden = !wo.is_editable;
    if (bannerLocked) bannerLocked.hidden = wo.is_editable;
    if (lockedStatusLabel) lockedStatusLabel.textContent = wo.status;

    if (qcFormCard) qcFormCard.hidden = !editable;
    if (actionColHeader) actionColHeader.hidden = !editable;
    if (btnAddRow) btnAddRow.hidden = !editable;
    if (btnSave) btnSave.hidden = !editable;

    renderReadonlySummary(wo);
    if (editable) {
      renderEditableRows();
    }
    updateKpiTotals(wo);
  }

  function closeDetail() {
    state.selectedWoId = 0;
    if (detailSection) detailSection.hidden = true;
    if (listSection) listSection.hidden = false;
  }

  function renderReadonlySummary(wo) {
    if (!readonlySummaryBody) return;
    const rows = state.draftItems.filter((it) => Number(it.item_id) > 0 && Number(it.qty_required) > 0);
    if (rows.length === 0) {
      readonlySummaryBody.innerHTML = `
        <tr>
          <td colspan="5" class="text-center py-3 jfn-caption">
            ${wo.is_editable
              ? '<strong>Menunggu QC Inspector:</strong> Belum ada consumable QC yang ditambahkan pada form di bawah.'
              : 'Tidak ada consumable QC pada Work Order ini.'}
          </td>
        </tr>`;
      return;
    }

    readonlySummaryBody.innerHTML = rows
      .map((it) => {
        const sub = Number(it.qty_required || 0) * Number(it.standard_cost || 0);
        return `
          <tr>
            <td><strong>${escapeHtml(it.item_code || '')}</strong><br><span class="jfn-caption">${escapeHtml(it.item_name || '')}</span></td>
            <td><span class="jfn-chip jfn-chip-green">Bahan QC</span></td>
            <td class="jfn-num">${formatNumber(it.qty_required, 2)} ${escapeHtml(it.unit_code || 'PCS')}</td>
            <td class="jfn-num">${formatRupiah(it.standard_cost || 0)}</td>
            <td class="jfn-num fw-semibold">${formatRupiah(sub)}</td>
          </tr>`;
      })
      .join('');
  }

  function renderEditableRows() {
    if (!itemsBody) return;
    itemsBody.innerHTML = state.draftItems
      .map((row, idx) => {
        const options = ['<option value="">Pilih item QC...</option>']
          .concat(state.consumables.map((c) => {
            const sel = Number(row.item_id) === Number(c.item_id) ? 'selected' : '';
            return `<option value="${c.item_id}" ${sel}>${escapeHtml(c.item_code)} - ${escapeHtml(c.item_name)} (${escapeHtml(c.unit_code)})</option>`;
          }))
          .join('');

        return `
          <tr>
            <td>
              <select class="form-select form-select-sm" data-wqr-select="${idx}">${options}</select>
            </td>
            <td>
              <input class="form-control form-control-sm text-end" data-wqr-qty="${idx}" type="number" min="0.0001" step="0.0001" value="${escapeHtml(row.qty_required)}" placeholder="0.00">
            </td>
            <td class="text-end">
              <button type="button" class="btn-jfn-danger-outline btn-jfn-sm" data-wqr-remove="${idx}">Hapus</button>
            </td>
          </tr>`;
      })
      .join('');

    itemsBody.querySelectorAll('[data-wqr-select]').forEach((sel) => {
      sel.addEventListener('change', () => {
        const idx = Number(sel.getAttribute('data-wqr-select'));
        const itemId = Number(sel.value || 0);
        const master = state.consumables.find((c) => Number(c.item_id) === itemId);
        if (state.draftItems[idx]) {
          state.draftItems[idx].item_id = itemId || '';
          state.draftItems[idx].item_code = master ? master.item_code : '';
          state.draftItems[idx].item_name = master ? master.item_name : '';
          state.draftItems[idx].unit_code = master ? master.unit_code : 'PCS';
          state.draftItems[idx].standard_cost = master ? master.standard_cost : 0;
        }
        const wo = getSelectedWo();
        if (wo) {
          renderReadonlySummary(wo);
          updateKpiTotals(wo);
        }
      });
    });

    itemsBody.querySelectorAll('[data-wqr-qty]').forEach((inp) => {
      inp.addEventListener('input', () => {
        const idx = Number(inp.getAttribute('data-wqr-qty'));
        if (state.draftItems[idx]) {
          state.draftItems[idx].qty_required = inp.value;
        }
        const wo = getSelectedWo();
        if (wo) {
          renderReadonlySummary(wo);
          updateKpiTotals(wo);
        }
      });
    });

    itemsBody.querySelectorAll('[data-wqr-remove]').forEach((btn) => {
      btn.addEventListener('click', () => {
        if (state.draftItems.length <= 1) {
          state.draftItems = [{ item_id: '', qty_required: '', unit_code: 'PCS', standard_cost: 0 }];
        } else {
          state.draftItems.splice(Number(btn.getAttribute('data-wqr-remove')), 1);
        }
        renderEditableRows();
        const wo = getSelectedWo();
        if (wo) {
          renderReadonlySummary(wo);
          updateKpiTotals(wo);
        }
      });
    });
  }

  function updateKpiTotals(wo) {
    const valid = state.draftItems.filter((it) => Number(it.item_id) > 0 && Number(it.qty_required) > 0);
    let totalCost = 0;
    valid.forEach((it) => {
      totalCost += Number(it.qty_required || 0) * Number(it.standard_cost || 0);
    });
    const target = Number(wo.qty_target || 0);
    const perPcs = target > 0 ? totalCost / target : 0;

    if (livePerPcs) livePerPcs.textContent = formatRupiah(perPcs);
    if (liveTotal) liveTotal.textContent = formatRupiah(totalCost);
    if (liveCount) liveCount.textContent = `${valid.length} Item`;
    if (btnSave) btnSave.disabled = valid.length === 0;
  }

  if (btnAddRow) {
    btnAddRow.addEventListener('click', () => {
      state.draftItems.push({ item_id: '', qty_required: '', unit_code: 'PCS', standard_cost: 0 });
      renderEditableRows();
    });
  }

  if (btnSave) {
    btnSave.addEventListener('click', async () => {
      const wo = getSelectedWo();
      if (!wo || !wo.is_editable) return;

      const validItems = state.draftItems.filter((it) => Number(it.item_id) > 0 && Number(it.qty_required) > 0);
      if (validItems.length === 0) {
        showToast('Minimal 1 item consumable QC dengan qty > 0 wajib diisi (VAL-096).', 'warning');
        return;
      }

      if (window.JfnERP && typeof window.JfnERP.setButtonLoading === 'function') {
        window.JfnERP.setButtonLoading(btnSave, true, 'Menyimpan...');
      }

      try {
        const res = await window.JfnERP.apiFetch(state.urls.store, {
          method: 'POST',
          body: JSON.stringify({
            work_order_id: wo.id,
            items: validItems.map((it) => ({
              item_id: Number(it.item_id),
              qty_required: Number(it.qty_required),
            })),
          }),
        });

        if (Array.isArray(res.workOrders)) state.workOrders = res.workOrders;
        renderList();
        closeDetail();
        showToast(res.message || 'Kebutuhan WO-QC berhasil disimpan.', 'success');
      } catch (err) {
        showToast(err.message || 'Gagal menyimpan kebutuhan WO-QC.', 'danger');
      } finally {
        if (window.JfnERP && typeof window.JfnERP.setButtonLoading === 'function') {
          window.JfnERP.setButtonLoading(btnSave, false);
        }
      }
    });
  }

  if (searchInput) searchInput.addEventListener('input', renderList);
  if (statusFilter) statusFilter.addEventListener('change', renderList);
  if (itemFilter) itemFilter.addEventListener('change', renderList);
  if (btnResetFilter) {
    btnResetFilter.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      if (statusFilter) statusFilter.value = 'all';
      if (itemFilter) itemFilter.value = 'all';
      renderList();
    });
  }
  if (btnBackTop) btnBackTop.addEventListener('click', closeDetail);
  if (btnBackBottom) btnBackBottom.addEventListener('click', closeDetail);

  renderList();
})();
