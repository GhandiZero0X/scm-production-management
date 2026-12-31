(function () {
  const typeInput = document.getElementById('proTypeInput');
  const fgSelect = document.getElementById('item_fg_id');
  const soSection = document.getElementById('soSection');
  const retSection = document.getElementById('returnSection');
  const form = document.getElementById('createProForm');
  const hiddenBox = document.getElementById('allocHiddenContainer');
  const bomSelect = document.getElementById('bom_header_id');
  const bomField = document.getElementById('bomVersionField');
  const bomSingle = document.getElementById('bomVersionSingle');
  const bomExceptionBox = document.getElementById('bomExceptionBox');
  const bomExceptionWarning = document.getElementById('bomExceptionWarning');
  const bomReasonInput = document.getElementById('bom_exception_reason');
  const proI18n = window.D3_PRO_I18N || {};
  let bomOptions = [];
  try {
    bomOptions = JSON.parse(document.getElementById('bomOptionsData')?.textContent || '[]');
  } catch (e) {
    bomOptions = [];
  }
  let lastFgId = null;
  let bomInitialized = false;

  const syncBomException = () => {
    const opt = bomSelect?.options[bomSelect.selectedIndex];
    const isException = opt?.dataset?.status === 'INACTIVE';
    bomExceptionBox?.classList.toggle('d-none', !isException);
    if (bomReasonInput) bomReasonInput.required = Boolean(isException);
    if (isException && bomExceptionWarning) {
      const active = bomOptions.find(bom => String(bom.item_fg_id) === fgSelect.value && bom.status === 'ACTIVE');
      bomExceptionWarning.textContent = (proI18n.bom_exc_tpl || 'BOM v{ver} yang Nonaktif hanya dipakai untuk PRO ini. ').replace('{ver}', opt.dataset.version)
        + (active
          ? (proI18n.bom_exc_def || 'Default BOM tetap BOM v{ver} aktif dan tidak berubah.').replace('{ver}', active.version)
          : (proI18n.bom_exc_nodef || 'Default BOM tidak berubah.'));
    }
  };

  const syncBomVersions = () => {
    if (!bomSelect) return;
    const fgId = fgSelect.value;
    const versions = bomOptions
      .filter(bom => String(bom.item_fg_id) === fgId)
      .sort((a, b) => (a.status === 'ACTIVE' ? 0 : 1) - (b.status === 'ACTIVE' ? 0 : 1) || b.version - a.version);
    const preferred = !bomInitialized
      ? bomSelect.dataset.selectedBom
      : (fgId === lastFgId ? bomSelect.value : '');
    bomSelect.innerHTML = '';
    versions.forEach(bom => {
      const opt = document.createElement('option');
      opt.value = String(bom.id);
      opt.dataset.status = bom.status;
      opt.dataset.version = String(bom.version);
      opt.textContent = 'BOM v' + bom.version + ' - ' + bom.status_label;
      bomSelect.appendChild(opt);
    });
    const active = versions.find(bom => bom.status === 'ACTIVE');
    const chosen = versions.find(bom => String(bom.id) === String(preferred)) || active || versions[0];
    if (chosen) bomSelect.value = String(chosen.id);

    if (!fgId) {
      bomField?.classList.add('d-none');
      if (bomSingle) {
        bomSingle.classList.remove('d-none');
        bomSingle.textContent = proI18n.pick_fg_for_bom || 'Pilih Produk Jadi dulu untuk melihat versi BOM.';
      }
    } else if (versions.length <= 1) {
      bomField?.classList.add('d-none');
      if (bomSingle) {
        bomSingle.classList.remove('d-none');
        bomSingle.textContent = chosen
          ? 'BOM v' + chosen.version + (chosen.status === 'ACTIVE' ? (proI18n.bom_active_sfx || ' aktif') : (proI18n.bom_inact_sfx || ' nonaktif'))
          : (proI18n.no_bom_for_fg || 'Produk ini belum punya versi BOM yang layak untuk PRO.');
      }
    } else {
      bomField?.classList.remove('d-none');
      bomSingle?.classList.add('d-none');
    }
    lastFgId = fgId;
    bomInitialized = true;
    syncBomException();
  };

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
        ? (proI18n.so_hint_consol || 'SO terbaru di atas. Urutan prioritas (1 = pertama) menentukan jatah stok FG bila hasil produksi kurang dari target.')
        : (proI18n.so_hint_single || 'SO terbaru di atas. Pilih 1 SO untuk dibuatkan PRO.');
    }
    filterRowsByFg();
    syncBomVersions();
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
    form.querySelectorAll('.so-qty, .ret-qty').forEach(qtyEl => {
      const tr = qtyEl.closest('tr');
      const chk = tr?.querySelector('.so-check, .ret-check');
      const rem = parseFloat(qtyEl.dataset.qtyRemaining || '0');
      const val = parseFloat(qtyEl.value || '0');
      const isPartial = Boolean(chk && chk.checked && rem > 0 && Number.isFinite(val) && val > 0 && val < rem);
      qtyEl.classList.toggle('border-warning', isPartial);
    });
  };

  const getPartialAllocations = () => {
    const partials = [];
    const selector = typeInput.value === 'TAMBAHAN_RETUR'
      ? '#retTable tbody tr'
      : '#soTable tbody tr';
    document.querySelectorAll(selector).forEach(tr => {
      const chk = tr.querySelector('.so-check, .ret-check');
      const qtyEl = tr.querySelector('.so-qty, .ret-qty');
      if (!chk || !chk.checked || !qtyEl) return;
      const rem = parseFloat(qtyEl.dataset.qtyRemaining || '0');
      const val = parseFloat(qtyEl.value || '0');
      if (rem > 0 && Number.isFinite(val) && val > 0 && val < rem) {
        const pill = tr.querySelector('.jfn-doc-pill');
        partials.push({
          doc: pill ? pill.textContent.trim() : 'Dokumen',
          qty: val,
          remaining: rem,
        });
      }
    });
    return partials;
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
    syncBomVersions();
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
        const maxVal = parseFloat(qEl.getAttribute('max') || '99999999');
        const bad = chk && chk.checked && (!Number.isFinite(val) || val < 1 || val > maxVal);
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

  document.querySelectorAll('.ret-check').forEach(chk => {
    chk.addEventListener('change', () => {
      const row = chk.closest('tr');
      if (chk.checked && row?.dataset?.fgId) {
        fgSelect.value = row.dataset.fgId;
        syncBomVersions();
        filterRowsByFg();
      }
    });
  });
  bomSelect?.addEventListener('change', () => { syncBomException(); recalc(); });
  document.querySelectorAll('.ret-check, .so-qty, .ret-qty').forEach(el => {
    el.addEventListener('change', () => { validateAllocQty(); recalc(); });
    el.addEventListener('input', () => { validateAllocQty(); recalc(); });
  });
  fgSelect.addEventListener('change', () => { filterRowsByFg(); syncBomVersions(); recalc(); });

  form.addEventListener('submit', (e) => {
    const fail = (message, el) => {
      e.preventDefault();
      e.stopImmediatePropagation();
      el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      el?.focus();
      window.JfnERP?.toast?.(message, 'warning');
    };
    // Produk jadi wajib, qty alokasi min/maks, dan alasan versi Nonaktif
    // sudah divalidasi inline oleh d3-forms, jadi tidak diulang toast di sini.
    if (bomSelect && !bomSelect.value) { fail(proI18n.bom_unavailable || 'Versi BOM belum tersedia untuk produk ini.', bomSelect); return; }
    if (typeInput.value === 'TAMBAHAN_RETUR') {
      if (!document.querySelector('#retTable .ret-check:checked')) {
        fail(proI18n.pick_one_ret || 'Pilih 1 retur dulu.', document.querySelector('#retTable .ret-check'));
        return;
      }
    } else {
      const checked = document.querySelectorAll('#soTable .so-check:checked').length;
      if (typeInput.value === 'TUNGGAL' && checked !== 1) {
        fail(proI18n.single_one_so || 'PRO Tunggal wajib memilih tepat 1 SO.', document.querySelector('#soTable .so-check'));
        return;
      }
      if (typeInput.value === 'KONSOLIDASI' && checked < 2) {
        fail(proI18n.consol_min_two || 'PRO Konsolidasi wajib memilih minimal 2 SO.', document.querySelector('#soTable .so-check'));
        return;
      }
    }
    const dupPrio = typeInput.value === 'KONSOLIDASI' ? validatePriorities() : null;
    if (dupPrio) {
      e.preventDefault();
      e.stopImmediatePropagation();
      dupPrio.scrollIntoView({ behavior: 'smooth', block: 'center' });
      dupPrio.focus();
      window.JfnERP?.toast?.(proI18n.dup_prio || 'Urutan prioritas alokasi SO tidak boleh sama (duplikat).', 'warning');
      return;
    }
    const partials = getPartialAllocations();
    if (partials.length > 0) {
      const summaryText = partials
        .map(p => (proI18n.part_item || '{doc}: {qty} pcs dari sisa {rem} pcs')
          .replace('{doc}', p.doc)
          .replace('{qty}', p.qty.toLocaleString('id-ID'))
          .replace('{rem}', p.remaining.toLocaleString('id-ID')))
        .join('; ');
      form.dataset.confirmTitle = proI18n.confirm_part_t || 'Periksa Qty Target PRO';
      form.dataset.confirmMsg = (proI18n.confirm_part_m || 'Target lebih kecil dari jumlah yang tersedia ({summary}). Pastikan ini bukan salah ketik. Sisa dokumen akan tetap menunggu PRO berikutnya. Yakin tetap membuat PRO sebagian?')
        .replace('{summary}', summaryText);
      form.dataset.confirmOk = proI18n.confirm_part_ok || 'Ya, Tetap Buat';
      form.dataset.confirmVariant = 'warning';
    } else {
      form.dataset.confirmTitle = proI18n.confirm_new_t || 'Buat PRO?';
      form.dataset.confirmMsg = proI18n.confirm_new_m || 'PRO dan 3 WO (L1, L2, L3) akan dibuat. Bahan belum diminta ke gudang sampai SPBB dirilis.';
      form.dataset.confirmOk = proI18n.confirm_new_ok || 'Ya, Buat';
      form.dataset.confirmVariant = 'primary';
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
  }, true);

  syncMode();
})();
