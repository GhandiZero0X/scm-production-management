/*!
 * Receiving Bahan Baku (WH-RM) Interactive Form & Live Stock Mutation Preview
 * Lokasi: public/assets/js/warehouse-receiving.js
 */
(function (window, document) {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const configEl = document.getElementById('receivingCreateConfig');
    const form = document.getElementById('receivingCreateForm');
    const rowsBody = document.getElementById('receivingRowsBody');
    const previewBody = document.getElementById('receivingPreviewBody');
    const receiptDateInput = document.getElementById('inputReceiptDate');
    const supplierRefWrapper = document.getElementById('supplierDocRefWrapper');
    const supplierRefInput = document.getElementById('inputSupplierDocRef');
    const supplierTypeInputs = Array.from(form ? form.querySelectorAll('.js-supplier-type') : []);
    const notesInput = document.getElementById('inputReceivingNotes');
    const rcvPreviewEl = document.getElementById('rcvPreviewNumber');
    const addRowBtn = document.getElementById('btnAddReceivingRow');
    const resetBtn = document.getElementById('btnResetReceivingForm');
    const submitBtn = document.getElementById('btnSubmitReceiving');

    if (!configEl || !form || !rowsBody || !previewBody) {
      return;
    }

    let config;
    try {
      config = JSON.parse(configEl.textContent || '{}');
    } catch (_) {
      return;
    }

    const itemsList = Array.isArray(config.items) ? config.items : [];
    const locationsList = Array.isArray(config.locations) ? config.locations : [];
    const itemById = new Map(itemsList.map((it) => [String(it.id), it]));
    const locationById = new Map(locationsList.map((loc) => [String(loc.id), loc]));
    const nearExpiryDays = Number(config.nearExpiryDays || 14);
    const todayDate = String(config.todayDate || config.defaultReceiptDate || '');

    let currentIdempotencyKey = JfnERP.generateIdempotencyKey();
    let isSubmitting = false;

    function getSelectedSupplierType() {
      const checked = supplierTypeInputs.find((el) => el.checked);
      return checked ? String(checked.value).toUpperCase() : 'PERUSAHAAN';
    }

    function syncSupplierTypeUI() {
      const isUmkm = getSelectedSupplierType() === 'UMKM';
      if (supplierRefWrapper) {
        supplierRefWrapper.classList.toggle('d-none', isUmkm);
      }
      if (supplierRefInput) {
        if (isUmkm) {
          supplierRefInput.removeAttribute('required');
          supplierRefInput.value = '';
          supplierRefInput.classList.remove('is-invalid');
        } else {
          supplierRefInput.setAttribute('required', 'required');
        }
      }
    }

    function getActivePeriodYm() {
      const dateStr = receiptDateInput?.value || config.defaultReceiptDate || '';
      const match = /^(\d{4})-(\d{2})-\d{2}$/.exec(dateStr);
      if (match) {
        return `${match[1]}${match[2]}`;
      }
      return String(config.previewPeriodYm || '');
    }

    function computeBatchCode(rowIndex) {
      const periodYm = getActivePeriodYm();
      const baseSeq = Number(config.nextBatchSeq || 1);
      const seq = baseSeq + rowIndex;
      return `BTH-RM-${periodYm}-${String(seq).padStart(3, '0')}`;
    }

    function diffDaysYmd(fromYmd, toYmd) {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(fromYmd) || !/^\d{4}-\d{2}-\d{2}$/.test(toYmd)) {
        return null;
      }
      const fromUtc = Date.parse(`${fromYmd}T00:00:00Z`);
      const toUtc = Date.parse(`${toYmd}T00:00:00Z`);
      return Math.round((toUtc - fromUtc) / 86400000);
    }

    function resolveAgeBadge(expiredDate, receiptDate) {
      if (!expiredDate) {
        return { className: 'jfn-chip jfn-chip-gray', label: 'Belum diisi' };
      }

      if (receiptDate && expiredDate <= receiptDate) {
        return { className: 'jfn-chip jfn-chip-red', label: 'Harus > Tgl Terima' };
      }

      const refDate = todayDate || receiptDate;
      const daysLeft = diffDaysYmd(refDate, expiredDate);
      if (daysLeft === null) {
        return { className: 'jfn-chip jfn-chip-gray', label: 'Format invalid' };
      }
      if (daysLeft <= 0) {
        return { className: 'jfn-chip jfn-chip-red', label: 'Expired' };
      }
      if (daysLeft <= nearExpiryDays) {
        return { className: 'jfn-chip jfn-chip-amber', label: `Near-Expiry ${daysLeft}h` };
      }
      return { className: 'jfn-chip jfn-chip-green', label: 'Aktif' };
    }

    function buildItemOptionsHtml(selectedId = '') {
      let html = '<option value="">-- Pilih Bahan Baku --</option>';
      itemsList.forEach((it) => {
        const idStr = String(it.id);
        const sel = idStr === String(selectedId) ? ' selected' : '';
        html += `<option value="${JfnERP.escapeHtml(idStr)}"${sel}>${JfnERP.escapeHtml(`${it.code} • ${it.name}`)}</option>`;
      });
      return html;
    }

    function buildLocationOptionsHtml(selectedId = '') {
      let html = '<option value="">-- Pilih Rak --</option>';
      locationsList.forEach((loc) => {
        const idStr = String(loc.id);
        const sel = idStr === String(selectedId) ? ' selected' : '';
        html += `<option value="${JfnERP.escapeHtml(idStr)}"${sel}>${JfnERP.escapeHtml(loc.code)}</option>`;
      });
      return html;
    }

    function createRowElement(preset = {}) {
      const tr = document.createElement('tr');
      tr.className = 'js-receiving-row';
      tr.innerHTML = `
        <td>
          <select class="form-select form-select-sm js-row-item" data-jfn-native="true" required>
            ${buildItemOptionsHtml(preset.item_id || '')}
          </select>
        </td>
        <td>
          <select class="form-select form-select-sm jfn-mono js-row-location" data-jfn-native="true" required>
            ${buildLocationOptionsHtml(preset.location_id || (locationsList[0] ? String(locationsList[0].id) : ''))}
          </select>
        </td>
        <td class="jfn-num">
          <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm text-end jfn-mono js-row-qty" placeholder="0" value="${JfnERP.escapeHtml(preset.qty_received || '')}" required>
        </td>
        <td class="jfn-nowrap jfn-mono fw-semibold pt-3 js-row-unit">—</td>
        <td>
          <div class="d-flex flex-column align-items-start gap-1">
            <input type="date" class="form-control form-control-sm js-row-expired" value="${JfnERP.escapeHtml(preset.expired_date || '')}" required>
            <span class="jfn-chip jfn-chip-gray js-row-age-badge">Belum diisi</span>
          </div>
        </td>
        <td class="jfn-nowrap">
          <span class="jfn-doc-pill jfn-doc-ret mt-1 js-row-batch-pill">BTH-RM-001</span>
        </td>
        <td class="jfn-nowrap text-end">
          <button type="button" class="btn-jfn-danger-outline btn-jfn-sm js-row-remove" title="Hapus Baris" aria-label="Hapus Baris">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/>
            </svg>
          </button>
        </td>
      `;
      return tr;
    }

    function syncRowsAndPreview() {
      const rows = Array.from(rowsBody.querySelectorAll('tr.js-receiving-row'));
      const receiptDate = receiptDateInput?.value || '';

      if (rcvPreviewEl && receiptDate && /^\d{4}-\d{2}-\d{2}$/.test(receiptDate)) {
        const currentRcv = String(config.previewReceivingNumber || '');
        const ym = getActivePeriodYm();
        const suffixMatch = /-(\d{4})$/.exec(currentRcv);
        if (suffixMatch) {
          rcvPreviewEl.textContent = `RCV-${ym}-${suffixMatch[1]}`;
        }
      }

      const previewRowsHtml = [];

      rows.forEach((tr, idx) => {
        const itemSel = tr.querySelector('.js-row-item');
        const locSel = tr.querySelector('.js-row-location');
        const qtyInp = tr.querySelector('.js-row-qty');
        const unitEl = tr.querySelector('.js-row-unit');
        const expInp = tr.querySelector('.js-row-expired');
        const ageBadge = tr.querySelector('.js-row-age-badge');
        const batchPill = tr.querySelector('.js-row-batch-pill');
        const removeBtn = tr.querySelector('.js-row-remove');

        itemSel.setAttribute('data-field', `items.${idx}.item_id`);
        locSel.setAttribute('data-field', `items.${idx}.location_id`);
        qtyInp.setAttribute('data-field', `items.${idx}.qty_received`);
        expInp.setAttribute('data-field', `items.${idx}.expired_date`);

        if (removeBtn) {
          removeBtn.disabled = rows.length <= 1;
        }

        const item = itemById.get(String(itemSel.value));
        const loc = locationById.get(String(locSel.value));
        const unitCode = item ? item.unit_code : '—';
        unitEl.textContent = unitCode;

        const batchCode = computeBatchCode(idx);
        batchPill.textContent = batchCode;

        const badge = resolveAgeBadge(expInp.value, receiptDate);
        ageBadge.className = `${badge.className} js-row-age-badge`;
        ageBadge.textContent = badge.label;

        const qtyNum = Number(qtyInp.value);
        if (item) {
          const qtyDisplay = Number.isFinite(qtyNum) && qtyNum > 0
            ? JfnERP.formatNumber(qtyNum, 4)
            : '0';
          const locCode = loc ? loc.code : '-';
          previewRowsHtml.push(`
            <tr>
              <td class="jfn-nowrap jfn-mono">${JfnERP.escapeHtml(batchCode)}</td>
              <td>${JfnERP.escapeHtml(item.name)}</td>
              <td class="jfn-nowrap jfn-mono jfn-caption">WH-RM / ${JfnERP.escapeHtml(locCode)}</td>
              <td class="jfn-num fw-semibold text-success">${JfnERP.escapeHtml(qtyDisplay)}</td>
              <td class="jfn-num jfn-caption">0</td>
              <td class="jfn-nowrap jfn-mono fw-semibold">${JfnERP.escapeHtml(unitCode)}</td>
            </tr>
          `);
        }
      });

      if (previewRowsHtml.length === 0) {
        previewBody.innerHTML = '<tr><td colspan="6" class="text-center jfn-caption py-3">Pilih bahan baku dan isi kuantitas untuk melihat pratinjau mutasi stok.</td></tr>';
      } else {
        previewBody.innerHTML = previewRowsHtml.join('');
      }
    }

    function addRow(preset = {}) {
      const tr = createRowElement(preset);
      rowsBody.appendChild(tr);
      syncRowsAndPreview();
    }

    function resetFormState() {
      JfnERP.clearFieldErrors(form);
      const perusahaanRadio = document.getElementById('supplierTypePerusahaan');
      if (perusahaanRadio) perusahaanRadio.checked = true;
      syncSupplierTypeUI();
      if (supplierRefInput) supplierRefInput.value = '';
      if (receiptDateInput) receiptDateInput.value = config.defaultReceiptDate || '';
      if (notesInput) notesInput.value = '';
      rowsBody.innerHTML = '';
      currentIdempotencyKey = JfnERP.generateIdempotencyKey();
      addRow();
    }

    rowsBody.addEventListener('change', (e) => {
      if (e.target.closest('.js-row-item, .js-row-location, .js-row-expired')) {
        JfnERP.clearFieldErrors(form);
        syncRowsAndPreview();
      }
    });

    rowsBody.addEventListener('input', (e) => {
      if (e.target.closest('.js-row-qty, .js-row-expired')) {
        syncRowsAndPreview();
      }
    });

    rowsBody.addEventListener('click', (e) => {
      const removeBtn = e.target.closest('.js-row-remove');
      if (!removeBtn) return;
      const rows = rowsBody.querySelectorAll('tr.js-receiving-row');
      if (rows.length <= 1) {
        JfnERP.toast('Minimal satu baris bahan baku wajib ada.', 'warning');
        return;
      }
      removeBtn.closest('tr.js-receiving-row')?.remove();
      syncRowsAndPreview();
    });

    supplierTypeInputs.forEach((radio) => {
      radio.addEventListener('change', () => {
        JfnERP.clearFieldErrors(form);
        syncSupplierTypeUI();
      });
    });

    receiptDateInput?.addEventListener('change', syncRowsAndPreview);

    addRowBtn?.addEventListener('click', () => addRow());

    resetBtn?.addEventListener('click', () => {
      resetFormState();
      JfnERP.toast('Form Receiving RM telah direset.', 'info');
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isSubmitting) return;

      JfnERP.clearFieldErrors(form);

      const rows = Array.from(rowsBody.querySelectorAll('tr.js-receiving-row'));
      const itemsPayload = rows.map((tr) => ({
        item_id: Number(tr.querySelector('.js-row-item')?.value || 0),
        location_id: Number(tr.querySelector('.js-row-location')?.value || 0),
        qty_received: (tr.querySelector('.js-row-qty')?.value || '').trim(),
        expired_date: (tr.querySelector('.js-row-expired')?.value || '').trim(),
      }));

      const supplierType = getSelectedSupplierType();
      const payload = {
        warehouse_code: 'WH-RM',
        supplier_type: supplierType,
        supplier_doc_ref: supplierType === 'UMKM' ? null : (supplierRefInput?.value || '').trim(),
        receipt_date: (receiptDateInput?.value || '').trim(),
        notes: (notesInput?.value || '').trim(),
        items: itemsPayload,
      };

      const confirmed = await JfnERP.confirm({
        title: 'Posting Receiving Bahan Baku?',
        message: `Dokumen penerimaan dengan ${itemsPayload.length} baris bahan baku akan diposting ke WH-RM, membentuk Batch/Lot unik, dan menambah saldo stok secara permanen.`,
        confirmText: 'Ya, Posting Receiving',
        cancelText: 'Periksa Kembali',
        variant: 'primary',
      });

      if (!confirmed) {
        return;
      }

      isSubmitting = true;
      JfnERP.setButtonLoading(submitBtn, true, 'Memposting...');

      try {
        const res = await JfnERP.apiFetch(config.postUrl, {
          method: 'POST',
          domain: 'D2',
          idempotencyKey: currentIdempotencyKey,
          body: payload,
          form,
        });

        JfnERP.toast((res && res.message) || 'Receiving RM berhasil diposting.', 'success');
        const targetUrl = res && res.data && res.data.redirect_url
          ? res.data.redirect_url
          : config.postUrl;
        window.location.assign(targetUrl);
      } catch (err) {
        if (err && err.status === 422) {
          currentIdempotencyKey = JfnERP.generateIdempotencyKey();
        }
        isSubmitting = false;
        JfnERP.setButtonLoading(submitBtn, false);
      }
    });

    // Sync supplier type field visibility on initial load
    syncSupplierTypeUI();

    // Initial row (with optional ?item_id=...&qty=... shortcut prefill from SPBB)
    const qp = new URLSearchParams(window.location.search);
    const qpItemId = qp.get('item_id') || '';
    const qpQty = qp.get('qty') || '';
    addRow(qpItemId ? { item_id: qpItemId, qty_received: qpQty } : {});
  });
})(window, document);
