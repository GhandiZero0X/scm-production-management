(function () {
  var itemSelect = document.getElementById('item_id');
  var unitDisplay = document.getElementById('unit_display');
  function syncUnit() {
    if (!itemSelect || !unitDisplay) return;
    var option = itemSelect.options[itemSelect.selectedIndex];
    unitDisplay.value = option ? (option.dataset.unit || '') : '';
  }
  if (itemSelect) {
    itemSelect.addEventListener('change', syncUnit);
    syncUnit();
  }

  var form = document.getElementById('bomForm');
  var money = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 2 });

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
  }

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
        levelTotal += value;
      });
      var label = section.querySelector('[data-level-total]');
      if (label) label.textContent = money.format(levelTotal) + ' / PCS';
      grand += levelTotal;
      reindexLevel(section);
    });
    var total = document.getElementById('bomEstimateTotal');
    if (total) {
      var nextTxt = money.format(grand);
      if (total.textContent !== nextTxt) {
        total.textContent = nextTxt;
        total.classList.remove('is-live-updated');
        void total.offsetWidth;
        total.classList.add('is-live-updated');
      }
    }
    var l4Total = parseFloat((document.querySelector('[data-l4-total]') || {}).dataset?.l4Total || '0') || 0;
    var plafon = grand + l4Total;
    var recipe = recipeGrand + l4Total;
    var recipeBar = document.querySelector('[data-hpp-recipe-bar]');
    var plafonBar = document.querySelector('[data-hpp-plafon-bar]');
    var recipeText = document.querySelector('[data-hpp-recipe-text]');
    var plafonText = document.querySelector('[data-hpp-plafon-text]');
    if (recipeBar) recipeBar.style.setProperty('--fill', (plafon > 0 ? Math.min(100, recipe / plafon * 100) : 0) + '%');
    if (plafonBar) plafonBar.style.setProperty('--fill', plafon > 0 ? '100%' : '0%');
    if (recipeText) recipeText.textContent = money.format(recipe);
    if (plafonText) plafonText.textContent = money.format(plafon);
  }

  if (form) form.addEventListener('input', recalculate);
  if (form) form.addEventListener('change', recalculate);
  if (form) form.addEventListener('click', function (event) {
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

  // Fancy Production interactions: segmented BOM mode, live WIP gauge, subtle tilt.
  var modeSelect = document.getElementById('qty_input_mode');
  var segmented = document.querySelector('[data-d3-segmented]');
  function syncSegmented() {
    if (!modeSelect || !segmented) return;
    var isBatch = modeSelect.value === 'batch';
    segmented.classList.toggle('is-batch', isBatch);
    segmented.querySelectorAll('button[data-mode]').forEach(function (button) {
      var active = button.dataset.mode === modeSelect.value;
      button.classList.toggle('is-active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    document.body.classList.toggle('is-batch-mode', isBatch);
    var formEl = document.getElementById('bomForm');
    if (formEl) formEl.classList.toggle('is-batch-mode', isBatch);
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

  document.querySelectorAll('[data-wip-gauge-input]').forEach(function (input) {
    var target = parseFloat(input.dataset.qtyTarget || '0') || 0;
    var fill = document.querySelector('[data-wip-gauge-fill]');
    var label = document.querySelector('[data-wip-gauge-label]');
    function syncGauge() {
      var value = parseFloat(input.value || '0') || 0;
      var pct = target > 0 ? Math.max(0, Math.min(100, value / target * 100)) : 0;
      if (fill) fill.style.setProperty('--fill', pct + '%');
      if (label) label.textContent = pct.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '% dari target';
    }
    input.addEventListener('input', syncGauge);
    syncGauge();
  });

  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var finePointer = window.matchMedia('(pointer: fine)').matches;
  if (!reduceMotion && finePointer) {
    document.querySelectorAll('.jfn-kpi-card, .wo-step-card, .ppic-wizard-step').forEach(function (card) {
      card.addEventListener('pointermove', function (event) {
        var rect = card.getBoundingClientRect();
        var x = (event.clientX - rect.left) / rect.width - 0.5;
        var y = (event.clientY - rect.top) / rect.height - 0.5;
        card.style.setProperty('--tilt-y', (x * 4).toFixed(2) + 'deg');
        card.style.setProperty('--tilt-x', (-y * 4).toFixed(2) + 'deg');
      });
      card.addEventListener('pointerleave', function () {
        card.style.setProperty('--tilt-x', '0deg');
        card.style.setProperty('--tilt-y', '0deg');
      });
    });
  }
})();

(function () {
  // Analog utility meters follow meter_start and meter_end inputs.
  document.querySelectorAll('[data-utility-meter]').forEach(function (meter) {
    var row = document.querySelector('tr[data-jasa-row][data-snapshot-id="' + meter.dataset.utilityMeter + '"]');
    if (!row) return;
    var startInput = row.querySelector('.meter-start');
    var endInput = row.querySelector('.meter-end');
    var needle = meter.querySelector('[data-meter-needle]');
    var label = meter.querySelector('[data-meter-label]');
    var expected = Math.max(0, parseFloat(meter.dataset.expected || '0') || 0);
    var unit = meter.dataset.unit || '';
    function syncMeter() {
      var start = parseFloat(startInput ? startInput.value || '' : '');
      var end = parseFloat(endInput ? endInput.value || '' : '');
      var used = Number.isFinite(start) && Number.isFinite(end) && end >= start ? end - start : 0;
      var pct = expected > 0 ? Math.max(0, Math.min(100, used / expected * 100)) : 0;
      if (needle) needle.style.setProperty('--angle', (-80 + pct / 100 * 160) + 'deg');
      if (label) {
        label.textContent = used.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + (unit ? ' ' + unit : '') +
          ' dari takaran ' + expected.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + (unit ? ' ' + unit : '');
      }
    }
    if (startInput) startInput.addEventListener('input', syncMeter);
    if (endInput) endInput.addEventListener('input', syncMeter);
    syncMeter();
  });

})();
