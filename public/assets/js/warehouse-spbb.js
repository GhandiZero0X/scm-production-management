/*!
 * SPBB FEFO Interactive UI, Accordion, Live Stock Mutation Preview & Posting
 * Lokasi: public/assets/js/warehouse-spbb.js
 */
(function (window, document) {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    // 1. PRO Group Accordion Toggle (index.php) - delegated so AJAX updates preserve toggle behavior
    document.addEventListener('click', (e) => {
      const btn = e.target && e.target.closest ? e.target.closest('.js-pro-accordion-toggle') : null;
      if (!btn) return;
      const group = btn.closest('.jfn-pro-group');
      if (!group) return;
      const willCollapse = !group.classList.contains('is-collapsed');
      group.classList.toggle('is-collapsed', willCollapse);
      btn.setAttribute('aria-expanded', willCollapse ? 'false' : 'true');
    });

    // 2. Date-range validation guard on history filter (VAL-091)
    const filterForm = document.getElementById('spbbFilterForm');
    const startDateInp = document.getElementById('spbbStartDate');
    const endDateInp = document.getElementById('spbbEndDate');
    const idxI18nEl = document.getElementById('spbbIndexI18n');
    let idxI18n = { dateRangeError: 'Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.' };
    if (idxI18nEl) {
      try {
        idxI18n = Object.assign(idxI18n, JSON.parse(idxI18nEl.textContent || '{}'));
      } catch (_) {}
    }
    if (filterForm && startDateInp && endDateInp) {
      filterForm.addEventListener('submit', (e) => {
        if (startDateInp.value && endDateInp.value && startDateInp.value > endDateInp.value) {
          e.preventDefault();
          JfnERP.toast(idxI18n.dateRangeError, 'warning');
          startDateInp.focus();
        }
      });
    }

    // 3. Single SPBB document selector on Print Preview (show.php)
    const docSelect = document.getElementById('selectSpbbDoc');
    if (docSelect) {
      docSelect.addEventListener('change', () => {
        if (docSelect.value) {
          window.location.assign(docSelect.value);
        }
      });
    }

    // 4. Live FEFO & Mutation Preview Engine (process.php)
    const configEl = document.getElementById('spbbProcessConfig');
    const processForm = document.getElementById('spbbProcessForm');
    const previewBody = document.getElementById('spbbMutationPreviewBody');
    const submitBtn = document.getElementById('btnSubmitSpbb');
    const postingDateInp = document.getElementById('inputPostingDate');
    const postingNotesInp = document.getElementById('inputPostingNotes');

    if (!configEl || !processForm || !previewBody) {
      return;
    }

    let config;
    try {
      config = JSON.parse(configEl.textContent || '{}');
    } catch (_) {
      return;
    }

    const spbbType = String(config.spbbType || 'AWAL');
    const isWoQc = spbbType === 'WO_QC';
    const itemsMeta = Array.isArray(config.items) ? config.items : [];
    const I18N = Object.assign({
      fulfilled: 'Terpenuhi',
      fulfilledSplit: 'Terpenuhi (Split {count} Batch)',
      shortQty: 'Kurang {qty} {unit}',
      excessQty: 'Berlebih +{qty} {unit}',
      previewEmpty: 'Isi kuantitas keluar pada batch aktif untuk melihat pratinjau mutasi stok.',
      qtyExceed: 'Qty keluar batch {batch} tidak boleh negatif atau melebihi saldo ({max}).',
      minOneAlloc: 'Minimal satu alokasi batch dengan Qty Keluar > 0 wajib diisi.',
      qtyMismatch: 'Total Qty Keluar untuk {code} ({got}) harus sama dengan Qty Diminta ({req}).',
      confirmTitle: 'Posting {doc}?',
      confirmMsgProd: 'Dokumen {doc} akan memotong stok WH-RM dan memindahkannya ke WH-PROD dengan nomor Batch/Lot & kedaluwarsa asli dalam 1 transaksi atomik.',
      confirmMsgQc: 'Dokumen {doc} akan mengeluarkan perlengkapan inspeksi langsung dari WH-RM tanpa masuk WH-PROD.',
      confirmOk: 'Ya, Posting SPBB',
      confirmCancel: 'Periksa Kembali',
      submitting: 'Memposting...',
      postedSuccess: 'SPBB {doc} berhasil diposting.',
      postingDateReq: 'Tanggal posting SPBB wajib diisi dengan format yang valid.',
      qtyDiscrete: 'Kuantitas untuk satuan {unit} harus berupa bilangan bulat tanpa desimal.',
      qtyMaxPrec: 'Kuantitas maksimal memiliki 4 angka di belakang koma.',
      notesMax: 'Catatan posting SPBB maksimal 255 karakter.',
      destLocReq: 'Lokasi tujuan pada WH-PROD wajib dipilih.',
    }, config.i18n || {});

    let currentIdempotencyKey = JfnERP.generateIdempotencyKey();
    let isSubmitting = false;

    function getDestLocationForItem(itemId) {
      const sel = processForm.querySelector(`.js-spbb-dest-select[data-item-id="${itemId}"]`);
      if (!sel) return { id: null, code: 'Tim QC' };
      const opt = sel.options[sel.selectedIndex];
      return {
        id: Number(sel.value || 0),
        code: opt ? String(opt.dataset.code || opt.textContent || '-') : '-',
      };
    }

    function syncFefoAndPreview() {
      const allRows = Array.from(processForm.querySelectorAll('tr.js-spbb-alloc-row'));
      const previewRowsHtml = [];
      const sumByItem = new Map();
      const batchesByItem = new Map();

      allRows.forEach((tr) => {
        const itemId = String(tr.dataset.itemId || '');
        const isExpired = tr.dataset.expired === '1';
        const qtyInp = tr.querySelector('.js-spbb-qty-input');
        const qtyVal = isExpired || !qtyInp ? 0 : Number(qtyInp.value || 0);

        if (!sumByItem.has(itemId)) {
          sumByItem.set(itemId, 0);
          batchesByItem.set(itemId, []);
        }

        if (Number.isFinite(qtyVal) && qtyVal > 0 && !isExpired) {
          sumByItem.set(itemId, sumByItem.get(itemId) + qtyVal);
          batchesByItem.get(itemId).push({
            itemId,
            itemCode: String(tr.dataset.itemCode || ''),
            itemName: String(tr.dataset.itemName || ''),
            unitCode: String(tr.dataset.unitCode || ''),
            batchId: Number(tr.dataset.batchId || 0),
            batchNumber: String(tr.dataset.batchNumber || ''),
            locationId: Number(tr.dataset.locationId || 0),
            locationCode: String(tr.dataset.locationCode || ''),
            qtyOnHand: Number(tr.dataset.qtyOnHand || 0),
            qtyIssued: qtyVal,
          });
        }
      });

      // Update per-item fulfillment status badges (for AWAL/LANJUTAN)
      processForm.querySelectorAll('.js-spbb-item-group').forEach((grp) => {
        const itemId = String(grp.dataset.itemId || '');
        const unitCode = String(grp.dataset.unitCode || '');
        const qtyReq = Number(grp.dataset.qtyRequested || 0);
        const totalAllocated = sumByItem.get(itemId) || 0;
        const activeBatches = batchesByItem.get(itemId) || [];
        const statusEl = grp.querySelector('.js-spbb-item-status');
        if (!statusEl) return;

        const diff = totalAllocated - qtyReq;
        if (Math.abs(diff) <= 0.0001) {
          statusEl.className = 'jfn-chip jfn-chip-green js-spbb-item-status';
          statusEl.textContent = activeBatches.length > 1
            ? I18N.fulfilledSplit.replace('{count}', String(activeBatches.length))
            : I18N.fulfilled;
        } else if (diff < 0) {
          statusEl.className = 'jfn-chip jfn-chip-red js-spbb-item-status';
          statusEl.textContent = I18N.shortQty
            .replace('{qty}', JfnERP.formatNumber(Math.abs(diff), 2))
            .replace('{unit}', unitCode);
        } else {
          statusEl.className = 'jfn-chip jfn-chip-amber js-spbb-item-status';
          statusEl.textContent = I18N.excessQty
            .replace('{qty}', JfnERP.formatNumber(diff, 2))
            .replace('{unit}', unitCode);
        }
      });

      // Build Pratinjau Mutasi Stok rows
      itemsMeta.forEach((item) => {
        const itemId = String(item.item_id);
        const lines = batchesByItem.get(itemId) || [];
        if (lines.length === 0) return;

        const dest = getDestLocationForItem(itemId);
        let totalInQty = 0;
        const batchLabels = [];

        lines.forEach((line) => {
          totalInQty += line.qtyIssued;
          batchLabels.push(line.batchNumber);
          const qtyFmt = JfnERP.formatNumber(line.qtyIssued, 2);

          previewRowsHtml.push(`
            <tr>
              <td class="jfn-nowrap jfn-mono">WH-RM / ${JfnERP.escapeHtml(line.locationCode)}</td>
              <td class="jfn-nowrap jfn-mono">${JfnERP.escapeHtml(line.batchNumber)}</td>
              <td>${JfnERP.escapeHtml(line.itemName)}</td>
              <td class="jfn-num jfn-caption">0</td>
              <td class="jfn-num fw-bold text-danger">${JfnERP.escapeHtml(qtyFmt)}</td>
              <td class="jfn-nowrap jfn-mono fw-semibold">${JfnERP.escapeHtml(line.unitCode)}</td>
            </tr>
          `);
        });

        if (!isWoQc && totalInQty > 0) {
          const inQtyFmt = JfnERP.formatNumber(totalInQty, 2);
          previewRowsHtml.push(`
            <tr>
              <td class="jfn-nowrap jfn-mono">WH-PROD / ${JfnERP.escapeHtml(dest.code)}</td>
              <td class="jfn-nowrap jfn-mono">${JfnERP.escapeHtml(batchLabels.join(' & '))}</td>
              <td>${JfnERP.escapeHtml(item.item_name)}</td>
              <td class="jfn-num fw-bold text-success">${JfnERP.escapeHtml(inQtyFmt)}</td>
              <td class="jfn-num jfn-caption">0</td>
              <td class="jfn-nowrap jfn-mono fw-semibold">${JfnERP.escapeHtml(item.unit_code)}</td>
            </tr>
          `);
        }
      });

      if (previewRowsHtml.length === 0) {
        previewBody.innerHTML = `<tr><td colspan="6" class="text-center py-3 jfn-caption">${JfnERP.escapeHtml(I18N.previewEmpty)}</td></tr>`;
      } else {
        previewBody.innerHTML = previewRowsHtml.join('');
      }
    }

    processForm.addEventListener('input', (e) => {
      if (e.target.closest('.js-spbb-qty-input')) {
        e.target.classList.remove('is-invalid');
        syncFefoAndPreview();
      }
    });

    processForm.addEventListener('change', (e) => {
      if (e.target.closest('.js-spbb-dest-select, .js-spbb-qty-input')) {
        e.target.classList.remove('is-invalid');
        syncFefoAndPreview();
      }
    });

    processForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isSubmitting) return;

      JfnERP.clearFieldErrors(processForm);

      const postingDateVal = (postingDateInp?.value || '').trim();
      if (!/^\d{4}-\d{2}-\d{2}$/.test(postingDateVal)) {
        postingDateInp?.classList.add('is-invalid');
        JfnERP.toast(I18N.postingDateReq, 'warning');
        postingDateInp?.focus();
        return;
      }

      const postingNotesVal = postingNotesInp ? postingNotesInp.value.trim() : '';
      if (postingNotesVal.length > 255) {
        postingNotesInp?.classList.add('is-invalid');
        JfnERP.toast(I18N.notesMax, 'warning');
        postingNotesInp?.focus();
        return;
      }

      const allocations = [];
      const sumByItem = new Map();
      let hasValidationIssue = false;

      const rows = Array.from(processForm.querySelectorAll('tr.js-spbb-alloc-row'));
      for (const tr of rows) {
        const isExpired = tr.dataset.expired === '1';
        if (isExpired) continue;

        const qtyInp = tr.querySelector('.js-spbb-qty-input');
        const rawVal = (qtyInp?.value || '').trim();
        const qtyNum = Number(rawVal);

        if (rawVal === '' || (Number.isFinite(qtyNum) && qtyNum === 0)) {
          continue;
        }

        const maxAvail = Number(tr.dataset.qtyOnHand || 0);
        if (!Number.isFinite(qtyNum) || qtyNum < 0 || qtyNum > maxAvail + 0.00001) {
          qtyInp?.classList.add('is-invalid');
          JfnERP.toast(
            I18N.qtyExceed
              .replace('{batch}', String(tr.dataset.batchNumber || ''))
              .replace('{max}', JfnERP.formatNumber(maxAvail, 2)),
            'warning'
          );
          qtyInp?.focus();
          hasValidationIssue = true;
          break;
        }

        const isDiscrete = tr.dataset.discrete === '1' || qtyInp?.dataset.discrete === '1';
        if (isDiscrete && !/^\d+(?:\.0+)?$/.test(rawVal)) {
          qtyInp?.classList.add('is-invalid');
          JfnERP.toast(
            I18N.qtyDiscrete.replace('{unit}', String(tr.dataset.unitCode || 'PCS').toUpperCase()),
            'warning'
          );
          qtyInp?.focus();
          hasValidationIssue = true;
          break;
        }

        const decParts = rawVal.split('.');
        if (decParts.length === 2 && decParts[1].length > 4) {
          qtyInp?.classList.add('is-invalid');
          JfnERP.toast(I18N.qtyMaxPrec, 'warning');
          qtyInp?.focus();
          hasValidationIssue = true;
          break;
        }

        const itemId = Number(tr.dataset.itemId || 0);
        const dest = getDestLocationForItem(String(itemId));
        if (!isWoQc && (!dest.id || dest.id <= 0)) {
          JfnERP.toast(I18N.destLocReq, 'warning');
          hasValidationIssue = true;
          break;
        }
        sumByItem.set(String(itemId), (sumByItem.get(String(itemId)) || 0) + qtyNum);

        allocations.push({
          item_id: itemId,
          batch_id: Number(tr.dataset.batchId || 0),
          source_location_id: Number(tr.dataset.locationId || 0),
          dest_location_id: isWoQc ? null : dest.id,
          qty_issued: rawVal,
        });
      }

      if (hasValidationIssue) return;

      if (allocations.length === 0) {
        JfnERP.toast(I18N.minOneAlloc, 'warning');
        return;
      }

      for (const item of itemsMeta) {
        const req = Number(item.qty_requested || 0);
        const got = sumByItem.get(String(item.item_id)) || 0;
        if (Math.abs(got - req) > 0.0001) {
          JfnERP.toast(
            I18N.qtyMismatch
              .replace('{code}', String(item.item_code || ''))
              .replace('{got}', JfnERP.formatNumber(got, 2))
              .replace('{req}', JfnERP.formatNumber(req, 2)),
            'warning'
          );
          return;
        }
      }

      const confirmMsg = (isWoQc ? I18N.confirmMsgQc : I18N.confirmMsgProd)
        .replace('{doc}', String(config.spbbNumber || ''));

      const confirmed = await JfnERP.confirm({
        title: I18N.confirmTitle.replace('{doc}', String(config.spbbNumber || '')),
        message: confirmMsg,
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
          body: {
            posting_date: (postingDateInp?.value || '').trim(),
            posting_notes: postingNotesInp ? postingNotesInp.value.trim() : null,
            allocations,
          },
          form: processForm,
        });

        JfnERP.toast((res && res.message) || I18N.postedSuccess.replace('{doc}', String(config.spbbNumber || '')), 'success');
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

    // Initial render
    syncFefoAndPreview();
  });
})(window, document);
