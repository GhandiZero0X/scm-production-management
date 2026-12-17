(function () {
  const typeInput = document.getElementById('proTypeInput');
  const fgSelect = document.getElementById('item_fg_id');
  const soSection = document.getElementById('soSection');
  const retSection = document.getElementById('returnSection');
  const form = document.getElementById('createProForm');
  const hiddenBox = document.getElementById('allocHiddenContainer');

  const syncMode = () => {
    const mode = typeInput.value;
    document.querySelectorAll('[data-type-card]').forEach(el => {
      el.classList.toggle('is-selected', el.dataset.typeCard === mode);
    });
    const isRetur = mode === 'TAMBAHAN_RETUR';
    const isKonsolidasi = mode === 'KONSOLIDASI';
    soSection.classList.toggle('d-none', isRetur);
    retSection.classList.toggle('d-none', !isRetur);
    document.querySelectorAll('.so-prio-col').forEach(el => {
      el.classList.toggle('d-none', !isKonsolidasi);
    });
    const hintEl = document.getElementById('soSectionHint');
    if (hintEl) {
      hintEl.textContent = isKonsolidasi
        ? 'SO terbaru di atas. Urutan prioritas (1 = pertama) menentukan jatah stok FG bila hasil produksi kurang dari target.'
        : 'SO terbaru di atas. Pilih 1 Sales Order untuk dibuatkan PRO.';
    }
    filterRowsByFg();
    recalc();
  };

  const filterRowsByFg = () => {
    const fgId = fgSelect.value;
    document.querySelectorAll('#soTable tbody tr[data-fg-id], #retTable tbody tr[data-fg-id]').forEach(tr => {
      const match = !fgId || tr.dataset.fgId === fgId;
      tr.classList.toggle('d-none', !match);
      const chk = tr.querySelector('.so-check, .ret-check');
      if (chk && chk.dataset.oldChecked === undefined) chk.dataset.oldChecked = chk.checked ? '1' : '0';
      if (!match && chk) chk.checked = false;
      if (match && chk) chk.checked = chk.dataset.oldChecked === '1';
    });
  };

  const recalc = () => {
    const opt = fgSelect.options[fgSelect.selectedIndex];
    const unitHpp = parseFloat(opt?.dataset?.hpp || '0') || 0;
    document.getElementById('fgUnitHppLabel').textContent = window.D3Format.rupiah(unitHpp) + ' / pcs';

    let totalQty = 0;
    if (typeInput.value === 'TAMBAHAN_RETUR') {
      document.querySelectorAll('#retTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.ret-check');
        const qtyEl = tr.querySelector('.ret-qty');
        if (!chk || !qtyEl) return;
        qtyEl.disabled = !chk.checked;
        if (chk.checked) totalQty += parseFloat(qtyEl.value || '0') || 0;
      });
    } else {
      document.querySelectorAll('#soTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.so-check');
        const prioEl = tr.querySelector('.so-prio');
        const qtyEl = tr.querySelector('.so-qty');
        if (!chk || !prioEl || !qtyEl) return;
        prioEl.disabled = !chk.checked;
        qtyEl.disabled = !chk.checked;
        if (chk.checked) totalQty += parseFloat(qtyEl.value || '0') || 0;
      });
    }

    document.getElementById('totalTargetLabel').textContent = totalQty.toLocaleString('id-ID') + ' pcs';
    document.getElementById('totalHppLabel').textContent = window.D3Format.rupiah(totalQty * unitHpp);
  };

  document.getElementById('btnToggleProType')?.addEventListener('click', (e) => {
    const grid = document.getElementById('proTypeGrid');
    if (grid) {
      grid.classList.toggle('d-none');
      e.currentTarget.textContent = grid.classList.contains('d-none') ? 'Ubah Tipe PRO' : 'Sembunyikan Tipe PRO';
    }
  });

  document.querySelectorAll('[data-type-card]').forEach(card => {
    card.addEventListener('click', () => {
      typeInput.value = card.dataset.typeCard;
      syncMode();
    });
  });

  document.querySelectorAll('.so-check, .ret-check').forEach(chk => chk.addEventListener('change', () => { chk.dataset.oldChecked = chk.checked ? '1' : '0'; }));
  const selectSoRow = (row, replaceSelection) => {
    if (!row) return;
    const chk = row.querySelector('.so-check');
    if (replaceSelection || typeInput.value === 'TUNGGAL') {
      document.querySelectorAll('.so-check').forEach(other => { other.checked = false; other.dataset.oldChecked = '0'; });
    }
    fgSelect.value = row.dataset.fgId || '';
    chk.checked = true;
    chk.dataset.oldChecked = '1';
    filterRowsByFg();
    recalc();
  };

  const resequencePriorities = () => {
    let nextPrio = 1;
    document.querySelectorAll('#soTable tbody tr').forEach(tr => {
      const chk = tr.querySelector('.so-check');
      const prioEl = tr.querySelector('.so-prio');
      if (!chk || !prioEl) return;
      if (chk.checked) {
        if (!prioEl.dataset.manualEdited) {
          prioEl.value = String(nextPrio);
        }
        nextPrio++;
      } else {
        delete prioEl.dataset.manualEdited;
      }
    });
  };

  document.querySelectorAll('.so-check').forEach(chk => {
    chk.addEventListener('change', () => {
      const row = chk.closest('tr');
      if (chk.checked) {
        selectSoRow(row, false);
        resequencePriorities();
      } else {
        chk.dataset.oldChecked = '0';
        const prioEl = row?.querySelector('.so-prio');
        if (prioEl) delete prioEl.dataset.manualEdited;
        resequencePriorities();
        recalc();
      }
    });
  });

  document.querySelectorAll('.so-prio').forEach(el => {
    el.addEventListener('input', () => {
      el.dataset.manualEdited = '1';
      validatePriorities();
    });
  });

  const validatePriorities = () => {
    const prioMap = new Map();
    let dupInput = null;
    document.querySelectorAll('#soTable tbody tr').forEach(tr => {
      const chk = tr.querySelector('.so-check');
      const pEl = tr.querySelector('.so-prio');
      if (!pEl) return;
      pEl.classList.remove('is-invalid');
      if (chk && chk.checked && typeInput.value !== 'TAMBAHAN_RETUR') {
        const val = parseInt(pEl.value || '0', 10);
        if (val < 1 || prioMap.has(val)) {
          pEl.classList.add('is-invalid');
          if (!dupInput) dupInput = pEl;
          if (prioMap.has(val)) prioMap.get(val).classList.add('is-invalid');
        } else {
          prioMap.set(val, pEl);
        }
      }
    });
    return dupInput;
  };

  const validateAllocQty = () => {
    let invalidEl = null;
    if (typeInput.value === 'TAMBAHAN_RETUR') {
      document.querySelectorAll('#retTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.ret-check');
        const qEl = tr.querySelector('.ret-qty');
        if (!qEl) return;
        const val = parseFloat(qEl.value || '0');
        const bad = chk && chk.checked && (!Number.isFinite(val) || val < 1 || val > 99999999);
        qEl.classList.toggle('is-invalid', bad);
        if (bad && !invalidEl) invalidEl = qEl;
      });
    } else {
      document.querySelectorAll('#soTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.so-check');
        const qEl = tr.querySelector('.so-qty');
        if (!qEl) return;
        const maxVal = parseFloat(qEl.getAttribute('max') || '99999999');
        const val = parseFloat(qEl.value || '0');
        const bad = chk && chk.checked && (!Number.isFinite(val) || val < 1 || (Number.isFinite(maxVal) && maxVal > 0 && val > maxVal));
        qEl.classList.toggle('is-invalid', bad);
        if (bad && !invalidEl) invalidEl = qEl;
      });
    }
    return invalidEl;
  };

  document.querySelectorAll('.ret-check, .so-qty, .ret-qty').forEach(el => {
    el.addEventListener('change', () => { validateAllocQty(); recalc(); });
    el.addEventListener('input', () => { validateAllocQty(); recalc(); });
  });
  fgSelect.addEventListener('change', () => { filterRowsByFg(); recalc(); });

  form.addEventListener('submit', (e) => {
    const dupPrio = typeInput.value === 'KONSOLIDASI' ? validatePriorities() : null;
    if (dupPrio) {
      e.preventDefault();
      e.stopImmediatePropagation();
      dupPrio.scrollIntoView({ behavior: 'smooth', block: 'center' });
      dupPrio.focus();
      window.JfnERP?.toast?.('Urutan prioritas alokasi SO tidak boleh sama (duplikat).', 'warning');
      return;
    }
    const badQty = validateAllocQty();
    if (badQty) {
      e.preventDefault();
      e.stopImmediatePropagation();
      badQty.scrollIntoView({ behavior: 'smooth', block: 'center' });
      badQty.focus();
      window.JfnERP?.toast?.('Qty alokasi harus >= 1 dan tidak boleh melebihi sisa SO.', 'warning');
      return;
    }
    hiddenBox.innerHTML = '';
    let idx = 0;
    const addHidden = (name, val) => {
      const inp = document.createElement('input');
      inp.type = 'hidden';
      inp.name = name;
      inp.value = val;
      hiddenBox.appendChild(inp);
    };

    if (typeInput.value === 'TAMBAHAN_RETUR') {
      document.querySelectorAll('#retTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.ret-check');
        if (chk && chk.checked) {
          addHidden(`allocations[${idx}][sales_order_id]`, tr.querySelector('.ret-so-id').value);
          addHidden(`allocations[${idx}][sales_order_item_id]`, tr.querySelector('.ret-so-item-id').value);
          addHidden(`allocations[${idx}][sales_return_id]`, tr.querySelector('.ret-id').value);
          addHidden(`allocations[${idx}][priority_order]`, '1');
          addHidden(`allocations[${idx}][qty_allocated]`, tr.querySelector('.ret-qty').value);
          idx++;
        }
      });
    } else {
      document.querySelectorAll('#soTable tbody tr').forEach(tr => {
        const chk = tr.querySelector('.so-check');
        if (chk && chk.checked) {
          addHidden(`allocations[${idx}][sales_order_id]`, tr.querySelector('.so-id').value);
          addHidden(`allocations[${idx}][sales_order_item_id]`, tr.querySelector('.so-item-id').value);
          addHidden(`allocations[${idx}][priority_order]`, typeInput.value === 'TUNGGAL' ? '1' : tr.querySelector('.so-prio').value);
          addHidden(`allocations[${idx}][qty_allocated]`, tr.querySelector('.so-qty').value);
          idx++;
        }
      });
    }
  });

  syncMode();
})();
