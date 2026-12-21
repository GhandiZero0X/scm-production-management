(function () {
  'use strict';
  document.querySelectorAll('table[data-jfn-datatable="true"], table.d3-table-cards').forEach(function (tableEl) {
    var headers = Array.from(tableEl.querySelectorAll('thead th'));
    headers.forEach(function (th) { th.setAttribute('scope', 'col'); });

    if (tableEl.classList.contains('d3-table-cards')) {
      tableEl.querySelectorAll('tbody tr').forEach(function (tr) {
        Array.from(tr.children).forEach(function (td, idx) {
          if (headers[idx] && !td.hasAttribute('data-label')) {
            td.setAttribute('data-label', headers[idx].textContent.trim());
          }
        });
      });
    }

    if (tableEl.getAttribute('data-jfn-datatable') !== 'true') return;
    if (tableEl.dataset.jfnTableInit === 'true') return;
    tableEl.dataset.jfnTableInit = 'true';
    var tbody = tableEl.querySelector('tbody');
    if (!tbody) return;
    var sortCol = parseInt(tableEl.getAttribute('data-dt-order-col') || '0', 10);
    var sortDir = tableEl.getAttribute('data-dt-order-dir') === 'desc' ? 'desc' : 'asc';

    function cellValue(cell) {
      var order = cell && cell.dataset ? cell.dataset.order : undefined;
      var raw = (order !== undefined && order !== '' ? String(order) : (cell ? cell.textContent : '')).trim();
      if (/^-?\d+(?:\.\d+)?$/.test(raw)) return { type: 'num', val: Number(raw), text: raw };
      if (/^\d{4}-\d{2}-\d{2}/.test(raw)) return { type: 'str', val: raw, text: raw };
      return { type: 'str', val: raw.toLowerCase(), text: raw.toLowerCase() };
    }
    function dataRows() {
      return Array.from(tbody.querySelectorAll(':scope > tr')).filter(function (tr) {
        return !(tr.children.length === 1 && tr.children[0].hasAttribute('colspan'));
      });
    }
    function renderSortState() {
      headers.forEach(function (th, idx) {
        if (th.classList.contains('no-sort')) { th.removeAttribute('aria-sort'); return; }
        th.setAttribute('aria-sort', idx === sortCol ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none');
      });
    }
    function sortRows() {
      var rows = dataRows();
      rows.sort(function (a, b) {
        var ca = cellValue(a.children[sortCol]);
        var cb = cellValue(b.children[sortCol]);
        var cmp = ca.type === 'num' && cb.type === 'num'
          ? ca.val - cb.val
          : ca.text.localeCompare(cb.text, 'id', { numeric: true });
        return sortDir === 'desc' ? -cmp : cmp;
      });
      rows.forEach(function (tr) { tbody.appendChild(tr); });
      renderSortState();
    }
    headers.forEach(function (th, idx) {
      if (th.classList.contains('no-sort')) return;
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'd3-sort-button';
      button.setAttribute('aria-label', 'Urutkan berdasarkan ' + th.textContent.trim());
      while (th.firstChild) button.appendChild(th.firstChild);
      th.appendChild(button);
      button.addEventListener('click', function () {
        if (sortCol === idx) sortDir = sortDir === 'asc' ? 'desc' : 'asc';
        else { sortCol = idx; sortDir = 'asc'; }
        sortRows();
      });
    });
    if (sortCol >= 0 && dataRows().length > 1) sortRows(); else renderSortState();
  });
})();
