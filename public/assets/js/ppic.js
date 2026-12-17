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
  var moneyId = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 2 });

  // Operator focus mode: ppic.css hides the shell and non-essential WO blocks.
  var focusToggle = document.querySelector('[data-focus-toggle]');
  var focusExit = document.querySelector('[data-focus-exit]');
  function setFocusMode(enabled) {
    document.body.classList.toggle('d3-focus-mode', enabled);
    if (focusExit) focusExit.hidden = !enabled;
    if (focusToggle) focusToggle.setAttribute('aria-pressed', enabled ? 'true' : 'false');
    if (enabled) window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  if (focusToggle) focusToggle.addEventListener('click', function () { setFocusMode(true); });
  if (focusExit) focusExit.addEventListener('click', function () { setFocusMode(false); });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && document.body.classList.contains('d3-focus-mode')) setFocusMode(false);
  });

  // WO timer. Uses the real started_at timestamp when present, otherwise it is
  // explicitly labelled in the view as a page-session timer.
  document.querySelectorAll('[data-wo-timer]').forEach(function (timer) {
    var startedAt = parseInt(timer.dataset.startedAt || '', 10);
    var completedAt = parseInt(timer.dataset.completedAt || '', 10);
    var sessionStart = Date.now();
    function renderTimer() {
      var seconds;
      if (Number.isFinite(startedAt) && startedAt > 0) {
        var end = Number.isFinite(completedAt) && completedAt > startedAt ? completedAt * 1000 : Date.now();
        seconds = Math.max(0, Math.floor((end - startedAt * 1000) / 1000));
      } else {
        seconds = Math.max(0, Math.floor((Date.now() - sessionStart) / 1000));
      }
      var hours = Math.floor(seconds / 3600);
      var minutes = Math.floor((seconds % 3600) / 60);
      var secs = seconds % 60;
      timer.textContent = [hours, minutes, secs].map(function (part) {
        return String(part).padStart(2, '0');
      }).join(':');
    }
    renderTimer();
    if (!(Number.isFinite(completedAt) && completedAt > 0)) window.setInterval(renderTimer, 1000);
  });

  // Live WO output dial.
  var dial = document.querySelector('[data-output-dial]');
  var qtyOutput = document.getElementById('qty_output');
  if (dial && qtyOutput) {
    var dialTarget = parseFloat(dial.dataset.target || '0') || 0;
    var dialValue = dial.querySelector('[data-output-dial-value]');
    var dialPct = dial.querySelector('[data-output-dial-pct]');
    var dialQty = dial.querySelector('[data-output-dial-qty]');
    var circumference = 2 * Math.PI * 52;
    function syncDial() {
      var value = Math.max(0, parseFloat(qtyOutput.value || '0') || 0);
      var pct = dialTarget > 0 ? Math.max(0, Math.min(100, value / dialTarget * 100)) : 0;
      if (dialValue) dialValue.style.strokeDashoffset = String(circumference * (1 - pct / 100));
      if (dialPct) dialPct.textContent = pct.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%';
      if (dialQty) {
        var uom = qtyOutput.dataset.uom || '';
        dialQty.textContent = value.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' / ' +
          dialTarget.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + (uom ? ' ' + uom : '');
      }
    }
    qtyOutput.addEventListener('input', syncDial);
    syncDial();
  }

  // Live reserve tank from the actual leftover inputs on WO detail.
  var reserveTank = document.querySelector('[data-reserve-tank]');
  if (reserveTank) {
    var reserveFill = reserveTank.querySelector('[data-reserve-fill]');
    var reserveLabel = reserveTank.querySelector('[data-reserve-label]');
    var reservePctLabel = document.querySelector('[data-reserve-pct]');
    function syncReserveTank() {
      var total = 0;
      var remaining = 0;
      document.querySelectorAll('tr[data-rm-row]').forEach(function (row) {
        var reserveQty = Math.max(0, parseFloat(row.dataset.qtyReserve || '0') || 0);
        var cost = Math.max(0, parseFloat(row.dataset.stdCost || '0') || 0);
        var leftoverInput = row.querySelector('.wo-leftover-input');
        var leftoverQty = Math.max(0, parseFloat(leftoverInput ? leftoverInput.value || '0' : '0') || 0);
        total += reserveQty * cost;
        remaining += Math.min(reserveQty, leftoverQty) * cost;
      });
      var pct = total > 0 ? Math.max(0, Math.min(100, remaining / total * 100)) : 0;
      reserveTank.classList.toggle('is-ok', total > 0 && pct >= 35);
      reserveTank.classList.toggle('is-low', total > 0 && pct > 0 && pct < 35);
      reserveTank.classList.toggle('is-empty', total <= 0 || pct <= 0);
      reserveTank.setAttribute('aria-valuenow', pct.toFixed(1));
      if (reserveFill) reserveFill.style.setProperty('--fill', pct + '%');
      if (reserveLabel) reserveLabel.textContent = total > 0 ? moneyId.format(remaining) + ' dari ' + moneyId.format(total) : 'Tidak ada cadangan pada WO ini';
      if (reservePctLabel) reservePctLabel.textContent = pct.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%';
    }
    document.querySelectorAll('.wo-leftover-input').forEach(function (input) {
      input.addEventListener('input', syncReserveTank);
    });
    syncReserveTank();
  }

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

  // BOM version comparison slider.
  var compare = document.querySelector('[data-bom-compare]');
  var compareRange = document.querySelector('[data-bom-compare-range]');
  if (compare && compareRange) {
    function syncCompare() {
      compare.style.setProperty('--compare', compareRange.value + '%');
    }
    compareRange.addEventListener('input', syncCompare);
    syncCompare();
  }
})();
