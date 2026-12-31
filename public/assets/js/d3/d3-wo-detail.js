(function () {
  'use strict';
  document.querySelectorAll('[data-wip-gauge-input]').forEach(function (input) {
    var target = parseFloat(input.dataset.qtyTarget || '0') || 0;
    var fill = document.querySelector('[data-wip-gauge-fill]');
    var gauge = document.querySelector('[data-wip-gauge]');
    var label = document.querySelector('[data-wip-gauge-label]');
    function syncGauge() {
      var value = parseFloat(input.value || '0') || 0;
      var pct = target > 0 ? Math.max(0, Math.min(100, value / target * 100)) : 0;
      if (fill) fill.style.setProperty('--d3-progress', pct + '%');
      if (gauge) gauge.setAttribute('aria-valuenow', String(Math.round(pct * 10) / 10));
      if (label) label.textContent = pct.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '% dari target';
    }
    input.addEventListener('input', syncGauge);
    syncGauge();
  });

})();

(function () {
  // Utility summary follows meter_start and meter_end inputs.
  document.querySelectorAll('[data-utility-meter]').forEach(function (meter) {
    var row = document.querySelector('tr[data-jasa-row][data-snapshot-id="' + meter.dataset.utilityMeter + '"]');
    if (!row) return;
    var startInput = row.querySelector('.meter-start');
    var endInput = row.querySelector('.meter-end');
    var label = meter.querySelector('[data-meter-label]');
    var expected = Math.max(0, parseFloat(meter.dataset.expected || '0') || 0);
    var unit = meter.dataset.unit || '';
    function syncMeter() {
      var start = parseFloat(startInput ? startInput.value || '' : '');
      var end = parseFloat(endInput ? endInput.value || '' : '');
      var used = Number.isFinite(start) && Number.isFinite(end) && end >= start ? end - start : 0;
      if (label) {
        label.textContent = used.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + (unit ? ' ' + unit : '') +
          ' dari takaran ' + expected.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + (unit ? ' ' + unit : '');
      }
    }
    if (startInput) startInput.addEventListener('input', syncMeter);
    if (endInput) endInput.addEventListener('input', syncMeter);
    syncMeter();
  });

  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-set-submit-action]');
    if (!button) return;
    var form = button.closest('form');
    var target = form ? form.querySelector('#woSubmitAction') : null;
    if (target) target.value = button.dataset.setSubmitAction || target.value;
  });
})();

(function () {
  // Pesan error server untuk field ini, bila ada. Hitung ulang tampilan
  // tidak boleh menghapus tanda error atau menyembunyikan kolom catatan
  // yang sedang ditunjuk pesan server.
  const hasFieldError = (el) => {
    if (!el || !el.name) return false;
    const errEl = document.querySelector('[data-d3-field-error-for="' + CSS.escape(el.name) + '"]');
    return !!errEl && errEl.textContent.trim() !== '';
  };
  const updateLiveTotals = () => {
    let rmTotal = 0;
    document.querySelectorAll('tr[data-rm-row]').forEach(tr => {
      const qtyReq = parseFloat(tr.dataset.qtyReq || '0') || 0;
      const stdCost = parseFloat(tr.dataset.stdCost || '0') || 0;
      const rawConsumed = tr.querySelector('.wo-consumed-input')?.value.trim() ?? '';
      const consumed = rawConsumed === ''
        ? Math.max(0, parseFloat(tr.dataset.qtyConsumed || '0') || 0)
        : Math.max(0, Math.min(qtyReq, parseFloat(rawConsumed) || 0));
      rmTotal += consumed * stdCost;
    });
    let jasaTotal = 0;
    document.querySelectorAll('tr[data-jasa-row]').forEach(tr => {
      const rawS = tr.querySelector('.meter-start')?.value.trim() ?? '';
      const rawE = tr.querySelector('.meter-end')?.value.trim() ?? '';
      const s = parseFloat(rawS);
      const e = parseFloat(rawE);
      const stdCost = parseFloat(tr.dataset.stdCost || '0') || 0;
      if (rawS !== '' && rawE !== '' && Number.isFinite(s) && Number.isFinite(e) && e >= s) {
        jasaTotal += (e - s) * stdCost;
      }
    });
    const fmtRpJs = (n) => window.D3Format.rupiah(n);
    const rmEl = document.getElementById('woLiveRmCost');
    const jasaEl = document.getElementById('woLiveJasaCost');
    const totEl = document.getElementById('woLiveTotalCost');
    const flashText = (el, txt) => {
      if (!el || el.textContent === txt) return;
      el.textContent = txt;
      el.classList.remove('is-live-updated');
      void el.offsetWidth;
      el.classList.add('is-live-updated');
    };
    flashText(rmEl, fmtRpJs(rmTotal));
    flashText(jasaEl, fmtRpJs(jasaTotal));
    flashText(totEl, fmtRpJs(rmTotal + jasaTotal));
  };

  document.querySelectorAll('tr[data-jasa-row]').forEach(tr => {
    const startEl = tr.querySelector('.meter-start');
    const endEl = tr.querySelector('.meter-end');
    const usedEl = tr.querySelector('.jasa-used');
    const subEl = tr.querySelector('.jasa-sub');
    const varianceWrap = tr.querySelector('.jasa-variance-wrap');
    const varianceInput = tr.querySelector('.jasa-variance-input');
    const expected = parseFloat(tr.dataset.expected || '0') || 0;
    const stdCost = parseFloat(tr.dataset.stdCost || '0') || 0;
    const unit = tr.dataset.unit || '';
    const recalc = () => {
      const rawS = startEl?.value.trim() ?? '';
      const rawE = endEl?.value.trim() ?? '';
      const s = parseFloat(rawS);
      const e = parseFloat(rawE);
      const hasBoth = rawS !== '' && rawE !== '' && Number.isFinite(s) && Number.isFinite(e);
      const halfFilled = (rawS !== '') !== (rawE !== '');
      startEl?.classList.toggle('is-invalid', (rawS === '' && rawE !== '') || hasFieldError(startEl));
      if (hasBoth && e < s) {
        endEl?.classList.add('is-invalid');
        if (usedEl) usedEl.innerHTML = '<span class="text-danger small fw-semibold">Meter akhir &lt; awal</span>';
        if (subEl) subEl.textContent = 'Rp 0,00';
      } else {
        endEl?.classList.toggle('is-invalid', (halfFilled && rawE === '') || hasFieldError(endEl));
        const used = hasBoth && e >= s ? (e - s) : 0;
        const isOver = hasBoth && expected > 0 && used > expected + 0.0001;
        const sub = used * stdCost;
        if (usedEl) {
          usedEl.textContent = used.toLocaleString('id-ID', { maximumFractionDigits: 4 }) + (unit ? ' ' + unit : '');
          usedEl.classList.toggle('text-danger', isOver);
          usedEl.classList.toggle('fw-bold', isOver);
        }
        if (varianceWrap) {
          const hasReason = (varianceInput?.value.trim() ?? '') !== '';
          varianceWrap.classList.toggle('d-none', !isOver && !hasReason && !hasFieldError(varianceInput));
        }
        if (subEl) subEl.textContent = window.D3Format.rupiah(sub);
      }
      updateLiveTotals();
    };
    startEl?.addEventListener('input', recalc);
    startEl?.addEventListener('change', recalc);
    endEl?.addEventListener('input', recalc);
    endEl?.addEventListener('change', recalc);
    recalc();
  });

  document.querySelectorAll('tr[data-rm-row]').forEach(tr => {
    const qtyReq = parseFloat(tr.dataset.qtyReq || '0') || 0;
    const qtyRecipe = parseFloat(tr.dataset.qtyRecipe || '0') || 0;
    const stdCost = parseFloat(tr.dataset.stdCost || '0') || 0;
    const inp = tr.querySelector('.wo-consumed-input');
    const leftoverEl = tr.querySelector('.rm-leftover');
    const subEl = tr.querySelector('.rm-sub');
    const varianceWrap = tr.querySelector('.rm-variance-wrap');
    const varianceLabel = tr.querySelector('.rm-variance-label');
    const varianceInput = tr.querySelector('.rm-variance-input');
    const recalcRm = () => {
      const rawConsumed = inp?.value.trim() ?? '';
      const hasVal = rawConsumed !== '' && Number.isFinite(parseFloat(rawConsumed));
      const consumed = !hasVal
        ? Math.max(0, parseFloat(tr.dataset.qtyConsumed || '0') || 0)
        : Math.max(0, parseFloat(rawConsumed) || 0);
      const leftover = !hasVal && parseFloat(tr.dataset.qtyConsumed || '0') === 0
        ? qtyReq
        : Math.max(0, qtyReq - consumed);
      const sub = Math.min(qtyReq, consumed) * stdCost;
      if (leftoverEl) leftoverEl.textContent = leftover.toLocaleString('id-ID', { maximumFractionDigits: 4 });
      if (subEl) subEl.textContent = window.D3Format.rupiah(sub);
      if (varianceWrap && qtyRecipe > 0) {
        const diff = hasVal ? (consumed - qtyRecipe) : 0;
        const hasReason = (varianceInput?.value.trim() ?? '') !== '';
        const show = (hasVal && Math.abs(diff) > 0.0001) || hasReason || hasFieldError(varianceInput);
        varianceWrap.classList.toggle('d-none', !show);
        if (varianceLabel) {
          if (diff > 0.0001) {
            varianceLabel.textContent = 'Melebihi standar BOM (+' + diff.toLocaleString('id-ID', { maximumFractionDigits: 4 }) + ')';
            varianceLabel.classList.add('text-danger');
            varianceLabel.classList.remove('text-warning');
          } else if (diff < -0.0001) {
            varianceLabel.textContent = 'Kurang dari standar BOM (' + diff.toLocaleString('id-ID', { maximumFractionDigits: 4 }) + ')';
            varianceLabel.classList.add('text-warning');
            varianceLabel.classList.remove('text-danger');
          } else {
            varianceLabel.textContent = 'Catatan selisih';
          }
        }
      }
      updateLiveTotals();
    };
    inp?.addEventListener('input', recalcRm);
    inp?.addEventListener('change', recalcRm);
    recalcRm();
  });
  updateLiveTotals();

  const completeBtn = document.getElementById('btnCompleteWo');
  const execForm = document.getElementById('woExecuteForm');
  const actionInput = document.getElementById('woSubmitAction');

  const qtyOutputEl = document.getElementById('qty_output');
  const qtyOutputErr = document.getElementById('qtyOutputErr');
  const qtyOutputWarn = document.getElementById('qtyOutputWarn');
  const startTimeEl = document.getElementById('started_at');
  const endTimeEl = document.getElementById('completed_at');
  const startedAtErr = document.getElementById('startedAtErr');
  const completedAtErr = document.getElementById('completedAtErr');

  const getNowWibString = () => {
    const parts = new Intl.DateTimeFormat('sv-SE', {
      timeZone: 'Asia/Jakarta',
      year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', hour12: false,
    }).formatToParts(new Date());
    const map = {};
    parts.forEach(p => { map[p.type] = p.value; });
    return `${map.year}-${map.month}-${map.day}T${map.hour}:${map.minute}`;
  };

  const validateQtyOutput = () => {
    if (!qtyOutputEl || qtyOutputEl.disabled || qtyOutputEl.readOnly) return true;
    const raw = qtyOutputEl.value.trim();
    const val = parseFloat(raw);
    const target = parseFloat(qtyOutputEl.dataset.qtyTarget || '0') || 0;
    const maxOut = parseFloat(qtyOutputEl.dataset.qtyMax || qtyOutputEl.getAttribute('max') || '0') || (target > 0 ? target * 2 : 100000);
    let err = '';
    let warn = '';
    const uomLabel = qtyOutputEl.dataset.uom || 'pcs';
    if (raw === '' || !Number.isFinite(val) || val < 0) {
      err = 'Hasil produksi tidak boleh negatif.';
    } else if (val > maxOut) {
      err = target > 0
        ? `Hasil produksi terlalu besar dari target (${target.toLocaleString('id-ID')} ${uomLabel}). Maksimal ${maxOut.toLocaleString('id-ID')} ${uomLabel}.`
        : 'Jumlah hasil produksi terlalu besar. Periksa kembali angka yang diketik.';
    } else if (target > 0 && val > target * 1.1) {
      warn = `Hasil lebih besar dari target (${val.toLocaleString('id-ID')} dari ${target.toLocaleString('id-ID')} ${uomLabel}). Yakin angkanya sudah benar?`;
    }
    qtyOutputEl.classList.toggle('is-invalid', err !== '');
    qtyOutputEl.classList.toggle('border-warning', err === '' && warn !== '');
    if (qtyOutputErr) {
      qtyOutputErr.textContent = err;
      qtyOutputErr.classList.toggle('d-none', err === '');
    }
    if (qtyOutputWarn) {
      qtyOutputWarn.textContent = warn;
      qtyOutputWarn.classList.toggle('d-none', warn === '' || err !== '');
    }
    return err === '';
  };

  const validateTimes = () => {
    if (!startTimeEl || !endTimeEl || startTimeEl.disabled || startTimeEl.readOnly) return true;
    const nowWib = getNowWibString();
    let sErr = '';
    let eErr = '';
    if (startTimeEl.value && startTimeEl.value > nowWib) {
      sErr = 'Waktu mulai tidak boleh di masa depan.';
    }
    if (endTimeEl.value && endTimeEl.value > nowWib) {
      eErr = 'Waktu selesai tidak boleh di masa depan.';
    } else if (startTimeEl.value && endTimeEl.value && endTimeEl.value < startTimeEl.value) {
      eErr = 'Waktu selesai < waktu mulai.';
    }
    startTimeEl.classList.toggle('is-invalid', sErr !== '');
    endTimeEl.classList.toggle('is-invalid', eErr !== '');
    if (startedAtErr) { startedAtErr.textContent = sErr; startedAtErr.classList.toggle('d-none', sErr === ''); }
    if (completedAtErr) { completedAtErr.textContent = eErr; completedAtErr.classList.toggle('d-none', eErr === ''); }
    return sErr === '' && eErr === '';
  };

  const validateConsumed = (inp) => {
    const maxVal = parseFloat(inp.getAttribute('data-max-consumed') || '0');
    const curVal = parseFloat(inp.value || '0');
    const errEl = inp.parentElement?.querySelector('.rm-consumed-err');
    let err = '';
    if (Number.isFinite(curVal) && curVal < 0) {
      err = 'Tidak boleh negatif.';
    } else if (Number.isFinite(maxVal) && maxVal > 0 && Number.isFinite(curVal) && curVal > maxVal) {
      err = 'Maks. ' + maxVal.toLocaleString('id-ID', { maximumFractionDigits: 4 });
    }
    inp.classList.toggle('is-invalid', err !== '');
    if (errEl) {
      errEl.textContent = err;
      errEl.classList.toggle('d-none', err === '');
    }
    return err === '';
  };

  qtyOutputEl?.addEventListener('input', validateQtyOutput);
  qtyOutputEl?.addEventListener('change', validateQtyOutput);
  startTimeEl?.addEventListener('input', validateTimes);
  startTimeEl?.addEventListener('change', validateTimes);
  endTimeEl?.addEventListener('input', validateTimes);
  endTimeEl?.addEventListener('change', validateTimes);
  document.querySelectorAll('.wo-consumed-input').forEach(inp => {
    inp.addEventListener('input', () => validateConsumed(inp));
    inp.addEventListener('change', () => validateConsumed(inp));
  });

  const hasInvalidMeters = (requireMeters = false) => {
    let invalidEl = null;
    let errToast = 'Meter akhir tidak boleh lebih kecil dari meter awal.';

    if (!validateQtyOutput()) {
      invalidEl = qtyOutputEl;
      // Pesan inline hasil produksi sudah cukup, tanpa toast kedua.
      errToast = '';
    }

  document.querySelectorAll('tr[data-jasa-row]').forEach(tr => {
      const sEl = tr.querySelector('.meter-start');
      const eEl = tr.querySelector('.meter-end');
      const rawS = sEl?.value.trim() ?? '';
      const rawE = eEl?.value.trim() ?? '';
      const s = parseFloat(rawS);
      const e = parseFloat(rawE);
      if ((rawS === '') !== (rawE === '')) {
        const missingEl = rawS === '' ? sEl : eEl;
        if (missingEl && window.D3Forms) window.D3Forms.setFieldError(missingEl, 'Meter awal dan meter akhir utilitas harus diisi berpasangan.');
        else missingEl?.classList.add('is-invalid');
        if (!invalidEl) {
          invalidEl = missingEl;
          errToast = '';
        }
      } else if (requireMeters && (rawS === '' || rawE === '')) {
        const missingEl = rawS === '' ? sEl : eEl;
        if (missingEl && window.D3Forms) window.D3Forms.setFieldError(missingEl, 'Meter awal dan meter akhir utilitas wajib diisi sebelum menyelesaikan WO.');
        sEl?.classList.toggle('is-invalid', rawS === '');
        eEl?.classList.toggle('is-invalid', rawE === '');
        if (!invalidEl) {
          invalidEl = missingEl;
          errToast = '';
        }
      } else if (rawS !== '' && rawE !== '' && Number.isFinite(s) && Number.isFinite(e) && e < s) {
        if (eEl && window.D3Forms) window.D3Forms.setFieldError(eEl, 'Meter akhir tidak boleh lebih kecil dari meter awal.');
        else eEl?.classList.add('is-invalid');
        if (!invalidEl) invalidEl = eEl;
      }
    });

    if (!validateTimes() && !invalidEl) {
      invalidEl = startTimeEl?.classList.contains('is-invalid') ? startTimeEl : endTimeEl;
      // Pesan inline waktu mulai/selesai sudah cukup, tanpa toast kedua.
      errToast = '';
    }

    document.querySelectorAll('.wo-consumed-input').forEach(inp => {
      if (requireMeters && inp.value.trim() === '' && !inp.disabled && !inp.readOnly && !invalidEl) {
        invalidEl = inp;
        if (window.D3Forms) window.D3Forms.setFieldError(inp, 'Jumlah bahan terpakai wajib diisi sebelum menyelesaikan WO, termasuk 0 bila tidak terpakai.');
        else inp.classList.add('is-invalid');
        errToast = '';
      } else if (!validateConsumed(inp) && !invalidEl) {
        invalidEl = inp;
        // Pesan inline "Maks. ..." di bawah input sudah cukup, tanpa toast kedua.
        errToast = '';
      }
    });

    if (invalidEl) {
      if (window.D3Forms) window.D3Forms.revealField(invalidEl);
      else { invalidEl.scrollIntoView({ behavior: 'smooth', block: 'center' }); invalidEl.focus(); }
      if (errToast) window.JfnERP?.toast?.(errToast, 'warning');
      return true;
    }
    return false;
  };

  let woDraft = null;
  if (execForm && execForm.dataset.canExecute === 'true' && window.D3Draft) {
    woDraft = window.D3Draft.attach(execForm, {
      key: 'wo-' + (execForm.dataset.woId || ''),
      serverDataPresent: execForm.dataset.hasOld === '1',
      collect: () => {
        const payload = {};
        execForm.querySelectorAll('input[name], textarea[name], select[name]').forEach((el) => {
          if (!el.readOnly && !el.disabled && el.type !== 'hidden' && el.name !== execForm.dataset.csrfName) {
            payload[el.name] = el.value;
          }
        });
        return payload;
      },
      apply: (data) => {
        Object.entries(data || {}).forEach(([name, value]) => {
          const el = execForm.querySelector('[name="' + CSS.escape(name) + '"]');
          if (el && !el.readOnly && !el.disabled && el.type !== 'hidden') {
            el.value = value;
            el.dispatchEvent(new Event('input', { bubbles: true }));
          }
        });
      },
    });
  }
  if (execForm) {
    execForm.addEventListener('submit', (e) => {
      const action = e.submitter?.value || actionInput?.value || '';
      if (action === 'save_operator') return;
      if (hasInvalidMeters(action === 'complete')) {
        e.preventDefault();
        execForm.dataset.jfnSubmitting = 'false';
        return;
      }
    });
  }

  document.getElementById('btnUseAllReserve')?.addEventListener('click', () => {
    document.querySelectorAll('tr[data-rm-row]').forEach(tr => {
      const inp = tr.querySelector('.wo-consumed-input');
      if (!inp || inp.disabled || inp.readOnly) return;
      const maxVal = parseFloat(tr.dataset.qtyReq || '0') || 0;
      inp.value = String(parseFloat(maxVal.toFixed(4)));
      inp.dispatchEvent(new Event('input', { bubbles: true }));
    });
  });

  // Navigasi antar tab isian. Tab awal hanya Lanjut, Selesaikan WO
  // hanya ada di tab Pelaksanaan.
  const validatePane = (paneId) => {
    let invalidEl = null;
    let message = '';
    if (paneId === 'wo-tab-bahan') {
      document.querySelectorAll('.wo-consumed-input').forEach((inp) => {
        if (!validateConsumed(inp) && !invalidEl) {
          invalidEl = inp;
          // Pesan inline "Maks. ..." di bawah input sudah cukup, tanpa toast kedua.
          message = '';
        }
      });
    }
    if (paneId === 'wo-tab-utilitas') {
      document.querySelectorAll('tr[data-jasa-row]').forEach((tr) => {
        const sEl = tr.querySelector('.meter-start');
        const eEl = tr.querySelector('.meter-end');
        const rawS = sEl?.value.trim() ?? '';
        const rawE = eEl?.value.trim() ?? '';
        if ((rawS === '') !== (rawE === '') && !invalidEl) {
          invalidEl = rawS === '' ? sEl : eEl;
          if (invalidEl && window.D3Forms) window.D3Forms.setFieldError(invalidEl, 'Meter awal dan meter akhir utilitas harus diisi berpasangan.');
          else invalidEl?.classList.add('is-invalid');
          message = '';
        } else if (rawS !== '' && rawE !== '' && parseFloat(rawE) < parseFloat(rawS) && !invalidEl) {
          invalidEl = eEl;
          if (invalidEl && window.D3Forms) window.D3Forms.setFieldError(invalidEl, 'Meter akhir tidak boleh lebih kecil dari meter awal.');
          else eEl?.classList.add('is-invalid');
          message = '';
        }
      });
    }
    if (invalidEl) {
      invalidEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
      invalidEl.focus();
      if (message) window.JfnERP?.toast?.(message, 'warning');
      return false;
    }
    return true;
  };
  document.querySelectorAll('[data-wo-tab-target]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const currentPane = btn.closest('.tab-pane');
      if (currentPane && !validatePane(currentPane.id)) return;
      const target = document.querySelector(btn.dataset.woTabTarget);
      if (!target) return;
      if (window.bootstrap?.Tab) {
        window.bootstrap.Tab.getOrCreateInstance(target).show();
      } else {
        target.click();
      }
      target.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
  });

  if (completeBtn && execForm && actionInput) {
    completeBtn.addEventListener('click', async (event) => {
      event.preventDefault();
      if (!validateQtyOutput() || hasInvalidMeters(true)) return;
      const genericErrors = window.D3Forms ? window.D3Forms.validateForm(execForm) : [];
      if (genericErrors.length) {
        window.D3Forms.revealField(genericErrors[0].field);
        return;
      }
      const outVal = parseFloat(qtyOutputEl?.value || '0') || 0;
      const targetVal = parseFloat(qtyOutputEl?.dataset.qtyTarget || '0') || 0;
      const uomLabel = qtyOutputEl?.dataset.uom || 'pcs';
      const isOverSoftLimit = targetVal > 0 && outVal > targetVal * 1.1;
      const woI18n = window.D3_WO_I18N || {};
      const outFmt = outVal.toLocaleString('id-ID');
      const tgtFmt = targetVal.toLocaleString('id-ID');
      const fmtMsg = (tpl) => tpl.replace('{out}', outFmt).replace('{target}', tgtFmt).replace('{uom}', uomLabel);
      const ok = window.JfnERP?.confirm
        ? await window.JfnERP.confirm({
            title: isOverSoftLimit ? (woI18n.check_output_t || 'Periksa Hasil Produksi') : (woI18n.complete_t || 'Selesaikan Work Order?'),
            message: isOverSoftLimit
              ? fmtMsg(woI18n.over_soft_msg || 'Hasil lebih besar dari target ({out} dari {target} {uom}). Yakin angkanya sudah benar sebelum dikirim ke QC?')
              : (woI18n.complete_msg || 'WO ditandai selesai dan dikirim untuk pemeriksaan QC.'),
            confirmText: isOverSoftLimit ? (woI18n.over_confirm_ok || 'Ya, Tetap Selesaikan') : (woI18n.complete_ok || 'Ya, Selesaikan WO'),
            cancelText: woI18n.review_cancel || 'Periksa Lagi',
            variant: isOverSoftLimit ? 'warning' : 'primary',
          })
        : window.confirm(
            isOverSoftLimit
              ? fmtMsg(woI18n.over_plain || 'Hasil lebih besar dari target ({out} dari {target} {uom}). Yakin angkanya sudah benar?')
              : (woI18n.complete_plain || 'Selesaikan WO dan kirim untuk pemeriksaan QC?')
          );
      if (!ok) return;
      actionInput.value = 'complete';
      delete execForm.dataset.jfnDirty;
      execForm.dataset.jfnSubmitting = 'true';
      execForm.submit();
    });
  }
})();
