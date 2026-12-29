(function () {
  const proSel = document.getElementById('pro_id');
  const qtyInp = document.getElementById('qty_produced');
  const fmtIsoDateId = (iso) => {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso || '-';
    const [y, m, d] = iso.split('-');
    return `${d}/${m}/${y}`;
  };
  const update = () => {
    const opt = proSel.options[proSel.selectedIndex];
    const expDisp = document.getElementById('expiredDateDisp');
    const expSrc = document.getElementById('expiredDateSource');
    if (!opt || !opt.value) {
      if (expDisp) expDisp.value = '-';
      if (expSrc && expSrc.dataset.emptyHint) expSrc.textContent = expSrc.dataset.emptyHint;
      return;
    }
    const target = opt.dataset.target || '0';
    document.getElementById('qtyTargetDisp').value = parseInt(target, 10).toLocaleString('id-ID');
    qtyInp.value = opt.dataset.qtyGood || '0';
    const expIso = (opt.dataset.expiredDate || '').trim();
    const packIso = (opt.dataset.packagingDate || '').trim();
    const shelfLife = (opt.dataset.shelfLife || '6').trim();
    if (expDisp) {
      expDisp.value = expIso ? fmtIsoDateId(expIso) : '-';
    }
    if (expSrc) {
      if (expIso && expSrc.dataset.sourceTemplate) {
        expSrc.textContent = expSrc.dataset.sourceTemplate
          .replace('{date}', fmtIsoDateId(packIso))
          .replace('{months}', shelfLife);
      } else if (expSrc.dataset.emptyHint) {
        expSrc.textContent = expSrc.dataset.emptyHint;
      }
    }
    const reasonEl = document.getElementById('varianceReasonDisp');
    if (reasonEl) reasonEl.textContent = (opt.dataset.varianceReason || '').trim() || '-';
    const rawQty = qtyInp.value.trim();
    const rawNum = parseFloat(rawQty);
    const qtyErrEl = document.getElementById('qtyProducedErr');
    let qtyErr = '';
    if (rawQty !== '' && (!Number.isFinite(rawNum) || rawNum < 1)) {
      qtyErr = 'Qty hasil produksi minimal 1 pcs.';
    } else if (Number.isFinite(rawNum) && rawNum > 99999999) {
      qtyErr = 'Qty hasil produksi maksimal 99.999.999 pcs.';
    }
    qtyInp.classList.toggle('is-invalid', qtyErr !== '');
    if (qtyErrEl) { qtyErrEl.textContent = qtyErr; qtyErrEl.classList.toggle('d-none', qtyErr === ''); }

    const produced = Math.max(1, Number.isFinite(rawNum) ? rawNum : 1);

    const targetNum = parseFloat(target || '0') || 0;
    const diffEl = document.getElementById('qtyDiffInfo');
    if (diffEl) {
      if (targetNum > 0 && rawQty !== '' && qtyErr === '' && Number.isFinite(rawNum)) {
        const diff = rawNum - targetNum;
        diffEl.classList.remove('d-none', 'text-success', 'text-warning', 'text-primary');
        if (diff === 0) {
          diffEl.textContent = 'Sesuai target PRO.';
          diffEl.classList.add('text-success');
        } else if (diff < 0) {
          diffEl.textContent = 'Selisih: -' + Math.abs(diff).toLocaleString('id-ID') + ' pcs dari target.';
          diffEl.classList.add('text-warning');
        } else {
          diffEl.textContent = 'Selisih: +' + diff.toLocaleString('id-ID') + ' pcs di atas target.';
          diffEl.classList.add('text-primary');
        }
      } else {
        diffEl.classList.add('d-none');
      }
    }
    const warnEl = document.getElementById('qtyVarianceWarn');
    const warnTxt = document.getElementById('qtyVarianceText');
    if (warnEl && warnTxt && targetNum > 0 && qtyInp.value !== '') {
      const ratio = Math.abs(produced - targetNum) / targetNum;
      if (ratio >= 0.2) {
        warnTxt.textContent = produced.toLocaleString('id-ID') + ' vs target ' + targetNum.toLocaleString('id-ID') + ' pcs';
        warnEl.classList.remove('d-none');
      } else {
        warnEl.classList.add('d-none');
      }
    } else if (warnEl) {
      warnEl.classList.add('d-none');
    }
  };
  proSel.addEventListener('change', () => { qtyInp.value = ''; update(); });
  qtyInp.addEventListener('input', update);
  update();
})();
