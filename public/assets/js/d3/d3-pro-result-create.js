(function () {
  const proSel = document.getElementById('pro_id');
  const qtyInp = document.getElementById('qty_produced');
  const fmt = (n) => window.D3Format.rupiah(n);
  const update = () => {
    const opt = proSel.options[proSel.selectedIndex];
    if (!opt || !opt.value) return;
    const target = opt.dataset.target || '0';
    document.getElementById('qtyTargetDisp').value = parseInt(target, 10).toLocaleString('id-ID');
    if (!qtyInp.value) qtyInp.value = target;
    const net = parseFloat(opt.dataset.net || '0') || 0;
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
    document.getElementById('pvMat').textContent = fmt(opt.dataset.mat);
    document.getElementById('pvOvh').textContent = fmt(opt.dataset.ovh);
    document.getElementById('pvSpbb').textContent = fmt(opt.dataset.spbb);
    document.getElementById('pvLeft').textContent = '- ' + fmt(opt.dataset.left);
    document.getElementById('pvNet').textContent = fmt(net);
    document.getElementById('pvUnit').textContent = fmt(net / produced) + ' / pcs';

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
