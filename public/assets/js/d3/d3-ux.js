(function () {
  'use strict';

  // Toast hasil aksi dengan link dokumen terkait. Link disiapkan
  // server lewat partial d3/partials/toast_link sebagai data attribute.
  var toastLink = document.querySelector('[data-d3-toast-link]');
  if (toastLink) {
    var url = toastLink.getAttribute('data-d3-toast-link');
    var label = toastLink.getAttribute('data-d3-toast-label') || 'Lihat dokumen';
    var tries = 0;
    var timer = setInterval(function () {
      tries += 1;
      var box = document.querySelector('.jfn-toast');
      if (box && url && !box.querySelector('[data-d3-toast-anchor]')) {
        var anchor = document.createElement('a');
        anchor.href = url;
        anchor.textContent = label;
        anchor.setAttribute('data-d3-toast-anchor', '');
        anchor.className = 'btn-jfn-secondary btn-jfn-sm ms-2';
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
      var proI18n = window.D3_PRO_I18N || {};
      var typeInput = document.getElementById('proTypeInput');
      var typeLabels = {
        TUNGGAL: proI18n.type_tunggal || 'PRO Tunggal',
        KONSOLIDASI: proI18n.type_konsolidasi || 'PRO Konsolidasi',
        TAMBAHAN_RETUR: proI18n.type_retur || 'PRO Tambahan Retur'
      };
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
      var partialMsgs = [];
      proForm.querySelectorAll('.so-check:checked, .ret-check:checked').forEach(function (box) {
        var row = box.closest('tr');
        if (!row) return;
        var pill = row.querySelector('.jfn-doc-pill');
        var docLabel = pill ? pill.textContent.trim() : (proI18n.doc_fallback || 'Dokumen');
        var qty = row.querySelector('.so-qty, .ret-qty');
        var val = qty ? parseFloat(qty.value || '0') : 0;
        var rem = qty ? parseFloat(qty.dataset.qtyRemaining || '0') : 0;
        checked.push(docLabel + ' (' + (qty ? qty.value : '0') + ' pcs)');
        if (rem > 0 && Number.isFinite(val) && val > 0 && val < rem) {
          partialMsgs.push((proI18n.part_short || '{doc} hanya {qty} dari {rem} pcs')
            .replace('{doc}', docLabel)
            .replace('{qty}', val.toLocaleString('id-ID'))
            .replace('{rem}', rem.toLocaleString('id-ID')));
        }
      });
      summary.querySelector('[data-presave="type"]').textContent = typeLabels[typeInput ? typeInput.value : ''] || '-';
      summary.querySelector('[data-presave="product"]').textContent = fgLabel || '-';
      summary.querySelector('[data-presave="version"]').textContent = versionLabel || '-';
      summary.querySelector('[data-presave="docs"]').textContent = checked.length ? checked.join(', ') : (proI18n.not_selected || 'Belum dipilih');
      summary.querySelector('[data-presave="target"]').textContent = text('totalTargetLabel');
      var warning = summary.querySelector('[data-presave="warning"]');
      var messages = [];
      if (!fg || !fg.value) messages.push(proI18n.fg_not_picked || 'Produk Jadi belum dipilih.');
      if (!checked.length) messages.push(proI18n.docs_not_picked || 'Dokumen SO atau Retur belum dipilih.');
      if (partialMsgs.length) messages.push((proI18n.part_warn_pfx || 'Periksa qty target (lebih kecil dari sisa): {items}.').replace('{items}', partialMsgs.join(', ')));
      var exceptionBox = document.getElementById('bomExceptionBox');
      if (exceptionBox && !exceptionBox.classList.contains('d-none')) {
        messages.push(proI18n.inact_reason_req || 'Versi BOM Nonaktif dipakai khusus PRO ini, alasan wajib diisi.');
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
