/**
 * D4 · Quality Control — Dashboard QC
 */
(function () {
  'use strict';

  const btnWo = document.getElementById('btnTrendWo');
  const btnIr = document.getElementById('btnTrendIr');
  const subtitleEl = document.getElementById('qcTrendSubtitle');
  const svgEl = document.getElementById('qcTrendSvg');
  if (!btnWo || !btnIr || !subtitleEl || !svgEl) return;

  const i18n = window.QC_DASH_I18N || {};
  const bootEl = document.getElementById('qcDashboardBoot');
  let trendData = {
    wo: {
      pass_total: 94,
      fail_total: 12,
      subtitle: '',
      days: [
        { label: '09/12', pass: 12, fail: 2 },
        { label: '10/12', pass: 14, fail: 1 },
        { label: '11/12', pass: 15, fail: 3 },
        { label: '12/12', pass: 11, fail: 2 },
        { label: '13/12', pass: 13, fail: 1 },
        { label: '14/12', pass: 16, fail: 2 },
        { label: '15/12', pass: 13, fail: 1 },
      ],
    },
    ir: {
      pass_total: 48,
      fail_total: 7,
      subtitle: '',
      days: [
        { label: '09/12', pass: 6, fail: 1 },
        { label: '10/12', pass: 7, fail: 1 },
        { label: '11/12', pass: 8, fail: 2 },
        { label: '12/12', pass: 6, fail: 1 },
        { label: '13/12', pass: 7, fail: 0 },
        { label: '14/12', pass: 8, fail: 1 },
        { label: '15/12', pass: 6, fail: 1 },
      ],
    },
  };

  if (bootEl) {
    try {
      const parsed = JSON.parse(bootEl.textContent || '{}');
      if (parsed.trend) trendData = parsed.trend;
    } catch (_) {
      // fallback to default trendData
    }
  }

  function formatSubtitle(mode, series, days) {
    const tpl = mode === 'ir' ? i18n.trend_ir_subtitle : i18n.trend_wo_subtitle;
    if (tpl) {
      const passed = typeof series.pass_total === 'number'
        ? series.pass_total
        : days.reduce((sum, d) => sum + Number(d.pass || 0), 0);
      const failed = typeof series.fail_total === 'number'
        ? series.fail_total
        : days.reduce((sum, d) => sum + Number(d.fail || 0), 0);
      return tpl.replace('{passed}', String(passed)).replace('{failed}', String(failed));
    }
    return series.subtitle || '';
  }

  function renderTrendSvg(mode) {
    const series = trendData[mode] || trendData.wo;
    const days = Array.isArray(series.days) ? series.days : [];
    subtitleEl.textContent = formatSubtitle(mode, series, days);
    const maxVal = Math.max(4, ...days.map((d) => Math.max(Number(d.pass || 0), Number(d.fail || 0))));
    const yBase = 184;
    const chartH = 160;
    const startX = 84;
    const stepX = 74;

    let barsHtml = '';
    days.forEach((d, idx) => {
      const xPass = startX + idx * stepX;
      const xFail = xPass + 20;
      const passVal = Number(d.pass || 0);
      const failVal = Number(d.fail || 0);
      const hPass = Math.max(passVal > 0 ? 6 : 0, Math.round((passVal / maxVal) * chartH));
      const hFail = Math.max(failVal > 0 ? 6 : 0, Math.round((failVal / maxVal) * chartH));
      const yPass = yBase - hPass;
      const yFail = yBase - hFail;

      if (hPass > 0) {
        barsHtml += `<rect x="${xPass}" y="${yPass}" width="16" height="${hPass}" rx="3" fill="#15803D"></rect>`;
        barsHtml += `<text x="${xPass + 8}" y="${yPass - 5}" text-anchor="middle" font-size="10" font-weight="600" fill="#15803D" font-family="Plus Jakarta Sans, sans-serif">${passVal}</text>`;
      }
      if (hFail > 0) {
        barsHtml += `<rect x="${xFail}" y="${yFail}" width="16" height="${hFail}" rx="3" fill="#E07A15"></rect>`;
        barsHtml += `<text x="${xFail + 8}" y="${yFail - 5}" text-anchor="middle" font-size="10" font-weight="600" fill="#E07A15" font-family="Plus Jakarta Sans, sans-serif">${failVal}</text>`;
      }
      barsHtml += `<text x="${xPass + 18}" y="203" text-anchor="middle" font-size="11" fill="#6B645C" font-family="Plus Jakarta Sans, sans-serif">${d.label}</text>`;
    });

    const yTicks = [maxVal, Math.round(maxVal * 0.75), Math.round(maxVal * 0.5), Math.round(maxVal * 0.25), 0];
    const yPositions = [24, 64, 104, 144, 184];

    const docUnit = (window.QC_DASH_I18N && window.QC_DASH_I18N.doc_short) ? window.QC_DASH_I18N.doc_short : 'Dok';
    let gridHtml = '';
    yPositions.forEach((y, i) => {
      gridHtml += `<line x1="54" y1="${y}" x2="588" y2="${y}" stroke="#E9E6E0" stroke-width="1"></line>`;
      const label = i === 0 ? `${yTicks[i]} ${docUnit}` : `${yTicks[i]}`;
      gridHtml += `<text x="46" y="${y + 4}" text-anchor="end" font-size="11" fill="#6B645C" font-family="Plus Jakarta Sans, sans-serif">${label}</text>`;
    });

    svgEl.innerHTML = gridHtml + barsHtml;
  }

  function switchTrendMode(mode) {
    const isWo = mode === 'wo';
    btnWo.classList.toggle('is-active', isWo);
    btnIr.classList.toggle('is-active', !isWo);
    btnWo.setAttribute('aria-selected', isWo ? 'true' : 'false');
    btnIr.setAttribute('aria-selected', !isWo ? 'true' : 'false');
    renderTrendSvg(mode);
  }

  btnWo.addEventListener('click', () => switchTrendMode('wo'));
  btnIr.addEventListener('click', () => switchTrendMode('ir'));

  renderTrendSvg('wo');
})();
