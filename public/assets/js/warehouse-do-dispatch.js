/*!
 * Barang Keluar DO Interactive Scripts (Domain D2 / UC-19)
 * Lokasi: public/assets/js/warehouse-do-dispatch.js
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

  function toFixed4(val) {
    const num = Number(val);
    if (!Number.isFinite(num)) return '0.0000';
    return num.toFixed(4);
  }

  document.addEventListener('DOMContentLoaded', () => {
    // 1. Date-range validation guard on history filter form (VAL-091)
    const filterForm = document.getElementById('doDispatchFilterForm');
    const startInp = document.getElementById('doStartDate');
    const endInp = document.getElementById('doEndDate');
    const idxI18nEl = document.getElementById('doDispatchIndexI18n');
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

    // 2. Picking & Dispatch Posting Form (process.php)
    const configEl = document.getElementById('doDispatchFormConfig');
    const form = document.getElementById('doDispatchForm');
    if (configEl && form) {
      initDispatchForm(configEl, form);
    }
  });

  function initDispatchForm(configEl, form) {
    let config;
    try {
      config = JSON.parse(configEl.textContent || '{}');
    } catch (_) {
      return;
    }

    const I18N = Object.assign({
      noBalanceOpt: 'Tidak ada saldo tersedia',
      badgeEnough: 'Cukup',
      badgeNoBal: 'Tidak Ada Saldo',
      badgeDup: 'Batch/Rak Duplikat',
      badgeQtyZero: 'Qty ≤ 0',
      badgeExceed: 'Melebihi Saldo',
      pickedMatch: 'Terpilih: {sum} / {target} PCS (Sesuai)',
      pickedMismatch: 'Terpilih: {sum} / {target} PCS (Belum Sesuai)',
      previewEmpty: 'Belum ada baris alokasi picking yang valid.',
      chkQtyErr: 'Pastikan jumlah fisik sesuai dokumen DO sebelum posting.',
      chkPackErr: 'Pastikan kemasan utuh dan siap muat sebelum posting.',
      errBatchReq: 'Batch dan lokasi rak wajib dipilih pada setiap baris picking.',
      errDup: 'Kombinasi batch dan lokasi rak tidak boleh duplikat dalam satu item DO.',
      errQtyPos: 'Qty picking harus berupa angka lebih dari 0.',
      errExceed: 'Kuantitas keluar melebihi saldo tersedia pada rak/batch terkait.',
      errTotalMis: 'Total kuantitas alokasi batch dan lokasi rak harus sama dengan target PCS Delivery Order.',
      confirmTitle: 'Posting Barang Keluar {doc}?',
      confirmMsg: 'Stok dari {wh} akan dipotong secara permanen, status DO menjadi Kirim, dan progres SO akan diperbarui.',
      confirmOk: 'Ya, Posting Kirim',
      postedSuccess: 'Barang Keluar DO berhasil diposting.',
      btnRemove: 'Hapus',
      errQtyDiscrete: 'Kuantitas untuk satuan PCS harus berupa bilangan bulat tanpa desimal.',
      errNotesMax: 'Catatan pengiriman maksimal 255 karakter.',
      badgeDecimal: 'Harus Bilangan Bulat',
    }, config.i18n || {});

    const previewBody = document.getElementById('doMutationPreviewBody');
    const submitBtn = document.getElementById('btnPostDispatch');
    const notesInp = document.getElementById('inputDispatchNotes');
    const chkPhysQty = document.getElementById('chkPhysQtyMatch');
    const chkPhysPack = document.getElementById('chkPhysPackaging');

    let currentIdempotencyKey = JfnERP.generateIdempotencyKey();
    let isSubmitting = false;

    const itemConfigsByDoi = {};
    (Array.isArray(config.items) ? config.items : []).forEach((it) => {
      itemConfigsByDoi[String(it.delivery_order_item_id)] = it;
    });

    function buildBalanceOptionsHtml(balances, selectedBatchId, selectedLocationId) {
      if (!Array.isArray(balances) || balances.length === 0) {
        return `<option value="">${JfnERP.escapeHtml(I18N.noBalanceOpt)}</option>`;
      }
      return balances
        .map((bal) => {
          const isSelected =
            Number(bal.batch_id) === Number(selectedBatchId) &&
            Number(bal.location_id) === Number(selectedLocationId);
          const expDisplay = bal.expired_date ? JfnERP.formatDate(bal.expired_date) : '-';
          const label = `${bal.batch_number} • ${bal.location_code} (Exp: ${expDisplay} | Saldo: ${formatIdQty(bal.qty_on_hand)} PCS)`;
          return `<option value="${bal.batch_id}|${bal.location_id}" data-batch-id="${bal.batch_id}" data-batch-number="${JfnERP.escapeHtml(bal.batch_number)}" data-location-id="${bal.location_id}" data-location-code="${JfnERP.escapeHtml(bal.location_code)}" data-expired-date="${JfnERP.escapeHtml(bal.expired_date || '')}" data-saldo="${JfnERP.escapeHtml(bal.qty_on_hand)}" ${isSelected ? 'selected' : ''}>${JfnERP.escapeHtml(label)}</option>`;
        })
        .join('');
    }

    function createPickingRowHtml(doiId, balances, defaultBal, defaultQty) {
      const selBatchId = defaultBal ? defaultBal.batch_id : (balances[0]?.batch_id || '');
      const selLocId = defaultBal ? defaultBal.location_id : (balances[0]?.location_id || '');
      const locCode = defaultBal ? defaultBal.location_code : (balances[0]?.location_code || '-');
      const expDate = defaultBal ? defaultBal.expired_date : (balances[0]?.expired_date || '');
      const saldo = defaultBal ? defaultBal.qty_on_hand : (balances[0]?.qty_on_hand || '0');
      const qtyVal = defaultQty !== undefined && Number(defaultQty) > 0
        ? String(Math.round(Number(defaultQty)))
        : '';

      return `
        <tr class="js-picking-row" data-doi-id="${JfnERP.escapeHtml(doiId)}">
          <td>
            <select class="form-select form-select-sm jfn-mono js-picking-balance" aria-label="Batch dan Rak" ${balances.length === 0 ? 'disabled' : 'required'}>
              ${buildBalanceOptionsHtml(balances, selBatchId, selLocId)}
            </select>
          </td>
          <td class="jfn-mono jfn-nowrap js-picking-rack">${JfnERP.escapeHtml(locCode)}</td>
          <td class="jfn-nowrap js-picking-exp">${expDate ? JfnERP.escapeHtml(JfnERP.formatDate(expDate)) : '-'}</td>
          <td class="jfn-num text-secondary js-picking-saldo">${formatIdQty(saldo)}</td>
          <td class="jfn-num">
            <input type="number"
                   step="1"
                   min="1"
                   inputmode="numeric"
                   data-discrete="1"
                   value="${JfnERP.escapeHtml(qtyVal)}"
                   class="form-control form-control-sm jfn-qty-input js-picking-qty ms-auto"
                   aria-label="Qty Picking PCS"
                   ${balances.length === 0 ? 'disabled' : 'required'}>
          </td>
          <td class="jfn-nowrap fw-semibold">PCS</td>
          <td class="jfn-nowrap js-picking-row-status">
            <span class="jfn-chip jfn-chip-green">${JfnERP.escapeHtml(I18N.badgeEnough)}</span>
          </td>
          <td class="text-center jfn-nowrap">
            <button type="button" class="btn-jfn-danger-outline btn-jfn-sm js-btn-remove-row" title="${JfnERP.escapeHtml(I18N.btnRemove)}">${JfnERP.escapeHtml(I18N.btnRemove)}</button>
          </td>
        </tr>
      `;
    }

    function syncAll() {
      const previewRows = [];
      let allMatched = true;

      Object.keys(itemConfigsByDoi).forEach((doiId) => {
        const itemCfg = itemConfigsByDoi[doiId];
        const targetBase = Number(itemCfg.qty_delivered_base || 0);
        const tbody = form.querySelector(`.js-picking-tbody[data-doi-id="${doiId}"]`);
        const totalBadge = form.querySelector(`.js-picking-total-badge[data-doi-id="${doiId}"]`);
        if (!tbody) return;

        const rows = Array.from(tbody.querySelectorAll('tr.js-picking-row'));
        const seenKeys = {};
        let sumItem = 0;

        rows.forEach((tr) => {
          const sel = tr.querySelector('.js-picking-balance');
          const rackCell = tr.querySelector('.js-picking-rack');
          const expCell = tr.querySelector('.js-picking-exp');
          const saldoCell = tr.querySelector('.js-picking-saldo');
          const qtyInp = tr.querySelector('.js-picking-qty');
          const statusCell = tr.querySelector('.js-picking-row-status');
          const removeBtn = tr.querySelector('.js-btn-remove-row');

          if (removeBtn) {
            removeBtn.disabled = rows.length <= 1;
          }

          const opt = sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
          const batchId = opt ? String(opt.dataset.batchId || '') : '';
          const batchNo = opt ? String(opt.dataset.batchNumber || '-') : '-';
          const locId = opt ? String(opt.dataset.locationId || '') : '';
          const locCode = opt ? String(opt.dataset.locationCode || '-') : '-';
          const expDate = opt ? String(opt.dataset.expiredDate || '') : '';
          const saldo = opt ? Number(opt.dataset.saldo || 0) : 0;

          if (rackCell) rackCell.textContent = locCode;
          if (expCell) expCell.textContent = expDate ? JfnERP.formatDate(expDate) : '-';
          if (saldoCell) saldoCell.textContent = formatIdQty(saldo);

          const qtyRaw = qtyInp ? qtyInp.value.trim() : '';
          const qty = Number(qtyRaw);
          const isWhole = /^\d+(?:\.0+)?$/.test(qtyRaw) && qty > 0;
          if (Number.isFinite(qty) && qty > 0) {
            sumItem += qty;
          }

          const comboKey = `${batchId}:${locId}`;
          const isDup = batchId !== '' && locId !== '' && Boolean(seenKeys[comboKey]);
          if (batchId !== '' && locId !== '') {
            seenKeys[comboKey] = true;
          }

          let rowValid = true;
          let badgeHtml = `<span class="jfn-chip jfn-chip-green">${JfnERP.escapeHtml(I18N.badgeEnough)}</span>`;

          if (!batchId || !locId) {
            rowValid = false;
            badgeHtml = `<span class="jfn-chip jfn-chip-red">${JfnERP.escapeHtml(I18N.badgeNoBal)}</span>`;
          } else if (isDup) {
            rowValid = false;
            badgeHtml = `<span class="jfn-chip jfn-chip-red">${JfnERP.escapeHtml(I18N.badgeDup)}</span>`;
          } else if (qtyRaw === '' || !Number.isFinite(qty) || qty <= 0) {
            rowValid = false;
            badgeHtml = `<span class="jfn-chip jfn-chip-amber">${JfnERP.escapeHtml(I18N.badgeQtyZero)}</span>`;
          } else if (!isWhole) {
            rowValid = false;
            badgeHtml = `<span class="jfn-chip jfn-chip-red">${JfnERP.escapeHtml(I18N.badgeDecimal)}</span>`;
          } else if (qty - saldo > 0.0001) {
            rowValid = false;
            badgeHtml = `<span class="jfn-chip jfn-chip-red">${JfnERP.escapeHtml(I18N.badgeExceed)}</span>`;
          }

          if (!rowValid) {
            allMatched = false;
          }

          if (statusCell) {
            statusCell.innerHTML = badgeHtml;
          }

          if (batchId && locId && Number.isFinite(qty) && qty > 0) {
            previewRows.push({
              warehouseCode: config.sourceWarehouse || 'WH-FG',
              locationCode: locCode,
              batchNumber: batchNo,
              soLabel: config.doType === 'REJECT' ? '— (WH-DEFECT)' : (config.soNumber || '-'),
              qty: qty,
            });
          }
        });

        const diff = Math.abs(sumItem - targetBase);
        const itemMatch = diff <= 0.0001;
        if (!itemMatch) {
          allMatched = false;
        }

        if (totalBadge) {
          if (itemMatch) {
            totalBadge.className = 'jfn-chip jfn-chip-green jfn-mono js-picking-total-badge';
            totalBadge.textContent = I18N.pickedMatch
              .replace('{sum}', formatIdQty(sumItem))
              .replace('{target}', formatIdQty(targetBase));
          } else {
            totalBadge.className = 'jfn-chip jfn-chip-amber jfn-mono js-picking-total-badge';
            totalBadge.textContent = I18N.pickedMismatch
              .replace('{sum}', formatIdQty(sumItem))
              .replace('{target}', formatIdQty(targetBase));
          }
        }
      });

      if (previewBody) {
        if (previewRows.length === 0) {
          previewBody.innerHTML = `<tr><td colspan="6" class="text-center text-secondary py-3">${JfnERP.escapeHtml(I18N.previewEmpty)}</td></tr>`;
        } else {
          previewBody.innerHTML = previewRows
            .map(
              (r) => `
              <tr>
                <td class="jfn-mono jfn-nowrap">${JfnERP.escapeHtml(r.warehouseCode)} / ${JfnERP.escapeHtml(r.locationCode)}</td>
                <td class="jfn-mono jfn-nowrap">${JfnERP.escapeHtml(r.batchNumber)}</td>
                <td class="jfn-mono jfn-nowrap">${JfnERP.escapeHtml(r.soLabel)}</td>
                <td class="jfn-num text-secondary">0</td>
                <td class="jfn-num fw-bold text-danger">${formatIdQty(r.qty)}</td>
                <td class="jfn-nowrap fw-semibold">PCS</td>
              </tr>
            `
            )
            .join('');
        }
      }

      if (submitBtn) {
        submitBtn.disabled = !allMatched || isSubmitting;
      }
    }

    form.addEventListener('change', (e) => {
      if (e.target.classList.contains('js-picking-balance')) {
        syncAll();
      }
    });

    form.addEventListener('input', (e) => {
      if (e.target.classList.contains('js-picking-qty')) {
        syncAll();
      }
    });

    form.addEventListener('click', (e) => {
      const addBtn = e.target.closest('.js-btn-add-picking');
      if (addBtn) {
        const doiId = String(addBtn.dataset.doiId || '');
        const itemCfg = itemConfigsByDoi[doiId];
        const tbody = form.querySelector(`.js-picking-tbody[data-doi-id="${doiId}"]`);
        if (itemCfg && tbody) {
          const balances = itemCfg.eligible_balances || [];
          const usedCombos = new Set(
            Array.from(tbody.querySelectorAll('.js-picking-balance')).map((s) => s.value)
          );
          const nextBal = balances.find((b) => !usedCombos.has(`${b.batch_id}|${b.location_id}`)) || balances[0] || null;
          tbody.insertAdjacentHTML('beforeend', createPickingRowHtml(doiId, balances, nextBal, 0));
          syncAll();
        }
        return;
      }

      const rmBtn = e.target.closest('.js-btn-remove-row');
      if (rmBtn) {
        const tbody = rmBtn.closest('tbody');
        if (tbody && tbody.querySelectorAll('tr.js-picking-row').length > 1) {
          rmBtn.closest('tr.js-picking-row').remove();
          syncAll();
        }
      }
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isSubmitting) return;

      JfnERP.clearFieldErrors(form);

      if (chkPhysQty && !chkPhysQty.checked) {
        JfnERP.toast(I18N.chkQtyErr, 'warning');
        chkPhysQty.focus();
        return;
      }
      if (chkPhysPack && !chkPhysPack.checked) {
        JfnERP.toast(I18N.chkPackErr, 'warning');
        chkPhysPack.focus();
        return;
      }

      const notesVal = notesInp ? notesInp.value.trim() : '';
      if (notesVal.length > 255) {
        notesInp?.classList.add('is-invalid');
        JfnERP.toast(I18N.errNotesMax, 'warning');
        notesInp?.focus();
        return;
      }

      const allocations = [];
      let clientError = null;

      Object.keys(itemConfigsByDoi).forEach((doiId) => {
        const itemCfg = itemConfigsByDoi[doiId];
        const targetBase = Number(itemCfg.qty_delivered_base || 0);
        const tbody = form.querySelector(`.js-picking-tbody[data-doi-id="${doiId}"]`);
        if (!tbody) return;

        const seenCombos = new Set();
        let sumItem = 0;

        tbody.querySelectorAll('tr.js-picking-row').forEach((tr) => {
          const sel = tr.querySelector('.js-picking-balance');
          const qtyInp = tr.querySelector('.js-picking-qty');
          const opt = sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
          const batchId = opt ? Number(opt.dataset.batchId || 0) : 0;
          const locId = opt ? Number(opt.dataset.locationId || 0) : 0;
          const saldo = opt ? Number(opt.dataset.saldo || 0) : 0;
          const qtyRaw = qtyInp ? qtyInp.value.trim() : '';
          const qty = Number(qtyRaw);

          if (!batchId || !locId) {
            clientError = I18N.errBatchReq;
            return;
          }
          const comboKey = `${batchId}:${locId}`;
          if (seenCombos.has(comboKey)) {
            clientError = I18N.errDup;
            return;
          }
          seenCombos.add(comboKey);

          if (qtyRaw === '' || !Number.isFinite(qty) || qty <= 0) {
            qtyInp?.classList.add('is-invalid');
            clientError = I18N.errQtyPos;
            return;
          }
          if (!/^\d+(?:\.0+)?$/.test(qtyRaw)) {
            qtyInp?.classList.add('is-invalid');
            clientError = I18N.errQtyDiscrete;
            return;
          }
          if (qty - saldo > 0.0001) {
            qtyInp?.classList.add('is-invalid');
            clientError = I18N.errExceed;
            return;
          }

          sumItem += qty;
          allocations.push({
            delivery_order_item_id: Number(doiId),
            batch_id: batchId,
            location_id: locId,
            sales_order_id: config.doType === 'REJECT' ? null : Number(config.salesOrderId),
            qty_picked: toFixed4(qty),
          });
        });

        if (!clientError && Math.abs(sumItem - targetBase) > 0.0001) {
          clientError = I18N.errTotalMis;
        }
      });

      if (clientError) {
        JfnERP.toast(clientError, 'warning');
        return;
      }

      const confirmed = await JfnERP.confirm({
        title: I18N.confirmTitle.replace('{doc}', String(config.doNumber || '')),
        message: I18N.confirmMsg.replace('{wh}', String(config.sourceWarehouse || 'WH-FG')),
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
            notes: notesVal,
            allocations: allocations,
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
        syncAll();
      }
    });

    syncAll();
  }
})(window, document);
