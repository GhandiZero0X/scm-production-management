(function () {
  const woSel = document.getElementById('wo_id');
  const parentIdInp = document.getElementById('parentSpbbIdInput');
  const parentDisp = document.getElementById('parentSpbbDisplay');
  const tbody = document.getElementById('rmItemsBody');
  const oldWoId = parseInt(document.getElementById('spbbLjtForm')?.dataset.oldWoId || '0', 10);
  const oldQtyByItem = JSON.parse(document.getElementById('spbbOldItems')?.textContent || '{}');

  const recalc = () => {
    tbody.querySelectorAll('tr').forEach(tr => {
      const qtyEl = tr.querySelector('.rm-qty');
      if (!qtyEl) return;
      const qty = parseFloat(qtyEl.value || '0') || 0;
      qtyEl.classList.toggle('is-invalid', qty < 0 || qty > 99999999);
    });
  };

  const emptyRow = (text) => {
    const tr = document.createElement('tr');
    const td = document.createElement('td');
    td.colSpan = 3;
    td.className = 'text-center jfn-caption';
    td.textContent = text;
    tr.appendChild(td);
    tbody.replaceChildren(tr);
  };

  const renderRows = () => {
    const opt = woSel.options[woSel.selectedIndex];
    if (!opt || !opt.value) {
      parentIdInp.value = '';
      parentDisp.value = '-';
      emptyRow('Pilih Work Order terlebih dahulu.');
      recalc();
      return;
    }
    parentIdInp.value = opt.dataset.parentId || '';
    parentDisp.value = opt.dataset.parentNo || 'Belum ada SPBB Awal';

    let items = [];
    try { items = JSON.parse(opt.dataset.items || '[]'); } catch (e) {}
    if (!Array.isArray(items) || !items.length) {
      emptyRow('Tidak ada bahan fisik (RM) pada BOM WO ini.');
      recalc();
      return;
    }

    const rows = items.map((it, idx) => {
      const tr = document.createElement('tr');
      const itemTd = document.createElement('td');
      const strong = document.createElement('strong');
      strong.textContent = String(it.item_code || '');
      const hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = 'items[' + idx + '][item_id]';
      hidden.value = String(it.item_id || '');
      itemTd.append(strong, document.createTextNode(' - ' + String(it.item_name || '')), hidden);

      const unitTd = document.createElement('td');
      unitTd.textContent = String(it.unit_code || '');

      const qtyTd = document.createElement('td');
      qtyTd.style.width = '150px';
      const unitCode = String(it.unit_code || '').trim().toUpperCase();
      const isIntUnit = ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'].includes(unitCode);
      const qty = document.createElement('input');
      qty.type = 'number';
      qty.min = '0';
      qty.max = '99999999';
      qty.step = isIntUnit ? '1' : '0.01';
      qty.inputMode = isIntUnit ? 'numeric' : 'decimal';
      if (isIntUnit) {
        qty.setAttribute('data-jfn-int', '1');
      }
      qty.className = 'form-control form-control-sm text-end rm-qty';
      qty.name = 'items[' + idx + '][qty_required]';
      qty.value = String(opt.value) === String(oldWoId) ? (oldQtyByItem[String(it.item_id || '')] ?? '0') : '0';
      qty.addEventListener('input', recalc);
      qtyTd.appendChild(qty);

      tr.append(itemTd, unitTd, qtyTd);
      return tr;
    });
    tbody.replaceChildren(...rows);
    recalc();
  };

  woSel.addEventListener('change', renderRows);
  renderRows();

  const notesEl = document.getElementById('request_notes');
  notesEl?.addEventListener('blur', () => {
    notesEl.classList.toggle('is-invalid', notesEl.value.trim() === '');
  });
  notesEl?.addEventListener('input', () => {
    if (notesEl.value.trim() !== '') notesEl.classList.remove('is-invalid');
  });
})();
