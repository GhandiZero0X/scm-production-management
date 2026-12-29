/*!
 * IR Receipt & Return Receipt Interactive Scripts (Domain D2 / UC-17)
 * Lokasi: public/assets/js/warehouse-receipts.js
 */
(function (window, document) {
  'use strict';

  function formatIdQty(val) {
    const num = Number(val);
    if (!Number.isFinite(num)) return '0,00';
    return new Intl.NumberFormat('id-ID', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    }).format(num);
  }

  document.addEventListener('DOMContentLoaded', () => {
    // -------------------------------------------------------------------------
    // 1. Index Filter Date-Range Guard (VAL-091)
    // -------------------------------------------------------------------------
    const filterForm = document.getElementById('receiptFilterForm');
    const startInp = document.getElementById('receiptStartDate')
      || document.getElementById('receiptStartDateReturn');
    const endInp = document.getElementById('receiptEndDate')
      || document.getElementById('receiptEndDateReturn');
    const idxI18nEl = document.getElementById('receiptIndexI18n');
    let idxI18n = { dateRangeError: 'Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.' };
    if (idxI18nEl) {
      try {
        idxI18n = Object.assign(idxI18n, JSON.parse(idxI18nEl.textContent || '{}'));
      } catch (_) {}
    }
    if (filterForm && startInp && endInp) {
      filterForm.addEventListener('submit', (e) => {
        if (startInp.value && endInp.value && startInp.value > endInp.value) {
          e.preventDefault();
          JfnERP.toast(idxI18n.dateRangeError, 'warning');
          startInp.focus();
        }
      });
    }

    // -------------------------------------------------------------------------
    // 2. IR Receipt Form (ir_form.php)
    // -------------------------------------------------------------------------
    const irConfigEl = document.getElementById('irFormConfig');
    const irForm = document.getElementById('irReceiptForm');
    if (irConfigEl && irForm) {
      initIrReceiptForm(irConfigEl, irForm);
    }

    // -------------------------------------------------------------------------
    // 3. Return Receipt Form (return_form.php)
    // -------------------------------------------------------------------------
    const rrConfigEl = document.getElementById('returnFormConfig');
    const rrForm = document.getElementById('returnReceiptForm');
    if (rrConfigEl && rrForm) {
      initReturnReceiptForm(rrConfigEl, rrForm);
    }
  });

  function initIrReceiptForm(configEl, form) {
    let config;
    try {
      config = JSON.parse(configEl.textContent || '{}');
    } catch (_) {
      return;
    }

    const I18N = Object.assign({
      prioLabel: 'Prioritas #{prio}',
      previewEmpty: 'Tidak ada mutasi stok yang akan diposting.',
      modalSoTitle: 'Rincian Barang — {so}',
      modalGood: '{qty} Bagus',
      modalEmpty: 'Belum ada qty diterima untuk SO ini.',
      accepted: 'Accepted',
      rejected: 'Rejected',
      dateReq: 'Tanggal terima wajib diisi.',
      expReq: 'Tanggal kedaluwarsa produk jadi wajib diisi dan harus lebih besar dari tanggal terima.',
      confirmTitle: 'Posting IR Receipt {doc}?',
      confirmMsg: 'Stok Accepted akan masuk ke WH-FG (terkunci per SO), Rejected ke WH-DEFECT, dan Hold tetap dikarantina QC.',
      confirmOk: 'Ya, Posting IR Receipt',
      postedSuccess: 'IR Receipt berhasil diposting.',
      fgLocReq: 'Lokasi rak tujuan pada WH-FG wajib dipilih.',
      defLocReq: 'Lokasi rak tujuan pada WH-DEFECT wajib dipilih.',
    }, config.i18n || {});

    const previewBody = document.getElementById('irMutationPreviewBody');
    const receiptDateInp = document.getElementById('inputIrReceiptDate');
    const expiredDateInp = document.getElementById('inputIrExpiredDate')
      || document.getElementById('inputIrExpiredDateReject');
    const defectSelect = document.getElementById('selectDefectLocation');
    const submitBtn = document.getElementById('btnPostIrReceipt');

    let currentIdempotencyKey = JfnERP.generateIdempotencyKey();
    let isSubmitting = false;

    function getSelectedLocationLabel(selectEl) {
      if (!selectEl) return '-';
      const opt = selectEl.options[selectEl.selectedIndex];
      return opt ? String(opt.dataset.code || opt.textContent || '-') : '-';
    }

    function syncIrPreview() {
      if (!previewBody) return;
      const rows = [];
      const expDate = expiredDateInp ? expiredDateInp.value : (config.defaultExpiredDate || '-');
      const expDisplay = expDate ? JfnERP.formatDate(expDate) : '-';

      const distributions = Array.isArray(config.soDistribution) ? config.soDistribution : [];
      distributions.forEach((dist) => {
        const qty = Number(dist.qty_received || 0);
        if (qty <= 0) return;

        const sel = form.querySelector(`.js-fg-loc-select[data-so-id="${dist.sales_order_id}"]`);
        const locCode = getSelectedLocationLabel(sel);

        rows.push(`
          <tr>
            <td class="jfn-mono jfn-nowrap">WH-FG / ${JfnERP.escapeHtml(locCode)}</td>
            <td class="jfn-mono jfn-nowrap">${JfnERP.escapeHtml(config.previewFgBatchNo || '-')}</td>
            <td class="jfn-mono jfn-nowrap">${JfnERP.escapeHtml(dist.so_number)} (${JfnERP.escapeHtml(I18N.prioLabel.replace('{prio}', String(dist.priority_order)))})</td>
            <td class="jfn-nowrap">${JfnERP.escapeHtml(expDisplay)}</td>
            <td class="jfn-num fw-bold text-success">${formatIdQty(qty)}</td>
            <td class="jfn-num text-secondary">0,00</td>
            <td class="jfn-nowrap">${JfnERP.escapeHtml(config.unitCode || 'PCS')}</td>
          </tr>
        `);
      });

      const rejectedQty = Number(config.postableRejected || 0);
      if (rejectedQty > 0) {
        const defLocCode = getSelectedLocationLabel(defectSelect);
        rows.push(`
          <tr>
            <td class="jfn-mono jfn-nowrap">WH-DEFECT / ${JfnERP.escapeHtml(defLocCode)}</td>
            <td class="jfn-mono jfn-nowrap">${JfnERP.escapeHtml(config.previewDefectBatchNo || '-')}</td>
            <td class="text-secondary">—</td>
            <td class="jfn-nowrap">${JfnERP.escapeHtml(expDisplay)}</td>
            <td class="jfn-num fw-bold text-success">${formatIdQty(rejectedQty)}</td>
            <td class="jfn-num text-secondary">0,00</td>
            <td class="jfn-nowrap">${JfnERP.escapeHtml(config.unitCode || 'PCS')}</td>
          </tr>
        `);
      }

      if (rows.length === 0) {
        previewBody.innerHTML = `<tr><td colspan="7" class="text-center text-secondary py-3">${JfnERP.escapeHtml(I18N.previewEmpty)}</td></tr>`;
      } else {
        previewBody.innerHTML = rows.join('');
      }
    }

    form.querySelectorAll('.js-fg-loc-select').forEach((sel) => {
      sel.addEventListener('change', syncIrPreview);
    });
    if (defectSelect) defectSelect.addEventListener('change', syncIrPreview);
    if (expiredDateInp) expiredDateInp.addEventListener('change', syncIrPreview);
    syncIrPreview();

    // Modal "Lihat Barang SO"
    const modalEl = document.getElementById('modalSoDetail');
    const modalInstance = modalEl && window.bootstrap ? new window.bootstrap.Modal(modalEl) : null;
    form.querySelectorAll('.js-btn-so-detail').forEach((btn) => {
      btn.addEventListener('click', () => {
        if (!modalInstance) return;
        const soId = Number(btn.dataset.soId || 0);
        const distributions = Array.isArray(config.soDistribution) ? config.soDistribution : [];
        const dist = distributions.find((d) => Number(d.sales_order_id) === soId);
        if (!dist) return;

        const titleEl = document.getElementById('modalSoTitle');
        const subtitleEl = document.getElementById('modalSoSubtitle');
        const prioEl = document.getElementById('modalSoPrio');
        const mOrderEl = document.getElementById('modalMetricOrder');
        const mAllocEl = document.getElementById('modalMetricAlloc');
        const mFulfEl = document.getElementById('modalMetricFulfill');
        const tbodyEl = document.getElementById('modalSoTableBody');

        if (titleEl) titleEl.textContent = I18N.modalSoTitle.replace('{so}', String(dist.so_number || ''));
        if (subtitleEl) subtitleEl.textContent = `${dist.customer_name} • ${config.proNumber || '-'}`;
        if (prioEl) prioEl.textContent = I18N.prioLabel.replace('{prio}', String(dist.priority_order));
        if (mOrderEl) mOrderEl.textContent = `${formatIdQty(dist.so_qty_ordered_base)} ${config.unitCode || 'PCS'}`;
        if (mAllocEl) mAllocEl.textContent = `${formatIdQty(dist.qty_allocated)} ${config.unitCode || 'PCS'}`;
        if (mFulfEl) {
          const recQty = Number(dist.qty_received || 0);
          mFulfEl.innerHTML = `<span class="text-success">${JfnERP.escapeHtml(I18N.modalGood.replace('{qty}', formatIdQty(recQty)))}</span>`;
        }

        if (tbodyEl) {
          const sel = form.querySelector(`.js-fg-loc-select[data-so-id="${soId}"]`);
          const locCode = getSelectedLocationLabel(sel);
          const rowsHtml = [];

          if (Number(dist.qty_received || 0) > 0) {
            rowsHtml.push(`
              <tr>
                <td>
                  <div class="jfn-mono text-secondary">${JfnERP.escapeHtml(config.itemCode || '')}</div>
                  <div class="fw-medium">${JfnERP.escapeHtml(config.itemName || '')}</div>
                </td>
                <td><span class="jfn-chip jfn-chip-green">${JfnERP.escapeHtml(I18N.accepted)}</span></td>
                <td class="jfn-num">${formatIdQty(dist.so_qty_ordered_base)}</td>
                <td class="jfn-num fw-bold text-success">${formatIdQty(dist.qty_received)}</td>
                <td>${JfnERP.escapeHtml(config.unitCode || 'PCS')}</td>
                <td class="jfn-mono jfn-nowrap">WH-FG / ${JfnERP.escapeHtml(locCode)}</td>
                <td class="jfn-mono jfn-nowrap">${JfnERP.escapeHtml(config.previewFgBatchNo || '-')}</td>
              </tr>
            `);
          }

          if (Number(config.postableRejected || 0) > 0) {
            const defLocCode = getSelectedLocationLabel(defectSelect);
            rowsHtml.push(`
              <tr>
                <td>
                  <div class="jfn-mono text-secondary">${JfnERP.escapeHtml(config.itemCode || '')}</div>
                  <div class="fw-medium">${JfnERP.escapeHtml(config.itemName || '')}</div>
                </td>
                <td><span class="jfn-chip jfn-chip-red">${JfnERP.escapeHtml(I18N.rejected)}</span></td>
                <td class="jfn-num">${formatIdQty(dist.so_qty_ordered_base)}</td>
                <td class="jfn-num fw-bold text-danger">${formatIdQty(config.postableRejected)}</td>
                <td>${JfnERP.escapeHtml(config.unitCode || 'PCS')}</td>
                <td class="jfn-mono jfn-nowrap">WH-DEFECT / ${JfnERP.escapeHtml(defLocCode)}</td>
                <td class="jfn-mono jfn-nowrap">${JfnERP.escapeHtml(config.previewDefectBatchNo || '-')}</td>
              </tr>
            `);
          }

          tbodyEl.innerHTML = rowsHtml.join('') || `<tr><td colspan="7" class="text-center text-secondary py-3">${JfnERP.escapeHtml(I18N.modalEmpty)}</td></tr>`;
        }

        modalInstance.show();
      });
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isSubmitting) return;

      JfnERP.clearFieldErrors(form);

      const receiptDate = receiptDateInp ? receiptDateInp.value : '';
      const expiredDate = expiredDateInp ? expiredDateInp.value : '';
      if (!receiptDate) {
        receiptDateInp?.classList.add('is-invalid');
        JfnERP.toast(I18N.dateReq, 'warning');
        if (receiptDateInp) receiptDateInp.focus();
        return;
      }

      if (!expiredDate || expiredDate <= receiptDate) {
        receiptDateInp?.classList.add('is-invalid');
        JfnERP.toast(I18N.expReq, 'warning');
        if (receiptDateInp) receiptDateInp.focus();
        return;
      }

      const fgLocations = {};
      let missingFgLoc = null;
      form.querySelectorAll('.js-fg-loc-select').forEach((sel) => {
        const soId = sel.dataset.soId;
        if (soId && sel.value && Number(sel.value) > 0) {
          fgLocations[soId] = Number(sel.value);
        } else if (soId && !missingFgLoc) {
          missingFgLoc = sel;
        }
      });

      if (missingFgLoc) {
        missingFgLoc.classList.add('is-invalid');
        JfnERP.toast(I18N.fgLocReq, 'warning');
        missingFgLoc.focus();
        return;
      }

      const defectLocId = defectSelect ? Number(defectSelect.value || 0) : null;
      if (Number(config.postableRejected || 0) > 0 && (!defectLocId || defectLocId <= 0)) {
        defectSelect?.classList.add('is-invalid');
        JfnERP.toast(I18N.defLocReq, 'warning');
        defectSelect?.focus();
        return;
      }

      const confirmed = await JfnERP.confirm({
        title: I18N.confirmTitle.replace('{doc}', String(config.previewIrReceiptNo || '')),
        message: I18N.confirmMsg,
        confirmText: I18N.confirmOk,
        variant: 'primary',
      });
      if (!confirmed) return;

      isSubmitting = true;
      if (submitBtn) submitBtn.disabled = true;

      try {
        const res = await JfnERP.apiFetch(config.postUrl, {
          method: 'POST',
          domain: 'D2',
          idempotencyKey: currentIdempotencyKey,
          body: {
            inspection_report_id: Number(config.irId),
            hold_resolution_id: config.holdResolutionId ? Number(config.holdResolutionId) : null,
            receipt_date: receiptDate,
            expired_date: expiredDate,
            fg_locations: fgLocations,
            defect_location_id: defectLocId,
          },
          form,
        });

        JfnERP.toast(res.message || I18N.postedSuccess, 'success');
        const targetUrl = res?.data?.redirect_url;
        if (targetUrl) {
          window.setTimeout(() => window.location.assign(targetUrl), 550);
        }
      } catch (err) {
        if (err && err.status !== 409) {
          currentIdempotencyKey = JfnERP.generateIdempotencyKey();
        }
      } finally {
        isSubmitting = false;
        if (submitBtn) submitBtn.disabled = false;
      }
    });
  }

  function initReturnReceiptForm(configEl, form) {
    let config;
    try {
      config = JSON.parse(configEl.textContent || '{}');
    } catch (_) {
      return;
    }

    const I18N = Object.assign({
      dateReq: 'Tanggal terima retur wajib diisi.',
      qtyInvalid: 'Kuantitas diterima harus > 0 dan tidak boleh melebihi {max} PCS.',
      expReq: 'Tanggal kedaluwarsa barang retur wajib diisi sesuai batch asal atau kemasan fisik.',
      locReq: 'Lokasi rak WH-DEFECT wajib dipilih.',
      confirmTitle: 'Posting Return Receipt {doc}?',
      confirmMsg: 'Barang retur akan masuk ke WH-DEFECT, mengurangi progres terkirim Sales Order terkait, dan memperbarui status retur menjadi Dalam Penggantian.',
      confirmOk: 'Ya, Posting Return Receipt',
      postedSuccess: 'Return Receipt berhasil diposting.',
      qtyDiscrete: 'Kuantitas untuk satuan {unit} harus berupa bilangan bulat tanpa desimal.',
      notesMax: 'Catatan penerimaan retur maksimal 1000 karakter.',
    }, config.i18n || {});

    const previewBody = document.getElementById('rrMutationPreviewBody');
    const receiptDateInp = document.getElementById('inputRrReceiptDate');
    const notesInp = document.getElementById('inputRrNotes');
    const submitBtn = document.getElementById('btnPostReturnReceipt');

    let currentIdempotencyKey = JfnERP.generateIdempotencyKey();
    let isSubmitting = false;

    function syncReturnPreview() {
      if (!previewBody) return;
      const rows = [];
      const itemRows = form.querySelectorAll('tr.js-rr-item-row');

      itemRows.forEach((tr) => {
        const unitCode = tr.dataset.unitCode || 'PCS';
        const qtyInp = tr.querySelector('.js-rr-qty-input');
        const locSel = tr.querySelector('.js-rr-loc-select');
        const srcBatchSel = tr.querySelector('.js-rr-src-batch-select');
        const expInp = tr.querySelector('.js-rr-exp-input');

        const qty = qtyInp ? Number(qtyInp.value || 0) : 0;
        const locOpt = locSel ? locSel.options[locSel.selectedIndex] : null;
        const locCode = locOpt ? String(locOpt.dataset.code || locOpt.textContent || '-') : '-';
        const srcOpt = srcBatchSel ? srcBatchSel.options[srcBatchSel.selectedIndex] : null;
        const srcBatchNo = srcOpt ? String(srcOpt.dataset.batchNumber || '-') : '—';
        const expVal = expInp && expInp.value ? JfnERP.formatDate(expInp.value) : '-';

        rows.push(`
          <tr>
            <td class="jfn-mono jfn-nowrap">WH-DEFECT / ${JfnERP.escapeHtml(locCode)}</td>
            <td class="jfn-mono jfn-nowrap">${JfnERP.escapeHtml(config.previewBatchNo || '-')}</td>
            <td class="jfn-mono jfn-nowrap">${JfnERP.escapeHtml(srcBatchNo)}</td>
            <td class="jfn-nowrap">${JfnERP.escapeHtml(expVal)}</td>
            <td class="jfn-num fw-bold text-success">${formatIdQty(qty)}</td>
            <td class="jfn-num text-secondary">0</td>
            <td class="jfn-nowrap fw-semibold">${JfnERP.escapeHtml(unitCode)}</td>
          </tr>
        `);
      });

      previewBody.innerHTML = rows.join('');
    }

    form.querySelectorAll('.js-rr-src-batch-select').forEach((sel) => {
      sel.addEventListener('change', () => {
        const tr = sel.closest('tr.js-rr-item-row');
        if (!tr) return;
        const opt = sel.options[sel.selectedIndex];
        const expDate = opt ? opt.dataset.expiredDate : '';
        const expInp = tr.querySelector('.js-rr-exp-input');
        if (expInp && expDate) {
          expInp.value = expDate;
        }
        syncReturnPreview();
      });
    });

    form.querySelectorAll('.js-rr-qty-input, .js-rr-loc-select, .js-rr-exp-input').forEach((el) => {
      el.addEventListener('input', syncReturnPreview);
      el.addEventListener('change', syncReturnPreview);
    });
    syncReturnPreview();

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isSubmitting) return;

      JfnERP.clearFieldErrors(form);

      const receiptDate = receiptDateInp ? receiptDateInp.value : '';
      if (!receiptDate) {
        receiptDateInp?.classList.add('is-invalid');
        JfnERP.toast(I18N.dateReq, 'warning');
        if (receiptDateInp) receiptDateInp.focus();
        return;
      }

      const notesVal = notesInp ? notesInp.value.trim() : '';
      if (notesVal.length > 1000) {
        notesInp?.classList.add('is-invalid');
        JfnERP.toast(I18N.notesMax, 'warning');
        if (notesInp) notesInp.focus();
        return;
      }

      const itemsPayload = [];
      let hasError = false;

      form.querySelectorAll('tr.js-rr-item-row').forEach((tr) => {
        if (hasError) return;
        const sriId = Number(tr.dataset.sriId || 0);
        const maxQty = Number(tr.dataset.maxQty || 0);
        const unitCode = String(tr.dataset.unitCode || 'PCS');
        const isDiscrete = tr.dataset.discrete === '1';
        const qtyInp = tr.querySelector('.js-rr-qty-input');
        const locSel = tr.querySelector('.js-rr-loc-select');
        const srcBatchSel = tr.querySelector('.js-rr-src-batch-select');
        const srcBatchHidden = tr.querySelector('.js-rr-src-batch-hidden');
        const expInp = tr.querySelector('.js-rr-exp-input');

        const qtyRaw = qtyInp ? qtyInp.value.trim() : '';
        const qtyVal = Number(qtyRaw);
        if (qtyRaw === '' || !Number.isFinite(qtyVal) || qtyVal <= 0 || qtyVal > maxQty) {
          qtyInp?.classList.add('is-invalid');
          JfnERP.toast(I18N.qtyInvalid.replace('{max}', formatIdQty(maxQty)), 'warning');
          if (qtyInp) qtyInp.focus();
          hasError = true;
          return;
        }

        if (isDiscrete && !/^\d+(?:\.0+)?$/.test(qtyRaw)) {
          qtyInp?.classList.add('is-invalid');
          JfnERP.toast(I18N.qtyDiscrete.replace('{unit}', unitCode.toUpperCase()), 'warning');
          if (qtyInp) qtyInp.focus();
          hasError = true;
          return;
        }

        const expVal = expInp ? expInp.value.trim() : '';
        if (!expVal) {
          expInp?.classList.add('is-invalid');
          JfnERP.toast(I18N.expReq, 'warning');
          if (expInp) expInp.focus();
          hasError = true;
          return;
        }

        const locId = locSel ? Number(locSel.value || 0) : 0;
        if (locId <= 0) {
          locSel?.classList.add('is-invalid');
          JfnERP.toast(I18N.locReq, 'warning');
          if (locSel) locSel.focus();
          hasError = true;
          return;
        }

        const srcBatchId = srcBatchSel
          ? (srcBatchSel.value ? Number(srcBatchSel.value) : null)
          : (srcBatchHidden && srcBatchHidden.value ? Number(srcBatchHidden.value) : null);

        itemsPayload.push({
          sales_return_item_id: sriId,
          qty_received: isDiscrete ? String(Math.round(qtyVal)) : qtyVal.toFixed(4),
          location_id: locId,
          source_batch_id: srcBatchId,
          expired_date: expVal,
        });
      });

      if (hasError || itemsPayload.length === 0) return;

      const confirmed = await JfnERP.confirm({
        title: I18N.confirmTitle.replace('{doc}', String(config.previewRrNumber || '')),
        message: I18N.confirmMsg,
        confirmText: I18N.confirmOk,
        variant: 'primary',
      });
      if (!confirmed) return;

      isSubmitting = true;
      if (submitBtn) submitBtn.disabled = true;

      try {
        const res = await JfnERP.apiFetch(config.postUrl, {
          method: 'POST',
          domain: 'D2',
          idempotencyKey: currentIdempotencyKey,
          body: {
            sales_return_id: Number(config.salesReturnId),
            warehouse_code: 'WH-DEFECT',
            receipt_date: receiptDate,
            notes: notesVal,
            items: itemsPayload,
          },
          form,
        });

        JfnERP.toast(res.message || I18N.postedSuccess, 'success');
        const targetUrl = res?.data?.redirect_url;
        if (targetUrl) {
          window.setTimeout(() => window.location.assign(targetUrl), 550);
        }
      } catch (err) {
        if (err && err.status !== 409) {
          currentIdempotencyKey = JfnERP.generateIdempotencyKey();
        }
      } finally {
        isSubmitting = false;
        if (submitBtn) submitBtn.disabled = false;
      }
    });
  }
})(window, document);
