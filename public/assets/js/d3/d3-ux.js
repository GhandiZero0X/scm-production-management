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

})();
