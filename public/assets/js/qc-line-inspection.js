/* ============================================================================
 * D4 · Quality Control — Daftar Work Order & Riwayat Inspeksi QC Lini
 * ============================================================================ */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const stateEl = document.getElementById('qci-list-state');
    if (!stateEl) return;

    const initial = JSON.parse(stateEl.textContent || '{}');

    const STAGE_LABELS = {
      L1: { full: 'WO L1 – Penggorengan', short: 'L1 • Penggorengan' },
      L2: { full: 'WO L2 – Pembumbuan', short: 'L2 • Pembumbuan' },
      L3: { full: 'WO L3 – Pengemasan', short: 'L3 • Pengemasan' },
    };

    const INSPECT_BASE_URL = (initial.inspectBaseUrl || '').replace(/\/+$/, '');
    const EXPORT_EXCEL_BASE = initial.exportExcelBase || initial.exportCsvBase || '';
    const EXPORT_PDF_BASE = initial.exportPdfBase || '';
    const PRINT_BASE_URL = initial.printBaseUrl || '';
    const CAN_INSPECT = Boolean(initial.canInspect);

    const workOrders = initial.workOrders || [];
    const recheckQueue = initial.recheckQueue || [];
    const historyList = initial.historyList || [];

    function goToInspect(woId) {
      if (!woId || !INSPECT_BASE_URL) return;
      window.location.href = `${INSPECT_BASE_URL}/${woId}`;
    }

    function switchTab(tabKey) {
      const normalized = tabKey === 'history-qci' ? 'history-qci' : 'list-wo';
      document.querySelectorAll('.jfn-do-tab').forEach((btn) => {
        const active = btn.dataset.tabTarget === normalized;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
        btn.setAttribute('tabindex', active ? '0' : '-1');
      });

      const listPanel = document.getElementById('panel-list-wo');
      const recheckPanel = document.getElementById('panel-recheck-qci');
      const historyPanel = document.getElementById('panel-history-qci');

      const showPanel = (el, visible) => {
        if (!el) return;
        if (visible) {
          el.removeAttribute('hidden');
          el.classList.remove('d-none');
          el.classList.add('d-flex');
        } else {
          el.setAttribute('hidden', '');
          el.classList.remove('d-flex');
          el.classList.add('d-none');
        }
      };

      showPanel(listPanel, normalized === 'list-wo');
      showPanel(recheckPanel, normalized === 'list-wo');
      showPanel(historyPanel, normalized === 'history-qci');
    }

    function getQcStatusChip(qcStatus) {
      if (qcStatus === 'LULUS') {
        return '<span class="jfn-chip jfn-chip-green">LULUS</span>';
      }
      if (qcStatus === 'TIDAK_LULUS') {
        return '<span class="jfn-chip jfn-chip-red">TIDAK LULUS</span>';
      }
      return '<span class="jfn-chip jfn-chip-amber">PENDING</span>';
    }

    function getWoStatusChip(woStatus) {
      if (woStatus === 'Completed') {
        return '<span class="jfn-chip jfn-chip-green">Completed</span>';
      }
      if (woStatus === 'Rework') {
        return '<span class="jfn-chip jfn-chip-red">Rework</span>';
      }
      if (woStatus === 'In Progress' || woStatus === 'Released') {
        return `<span class="jfn-chip jfn-chip-blue">${JfnERP.escapeHtml(woStatus)}</span>`;
      }
      return `<span class="jfn-chip jfn-chip-gray">${JfnERP.escapeHtml(woStatus)}</span>`;
    }

    function getFilteredWorkOrders() {
      const stageF = document.getElementById('wo-filter-stage').value;
      const searchF = document.getElementById('wo-filter-search').value.trim().toLowerCase();

      return workOrders.filter((wo) => {
        if (wo.qc_status === 'LULUS') return false;
        if (stageF && wo.wo_type !== stageF) return false;
        if (searchF) {
          const hay = `${wo.wo_number} ${wo.pro_number} ${wo.fg_code} ${wo.fg_name} ${wo.level_name}`.toLowerCase();
          if (!hay.includes(searchF)) return false;
        }
        return true;
      });
    }

    let woListPage = 1;
    let historyPage = 1;
    const PER_PAGE = 10;

    function renderWoListTable() {
      const tbody = document.getElementById('wo-list-table-body');
      const pagEl = document.getElementById('wo-list-pagination');
      const rows = getFilteredWorkOrders();

      const pg = JfnERP.renderPagination(pagEl, {
        page: woListPage,
        perPage: PER_PAGE,
        total: rows.length,
        itemLabel: 'Work Order',
        onPageChange: (next) => {
          woListPage = next;
          renderWoListTable();
        },
      });
      woListPage = pg.page;

      if (rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center jfn-caption py-4">Tidak ada Work Order lini yang sesuai filter.</td></tr>';
        return;
      }

      tbody.innerHTML = rows.slice(pg.startIndex, pg.endIndex).map((wo) => {
        const stageInfo = STAGE_LABELS[wo.wo_type] || { short: wo.wo_type };
        const btnLabel = wo.qc_status === 'TIDAK_LULUS'
          ? `Inspeksi Ulang (Ke-${wo.next_seq})`
          : (wo.qc_status === 'LULUS' ? `Cek Ulang (Ke-${wo.next_seq})` : `Inspeksi (Ke-${wo.next_seq})`);
        const btnCls = wo.qc_status === 'LULUS' ? 'btn-jfn-secondary btn-jfn-sm' : 'btn-jfn-primary btn-jfn-sm';

        return `
          <tr class="qci-clickable-row" data-inspect-wo="${wo.id}">
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-wo">${JfnERP.escapeHtml(wo.wo_number)}</span></td>
            <td>
              <div class="jfn-mono fw-semibold">${JfnERP.escapeHtml(wo.pro_number)}</div>
              <div class="jfn-caption">${JfnERP.escapeHtml(wo.fg_code)} • ${JfnERP.escapeHtml(wo.fg_name)}</div>
            </td>
            <td class="jfn-nowrap">${JfnERP.escapeHtml(stageInfo.short)}</td>
            <td class="jfn-num jfn-mono">${JfnERP.formatNumber(wo.qty_target, 0)} PCS</td>
            <td class="jfn-nowrap">${getWoStatusChip(wo.status)}</td>
            <td class="jfn-nowrap">${getQcStatusChip(wo.qc_status)}</td>
            <td class="jfn-mono jfn-nowrap">Cek ke-${wo.next_seq}</td>
            <td class="text-end jfn-nowrap">
              <button type="button" class="${btnCls}" data-inspect-wo="${wo.id}">
                ${CAN_INSPECT ? JfnERP.escapeHtml(btnLabel) : 'Lihat'}
              </button>
            </td>
          </tr>`;
      }).join('');
    }

    function renderRecheckTable() {
      const tbody = document.getElementById('recheck-table-body');
      const counterEl = document.getElementById('recheck-counter');
      counterEl.textContent = String(recheckQueue.length);

      if (recheckQueue.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center jfn-caption py-4">Tidak ada Work Order yang menunggu inspeksi ulang saat ini.</td></tr>';
        return;
      }

      tbody.innerHTML = recheckQueue.map((row) => {
        const stageInfo = STAGE_LABELS[row.wo_type] || { full: row.wo_type };
        return `
          <tr class="qci-clickable-row" data-inspect-wo="${row.work_order_id}">
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-qc">${JfnERP.escapeHtml(row.last_qci_number)}</span></td>
            <td>
              <div class="jfn-mono fw-semibold">${JfnERP.escapeHtml(row.wo_number)} • ${JfnERP.escapeHtml(row.level_name)}</div>
              <div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(row.pro_number)} • ${JfnERP.escapeHtml(row.fg_name)}</div>
            </td>
            <td class="jfn-nowrap">${JfnERP.escapeHtml(stageInfo.full)}</td>
            <td class="jfn-mono jfn-nowrap">Cek ke-${row.last_check_sequence}</td>
            <td>${JfnERP.escapeHtml(row.last_notes)}</td>
            <td class="jfn-nowrap">
              <div class="d-flex flex-wrap gap-1">
                ${getWoStatusChip(row.wo_status)}
                <span class="jfn-chip jfn-chip-red">TIDAK LULUS</span>
              </div>
            </td>
            <td class="text-end jfn-nowrap">
              <button type="button" class="btn-jfn-primary btn-jfn-sm" data-inspect-wo="${row.work_order_id}">
                Inspeksi Ulang (Cek ke-${row.next_check_sequence})
              </button>
            </td>
          </tr>`;
      }).join('');
    }

    function getFilteredHistory() {
      const stageF = document.getElementById('filter-stage').value;
      const statusF = document.getElementById('filter-status').value;
      const searchF = document.getElementById('filter-search').value.trim().toLowerCase();

      return historyList.filter((row) => {
        if (stageF && row.wo_type !== stageF) return false;
        if (statusF && row.result_status !== statusF) return false;
        if (searchF) {
          const hay = `${row.inspection_number} ${row.wo_number} ${row.pro_number} ${row.fg_name} ${row.inspector_name}`.toLowerCase();
          if (!hay.includes(searchF)) return false;
        }
        return true;
      });
    }

    function syncExportLinks() {
      const params = new URLSearchParams();
      const stageF = document.getElementById('filter-stage').value;
      const statusF = document.getElementById('filter-status').value;
      const searchF = document.getElementById('filter-search').value.trim();

      if (stageF) params.set('wo_type', stageF);
      if (statusF) params.set('result_status', statusF);
      if (searchF) params.set('search', searchF);

      const qs = params.toString();
      const excelBtn = document.getElementById('btn-export-excel') || document.getElementById('btn-export-csv');
      if (excelBtn) {
        excelBtn.href = qs ? `${EXPORT_EXCEL_BASE}?${qs}` : EXPORT_EXCEL_BASE;
      }
      document.getElementById('btn-export-pdf').href = qs ? `${EXPORT_PDF_BASE}?${qs}` : EXPORT_PDF_BASE;
    }

    function renderHistoryTable() {
      syncExportLinks();
      const tbody = document.getElementById('history-table-body');
      const pagEl = document.getElementById('history-pagination');
      const rows = getFilteredHistory();

      const pg = JfnERP.renderPagination(pagEl, {
        page: historyPage,
        perPage: PER_PAGE,
        total: rows.length,
        itemLabel: 'dokumen QCI',
        onPageChange: (next) => {
          historyPage = next;
          renderHistoryTable();
        },
      });
      historyPage = pg.page;

      if (rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center jfn-caption py-4">Belum ada data riwayat inspeksi QCI yang sesuai filter.</td></tr>';
        return;
      }

      const stageChipClass = (woType) => {
        if (woType === 'L1') return 'jfn-chip-amber';
        if (woType === 'L2') return 'jfn-chip-blue';
        return 'jfn-chip-gray';
      };

      tbody.innerHTML = rows.slice(pg.startIndex, pg.endIndex).map((row) => {
        const statusChip = row.result_status === 'LULUS'
          ? '<span class="jfn-chip jfn-chip-green">LULUS</span>'
          : '<span class="jfn-chip jfn-chip-red">TIDAK LULUS</span>';

        return `
          <tr>
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-qc">${JfnERP.escapeHtml(row.inspection_number)}</span></td>
            <td class="jfn-nowrap jfn-mono fw-semibold">${JfnERP.escapeHtml(row.wo_number)}</td>
            <td class="jfn-nowrap jfn-mono text-muted">${JfnERP.escapeHtml(row.pro_number)}</td>
            <td class="jfn-nowrap">
              <span class="jfn-chip ${stageChipClass(row.wo_type)}">${JfnERP.escapeHtml(row.wo_type)}</span>
            </td>
            <td class="jfn-nowrap fw-medium">${JfnERP.escapeHtml(row.inspector_name)}</td>
            <td class="jfn-nowrap jfn-caption jfn-mono">${JfnERP.escapeHtml(row.inspected_at_fmt)}</td>
            <td class="jfn-nowrap">${statusChip}</td>
            <td class="text-end jfn-nowrap">
              <button type="button" class="btn-jfn-secondary btn-jfn-sm" data-detail-qci="${row.id}">Detail</button>
            </td>
          </tr>`;
      }).join('');
    }

    // Event Listeners: Tabs
    document.querySelectorAll('.jfn-do-tab').forEach((btn) => {
      btn.addEventListener('click', () => switchTab(btn.dataset.tabTarget));
    });

    // Event Delegation: Klik baris / tombol pada Daftar WO & Antrean Inspeksi Ulang
    ['wo-list-table-body', 'recheck-table-body'].forEach((tbodyId) => {
      document.getElementById(tbodyId).addEventListener('click', (e) => {
        const target = e.target.closest('[data-inspect-wo]');
        if (!target) return;
        const woId = Number(target.dataset.inspectWo);
        goToInspect(woId);
      });
    });

    // Event Listeners: Filter Daftar WO
    document.getElementById('wo-filter-stage').addEventListener('change', () => { woListPage = 1; renderWoListTable(); });
    document.getElementById('wo-filter-search').addEventListener('input', () => { woListPage = 1; renderWoListTable(); });

    // Event Listeners: Filter Riwayat QCI
    ['filter-stage', 'filter-status'].forEach((id) => {
      document.getElementById(id).addEventListener('change', () => { historyPage = 1; renderHistoryTable(); });
    });
    document.getElementById('filter-search').addEventListener('input', () => { historyPage = 1; renderHistoryTable(); });

    // Modal Detail Riwayat
    document.getElementById('history-table-body').addEventListener('click', (e) => {
      const btn = e.target.closest('[data-detail-qci]');
      if (!btn) return;
      const qciId = Number(btn.dataset.detailQci);
      const record = historyList.find((r) => r.id === qciId);
      if (!record) return;

      document.getElementById('modal-detail-title').textContent = `Detail ${record.inspection_number}`;
      document.getElementById('detail-subtitle').textContent = `${record.wo_number} (${record.level_name}) • ${record.pro_number} • Cek ke-${record.check_sequence}`;

      const detailRowsHtml = (record.details || []).map((d, idx) => {
        const valText = d.measured_value !== null
          ? `${JfnERP.formatNumber(d.measured_value, 2)} ${d.unit_label}`.trim()
          : d.result_label;
        const chip = d.is_passed
          ? '<span class="jfn-chip jfn-chip-green">Lulus</span>'
          : '<span class="jfn-chip jfn-chip-red">Gagal</span>';
        return `
          <tr>
            <td>${idx + 1}. ${JfnERP.escapeHtml(d.param_name)}<div class="jfn-caption jfn-mono">${JfnERP.escapeHtml(d.param_code)}</div></td>
            <td class="jfn-mono fw-semibold">${JfnERP.escapeHtml(valText)}</td>
            <td>${chip}</td>
            <td>${JfnERP.escapeHtml(d.notes || '—')}</td>
          </tr>`;
      }).join('');

      const statusBadge = record.result_status === 'LULUS'
        ? '<span class="jfn-chip jfn-chip-green">LULUS</span>'
        : '<span class="jfn-chip jfn-chip-red">TIDAK LULUS</span>';

      document.getElementById('detail-modal-body').innerHTML = `
        <div class="qci-confirm-block d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <div class="jfn-kv-label">Inspektur &amp; Waktu</div>
            <div class="fw-semibold">${JfnERP.escapeHtml(record.inspector_name)} <span class="jfn-mono jfn-caption">(${JfnERP.escapeHtml(record.inspected_at_fmt)})</span></div>
          </div>
          <div>${statusBadge}</div>
        </div>
        <div class="jfn-table-wrap">
          <table class="jfn-table">
            <thead>
              <tr>
                <th>Parameter</th>
                <th>Hasil Ukur</th>
                <th>Status</th>
                <th>Catatan Parameter</th>
              </tr>
            </thead>
            <tbody>${detailRowsHtml}</tbody>
          </table>
        </div>
        <div class="qci-confirm-block">
          <div class="jfn-kv-label">Catatan Temuan QC</div>
          <div>${JfnERP.escapeHtml(record.notes || 'Tidak ada catatan temuan.')}</div>
        </div>`;

      const qciPrintBtn = document.getElementById('qciDetailPrintBtn');
      if (qciPrintBtn && PRINT_BASE_URL) {
        qciPrintBtn.href = PRINT_BASE_URL.replace('__ID__', String(record.id));
      }
      window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-qci-detail')).show();
    });

    // Initial render
    renderWoListTable();
    renderRecheckTable();
    renderHistoryTable();
  });
})();
