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
  if (!form) return;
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
    var grand = 0;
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
  }

  form.addEventListener('input', recalculate);
  form.addEventListener('change', recalculate);
  form.addEventListener('click', function (event) {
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
})();
