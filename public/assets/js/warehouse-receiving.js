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

    const I18N = Object.assign({
      selectItem: '-- Pilih Bahan Baku --',
      selectLoc: '-- Pilih Rak --',
      badgeEmpty: 'Belum diisi',
      badgeGtReceipt: 'Harus > Tgl Terima',
      badgeInvalid: 'Format invalid',
      badgeExpired: 'Expired',
      badgeNearDays: 'Near-Expiry {days}h',
      badgeActive: 'Aktif',
      removeRow: 'Hapus Baris',
      previewEmpty: 'Pilih bahan baku dan isi kuantitas untuk melihat pratinjau mutasi stok.',
      minOneRow: 'Minimal satu baris bahan baku wajib ada.',
      resetToast: 'Form Receiving RM telah direset.',
      confirmTitle: 'Posting Receiving Bahan Baku?',
      confirmMsg: 'Dokumen penerimaan dengan {count} baris bahan baku akan diposting ke WH-RM, membentuk Batch/Lot unik, dan menambah saldo stok secara permanen.',
      confirmOk: 'Ya, Posting Receiving',
      confirmCancel: 'Periksa Kembali',
      submitting: 'Memposting...',
      postedSuccess: 'Receiving RM berhasil diposting.',
      receiptDateReq: 'Tanggal penerimaan wajib diisi dengan format tanggal yang valid.',
      supplierDocReq: 'Nomor Surat Jalan / Dokumen Supplier wajib diisi untuk supplier Perusahaan.',
      supplierDocMax: 'Nomor Surat Jalan / Dokumen Supplier maksimal 100 karakter.',
      notesMax: 'Catatan penerimaan maksimal 1000 karakter.',
      itemReq: 'Bahan baku wajib dipilih.',
      locReq: 'Lokasi rak tujuan pada WH-RM wajib dipilih.',
      qtyPos: 'Kuantitas diterima harus berupa angka lebih dari 0.',
      qtyDiscrete: 'Kuantitas untuk satuan {unit} harus berupa bilangan bulat tanpa desimal.',
      qtyMaxPrec: 'Kuantitas maksimal memiliki 4 angka di belakang koma.',
      expInvalid: 'Tanggal kedaluwarsa wajib diisi dan harus lebih besar dari tanggal penerimaan.',
      validationFail: 'Mohon periksa kembali isian formulir yang ditandai merah.',
    }, config.i18n || {});

    const DISCRETE_UNITS = new Set(['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET']);

    function isDiscreteUnit(unitCode) {
      return DISCRETE_UNITS.has(String(unitCode || '').trim().toUpperCase());
    }

    function isWholeNumberInput(rawStr) {
      if (!/^\d+(?:\.0+)?$/.test(rawStr)) {
        return false;
      }
      return Number(rawStr) > 0;
    }

    function exceedsFourDecimals(rawStr) {
      const parts = rawStr.split('.');
      return parts.length === 2 && parts[1].length > 4;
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
        return { className: 'jfn-chip jfn-chip-gray', label: I18N.badgeEmpty };
      }

      if (receiptDate && expiredDate <= receiptDate) {
        return { className: 'jfn-chip jfn-chip-red', label: I18N.badgeGtReceipt };
      }

      const refDate = todayDate || receiptDate;
      const daysLeft = diffDaysYmd(refDate, expiredDate);
      if (daysLeft === null) {
        return { className: 'jfn-chip jfn-chip-gray', label: I18N.badgeInvalid };
      }
      if (daysLeft <= 0) {
        return { className: 'jfn-chip jfn-chip-red', label: I18N.badgeExpired };
      }
      if (daysLeft <= nearExpiryDays) {
        return { className: 'jfn-chip jfn-chip-amber', label: I18N.badgeNearDays.replace('{days}', String(daysLeft)) };
      }
      return { className: 'jfn-chip jfn-chip-green', label: I18N.badgeActive };
    }

    function buildItemOptionsHtml(selectedId = '') {
      let html = `<option value="">${JfnERP.escapeHtml(I18N.selectItem)}</option>`;
      itemsList.forEach((it) => {
        const idStr = String(it.id);
        const sel = idStr === String(selectedId) ? ' selected' : '';
        html += `<option value="${JfnERP.escapeHtml(idStr)}"${sel}>${JfnERP.escapeHtml(`${it.code} • ${it.name}`)}</option>`;
      });
      return html;
    }

    function buildLocationOptionsHtml(selectedId = '') {
      let html = `<option value="">${JfnERP.escapeHtml(I18N.selectLoc)}</option>`;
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
            <span class="jfn-chip jfn-chip-gray js-row-age-badge">${JfnERP.escapeHtml(I18N.badgeEmpty)}</span>
          </div>
        </td>
        <td class="jfn-nowrap">
          <span class="jfn-doc-pill jfn-doc-ret mt-1 js-row-batch-pill">BTH-RM-001</span>
        </td>
        <td class="jfn-nowrap text-end">
          <button type="button" class="btn-jfn-danger-outline btn-jfn-sm js-row-remove" title="${JfnERP.escapeHtml(I18N.removeRow)}" aria-label="${JfnERP.escapeHtml(I18N.removeRow)}">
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

        const discrete = item ? isDiscreteUnit(item.unit_code) : false;
        qtyInp.setAttribute('data-discrete', discrete ? '1' : '0');
        qtyInp.setAttribute('step', discrete ? '1' : '0.01');
        qtyInp.setAttribute('min', discrete ? '1' : '0.0001');
        qtyInp.setAttribute('inputmode', discrete ? 'numeric' : 'decimal');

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
        previewBody.innerHTML = `<tr><td colspan="6" class="text-center jfn-caption py-3">${JfnERP.escapeHtml(I18N.previewEmpty)}</td></tr>`;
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
        JfnERP.toast(I18N.minOneRow, 'warning');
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
      JfnERP.toast(I18N.resetToast, 'info');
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
      const supplierDocVal = supplierType === 'UMKM' ? '' : (supplierRefInput?.value || '').trim();
      const receiptDateVal = (receiptDateInput?.value || '').trim();
      const notesVal = (notesInput?.value || '').trim();

      const clientErrors = {};
      if (!/^\d{4}-\d{2}-\d{2}$/.test(receiptDateVal)) {
        clientErrors.receipt_date = I18N.receiptDateReq;
      }
      if (supplierType === 'PERUSAHAAN') {
        if (supplierDocVal === '') {
          clientErrors.supplier_doc_ref = I18N.supplierDocReq;
        } else if (supplierDocVal.length > 100) {
          clientErrors.supplier_doc_ref = I18N.supplierDocMax;
        }
      }
      if (notesVal.length > 1000) {
        clientErrors.notes = I18N.notesMax;
      }

      rows.forEach((tr, idx) => {
        const itemIdStr = (tr.querySelector('.js-row-item')?.value || '').trim();
        const locIdStr = (tr.querySelector('.js-row-location')?.value || '').trim();
        const qtyRaw = (tr.querySelector('.js-row-qty')?.value || '').trim();
        const expRaw = (tr.querySelector('.js-row-expired')?.value || '').trim();
        const item = itemById.get(itemIdStr);

        if (!itemIdStr || Number(itemIdStr) <= 0) {
          clientErrors[`items.${idx}.item_id`] = I18N.itemReq;
        }
        if (!locIdStr || Number(locIdStr) <= 0) {
          clientErrors[`items.${idx}.location_id`] = I18N.locReq;
        }

        const qtyNum = Number(qtyRaw);
        if (qtyRaw === '' || !Number.isFinite(qtyNum) || qtyNum <= 0) {
          clientErrors[`items.${idx}.qty_received`] = I18N.qtyPos;
        } else if (item && isDiscreteUnit(item.unit_code) && !isWholeNumberInput(qtyRaw)) {
          clientErrors[`items.${idx}.qty_received`] = I18N.qtyDiscrete.replace('{unit}', String(item.unit_code).toUpperCase());
        } else if (exceedsFourDecimals(qtyRaw)) {
          clientErrors[`items.${idx}.qty_received`] = I18N.qtyMaxPrec;
        }

        if (!/^\d{4}-\d{2}-\d{2}$/.test(expRaw) || (receiptDateVal !== '' && expRaw <= receiptDateVal)) {
          clientErrors[`items.${idx}.expired_date`] = I18N.expInvalid;
        }
      });

      if (Object.keys(clientErrors).length > 0) {
        JfnERP.renderFieldErrors(form, clientErrors);
        const firstInvalid = form.querySelector('.is-invalid');
        if (firstInvalid) firstInvalid.focus();
        JfnERP.toast(I18N.validationFail, 'warning');
        return;
      }

      const payload = {
        warehouse_code: 'WH-RM',
        supplier_type: supplierType,
        supplier_doc_ref: supplierType === 'UMKM' ? null : supplierDocVal,
        receipt_date: receiptDateVal,
        notes: notesVal,
        items: itemsPayload,
      };

      const confirmed = await JfnERP.confirm({
        title: I18N.confirmTitle,
        message: I18N.confirmMsg.replace('{count}', String(itemsPayload.length)),
        confirmText: I18N.confirmOk,
        cancelText: I18N.confirmCancel,
        variant: 'primary',
      });

      if (!confirmed) {
        return;
      }

      isSubmitting = true;
      JfnERP.setButtonLoading(submitBtn, true, I18N.submitting);

      try {
        const res = await JfnERP.apiFetch(config.postUrl, {
          method: 'POST',
          domain: 'D2',
          idempotencyKey: currentIdempotencyKey,
          body: payload,
          form,
        });

        JfnERP.toast((res && res.message) || I18N.postedSuccess, 'success');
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
