<script>
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('table[data-jfn-datatable="true"]').forEach(function (tableEl) {
      if (tableEl.dataset.jfnTableInit === 'true') return;
      tableEl.dataset.jfnTableInit = 'true';

      const tbody = tableEl.querySelector('tbody');
      if (!tbody) return;

      const allRows = Array.from(tbody.querySelectorAll('tr')).filter(function (tr) {
        return !(tr.children.length === 1 && tr.children[0].hasAttribute('colspan'));
      });
      if (allRows.length === 0) return;

      let pageLength = parseInt(tableEl.getAttribute('data-dt-page-length') || '10', 10);
      let currentPage = 1;
      let searchQuery = '';
      let sortCol = parseInt(tableEl.getAttribute('data-dt-order-col') || '0', 10);
      let sortDir = tableEl.getAttribute('data-dt-order-dir') || 'asc';
      const allowSearch = tableEl.getAttribute('data-dt-searching') !== 'false';

      const wrap = tableEl.closest('.jfn-table-wrap') || tableEl.parentElement;

      const toolbar = document.createElement('div');
      toolbar.className = 'jfn-dt-toolbar';

      const lengthWrap = document.createElement('label');
      lengthWrap.className = 'jfn-dt-length';
      lengthWrap.innerHTML = '<span>Tampilkan</span>';
      const lengthSelect = document.createElement('select');
      lengthSelect.className = 'form-select form-select-sm';
      lengthSelect.setAttribute('data-jfn-native', 'true');
      const pageOptions = [10, 25, 50, 100];
      if (!pageOptions.includes(pageLength)) pageOptions.push(pageLength);
      pageOptions.sort(function (a, b) { return a - b; }).forEach(function (n) {
        const opt = document.createElement('option');
        opt.value = String(n);
        opt.textContent = String(n);
        if (n === pageLength) opt.selected = true;
        lengthSelect.appendChild(opt);
      });
      lengthWrap.appendChild(lengthSelect);
      const tailSpan = document.createElement('span');
      tailSpan.textContent = 'data';
      lengthWrap.appendChild(tailSpan);
      toolbar.appendChild(lengthWrap);

      let searchInput = null;
      if (allowSearch) {
        const searchWrap = document.createElement('label');
        searchWrap.className = 'jfn-dt-search';
        searchWrap.innerHTML = '<span>Cari cepat:</span>';
        searchInput = document.createElement('input');
        searchInput.type = 'search';
        searchInput.className = 'form-control form-control-sm';
        searchInput.placeholder = 'Ketik kata kunci...';
        searchWrap.appendChild(searchInput);
        toolbar.appendChild(searchWrap);
      }

      const footer = document.createElement('div');
      footer.className = 'jfn-dt-footer';
      const infoEl = document.createElement('div');
      infoEl.className = 'jfn-dt-info';
      const pagerEl = document.createElement('div');
      pagerEl.className = 'jfn-dt-pager';
      footer.appendChild(infoEl);
      footer.appendChild(pagerEl);

      wrap.parentNode.insertBefore(toolbar, wrap);
      wrap.parentNode.insertBefore(footer, wrap.nextSibling);

      const parseCellVal = function (cell) {
        const order = cell && cell.dataset ? cell.dataset.order : undefined;
        const raw = (order !== undefined && order !== '' ? String(order) : (cell ? cell.textContent : '')).trim();
        if (/^-?\d+(?:\.\d+)?$/.test(raw)) {
          return { type: 'num', val: Number(raw), text: raw };
        }
        if (/^\d{4}-\d{2}-\d{2}/.test(raw)) {
          return { type: 'str', val: raw, text: raw };
        }
        if (order === undefined || order === '') {
          const numClean = raw.replace(/^Rp\s*/i, '').replace(/\./g, '').replace(',', '.').replace(/[^\d.-]/g, '');
          if (numClean !== '' && !Number.isNaN(Number(numClean)) && /\d/.test(raw) && /^[Rp\s\d.,-]+$/i.test(raw)) {
            return { type: 'num', val: Number(numClean), text: raw.toLowerCase() };
          }
        }
        return { type: 'str', val: raw.toLowerCase(), text: raw.toLowerCase() };
      };

      const headers = Array.from(tableEl.querySelectorAll('thead th'));
      headers.forEach(function (th, idx) {
        if (th.classList.contains('no-sort')) return;
        th.classList.add('jfn-dt-sort');
        th.addEventListener('click', function () {
          if (sortCol === idx) {
            sortDir = sortDir === 'asc' ? 'desc' : 'asc';
          } else {
            sortCol = idx;
            sortDir = 'asc';
          }
          currentPage = 1;
          render();
        });
      });

      const render = function () {
        headers.forEach(function (th, idx) {
          if (!th.classList.contains('jfn-dt-sort')) return;
          if (idx === sortCol) th.setAttribute('data-sort-dir', sortDir);
          else th.removeAttribute('data-sort-dir');
        });

        let filtered = allRows;
        if (searchQuery !== '') {
          const q = searchQuery.toLowerCase();
          filtered = allRows.filter(function (tr) {
            return (tr.textContent || '').toLowerCase().indexOf(q) !== -1;
          });
        }

        const sorted = filtered.slice().sort(function (a, b) {
          const ca = parseCellVal(a.children[sortCol]);
          const cb = parseCellVal(b.children[sortCol]);
          let cmp = 0;
          if (ca.type === 'num' && cb.type === 'num') {
            cmp = ca.val - cb.val;
            if (cmp === 0) cmp = ca.text.localeCompare(cb.text, 'id', { numeric: true });
          } else {
            cmp = ca.text.localeCompare(cb.text, 'id', { numeric: true });
          }
          return sortDir === 'desc' ? -cmp : cmp;
        });

        const total = sorted.length;
        const totalPages = Math.max(1, Math.ceil(total / pageLength));
        if (currentPage > totalPages) currentPage = totalPages;

        const startIdx = (currentPage - 1) * pageLength;
        const endIdx = Math.min(startIdx + pageLength, total);

        tbody.innerHTML = '';
        if (total === 0) {
          const emptyTr = document.createElement('tr');
          const emptyTd = document.createElement('td');
          emptyTd.colSpan = Math.max(1, headers.length);
          emptyTd.className = 'text-center jfn-caption py-3';
          emptyTd.textContent = 'Tidak ada data yang cocok.';
          emptyTr.appendChild(emptyTd);
          tbody.appendChild(emptyTr);
          infoEl.textContent = 'Tidak ada data';
        } else {
          sorted.slice(startIdx, endIdx).forEach(function (tr) {
            tbody.appendChild(tr);
          });
          infoEl.textContent = 'Menampilkan ' + (startIdx + 1) + ' sampai ' + endIdx + ' dari ' + total + ' data';
        }

        pagerEl.innerHTML = '';
        if (totalPages > 1) {
          const addBtn = function (label, page, disabled, active) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = (active ? 'btn-jfn-primary' : 'btn-jfn-secondary') + ' btn-jfn-sm';
            btn.textContent = label;
            btn.disabled = disabled;
            btn.addEventListener('click', function () {
              currentPage = page;
              render();
            });
            pagerEl.appendChild(btn);
          };

          addBtn('Sebelumnya', Math.max(1, currentPage - 1), currentPage <= 1, false);
          const startPage = Math.max(1, currentPage - 2);
          const endPage = Math.min(totalPages, startPage + 4);
          for (let p = startPage; p <= endPage; p++) {
            addBtn(String(p), p, false, p === currentPage);
          }
          addBtn('Berikutnya', Math.min(totalPages, currentPage + 1), currentPage >= totalPages, false);
        }
      };

      lengthSelect.addEventListener('change', function () {
        pageLength = parseInt(lengthSelect.value || '10', 10);
        currentPage = 1;
        render();
      });

      if (searchInput) {
        searchInput.addEventListener('input', function () {
          searchQuery = searchInput.value.trim();
          currentPage = 1;
          render();
        });
      }

      render();
    });
  });
</script>
