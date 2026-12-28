(function () {
  'use strict';
  document.querySelectorAll('[data-d3-column-settings]').forEach(function (mount) {
    var table = document.getElementById(mount.dataset.targetTable || '');
    if (!table) return;
    var headers = Array.from(table.querySelectorAll('thead th'));
    if (headers.length < 2) return;
    var storageKey = 'd3-report-columns:' + (mount.dataset.reportKey || table.id);
    var hidden = [];
    try { hidden = JSON.parse(window.localStorage.getItem(storageKey) || '[]'); } catch (_) { hidden = []; }
    if (!Array.isArray(hidden)) hidden = [];

    var i18n = window.D3_REPORT_COLS_I18N || {};
    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'btn-jfn-secondary btn-jfn-sm';
    toggle.textContent = i18n.colSettingsBtn || 'Atur kolom';
    toggle.setAttribute('aria-expanded', 'false');
    var panel = document.createElement('div');
    panel.className = 'd3-column-panel';
    panel.hidden = true;
    var note = document.createElement('p');
    note.className = 'jfn-caption mb-2';
    note.textContent = i18n.colSettingsNote || 'Pengaturan ini hanya mengubah tampilan. Query dan export tetap sama.';
    panel.appendChild(note);

    function apply() {
      headers.forEach(function (th, idx) {
        var hide = hidden.indexOf(idx) !== -1;
        th.hidden = hide;
        table.querySelectorAll('tbody tr, tfoot tr').forEach(function (tr) {
          if (tr.children[idx]) tr.children[idx].hidden = hide;
        });
      });
      try { window.localStorage.setItem(storageKey, JSON.stringify(hidden)); } catch (_) {}
    }

    headers.forEach(function (th, idx) {
      var label = document.createElement('label');
      label.className = 'd3-column-option';
      var checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.className = 'form-check-input';
      checkbox.checked = hidden.indexOf(idx) === -1;
      checkbox.disabled = idx === 0;
      checkbox.addEventListener('change', function () {
        if (checkbox.checked) hidden = hidden.filter(function (item) { return item !== idx; });
        else if (hidden.indexOf(idx) === -1) hidden.push(idx);
        apply();
      });
      label.appendChild(checkbox);
      label.appendChild(document.createTextNode(' ' + th.textContent.trim()));
      panel.appendChild(label);
    });

    toggle.addEventListener('click', function () {
      panel.hidden = !panel.hidden;
      toggle.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
    });
    mount.appendChild(toggle);
    mount.appendChild(panel);
    apply();
  });
})();
