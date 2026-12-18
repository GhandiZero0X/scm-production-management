(function () {
  'use strict';

  function toast(message, type) {
    if (window.JfnERP && typeof window.JfnERP.toast === 'function') {
      window.JfnERP.toast(message, type || 'success');
    }
  }

  // Tombol salin nomor dokumen di samping pill nomor SO, PRO, WO,
  // SPBB, IR, dan dokumen D3 lain yang memakai jfn-doc-pill.
  document.querySelectorAll('.jfn-doc-pill').forEach(function (pill) {
    var number = pill.textContent.trim();
    if (!number || number === '-' || pill.dataset.d3CopyReady === 'true') return;
    pill.dataset.d3CopyReady = 'true';
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'd3-copy-btn';
    button.textContent = '⧉';
    button.title = 'Salin nomor ' + number;
    button.setAttribute('aria-label', 'Salin nomor dokumen ' + number);
    button.addEventListener('click', function () {
      function done() {
        button.textContent = '✓';
        button.classList.add('is-copied');
        toast('Nomor ' + number + ' tersalin.');
        setTimeout(function () {
          button.textContent = '⧉';
          button.classList.remove('is-copied');
        }, 1600);
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(number).then(done).catch(function () { fallback(); });
      } else {
        fallback();
      }
      function fallback() {
        var area = document.createElement('textarea');
        area.value = number;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        try { document.execCommand('copy'); done(); } catch (e) { toast('Gagal menyalin nomor.', 'danger'); }
        area.remove();
      }
    });
    pill.insertAdjacentElement('afterend', button);
  });

  // Toast hasil aksi dengan link dokumen terkait. Link disiapkan
  // server lewat partial d3/partials/toast_link sebagai data attribute.
  var toastLink = document.querySelector('[data-d3-toast-link]');
  if (toastLink) {
    var url = toastLink.getAttribute('data-d3-toast-link');
    var label = toastLink.getAttribute('data-d3-toast-label') || 'Lihat dokumen';
    var tries = 0;
    var timer = setInterval(function () {
      tries += 1;
      var box = document.querySelector('.jfn-toast, .toast, [class*="toast"]');
      if (box && url && !box.querySelector('[data-d3-toast-anchor]')) {
        var anchor = document.createElement('a');
        anchor.href = url;
        anchor.textContent = label;
        anchor.setAttribute('data-d3-toast-anchor', '');
        anchor.style.cssText = 'display:inline-block;margin-left:.5rem;font-weight:700;text-decoration:underline;';
        box.appendChild(anchor);
        clearInterval(timer);
      } else if (tries > 20) {
        clearInterval(timer);
      }
    }, 150);
  }

  // Ringkasan sebelum simpan form PRO, mengikuti pilihan user langsung.
  var proForm = document.getElementById('createProForm');
  if (proForm) {
    var summary = document.getElementById('proPresaveSummary');
    function text(id) {
      var el = document.getElementById(id);
      return el ? el.textContent.trim() : '-';
    }
    function refreshProSummary() {
      if (!summary) return;
      var typeInput = document.getElementById('proTypeInput');
      var typeLabels = { TUNGGAL: 'PRO Tunggal', KONSOLIDASI: 'PRO Konsolidasi', TAMBAHAN_RETUR: 'PRO Tambahan Retur' };
      var fg = document.getElementById('item_fg_id');
      var fgLabel = fg && fg.selectedIndex >= 0 ? fg.options[fg.selectedIndex].textContent.trim() : '-';
      var versionSelect = document.getElementById('bom_header_id');
      var versionLabel = '';
      if (versionSelect && !document.getElementById('bomVersionField').classList.contains('d-none')
          && versionSelect.selectedIndex >= 0 && versionSelect.options[versionSelect.selectedIndex]) {
        versionLabel = versionSelect.options[versionSelect.selectedIndex].textContent.trim();
      } else {
        versionLabel = text('bomVersionSingle');
      }
      var checked = [];
      proForm.querySelectorAll('.so-check:checked, .ret-check:checked').forEach(function (box) {
        var row = box.closest('tr');
        if (!row) return;
        var pill = row.querySelector('.jfn-doc-pill');
        var qty = row.querySelector('.so-qty, .ret-qty');
        checked.push((pill ? pill.textContent.trim() : 'Dokumen') + ' (' + (qty ? qty.value : '0') + ' pcs)');
      });
      summary.querySelector('[data-presave="type"]').textContent = typeLabels[typeInput ? typeInput.value : ''] || '-';
      summary.querySelector('[data-presave="product"]').textContent = fgLabel || '-';
      summary.querySelector('[data-presave="version"]').textContent = versionLabel || '-';
      summary.querySelector('[data-presave="docs"]').textContent = checked.length ? checked.join(', ') : 'Belum dipilih';
      summary.querySelector('[data-presave="target"]').textContent = text('totalTargetLabel');
      summary.querySelector('[data-presave="hpp"]').textContent = text('fgUnitHppLabel') + ', total ' + text('totalHppLabel');
      var warning = summary.querySelector('[data-presave="warning"]');
      var messages = [];
      if (!fg || !fg.value) messages.push('Produk Jadi belum dipilih.');
      if (!checked.length) messages.push('Dokumen SO atau Retur belum dipilih.');
      var exceptionBox = document.getElementById('bomExceptionBox');
      if (exceptionBox && !exceptionBox.classList.contains('d-none')) {
        messages.push('Versi BOM Nonaktif dipakai khusus PRO ini, alasan wajib diisi.');
      }
      warning.textContent = messages.join(' ');
      warning.hidden = messages.length === 0;
    }
    proForm.addEventListener('input', function () { setTimeout(refreshProSummary, 0); });
    proForm.addEventListener('change', function () { setTimeout(refreshProSummary, 0); });
    proForm.addEventListener('click', function () { setTimeout(refreshProSummary, 0); });
    refreshProSummary();
  }

  // Checklist eksekusi WO diperbarui langsung saat meter dan output diisi.
  var checklist = document.querySelector('[data-wo-checklist]');
  var woForm = document.getElementById('woExecuteForm');
  if (checklist && woForm) {
    function setItem(key, state, detail) {
      var item = checklist.querySelector('[data-check="' + key + '"]');
      if (!item) return;
      item.classList.remove('is-done', 'is-blocked', 'is-waiting');
      item.classList.add('is-' + state);
      var mark = item.querySelector('.d3-checklist__mark');
      if (mark) mark.textContent = state === 'done' ? '✓' : (state === 'blocked' ? '!' : '…');
      var detailEl = item.querySelector('[data-check-detail]');
      if (detailEl && detail) detailEl.textContent = detail;
    }
    function refreshChecklist() {
      var output = document.getElementById('qty_output');
      if (output) {
        var value = parseFloat(output.value || '0');
        setItem('output', value > 0 ? 'done' : 'waiting',
          value > 0 ? 'Qty output ' + output.value + ' ' + (output.dataset.uom || '') + ' terisi.' : 'Isi qty output aktual sebelum menyelesaikan WO.');
      }
      var starts = woForm.querySelectorAll('.meter-start');
      var ends = woForm.querySelectorAll('.meter-end');
      if (starts.length) {
        var complete = true;
        var valid = true;
        starts.forEach(function (start, i) {
          var end = ends[i];
          if (!start.value || !end || !end.value) complete = false;
          else if (parseFloat(end.value) < parseFloat(start.value)) valid = false;
        });
        if (!valid) setItem('meter', 'blocked', 'Meter akhir tidak boleh lebih kecil dari meter awal.');
        else if (complete) setItem('meter', 'done', 'Meter awal dan akhir utilitas lengkap.');
        else setItem('meter', 'waiting', 'Lengkapi meter awal dan akhir utilitas.');
      }
      var ready = checklist.querySelectorAll('li.is-blocked').length === 0
        && checklist.querySelectorAll('li.is-waiting').length === 0;
      setItem('qc', ready ? 'done' : 'waiting',
        ready ? 'Semua syarat terpenuhi, WO siap diselesaikan dan dikirim ke QC.' : 'Selesaikan syarat di atas sebelum mengirim ke QC.');
    }
    woForm.addEventListener('input', refreshChecklist);
    woForm.addEventListener('change', refreshChecklist);
    refreshChecklist();
  }
})();
