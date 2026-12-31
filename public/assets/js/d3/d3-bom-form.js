(function () {
  'use strict';
  var form = document.getElementById('bomForm');
  var money = { format: function (value) { return window.D3Format.rupiah(value); } };

  function reindexLevel(section) {
    var level = section.dataset.level;
    section.querySelectorAll('[data-row]').forEach(function (row, index) {
      var select = row.querySelector('[data-item-select]');
      var qty = row.querySelector('[data-qty]');
      var res = row.querySelector('[data-reserve]');
      if (select) select.name = 'items[' + level + '][' + index + '][item_id]';
      if (qty) qty.name = 'items[' + level + '][' + index + '][qty_per_unit]';
      if (res) res.name = 'items[' + level + '][' + index + '][reserve_pct]';
    });
    section.querySelectorAll('[data-qc-row]').forEach(function (row, index) {
      var select = row.querySelector('[data-qc-item-select]');
      var qty = row.querySelector('[data-qc-qty]');
      var basis = row.querySelector('[data-qc-basis]');
      var reserve = row.querySelector('[data-qc-reserve]');
      if (select) select.name = 'qc_items[' + level + '][' + index + '][item_id]';
      if (qty) qty.name = 'qc_items[' + level + '][' + index + '][qty_standard]';
      if (basis) basis.name = 'qc_items[' + level + '][' + index + '][usage_basis]';
      if (reserve) reserve.name = 'qc_items[' + level + '][' + index + '][qty_reserve]';
    });
  }

  function recalculateQc() {
    if (!form) return 0;
    var qcGrand = 0;
    form.querySelectorAll('.ppic-bom-level').forEach(function (section) {
      section.querySelectorAll('[data-qc-row]').forEach(function (row) {
        var select = row.querySelector('[data-qc-item-select]');
        var qty = row.querySelector('[data-qc-qty]');
        var reserve = row.querySelector('[data-qc-reserve]');
        var unit = row.querySelector('[data-qc-unit-display]');
        var subtotal = row.querySelector('[data-qc-subtotal]');
        var option = select && select.options[select.selectedIndex];
        var selected = Boolean(select && select.value);
        var unitCode = option ? (option.dataset.unit || '') : '';
        var isIntUnit = ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'].indexOf(String(unitCode).toUpperCase()) !== -1;
        if (qty) {
          qty.required = selected;
          qty.step = isIntUnit ? '1' : '0.0001';
          qty.inputMode = isIntUnit ? 'numeric' : 'decimal';
          if (isIntUnit) qty.setAttribute('data-jfn-int', '1'); else qty.removeAttribute('data-jfn-int');
        }
        if (reserve) {
          reserve.step = isIntUnit ? '1' : '0.0001';
          reserve.inputMode = isIntUnit ? 'numeric' : 'decimal';
          if (isIntUnit) reserve.setAttribute('data-jfn-int', '1'); else reserve.removeAttribute('data-jfn-int');
        }
        var cost = option && option.dataset.cost ? parseFloat(option.dataset.cost) : 0;
        var standardQty = selected && qty ? Math.max(0, parseFloat(qty.value || '0') || 0) : 0;
        var reserveQty = selected && reserve ? Math.max(0, parseFloat(reserve.value || '0') || 0) : 0;
        var value = (isFinite(cost) ? cost : 0) * (standardQty + reserveQty);
        qcGrand += value;
        if (unit) unit.value = unitCode;
        if (subtotal) subtotal.value = money.format(value);
      });
      reindexLevel(section);
    });
    var qcTotal = document.getElementById('bomQcEstimateTotal');
    if (qcTotal) qcTotal.textContent = money.format(qcGrand);
    return qcGrand;
  }
  window.D3BomFormQc = { recalculate: recalculateQc };

  function recalculate() {
    if (!form) return;
    var grand = 0;
    var recipeGrand = 0;
    form.querySelectorAll('.ppic-bom-level').forEach(function (section) {
      var levelTotal = 0;
      section.querySelectorAll('[data-row]').forEach(function (row) {
        var select = row.querySelector('[data-item-select]');
        var qty = row.querySelector('[data-qty]');
        var res = row.querySelector('[data-reserve]');
        var unit = row.querySelector('[data-unit-display]');
        var subtotal = row.querySelector('[data-subtotal]');
        var option = select && select.options[select.selectedIndex];
        var isJasa = option && option.dataset.type === 'JASA';
        if (res) {
          if (isJasa) {
            res.value = '0';
            res.readOnly = true;
          } else {
            res.readOnly = false;
          }
        }
        var modeEl = document.getElementById('qty_input_mode');
        var batchEl = document.getElementById('simBatchQty');
        var batchDiv = (modeEl && modeEl.value === 'batch') ? Math.max(1, parseFloat(batchEl ? batchEl.value : '1000') || 1) : 1;
        var cost = option && option.dataset.cost ? parseFloat(option.dataset.cost) : 0;
        var amount = (qty ? parseFloat(qty.value || '0') : 0) / batchDiv;
        var resPct = (!isJasa && res) ? (parseFloat(res.value || '0') || 0) : 0;
        var effectiveAmt = (isFinite(amount) ? amount : 0) * (1 + Math.max(0, Math.min(100, resPct)) / 100);
        var value = (isFinite(cost) ? cost : 0) * effectiveAmt;
        recipeGrand += (isFinite(cost) ? cost : 0) * (isFinite(amount) ? amount : 0);
        if (unit) unit.value = option ? (option.dataset.unit || '') : '';
        if (subtotal) subtotal.value = money.format(value);
        // Kalkulator langsung per baris: hasil takaran per 1 PCS dan
        // cadangan Rework per 1 PCS, berubah saat qty batch, takaran,
        // atau persen cadangan diubah, tanpa submit.
        if (subtotal && subtotal.parentElement) {
          var perPcs = subtotal.parentElement.querySelector('[data-row-perpcs]');
          if (!perPcs) {
            perPcs = document.createElement('span');
            perPcs.className = 'd3-row-perpcs';
            perPcs.setAttribute('data-row-perpcs', '');
            perPcs.setAttribute('aria-live', 'polite');
            subtotal.insertAdjacentElement('afterend', perPcs);
          }
          var unitCode = option ? (option.dataset.unit || '') : '';
          var fmtQty = function (v) {
            return v.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 4 });
          };
          var reserveQty = (isFinite(amount) ? amount : 0) * Math.max(0, Math.min(100, resPct)) / 100;
          perPcs.textContent = amount > 0
            ? fmtQty(amount) + ' ' + unitCode + '/pcs, cadangan ' + fmtQty(reserveQty) + ' ' + unitCode + '/pcs'
            : '';
        }
        levelTotal += value;
      });
      var label = section.querySelector('[data-level-total]');
      if (label) label.textContent = money.format(levelTotal) + ' / PCS';
      grand += levelTotal;
      reindexLevel(section);
    });
    var total = document.getElementById('bomEstimateTotal');
    if (total) {
      total.dataset.rawValue = String(grand);
      total.textContent = money.format(grand);
    }
    recalculateQc();
    var l4Total = parseFloat((document.querySelector('[data-l4-total]') || {}).dataset?.l4Total || '0') || 0;
    var plafon = grand + l4Total;
    var recipe = recipeGrand + l4Total;
    var recipeText = document.querySelector('[data-hpp-recipe-text]');
    var plafonText = document.querySelector('[data-hpp-plafon-text]');
    if (recipeText) recipeText.textContent = money.format(recipe);
    if (plafonText) plafonText.textContent = money.format(plafon);
    // Ringkasan sebelum simpan Master BOM.
    var fgSelect = document.getElementById('item_fg_id');
    var productEl = document.querySelector('[data-presave-bom="product"]');
    if (productEl && fgSelect && fgSelect.selectedIndex >= 0) {
      productEl.textContent = fgSelect.options[fgSelect.selectedIndex].textContent.trim() || '-';
    }
    var modeEl2 = document.getElementById('qty_input_mode');
    var batchEl2 = document.getElementById('simBatchQty');
    var modeText = document.querySelector('[data-presave-bom="mode"]');
    if (modeText) {
      modeText.textContent = modeEl2 && modeEl2.value === 'batch'
        ? 'Per Batch (' + (batchEl2 ? batchEl2.value : '1') + ' pcs)'
        : 'Per 1 PCS';
    }
    var warningEl = document.querySelector('[data-presave-bom="warning"]');
    if (warningEl) {
      var warnings = [];
      if (!fgSelect || !fgSelect.value) warnings.push('Produk Jadi belum dipilih.');
      form.querySelectorAll('.ppic-bom-level').forEach(function (section) {
        var filled = 0;
        section.querySelectorAll('[data-row]').forEach(function (row) {
          var sel = row.querySelector('[data-item-select]');
          var q = row.querySelector('[data-qty]');
          if (sel && sel.value && q && parseFloat(q.value || '0') > 0) filled += 1;
        });
        if (filled === 0) warnings.push('Level ' + section.dataset.level + ' belum ada komponen.');
      });
      warnings.push('Sesudah disimpan, BOM berstatus Belum Jadi Default.');
      warningEl.textContent = warnings.join(' ');
      warningEl.hidden = false;
    }
  }

  if (form) form.addEventListener('input', recalculate);
  if (form) form.addEventListener('change', recalculate);
  if (form) form.addEventListener('click', function (event) {
    var addQc = event.target.closest('[data-add-qc-row]');
    if (addQc) {
      var qcSection = addQc.closest('.ppic-bom-level');
      var qcTemplate = qcSection.querySelector('[data-qc-row-template]');
      var qcRowsContainer = qcSection.querySelector('[data-qc-rows]');
      qcRowsContainer.appendChild(qcTemplate.content.cloneNode(true));
      recalculate();
      var addedQcRow = qcRowsContainer.lastElementChild;
      var newQcSelect = addedQcRow ? addedQcRow.querySelector('[data-qc-item-select]') : null;
      if (newQcSelect) newQcSelect.focus();
      return;
    }
    var removeQc = event.target.closest('[data-remove-qc-row]');
    if (removeQc) {
      var qcRows = removeQc.closest('[data-qc-rows]');
      if (qcRows.querySelectorAll('[data-qc-row]').length > 1) {
        removeQc.closest('[data-qc-row]').remove();
      } else {
        var qcRow = removeQc.closest('[data-qc-row]');
        qcRow.querySelector('[data-qc-item-select]').value = '';
        qcRow.querySelector('[data-qc-qty]').value = '';
        qcRow.querySelector('[data-qc-basis]').value = 'PER_INSPECTION';
        qcRow.querySelector('[data-qc-reserve]').value = '0';
      }
      recalculate();
      return;
    }
    var add = event.target.closest('[data-add-row]');
    if (add) {
      var section = add.closest('.ppic-bom-level');
      var template = section.querySelector('[data-row-template]');
      var rowsContainer = section.querySelector('[data-rows]');
      rowsContainer.appendChild(template.content.cloneNode(true));
      recalculate();
      var addedRow = rowsContainer.lastElementChild;
      var newSelect = addedRow ? addedRow.querySelector('[data-item-select]') : null;
      if (newSelect) newSelect.focus();
      return;
    }
    var remove = event.target.closest('[data-remove-row]');
    if (remove) {
      var rows = remove.closest('[data-rows]');
      if (rows.querySelectorAll('[data-row]').length > 1) {
        remove.closest('[data-row]').remove();
      } else {
        var row = remove.closest('[data-row]');
        row.querySelector('[data-item-select]').value = '';
        row.querySelector('[data-qty]').value = '';
        var rEl = row.querySelector('[data-reserve]');
        if (rEl) rEl.value = '0';
      }
      recalculate();
    }
  });
  recalculate();

  // Segmented BOM mode and live output progress.
  var modeSelect = document.getElementById('qty_input_mode');
  var segmented = document.querySelector('[data-d3-segmented]');
  function syncSegmented() {
    if (!modeSelect || !segmented) return;
    var isBatch = modeSelect.value === 'batch';
    segmented.classList.toggle('is-batch', isBatch);
    var batchWrap = document.getElementById('batchQtyWrap');
    if (batchWrap) batchWrap.hidden = !isBatch;
    segmented.querySelectorAll('button[data-mode]').forEach(function (button) {
      var active = button.dataset.mode === modeSelect.value;
      button.classList.toggle('is-active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }
  if (segmented && modeSelect) {
    segmented.querySelectorAll('button[data-mode]').forEach(function (button) {
      button.addEventListener('click', function () {
        if (modeSelect.value === button.dataset.mode) return;
        modeSelect.value = button.dataset.mode;
        modeSelect.dispatchEvent(new Event('change', { bubbles: true }));
        syncSegmented();
      });
    });
    modeSelect.addEventListener('change', syncSegmented);
    syncSegmented();
  }

})();

  (function () {
    const form = document.getElementById('bomForm');
    const stepBtns = Array.from(document.querySelectorAll('[data-step-target]'));
    const panels = Array.from(document.querySelectorAll('[data-step-panel]'));
    // Langkah awal dari server: panel yang tidak disembunyikan adalah
    // langkah error pertama bila submit sebelumnya gagal validasi.
    const serverPanel = panels.find((p) => !p.classList.contains('d-none'));
    let activeStep = serverPanel ? parseInt(serverPanel.getAttribute('data-step-panel') || '0', 10) : 0;
    const isEditMode = form?.dataset.isEdit === 'true';
    const bomI18n = window.D3_BOM_I18N || {};
    let maxUnlockedStep = isEditMode ? Math.max(0, panels.length - 1) : activeStep;

    const notifyStepBlocked = (msg, targetEl) => {
      if (targetEl) {
        // Satu pesan inline di field yang salah, tanpa toast kedua.
        if (window.D3Forms && targetEl.name) window.D3Forms.setFieldError(targetEl, msg);
        else targetEl.classList.add('is-invalid');
        targetEl.focus({ preventScroll: true });
        targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }
      if (window.JfnERP && typeof window.JfnERP.toast === 'function') {
        window.JfnERP.toast(msg, 'warning');
      }
    };
    const clearStepError = (el) => {
      if (!el) return;
      if (window.D3Forms && el.name) window.D3Forms.setFieldError(el, '');
      else el.classList.remove('is-invalid');
    };

    const validateStep = (stepIdx) => {
      const panel = panels.find((p) => parseInt(p.getAttribute('data-step-panel') || '0', 10) === stepIdx);
      if (!panel) return true;
      if (stepIdx === 0) {
        const fgSel = document.getElementById('item_fg_id');
        if (fgSel && !fgSel.value) {
          notifyStepBlocked(bomI18n.step_pick_fg || 'Pilih Produk Barang Jadi (FG) terlebih dahulu sebelum lanjut.', fgSel);
          return false;
        }
        clearStepError(fgSel);
        return true;
      }
      const rows = Array.from(panel.querySelectorAll('[data-row]'));
      if (rows.length === 0) {
        notifyStepBlocked(bomI18n.step_min_item || 'Tambahkan minimal 1 komponen item pada tahap ini.', panel.querySelector('[data-add-row]'));
        return false;
      }
      for (const row of rows) {
        const sel = row.querySelector('[data-item-select]');
        const qty = row.querySelector('[data-qty]');
        if (sel && !sel.value) {
          notifyStepBlocked(bomI18n.step_pick_item || 'Pilih item komponen pada setiap baris sebelum lanjut.', sel);
          return false;
        }
        clearStepError(sel);
        const val = parseFloat(qty?.value || '0');
        if (!qty || !Number.isFinite(val) || val <= 0) {
          notifyStepBlocked(bomI18n.step_qty_gt0 || 'Isi takaran / PCS lebih dari 0 pada setiap baris.', qty);
          return false;
        }
        clearStepError(qty);
      }
      const qcRows = Array.from(panel.querySelectorAll('[data-qc-row]'));
      const qcSeen = new Set();
      for (const row of qcRows) {
        const sel = row.querySelector('[data-qc-item-select]');
        if (!sel || !sel.value) continue;
        if (qcSeen.has(sel.value)) {
          notifyStepBlocked(bomI18n.step_qc_dup || 'Perlengkapan QC yang sama tidak boleh dobel dalam satu tahap.', sel);
          return false;
        }
        qcSeen.add(sel.value);
        const qty = row.querySelector('[data-qc-qty]');
        const qtyVal = parseFloat(qty?.value || '0');
        if (!qty || !Number.isFinite(qtyVal) || qtyVal <= 0) {
          notifyStepBlocked(bomI18n.step_qc_qty_gt0 || 'Isi takaran standar Perlengkapan QC lebih dari 0.', qty);
          return false;
        }
        const reserve = row.querySelector('[data-qc-reserve]');
        const reserveVal = parseFloat(reserve?.value || '0');
        if (!reserve || !Number.isFinite(reserveVal) || reserveVal < 0) {
          notifyStepBlocked(bomI18n.step_qc_res_neg || 'Cadangan Perlengkapan QC tidak boleh negatif.', reserve);
          return false;
        }
      }
      return true;
    };

    const showStep = (idx, skipValidation = false) => {
      const target = Math.max(0, Math.min(panels.length - 1, idx));
      if (!skipValidation && target > activeStep) {
        if (!isEditMode && target > maxUnlockedStep + 1) {
          notifyStepBlocked(bomI18n.step_finish_prev || 'Selesaikan tahap sebelumnya terlebih dahulu.');
          return;
        }
        for (let s = activeStep; s < target; s++) {
          if (!validateStep(s)) return;
        }
      }
      activeStep = target;
      maxUnlockedStep = Math.max(maxUnlockedStep, activeStep);
      panels.forEach((p) => {
        const s = parseInt(p.getAttribute('data-step-panel') || '0', 10);
        p.classList.toggle('d-none', s !== activeStep);
      });
      stepBtns.forEach((b) => {
        const s = parseInt(b.getAttribute('data-step-target') || '0', 10);
        b.classList.toggle('is-active', s === activeStep);
        b.classList.toggle('is-done', s < activeStep);
        b.classList.toggle('is-locked', !isEditMode && s > maxUnlockedStep + 1);
        if (s === activeStep) b.setAttribute('aria-current', 'step');
        else b.removeAttribute('aria-current');
      });
    };

    stepBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        showStep(parseInt(btn.getAttribute('data-step-target') || '0', 10));
      });
    });
    showStep(activeStep, true);

    document.querySelectorAll('[data-step-next]').forEach((btn) => {
      btn.addEventListener('click', () => showStep(activeStep + 1));
    });
    document.querySelectorAll('[data-step-prev]').forEach((btn) => {
      btn.addEventListener('click', () => showStep(activeStep - 1));
    });

    if (form) {
      form.addEventListener('invalid', (e) => {
        const panel = e.target && e.target.closest ? e.target.closest('[data-step-panel]') : null;
        if (panel) {
          const stepIdx = parseInt(panel.getAttribute('data-step-panel') || '0', 10);
          if (stepIdx !== activeStep) showStep(stepIdx);
          if (e.target.classList) e.target.classList.add('is-invalid');
        }
      }, true);
    }

    const unitEl = document.getElementById('bomEstimateTotal');
    const qtyEl  = document.getElementById('simBatchQty');
    const lblEl  = document.getElementById('simBatchLabel');
    const outEl  = document.getElementById('bomBatchEstimateTotal');

    const parseRp = () => parseFloat(unitEl?.dataset.rawValue || '0') || 0;

    const syncSummary = () => {
      document.querySelectorAll('.ppic-bom-level').forEach((sec) => {
        const lvl = sec.getAttribute('data-level');
        const lvlLabel = sec.querySelector('[data-level-total]');
        const sumEl = document.querySelector('[data-summary-level="' + lvl + '"]');
        if (lvlLabel && sumEl) sumEl.textContent = lvlLabel.textContent;
      });
      if (unitEl && qtyEl && outEl) {
        const unitVal = parseRp();
        const qty = Math.max(1, parseFloat(qtyEl.value || '1000') || 1000);
        if (lblEl) lblEl.textContent = qty.toLocaleString('id-ID');
        outEl.value = window.D3Format.rupiah(unitVal * qty);
      }

      const preFg = document.getElementById('preSubFg');
      const preCounts = document.getElementById('preSubCounts');
      const preHpp = document.getElementById('preSubHpp');
      const fgSel = document.getElementById('item_fg_id');
      if (preFg && fgSel) {
        const fgOpt = fgSel.options[fgSel.selectedIndex];
        preFg.textContent = (fgOpt && fgOpt.value) ? fgOpt.textContent : (bomI18n.not_selected || 'Belum dipilih');
      }
      if (preCounts) {
        const countLvl = (n) => {
          let c = 0;
          document.querySelectorAll('.ppic-bom-level[data-level="' + n + '"] [data-item-select]').forEach((s) => {
            if (s.value) c++;
          });
          return c;
        };
        preCounts.textContent = 'L1: ' + countLvl(1) + ' | L2: ' + countLvl(2) + ' | L3: ' + countLvl(3) + ' item';
      }
      if (preHpp && unitEl) {
        preHpp.textContent = unitEl.textContent;
      }
    };

    const modeEl = document.getElementById('qty_input_mode');
    const getBatchDiv = () => (modeEl && modeEl.value === 'batch') ? Math.max(1, parseFloat(qtyEl?.value || '1000') || 1) : 1;
    const updateQtyHeaders = () => {
      const isBatch = modeEl && modeEl.value === 'batch';
      const bVal = Math.max(1, parseInt(qtyEl?.value || '1000', 10) || 1).toLocaleString('id-ID');
      document.querySelectorAll('[data-qty-col-header]').forEach((th) => {
        th.textContent = isBatch
          ? (bomI18n.qty_hdr_batch || 'Takaran Resep / Batch ({batch} PCS)').replace('{batch}', bVal)
          : (bomI18n.qty_hdr_pcs || 'Takaran Resep / PCS');
      });
    };
    let prevMode = modeEl?.value || 'pcs';
    modeEl?.addEventListener('change', () => {
      const nextMode = modeEl.value;
      const bVal = Math.max(1, parseFloat(qtyEl?.value || '1000') || 1);
      if (nextMode !== prevMode && bVal > 1) {
        document.querySelectorAll('.ppic-bom-level [data-qty]').forEach((inp) => {
          const cur = parseFloat(inp.value || '0');
          if (!Number.isFinite(cur) || cur <= 0) return;
          const converted = nextMode === 'batch' ? (cur * bVal) : (cur / bVal);
          inp.value = String(parseFloat(converted.toFixed(4)));
        });
      }
      prevMode = nextMode;
      updateQtyHeaders();
      recalcEstimate();
    });
    qtyEl?.addEventListener('input', updateQtyHeaders);
    updateQtyHeaders();

    const recalcEstimate = () => {
      const div = getBatchDiv();
      let grand = parseFloat(document.querySelector('[data-l4-total]')?.dataset.l4Total || '0') || 0;
      document.querySelectorAll('.ppic-bom-level').forEach((sec) => {
        let levelTotal = 0;
        let hasJasa = false;
        sec.querySelectorAll('[data-row]').forEach((row) => {
          const select = row.querySelector('[data-item-select]');
          const qty = row.querySelector('[data-qty]');
          const res = row.querySelector('[data-reserve]');
          const opt = select?.options[select.selectedIndex];
          const isJasa = opt?.value && opt.dataset.type === 'JASA';
          if (isJasa) hasJasa = true;
          const cost = parseFloat(opt?.dataset.cost || '0') || 0;
          const amount = (parseFloat(qty?.value || '0') || 0) / div;
          const resPct = (!isJasa && res) ? (parseFloat(res.value || '0') || 0) : 0;
          levelTotal += cost * amount * (1 + Math.max(0, Math.min(100, resPct)) / 100);
        });
        const overhead = parseFloat(sec.querySelector('[data-overhead-rate]')?.value || '0') || 0;
        if (!hasJasa && overhead > 0) levelTotal += overhead;
        const label = sec.querySelector('[data-level-total]');
        if (label) label.textContent = window.D3Format.rupiah(levelTotal) + ' / PCS';
        grand += levelTotal;
      });
      if (unitEl) unitEl.textContent = window.D3Format.rupiah(grand);
      window.D3BomFormQc?.recalculate();
      syncSummary();
    };
    form?.addEventListener('input', recalcEstimate);
    form?.addEventListener('change', recalcEstimate);
    form?.addEventListener('click', () => setTimeout(recalcEstimate, 0));
    qtyEl?.addEventListener('input', syncSummary);
    if (unitEl) {
      new MutationObserver(syncSummary).observe(unitEl, { childList: true, characterData: true, subtree: true });
    }
    form?.addEventListener('input', syncSummary);
    form?.addEventListener('change', syncSummary);
    setTimeout(recalcEstimate, 80);

    // Local draft: explicit resume or discard, never applied silently.
    let bomDraft = null;
    if (form && window.D3Draft) {
      bomDraft = window.D3Draft.attach(form, {
        key: form.dataset.draftKey || 'bom-create',
        serverDataPresent: form.dataset.hasOld === '1',
        collect: () => ({
          item_fg_id: document.getElementById('item_fg_id')?.value || '',
          qty_input_mode: document.getElementById('qty_input_mode')?.value || 'pcs',
          batch_qty: document.getElementById('simBatchQty')?.value || '',
          notes: document.getElementById('notes')?.value || '',
          rows: Array.from(form.querySelectorAll('.ppic-bom-level')).flatMap((section) =>
            Array.from(section.querySelectorAll('[data-row]')).map((row) => ({
              level: section.dataset.level,
              item_id: row.querySelector('[data-item-select]')?.value || '',
              qty: row.querySelector('[data-qty]')?.value || '',
              reserve: row.querySelector('[data-reserve]')?.value || '0',
            }))
          ),
          qc_rows: Array.from(form.querySelectorAll('.ppic-bom-level')).flatMap((section) =>
            Array.from(section.querySelectorAll('[data-qc-row]')).map((row) => ({
              level: section.dataset.level,
              item_id: row.querySelector('[data-qc-item-select]')?.value || '',
              qty_standard: row.querySelector('[data-qc-qty]')?.value || '',
              usage_basis: row.querySelector('[data-qc-basis]')?.value || 'PER_INSPECTION',
              qty_reserve: row.querySelector('[data-qc-reserve]')?.value || '0',
            }))
          ),
        }),
        apply: (data) => {
          if (!data) return;
          const setValue = (id, value) => {
            const el = document.getElementById(id);
            if (el && value !== undefined) el.value = value;
          };
          setValue('item_fg_id', data.item_fg_id);
          setValue('simBatchQty', data.batch_qty);
          setValue('notes', data.notes);
          const modeEl = document.getElementById('qty_input_mode');
          if (modeEl && data.qty_input_mode && modeEl.value !== data.qty_input_mode) {
            modeEl.value = data.qty_input_mode;
            modeEl.dispatchEvent(new Event('change', { bubbles: true }));
          }
          const byLevel = {};
          (data.rows || []).forEach((row) => {
            byLevel[row.level] = byLevel[row.level] || [];
            byLevel[row.level].push(row);
          });
          Object.entries(byLevel).forEach(([level, rows]) => {
            const section = form.querySelector('.ppic-bom-level[data-level="' + level + '"]');
            if (!section) return;
            const container = section.querySelector('[data-rows]');
            const template = section.querySelector('[data-row-template]');
            while (container.querySelectorAll('[data-row]').length < rows.length && template) {
              container.appendChild(template.content.cloneNode(true));
            }
            while (container.querySelectorAll('[data-row]').length > rows.length) {
              container.lastElementChild?.remove();
            }
            container.querySelectorAll('[data-row]').forEach((rowEl, idx) => {
              const saved = rows[idx] || {};
              const select = rowEl.querySelector('[data-item-select]');
              const qty = rowEl.querySelector('[data-qty]');
              const reserve = rowEl.querySelector('[data-reserve]');
              if (select) select.value = saved.item_id || '';
              if (qty) qty.value = saved.qty || '';
              if (reserve) reserve.value = saved.reserve || '0';
            });
          });
          const qcByLevel = {};
          (data.qc_rows || []).forEach((row) => {
            qcByLevel[row.level] = qcByLevel[row.level] || [];
            qcByLevel[row.level].push(row);
          });
          Object.entries(qcByLevel).forEach(([level, rows]) => {
            const section = form.querySelector('.ppic-bom-level[data-level="' + level + '"]');
            if (!section) return;
            const container = section.querySelector('[data-qc-rows]');
            const template = section.querySelector('[data-qc-row-template]');
            if (!container) return;
            while (container.querySelectorAll('[data-qc-row]').length < rows.length && template) {
              container.appendChild(template.content.cloneNode(true));
            }
            while (container.querySelectorAll('[data-qc-row]').length > Math.max(1, rows.length)) {
              container.lastElementChild?.remove();
            }
            container.querySelectorAll('[data-qc-row]').forEach((rowEl, idx) => {
              const saved = rows[idx] || {};
              const select = rowEl.querySelector('[data-qc-item-select]');
              const qty = rowEl.querySelector('[data-qc-qty]');
              const basis = rowEl.querySelector('[data-qc-basis]');
              const reserve = rowEl.querySelector('[data-qc-reserve]');
              if (select) select.value = saved.item_id || '';
              if (qty) qty.value = saved.qty_standard || '';
              if (basis) basis.value = saved.usage_basis || 'PER_INSPECTION';
              if (reserve) reserve.value = saved.qty_reserve || '0';
            });
          });
          recalcEstimate();
        },
      });
      // Draft kept until the server accepts the submit; a rejected submit must not lose it.
    }

    document.querySelectorAll('[data-apply-reserve]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const sec = btn.closest('.ppic-bom-level');
        if (!sec) return;
        const pct = parseFloat(sec.querySelector('[data-reserve-pct]')?.value || '0');
        if (!Number.isFinite(pct) || pct <= 0 || pct > 100) {
          window.JfnERP?.toast?.(bomI18n.res_pct_invalid || 'Persentase cadangan harus antara 1% sampai 100%.', 'warning');
          return;
        }
        let updated = 0;
        sec.querySelectorAll('[data-row]').forEach((row) => {
          const sel = row.querySelector('[data-item-select]');
          const qtyEl = row.querySelector('[data-qty]');
          const resEl = row.querySelector('[data-reserve]');
          const opt = sel?.options[sel.selectedIndex];
          const val = parseFloat(qtyEl?.value || '0');
          if (opt?.value && opt.dataset.type !== 'JASA' && Number.isFinite(val) && val > 0 && resEl) {
            resEl.value = String(pct);
            resEl.dispatchEvent(new Event('input', { bubbles: true }));
            updated++;
          }
        });
        if (updated === 0) {
          window.JfnERP?.toast?.(bomI18n.res_no_rm || 'Isi item bahan baku (RM) dan takaran > 0 terlebih dahulu.', 'warning');
          return;
        }
        recalcEstimate();
        window.JfnERP?.toast?.(
          (bomI18n.res_applied || 'Cadangan Rework {count} bahan RM L{level} diset ke {pct}% (terpisah dari takaran resep).')
            .replace('{count}', String(updated))
            .replace('{level}', String(sec.dataset.level || ''))
            .replace('{pct}', String(pct)),
          'success'
        );
      });
    });
  })();
