(function () {
  const woSel = document.getElementById('wo_id');
  const parentIdInp = document.getElementById('parentSpbbIdInput');
  const parentDisp = document.getElementById('parentSpbbDisplay');
  const tbody = document.getElementById('rmItemsBody');
  const oldWoId = parseInt(document.getElementById('spbbLjtForm')?.dataset.oldWoId || '0', 10);
  const oldQtyByItem = JSON.parse(document.getElementById('spbbOldItems')?.textContent || '{}');
  const spbbI18n = window.D3_SPBB_I18N || {};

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
    td.colSpan = 4;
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
      emptyRow(spbbI18n.pick_wo || 'Pilih WO dulu.');
      recalc();
      return;
    }
    parentIdInp.value = opt.dataset.parentId || '';
    parentDisp.value = opt.dataset.parentNo || (spbbI18n.no_parent || 'Belum ada SPBB Awal');

    let items = [];
    try { items = JSON.parse(opt.dataset.items || '[]'); } catch (e) {}
    if (!Array.isArray(items) || !items.length) {
      emptyRow(spbbI18n.no_bom_items || 'Tidak ada bahan baku atau Perlengkapan QC pada BOM WO ini.');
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
      const isQc = String(it.item_type_snapshot || '') === 'QC_CONSUMABLE';
      const caption = document.createElement('div');
      caption.className = 'jfn-caption';
      const fmtQty = (v) => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 4 });
      caption.textContent = isQc
        ? (spbbI18n.std_prefix || 'Standar {qty} {basis}, cadangan sisa {res}, sisa alokasi {alloc}')
            .replace('{qty}', fmtQty(it.qty_standard ?? it.qty_recipe))
            .replace('{basis}', String(it.usage_basis_label || ''))
            .replace('{res}', fmtQty(it.qty_reserve_remaining))
            .replace('{alloc}', fmtQty(it.qty_allocation_remaining))
        : (spbbI18n.res_left || 'Cadangan sisa {res}').replace('{res}', fmtQty(it.qty_reserve_remaining));
      itemTd.appendChild(caption);

      const typeTd = document.createElement('td');
      const typeChip = document.createElement('span');
      typeChip.className = 'jfn-chip ' + (isQc ? 'jfn-chip-indigo' : 'jfn-chip-amber');
      typeChip.textContent = isQc ? (spbbI18n.qc_type || 'Perlengkapan QC') : (spbbI18n.rm_type || 'Bahan Baku');
      typeTd.appendChild(typeChip);

      const unitTd = document.createElement('td');
      unitTd.textContent = String(it.unit_code || '');

      const qtyTd = document.createElement('td');
      qtyTd.classList.add('ux-w-150px');
      const unitCode = String(it.unit_code || '').trim().toUpperCase();
      const isIntUnit = ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'].includes(unitCode);
      const qty = document.createElement('input');
      qty.type = 'number';
      qty.min = '0';
      qty.max = '99999999';
      qty.step = isIntUnit ? '1' : '0.0001';
      qty.setAttribute('data-d3-decimals', isIntUnit ? '0' : '4');
      qty.inputMode = isIntUnit ? 'numeric' : 'decimal';
      if (isIntUnit) {
        qty.setAttribute('data-jfn-int', '1');
      }
      qty.className = 'form-control form-control-sm text-end rm-qty';
      qty.name = 'items[' + idx + '][qty_required]';
      qty.setAttribute('aria-label', (spbbI18n.qty_extra_aria || 'Qty tambahan {item}').replace('{item}', String(it.item_name || '')));
      const canRequest = it.can_request_spbb_lanjutan !== false && it.can_request_spbb_lanjutan !== 0 && it.can_request_spbb_lanjutan !== '0';
      qty.disabled = !canRequest;
      qty.title = canRequest ? '' : (spbbI18n.res_remain_ttl || 'Cadangan item ini masih tersisa.');
      qty.value = canRequest && String(opt.value) === String(oldWoId) ? (oldQtyByItem[String(it.item_id || '')] ?? '0') : '0';
      qty.addEventListener('input', recalc);
      qtyTd.appendChild(qty);

      tr.append(itemTd, typeTd, unitTd, qtyTd);
      return tr;
    });
    tbody.replaceChildren(...rows);
    recalc();
  };

  woSel.addEventListener('change', renderRows);
  renderRows();

  document.getElementById('spbbLjtForm')?.addEventListener('submit', (event) => {
    const rows = Array.from(tbody.querySelectorAll('tr'));
    let hasPositive = false;
    rows.forEach(tr => {
      const qtyEl = tr.querySelector('.rm-qty');
      const hidden = tr.querySelector('input[type="hidden"]');
      if (!qtyEl || qtyEl.disabled) return;
      const qty = Number(String(qtyEl.value || '0').replace(',', '.'));
      if (qty > 0) { hasPositive = true; return; }
      qtyEl.disabled = true;
      if (hidden) hidden.disabled = true;
    });
    if (!hasPositive) {
      event.preventDefault();
      rows.forEach(tr => tr.querySelectorAll('input').forEach(el => { if (el.classList.contains('rm-qty') || el.type === 'hidden') el.disabled = false; }));
      const firstQty = tbody.querySelector('.rm-qty:not(:disabled)');
      firstQty?.classList.add('is-invalid');
      firstQty?.focus();
    }
  });

  const notesEl = document.getElementById('request_notes');
  notesEl?.addEventListener('blur', () => {
    notesEl.classList.toggle('is-invalid', notesEl.value.trim() === '');
  });
  notesEl?.addEventListener('input', () => {
    if (notesEl.value.trim() !== '') notesEl.classList.remove('is-invalid');
  });
})();
