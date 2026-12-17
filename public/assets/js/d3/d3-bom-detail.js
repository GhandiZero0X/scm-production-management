(function () {
  const tbody = document.getElementById('qcL4Rows');
  const addBtn = document.getElementById('btnAddQcL4Row');
  if (!tbody || !addBtn) return;
  const reindex = () => {
    tbody.querySelectorAll('[data-qc-l4-row]').forEach((tr, i) => {
      const sel = tr.querySelector('select');
      const qty = tr.querySelector('input[type="number"]');
      if (sel) sel.name = 'items[' + i + '][item_id]';
      if (qty) qty.name = 'items[' + i + '][qty_per_unit]';
    });
  };
  addBtn.addEventListener('click', () => {
    const first = tbody.querySelector('[data-qc-l4-row]');
    if (!first) return;
    const clone = first.cloneNode(true);
    const sel = clone.querySelector('select');
    const qty = clone.querySelector('input[type="number"]');
    if (sel) sel.value = '';
    if (qty) qty.value = '';
    tbody.appendChild(clone);
    reindex();
  });
  tbody.addEventListener('click', (e) => {
    const rm = e.target.closest('[data-qc-l4-remove]');
    if (!rm) return;
    if (tbody.querySelectorAll('[data-qc-l4-row]').length <= 1) return;
    rm.closest('[data-qc-l4-row]')?.remove();
    reindex();
  });
})();
